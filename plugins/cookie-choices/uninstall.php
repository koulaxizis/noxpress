<?php
/**
 * Cookie Choices — uninstall.php (v1.0.0)
 *
 * Deleted: options ckc_settings (mode, texts, code per category, limits),
 * ckc_list (services and cookies) and ckc_db, the table {prefix}ckc_log
 * (consent log), the transients ckc_aui_msg_{uid} and the cron event
 * ckc_prune. Multisite: every site once.
 *
 * Visitors keep their ckc_consent cookie until it expires (a site cannot
 * delete cookies in browsers); without the plugin nothing reads it.
 * Nothing of another plugin is touched (CookieYes data is only ever read).
 * The rs_lang user meta belongs to Revenue Splitter (and the whole suite).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Clean one site. Names are hardcoded: the plugin classes are not loaded here. */
function ckc_uninstall_site(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'ckc_prune' );
	wp_clear_scheduled_hook( 'ckc_prune_more' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off uninstall cleanup.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_ckc_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_ckc_' ) . '%'
		)
	);
	foreach ( array( 'ckc_settings', 'ckc_list', 'ckc_db', 'ckc_hashes', 'ckc_dropped' ) as $ckc_opt ) {
		delete_option( $ckc_opt );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- own table, one-off uninstall.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ckc_log" );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $ckc_site_id ) {
		switch_to_blog( (int) $ckc_site_id );
		ckc_uninstall_site();
		restore_current_blog();
	}
} else {
	ckc_uninstall_site();
}

// ---------------------------------------------------------------------
// Noxpress Core (Bible §16): the update channel, the cached version list
// and the hub notices are shared by the suite. They are deleted only
// when no other Noxpress plugin is installed (main file check).
// ---------------------------------------------------------------------

$ckc_suite_left = false;
foreach ( array( 'revenue-splitter', 'store-pulse', 'smart-formatter', 'theme-patcher', 'shop-filters', 'product-formats', 'easy-withdrawal', 'shipping-notes', 'book-preview', 'featured-creators', 'store-pickup', 'hide-catalog', 'variation-picker', 'greeklish-permalinks', 'oros-connect', 'product-bundles', 'site-bridge', 'publishing-quote', 'pre-orders', 'wish-shelf', 'checkout-extras', 'data-migrator', 'home-sections', 'book-feed', 'live-operator', 'trade-accounts', 'fast-pages', 'broadcast', 'magic-login', 'trade-feed-import', 'lean-images', 'redirects', 'search-signals', 'production-ledger', 'product-tabs', 'product-feed', 'invoice-details', 'activity-log', 'mail-relay', 'login-guard', 'forms', 'live-search', 'back-in-stock', 'events', 'gift-cards', 'ebook-delivery', 'maintenance-mode', 'discount-rules', 'visitor-language', 'site-alerts', 'cookie-choices' ) as $ckc_slug ) {
	if ( 'cookie-choices' !== $ckc_slug && file_exists( trailingslashit( WP_PLUGIN_DIR ) . $ckc_slug . '/' . $ckc_slug . '.php' ) ) {
		$ckc_suite_left = true;
		break;
	}
}

if ( ! $ckc_suite_left ) {
	global $wpdb;

	delete_site_option( 'noxpress_channel' );
	delete_site_option( 'noxpress_checked' );
	delete_site_option( 'noxpress_trust' ); // Core 1.3.0: newest signed list serial.
	delete_site_transient( 'noxpress_manifest' );
	delete_metadata( 'user', 0, 'noxpress_hidden', '', true ); // Core 1.1.0: hidden other-channel notices.
	delete_metadata( 'user', 0, 'noxpress_menu', '', true ); // Core 1.5.0: menu favourites, recent pages, full menu.

	$ckc_sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $ckc_sites as $ckc_site_id ) {
		if ( $ckc_site_id ) {
			switch_to_blog( (int) $ckc_site_id );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off uninstall cleanup.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_noxpress_hub_msg_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_noxpress_hub_msg_' ) . '%'
			)
		);
		if ( $ckc_site_id ) {
			restore_current_blog();
		}
	}
}
