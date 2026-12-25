<?php
/**
 * CKC_Log — the consent log (GDPR 7(1) proof), without personal data.
 *
 * Table {prefix}ckc_log: id, cid (the random code of the visitor's
 * ckc_consent cookie, 16 hex), t (Unix time), cats (p / s / m letters,
 * '' = only necessary), policy (version), hash (of the banner text the
 * visitor saw), lang (el | en). No IP, user agent, user id or URL.
 *
 * Written by POST /wp-json/cookie-choices/v1/consent from the visitor's
 * browser (no nonce: the page may come from a page cache). A Bible §14.5
 * exception, kept small (§24): strict validation (the hash must be one the
 * banner really showed), one short row, a limit per client (PER_CLIENT a
 * minute, counted in a 60-second transient named after a keyed hash of the
 * address, which is never stored in the log) and a global limit of
 * log_per_min rows a minute, checked and written under one database lock.
 * Writes refused by a limit are counted per day (option ckc_dropped) and
 * shown on the Log tab. Pruned daily (WP-Cron ckc_prune), in batches until
 * done: rows older than log_years, and the oldest beyond log_rows.
 */

defined( 'ABSPATH' ) || exit;

final class CKC_Log {

	const ROUTE_NS = 'cookie-choices/v1';
	const ROUTE    = '/consent';
	const DB_VER   = '1';

	/** Rows one client may write a minute (a visitor makes one or two). */
	const PER_CLIENT = 6;

	/** Banner text hashes kept as valid after the text changes. */
	const HASHES = 20;

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'ckc_log';
	}

	public static function maybe_install(): void {
		if ( self::DB_VER !== get_option( 'ckc_db', '' ) ) {
			self::install();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				cid char(16) NOT NULL DEFAULT '',
				t int(10) unsigned NOT NULL DEFAULT 0,
				cats varchar(3) NOT NULL DEFAULT '',
				policy int(10) unsigned NOT NULL DEFAULT 0,
				hash char(16) NOT NULL DEFAULT '',
				lang char(2) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY cid (cid),
				KEY t (t)
			) {$charset};"
		);
		update_option( 'ckc_db', self::DB_VER, false );
	}

	public static function routes(): void {
		register_rest_route(
			self::ROUTE_NS,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post' ),
				'permission_callback' => '__return_true', // Visitors, from cached pages too: validated in post().
				'args'                => array(),
			)
		);
	}

	/** One consent, validated strictly. Answers 204 either way (nothing to learn). */
	public static function post( $request ) {
		try {
			$s = CKC_Settings::get();
			if ( 'off' === $s['mode'] || ! $s['log'] ) {
				return new \WP_REST_Response( null, 204 );
			}
			$p = $request instanceof \WP_REST_Request ? $request->get_json_params() : null;
			if ( ! is_array( $p ) ) {
				return new \WP_REST_Response( null, 204 );
			}
			$row = self::validate( $p, (int) $s['policy'] );
			if ( null !== $row && self::known_hash( $row['hash'], $row['lang'] ) ) {
				if ( ! self::client_ok() || ! self::insert( $row, (int) $s['log_per_min'] ) ) {
					self::dropped();
				}
			}
		} catch ( \Throwable $e ) {
			return new \WP_REST_Response( null, 204 );
		}
		return new \WP_REST_Response( null, 204 );
	}

	/** The row to store, or null when anything is off. */
	public static function validate( array $p, int $policy ): ?array {
		$id   = isset( $p['id'] ) && is_string( $p['id'] ) ? $p['id'] : '';
		$cats = isset( $p['c'] ) && is_string( $p['c'] ) ? $p['c'] : '';
		$v    = isset( $p['v'] ) && is_numeric( $p['v'] ) ? (int) $p['v'] : 0;
		$hash = isset( $p['h'] ) && is_string( $p['h'] ) ? $p['h'] : '';
		$lang = isset( $p['l'] ) && is_string( $p['l'] ) ? $p['l'] : '';
		if ( ! preg_match( '/^[0-9a-f]{16}$/', $id ) || ! preg_match( '/^p?s?m?$/', $cats ) || $v < 1 || $v > $policy
			|| ! preg_match( '/^[0-9a-f]{16}$/', $hash ) || ! in_array( $lang, array( 'el', 'en' ), true ) ) {
			return null;
		}
		return array(
			'cid'    => $id,
			't'      => time(),
			'cats'   => $cats,
			'policy' => $v,
			'hash'   => $hash,
			'lang'   => $lang,
		);
	}

	/** The hash of a banner text this site showed: the current one, or one of the last HASHES. */
	public static function known_hash( string $hash, string $lang ): bool {
		$now  = CKC_Front::text_hash( CKC_Front::texts( $lang ) );
		$seen = get_option( 'ckc_hashes', array() );
		$seen = is_array( $seen ) ? array_values( array_filter( $seen, 'is_string' ) ) : array();
		if ( ! in_array( $now, $seen, true ) ) {
			$seen[] = $now;
			update_option( 'ckc_hashes', array_slice( $seen, -self::HASHES ), false );
		}
		return hash_equals( $now, $hash ) || in_array( $hash, $seen, true );
	}

	/**
	 * At most PER_CLIENT rows a minute from one address. The address is only
	 * the key of a 60-second counter (a keyed hash, never stored in the log).
	 */
	public static function client_ok(): bool {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only hashed.
		$k  = 'ckc_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 24 );
		$n  = (int) get_transient( $k );
		if ( $n >= self::PER_CLIENT ) {
			return false;
		}
		set_transient( $k, $n + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/** Counts a refused write for today (shown on the Log tab). */
	public static function dropped(): void {
		$d   = gmdate( 'Y-m-d' );
		$cur = get_option( 'ckc_dropped', array() );
		$n   = is_array( $cur ) && isset( $cur['d'], $cur['n'] ) && $d === $cur['d'] ? (int) $cur['n'] : 0;
		update_option(
			'ckc_dropped',
			array(
				'd' => $d,
				'n' => $n + 1,
			),
			false
		);
	}

	/** Writes refused today by a limit. */
	public static function dropped_today(): int {
		$cur = get_option( 'ckc_dropped', array() );
		return is_array( $cur ) && isset( $cur['d'], $cur['n'] ) && gmdate( 'Y-m-d' ) === $cur['d'] ? (int) $cur['n'] : 0;
	}

	/**
	 * INSERT only while fewer than $per_min rows were written in the last
	 * minute. The count and the INSERT run under one named lock, so parallel
	 * requests cannot pass the check together.
	 */
	public static function insert( array $row, int $per_min ): bool {
		global $wpdb;
		$t    = self::table();
		$lock = 'ckc_log_' . substr( md5( $t ), 0, 12 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, values prepared.
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $lock ) ) ) {
			return false;
		}
		try {
			$recent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE t >= %d", $row['t'] - 60 ) );
			if ( $recent >= $per_min ) {
				return false;
			}
			$n = $wpdb->insert( $t, $row, array( '%s', '%d', '%s', '%d', '%s', '%s' ) );
			return 1 === $n;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		// phpcs:enable
	}

	/**
	 * Daily: rows older than log_years, then the oldest beyond log_rows, in
	 * batches of 50,000 until done. A run that hits its batch budget
	 * schedules one more run in 10 minutes, so the cap always holds.
	 */
	public static function prune(): void {
		global $wpdb;
		try {
			$s      = CKC_Settings::get();
			$t      = self::table();
			$budget = 40;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			do {
				$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE t < %d LIMIT 50000", time() - (int) $s['log_years'] * YEAR_IN_SECONDS ) );
			} while ( 50000 === $n && --$budget > 0 );
			$cut = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} ORDER BY id DESC LIMIT 1 OFFSET %d", (int) $s['log_rows'] ) );
			if ( null !== $cut ) {
				do {
					$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE id <= %d LIMIT 50000", (int) $cut ) );
				} while ( 50000 === $n && --$budget > 0 );
			}
			// phpcs:enable
			if ( $budget <= 0 && ! wp_next_scheduled( 'ckc_prune_more' ) ) {
				wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, 'ckc_prune_more' );
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/** Counts of the last $days days: total, all, none, custom. */
	public static function counts( int $days = 30 ): array {
		global $wpdb;
		$t   = self::table();
		$out = array(
			'total'  => 0,
			'all'    => 0,
			'none'   => 0,
			'custom' => 0,
			'rows'   => 0,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT cats, COUNT(*) AS n FROM {$t} WHERE t >= %d GROUP BY cats", time() - $days * DAY_IN_SECONDS ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$n             = (int) $r['n'];
			$out['total'] += $n;
			if ( 'psm' === $r['cats'] ) {
				$out['all'] += $n;
			} elseif ( '' === $r['cats'] ) {
				$out['none'] += $n;
			} else {
				$out['custom'] += $n;
			}
		}
		$out['rows'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
		// phpcs:enable
		return $out;
	}

	/** Every row of one consent code, newest first. */
	public static function find( string $cid ): array {
		global $wpdb;
		if ( ! preg_match( '/^[0-9a-f]{16}$/', $cid ) ) {
			return array();
		}
		$t = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT cid, t, cats, policy, hash, lang FROM {$t} WHERE cid = %s ORDER BY id DESC LIMIT 100", $cid ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/** Streams the whole log as CSV (admin, after the nonce check). */
	public static function csv(): void {
		global $wpdb;
		$t = self::table();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=cookie-choices-log-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for spreadsheets.
		fputcsv( $out, array( 'consent_code', 'time_utc', 'preferences', 'statistics', 'marketing', 'policy_version', 'banner_text_hash', 'language' ), ',', '"', '\\' );
		$last = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, cid, t, cats, policy, hash, lang FROM {$t} WHERE id > %d ORDER BY id ASC LIMIT 2000", $last ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$last = (int) $r['id'];
				fputcsv(
					$out,
					array(
						$r['cid'],
						gmdate( 'Y-m-d H:i:s', (int) $r['t'] ),
						false !== strpos( $r['cats'], 'p' ) ? 'yes' : 'no',
						false !== strpos( $r['cats'], 's' ) ? 'yes' : 'no',
						false !== strpos( $r['cats'], 'm' ) ? 'yes' : 'no',
						$r['policy'],
						$r['hash'],
						$r['lang'],
					),
					',',
					'"',
					'\\'
				);
			}
		} while ( is_array( $rows ) && 2000 === count( $rows ) );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
