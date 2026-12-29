<?php
/**
 * Clean uninstall για το Revenue Splitter (v1.7.0).
 *
 * Διαγράφει ΜΟΝΟ τα δεδομένα αυτού του plugin από τη βάση:
 *  - Όλα τα options του plugin (λίστα παρακάτω — επαληθευμένη με grep
 *    σε κάθε get/update/add_option του κώδικα).
 *  - User meta: rs_lang — ΜΟΝΟ αν δεν είναι εγκατεστημένα το Store Pulse,
 *    το Smart Formatter, το Theme Patcher, το Shop Filters, το Product
 *    Formats ή το Easy Withdrawal (το διαβάζουν ως κοινή επιλογή γλώσσας
 *    Noxpress).
 *  - Noxpress Core (noxpress_channel, noxpress_checked, noxpress_manifest,
 *    noxpress_hub_msg_*) — ΜΟΝΟ αν δεν μένει άλλο plugin της σουίτας.
 *  - Transients: rs_tok_* (portal sessions), rs_rl_* (rate limit),
 *    rs_report_* (cached reports), rs_ledger_msg_* / rs_aui_msg_* (PRG
 *    notices), rs_split_error_* / rs_split_warn_* (metabox notices),
 *    rs_newkey_* (one-shot κλειδιά portal), rs_block_checkout_warned_*.
 *  - WP-Cron: rs_email_monthly_check.
 *  - 1.16.0: the folder uploads/noxpress-rs-photos (photos sent with bio
 *    requests; only files this plugin wrote: index.php, .htaccess and
 *    32-hex-character image names).
 *  - 1.28.0: the documents folder uploads/noxpress-rs-docs-<12 hex>
 *    (τίτλοι κτήσης, receipts; only index.php, .htaccess, web.config,
 *    probe files and 32-hex-character pdf/jpg/png names), the options
 *    rs_docs, rs_docs_settings, rs_docs_log, rs_docs_summary, rs_docs_dir,
 *    rs_docs_secret and the transients rs_ol_* (one-time login links),
 *    rs_docs_msg_*, rs_docs_probe, rs_portal_page.
 *  - 1.32.0: the options rs_feedback, rs_feedback_settings and the
 *    transients rs_fb_* (rating tokens) and rs_rl_f_* (form limit).
 *  - 1.34.0: the options rs_ap_settings, rs_ap_log and the transients
 *    rs_ap_amsg_* (admin notice) and rs_rl_ap_* (cart limit, with rs_rl_).
 *  - Order meta: _rs_free_reason, _rs_channel, 1.23.0 _rs_exclude,
 *    _rs_exclude_reason, _rs_exclude_note, _rs_exclude_ben, 1.34.0
 *    _rs_ap_ben, _rs_ap_done (classic + HPOS).
 *  - Order item meta: _rs_reg_unit, 1.34.0 _rs_ap_ben, _rs_ap_kind,
 *    _rs_ap_pct, _rs_ap_regular.
 *  - Post meta προϊόντων: _rs_split, _rs_beneficiaries, _rs_vat_rate.
 *
 * v1.7.0: ΑΦΑΙΡΕΘΗΚΕ το παλιό «sweep» που διέγραφε αναδρομικά ΑΛΛΟΥΣ
 * φακέλους plugins/revenue-splitter* (και το log/email του). Ένα
 * uninstall δεν αγγίζει ποτέ αρχεία άλλων plugins — τα αρχεία του ίδιου
 * του plugin τα σβήνει το WordPress.
 *
 * ΣΗΜΑΝΤΙΚΟ: το script αυτό τρέχει ΕΞΩ από plugins_loaded —
 * καμία κλήση σε functions του plugin (classes, constants).
 * Μόνο WordPress core APIs + $wpdb με full guards.
 *
 * Πολιτική: καμία ερώτηση «σίγουρα;» — αν ο admin κάνει Delete,
 * εννοεί DELETE. Τα παραγωγικά δεδομένα που πρέπει να ΣΩΘΟΥΝ
 * είναι δουλειά του admin (το κουμπί «Εξαγωγή state (JSON)»
 * στις Ρυθμίσεις).
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! current_user_can( 'activate_plugins' ) ) {
	return;
}

// ------------------------------------------------------------------------
// Options (multisite-aware: σβήνουμε ΜΟΝΟ στο site που γίνεται το
// uninstall — δεν αγγίζουμε άλλα sites του network).
// ------------------------------------------------------------------------

$rs_uninstall_options = array(
	'rs_default_vat_rate',
	'rs_beneficiaries',
	'rs_portal_keys',
	'rs_ledger',
	'rs_reason_coupons',
	'rs_sales_since',
	'rs_quick_answers',          // 1.24.0: «Γρήγορες ερωτήσεις» settings.
	'rs_beneficiary_colors', // v1.3.8 (#1): χρώματα δικαιούχων.
	'rs_channels',           // v1.3.8 (#7): λίστα καναλιών πώλησης.
	'rs_default_channel',    // v1.3.8 (#7 στάδιο 3): default κανάλι.
	'rs_version',            // v1.4.0: recorded version από το rs_maybe_upgrade().
	'rs_cache_version',
	'rs_beneficiary_emails', // Emails δικαιούχων.
	'rs_email_reports',      // Opt-in μηνιαίας αναφοράς.
	'rs_last_report_run',    // Dedup του cron μηνιαίας αναφοράς.
	'rs_contracts',          // 1.14.0: συμφωνητικά από το orOS CRM.
	'rs_contracts_prev',     // 1.14.0: η λίστα πριν από την τελευταία αποστολή.
	'rs_contracts_meta',     // 1.14.0: πότε ήρθε η τελευταία λίστα.
	'rs_contract_requests',  // 1.14.0: αιτήματα ανανέωσης από το portal.
	'rs_contracts_key',      // 1.14.1: hash του κλειδιού συμφωνητικών (orOS).
	'rs_stmt_settings',      // 1.15.0: ρυθμίσεις καταστάσεων.
	'rs_stmt_last',          // 1.15.0: τελευταίος μήνας της ημερήσιας δημιουργίας.
	'rs_profiles',           // 1.16.0: beneficiary ↔ creator page.
	'rs_profile_settings',   // 1.16.0: author roles.
	'rs_profile_requests',   // 1.16.0: bio and author-copies requests.
	'rs_profile_no_email',   // 1.18.0: no admin email for new requests.
	'rs_production',         // 1.18.0: production stage per work (from orOS).
	'rs_production_meta',
	'rs_production_hist',
	'rs_production_texts',
	'rs_production_flows',   // 1.21.0: v2 steps per board (from orOS).
	'rs_copies',             // 1.19.0: copies register («RS Αντίτυπα»).
	'rs_exclude_log',        // 1.23.0: «Εκτός ποσοστών» log.
	'rs_rate_overrides',     // 1.27.0: «Υπολογισμός με άλλο συντελεστή %».
	'rs_docs',               // 1.28.0: documents of the beneficiaries.
	'rs_docs_settings',
	'rs_docs_log',
	'rs_docs_summary',
	'rs_docs_secret',
	'rs_docs_vault',         // 1.28.1: files of 1.28.0 wrapped (RS_Vault).
	'rs_docs_alerted',       // 1.28.2: missing-file alerts already sent.
	'rs_profile_vault',      // 1.28.1: photos wrapped (RS_Vault).
	'rs_details',            // 1.31.0: creator details (sealed), RS_Details.
	'rs_details_requests',
	'rs_details_settings',
	'rs_details_log',
	'rs_mailout',            // 1.30.0: «RS Αποστολή» draft and state.
	'rs_mailout_db',
	'rs_mailout_lock',
	'rs_portal_guide',       // 1.30.0: the portal guide PDF (the file stays in the Media Library).
	'rs_feedback',           // 1.32.0: the portal ratings (RS_Feedback).
	'rs_feedback_settings',
	'rs_ap_settings',        // 1.34.0: author purchases from the portal (RS_Author_Shop).
	'rs_ap_log',
	// rs_docs_dir is deleted after its folder, below.
);

// 1.15.0: one option per month of statements (rs_stmt_m_YYYY-MM), listed in rs_stmt_months.
$rs_stmt_months = json_decode( (string) get_option( 'rs_stmt_months', '' ), true );
foreach ( is_array( $rs_stmt_months ) ? $rs_stmt_months : array() as $rs_stmt_month ) {
	if ( is_string( $rs_stmt_month ) && preg_match( '/^\d{4}-\d{2}$/', $rs_stmt_month ) ) {
		delete_option( 'rs_stmt_m_' . $rs_stmt_month );
	}
}
$rs_uninstall_options[] = 'rs_stmt_months';

foreach ( $rs_uninstall_options as $rs_opt ) {
	delete_option( $rs_opt );
}

// ------------------------------------------------------------------------
// 1.28.0: the documents folder. Only the files this plugin writes are
// removed, then the folder if it is empty; nothing else is touched.
// ------------------------------------------------------------------------

$rs_docs_suffix = (string) get_option( 'rs_docs_dir', '' );
$rs_docs_up     = wp_get_upload_dir();
if ( preg_match( '/^[0-9a-f]{12}$/', $rs_docs_suffix ) && empty( $rs_docs_up['error'] ) && ! empty( $rs_docs_up['basedir'] ) ) {
	$rs_docs_dir = rtrim( (string) $rs_docs_up['basedir'], '/\\' ) . '/noxpress-rs-docs-' . $rs_docs_suffix;
	if ( is_dir( $rs_docs_dir ) && ! is_link( $rs_docs_dir ) ) {
		foreach ( (array) scandir( $rs_docs_dir ) as $rs_f ) {
			$rs_f = (string) $rs_f;
			if ( ( in_array( $rs_f, array( 'index.php', '.htaccess', 'web.config' ), true ) || preg_match( '/^[0-9a-f]{32}\.(pdf|jpg|png)(\.php)?$/', $rs_f ) || preg_match( '/^probe-[0-9a-f]{8}\.txt(\.php)?$/', $rs_f ) ) && is_file( $rs_docs_dir . '/' . $rs_f ) ) {
				wp_delete_file( $rs_docs_dir . '/' . $rs_f );
			}
		}
		@rmdir( $rs_docs_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- left in place if not empty.
	}
}
delete_option( 'rs_docs_dir' );

// 1.30.0: the «RS Αποστολή» log table and its cron.
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'rs_mailout' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- own table, on uninstall.
wp_clear_scheduled_hook( 'rs_mailout_tick' );

// ------------------------------------------------------------------------
// 1.16.0: photos of bio requests. Only the files this plugin writes are
// removed, then the folder if it is empty; nothing else is touched.
// ------------------------------------------------------------------------

$rs_up = wp_get_upload_dir();
if ( empty( $rs_up['error'] ) && ! empty( $rs_up['basedir'] ) ) {
	$rs_dir = rtrim( (string) $rs_up['basedir'], '/\\' ) . '/noxpress-rs-photos';
	if ( is_dir( $rs_dir ) && ! is_link( $rs_dir ) ) {
		foreach ( (array) scandir( $rs_dir ) as $rs_f ) {
			$rs_f = (string) $rs_f;
			if ( ( 'index.php' === $rs_f || '.htaccess' === $rs_f || preg_match( '/^[0-9a-f]{32}\.(jpg|png|webp)(\.php)?$/', $rs_f ) ) && is_file( $rs_dir . '/' . $rs_f ) ) {
				wp_delete_file( $rs_dir . '/' . $rs_f );
			}
		}
		@rmdir( $rs_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- left in place if not empty.
	}
}

// ------------------------------------------------------------------------
// WP-Cron της μηνιαίας αναφοράς.
// ------------------------------------------------------------------------

wp_clear_scheduled_hook( 'rs_email_monthly_check' );

// ------------------------------------------------------------------------
// User meta (rs_lang) — για ΟΛΟΥΣ τους χρήστες του site.
//
// Το rs_lang είναι η ΚΟΙΝΗ επιλογή γλώσσας του οικοσυστήματος Noxpress:
// το Store Pulse, το Smart Formatter, το Theme Patcher, το Shop Filters, το Product Formats, το Easy Withdrawal, το Shipping Notes, το Book Preview, το Featured Creators, το Store Pickup, το Variation Picker και το Greeklish Permalinks τη διαβάζουν.
// Σβήνεται ΜΟΝΟ αν κανένα δεν είναι εγκατεστημένο (έλεγχος κύριου αρχείου).
// ------------------------------------------------------------------------

$rs_lang_readers = array(
	'store-pulse/store-pulse.php',
	'smart-formatter/smart-formatter.php',
	'theme-patcher/theme-patcher.php',
	'shop-filters/shop-filters.php',
	'product-formats/product-formats.php',
	'easy-withdrawal/easy-withdrawal.php',
	'shipping-notes/shipping-notes.php',
	'book-preview/book-preview.php',
	'featured-creators/featured-creators.php',
	'store-pickup/store-pickup.php',
	'hide-catalog/hide-catalog.php',
	'variation-picker/variation-picker.php',
	'greeklish-permalinks/greeklish-permalinks.php',
	'oros-connect/oros-connect.php',
);

$rs_lang_in_use = false;
foreach ( $rs_lang_readers as $rs_reader ) {
	if ( file_exists( trailingslashit( WP_PLUGIN_DIR ) . $rs_reader ) ) {
		$rs_lang_in_use = true;
		break;
	}
}

if ( ! $rs_lang_in_use ) {
	delete_metadata( 'user', 0, 'rs_lang', '', true );
}

// ------------------------------------------------------------------------
// Transients (πρόθεμα του plugin).
//
// Approach: SELECT των option_name που ταιριάζουν, μετά delete_option()
// ανά όνομα — έτσι το WordPress core invalidates ΚΑΙ το object cache
// (Redis/Memcached) στοχευμένα, χωρίς blanket wp_cache_flush() που
// καθάριζε το cache ΟΛΟΥ του site (και άλλων sites σε multisite).
//
// Αν υπάρχει persistent object cache, τα transients ίσως ΔΕΝ είναι
// καθόλου στη βάση — αυτά όμως έχουν ίδιο TTL (≤ 24h) και λήγουν
// μόνα τους, οπότε κανένα ρίσκο εγκατάλειψης δεδομένων.
// ------------------------------------------------------------------------

global $wpdb;

$rs_transient_prefixes = array(
	'rs_tok_',                   // Portal session tokens.
	'rs_rl_',                    // Rate limit counters (login/reset/ανά δικαιούχο).
	'rs_report_',                // Cached reports.
	'rs_ledger_msg_',            // PRG notices (ledger).
	'rs_aui_msg_',               // PRG notices (backup/import/settings).
	'rs_split_error_',           // Validation notices (metabox).
	'rs_split_warn_',            // v1.7.0: email warnings (metabox).
	'rs_newkey_',                // One-shot plaintext portal keys.
	'rs_ct_newkey_',             // 1.14.1: one-shot plaintext contracts key.
	'rs_stmt_msg_',              // 1.15.0: PRG notices (statements).
	'rs_dl_',                    // 1.16.0: cached portal download counts.
	'rs_ol_',                    // 1.28.0: one-time login links (document e-mails).
	'rs_ap_amsg_',               // 1.34.0: admin notice of the author purchase settings.
	'rs_fb_',                    // 1.32.0: rating tokens of the «RS Αποστολή» e-mails (rs_rl_f_* go with rs_rl_).
	'rs_docs_msg_',              // 1.28.0: PRG notices (documents).
	'rs_docs_probe',             // 1.28.0: documents folder check (1.28.1: rs_docs_probe2).
	'rs_portal_page',            // 1.28.0: cached portal page id.
	'rs_block_checkout_warned_', // Blocks-checkout warning suppression flags.
);

foreach ( $rs_transient_prefixes as $rs_prefix ) {

	foreach ( array( '_transient_', '_transient_timeout_' ) as $rs_kind ) {

		// LIKE escaped: τα '_' του prefix είναι literal, όχι wildcards.
		$rs_mask = $wpdb->esc_like( $rs_kind . $rs_prefix ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- μαζικό cleanup, εφάπαξ.
		$rs_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$rs_mask
			)
		);

		if ( ! is_array( $rs_names ) ) {
			continue;
		}

		foreach ( $rs_names as $rs_name ) {
			// delete_option() σβήνει το row + σβήνει το object cache entry.
			delete_option( $rs_name );
		}
	}
}

// ------------------------------------------------------------------------
// Object cache ΔΕΝ ξανα-σβήνεται blanket: τα στοχευμένα delete_option()
// παραπάνω φροντίζουν για τις περιπτώσεις που τα transients είναι στη
// βάση· ό,τι μένει μόνο σε persistent cache λήγει με το TTL του.
// ------------------------------------------------------------------------

// ------------------------------------------------------------------------
// Post meta προϊόντων (_rs_split, _rs_beneficiaries, _rs_vat_rate) —
// permadelete: συμπεριλαμβανομένων και trash/auto-draft post states.
// (_rs_beneficiaries = legacy meta από παλιές εκδόσεις — backward compat.)
// ------------------------------------------------------------------------

delete_post_meta_by_key( '_rs_split' );
delete_post_meta_by_key( '_rs_beneficiaries' );
delete_post_meta_by_key( '_rs_vat_rate' );

// ------------------------------------------------------------------------
// Order meta (_rs_free_reason — αιτιολογία δωρεάν αντιτύπου).
//
// HPOS-aware: ελέγχουμε και τα δύο datastores — κλασικό postmeta
// και το dedicated order meta table του HPOS (wc_orders_meta).
// ------------------------------------------------------------------------

// Κλασικό postmeta (legacy datastore ή reverted HPOS).
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s, %s, %s, %s, %s, %s)",
		'_rs_free_reason',
		'_rs_channel',
		'_rs_exclude',
		'_rs_exclude_reason',
		'_rs_exclude_note',
		'_rs_exclude_ben',
		'_rs_ap_ben',
		'_rs_ap_done'
	)
);

// HPOS meta table (WooCommerce 8.2+, custom order tables).
$rs_hpos_meta_table = $wpdb->prefix . 'wc_orders_meta';

// Καθαρό existence check — δεν κάνουμε abort σε παλιά installs.
$rs_table_exists = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare( 'SHOW TABLES LIKE %s', $rs_hpos_meta_table )
);

if ( $rs_table_exists === $rs_hpos_meta_table ) {
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"DELETE FROM {$rs_hpos_meta_table} WHERE meta_key IN (%s, %s, %s, %s, %s, %s, %s, %s)",
			'_rs_free_reason',
			'_rs_channel',
			'_rs_exclude',
			'_rs_exclude_reason',
			'_rs_exclude_note',
			'_rs_exclude_ben',
			'_rs_ap_ben',
			'_rs_ap_done'
		)
	);
}

// ------------------------------------------------------------------------
// Order ITEM meta (_rs_reg_unit — v1.3.7: stamped regular unit price
// των line items από το RS_Checkout::stamp_regular_prices). Ζει στον
// wp_woocommerce_order_itemmeta — ΚΟΙΝΟΣ πίνακας και για classic και
// για HPOS setups (τα line items δεν μετακομίζουν στο HPOS), άρα ΕΝΑ
// DELETE τα καλύπτει όλα. Existence check — ποτέ abort.
// ------------------------------------------------------------------------

$rs_itemmeta_table = $wpdb->prefix . 'woocommerce_order_itemmeta';

if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rs_itemmeta_table ) ) === $rs_itemmeta_table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"DELETE FROM {$rs_itemmeta_table} WHERE meta_key IN (%s, %s, %s, %s, %s, %s, %s)",
			'_rs_reg_unit',
			'_rs_exclude',
			'_rs_copy_mv',
			'_rs_ap_ben',
			'_rs_ap_kind',
			'_rs_ap_pct',
			'_rs_ap_regular'
		)
	);
}

// ------------------------------------------------------------------------
// Done. Καμία σιωπηλή αποτυχία — αν κάτι πήγε στραβά, θα το δεις στα
// υπολειπόμενα δεδομένα (option inspector / DB browser).
// ------------------------------------------------------------------------

// ---------------------------------------------------------------------
// Noxpress Core (Bible §16): the update channel, the cached version list
// and the hub notices are shared by the suite. They are deleted only
// when no other Noxpress plugin is installed (main file check).
// ---------------------------------------------------------------------

$rs_suite_left = false;
foreach ( array( 'revenue-splitter', 'store-pulse', 'smart-formatter', 'theme-patcher', 'shop-filters', 'product-formats', 'easy-withdrawal', 'book-preview', 'shipping-notes', 'featured-creators', 'store-pickup', 'hide-catalog', 'variation-picker', 'greeklish-permalinks', 'oros-connect', 'product-bundles', 'site-bridge', 'publishing-quote', 'pre-orders', 'wish-shelf', 'checkout-extras', 'data-migrator', 'home-sections', 'book-feed', 'live-operator', 'trade-accounts', 'fast-pages', 'broadcast', 'magic-login', 'trade-feed-import', 'lean-images', 'redirects', 'search-signals', 'production-ledger', 'product-tabs', 'product-feed', 'invoice-details', 'activity-log', 'mail-relay', 'login-guard', 'forms', 'live-search', 'back-in-stock', 'events', 'gift-cards', 'ebook-delivery', 'maintenance-mode', 'discount-rules', 'visitor-language', 'site-alerts', 'cookie-choices' ) as $rs_slug ) {
	if ( 'revenue-splitter' !== $rs_slug && file_exists( trailingslashit( WP_PLUGIN_DIR ) . $rs_slug . '/' . $rs_slug . '.php' ) ) {
		$rs_suite_left = true;
		break;
	}
}

if ( ! $rs_suite_left ) {
	global $wpdb;

	delete_site_option( 'noxpress_channel' );
	delete_site_option( 'noxpress_checked' );
	delete_site_option( 'noxpress_trust' ); // Core 1.3.0: newest signed list serial.
	delete_site_transient( 'noxpress_manifest' );
	delete_metadata( 'user', 0, 'noxpress_hidden', '', true ); // Core 1.1.0: hidden other-channel notices.
	delete_metadata( 'user', 0, 'noxpress_menu', '', true ); // Core 1.5.0: menu favourites, recent pages, full menu.

	$rs_sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $rs_sites as $rs_site_id ) {
		if ( $rs_site_id ) {
			switch_to_blog( (int) $rs_site_id );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off uninstall cleanup.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_noxpress_hub_msg_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_noxpress_hub_msg_' ) . '%'
			)
		);
		if ( $rs_site_id ) {
			restore_current_blog();
		}
	}
}
