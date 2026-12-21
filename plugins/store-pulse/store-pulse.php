<?php
/**
 * Plugin Name:          Store Pulse
 * Plugin URI:           https://noxpress.tech
 * Description:          Εικόνα του καταστήματος με μια ματιά: εκκρεμείς & εξυπηρετημένες παραγγελίες, επιστροφές, ακυρώσεις, χαμηλό/εξαντλημένο στοκ, πωλήσεις ανά προϊόν με εξαγωγή CSV, και κέρδος εκδότη / οφειλές δικαιούχων μέσω του Revenue Splitter (χωρίς μεταφορικά).
 * Version:              1.11.0
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.1
 * WC tested up to:      11.3
 * Author:               Christos Koulaxizis
 * Author URI:           https://koulaxizis.gr
 * License:              MIT
 * License URI:          https://opensource.org/licenses/MIT
 * Donate URI:           https://noxpress.tech/support/
 * Update URI:           https://noxpress.tech/updates/store-pulse
 * Text Domain:          store-pulse
 * Domain Path:          /languages
 *
 * Noxpress ecosystem — sister plugin του Revenue Splitter:
 *  - Χωρίς Revenue Splitter: όλες οι κάρτες λειτουργούν, εκτός από
 *    τα χρηματικά μεγέθη (κέρδος εκδότη / οφειλές) που εμφανίζουν
 *    ενημερωτικό μήνυμα με link.
 *  - Με Revenue Splitter: διαβάζει ΜΟΝΟ τα public APIs του
 *    (RS_Reports::run, RS_Beneficiaries::collect_names,
 *    RS_Ledger::sum, and RS_VAT::get_rate for the VAT of the sales
 *    export, 1.6.0) — μηδενικός διπλός υπολογισμός, κοινό
 *    invalidation μέσω rs_cache_version / rs_invalidate_cache.
 *  - SP Πωλήσεις (1.6.0, SP_Sales): sales per product for any period,
 *    preview + CSV download; works without Revenue Splitter.
 *  - Με Smart Formatter: ακούμε το noxpress_products_changed ώστε
 *    οι αλλαγές προϊόντων να ανανεώνουν άμεσα το cache.
 */

defined( 'ABSPATH' ) || exit;

define( 'SP_VERSION', '1.11.0' );
define( 'SP_FILE', __FILE__ );
define( 'SP_PATH', plugin_dir_path( __FILE__ ) );
define( 'SP_URL', plugin_dir_url( __FILE__ ) );

// Noxpress Core: shared menu, hub and updates (Bible §16). The newest
// copy among the active Noxpress plugins is the one that loads.
require_once SP_PATH . 'includes/noxpress-core/loader.php';

/**
 * HPOS compatibility (custom order tables) — δηλώνεται πριν το
 * WooCommerce bootstrapping. Χωρίς αυτό, το Woo σε HPOS setup
 * εμφανίζει το plugin ως «incompatible» στο Site Health.
 */
add_action(
	'before_woocommerce_init',
	function (): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', 'sp_bootstrap' );

// 1.11.0: the hourly abandoned-carts count stops with the plugin.
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'sp_carts_tick' );
	}
);

/**
 * Bootstrap. Το Revenue Splitter ΔΕΝ είναι προαπαιτούμενο — αν δεν
 * υπάρχει, φορτώνουμε κανονικά και τα money cards δείχνουν placeholder.
 */
function sp_bootstrap(): void {

	// Το λεξικό φορτώνει πάντα — ώστε και το notice «απαιτεί
	// WooCommerce» να εμφανίζεται στη γλώσσα του χρήστη.
	require_once SP_PATH . 'includes/class-sp-lang.php';
	SP_Lang::init();

	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'sp_missing_woo_notice' );
		return;
	}

	add_action(
		'init',
		function () {
			load_plugin_textdomain(
				'store-pulse',
				false,
				dirname( plugin_basename( SP_FILE ) ) . '/languages'
			);
		}
	);

	require_once SP_PATH . 'includes/class-sp-data.php';
	require_once SP_PATH . 'includes/class-sp-admin.php';
	require_once SP_PATH . 'includes/class-sp-dashboard.php';
	require_once SP_PATH . 'includes/class-sp-sales.php';
	require_once SP_PATH . 'includes/class-sp-abilities.php';
	require_once SP_PATH . 'includes/class-sp-carts.php';

	SP_Data::init();
	SP_Admin::init();
	SP_Sales::init();
	SP_Abilities::init();
	SP_Carts::init();
}

/** Είναι ενεργό το Revenue Splitter (με όλα τα APIs που χρειαζόμαστε); */
function sp_rs_active(): bool {
	return class_exists( 'RS_Reports' )
		&& class_exists( 'RS_Beneficiaries' )
		&& class_exists( 'RS_Ledger' );
}

function sp_missing_woo_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Το Store Pulse απαιτεί WooCommerce για να λειτουργήσει.', 'store-pulse' );
	echo '</p></div>';
}

register_activation_hook(
	__FILE__,
	function (): void {
		// Defaults μόνο με add_option — σε reinstall/upgrade δεν
		// αλλοιώνονται αποθηκευμένες επιλογές του χρήστη.
		add_option( 'sp_low_stock_threshold', '5' );
		add_option( 'sp_default_period_orders', '7d' );
		add_option( 'sp_default_period_money', 'month' );
		add_option( 'sp_default_period_refunds', 'month' );
		add_option( 'sp_default_period_cancelled', 'month' );
		add_option( 'sp_publisher', '' );
		add_option(
			'sp_quick_cards',
			array( 'pending', 'old_pending', 'completed', 'low', 'out', 'publisher', 'others' )
		);
		add_option( 'sp_cache_version', '0' );
	}
);