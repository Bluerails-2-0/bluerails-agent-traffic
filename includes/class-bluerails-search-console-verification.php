<?php
/**
 * BLUE-2815: prints the Google Search Console verification tag Bluerails stored for this site, so
 * Bluerails' Google account can be verified as an owner of the site's URL-prefix property without
 * anyone signing in to WordPress.
 *
 * Bluerails, not the site owner, decides whether it prints: the code comes from Bluerails'
 * `/api/search-console-verification` endpoint, called with the ingest API key and this site's home
 * address. Nothing prints until that endpoint returns `enabled: true` with a well-formed code.
 *
 * Same fetch-and-cache shape as the OpenAI Ads module: a page view reads the cached copy (transient,
 * one hour, plus the last good copy in an option) and never waits on the network; an expired
 * transient schedules one WP-cron refresh. A config fetched more than seven days ago reads as off.
 * Unlike that module, a change in what this prints also purges the homepage from the common page
 * cache plugins, so the change reaches the page Google reads without anyone signing in.
 *
 * @package Bluerails_Agent_Traffic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Bluerails_Search_Console_Verification {

	const TRANSIENT       = 'bluerails_gsc_verification';
	const OPT_LAST_CONFIG = 'bluerails_gsc_verification_last';
	const CRON_HOOK       = 'bluerails_gsc_refresh_verification';
	const CONFIG_PATH     = '/api/search-console-verification';
	const FRESH_TTL       = 3600;   // one hour: how long Bluerails waits at most before a switch takes effect
	const RETRY_TTL       = 300;    // after a failed refresh, try again in five minutes
	const MAX_AGE         = 604800; // seven days: an older config reads as off
	const MAX_BODY_BYTES  = 4096;

	// Same rule as the Discovery endpoint and its database check. \z, not $: PHP's $ also matches
	// before a trailing newline, which the other two refuse.
	const CODE_PATTERN = '/\A[A-Za-z0-9_-]{20,100}\z/';

	private static $instance = null;

	/** Some themes fire wp_head twice; the tag is printed once. */
	private $printed = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_head', array( $this, 'print_tag' ), 1 );
		add_action( self::CRON_HOOK, array( $this, 'refresh_config' ) );
		add_action( 'update_option_bluerails_agent_traffic_api_key', array( __CLASS__, 'clear_cache' ) );
		add_action( 'update_option_bluerails_agent_traffic_endpoint_url', array( __CLASS__, 'clear_cache' ) );
	}

	/** The cached code was fetched with the old key or endpoint, so it no longer counts. */
	public static function clear_cache() {
		$was = self::printed_code( get_option( self::OPT_LAST_CONFIG, null ) );
		delete_transient( self::TRANSIENT );
		delete_option( self::OPT_LAST_CONFIG );
		if ( '' !== $was ) {
			self::purge_home();
		}
	}

	/**
	 * `<origin of the ingest endpoint>/api/search-console-verification?site=<home address>`. Null when
	 * the endpoint is unset, not https, or http while WP_DEBUG is off (the API key travels with it).
	 */
	public static function config_url( $endpoint_url, $site, $allow_http = null ) {
		if ( null === $allow_http ) {
			$allow_http = defined( 'WP_DEBUG' ) && WP_DEBUG;
		}
		$parts = wp_parse_url( (string) $endpoint_url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return null;
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'https' !== $scheme && ! ( $allow_http && 'http' === $scheme ) ) {
			return null;
		}
		$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		return $scheme . '://' . $parts['host'] . $port . self::CONFIG_PATH . '?site=' . rawurlencode( (string) $site );
	}

	/** `array( 'enabled' => true, 'code' => ... )` for a well-formed "on", otherwise off. */
	public static function parse_config( $body ) {
		$off = array( 'enabled' => false );
		if ( ! is_array( $body ) || ! array_key_exists( 'enabled', $body ) || true !== $body['enabled'] ) {
			return $off;
		}
		$code = isset( $body['code'] ) ? $body['code'] : null;
		if ( ! self::is_valid_code( $code ) ) {
			return $off;
		}
		return array(
			'enabled' => true,
			'code'    => $code,
		);
	}

	public static function is_valid_code( $code ) {
		return is_string( $code ) && 1 === preg_match( self::CODE_PATTERN, $code );
	}

	/**
	 * Background refresh (WP-cron). Only Bluerails' own answers change the config: a 200 whose body is
	 * a JSON object (parsed as above, so a bad code reads as off) or a 400/401 (Bluerails refuses this
	 * site or key: off). Anything else keeps the last good config and retries in five minutes: a
	 * network error, a body that is not a JSON object (a proxy's HTML page, a body cut at the size
	 * cap), a 403/404 (a WAF rule, a deploy without the route), a 5xx. Dropping the tag is the costly
	 * direction, so an error must not do it; the seven-day limit ends a failure that never clears.
	 */
	public function refresh_config() {
		$before       = self::printed_code( get_option( self::OPT_LAST_CONFIG, null ) );
		$endpoint_url = get_option( 'bluerails_agent_traffic_endpoint_url', '' );
		$api_key      = get_option( 'bluerails_agent_traffic_api_key', '' );
		$url          = self::config_url( $endpoint_url, home_url( '/' ) );
		if ( empty( $api_key ) || null === $url ) {
			self::store( array( 'enabled' => false ), $before );
			return;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'sslverify'           => true,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BODY_BYTES,
				'headers'             => array(
					'Authorization'              => 'Bearer ' . $api_key,
					'Accept'                     => 'application/json',
					'X-Bluerails-Plugin-Version' => BLUERAILS_AGENT_TRAFFIC_VERSION,
				),
			)
		);

		$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $status ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( is_array( $body ) ) {
				self::store( self::parse_config( $body ), $before );
				return;
			}
		} elseif ( 400 === $status || 401 === $status ) {
			self::store( array( 'enabled' => false ), $before );
			return;
		}
		$last = get_option( self::OPT_LAST_CONFIG, null );
		set_transient( self::TRANSIENT, is_array( $last ) ? $last : array( 'enabled' => false ), self::RETRY_TTL );
	}

	private static function store( $config, $before ) {
		$config['fetched_at'] = time();
		set_transient( self::TRANSIENT, $config, self::FRESH_TTL );
		update_option( self::OPT_LAST_CONFIG, $config, false );
		if ( self::printed_code( $config ) !== $before ) {
			self::purge_home();
		}
	}

	/**
	 * The config a page view uses, without any network call. On an expired transient this returns
	 * the last good config and schedules one background refresh.
	 */
	public function current_config() {
		$cached = get_transient( self::TRANSIENT );
		if ( ! is_array( $cached ) ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_schedule_single_event( time(), self::CRON_HOOK );
			}
			$cached = get_option( self::OPT_LAST_CONFIG, null );
		}
		return $cached;
	}

	/** The code a page prints for this config: '' unless on, well formed and fetched under seven days ago. */
	public static function printed_code( $config ) {
		if ( ! is_array( $config ) || empty( $config['enabled'] ) || ! isset( $config['code'] ) ) {
			return '';
		}
		if ( ! isset( $config['fetched_at'] ) || ! is_int( $config['fetched_at'] ) || ( time() - $config['fetched_at'] ) > self::MAX_AGE ) {
			return '';
		}
		return self::is_valid_code( $config['code'] ) ? $config['code'] : '';
	}

	public function print_tag() {
		if ( $this->printed ) {
			return;
		}
		if ( is_admin() || is_feed() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_preview() || is_customize_preview() ) {
			return;
		}
		$endpoint_url = get_option( 'bluerails_agent_traffic_endpoint_url', '' );
		$api_key      = get_option( 'bluerails_agent_traffic_api_key', '' );
		if ( empty( $endpoint_url ) || empty( $api_key ) ) {
			return;
		}
		$code = self::printed_code( $this->current_config() );
		if ( '' === $code ) {
			return;
		}
		$this->printed = true;
		echo '<meta name="google-site-verification" content="' . esc_attr( $code ) . '" />' . "\n";
	}

	/**
	 * Asks the page cache plugins that are present to drop the cached homepage, the page Google
	 * reads, so it is rebuilt with or without the tag. Signatures read from each plugin's source
	 * (README, "Search Console verification"). The address is the stored home option with a slash:
	 * WP Super Cache strips exactly that prefix to find the homepage's folder.
	 */
	private static function purge_home() {
		$home  = trailingslashit( (string) get_option( 'home' ) );
		$calls = array();
		if ( function_exists( 'rocket_clean_home' ) ) {
			$calls['WP Rocket'] = function () {
				rocket_clean_home();
			};
		}
		if ( has_action( 'litespeed_purge_url' ) ) {
			$calls['LiteSpeed Cache'] = function () use ( $home ) {
				do_action( 'litespeed_purge_url', $home );
			};
		}
		if ( function_exists( 'w3tc_flush_url' ) ) {
			$calls['W3 Total Cache'] = function () use ( $home ) {
				w3tc_flush_url( $home );
			};
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			$calls['SiteGround Optimizer'] = function () use ( $home ) {
				sg_cachepress_purge_cache( $home );
			};
		}
		if ( function_exists( 'wpsc_delete_url_cache' ) ) {
			$calls['WP Super Cache'] = function () use ( $home ) {
				wpsc_delete_url_cache( $home );
			};
		}
		foreach ( $calls as $name => $call ) {
			try {
				$call();
			} catch ( \Throwable $e ) {
				// A cache plugin's failure must not stop the others or the refresh.
				error_log( 'Bluerails Agent Traffic: ' . $name . ' homepage purge failed: ' . $e->getMessage() );
			}
		}
	}
}
