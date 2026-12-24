<?php
/**
 * PHPUnit bootstrap for the Noxpress tests (Bible §13 «Αυτόματα tests»).
 *
 * Loads the WordPress test library (wp-phpunit), WooCommerce and the
 * plugins under test straight from plugins/ of this repo, then runs their
 * activation hooks once so their tables and options exist. The database of
 * wp-tests-config.php is emptied on every run.
 *
 * tests/bin/install.sh prepares WordPress, WooCommerce and the config file.
 */

$nox_tmp    = getenv( 'NOX_TESTS_TMP' ) ?: '/tmp/noxpress-tests';
$nox_config = $nox_tmp . '/wp-tests-config.php';
if ( ! file_exists( $nox_config ) ) {
	fwrite( STDERR, "Missing $nox_config: run tests/bin/install.sh first.\n" );
	exit( 1 );
}

// Noxpress Core lives once in core/ (Bible §16); the plugins load their copy.
if ( ! file_exists( dirname( __DIR__ ) . '/plugins/revenue-splitter/includes/noxpress-core/loader.php' ) ) {
	fwrite( STDERR, "Missing the Noxpress Core copies: run .github/scripts/sync-core.sh first.\n" );
	exit( 1 );
}

require_once __DIR__ . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

define( 'WP_TESTS_CONFIG_FILE_PATH', $nox_config );
define( 'NOX_REPO', dirname( __DIR__ ) );

$nox_wp_tests = __DIR__ . '/vendor/wp-phpunit/wp-phpunit';
putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . $nox_config );

require_once $nox_wp_tests . '/includes/functions.php';

/** The suite plugins under test, in load order (WooCommerce goes first). */
const NOX_TEST_PLUGINS = array(
	'revenue-splitter',
	'discount-rules',
	'events',
	'gift-cards',
	'login-guard',
	'magic-login',
	'site-bridge',
	'trade-accounts',
);

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require_once WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
		foreach ( NOX_TEST_PLUGINS as $slug ) {
			require_once NOX_REPO . "/plugins/$slug/$slug.php";
		}
	}
);

// Tables and options of WooCommerce and of each plugin, once per run
// (on init, after the Action Scheduler data store is ready).
tests_add_filter(
	'init',
	static function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			wp_roles();
		}
		foreach ( NOX_TEST_PLUGINS as $slug ) {
			do_action( 'activate_' . plugin_basename( NOX_REPO . "/plugins/$slug/$slug.php" ) );
		}
	},
	20
);

require_once $nox_wp_tests . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/class-nox-testcase.php';
