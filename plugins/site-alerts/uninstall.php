<?php
/**
 * Site Alerts — uninstall.php (v1.0.0)
 *
 * Deleted: options sal_settings (mode, recipients, limits, checks) and
 * sal_state (last run, check states, mail results, test-mode draft), the
 * transients sal_lock, sal_admin_try and sal_aui_msg_{uid}, and the cron
 * event sal_tick. Multisite: every site once.
 *
 * Nothing of another plugin is touched (WooCommerce, Koko Analytics,
 * Action Scheduler, Book Feed, Data Migrator and UpdraftPlus data are only
 * ever read). The rs_lang user meta belongs to Revenue Splitter (and to
 * the whole suite).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Clean one site. Names are hardcoded: the plugin classes are not loaded here. */
function sal_uninstall_site(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'sal_tick' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off uninstall cleanup.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_sal_aui_msg_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_sal_aui_msg_' ) . '%'
		)
	);
	foreach ( array( 'sal_lock', 'sal_admin_try' ) as $sal_tr ) {
		delete_transient( $sal_tr );
	}
	foreach ( array( 'sal_settings', 'sal_state' ) as $sal_opt ) {
		delete_option( $sal_opt );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $sal_site_id ) {
		switch_to_blog( (int) $sal_site_id );
		sal_uninstall_site();
		restore_current_blog();
	}
} else {
	sal_uninstall_site();
}

// ---------------------------------------------------------------------
// Noxpress Core (Bible §16): the update channel, the cached version list
// and the hub notices are shared by the suite. They are deleted only
// when no other Noxpress plugin is installed (main file check).
// ---------------------------------------------------------------------

$sal_suite_left = false;
foreach ( array( 'revenue-splitter', 'store-pulse', 'smart-formatter', 'theme-patcher', 'shop-filters', 'product-formats', 'easy-withdrawal', 'shipping-notes', 'book-preview', 'featured-creators', 'store-pickup', 'hide-catalog', 'variation-picker', 'greeklish-permalinks', 'oros-connect', 'product-bundles', 'site-bridge', 'publishing-quote', 'pre-orders', 'wish-shelf', 'checkout-extras', 'data-migrator', 'home-sections', 'book-feed', 'live-operator', 'trade-accounts', 'fast-pages', 'broadcast', 'magic-login', 'trade-feed-import', 'lean-images', 'redirects', 'search-signals', 'production-ledger', 'product-tabs', 'product-feed', 'invoice-details', 'activity-log', 'mail-relay', 'login-guard', 'forms', 'live-search', 'back-in-stock', 'events', 'gift-cards', 'ebook-delivery', 'maintenance-mode', 'discount-rules', 'visitor-language', 'site-alerts', 'cookie-choices' ) as $sal_slug ) {
	if ( 'site-alerts' !== $sal_slug && file_exists( trailingslashit( WP_PLUGIN_DIR ) . $sal_slug . '/' . $sal_slug . '.php' ) ) {
		$sal_suite_left = true;
		break;
	}
}

if ( ! $sal_suite_left ) {
	global $wpdb;

	delete_site_option( 'noxpress_channel' );
	delete_site_option( 'noxpress_checked' );
	delete_site_option( 'noxpress_trust' ); // Core 1.3.0: newest signed list serial.
	delete_site_transient( 'noxpress_manifest' );
	delete_metadata( 'user', 0, 'noxpress_hidden', '', true ); // Core 1.1.0: hidden other-channel notices.
	delete_metadata( 'user', 0, 'noxpress_menu', '', true ); // Core 1.5.0: menu favourites, recent pages, full menu.

	$sal_sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $sal_sites as $sal_site_id ) {
		if ( $sal_site_id ) {
			switch_to_blog( (int) $sal_site_id );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off uninstall cleanup.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_noxpress_hub_msg_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_noxpress_hub_msg_' ) . '%'
			)
		);
		if ( $sal_site_id ) {
			restore_current_blog();
		}
	}
}
