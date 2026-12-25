<?php
/**
 * Plugin Name:          Cookie Choices
 * Plugin URI:           https://noxpress.tech
 * Description:          Banner συγκατάθεσης για cookies με τρία ίσα κουμπιά (Αποδοχή όλων, Απόρριψη όλων, Ρυθμίσεις), μπλοκάρισμα scripts και iframes τρίτων πριν από τη συγκατάθεση, Google Consent Mode v2 και WP Consent API, αρχείο συγκατάθεσης χωρίς IP και λίστα cookies για τη σελίδα πολιτικής. Δουλεύει με page cache.
 * Version:              1.0.1
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Author:               Christos Koulaxizis
 * Author URI:           https://koulaxizis.gr
 * License:              MIT
 * License URI:          https://opensource.org/licenses/MIT
 * Donate URI:           https://noxpress.tech/support/
 * Update URI:           https://noxpress.tech/updates/cookie-choices
 * Text Domain:          cookie-choices
 * Domain Path:          /languages
 *
 * Noxpress ecosystem (noxpress.tech) — design standard: Noxpress_bible.md.
 * Reference implementation: Revenue Splitter.
 *
 * Dispatch map:
 *  - cookie-choices.php → bootstrap only (constants, requires, init wiring)
 *  - CKC_Lang      → EN dictionary + gettext filter for the admin (rs_lang)
 *  - CKC_Settings  → the ckc_settings option, strict validation
 *  - CKC_List      → services and cookies (import JSON / CSV / CookieYes,
 *                    the suite's cookies from noxpress_cookie_info and the
 *                    WP Consent API's wp_get_cookie_info())
 *  - CKC_Block     → holds back scripts and iframes of third parties before
 *                    consent: script handles, URL patterns in the final
 *                    HTML, oEmbed iframes as click-to-load placeholders
 *  - CKC_Front     → Consent Mode v2 defaults first in <head>, the banner,
 *                    the settings dialog, the floating icon, shortcodes
 *                    [ckc_settings] and [ckc_cookie_list], WP Consent API
 *  - CKC_Log       → consent log without IP, user agent or user (REST POST
 *                    with a global rate limit), pruning, CSV export
 *  - CKC_Admin_UI  → menu, status, settings, list, page check, log, the
 *                    one-step switch from CookieYes
 *  - CKC_Abilities → cookie-choices/status (read-only, for Site Bridge)
 *
 * WordPress-only plugin (Bible §1.2 exception), works with or without
 * WooCommerce. Every consent decision is taken in the visitor's browser,
 * never in PHP, so the HTML is the same for every visitor and a page cache
 * stays correct (Bible §24). After activation the plugin is in test mode:
 * only administrators see the banner and the blocking.
 */

defined( 'ABSPATH' ) || exit;

define( 'CKC_VERSION', '1.0.1' );
define( 'CKC_FILE', __FILE__ );
define( 'CKC_PATH', plugin_dir_path( __FILE__ ) );
define( 'CKC_URL', plugin_dir_url( __FILE__ ) );

// Noxpress Core: shared menu, hub and updates (Bible §16). The newest
// copy among the active Noxpress plugins is the one that loads.
require_once CKC_PATH . 'includes/noxpress-core/loader.php';

// WooCommerce compatibility: no order or product data is touched.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CKC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CKC_FILE, true );
		}
	}
);

require_once CKC_PATH . 'includes/class-lang.php';
require_once CKC_PATH . 'includes/class-settings.php';
require_once CKC_PATH . 'includes/class-list.php';
require_once CKC_PATH . 'includes/class-block.php';
require_once CKC_PATH . 'includes/class-front.php';
require_once CKC_PATH . 'includes/class-log.php';
require_once CKC_PATH . 'includes/class-abilities.php';

final class Cookie_Choices {

	const CAP  = 'manage_options';
	const CRON = 'ckc_prune';

	public static function init(): void {
		CKC_Lang::init();

		add_action(
			'init',
			static function () {
				load_plugin_textdomain( 'cookie-choices', false, dirname( plugin_basename( CKC_FILE ) ) . '/languages' );
			}
		);

		// WP Consent API: Cookie Choices is a consent management plugin.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( CKC_FILE ), '__return_true' );

		CKC_Front::init();
		CKC_Block::init();
		CKC_Log::init();
		CKC_Abilities::init();

		add_action( self::CRON, array( 'CKC_Log', 'prune' ) );
		add_action( 'ckc_prune_more', array( 'CKC_Log', 'prune' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_filter( 'noxpress_suite_checks', array( __CLASS__, 'suite_check' ) );
		add_filter( 'noxpress_alert_checks', array( __CLASS__, 'alert_check' ) );

		if ( is_admin() ) {
			require_once CKC_PATH . 'includes/class-admin-ui.php';
			CKC_Admin_UI::init();
		}
	}

	/** Keeps the daily pruning event while the log is on. */
	public static function schedule(): void {
		try {
			$next = wp_next_scheduled( self::CRON );
			if ( ! $next ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * Which banner is shown to visitors right now:
	 *  'ours'   Cookie Choices in live mode
	 *  'other'  another consent plugin is active (CookieYes, Complianz …)
	 *  'none'   no banner at all
	 */
	public static function banner_state(): string {
		if ( 'live' === CKC_Settings::get()['mode'] ) {
			return 'ours';
		}
		return '' !== self::other_cmp() ? 'other' : 'none';
	}

	/** Name of another active consent plugin, '' when there is none. */
	public static function other_cmp(): string {
		if ( self::cookieyes_active() ) {
			return 'CookieYes';
		}
		$known = array(
			'Complianz'        => 'cmplz_has_consent',
			'Cookiebot'        => 'cookiebot_active',
			'Borlabs Cookie'   => 'BorlabsCookieHelper',
			'Real Cookie Banner' => 'wp_rcb_consent_given',
		);
		foreach ( $known as $name => $fn ) {
			if ( function_exists( $fn ) ) {
				return $name;
			}
		}
		if ( defined( 'BORLABS_COOKIE_VERSION' ) || defined( 'CMPLZ_VERSION' ) || defined( 'RCB_VERSION' ) ) {
			return __( 'άλλο plugin συγκατάθεσης', 'cookie-choices' );
		}
		return '';
	}

	/** CookieYes (cookie-law-info), legacy 1.x/2.x or 3.x. */
	public static function cookieyes_active(): bool {
		return defined( 'CLI_VERSION' ) || defined( 'CKY_APP_ASSETS_URL' ) || class_exists( '\CookieYes\Lite\Includes\CLI' ) || function_exists( 'cky_disable_banner' );
	}

	/** True when the list holds a service or cookie that needs consent. */
	public static function needs_banner(): bool {
		foreach ( CKC_List::cookies() as $c ) {
			if ( 'necessary' !== $c['category'] ) {
				return true;
			}
		}
		return array() !== CKC_List::services();
	}

	/** «Κατάσταση σουίτας» row (noxpress_suite_checks): a site without any banner. */
	public static function suite_check( $checks ) {
		$checks = is_array( $checks ) ? $checks : array();
		try {
			if ( 'none' === self::banner_state() && self::needs_banner() ) {
				$list                       = isset( $checks['cookie-choices'] ) ? (array) $checks['cookie-choices'] : array();
				$list[]                     = __( 'Κανένα banner cookies δεν φαίνεται στους επισκέπτες, αλλά η λίστα έχει cookies που θέλουν συγκατάθεση.', 'cookie-choices' );
				$checks['cookie-choices'] = $list;
			}
		} catch ( \Throwable $e ) {
			return $checks;
		}
		return $checks;
	}

	/** Site Alerts check (noxpress_alert_checks): no banner on a site that needs one. */
	public static function alert_check( $checks ) {
		$checks = is_array( $checks ) ? $checks : array();
		$checks['cookie-banner'] = array(
			'label' => __( 'Banner cookies', 'cookie-choices' ),
			'run'   => static function (): array {
				if ( ! Cookie_Choices::needs_banner() ) {
					return array(
						'state'  => 'na',
						'detail' => __( 'Η λίστα cookies δεν έχει τίποτα που θέλει συγκατάθεση.', 'cookie-choices' ),
						'key'    => '',
					);
				}
				$state = Cookie_Choices::banner_state();
				if ( 'none' === $state ) {
					return array(
						'state'  => 'alert',
						'detail' => __( 'Κανένα banner cookies δεν φαίνεται στους επισκέπτες (Cookie Choices σε δοκιμή ή κλειστό, κανένα άλλο plugin συγκατάθεσης).', 'cookie-choices' ),
						'key'    => 'none',
					);
				}
				return array(
					'state'  => 'ok',
					/* translators: %s: plugin name */
					'detail' => sprintf( __( 'Ενεργό banner: %s.', 'cookie-choices' ), 'ours' === $state ? 'Cookie Choices' : Cookie_Choices::other_cmp() ),
					'key'    => '',
				);
			},
		);
		return $checks;
	}

	public static function activate(): void {
		CKC_Settings::get();
		CKC_Log::install();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( 'ckc_prune_more' );
	}
}

register_activation_hook( __FILE__, array( 'Cookie_Choices', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Cookie_Choices', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Cookie_Choices', 'init' ), 20 );
