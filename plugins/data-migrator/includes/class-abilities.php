<?php
/**
 * NM_Abilities — database hygiene and backup checks in the WordPress
 * Abilities API (1.5.0), for an AI or a remote tool that runs abilities
 * (e.g. Site Bridge's ability_run). Capability manage_options, as the
 * Data Migrator screens.
 *
 *  data-migrator/backups         backups with status, size, parts, local /
 *                                Dropbox copy, manifest summary (tables and
 *                                rows, files), integrity; optional sha256
 *                                check of one backup; exports (read)
 *  data-migrator/db-health       tables (size, free space), tables no
 *                                installed code uses, autoload size and top
 *                                options, option counts by prefix, WP-Cron
 *                                hooks without a listener (read)
 *  data-migrator/drop-tables     drops tables no installed code uses, after
 *                                a database backup of exactly those tables
 *                                (destructive: Site Bridge asks for "admin")
 *  data-migrator/delete-options  deletes options by prefix of a plugin that
 *                                is not installed, after a JSON export
 *                                (destructive)
 *  data-migrator/unschedule-cron removes WP-Cron hooks that nothing listens
 *                                to, after a JSON export
 *  data-migrator/optimize-tables OPTIMIZE TABLE for tables with free space
 *
 * Production safety (Chris: «Μεγάλη προσοχή να μην πέσει production site»):
 *  - Every write ability defaults to dry_run = true: it says what it would
 *    do and changes nothing. The real run repeats every check.
 *  - Nothing is deleted before its copy is written to the storage folder:
 *    tables go into a normal Data Migrator backup (restorable from the
 *    Backups screen, "only these tables"), options and cron events into a
 *    JSON export. No copy, no deletion. A storage folder that the HTTP
 *    self-test finds downloadable refuses every write.
 *  - A table is "unused" only when no installed plugin, mu-plugin or theme
 *    file contains its name without the prefix. A search that did not
 *    finish in time leaves the table "unknown", and unknown is refused.
 *    WordPress core tables, tables of another prefix and tables of a core
 *    table name are always refused.
 *  - Options: WordPress's own options, the suite's and WooCommerce's are
 *    refused, and so is a prefix whose plugin folder is installed.
 *  - Never next to another Data Migrator job; one OPTIMIZE at a time, with
 *    a size cap per table and a time budget per call.
 *  - Outputs carry names, counts and sizes, never option values, paths of
 *    the storage folder, export file names or secrets. Site Bridge's file
 *    tools never enter the storage folder (Site Bridge 1.16.0), so an
 *    export is read only on the server, like a backup.
 *
 * Registered only on WordPress 6.9+, where the Abilities API exists.
 */

defined( 'ABSPATH' ) || exit;

final class NM_Abilities {

	const CAT = 'noxpress';

	/** Seconds one call may work (export, search, optimize). */
	const BUDGET = 20.0;

	/** Exports kept in the storage folder (newest first). */
	const KEEP_EXPORTS = 30;

	const EXPORT_RE = '/^(options|cron)-\d{8}-\d{6}-[a-f0-9]{8}\.php$/';

	/** Most items one write call handles. */
	const MAX_TABLES  = 50;
	const MAX_OPTIONS = 5000;
	const MAX_HOOKS   = 100;

	/** OPTIMIZE refuses tables larger than this (MB) unless raised up to MAX. */
	const OPT_MB     = 512;
	const OPT_MB_MAX = 2048;

	/** WordPress core option names that are never deleted. */
	const CORE_OPTIONS = array( 'siteurl', 'home', 'blogname', 'blogdescription', 'users_can_register', 'admin_email', 'start_of_week', 'use_balanceTags', 'use_smilies', 'require_name_email', 'comments_notify', 'posts_per_rss', 'rss_use_excerpt', 'mailserver_url', 'mailserver_login', 'mailserver_pass', 'mailserver_port', 'default_category', 'default_comment_status', 'default_ping_status', 'default_pingback_flag', 'posts_per_page', 'date_format', 'time_format', 'links_updated_date_format', 'comment_moderation', 'moderation_notify', 'permalink_structure', 'rewrite_rules', 'hack_file', 'blog_charset', 'moderation_keys', 'active_plugins', 'category_base', 'ping_sites', 'comment_max_links', 'gmt_offset', 'default_email_category', 'recently_edited', 'template', 'stylesheet', 'comment_registration', 'html_type', 'use_trackback', 'default_role', 'db_version', 'uploads_use_yearmonth_folders', 'upload_path', 'blog_public', 'default_link_category', 'show_on_front', 'tag_base', 'show_avatars', 'avatar_rating', 'upload_url_path', 'thumbnail_size_w', 'thumbnail_size_h', 'thumbnail_crop', 'medium_size_w', 'medium_size_h', 'avatar_default', 'large_size_w', 'large_size_h', 'image_default_link_type', 'image_default_size', 'image_default_align', 'close_comments_for_old_posts', 'close_comments_days_old', 'thread_comments', 'thread_comments_depth', 'page_comments', 'comments_per_page', 'default_comments_page', 'comment_order', 'sticky_posts', 'widget_categories', 'widget_text', 'widget_rss', 'uninstall_plugins', 'timezone_string', 'page_for_posts', 'page_on_front', 'default_post_format', 'link_manager_enabled', 'finished_splitting_shared_terms', 'site_icon', 'medium_large_size_w', 'medium_large_size_h', 'wp_page_for_privacy_policy', 'show_comments_cookies_opt_in', 'admin_email_lifespan', 'disallowed_keys', 'comment_previously_approved', 'auto_plugin_theme_update_emails', 'auto_update_core_dev', 'auto_update_core_minor', 'auto_update_core_major', 'wp_force_deactivated_plugins', 'wp_attachment_pages_enabled', 'initial_db_version', 'user_roles', 'cron', 'fresh_site', 'recovery_keys', 'https_detection_errors', 'can_compress_scripts', 'recently_activated', 'auth_key', 'auth_salt', 'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt', 'secret_key', 'db_upgraded', 'theme_switched', 'site_logo', 'WPLANG', 'new_admin_email', 'active_sitewide_plugins', 'auto_core_update_notified', 'core_updater.lock', 'auto_updater.lock', 'wp_notes_notify', 'user_count' );

	/** Option prefixes that are never deleted (WordPress, WooCommerce, the suite). */
	const KEEP_PREFIXES = array( '_transient_', '_site_transient_', 'widget_', 'theme_mods_', 'woocommerce', 'wc_', '_wc_', 'action_scheduler', 'actionscheduler', 'nm_', 'sbr_', 'rs_', 'noxpress', 'nox_', 'can_compress', 'auto_' );

	/**
	 * Table name (without the prefix) beginnings of well-known plugins and
	 * their plugin folders: only a hint in the output ("owner"); the
	 * decision comes from the code search.
	 */
	const OWNERS = array(
		'statistics_'       => 'wp-statistics',
		'wpstg'             => 'wp-staging',
		'wfls_'             => 'wordfence',
		'wf'                => 'wordfence',
		'rank_math'         => 'seo-by-rank-math',
		'yoast_'            => 'wordpress-seo',
		'wpforms_'          => 'wpforms-lite',
		'e_'                => 'elementor',
		'litespeed_'        => 'litespeed-cache',
		'redirection_'      => 'redirection',
		'jetpack_'          => 'jetpack',
		'mailpoet_'         => 'mailpoet',
		'fsmpt_'            => 'fluent-smtp',
		'wpmailsmtp_'       => 'wp-mail-smtp',
		'aiowps_'           => 'all-in-one-wp-security-and-firewall',
		'itsec_'            => 'better-wp-security',
		'cky_'              => 'cookie-law-info',
		'cli_'              => 'cookie-law-info',
		'gf_'               => 'gravityforms',
		'rg_'               => 'gravityforms',
		'wc_'               => 'woocommerce',
		'woocommerce_'      => 'woocommerce',
		'actionscheduler_'  => 'woocommerce',
		'tinvwl_'           => 'ti-woocommerce-wishlist',
		'yith_'             => 'yith-woocommerce-wishlist',
		'ewwwio_'           => 'ewww-image-optimizer',
		'imagify_'          => 'imagify',
		'smush_'            => 'wp-smushit',
		'wpr_'              => 'wp-rocket',
		'updraft'           => 'updraftplus',
		'duplicator'        => 'duplicator',
		'icl_'              => 'sitepress-multilingual-cms',
		'trp_'              => 'translatepress-multilingual',
		'nf3_'              => 'ninja-forms',
		'frm_'              => 'formidable',
		'cf7'               => 'contact-form-7',
		'db7_'              => 'contact-form-cfdb7',
		'pmxi_'             => 'wp-all-import',
		'wpfm_'             => 'wp-file-manager',
		'sbr_'              => 'site-bridge',
		'rs_'               => 'revenue-splitter',
	);

	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/** The shared "noxpress" category, once for every Noxpress plugin. */
	public static function category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CAT ) ) {
			return;
		}
		wp_register_ability_category(
			self::CAT,
			array(
				'label'       => 'Noxpress',
				'description' => 'Operations of the Noxpress plugins.',
			)
		);
	}

	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$dry  = array(
			'type'        => 'boolean',
			'default'     => true,
			'description' => 'true (default): only report what would happen. false: do it.',
		);
		$list = static function ( string $desc, int $max ): array {
			return array(
				'type'        => 'array',
				'items'       => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 191,
				),
				'maxItems'    => $max,
				'description' => $desc,
			);
		};
		$defs = array(
			'backups'         => array(
				'label'       => 'Data Migrator: backups',
				'description' => 'Backups of this site, newest first: id, created, status, scope, note, scheduled, encrypted, size, parts (and whether each part is on this server with the recorded size), the Dropbox copy (state, upload time, folder), a manifest summary (tables with rows per table, files and bytes), core integrity (WordPress core files against the official checksums at backup time, with the file names), warnings. With id and verify = true, the sha256 of that backup\'s local parts is checked against the recorded one (large backups may need several calls: partial = true). Also lists the JSON exports of the hygiene abilities and a running job. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'     => array(
							'type'        => 'string',
							'pattern'     => '^[a-f0-9]{32}$',
							'description' => 'One backup only.',
						),
						'verify' => array(
							'type'        => 'boolean',
							'description' => 'With id: check the sha256 of the local parts.',
						),
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'backups' ),
			),
			'db-health'       => array(
				'label'       => 'Data Migrator: database health',
				'description' => 'Database hygiene report: every table of this site with rows, size and free space (data_free); tables that are not WordPress core with their likely owner and a verdict (in_use: an installed plugin, mu-plugin or theme file names it; unused: nothing installed names it, a candidate for drop-tables; unknown: the search did not finish); tables with more free space than min_free_mb (candidates for optimize-tables); autoloaded options: count, total bytes and the top N names with bytes (no values); option counts and bytes for the given prefixes; WP-Cron hooks that nothing listens to (candidates for unschedule-cron). Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'min_free_mb' => array(
							'type'    => 'number',
							'minimum' => 0,
							'default' => 10,
						),
						'top'         => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
						'prefixes'    => $list( 'Option name prefixes to count, e.g. updraft, jetpack, wp_statistics.', 20 ),
						'search'      => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Search installed code for the non-core table names (false: owners only, every verdict unknown).',
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'db_health' ),
			),
			'drop-tables'     => array(
				'label'       => 'Data Migrator: drop unused tables',
				'description' => 'Drops tables of this site that no installed plugin, mu-plugin or theme uses (verdict "unused" in db-health), named exactly or by a prefix after the table prefix (e.g. "statistics_"). dry_run (default true) lists tables, rows and sizes and the refusals. The real run first makes a Data Migrator backup of exactly those tables (restorable from Data Migrator → Backups) or uses backup_id, a finished database backup of the last 24 hours that holds them, and drops nothing without it. WordPress core tables, tables of another prefix and tables in use or unknown are refused. Cannot be undone except by restoring the backup.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'tables'    => $list( 'Table names, e.g. wp_statistics_visitor; a name without this site\'s table prefix (as db-health lists it under short) is read with the prefix.', self::MAX_TABLES ),
						'prefix'    => array(
							'type'        => 'string',
							'pattern'     => '^[A-Za-z0-9_]{3,64}$',
							'description' => 'Every table whose name, after this site\'s table prefix, starts with this.',
						),
						'backup_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{32}$',
						),
						'dry_run'   => $dry,
					),
					'additionalProperties' => false,
				),
				'ann'         => array( false, true, false ),
				'run'         => array( __CLASS__, 'drop_tables' ),
			),
			'delete-options'  => array(
				'label'       => 'Data Migrator: delete leftover options',
				'description' => 'Deletes options left by plugins that are no longer installed, by name prefix (e.g. updraft, jetpack, wp_statistics); with transients = true also their _transient_ / _site_transient_ rows. dry_run (default true) gives the count, bytes and the names (top 200 by size). The real run first writes every matching row to a JSON export in the Data Migrator storage folder (see backups), and deletes nothing without it. WordPress\'s own options, WooCommerce\'s and the suite\'s are refused, and so is a prefix whose plugin folder is installed. At most 5000 rows per call.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'prefixes'   => $list( 'Option name prefixes, at least 3 characters.', 20 ),
						'transients' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'dry_run'    => $dry,
					),
					'required'             => array( 'prefixes' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, true, false ),
				'run'         => array( __CLASS__, 'delete_options' ),
			),
			'unschedule-cron' => array(
				'label'       => 'Data Migrator: remove orphan cron events',
				'description' => 'Removes every WP-Cron event of the given hooks, only for hooks that nothing listens to at the time of the call (WP-Cron runs them with the same plugins loaded, so they do nothing). dry_run (default true) lists the events and the refusals. The real run first writes the events (hook, time, schedule, args) to a JSON export in the Data Migrator storage folder.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'hooks'   => $list( 'Hook names, as db-health lists them.', self::MAX_HOOKS ),
						'dry_run' => $dry,
					),
					'required'             => array( 'hooks' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'unschedule_cron' ),
			),
			'optimize-tables' => array(
				'label'       => 'Data Migrator: optimize tables',
				'description' => 'Runs OPTIMIZE TABLE (gives free space back to the disk) on this site\'s tables with more free space than min_free_mb, or on the named ones. One table at a time, within a time budget: the rest come back as "remaining" for the next call. Tables larger than max_table_mb (default 512) are skipped, because OPTIMIZE rebuilds the table and can lock it for a while. dry_run (default true) lists the tables, sizes and free space. No data changes; run it at a quiet hour.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'tables'       => $list( 'Full table names (else every table over min_free_mb).', self::MAX_TABLES ),
						'min_free_mb'  => array(
							'type'    => 'number',
							'minimum' => 0,
							'default' => 10,
						),
						'max_table_mb' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => self::OPT_MB_MAX,
							'default' => self::OPT_MB,
						),
						'dry_run'      => $dry,
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'optimize_tables' ),
			),
		);
		foreach ( $defs as $name => $d ) {
			wp_register_ability(
				'data-migrator/' . $name,
				array(
					'label'               => $d['label'],
					'description'         => $d['description'],
					'category'            => self::CAT,
					'input_schema'        => $d['input'],
					'execute_callback'    => $d['run'],
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'meta'                => array(
						'annotations'  => array(
							'readonly'    => $d['ann'][0],
							'destructive' => $d['ann'][1],
							'idempotent'  => $d['ann'][2],
						),
						'show_in_rest' => false,
					),
				)
			);
		}
	}

	public static function allowed(): bool {
		return current_user_can( 'manage_options' );
	}

	/* =====================================================================
	 * Small helpers
	 * =================================================================== */

	private static function in( $input ): array {
		return is_array( $input ) ? $input : array();
	}

	private static function dry( array $in ): bool {
		return ! array_key_exists( 'dry_run', $in ) || false !== $in['dry_run'];
	}

	/** A list of unique, trimmed strings. */
	private static function strings( $v, int $max ): array {
		$out = array();
		foreach ( (array) $v as $s ) {
			if ( is_string( $s ) ) {
				$s = trim( $s );
				if ( '' !== $s && strlen( $s ) <= 191 ) {
					$out[ $s ] = true;
				}
			}
		}
		return array_slice( array_keys( $out ), 0, $max );
	}

	/** Up to 50 relative core file paths, as strings (1.5.1). */
	private static function paths( $v ): array {
		$out = array();
		foreach ( array_slice( (array) $v, 0, 50 ) as $p ) {
			if ( is_string( $p ) ) {
				$out[] = substr( $p, 0, 255 );
			}
		}
		return $out;
	}

	private static function iso( $ts ): ?string {
		$ts = (int) $ts;
		return $ts > 0 ? gmdate( 'c', $ts ) : null;
	}

	private static function mb( float $bytes ): float {
		return round( $bytes / 1048576, 2 );
	}

	/** Writes need a private storage folder and no other job. */
	private static function write_ready() {
		if ( '' === NM_Storage::dir() ) {
			return new WP_Error( 'nm_storage', 'Data Migrator has no writable storage folder: set one in Data Migrator → Settings. Nothing changed.' );
		}
		if ( 'exposed' === NM_Storage::web_test() ) {
			return new WP_Error( 'nm_exposed', 'The Data Migrator storage folder can be downloaded from a browser, so no export is written there. Set a folder outside the web root in Data Migrator → Settings. Nothing changed.' );
		}
		if ( NM_Backup::running() ) {
			return new WP_Error( 'nm_busy', 'Another Data Migrator job is running (backup, analysis or restore). Try again when it ends. Nothing changed.' );
		}
		return true;
	}

	/* =====================================================================
	 * Exports (JSON state files in <storage>/exports)
	 * =================================================================== */

	/** Writes an export; returns its file name or a WP_Error. */
	private static function export( string $kind, array $data ) {
		$dir = NM_Storage::sub( 'exports' );
		if ( '' === $dir ) {
			return new WP_Error( 'nm_export', 'The export folder could not be created. Nothing changed.' );
		}
		$name = $kind . '-' . gmdate( 'Ymd-His' ) . '-' . NM_Util::hex( 4 ) . '.php';
		$data = array(
			'format'  => 1,
			'plugin'  => 'data-migrator',
			'version' => NM_VERSION,
			'kind'    => $kind,
			'created' => time(),
			'home'    => home_url(),
			'user'    => get_current_user_id(),
		) + $data;
		if ( ! NM_Util::write_state( $dir . '/' . $name, $data ) ) {
			return new WP_Error( 'nm_export', 'The export could not be written (disk space?). Nothing changed.' );
		}
		// Read it back: a deletion follows only a copy that is really there.
		$back = NM_Util::read_state( $dir . '/' . $name );
		if ( ! is_array( $back ) || ( $back['count'] ?? -1 ) !== ( $data['count'] ?? -2 ) ) {
			@unlink( $dir . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'nm_export', 'The export could not be read back. Nothing changed.' );
		}
		self::prune_exports( $dir );
		return $name;
	}

	private static function prune_exports( string $dir ): void {
		$files = array();
		foreach ( (array) glob( $dir . '/*.php' ) as $f ) {
			if ( preg_match( self::EXPORT_RE, basename( (string) $f ) ) ) {
				$files[ (string) $f ] = (int) filemtime( (string) $f );
			}
		}
		arsort( $files );
		foreach ( array_slice( array_keys( $files ), self::KEEP_EXPORTS ) as $f ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}

	/**
	 * Short id of an export (its random part). Outputs carry only this,
	 * never the file name or the folder: the values in an export are for
	 * the site owner, read on the server (Bible §12).
	 */
	private static function export_id( string $file ): string {
		return preg_match( '/-([a-f0-9]{8})\.php$/', $file, $m ) ? $m[1] : '';
	}

	private static function exports_list(): array {
		$dir = NM_Storage::sub( 'exports' );
		$out = array();
		if ( '' === $dir ) {
			return $out;
		}
		foreach ( (array) glob( $dir . '/*.php' ) as $f ) {
			$b = basename( (string) $f );
			if ( ! preg_match( self::EXPORT_RE, $b ) ) {
				continue;
			}
			$d     = NM_Util::read_state( (string) $f );
			$out[] = array(
				'id'      => self::export_id( $b ),
				'kind'    => is_array( $d ) ? (string) ( $d['kind'] ?? '' ) : '',
				'created' => is_array( $d ) ? self::iso( $d['created'] ?? 0 ) : null,
				'count'   => is_array( $d ) ? (int) ( $d['count'] ?? 0 ) : 0,
				'bytes'   => (int) filesize( (string) $f ),
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( (string) $b['created'], (string) $a['created'] );
			}
		);
		return $out;
	}

	/* =====================================================================
	 * backups
	 * =================================================================== */

	public static function backups( $input = null ) {
		$in    = self::in( $input );
		$id    = isset( $in['id'] ) && is_string( $in['id'] ) ? $in['id'] : '';
		$limit = isset( $in['limit'] ) ? max( 1, min( 100, (int) $in['limit'] ) ) : 20;
		if ( '' !== $id && ! preg_match( NM_Storage::ID_RE, $id ) ) {
			return new WP_Error( 'nm_args', 'id must be 32 hex characters.' );
		}
		if ( '' === NM_Storage::dir() ) {
			return new WP_Error( 'nm_storage', 'Data Migrator has no writable storage folder: set one in Data Migrator → Settings.' );
		}
		$all = NM_Storage::all();
		if ( '' !== $id ) {
			$all = array_values(
				array_filter(
					$all,
					static function ( $m ) use ( $id ) {
						return $m['id'] === $id;
					}
				)
			);
			if ( ! $all ) {
				return new WP_Error( 'nm_args', 'No backup with this id.' );
			}
		}
		$rows = array();
		foreach ( array_slice( $all, 0, $limit ) as $m ) {
			$rows[] = self::backup_row( $m, '' !== $id && ! empty( $in['verify'] ) );
		}
		$run = NM_Backup::running();
		$st  = get_option( 'nm_state', array() );
		$st  = is_array( $st ) ? $st : array();
		return array(
			'storage' => array(
				'ready'       => true,
				'web'         => (string) ( $st['web'] ?? 'unknown' ),
				'web_checked' => self::iso( $st['web_time'] ?? 0 ),
				'used_bytes'  => (int) NM_Storage::used(),
				'free_bytes'  => (int) NM_Util::free_space( NM_Storage::dir() ),
			),
			'dropbox' => array(
				'connected' => NM_Dropbox::connected(),
				'folder'    => NM_Remote::folder_label( NM_Dropbox::folder() ),
			),
			'running' => $run ? array(
				'job'     => (string) $run['id'],
				'type'    => (string) ( $run['type'] ?? '' ),
				'phase'   => (string) ( $run['phase'] ?? '' ),
				'started' => self::iso( $run['created'] ?? 0 ),
			) : null,
			'total'   => count( $all ),
			'backups' => $rows,
			'exports' => self::exports_list(),
		);
	}

	private static function backup_row( array $m, bool $verify ): array {
		$parts   = array();
		$on_disk = true;
		$local   = NM_Remote::has_local( $m );
		foreach ( (array) ( $m['parts'] ?? array() ) as $p ) {
			$file = (string) ( $p['file'] ?? '' );
			$path = NM_Storage::part_path( $file );
			$size = (int) ( $p['size'] ?? 0 );
			$here = '' !== $path && is_file( $path ) && (int) filesize( $path ) === $size;
			if ( $local && ! $here ) {
				$on_disk = false;
			}
			$parts[] = array(
				'file'  => $file,
				'size'  => $size,
				'local' => $here,
			);
		}
		$remote = (array) ( $m['remote'] ?? array() );
		$row    = array(
			'id'        => (string) $m['id'],
			'created'   => self::iso( $m['created'] ?? 0 ),
			'status'    => (string) ( $m['status'] ?? '' ),
			'scope'     => (string) ( $m['scope'] ?? '' ),
			'note'      => (string) ( $m['note'] ?? '' ),
			'scheduled' => '' !== (string) ( $m['sched'] ?? '' ),
			'encrypted' => ! empty( $m['enc'] ),
			'size'      => (int) ( $m['size'] ?? 0 ),
			'parts'     => $parts,
			'local'     => array(
				'kept'     => $local,
				'complete' => $local && $on_disk && (bool) $parts,
			),
			'dropbox'   => $remote ? array(
				'state'    => (string) ( $remote['state'] ?? '' ),
				'uploaded' => self::iso( $remote['time'] ?? 0 ),
				'folder'   => NM_Remote::folder_label( NM_Remote::folder_of( $m ) ),
				'error'    => (string) ( $remote['error'] ?? '' ),
			) : null,
			'manifest'  => self::manifest_summary( $m, $local && $on_disk ),
			'integrity' => is_array( $m['integrity'] ?? null ) ? array(
				'status'  => (string) ( $m['integrity']['status'] ?? '' ),
				'meaning' => 'WordPress core files (outside wp-content) checked against the official checksums of api.wordpress.org when the backup was taken: changed = core files whose content differs, missing = core files not on disk, extra = files in wp-admin/ or wp-includes/ that core does not ship. Not about the backup itself; check the files listed.',
				'changed' => count( (array) ( $m['integrity']['changed'] ?? array() ) ),
				'missing' => count( (array) ( $m['integrity']['missing'] ?? array() ) ),
				'extra'   => count( (array) ( $m['integrity']['extra'] ?? array() ) ),
				'files'   => array(
					'changed' => self::paths( $m['integrity']['changed'] ?? array() ),
					'missing' => self::paths( $m['integrity']['missing'] ?? array() ),
					'extra'   => self::paths( $m['integrity']['extra'] ?? array() ),
				),
			) : null,
			'warnings'  => array_slice( array_map( 'strval', (array) ( $m['warn'] ?? array() ) ), 0, 10 ),
			'error'     => (string) ( $m['error'] ?? '' ),
		);
		if ( $verify ) {
			$row['verify'] = self::verify_parts( $m );
		}
		return $row;
	}

	/**
	 * Tables with rows and files from the metadata (1.5.0+) or, for older
	 * backups, from nm/manifest.json in the last local part when it is not
	 * encrypted.
	 */
	private static function manifest_summary( array $m, bool $local ): array {
		$out = array(
			'source' => 'meta',
			'db'     => ! empty( $m['db'] ),
			'tables' => (int) ( $m['tables'] ?? 0 ),
			'rows'   => null,
			'files'  => (int) ( $m['files'] ?? 0 ),
			'bytes'  => isset( $m['bytes'] ) ? (int) $m['bytes'] : null,
		);
		if ( isset( $m['rows'] ) && is_array( $m['rows'] ) ) {
			$out['rows'] = array_map( 'intval', $m['rows'] );
			return $out;
		}
		if ( ! $local || ! empty( $m['enc'] ) || 'done' !== ( $m['status'] ?? '' ) ) {
			return $out;
		}
		$parts = (array) ( $m['parts'] ?? array() );
		$last  = end( $parts );
		$path  = is_array( $last ) ? NM_Storage::part_path( (string) ( $last['file'] ?? '' ) ) : '';
		if ( '' === $path || ! is_file( $path ) ) {
			return $out;
		}
		$zr = new NM_Zip_Reader( $path );
		if ( $zr->open() ) {
			$e   = $zr->find( 'nm/manifest.json' );
			$raw = $e && ! NM_Zip_Reader::encrypted( $e ) ? $zr->read( $e ) : false;
			$man = is_string( $raw ) ? json_decode( $raw, true ) : null;
			if ( is_array( $man ) ) {
				$out['source'] = 'manifest';
				$out['rows']   = array_map( 'intval', (array) ( $man['tables'] ?? array() ) );
				$out['tables'] = count( $out['rows'] );
				$out['files']  = (int) ( $man['files']['count'] ?? $out['files'] );
				$out['bytes']  = (int) ( $man['files']['bytes'] ?? 0 );
			}
		}
		$zr->close();
		return $out;
	}

	/** sha256 of the local parts against the recorded values, within the budget. */
	private static function verify_parts( array $m ): array {
		$end  = microtime( true ) + self::BUDGET;
		$res  = array();
		$ok   = true;
		$part = false;
		foreach ( (array) ( $m['parts'] ?? array() ) as $p ) {
			$file = (string) ( $p['file'] ?? '' );
			$path = NM_Storage::part_path( $file );
			if ( microtime( true ) > $end ) {
				$part  = true;
				$res[] = array(
					'file'   => $file,
					'result' => 'not checked (time)',
				);
				continue;
			}
			if ( '' === $path || ! is_file( $path ) ) {
				$ok    = false;
				$res[] = array(
					'file'   => $file,
					'result' => 'missing',
				);
				continue;
			}
			$good  = hash_equals( (string) ( $p['sha256'] ?? '' ), (string) hash_file( 'sha256', $path ) );
			$ok    = $ok && $good;
			$res[] = array(
				'file'   => $file,
				'result' => $good ? 'ok' : 'mismatch',
			);
		}
		return array(
			'ok'      => $ok && ! $part,
			'partial' => $part,
			'parts'   => $res,
		);
	}

	/* =====================================================================
	 * Table discovery and the code search
	 * =================================================================== */

	/** name => [rows, size, free, engine, type] for the whole database. */
	private static function tables(): array {
		global $wpdb;
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- a fresh look at the tables.
		$rows = $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$name = (string) $r['Name'];
			if ( NM_Dumper::ours( $name ) ) {
				continue;
			}
			$out[ $name ] = array(
				'rows'   => (int) $r['Rows'],
				'size'   => (int) $r['Data_length'] + (int) $r['Index_length'],
				'free'   => (int) $r['Data_free'],
				'engine' => (string) $r['Engine'],
				'view'   => null === $r['Engine'] && 'VIEW' === strtoupper( (string) $r['Comment'] ),
			);
		}
		return $out;
	}

	/** Prefixed names of WordPress's own tables. */
	private static function core_tables(): array {
		global $wpdb;
		return array_values( (array) $wpdb->tables( 'all', true ) );
	}

	/** Base names of the core tables (posts, options, …). */
	private static function core_bases(): array {
		global $wpdb;
		return array_merge( $wpdb->tables, $wpdb->old_tables, $wpdb->global_tables, $wpdb->ms_global_tables );
	}

	/** Likely owner folder of a table (hint only). */
	private static function owner( string $short ): string {
		$best = '';
		$len  = 0;
		foreach ( self::OWNERS as $pre => $folder ) {
			if ( 0 === strpos( $short, $pre ) && strlen( $pre ) > $len ) {
				$best = $folder;
				$len  = strlen( $pre );
			}
		}
		return $best;
	}

	/**
	 * Why a table may not be dropped, '' when it may (before the code
	 * search). $short is the name without the site's prefix.
	 */
	private static function hard_refusal( string $name, ?array $info = null ): string {
		global $wpdb;
		if ( null === $info ) {
			return 'no such table (give the full name, with the table prefix ' . $wpdb->prefix . ')';
		}
		if ( ! empty( $info['view'] ) ) {
			return 'a view, not a table';
		}
		if ( 0 !== strpos( $name, $wpdb->prefix ) ) {
			return 'not this site\'s table prefix (' . $wpdb->prefix . ')';
		}
		if ( in_array( $name, self::core_tables(), true ) ) {
			return 'a WordPress core table';
		}
		$short = substr( $name, strlen( $wpdb->prefix ) );
		foreach ( self::core_bases() as $base ) {
			if ( $short === $base || (bool) preg_match( '/(^|_)' . preg_quote( $base, '/' ) . '$/', $short ) ) {
				return 'a core table name with another prefix (another site in this database?)';
			}
		}
		return '';
	}

	/**
	 * Full table names for the names given. A name that is not a table of
	 * the database but is one with this site's table prefix in front (the
	 * "short" name db-health lists, e.g. wlr_logs) becomes the full name
	 * (1.5.1). Anything else stays as given, so the refusals still apply.
	 */
	private static function full_names( array $names, array $tables ): array {
		global $wpdb;
		$out = array();
		foreach ( $names as $n ) {
			if ( ! isset( $tables[ $n ] ) && isset( $tables[ $wpdb->prefix . $n ] ) ) {
				$n = $wpdb->prefix . $n;
			}
			$out[ $n ] = true;
		}
		return array_keys( $out );
	}

	/**
	 * Searches installed plugins, mu-plugins and themes (not Data Migrator
	 * itself) for each name.
	 *
	 * @param string[] $needles Lower-case names (without the table prefix).
	 * @return array name => relative file that names it, '' when none was
	 *               found; 'complete' => false when time or size ran out.
	 */
	private static function code_search( array $needles, float $end ): array {
		$found = array_fill_keys( $needles, '' );
		$left  = $needles;
		$roots = array(
			'plugins'    => WP_PLUGIN_DIR,
			'mu-plugins' => WPMU_PLUGIN_DIR,
			'themes'     => get_theme_root(),
		);
		// Data Migrator itself names table examples in its texts: not a user.
		$own   = NM_Util::norm( dirname( NM_FILE ) ) . '/';
		$done  = true;
		foreach ( $roots as $label => $root ) {
			if ( ! $left || ! is_dir( $root ) ) {
				continue;
			}
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
			try {
				foreach ( $it as $f ) {
					if ( microtime( true ) > $end ) {
						$done = false;
						break 2;
					}
					if ( ! $f->isFile() || $f->getSize() > 4194304 || 0 === strpos( NM_Util::norm( $f->getPathname() ), $own ) ) {
						continue;
					}
					$ext = strtolower( $f->getExtension() );
					if ( ! in_array( $ext, array( 'php', 'inc', 'sql', 'json' ), true ) ) {
						continue;
					}
					$body = strtolower( (string) @file_get_contents( $f->getPathname() ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					foreach ( $left as $k => $n ) {
						if ( false !== strpos( $body, $n ) ) {
							$found[ $n ] = $label . '/' . ltrim( str_replace( '\\', '/', substr( $f->getPathname(), strlen( $root ) ) ), '/' );
							unset( $left[ $k ] );
						}
					}
					if ( ! $left ) {
						break;
					}
				}
			} catch ( Exception $e ) {
				$done = false;
			}
		}
		return array(
			'found'    => $found,
			'complete' => $done || ! $left,
		);
	}

	/**
	 * Verdicts for tables: name => [short, owner, owner_installed, verdict,
	 * used_by, refusal]. Verdict: core | refused | in_use | unused | unknown.
	 */
	private static function verdicts( array $names, array $tables, bool $search, float $end ): array {
		global $wpdb;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$folders = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			$folders[ dirname( $file ) ] = true;
		}
		$out     = array();
		$needles = array();
		foreach ( $names as $name ) {
			$short = 0 === strpos( $name, $wpdb->prefix ) ? substr( $name, strlen( $wpdb->prefix ) ) : $name;
			$owner = self::owner( $short );
			$ref   = self::hard_refusal( $name, $tables[ $name ] ?? null );
			$row   = array(
				'short'           => $short,
				'owner'           => '' === $owner ? null : $owner,
				'owner_installed' => '' === $owner ? null : isset( $folders[ $owner ] ),
				'verdict'         => '' === $ref ? 'unknown' : ( 'a WordPress core table' === $ref ? 'core' : 'refused' ),
				'used_by'         => null,
				'refusal'         => '' === $ref ? null : $ref,
			);
			if ( '' === $ref && strlen( $short ) < 3 ) {
				$row['verdict'] = 'refused';
				$row['refusal'] = 'name too short to search for';
			} elseif ( '' === $ref ) {
				$needles[ $name ] = strtolower( $short );
			}
			$out[ $name ] = $row;
		}
		if ( $search && $needles ) {
			$s = self::code_search( array_values( array_unique( $needles ) ), $end );
			foreach ( $needles as $name => $n ) {
				$hit = (string) ( $s['found'][ $n ] ?? '' );
				if ( '' !== $hit ) {
					$out[ $name ]['verdict'] = 'in_use';
					$out[ $name ]['used_by'] = $hit;
				} elseif ( $s['complete'] ) {
					$out[ $name ]['verdict'] = 'unused';
				}
			}
		}
		// A known owner that is installed keeps its tables whatever the search says.
		foreach ( $out as $name => $row ) {
			if ( true === $row['owner_installed'] && in_array( $row['verdict'], array( 'unused', 'unknown' ), true ) ) {
				$out[ $name ]['verdict'] = 'in_use';
				$out[ $name ]['used_by'] = 'plugins/' . $row['owner'] . '/ (installed)';
			}
		}
		return $out;
	}

	/* =====================================================================
	 * db-health
	 * =================================================================== */

	public static function db_health( $input = null ) {
		global $wpdb;
		$in      = self::in( $input );
		$end     = microtime( true ) + self::BUDGET;
		$minfree = isset( $in['min_free_mb'] ) ? max( 0.0, (float) $in['min_free_mb'] ) : 10.0;
		$top     = isset( $in['top'] ) ? max( 1, min( 100, (int) $in['top'] ) ) : 20;
		$search  = ! isset( $in['search'] ) || false !== $in['search'];
		$tables  = self::tables();
		$core    = self::core_tables();

		$sum   = array(
			'count' => 0,
			'bytes' => 0,
			'free'  => 0,
		);
		$extra = array();
		$opt   = array();
		foreach ( $tables as $name => $t ) {
			if ( 0 !== strpos( $name, $wpdb->prefix ) ) {
				continue;
			}
			++$sum['count'];
			$sum['bytes'] += $t['size'];
			$sum['free']  += $t['free'];
			if ( ! in_array( $name, $core, true ) && empty( $t['view'] ) ) {
				$extra[] = $name;
			}
			if ( empty( $t['view'] ) && $t['free'] > $minfree * 1048576 ) {
				$opt[] = array(
					'table'   => $name,
					'size_mb' => self::mb( $t['size'] ),
					'free_mb' => self::mb( $t['free'] ),
					'engine'  => $t['engine'],
				);
			}
		}
		usort(
			$opt,
			static function ( $a, $b ) {
				return $b['free_mb'] <=> $a['free_mb'];
			}
		);
		$other = array_values(
			array_filter(
				array_keys( $tables ),
				static function ( $n ) use ( $wpdb ) {
					return 0 !== strpos( $n, $wpdb->prefix );
				}
			)
		);

		$ver  = self::verdicts( $extra, $tables, $search, $end );
		$list = array();
		foreach ( $ver as $name => $v ) {
			$list[] = array(
				'table'   => $name,
				'rows'    => $tables[ $name ]['rows'],
				'size_mb' => self::mb( $tables[ $name ]['size'] ),
				'free_mb' => self::mb( $tables[ $name ]['free'] ),
			) + $v;
		}

		return array(
			'prefix'          => $wpdb->prefix,
			'tables'          => array(
				'count'   => $sum['count'],
				'size_mb' => self::mb( $sum['bytes'] ),
				'free_mb' => self::mb( $sum['free'] ),
			),
			'other_prefix'    => $other,
			'non_core_tables' => $list,
			'optimize'        => array(
				'min_free_mb' => $minfree,
				'tables'      => $opt,
			),
			'autoload'        => self::autoload( $top ),
			'option_prefixes' => self::prefix_counts( self::strings( $in['prefixes'] ?? array(), 20 ) ),
			'cron_orphans'    => self::cron_orphans(),
			'searched'        => $search,
		);
	}

	/** Values of the autoload column that load on every request. */
	private static function autoload_values(): array {
		return function_exists( 'wp_autoload_values_to_autoload' ) ? (array) wp_autoload_values_to_autoload() : array( 'yes', 'on', 'auto-on', 'auto' );
	}

	private static function autoload( int $top ): array {
		global $wpdb;
		$vals = self::autoload_values();
		$in   = implode( ',', array_fill( 0, count( $vals ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above.
		$sum  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(option_value)),0) AS b FROM {$wpdb->options} WHERE autoload IN ($in)", $vals ), ARRAY_A );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS b FROM {$wpdb->options} WHERE autoload IN ($in) ORDER BY b DESC LIMIT %d", array_merge( $vals, array( $top ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'count'    => (int) ( $sum['n'] ?? 0 ),
			'bytes'    => (int) ( $sum['b'] ?? 0 ),
			'kb'       => round( (int) ( $sum['b'] ?? 0 ) / 1024, 1 ),
			'top'      => array_map(
				static function ( $r ) {
					return array(
						'name'  => (string) $r['option_name'],
						'bytes' => (int) $r['b'],
					);
				},
				(array) $rows
			),
			'loads_as' => $vals,
		);
	}

	private static function prefix_counts( array $prefixes ): array {
		global $wpdb;
		$out = array();
		foreach ( $prefixes as $p ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$r     = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(option_value)),0) AS b FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $p ) . '%' ), ARRAY_A );
			$out[] = array(
				'prefix'  => $p,
				'options' => (int) ( $r['n'] ?? 0 ),
				'bytes'   => (int) ( $r['b'] ?? 0 ),
				'refusal' => self::option_prefix_refusal( $p ),
			);
		}
		return $out;
	}

	/** Hooks of the cron array that nothing listens to: hook => summary. */
	private static function cron_orphans(): array {
		$cron = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$out  = array();
		foreach ( (array) $cron as $ts => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $events ) {
				$hook = (string) $hook;
				if ( has_action( $hook ) ) {
					continue;
				}
				if ( ! isset( $out[ $hook ] ) ) {
					$out[ $hook ] = array(
						'hook'     => $hook,
						'events'   => 0,
						'next'     => null,
						'schedule' => null,
					);
				}
				foreach ( (array) $events as $e ) {
					++$out[ $hook ]['events'];
					if ( null === $out[ $hook ]['next'] ) {
						$out[ $hook ]['next']     = self::iso( $ts );
						$out[ $hook ]['schedule'] = is_array( $e ) && ! empty( $e['schedule'] ) ? (string) $e['schedule'] : 'single';
					}
				}
			}
		}
		return array_values( $out );
	}

	/* =====================================================================
	 * drop-tables
	 * =================================================================== */

	public static function drop_tables( $input = null ) {
		global $wpdb;
		$in     = self::in( $input );
		$dry    = self::dry( $in );
		$end    = microtime( true ) + self::BUDGET;
		$tables = self::tables();
		$want   = self::full_names( self::strings( $in['tables'] ?? array(), self::MAX_TABLES ), $tables );
		$prefix = isset( $in['prefix'] ) && is_string( $in['prefix'] ) ? $in['prefix'] : '';
		if ( '' !== $prefix ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]{3,64}$/', $prefix ) ) {
				return new WP_Error( 'nm_args', 'prefix: 3-64 letters, digits or underscores.' );
			}
			foreach ( array_keys( $tables ) as $n ) {
				if ( 0 === strpos( $n, $wpdb->prefix . $prefix ) ) {
					$want[] = $n;
				}
			}
			$want = array_values( array_unique( $want ) );
		}
		if ( ! $want ) {
			return new WP_Error( 'nm_args', 'Give tables or a prefix that matches at least one table.' );
		}
		if ( count( $want ) > self::MAX_TABLES ) {
			return new WP_Error( 'nm_args', 'At most ' . self::MAX_TABLES . ' tables per call.' );
		}

		$ver   = self::verdicts( $want, $tables, true, $end );
		$go    = array();
		$refus = array();
		foreach ( $ver as $name => $v ) {
			if ( 'unused' === $v['verdict'] ) {
				$go[ $name ] = array(
					'table'   => $name,
					'rows'    => $tables[ $name ]['rows'],
					'size_mb' => self::mb( $tables[ $name ]['size'] ),
					'owner'   => $v['owner'],
				);
				continue;
			}
			$refus[] = array(
				'table'   => $name,
				'verdict' => $v['verdict'],
				'reason'  => null !== $v['refusal'] ? $v['refusal'] : ( 'in_use' === $v['verdict'] ? 'used by ' . $v['used_by'] : 'the code search did not finish in time; try again' ),
			);
		}
		$out = array(
			'dry_run' => $dry,
			'tables'  => array_values( $go ),
			'refused' => $refus,
			'rows'    => array_sum( array_column( $go, 'rows' ) ),
			'size_mb' => round( array_sum( array_column( $go, 'size_mb' ) ), 2 ),
		);
		if ( $dry || ! $go ) {
			$out['note'] = $go ? 'Nothing changed. Run again with dry_run = false to back up these tables and drop them.' : 'Nothing to drop.';
			return $out;
		}

		$ready = self::write_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$names  = array_keys( $go );
		$backup = isset( $in['backup_id'] ) && is_string( $in['backup_id'] ) ? self::backup_holding( $in['backup_id'], $names ) : self::backup_tables( $names, $end + 25.0 );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		$dropped = array();
		$failed  = array();
		foreach ( $names as $name ) {
			// Checked again right before the drop: still there, still not core.
			if ( '' !== self::hard_refusal( $name, self::tables()[ $name ] ?? null ) ) {
				$failed[] = array(
					'table'  => $name,
					'reason' => 'changed since the check',
				);
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifier escaped by NM_DB::ident.
			$ok = false !== $wpdb->query( 'DROP TABLE ' . NM_DB::ident( $name ) );
			if ( $ok ) {
				$dropped[] = $name;
			} else {
				$failed[] = array(
					'table'  => $name,
					'reason' => 'the database refused: ' . substr( (string) $wpdb->last_error, 0, 200 ),
				);
			}
		}
		NM_Util::log( 'ability drop-tables: ' . count( $dropped ) . ' dropped (' . implode( ', ', $dropped ) . '), backup ' . $backup );
		$out['backup_id'] = $backup;
		$out['dropped']   = $dropped;
		$out['failed']    = $failed;
		$out['restore']   = 'Data Migrator → Backups → backup ' . $backup . ' → Restore, database only: it brings back these tables and leaves every other table as it is.';
		return $out;
	}

	/** A finished backup of the last 24 h that holds every table, or WP_Error. */
	private static function backup_holding( string $id, array $names ) {
		$m = preg_match( NM_Storage::ID_RE, $id ) ? NM_Storage::meta( $id ) : null;
		if ( ! $m || 'done' !== ( $m['status'] ?? '' ) || empty( $m['db'] ) ) {
			return new WP_Error( 'nm_backup', 'backup_id is not a finished backup with the database. Nothing changed.' );
		}
		if ( time() - (int) ( $m['created'] ?? 0 ) > DAY_IN_SECONDS ) {
			return new WP_Error( 'nm_backup', 'backup_id is older than 24 hours: take a new one. Nothing changed.' );
		}
		if ( ! NM_Remote::has_local( $m ) && ! NM_Remote::in_dropbox( $m ) ) {
			return new WP_Error( 'nm_backup', 'backup_id has no complete copy here or in Dropbox. Nothing changed.' );
		}
		$sum  = self::manifest_summary( $m, NM_Remote::has_local( $m ) );
		$have = is_array( $sum['rows'] ) ? array_keys( $sum['rows'] ) : null;
		if ( null === $have ) {
			// Before 1.5.0 a full or database backup held every table of the prefix.
			if ( ! in_array( $m['scope'] ?? '', array( 'full', 'db' ), true ) ) {
				return new WP_Error( 'nm_backup', 'Cannot tell whether backup_id holds these tables. Nothing changed.' );
			}
			return $id;
		}
		$miss = array_diff( $names, $have );
		if ( $miss ) {
			return new WP_Error( 'nm_backup', 'backup_id does not hold: ' . implode( ', ', $miss ) . '. Nothing changed.' );
		}
		return $id;
	}

	/**
	 * A Data Migrator backup of exactly these tables, run to the end in
	 * this request. Returns its id, or WP_Error (the job is cancelled and
	 * nothing is dropped).
	 */
	private static function backup_tables( array $names, float $end ) {
		$job = NM_Backup::start(
			array(
				'scope'       => 'db',
				'only_tables' => $names,
				'dest'        => 'local',
				'note'        => 'Before drop-tables (ability)',
			)
		);
		if ( is_wp_error( $job ) ) {
			return new WP_Error( 'nm_backup', 'The backup before the drop did not start: ' . $job->get_error_message() . ' Nothing changed.' );
		}
		$prev       = NM_Util::$cap;
		NM_Util::$cap = 8.0;
		$p          = array( 'status' => 'running' );
		while ( microtime( true ) < $end ) {
			$p = NM_Backup::step( (string) $job['id'] );
			if ( 'running' !== ( $p['status'] ?? '' ) && 'busy' !== ( $p['status'] ?? '' ) ) {
				break;
			}
		}
		NM_Util::$cap = $prev;
		$meta = NM_Storage::meta( (string) $job['backup'] );
		if ( ! $meta || 'done' !== ( $meta['status'] ?? '' ) ) {
			NM_Backup::cancel( (string) $job['id'], 'The drop-tables ability stopped it: it did not finish in time.' );
			return new WP_Error( 'nm_backup', 'The backup of these tables did not finish in time, so nothing was dropped. Take a database backup in Data Migrator and pass its id as backup_id.' );
		}
		$miss = array_diff( $names, array_keys( (array) ( $meta['rows'] ?? array() ) ) );
		if ( $miss ) {
			return new WP_Error( 'nm_backup', 'The backup is missing: ' . implode( ', ', $miss ) . '. Nothing was dropped.' );
		}
		return (string) $job['backup'];
	}

	/* =====================================================================
	 * delete-options
	 * =================================================================== */

	/** WordPress's own option names, with the prefixed user roles option. */
	private static function core_option_names(): array {
		global $wpdb;
		return array_merge( self::CORE_OPTIONS, array( $wpdb->prefix . 'user_roles' ) );
	}

	/** Why a prefix may not be used, '' when it may. */
	private static function option_prefix_refusal( string $p ): string {
		if ( ! preg_match( '/^[A-Za-z0-9_\-.]{3,64}$/', $p ) ) {
			return 'a prefix is 3-64 letters, digits, _ - or .';
		}
		$lp = strtolower( $p );
		foreach ( self::KEEP_PREFIXES as $k ) {
			if ( 0 === strpos( $lp, $k ) || 0 === strpos( $k, $lp ) ) {
				return 'protected prefix (' . $k . ': WordPress, WooCommerce or the Noxpress suite)';
			}
		}
		foreach ( self::core_option_names() as $o ) {
			if ( 0 === strpos( strtolower( $o ), $lp ) ) {
				return 'matches the WordPress option "' . $o . '"';
			}
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$norm = trim( str_replace( array( '_', '.' ), '-', $lp ), '-' );
		foreach ( array_keys( get_plugins() ) as $file ) {
			$folder = strtolower( dirname( $file ) );
			$folder = '.' === $folder ? strtolower( basename( $file, '.php' ) ) : $folder;
			$flat = str_replace( '-', '', $folder );
			$nflt = str_replace( '-', '', $norm );
			// Either way round: "updraft" in "updraftplus", or "jetpack_foo" for "jetpack".
			if ( false !== strpos( $folder, $norm ) || false !== strpos( $flat, $nflt ) || ( strlen( $flat ) >= 3 && 0 === strpos( $nflt, $flat ) ) ) {
				return 'the plugin ' . $folder . ' is installed';
			}
		}
		foreach ( array( get_stylesheet(), get_template() ) as $theme ) {
			if ( false !== strpos( strtolower( $theme ), $norm ) ) {
				return 'the theme ' . $theme . ' is in use';
			}
		}
		return '';
	}

	public static function delete_options( $input = null ) {
		global $wpdb;
		$in     = self::in( $input );
		$dry    = self::dry( $in );
		$trans  = ! empty( $in['transients'] );
		$pres   = self::strings( $in['prefixes'] ?? array(), 20 );
		$refus  = array();
		$likes  = array();
		foreach ( $pres as $p ) {
			$why = self::option_prefix_refusal( $p );
			if ( '' !== $why ) {
				$refus[] = array(
					'prefix' => $p,
					'reason' => $why,
				);
				continue;
			}
			$likes[] = $wpdb->esc_like( $p ) . '%';
			if ( $trans ) {
				foreach ( array( '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $t ) {
					$likes[] = $wpdb->esc_like( $t . $p ) . '%';
				}
			}
		}
		if ( ! $pres ) {
			return new WP_Error( 'nm_args', 'Give at least one prefix.' );
		}
		$out = array(
			'dry_run' => $dry,
			'refused' => $refus,
			'count'   => 0,
			'bytes'   => 0,
			'options' => array(),
		);
		if ( ! $likes ) {
			$out['note'] = 'Nothing to delete.';
			return $out;
		}
		$where = implode( ' OR ', array_fill( 0, count( $likes ), 'option_name LIKE %s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above.
		$sum = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(option_value)),0) AS b FROM {$wpdb->options} WHERE ($where)", $likes ), ARRAY_A );
		// phpcs:enable
		$n            = (int) ( $sum['n'] ?? 0 );
		$out['count'] = $n;
		$out['bytes'] = (int) ( $sum['b'] ?? 0 );
		if ( $n > self::MAX_OPTIONS ) {
			return new WP_Error( 'nm_args', $n . ' options match; at most ' . self::MAX_OPTIONS . ' per call. Use narrower prefixes. Nothing changed.' );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value, autoload FROM {$wpdb->options} WHERE ($where) ORDER BY LENGTH(option_value) DESC", $likes ), ARRAY_A );
		// phpcs:enable
		$rows = (array) $rows;
		// Never a protected name, whatever the prefix matched.
		$core = self::core_option_names();
		$rows = array_values(
			array_filter(
				$rows,
				static function ( $r ) use ( $core ) {
					return ! in_array( (string) $r['option_name'], $core, true );
				}
			)
		);
		foreach ( array_slice( $rows, 0, 200 ) as $r ) {
			$out['options'][] = array(
				'name'     => (string) $r['option_name'],
				'bytes'    => strlen( (string) $r['option_value'] ),
				'autoload' => (string) $r['autoload'],
			);
		}
		if ( $dry || ! $rows ) {
			$out['note'] = $rows ? 'Nothing changed. Run again with dry_run = false to export these options and delete them.' : 'Nothing to delete.';
			return $out;
		}
		$ready = self::write_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$file = self::export(
			'options',
			array(
				'prefixes' => $pres,
				'count'    => count( $rows ),
				'rows'     => array_map(
					static function ( $r ) {
						return array(
							'option_name'  => (string) $r['option_name'],
							'option_value' => (string) $r['option_value'],
							'autoload'     => (string) $r['autoload'],
						);
					},
					$rows
				),
			)
		);
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$deleted = 0;
		foreach ( array_chunk( array_column( $rows, 'option_id' ), 500 ) as $ids ) {
			$ids = array_map( 'intval', $ids );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- integers only.
			$deleted += (int) $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_id IN (" . implode( ',', $ids ) . ')' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		foreach ( $rows as $r ) {
			wp_cache_delete( (string) $r['option_name'], 'options' );
		}
		NM_Util::log( 'ability delete-options: ' . $deleted . ' options deleted (' . implode( ', ', $pres ) . '), export ' . $file );
		$out['deleted'] = $deleted;
		$out['export']  = self::export_id( $file );
		return $out;
	}

	/* =====================================================================
	 * unschedule-cron
	 * =================================================================== */

	public static function unschedule_cron( $input = null ) {
		$in    = self::in( $input );
		$dry   = self::dry( $in );
		$hooks = self::strings( $in['hooks'] ?? array(), self::MAX_HOOKS );
		if ( ! $hooks ) {
			return new WP_Error( 'nm_args', 'Give at least one hook.' );
		}
		$cron   = function_exists( '_get_cron_array' ) ? (array) _get_cron_array() : array();
		$events = array();
		$refus  = array();
		$go     = array();
		foreach ( $hooks as $h ) {
			if ( has_action( $h ) ) {
				$refus[] = array(
					'hook'   => $h,
					'reason' => 'something listens to it',
				);
				continue;
			}
			$found = false;
			foreach ( $cron as $ts => $byhook ) {
				if ( ! is_array( $byhook ) || ! isset( $byhook[ $h ] ) ) {
					continue;
				}
				foreach ( (array) $byhook[ $h ] as $e ) {
					$found    = true;
					$events[] = array(
						'hook'     => $h,
						'time'     => (int) $ts,
						'schedule' => is_array( $e ) && ! empty( $e['schedule'] ) ? (string) $e['schedule'] : '',
						'interval' => is_array( $e ) ? (int) ( $e['interval'] ?? 0 ) : 0,
						'args'     => is_array( $e ) ? (array) ( $e['args'] ?? array() ) : array(),
					);
				}
			}
			if ( $found ) {
				$go[] = $h;
			} else {
				$refus[] = array(
					'hook'   => $h,
					'reason' => 'no scheduled event',
				);
			}
		}
		$out = array(
			'dry_run' => $dry,
			'hooks'   => $go,
			'events'  => array_map(
				static function ( $e ) {
					return array(
						'hook'     => $e['hook'],
						'next'     => gmdate( 'c', $e['time'] ),
						'schedule' => '' === $e['schedule'] ? 'single' : $e['schedule'],
						'args'     => count( $e['args'] ),
					);
				},
				$events
			),
			'refused' => $refus,
		);
		if ( $dry || ! $go ) {
			$out['note'] = $go ? 'Nothing changed. Run again with dry_run = false to export these events and remove them.' : 'Nothing to remove.';
			return $out;
		}
		$ready = self::write_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$file = self::export(
			'cron',
			array(
				'count'  => count( $events ),
				'events' => $events,
			)
		);
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$removed = 0;
		foreach ( $go as $h ) {
			$r = wp_unschedule_hook( $h );
			if ( is_int( $r ) ) {
				$removed += $r;
			}
		}
		NM_Util::log( 'ability unschedule-cron: ' . $removed . ' events removed (' . implode( ', ', $go ) . '), export ' . $file );
		$out['removed'] = $removed;
		$out['export']  = self::export_id( $file );
		return $out;
	}

	/* =====================================================================
	 * optimize-tables
	 * =================================================================== */

	public static function optimize_tables( $input = null ) {
		global $wpdb;
		$in      = self::in( $input );
		$dry     = self::dry( $in );
		$minfree = isset( $in['min_free_mb'] ) ? max( 0.0, (float) $in['min_free_mb'] ) : 10.0;
		$maxmb   = isset( $in['max_table_mb'] ) ? max( 1, min( self::OPT_MB_MAX, (int) $in['max_table_mb'] ) ) : self::OPT_MB;
		$tables  = self::tables();
		$named   = self::strings( $in['tables'] ?? array(), self::MAX_TABLES );
		$cands   = $named ? $named : array_keys( $tables );
		$go      = array();
		$skip    = array();
		foreach ( $cands as $name ) {
			$t = $tables[ $name ] ?? null;
			if ( ! $t || ! empty( $t['view'] ) || 0 !== strpos( $name, $wpdb->prefix ) ) {
				if ( $named ) {
					$skip[] = array(
						'table'  => $name,
						'reason' => $t ? 'not a table of this site\'s prefix' : 'no such table',
					);
				}
				continue;
			}
			if ( ! $named && $t['free'] <= $minfree * 1048576 ) {
				continue;
			}
			if ( $t['size'] > $maxmb * 1048576 ) {
				$skip[] = array(
					'table'  => $name,
					'reason' => 'larger than max_table_mb (' . $maxmb . ' MB)',
				);
				continue;
			}
			$go[ $name ] = array(
				'table'   => $name,
				'engine'  => $t['engine'],
				'size_mb' => self::mb( $t['size'] ),
				'free_mb' => self::mb( $t['free'] ),
			);
		}
		uasort(
			$go,
			static function ( $a, $b ) {
				return $b['free_mb'] <=> $a['free_mb'];
			}
		);
		$out = array(
			'dry_run' => $dry,
			'tables'  => array_values( $go ),
			'skipped' => $skip,
			'free_mb' => round( array_sum( array_column( $go, 'free_mb' ) ), 2 ),
		);
		if ( $dry || ! $go ) {
			$out['note'] = $go ? 'Nothing changed. Run again with dry_run = false.' : 'Nothing to optimize.';
			return $out;
		}
		if ( NM_Backup::running() ) {
			return new WP_Error( 'nm_busy', 'Another Data Migrator job is running. Try again when it ends. Nothing changed.' );
		}
		NM_Util::prepare_request();
		$end  = microtime( true ) + self::BUDGET;
		$done = array();
		$left = array();
		foreach ( $go as $name => $row ) {
			if ( microtime( true ) > $end ) {
				$left[] = $name;
				continue;
			}
			$t0 = microtime( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifier escaped by NM_DB::ident.
			$res   = $wpdb->get_results( 'OPTIMIZE TABLE ' . NM_DB::ident( $name ), ARRAY_A );
			$after = self::tables()[ $name ] ?? null;
			$msg   = array();
			foreach ( (array) $res as $r ) {
				$msg[] = (string) ( $r['Msg_type'] ?? '' ) . ': ' . (string) ( $r['Msg_text'] ?? '' );
			}
			$done[] = array(
				'table'         => $name,
				'free_mb'       => $row['free_mb'],
				'free_mb_after' => $after ? self::mb( $after['free'] ) : null,
				'size_mb_after' => $after ? self::mb( $after['size'] ) : null,
				'seconds'       => round( microtime( true ) - $t0, 1 ),
				'result'        => array_slice( $msg, 0, 3 ),
			);
		}
		NM_Util::log( 'ability optimize-tables: ' . count( $done ) . ' optimized, ' . count( $left ) . ' left' );
		$out['optimized'] = $done;
		$out['remaining'] = $left;
		return $out;
	}
}
