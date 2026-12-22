#!/usr/bin/env bash
# Prepares the WordPress + WooCommerce copy that the PHPUnit tests load
# (Bible §13 «Αυτόματα tests»). Used by the «PHP checks» workflow and locally.
#
#   tests/bin/install.sh <db-name> <db-user> <db-pass> [db-host]
#
# Environment (optional): WP_VERSION (git tag of WordPress/WordPress),
# WC_VERSION (release of woocommerce/woocommerce), NOX_TESTS_TMP (where
# WordPress, WooCommerce and wp-tests-config.php are put).
# Only GitHub is used: wordpress.org is not needed.
set -euo pipefail

DB_NAME=${1:?db name}
DB_USER=${2:?db user}
DB_PASS=${3-}
DB_HOST=${4:-127.0.0.1}
WP_VERSION=${WP_VERSION:-7.2}
WC_VERSION=${WC_VERSION:-11.4.1}
TMP=${NOX_TESTS_TMP:-/tmp/noxpress-tests}
WP_CORE_DIR="$TMP/wordpress"

mkdir -p "$TMP"

if [ ! -f "$WP_CORE_DIR/wp-settings.php" ]; then
	git clone -q --depth 1 -b "$WP_VERSION" https://github.com/WordPress/WordPress.git "$WP_CORE_DIR"
fi

if [ ! -f "$WP_CORE_DIR/wp-content/plugins/woocommerce/woocommerce.php" ]; then
	curl -fsSL --retry 3 -o "$TMP/woocommerce.zip" \
		"https://github.com/woocommerce/woocommerce/releases/download/$WC_VERSION/woocommerce.zip"
	unzip -q -o "$TMP/woocommerce.zip" -d "$WP_CORE_DIR/wp-content/plugins"
	rm -f "$TMP/woocommerce.zip"
fi

# The test database is emptied by every run: never point this at a real site.
cat > "$TMP/wp-tests-config.php" <<EOF
<?php
define( 'ABSPATH', '$WP_CORE_DIR/' );
define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );
define( 'DB_NAME', '$DB_NAME' );
define( 'DB_USER', '$DB_USER' );
define( 'DB_PASSWORD', '$DB_PASS' );
define( 'DB_HOST', '$DB_HOST' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Noxpress tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
\$table_prefix = 'wptests_';
EOF

# Fresh random salts for this test copy only (Login Guard needs real salts
# for 2FA; they are never used anywhere else).
for k in AUTH_KEY SECURE_AUTH_KEY LOGGED_IN_KEY NONCE_KEY AUTH_SALT SECURE_AUTH_SALT LOGGED_IN_SALT NONCE_SALT; do
	echo "define( '$k', '$(openssl rand -hex 32)' );" >> "$TMP/wp-tests-config.php"
done

echo "WordPress $WP_VERSION and WooCommerce $WC_VERSION ready in $TMP"
