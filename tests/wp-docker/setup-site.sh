#!/usr/bin/env bash
# BLUE-2815 real-WordPress proof, part 1: one WordPress site in docker, as a hotel runs it.
#
#   bash tests/wp-docker/setup-site.sh <74|83> <path to bluerails-agent-traffic.zip>
#
# Official images only: wordpress:php7.4-apache / php8.3-apache, wordpress:cli-php*, mysql:8.0,
# python:3.12-alpine for the mock Discovery server (mock_server.py). WP_DEBUG on (so the plugin may
# use plain http to the mock), WP_DEBUG_LOG on, WP_DEBUG_DISPLAY off. Apache listens on the same
# port inside the container as on the host, so WordPress's own WP-cron loopback request works.
# Installs WP Super Cache (page cache switched on through its own settings form, as an admin does),
# Yoast SEO with its own Google verification code, then the release zip, then the plugin's key and
# endpoint pointing at the mock. Test-only; tests/ is not in the release zip.
set -euo pipefail

V="${1:?usage: setup-site.sh <74|83> <zip>}"
ZIP="${2:?usage: setup-site.sh <74|83> <zip>}"
case "$V" in 74) PHP=7.4 ;; 83) PHP=8.3 ;; *) echo "PHP must be 74 or 83" >&2; exit 2 ;; esac

HERE="$(cd "$(dirname "$0")" && pwd)"
ZIPDIR="$(cd "$(dirname "$ZIP")" && pwd)"
ZIPNAME="$(basename "$ZIP")"
NET=bt2815
DB=bt2815-db
MOCK=bt2815-mock
WP="bt2815-wp$V"
PORT="80$V"
URL="http://localhost:$PORT"
DBENV=(-e WORDPRESS_DB_HOST=$DB -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=pw -e "WORDPRESS_DB_NAME=wp$V")

wpcli() {
	docker run --rm --user 33:33 -e HOME=/tmp --network $NET --volumes-from "$WP" "${DBENV[@]}" \
		-e WORDPRESS_DEBUG=1 -v "$ZIPDIR":/zips:ro "wordpress:cli-php$PHP" wp "$@"
}

docker network inspect $NET >/dev/null 2>&1 || docker network create $NET >/dev/null
if ! docker ps --format '{{.Names}}' | grep -qx $DB; then
	docker run -d --name $DB --network $NET -e MYSQL_ROOT_PASSWORD=pw mysql:8.0 >/dev/null
fi
until docker exec $DB mysql -uroot -ppw -e 'SELECT 1' >/dev/null 2>&1; do sleep 2; done
docker exec $DB mysql -uroot -ppw -e "DROP DATABASE IF EXISTS wp$V; CREATE DATABASE wp$V" 2>/dev/null
if ! docker ps --format '{{.Names}}' | grep -qx $MOCK; then
	docker run -d --name $MOCK --network $NET -p 8099:8080 -v "$HERE":/srv:ro python:3.12-alpine \
		python3 /srv/mock_server.py >/dev/null
fi

docker rm -f "$WP" >/dev/null 2>&1 || true
docker volume rm "bt2815-wp$V-html" >/dev/null 2>&1 || true
docker run -d --name "$WP" --network $NET -p "$PORT:$PORT" -v "bt2815-wp$V-html":/var/www/html "${DBENV[@]}" \
	-e WORDPRESS_DEBUG=1 \
	-e "WORDPRESS_CONFIG_EXTRA=define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false );" \
	"wordpress:php$PHP-apache" bash -c "sed -i 's/^Listen 80\$/Listen $PORT/' /etc/apache2/ports.conf \
		&& sed -i 's/<VirtualHost \*:80>/<VirtualHost *:$PORT>/' /etc/apache2/sites-available/000-default.conf \
		&& exec docker-entrypoint.sh apache2-foreground" >/dev/null
until docker exec "$WP" test -f /var/www/html/wp-config.php 2>/dev/null; do sleep 1; done
until curl -s -o /dev/null "$URL/wp-login.php"; do sleep 1; done

wpcli core install --url="$URL" --title="Proof Hotel PHP $PHP" --admin_user=admin --admin_password=admin-2815 \
	--admin_email=proof@example.test --skip-email
if [ "$(wpcli core version)" != "7.1.5" ]; then
	wpcli core update --version=7.1.5 --force
	wpcli core update-db
fi
wpcli rewrite structure '/%postname%/'
wpcli plugin install wp-super-cache wordpress-seo --activate
wpcli eval 'WPSEO_Options::set( "googleverify", "AgencyYoastCode_tUv0123456789wxyzABCDEF" );'

# WP Super Cache: "Caching On" on its Easy tab, through the real admin form.
CJ="$(mktemp)"
curl -s -o /dev/null -c "$CJ" -b "$CJ" "$URL/wp-login.php"
curl -s -o /dev/null -c "$CJ" -b "$CJ" --data-urlencode log=admin --data-urlencode pwd=admin-2815 \
	-d 'wp-submit=Log+In&testcookie=1' "$URL/wp-login.php"
NONCE="$(curl -s -b "$CJ" "$URL/wp-admin/options-general.php?page=wpsupercache&tab=easy" \
	| grep -o 'name="_wpnonce" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//')"
curl -s -o /dev/null -b "$CJ" -c "$CJ" -d "action=easysetup&wp_cache_easy_on=1&_wpnonce=$NONCE" \
	"$URL/wp-admin/options-general.php?page=wpsupercache&tab=easy"
rm -f "$CJ"

# Homepage before our plugin: Yoast's tag, WP Super Cache serving it (second fetch).
curl -s -o /dev/null "$URL/"
curl -s "$URL/" >"$HERE/out/wp$V-home-before-plugin.html"

wpcli plugin install "/zips/$ZIPNAME" --activate
wpcli option update bluerails_agent_traffic_endpoint_url "http://$MOCK:8080/api/agent-traffic-ingest"
wpcli option update bluerails_agent_traffic_api_key bak_test_2815

echo "== $WP ready at $URL"
docker exec "$WP" php -r 'echo "PHP ", PHP_VERSION, "\n";'
wpcli core version --extra | head -1
wpcli plugin list --fields=name,status,version
wpcli eval 'global $cache_enabled, $super_cache_enabled, $cache_rebuild_files; echo "WP Super Cache: cache_enabled=", var_export( $cache_enabled, true ), " super_cache_enabled=", var_export( $super_cache_enabled, true ), " rebuild_files=", var_export( (bool) $cache_rebuild_files, true ), " WP_CACHE=", var_export( defined( "WP_CACHE" ) && WP_CACHE, true ), "\n";'
