<?php
/**
 * Search Console verification tag (BLUE-2815): Bluerails_Search_Console_Verification fetches its
 * config in the background, caches it, prints one verification meta tag only when Bluerails switched
 * it on, and purges the homepage from page caches only when what it prints changes.
 *
 * Plain PHP with minimal WordPress stubs: options, transients and cron live in arrays,
 * wp_remote_get returns whatever the test queued, and the five cache plugins' purge calls are
 * recorded.
 *
 * Run:  php tests/test-search-console-verification.php
 * Exits 0 on all-pass, 1 on any failure.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'BLUERAILS_AGENT_TRAFFIC_VERSION', '9.9.9-test' );

ini_set( 'error_log', tempnam( sys_get_temp_dir(), 'gsc-test-log' ) );

class WP_Error {}

function reset_state( $opts = null ) {
	$GLOBALS['opts']        = null === $opts ? array(
		'home'                                 => 'https://www.hotel.example',
		'bluerails_agent_traffic_endpoint_url' => 'https://discovery.bluerails.com/api/agent-traffic-ingest',
		'bluerails_agent_traffic_api_key'      => 'bak_test',
	) : $opts;
	$GLOBALS['transients']  = array();
	$GLOBALS['scheduled']   = array();
	$GLOBALS['requests']    = array();
	$GLOBALS['response']    = null;
	$GLOBALS['purges']      = array();
	$GLOBALS['context']     = '';
	$GLOBALS['litespeed']   = true;
	$GLOBALS['rocket_fail'] = false;
}
reset_state();

function add_action() {}
function has_action( $hook ) { return 'litespeed_purge_url' === $hook && $GLOBALS['litespeed']; }
function do_action( $hook, ...$args ) { $GLOBALS['purges'][] = array( $hook, $args[0] ); }
function is_admin() { return 'admin' === $GLOBALS['context']; }
function is_feed() { return 'feed' === $GLOBALS['context']; }
function wp_doing_ajax() { return 'ajax' === $GLOBALS['context']; }
function wp_doing_cron() { return 'cron' === $GLOBALS['context']; }
function is_preview() { return 'preview' === $GLOBALS['context']; }
function is_customize_preview() { return 'customize' === $GLOBALS['context']; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function home_url( $path = '' ) { return $GLOBALS['opts']['home'] . $path; }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['opts'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['opts'][ $name ] ); return true; }
function get_transient( $name ) { return isset( $GLOBALS['transients'][ $name ] ) ? $GLOBALS['transients'][ $name ]['value'] : false; }
function set_transient( $name, $value, $ttl ) { $GLOBALS['transients'][ $name ] = array( 'value' => $value, 'ttl' => $ttl ); return true; }
function delete_transient( $name ) { unset( $GLOBALS['transients'][ $name ] ); return true; }
function wp_next_scheduled( $hook ) { return in_array( $hook, $GLOBALS['scheduled'], true ) ? time() : false; }
function wp_schedule_single_event( $ts, $hook ) { $GLOBALS['scheduled'][] = $hook; return true; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function wp_remote_get( $url, $args ) {
	$GLOBALS['requests'][] = array( 'url' => $url, 'args' => $args );
	return $GLOBALS['response'];
}
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }

// The five page caches' public purge calls, as their own source defines them.
function rocket_clean_home( $lang = '' ) {
	if ( $GLOBALS['rocket_fail'] ) {
		throw new RuntimeException( 'rocket exploded' );
	}
	$GLOBALS['purges'][] = array( 'rocket_clean_home', $lang );
}
function w3tc_flush_url( $url, $extras = null ) { $GLOBALS['purges'][] = array( 'w3tc_flush_url', $url ); }
function sg_cachepress_purge_cache( $url = false ) { $GLOBALS['purges'][] = array( 'sg_cachepress_purge_cache', $url ); }
function wpsc_delete_url_cache( $url ) { $GLOBALS['purges'][] = array( 'wpsc_delete_url_cache', $url ); }

require __DIR__ . '/../includes/class-bluerails-search-console-verification.php';

$failures = 0;
function check( $label, $passed ) {
	global $failures;
	if ( ! $passed ) {
		$failures++;
	}
	printf( "[%s] %s\n", $passed ? 'PASS' : 'FAIL', $label );
}

function module() {
	$reflection = new ReflectionClass( 'Bluerails_Search_Console_Verification' );
	return $reflection->newInstanceWithoutConstructor();
}

function head( $m = null ) {
	ob_start();
	( $m ? $m : module() )->print_tag();
	return ob_get_clean();
}

function on_config( $code, $age = 0 ) {
	return array( 'enabled' => true, 'code' => $code, 'fetched_at' => time() - $age );
}

function respond( $code, $body ) {
	$GLOBALS['response'] = array( 'code' => $code, 'body' => is_string( $body ) ? $body : json_encode( $body ) );
}

const T = 'bluerails_gsc_verification';
const LAST = 'bluerails_gsc_verification_last';

$code_a = 'Xq3vT9mW2pLr7sKd0fGh5jNc8bYa1eZu4iOw6tRs-_A';
$code_b = 'Bxw7_Q-3vN0pLr2sTt9yZ1aC5dE8fG4hJ6kM0nP2qR4';
$tag_a  = '<meta name="google-site-verification" content="' . $code_a . '" />' . "\n";
$home   = 'https://www.hotel.example/';
$all_purges = array(
	array( 'rocket_clean_home', '' ),
	array( 'litespeed_purge_url', $home ),
	array( 'w3tc_flush_url', $home ),
	array( 'sg_cachepress_purge_cache', $home ),
	array( 'wpsc_delete_url_cache', $home ),
);

// --- config URL -------------------------------------------------------------------------------
check(
	'config URL sits on the ingest host and carries the site address, URL-encoded',
	'https://discovery.bluerails.com/api/search-console-verification?site=https%3A%2F%2Fwww.hotel.example%2F'
		=== Bluerails_Search_Console_Verification::config_url( 'https://discovery.bluerails.com/api/agent-traffic-ingest', 'https://www.hotel.example/' )
);
check(
	'config URL encodes a path, query characters and a non-ASCII host in the site address',
	'https://d.example/api/search-console-verification?site=https%3A%2F%2Fh%C3%B6tel.example%2Fde%2F%3Fa%3D1%26b%3D2'
		=== Bluerails_Search_Console_Verification::config_url( 'https://d.example/x', 'https://hötel.example/de/?a=1&b=2' )
);
check( 'config URL keeps a non-default port', 0 === strpos( (string) Bluerails_Search_Console_Verification::config_url( 'https://d.example:8443/api/agent-traffic-ingest', 'x' ), 'https://d.example:8443/api/search-console-verification?site=' ) );
check( 'plain http is refused when WP_DEBUG is off (the API key would travel in clear)', null === Bluerails_Search_Console_Verification::config_url( 'http://d.example/api/agent-traffic-ingest', 'x' ) );
check( 'plain http is allowed only with WP_DEBUG on', 'http://mock:8080/api/search-console-verification?site=x' === Bluerails_Search_Console_Verification::config_url( 'http://mock:8080/api/agent-traffic-ingest', 'x', true ) );
check( 'no config URL for an empty endpoint', null === Bluerails_Search_Console_Verification::config_url( '', 'x' ) );
check( 'no config URL for a non-http endpoint', null === Bluerails_Search_Console_Verification::config_url( 'ftp://d.example/a', 'x' ) );

// --- parser: accept / refuse table ------------------------------------------------------------
$accept = array(
	'Google-style 43-character code' => $code_a,
	'shortest allowed (20)'          => str_repeat( 'a', 20 ),
	'longest allowed (100)'          => str_repeat( 'Z', 100 ),
	'dash and underscore'            => 'abc-def_ghi-jkl_mno-pq',
);
foreach ( $accept as $label => $code ) {
	$parsed = Bluerails_Search_Console_Verification::parse_config( array( 'enabled' => true, 'code' => $code ) );
	check( "accepts: $label", array( 'enabled' => true, 'code' => $code ) === $parsed );
}
$refuse = array(
	'19 characters'                     => array( 'enabled' => true, 'code' => str_repeat( 'a', 19 ) ),
	'101 characters'                    => array( 'enabled' => true, 'code' => str_repeat( 'a', 101 ) ),
	'valid code plus a trailing newline' => array( 'enabled' => true, 'code' => $code_a . "\n" ),
	'leading space'                     => array( 'enabled' => true, 'code' => ' ' . $code_a ),
	'space inside'                      => array( 'enabled' => true, 'code' => 'abcdefghij klmnopqrst' ),
	'a double quote'                    => array( 'enabled' => true, 'code' => $code_a . '"' ),
	'a <'                               => array( 'enabled' => true, 'code' => $code_a . '<' ),
	'a >'                               => array( 'enabled' => true, 'code' => $code_a . '>' ),
	'"><script> injection'              => array( 'enabled' => true, 'code' => '"><script>alert(1)</script>' ),
	'a dot'                             => array( 'enabled' => true, 'code' => 'abcdefghij.klmnopqrst' ),
	'a non-ASCII letter'                => array( 'enabled' => true, 'code' => 'abcdefghijklmnopqrsté' ),
	'code is an integer'                => array( 'enabled' => true, 'code' => 12345678901234567890 ),
	'code is an array'                  => array( 'enabled' => true, 'code' => array( $code_a ) ),
	'code is null'                      => array( 'enabled' => true, 'code' => null ),
	'code missing'                      => array( 'enabled' => true ),
	'enabled is the string "true"'      => array( 'enabled' => 'true', 'code' => $code_a ),
	'enabled is 1'                      => array( 'enabled' => 1, 'code' => $code_a ),
	'enabled is false with a valid code' => array( 'enabled' => false, 'code' => $code_a ),
	'enabled missing'                   => array( 'code' => $code_a ),
	'body is null (not JSON)'           => null,
	'body is a string'                  => 'enabled',
	'body is a list'                    => array( true, $code_a ),
);
foreach ( $refuse as $label => $body ) {
	check( "refuses: $label", array( 'enabled' => false ) === Bluerails_Search_Console_Verification::parse_config( $body ) );
}

// --- refresh: the request ---------------------------------------------------------------------
reset_state();
respond( 200, array( 'enabled' => true, 'code' => $code_a ) );
module()->refresh_config();
$req = $GLOBALS['requests'][0];
check( 'refresh asks for this site by its home address', 'https://discovery.bluerails.com/api/search-console-verification?site=https%3A%2F%2Fwww.hotel.example%2F' === $req['url'] );
check(
	'refresh sends the bearer key, Accept JSON and the plugin version header',
	array(
		'Authorization'              => 'Bearer bak_test',
		'Accept'                     => 'application/json',
		'X-Bluerails-Plugin-Version' => '9.9.9-test',
	) === $req['args']['headers']
);
check( 'refresh follows no redirect, reads at most 4 KB, waits at most 5 s, verifies TLS', 0 === $req['args']['redirection'] && 4096 === $req['args']['limit_response_size'] && 5 === $req['args']['timeout'] && true === $req['args']['sslverify'] );
check( 'a 200 "on" is cached for an hour with when it was fetched', 3600 === $GLOBALS['transients'][ T ]['ttl'] && $code_a === $GLOBALS['transients'][ T ]['value']['code'] && abs( time() - $GLOBALS['transients'][ T ]['value']['fetched_at'] ) < 5 );
check( 'a 200 "on" is kept as the last good config', $code_a === $GLOBALS['opts'][ LAST ]['code'] );

// --- refresh: status handling -----------------------------------------------------------------
// Only Bluerails' own answers switch off: 400 (bad site), 401 (bad key), or a 200 JSON object.
foreach ( array( 400, 401 ) as $status ) {
	reset_state();
	$GLOBALS['opts'][ LAST ] = on_config( $code_a );
	respond( $status, '{"error":"x"}' );
	module()->refresh_config();
	check( "a $status stores off (transient and last good)", false === $GLOBALS['transients'][ T ]['value']['enabled'] && 3600 === $GLOBALS['transients'][ T ]['ttl'] && false === $GLOBALS['opts'][ LAST ]['enabled'] );
}
// A WAF's 403, a deploy without the route (404), 5xx, redirects, rate limits: not a decision.
foreach ( array( 403, 404, 500, 502, 503, 302, 429, 405 ) as $status ) {
	reset_state();
	$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
	respond( $status, '<html>error page</html>' );
	module()->refresh_config();
	check( "a $status keeps the last good code and retries in five minutes", 300 === $GLOBALS['transients'][ T ]['ttl'] && $code_a === $GLOBALS['transients'][ T ]['value']['code'] && $code_a === $GLOBALS['opts'][ LAST ]['code'] );
}
reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
$GLOBALS['response']     = new WP_Error();
module()->refresh_config();
check( 'a network error keeps the last good code and retries in five minutes', 300 === $GLOBALS['transients'][ T ]['ttl'] && $code_a === $GLOBALS['transients'][ T ]['value']['code'] );
check( 'a kept config keeps its original fetch time (age counts from the last success)', time() - 3600 === $GLOBALS['transients'][ T ]['value']['fetched_at'] );

reset_state();
respond( 503, '' );
module()->refresh_config();
check( 'a 5xx with no last good config: off for five minutes, nothing stored as last good', false === $GLOBALS['transients'][ T ]['value']['enabled'] && 300 === $GLOBALS['transients'][ T ]['ttl'] && ! isset( $GLOBALS['opts'][ LAST ] ) );

$not_answers = array(
	'an HTML page'                              => '<html>proxy or security plugin page</html>',
	'JSON cut at the size cap'                  => '{"enabled": true, "code": "' . substr( $code_a, 0, 10 ),
	'an empty body'                             => '',
	'the JSON literal null'                     => 'null',
	'a JSON string'                             => '"maintenance"',
	'a JSON number'                             => '1',
);
foreach ( $not_answers as $label => $raw ) {
	reset_state();
	$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
	respond( 200, $raw );
	module()->refresh_config();
	check( "a 200 with $label (not a JSON object) keeps the last good code and retries in five minutes", 300 === $GLOBALS['transients'][ T ]['ttl'] && $code_a === $GLOBALS['transients'][ T ]['value']['code'] && $code_a === $GLOBALS['opts'][ LAST ]['code'] );
}
foreach ( array( 'an empty object' => '{}', 'enabled false' => '{"enabled":false}', 'enabled "true" as a string' => '{"enabled":"true","code":"' . $code_a . '"}', 'no code' => '{"enabled":true}' ) as $label => $raw ) {
	reset_state();
	$GLOBALS['opts'][ LAST ] = on_config( $code_a );
	respond( 200, $raw );
	module()->refresh_config();
	check( "a 200 JSON object with $label is Bluerails speaking: stores off", false === $GLOBALS['opts'][ LAST ]['enabled'] && 3600 === $GLOBALS['transients'][ T ]['ttl'] );
}

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a );
respond( 200, array( 'enabled' => true, 'code' => '"><script>alert(1)</script>' ) );
module()->refresh_config();
check( 'a 200 with a malformed code stores off', false === $GLOBALS['opts'][ LAST ]['enabled'] && '' === head() );

reset_state( array( 'home' => 'https://www.hotel.example', 'bluerails_agent_traffic_endpoint_url' => 'http://discovery.bluerails.com/api/agent-traffic-ingest', 'bluerails_agent_traffic_api_key' => 'bak_test' ) );
module()->refresh_config();
check( 'an http endpoint: no request, the key is never sent, off', 0 === count( $GLOBALS['requests'] ) && false === $GLOBALS['transients'][ T ]['value']['enabled'] );

reset_state( array( 'home' => 'https://www.hotel.example', 'bluerails_agent_traffic_endpoint_url' => 'https://discovery.bluerails.com/api/agent-traffic-ingest' ) );
module()->refresh_config();
check( 'no API key: no request, off', 0 === count( $GLOBALS['requests'] ) && false === $GLOBALS['transients'][ T ]['value']['enabled'] );

// --- freshness --------------------------------------------------------------------------------
check( 'a code fetched six days ago still prints', $code_a === Bluerails_Search_Console_Verification::printed_code( on_config( $code_a, 6 * 86400 ) ) );
check( 'a code fetched more than seven days ago reads as off', '' === Bluerails_Search_Console_Verification::printed_code( on_config( $code_a, 7 * 86400 + 60 ) ) );
check( 'a config without fetched_at reads as off', '' === Bluerails_Search_Console_Verification::printed_code( array( 'enabled' => true, 'code' => $code_a ) ) );
check( 'a config whose fetched_at is not an integer reads as off', '' === Bluerails_Search_Console_Verification::printed_code( array( 'enabled' => true, 'code' => $code_a, 'fetched_at' => (string) time() ) ) );

// --- page view --------------------------------------------------------------------------------
reset_state();
$out = head();
check( 'first page view: nothing printed, one refresh scheduled, no request while the visitor waits', '' === $out && array( 'bluerails_gsc_refresh_verification' ) === $GLOBALS['scheduled'] && 0 === count( $GLOBALS['requests'] ) );
head();
check( 'a second page view does not schedule a second refresh', 1 === count( $GLOBALS['scheduled'] ) );

reset_state();
set_transient( T, on_config( $code_a ), 3600 );
$m = module();
check( 'on: exactly the one meta tag, nothing else', $tag_a === head( $m ) );
check( 'on: a second wp_head in the same page prints nothing more', '' === head( $m ) );
check( 'on: no request and no refresh scheduled on the page view', 0 === count( $GLOBALS['requests'] ) && array() === $GLOBALS['scheduled'] );

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a );
check( 'expired cache: the last good code still prints, one refresh scheduled, no request', $tag_a === head() && 1 === count( $GLOBALS['scheduled'] ) && 0 === count( $GLOBALS['requests'] ) );

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 8 * 86400 );
check( 'expired cache with a last good code older than seven days: nothing printed, refresh scheduled', '' === head() && 1 === count( $GLOBALS['scheduled'] ) );

reset_state();
set_transient( T, array( 'enabled' => true, 'code' => '"><script>alert(1)</script>', 'fetched_at' => time() ), 3600 );
check( 'a malformed code already in the cache is never printed', '' === head() );

reset_state();
set_transient( T, array( 'enabled' => false, 'fetched_at' => time() ), 3600 );
check( 'off: nothing printed', '' === head() );

reset_state( array( 'home' => 'https://www.hotel.example' ) );
set_transient( T, on_config( $code_a ), 3600 );
check( 'plugin not configured: nothing printed even with a cached code', '' === head() );

foreach ( array( 'admin', 'feed', 'ajax', 'cron', 'preview', 'customize' ) as $request_kind ) {
	reset_state();
	set_transient( T, on_config( $code_a ), 3600 );
	$GLOBALS['context'] = $request_kind;
	check( "not printed in $request_kind requests", '' === head() );
}

// --- cache purge: only when what is printed changes -------------------------------------------
reset_state();
respond( 200, array( 'enabled' => true, 'code' => $code_a ) );
module()->refresh_config();
check( 'off -> on: the homepage is purged once in each of the five page caches', $all_purges === $GLOBALS['purges'] );

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
respond( 200, array( 'enabled' => true, 'code' => $code_a ) );
module()->refresh_config();
check( 'on -> same code: no purge', array() === $GLOBALS['purges'] );

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
respond( 200, array( 'enabled' => true, 'code' => $code_b ) );
module()->refresh_config();
check( 'code A -> code B: purge', $all_purges === $GLOBALS['purges'] );

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
respond( 200, array( 'enabled' => false ) );
module()->refresh_config();
check( 'on -> off: purge', $all_purges === $GLOBALS['purges'] );

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
respond( 401, '' );
module()->refresh_config();
check( 'on -> 401: purge', $all_purges === $GLOBALS['purges'] );

reset_state();
$GLOBALS['opts'][ LAST ] = array( 'enabled' => false, 'fetched_at' => time() - 3600 );
respond( 200, array( 'enabled' => false ) );
module()->refresh_config();
check( 'off -> off: no purge', array() === $GLOBALS['purges'] );

reset_state();
respond( 404, '' );
module()->refresh_config();
check( 'never on -> 404: no purge', array() === $GLOBALS['purges'] );

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
respond( 500, '' );
module()->refresh_config();
check( 'on -> 500 (kept): no purge', array() === $GLOBALS['purges'] );

foreach ( array( 403, 404 ) as $status ) {
	reset_state();
	$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
	respond( $status, '<html>error page</html>' );
	module()->refresh_config();
	check( "on -> $status (kept): no purge, the tag still prints", array() === $GLOBALS['purges'] && $tag_a === head() );
}

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 3600 );
respond( 200, '<html>proxy page</html>' );
module()->refresh_config();
check( 'on -> 200 that is not JSON (kept): no purge, the tag still prints', array() === $GLOBALS['purges'] && $tag_a === head() );

reset_state();
$GLOBALS['opts'][ LAST ] = on_config( $code_a, 8 * 86400 );
respond( 200, array( 'enabled' => true, 'code' => $code_a ) );
module()->refresh_config();
check( 'stale (printing nothing) -> same code fresh again: purge, the tag comes back', $all_purges === $GLOBALS['purges'] );

reset_state();
$GLOBALS['litespeed'] = false;
respond( 200, array( 'enabled' => true, 'code' => $code_a ) );
module()->refresh_config();
check( 'LiteSpeed absent (no litespeed_purge_url action): its purge is not fired', 4 === count( $GLOBALS['purges'] ) && ! in_array( 'litespeed_purge_url', array_column( $GLOBALS['purges'], 0 ), true ) );

reset_state();
$GLOBALS['rocket_fail'] = true;
respond( 200, array( 'enabled' => true, 'code' => $code_a ) );
module()->refresh_config();
check( 'one cache plugin throwing: the other four still purge and the code is stored', 4 === count( $GLOBALS['purges'] ) && $code_a === $GLOBALS['opts'][ LAST ]['code'] );

reset_state();
set_transient( T, on_config( $code_a ), 3600 );
$GLOBALS['opts'][ LAST ] = on_config( $code_a );
Bluerails_Search_Console_Verification::clear_cache();
check( 'changing the key or endpoint clears both caches and purges, since the tag stops printing', false === get_transient( T ) && false === get_option( LAST ) && $all_purges === $GLOBALS['purges'] );

reset_state();
$GLOBALS['opts'][ LAST ] = array( 'enabled' => false, 'fetched_at' => time() );
Bluerails_Search_Console_Verification::clear_cache();
check( 'changing the key with nothing printed: no purge', array() === $GLOBALS['purges'] );

reset_state();
set_transient( T, on_config( $code_a ), 3600 );
for ( $i = 0; $i < 3; $i++ ) {
	head();
}
check( 'page views never purge and never fetch', array() === $GLOBALS['purges'] && 0 === count( $GLOBALS['requests'] ) );

// Last: REST_REQUEST cannot be undefined again once defined.
reset_state();
set_transient( T, on_config( $code_a ), 3600 );
define( 'REST_REQUEST', true );
check( 'not printed in REST requests', '' === head() );

printf( "\n%d failure(s)\n", $failures );
exit( $failures > 0 ? 1 : 0 );
