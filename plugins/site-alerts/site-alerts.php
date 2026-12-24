<?php
/**
 * Plugin Name:          Site Alerts
 * Plugin URI:           https://noxpress.tech
 * Description:          Το ίδιο το site σού στέλνει email όταν κάτι δεν πάει καλά: καμία παραγγελία για μέρες, απότομη πτώση επισκεπτών, αποτυχημένες προγραμματισμένες εργασίες, σφάλματα συγχρονισμού, παλιά αντίγραφα ασφαλείας ή νέα σφάλματα PHP. Ένα email όταν κάτι αλλάζει, όχι κάθε ώρα, και ένα όταν επανέλθει.
 * Version:              1.0.0
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Author:               Christos Koulaxizis
 * Author URI:           https://koulaxizis.gr
 * License:              MIT
 * License URI:          https://opensource.org/licenses/MIT
 * Donate URI:           https://noxpress.tech/support/
 * Update URI:           https://noxpress.tech/updates/site-alerts
 * Text Domain:          site-alerts
 * Domain Path:          /languages
 *
 * Noxpress ecosystem (noxpress.tech) — design standard: Noxpress_bible.md.
 * Reference implementation: Revenue Splitter.
 *
 * Dispatch map:
 *  - site-alerts.php → bootstrap only (constants, requires, init wiring)
 *  - SAL_Lang      → EN dictionary + gettext filter (rs_lang, Bible §9)
 *  - SAL_Settings  → the sal_settings option, strict validation
 *  - SAL_Checks    → the checks: each one is available only when its
 *                    source exists (WooCommerce, Koko Analytics, Action
 *                    Scheduler, Book Feed, Data Migrator / UpdraftPlus,
 *                    the Core's PHP error reader); filter
 *                    noxpress_alert_checks for other plugins
 *  - SAL_Engine    → runs the checks, keeps their state, decides which
 *                    email goes out (never the same alert twice), sends
 *                    with wp_mail(), remembers the last run and mail
 *  - SAL_Admin_UI  → menu, status table, settings, «check now», test mail
 *  - SAL_Abilities → site-alerts/status (read-only, for Site Bridge: the
 *                    «dead-man switch» when cron or mail stop)
 *
 * WordPress-only plugin (Bible §1.2 exception) with optional WooCommerce.
 * Capability manage_options. Nothing on the front end, no REST route, no
 * secret. The run uses WP-Cron (hourly) and not the Action Scheduler,
 * because failed Action Scheduler jobs are one of the things it checks.
 * When WP-Cron stops, an administrator's visit to wp-admin runs it (at
 * most once an hour) and the page says that cron is late.
 */

defined( 'ABSPATH' ) || exit;

define( 'SAL_VERSION', '1.0.0' );
define( 'SAL_FILE', __FILE__ );
define( 'SAL_PATH', plugin_dir_path( __FILE__ ) );
define( 'SAL_URL', plugin_dir_url( __FILE__ ) );

// Noxpress Core: shared menu, hub and updates (Bible §16). The newest
// copy among the active Noxpress plugins is the one that loads.
require_once SAL_PATH . 'includes/noxpress-core/loader.php';

// WooCommerce compatibility: orders are only counted, never changed.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SAL_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SAL_FILE, true );
		}
	}
);

require_once SAL_PATH . 'includes/class-lang.php';
require_once SAL_PATH . 'includes/class-settings.php';
require_once SAL_PATH . 'includes/class-checks.php';
require_once SAL_PATH . 'includes/class-engine.php';
require_once SAL_PATH . 'includes/class-abilities.php';

final class Site_Alerts {

	const CAP  = 'manage_options';
	const CRON = 'sal_tick';

	public static function init(): void {
		SAL_Lang::init();

		add_action(
			'init',
			static function () {
				load_plugin_textdomain( 'site-alerts', false, dirname( plugin_basename( SAL_FILE ) ) . '/languages' );
			}
		);

		add_action( self::CRON, array( 'SAL_Engine', 'cron' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'wp_mail_failed', array( 'SAL_Engine', 'mail_failed' ) );

		SAL_Abilities::init();

		if ( is_admin() ) {
			add_action( 'admin_init', array( 'SAL_Engine', 'catch_up' ), 99 );
			require_once SAL_PATH . 'includes/class-admin-ui.php';
			SAL_Admin_UI::init();
		}
	}

	/** Keeps the hourly event while the plugin is on (cheap: reads the cron array). */
	public static function schedule(): void {
		try {
			$on   = 'off' !== SAL_Settings::get()['mode'];
			$next = wp_next_scheduled( self::CRON );
			if ( $on && ! $next ) {
				wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::CRON );
			} elseif ( ! $on && $next ) {
				wp_clear_scheduled_hook( self::CRON );
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public static function activate(): void {
		SAL_Settings::get();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
	}
}

register_activation_hook( __FILE__, array( 'Site_Alerts', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Site_Alerts', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Site_Alerts', 'init' ), 20 );
