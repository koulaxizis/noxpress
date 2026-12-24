#!/usr/bin/env bash
# Builds the throwaway WordPress + WooCommerce shop that the e2e smoke tests
# run against (Bible §13 «Δοκιμές e2e»). Used by the «E2E smoke» workflow and
# locally. Only GitHub is used: wordpress.org is not needed.
#
#   tests/e2e/bin/setup-site.sh
#
# Environment:
#   NOX_E2E_TMP      where WordPress, wp-cli and the debug log go (default /tmp/noxpress-e2e)
#   NOX_E2E_THEME    storefront (classic cart and checkout) or twentytwentyfive (block cart and checkout)
#   NOX_E2E_URL      address the PHP server will listen on (default http://127.0.0.1:8881)
#   NOX_E2E_PHP      PHP command for wp-cli (default php)
#   DB_NAME, DB_USER, DB_PASS, DB_HOST   an empty database the tests may wipe (never a real site's)
#   WP_VERSION, WC_VERSION, SF_VERSION, WPCLI_VERSION   versions to download
set -euo pipefail

HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$HERE/../../.." && pwd)
TMP=${NOX_E2E_TMP:-/tmp/noxpress-e2e}
THEME=${NOX_E2E_THEME:-storefront}
URL=${NOX_E2E_URL:-http://127.0.0.1:8881}
PHP=${NOX_E2E_PHP:-php}
DB_NAME=${DB_NAME:?DB_NAME}
DB_USER=${DB_USER:?DB_USER}
DB_PASS=${DB_PASS-}
DB_HOST=${DB_HOST:-127.0.0.1}
WP_VERSION=${WP_VERSION:-7.2}
WC_VERSION=${WC_VERSION:-11.4.1}
SF_VERSION=${SF_VERSION:-4.6.2}
WPCLI_VERSION=${WPCLI_VERSION:-2.12.0}
WP_DIR="$TMP/wordpress"

mkdir -p "$TMP/cache"

if [ ! -f "$TMP/cache/wp-$WP_VERSION/wp-settings.php" ]; then
	rm -rf "$TMP/cache/wp-$WP_VERSION"
	git -c advice.detachedHead=false clone -q --depth 1 -b "$WP_VERSION" https://github.com/WordPress/WordPress.git "$TMP/cache/wp-$WP_VERSION"
	rm -rf "$TMP/cache/wp-$WP_VERSION/.git"
fi
fetch() { [ -s "$2" ] || curl -fsSL --retry 3 -o "$2" "$1"; }
fetch "https://github.com/woocommerce/woocommerce/releases/download/$WC_VERSION/woocommerce.zip" "$TMP/cache/woocommerce-$WC_VERSION.zip"
fetch "https://github.com/wp-cli/wp-cli/releases/download/v$WPCLI_VERSION/wp-cli-$WPCLI_VERSION.phar" "$TMP/cache/wp-cli-$WPCLI_VERSION.phar"
if [ "$THEME" = storefront ]; then
	fetch "https://github.com/woocommerce/storefront/releases/download/$SF_VERSION/storefront.zip" "$TMP/cache/storefront-$SF_VERSION.zip"
fi

# A fresh copy every time, so no state from an earlier run leaks in.
rm -rf "$WP_DIR"
cp -R "$TMP/cache/wp-$WP_VERSION" "$WP_DIR"
unzip -q -o "$TMP/cache/woocommerce-$WC_VERSION.zip" -d "$WP_DIR/wp-content/plugins"
if [ "$THEME" = storefront ]; then
	unzip -q -o "$TMP/cache/storefront-$SF_VERSION.zip" -d "$WP_DIR/wp-content/themes"
fi
cp "$TMP/cache/wp-cli-$WPCLI_VERSION.phar" "$TMP/wp-cli.phar"
# Every plugin of the suite is copied (never linked); the runner activates them one at a time.
for d in "$ROOT"/plugins/*/; do cp -R "$d" "$WP_DIR/wp-content/plugins/"; done
# Noxpress Core has one source, core/: copy it into every plugin, as release.yml does.
bash "$ROOT/.github/scripts/sync-core.sh" "$WP_DIR/wp-content/plugins"
# Router for the PHP built-in server (pretty permalinks) and the test-only must-use plugin.
cp "$HERE/router.php" "$TMP/router.php"
mkdir -p "$WP_DIR/wp-content/mu-plugins"
cp "$HERE/mu-e2e.php" "$WP_DIR/wp-content/mu-plugins/noxpress-e2e.php"

wp() { $PHP "$TMP/wp-cli.phar" --path="$WP_DIR" --allow-root "$@"; }

wp config create --skip-check --force --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASS" --dbhost="$DB_HOST" --extra-php <<PHP
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$TMP/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'SCRIPT_DEBUG', false );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'WP_AUTO_UPDATE_CORE', false );
PHP

# Empty the test database (mysqldump and the mysql client are not needed).
$PHP -r '
	list( , $host, $user, $pass, $name ) = $argv;
	$db = new mysqli( $host, $user, $pass );
	$n  = str_replace( "`", "", $name );
	$db->query( "DROP DATABASE IF EXISTS `$n`" ) && $db->query( "CREATE DATABASE `$n` DEFAULT CHARACTER SET utf8mb4" ) || exit( 1 );' \
	-- "$DB_HOST" "$DB_USER" "$DB_PASS" "$DB_NAME"
wp core install --url="$URL" --title="Noxpress e2e" --admin_user=admin --admin_password=admin \
	--admin_email=admin@example.org --skip-email >/dev/null
wp option update home "$URL" >/dev/null
wp option update siteurl "$URL" >/dev/null
wp plugin activate woocommerce >/dev/null
wp theme activate "$THEME" >/dev/null
wp rewrite structure '/%postname%/' >/dev/null
wp option update blog_public 0 >/dev/null
wp option update show_avatars 0 >/dev/null

# The shop, the product and the test payment: everything a smoke test needs.
wp eval-file "$HERE/setup-shop.php" "$THEME" 2>/dev/null
wp rewrite flush >/dev/null

: > "$TMP/debug.log"
echo "Site ready: $URL ($THEME, WordPress $WP_VERSION, WooCommerce $WC_VERSION)"
