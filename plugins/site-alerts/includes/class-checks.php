<?php
/**
 * SAL_Checks — what is checked. Every check answers
 *   array{ state: 'ok'|'alert'|'na', detail: string, key: string }
 * state na = cannot tell (source missing, too little data, switched off in
 * its own plugin): never an email. key names the problem: the same key
 * again is the same alert (no new email); another key is a new alert.
 *
 * A check is listed only when its source exists on this site, so the
 * plugin works on any WordPress site, with or without WooCommerce:
 *
 *  orders   WooCommerce: no paid / on-hold order for N days. Silent while
 *           the shop is closed (Maintenance Mode, Checkout Extras vacation)
 *           or was closed within those days, and on a shop that has no
 *           order older than N days yet.
 *  visits   Koko Analytics: visitors of the last 7 full days against the
 *           median of the 4 weeks before. Needs 5 weeks of data and at least
 *           50 visitors a week in the comparison.
 *  cron     WP-Cron: events late by more than 3 hours.
 *  jobs     Action Scheduler: actions that failed in the last 24 hours, and
 *           pending actions late by more than 1 hour. Older failures are
 *           history and never alert.
 *  feed     Book Feed: job errors of the last 24 hours, or no finished sync
 *           for N days while the daily sync is on.
 *  backups  Data Migrator schedules (last run failed, or older than its
 *           frequency plus one day) and UpdraftPlus (last backup older than
 *           8 days or not successful). Host backups leave no trace on the
 *           site and cannot be checked from here.
 *  php      Noxpress Core 1.7.0+: fatal PHP errors of a suite plugin in the
 *           last 24 hours (from the site's PHP error log).
 *
 * Filter noxpress_alert_checks: id => array{ label: string, run: callable }
 * adds checks of other plugins; run returns the array above.
 *
 * Reads only. Texts carry counts, names of checks, plugins and hooks,
 * never a customer's name, email or address.
 */

defined( 'ABSPATH' ) || exit;

final class SAL_Checks {

	/** Most checks a site can have (own + filter). */
	const MAX = 30;

	/**
	 * Every check available on this site: id => array{ label, run }.
	 *
	 * @return array<string, array{label: string, run: callable, own: bool}>
	 */
	public static function all(): array {
		$out = array();
		if ( self::has_wc() ) {
			$out['orders'] = array(
				'label' => __( 'Παραγγελίες', 'site-alerts' ),
				'run'   => array( __CLASS__, 'orders' ),
			);
		}
		if ( self::table_exists( 'koko_analytics_site_stats' ) ) {
			$out['visits'] = array(
				'label' => __( 'Επισκέπτες (Koko Analytics)', 'site-alerts' ),
				'run'   => array( __CLASS__, 'visits' ),
			);
		}
		$out['cron'] = array(
			'label' => __( 'WP-Cron', 'site-alerts' ),
			'run'   => array( __CLASS__, 'cron' ),
		);
		if ( self::table_exists( 'actionscheduler_actions' ) ) {
			$out['jobs'] = array(
				'label' => __( 'Προγραμματισμένες εργασίες (Action Scheduler)', 'site-alerts' ),
				'run'   => array( __CLASS__, 'jobs' ),
			);
		}
		if ( class_exists( 'BKF_Log' ) && class_exists( 'BKF_Sync' ) && class_exists( 'BKF_Settings' ) ) {
			$out['feed'] = array(
				'label' => __( 'Book Feed', 'site-alerts' ),
				'run'   => array( __CLASS__, 'feed' ),
			);
		}
		if ( self::has_backup_source() ) {
			$out['backups'] = array(
				'label' => __( 'Αντίγραφα ασφαλείας', 'site-alerts' ),
				'run'   => array( __CLASS__, 'backups' ),
			);
		}
		if ( class_exists( 'Noxpress_Status' ) && method_exists( 'Noxpress_Status', 'errors' ) ) {
			$out['php'] = array(
				'label' => __( 'Σφάλματα PHP της σουίτας', 'site-alerts' ),
				'run'   => array( __CLASS__, 'php' ),
			);
		}
		foreach ( $out as $id => $c ) {
			$out[ $id ]['own'] = true;
		}

		/**
		 * Filters the checks (Bible §6). Add id => array( 'label' => …,
		 * 'run' => callable ). run() returns array( 'state' => 'ok' |
		 * 'alert' | 'na', 'detail' => short text without personal data,
		 * 'key' => what the problem is, so the same problem is not sent
		 * twice ).
		 */
		$more = apply_filters( 'noxpress_alert_checks', array() );
		if ( is_array( $more ) ) {
			foreach ( $more as $id => $c ) {
				$id = sanitize_key( (string) $id );
				if ( '' === $id || isset( $out[ $id ] ) || count( $out ) >= self::MAX || ! is_array( $c ) || ! isset( $c['label'], $c['run'] ) || ! is_callable( $c['run'] ) ) {
					continue;
				}
				$out[ $id ] = array(
					'label' => self::short( (string) $c['label'], 80 ),
					'run'   => $c['run'],
					'own'   => false,
				);
			}
		}
		return $out;
	}

	/** Runs one check; a check that throws or answers nonsense is «na». */
	public static function run( array $check ): array {
		try {
			$r = call_user_func( $check['run'] );
		} catch ( \Throwable $e ) {
			return self::res( 'na', __( 'Ο έλεγχος δεν μπόρεσε να τρέξει.', 'site-alerts' ) );
		}
		if ( ! is_array( $r ) || ! isset( $r['state'] ) || ! in_array( $r['state'], array( 'ok', 'alert', 'na' ), true ) ) {
			return self::res( 'na', __( 'Ο έλεγχος δεν έδωσε απάντηση.', 'site-alerts' ) );
		}
		return array(
			'state'  => $r['state'],
			'detail' => self::short( wp_strip_all_tags( (string) ( $r['detail'] ?? '' ) ), 300 ),
			'key'    => self::short( (string) ( $r['key'] ?? '' ), 100 ),
		);
	}

	/* =====================================================================
	 * Helpers
	 * =================================================================== */

	public static function res( string $state, string $detail, string $key = '' ): array {
		return array(
			'state'  => $state,
			'detail' => $detail,
			'key'    => $key,
		);
	}

	private static function short( string $s, int $max ): string {
		$s = trim( preg_replace( '/\s+/', ' ', $s ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max ) : substr( $s, 0, $max );
	}

	private static function has_wc(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' );
	}

	/** Whether a table of this site exists (name without the prefix). */
	public static function table_exists( string $name ): bool {
		global $wpdb;
		$table = $wpdb->prefix . $name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a cheap existence check, once per run.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/** Local date and time, short. */
	public static function when( int $t ): string {
		return $t > 0 ? wp_date( 'd/m/Y H:i', $t ) : '—';
	}

	/* =====================================================================
	 * orders
	 * =================================================================== */

	/** Why the shop could not sell during the window, or ''. */
	public static function shop_closed( int $since ): string {
		if ( function_exists( 'mmd_status' ) ) {
			$st = mmd_status();
			if ( ! empty( $st['active'] ) || ( 'ended' === ( $st['state'] ?? '' ) && (int) ( $st['end'] ?? 0 ) > $since ) ) {
				return __( 'Το site ήταν κλειστό (Maintenance Mode).', 'site-alerts' );
			}
		}
		if ( class_exists( 'CKE_Settings' ) && class_exists( 'CKE_Vacation' ) ) {
			$s = CKE_Settings::get();
			if ( 'live' === ( $s['v_mode'] ?? 'off' ) && 'later' !== ( $s['v_kind'] ?? '' ) ) {
				$phase = CKE_Vacation::phase();
				$end   = CKE_Vacation::ts( (string) ( $s['v_end'] ?? '' ) );
				if ( 'active' === $phase || ( 'ended' === $phase && $end > $since ) ) {
					return __( 'Το κατάστημα ήταν σε άδεια (Checkout Extras).', 'site-alerts' );
				}
			}
		}
		return '';
	}

	public static function orders(): array {
		$days  = (int) SAL_Settings::get()['orders_days'];
		$since = time() - $days * DAY_IN_SECONDS;

		$closed = self::shop_closed( $since );
		if ( '' !== $closed ) {
			return self::res( 'na', $closed );
		}

		$older = wc_get_orders(
			array(
				'limit'        => 1,
				'return'       => 'ids',
				'type'         => 'shop_order',
				'date_created' => '<' . $since,
			)
		);
		if ( empty( $older ) ) {
			/* translators: %d: days */
			return self::res( 'na', sprintf( __( 'Νέο κατάστημα: καμία παραγγελία παλαιότερη από %d ημέρες για σύγκριση.', 'site-alerts' ), $days ) );
		}

		$statuses = function_exists( 'wc_get_is_paid_statuses' ) ? (array) wc_get_is_paid_statuses() : array( 'processing', 'completed' );
		$statuses = array_values( array_unique( array_merge( $statuses, array( 'on-hold' ) ) ) );
		$recent   = wc_get_orders(
			array(
				'limit'        => 1,
				'return'       => 'ids',
				'type'         => 'shop_order',
				'status'       => $statuses,
				'date_created' => '>=' . $since,
			)
		);
		if ( ! empty( $recent ) ) {
			/* translators: %d: days */
			return self::res( 'ok', sprintf( _n( 'Υπάρχει παραγγελία την τελευταία %d ημέρα.', 'Υπάρχουν παραγγελίες τις τελευταίες %d ημέρες.', $days, 'site-alerts' ), $days ) );
		}

		$last = wc_get_orders(
			array(
				'limit'   => 1,
				'type'    => 'shop_order',
				'status'  => $statuses,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);
		$when = '—';
		if ( ! empty( $last ) && is_object( $last[0] ) && method_exists( $last[0], 'get_date_created' ) && $last[0]->get_date_created() ) {
			$when = self::when( (int) $last[0]->get_date_created()->getTimestamp() );
		}
		/* translators: 1: days, 2: date of the last order */
		return self::res( 'alert', sprintf( __( 'Καμία πληρωμένη ή σε αναμονή παραγγελία τις τελευταίες %1$d ημέρες. Τελευταία: %2$s.', 'site-alerts' ), $days, $when ), 'none' );
	}

	/* =====================================================================
	 * visits (Koko Analytics)
	 * =================================================================== */

	/**
	 * Verdict from daily visitor counts (pure, for tests).
	 *
	 * @param array<string, int> $days  'Y-m-d' => visitors.
	 * @param string             $today 'Y-m-d', site time zone (not counted).
	 * @param int                $pct   Alert below this % of the usual week.
	 */
	public static function visits_verdict( array $days, string $today, int $pct ): array {
		$t0 = strtotime( $today . ' 00:00:00 UTC' );
		if ( false === $t0 ) {
			return self::res( 'na', '' );
		}
		$weeks = array( 0, 0, 0, 0, 0 );
		$first = null;
		foreach ( $days as $d => $n ) {
			$t = strtotime( $d . ' 00:00:00 UTC' );
			if ( false === $t || $t >= $t0 ) {
				continue;
			}
			$first = null === $first ? $t : min( $first, $t );
			$w     = (int) floor( ( $t0 - $t - 1 ) / ( 7 * DAY_IN_SECONDS ) );
			if ( $w >= 0 && $w < 5 ) {
				$weeks[ $w ] += max( 0, (int) $n );
			}
		}
		if ( null === $first || $first > $t0 - 35 * DAY_IN_SECONDS ) {
			return self::res( 'na', __( 'Λιγότερες από 5 εβδομάδες δεδομένων για σύγκριση.', 'site-alerts' ) );
		}
		$prev = array_slice( $weeks, 1 );
		sort( $prev );
		$median = (int) round( ( $prev[1] + $prev[2] ) / 2 );
		if ( $median < 50 ) {
			return self::res( 'na', __( 'Πολύ λίγοι επισκέπτες για σύγκριση.', 'site-alerts' ) );
		}
		$now   = $weeks[0];
		$share = (int) round( 100 * $now / $median );
		/* translators: 1: visitors in the last 7 days, 2: percent, 3: usual weekly visitors */
		$text = sprintf( __( '%1$d επισκέπτες τις τελευταίες 7 ημέρες, %2$d%% μιας συνηθισμένης εβδομάδας (%3$d).', 'site-alerts' ), $now, $share, $median );
		return self::res( $share < $pct ? 'alert' : 'ok', $text, $share < $pct ? 'drop' : '' );
	}

	public static function visits(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'koko_analytics_site_stats';
		$today = wp_date( 'Y-m-d' );
		$from  = wp_date( 'Y-m-d', time() - 40 * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from the prefix; read-only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT date, visitors FROM {$table} WHERE date >= %s AND date < %s", $from, $today ), ARRAY_A );
		$days = array();
		foreach ( (array) $rows as $r ) {
			$days[ (string) $r['date'] ] = (int) $r['visitors'];
		}
		return self::visits_verdict( $days, $today, (int) SAL_Settings::get()['visits_pct'] );
	}

	/* =====================================================================
	 * cron, jobs
	 * =================================================================== */

	public static function cron(): array {
		$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$limit = time() - 3 * HOUR_IN_SECONDS;
		$late  = array();
		foreach ( is_array( $crons ) ? $crons : array() as $ts => $hooks ) {
			if ( (int) $ts >= $limit || ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( array_keys( $hooks ) as $hook ) {
				$late[ (string) $hook ] = true;
			}
		}
		if ( ! $late ) {
			return self::res( 'ok', __( 'Καμία εργασία του WP-Cron δεν καθυστερεί πάνω από 3 ώρες.', 'site-alerts' ) );
		}
		$names = array_slice( array_keys( $late ), 0, 5 );
		/* translators: 1: number of hooks, 2: hook names */
		return self::res( 'alert', sprintf( __( '%1$d εργασίες του WP-Cron καθυστερούν πάνω από 3 ώρες (%2$s). Ίσως σταμάτησε το WP-Cron.', 'site-alerts' ), count( $late ), implode( ', ', $names ) ), 'late' );
	}

	public static function jobs(): array {
		global $wpdb;
		$t     = $wpdb->prefix . 'actionscheduler_actions';
		$day   = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$hour  = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from the prefix; read-only.
		$failed = $wpdb->get_results( $wpdb->prepare( "SELECT hook, COUNT(*) AS n, MAX(action_id) AS m FROM {$t} WHERE status = 'failed' AND last_attempt_gmt >= %s GROUP BY hook ORDER BY n DESC LIMIT 20", $day ), ARRAY_A );
		$late   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status = 'pending' AND scheduled_date_gmt < %s AND scheduled_date_gmt > '2000-01-01'", $hour ) );
		// phpcs:enable
		$n     = 0;
		$max   = 0;
		$hooks = array();
		foreach ( (array) $failed as $r ) {
			$n      += (int) $r['n'];
			$max     = max( $max, (int) $r['m'] );
			$hooks[] = (string) $r['hook'];
		}
		if ( ! $n && ! $late ) {
			return self::res( 'ok', __( 'Καμία αποτυχημένη εργασία το τελευταίο 24ωρο, καμία σε καθυστέρηση.', 'site-alerts' ) );
		}
		$parts = array();
		if ( $n ) {
			/* translators: 1: number, 2: hook names */
			$parts[] = sprintf( __( '%1$d αποτυχημένες εργασίες το τελευταίο 24ωρο (%2$s).', 'site-alerts' ), $n, implode( ', ', array_slice( $hooks, 0, 5 ) ) );
		}
		if ( $late ) {
			/* translators: %d: number */
			$parts[] = sprintf( __( '%d εργασίες σε αναμονή καθυστερούν πάνω από 1 ώρα.', 'site-alerts' ), $late );
		}
		return self::res( 'alert', implode( ' ', $parts ), 'f' . $max . '-l' . ( $late ? 1 : 0 ) );
	}

	/* =====================================================================
	 * feed (Book Feed)
	 * =================================================================== */

	public static function feed(): array {
		$s = BKF_Settings::get();
		if ( empty( $s['sync_on'] ) ) {
			return self::res( 'na', __( 'Ο ημερήσιος συγχρονισμός του Book Feed είναι κλειστός.', 'site-alerts' ) );
		}
		$days  = (int) SAL_Settings::get()['feed_days'];
		$since = time() - DAY_IN_SECONDS;
		$errs  = 0;
		$last  = 0;
		$first = '';
		foreach ( BKF_Log::all() as $e ) {
			if ( 'error' === $e['act'] && 0 === (int) $e['pid'] && (int) $e['t'] > $since ) {
				++$errs;
				if ( (int) $e['t'] > $last ) {
					$last  = (int) $e['t'];
					$first = (string) $e['msg'];
				}
			}
		}
		$run   = BKF_Sync::last();
		$run_t = $run ? (int) $run['t'] : 0;
		$old   = method_exists( 'BKF_Settings', 'ready' ) && BKF_Settings::ready() && $run_t < time() - $days * DAY_IN_SECONDS;

		if ( ! $errs && ! $old ) {
			/* translators: %s: date and time */
			return self::res( 'ok', sprintf( __( 'Τελευταίος συγχρονισμός: %s, χωρίς σφάλματα εργασίας.', 'site-alerts' ), self::when( $run_t ) ) );
		}
		$parts = array();
		if ( $errs ) {
			/* translators: 1: number of errors, 2: latest message */
			$parts[] = sprintf( __( '%1$d σφάλματα εργασίας το τελευταίο 24ωρο. Τελευταίο: %2$s', 'site-alerts' ), $errs, self::short( $first, 150 ) );
		}
		if ( $old ) {
			/* translators: 1: date and time, 2: days */
			$parts[] = sprintf( __( 'Τελευταίος ολοκληρωμένος συγχρονισμός: %1$s (πάνω από %2$d ημέρες).', 'site-alerts' ), self::when( $run_t ), $days );
		}
		return self::res( 'alert', implode( ' ', $parts ), 'e' . $last . '-o' . ( $old ? 1 : 0 ) );
	}

	/* =====================================================================
	 * backups
	 * =================================================================== */

	private static function has_backup_source(): bool {
		return is_array( get_option( 'nm_schedules', null ) ) || class_exists( 'UpdraftPlus' );
	}

	/** Allowed age of the last run, by frequency. */
	private static function max_age( string $freq ): int {
		switch ( $freq ) {
			case 'weekly':
				return 8 * DAY_IN_SECONDS;
			case 'monthly':
				return 32 * DAY_IN_SECONDS;
			default:
				return 2 * DAY_IN_SECONDS;
		}
	}

	/**
	 * Verdict for Data Migrator schedules (pure, for tests).
	 *
	 * @param array $schedules The nm_schedules option.
	 */
	public static function dm_verdict( array $schedules, int $now ): array {
		$lines = array();
		$bad   = array();
		foreach ( $schedules as $s ) {
			if ( ! is_array( $s ) || empty( $s['on'] ) ) {
				continue;
			}
			$id     = preg_match( '/^[a-f0-9]{8}$/', (string) ( $s['id'] ?? '' ) ) ? (string) $s['id'] : 'x';
			$freq   = in_array( $s['freq'] ?? '', array( 'daily', 'weekly', 'monthly' ), true ) ? (string) $s['freq'] : 'daily';
			$scope  = 'full' === ( $s['scope'] ?? '' ) ? __( 'Πλήρες', 'site-alerts' ) : __( 'Βάση', 'site-alerts' );
			$last   = isset( $s['last'] ) && is_array( $s['last'] ) ? $s['last'] : array();
			$time   = (int) ( $last['time'] ?? 0 );
			$status = (string) ( $last['status'] ?? '' );
			$label  = $scope . ' (' . ( 'daily' === $freq ? __( 'ημερήσιο', 'site-alerts' ) : ( 'weekly' === $freq ? __( 'εβδομαδιαίο', 'site-alerts' ) : __( 'μηνιαίο', 'site-alerts' ) ) ) . ')';
			if ( 'failed' === $status ) {
				/* translators: 1: schedule, 2: date */
				$lines[] = sprintf( __( '%1$s: απέτυχε στις %2$s.', 'site-alerts' ), $label, self::when( $time ) );
				$bad[]   = $id . 'f' . $time;
				continue;
			}
			if ( $time > 0 ) {
				$old = $now - $time > self::max_age( $freq );
			} else {
				$next = (int) ( $s['next'] ?? 0 );
				$old  = $next > 0 && $next < $now - DAY_IN_SECONDS;
			}
			if ( $old ) {
				/* translators: 1: schedule, 2: date */
				$lines[] = sprintf( __( '%1$s: τελευταίο αντίγραφο %2$s, παλιό.', 'site-alerts' ), $label, self::when( $time ) );
				$bad[]   = $id . 'o';
				continue;
			}
			/* translators: 1: schedule, 2: date */
			$lines[] = sprintf( __( '%1$s: %2$s, εντάξει.', 'site-alerts' ), $label, self::when( $time ) );
		}
		if ( ! $lines ) {
			return self::res( 'na', '' );
		}
		return self::res( $bad ? 'alert' : 'ok', 'Data Migrator: ' . implode( ' ', $lines ), implode( ',', $bad ) );
	}

	public static function backups(): array {
		$now   = time();
		$parts = array();
		$keys  = array();
		$alert = false;

		$dm = get_option( 'nm_schedules', null );
		if ( is_array( $dm ) ) {
			$v = self::dm_verdict( $dm, $now );
			if ( 'na' !== $v['state'] ) {
				$parts[] = $v['detail'];
				$alert   = $alert || 'alert' === $v['state'];
				if ( '' !== $v['key'] ) {
					$keys[] = $v['key'];
				}
			}
		}

		if ( class_exists( 'UpdraftPlus' ) ) {
			$u    = get_option( 'updraft_last_backup', array() );
			$time = is_array( $u ) ? (int) ( $u['backup_time'] ?? 0 ) : 0;
			$fail = is_array( $u ) && array_key_exists( 'success', $u ) && empty( $u['success'] );
			$old  = $now - $time > 8 * DAY_IN_SECONDS;
			if ( $fail || $old ) {
				/* translators: %s: date */
				$parts[] = sprintf( __( 'UpdraftPlus: τελευταίο αντίγραφο %s, παλιό ή ανεπιτυχές.', 'site-alerts' ), self::when( $time ) );
				$alert   = true;
				$keys[]  = 'u' . $time;
			} else {
				/* translators: %s: date */
				$parts[] = sprintf( __( 'UpdraftPlus: %s, εντάξει.', 'site-alerts' ), self::when( $time ) );
			}
		}

		if ( ! $parts ) {
			return self::res( 'na', __( 'Δεν βρέθηκαν προγραμματισμένα αντίγραφα που να γνωρίζει το site. Αντίγραφα του host δεν φαίνονται από εδώ.', 'site-alerts' ) );
		}
		return self::res( $alert ? 'alert' : 'ok', implode( ' ', $parts ), implode( ',', $keys ) );
	}

	/* =====================================================================
	 * php (Noxpress Core)
	 * =================================================================== */

	public static function php(): array {
		if ( '' === Noxpress_Status::log_path() ) {
			return self::res( 'na', __( 'Δεν βρέθηκε PHP error log που μπορεί να διαβαστεί.', 'site-alerts' ) );
		}
		$since = time() - DAY_IN_SECONDS;
		$names = array();
		$max   = 0;
		$suite = class_exists( 'Noxpress_Core' ) ? Noxpress_Core::suite() : array();
		foreach ( Noxpress_Status::errors() as $slug => $e ) {
			$last = $e['last'] ?? array();
			if ( 'fatal' === ( $last['type'] ?? '' ) && (int) ( $last['time'] ?? 0 ) > $since ) {
				$names[] = isset( $suite[ $slug ]['name'] ) ? (string) $suite[ $slug ]['name'] : (string) $slug;
				$max     = max( $max, (int) $last['time'] );
			}
		}
		if ( ! $names ) {
			return self::res( 'ok', __( 'Κανένα fatal σφάλμα PHP σε plugin της σουίτας το τελευταίο 24ωρο.', 'site-alerts' ) );
		}
		/* translators: %s: plugin names */
		return self::res( 'alert', sprintf( __( 'Fatal σφάλμα PHP το τελευταίο 24ωρο σε: %s. Λεπτομέρειες στην «Κατάσταση σουίτας» του Noxpress.', 'site-alerts' ), implode( ', ', $names ) ), 't' . $max );
	}
}
