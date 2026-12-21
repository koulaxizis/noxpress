<?php
/**
 * SP_Carts — abandoned carts as numbers only (Store Pulse 1.11.0).
 *
 * WooCommerce core keeps no record of abandoned carts: a cart lives only
 * in the visitor's session row (table {prefix}woocommerce_sessions) until
 * the session expires, two days after its last change for a guest and a
 * week for a signed-in customer. So once an
 * hour (WP-Cron, hook sp_carts_tick) this class looks at the session rows
 * whose last change is at least an hour old and that it has not looked at
 * yet, and adds to a per-day counter every one that still holds products:
 * a cart left for an hour or more without an order (checkout empties the
 * cart, so a cart that became an order is not counted).
 *
 * What is kept (option sp_carts, not autoloaded): per local day only
 * { n: carts, v: value of their product lines incl. VAT after discounts,
 * no shipping or fees }, for the last KEEP days, and the time up to which
 * the rows were counted. No session key, customer id, product, name,
 * email or address is ever stored or returned: each row is read once,
 * reduced to a count and a sum, and forgotten.
 *
 * What it cannot know: whether a counted cart later became an order
 * ("recovered" is always null), and carts of a session handler that does
 * not use the WooCommerce table (then the ability answers sp_no_sessions).
 * A visitor who comes back, changes the cart and leaves again is counted
 * again: each time a cart is left, it counts.
 *
 * Switch: option sp_count_carts ('yes' default, 'no' = off), in SP
 * Ρυθμίσεις. Off clears the schedule; the kept numbers stay until
 * uninstall.
 */

defined( 'ABSPATH' ) || exit;

final class SP_Carts {

	const HOOK   = 'sp_carts_tick';
	const OPT    = 'sp_carts';
	const SWITCH = 'sp_count_carts';

	/** A cart counts once it has not changed for this long (seconds). */
	const IDLE = HOUR_IN_SECONDS;

	/** Days of counters kept (enough for this month and the last 30 days). */
	const KEEP = 62;

	/** Session rows read per query. */
	const BATCH = 500;

	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	public static function on(): bool {
		return 'no' !== get_option( self::SWITCH, 'yes' );
	}

	/** Keeps the hourly event in step with the switch (cheap: reads the cron array). */
	public static function schedule(): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( self::on() && ! $next ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		} elseif ( ! self::on() && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** The WooCommerce sessions table, or '' when this site has none. */
	private static function table(): string {
		global $wpdb;
		$t = $wpdb->prefix . 'woocommerce_sessions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check of a WooCommerce core table, once per tick or ability call.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
		return $found === $t ? $t : '';
	}

	/**
	 * How long WooCommerce keeps a session after its last change, as
	 * WC_Session_Handler::set_session_expiration() sets it: 2 days for a
	 * guest, a week for a signed-in customer (session key = user id),
	 * through the same filter, at most 30 days.
	 *
	 * @return array{guest:int,user:int}
	 */
	private static function lives(): array {
		$out = array();
		foreach ( array(
			'guest' => 2 * DAY_IN_SECONDS,
			'user'  => WEEK_IN_SECONDS,
		) as $k => $def ) {
			$v         = (int) apply_filters( 'wc_session_expiration', $def ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
			$v         = $v > 0 ? $v : $def;
			$out[ $k ] = max( 2 * self::IDLE, min( MONTH_IN_SECONDS, $v ) );
		}
		return $out;
	}

	/** @return array{mark:int,since:int,days:array<string,array{n:int,v:float}>} */
	private static function state(): array {
		$s = get_option( self::OPT, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'mark'  => isset( $s['mark'] ) ? (int) $s['mark'] : 0,
			'since' => isset( $s['since'] ) ? (int) $s['since'] : 0,
			'days'  => isset( $s['days'] ) && is_array( $s['days'] ) ? $s['days'] : array(),
		);
	}

	/**
	 * Counts the carts left since the last tick. A session row's last
	 * change is its expiry minus its life (lives()); rows whose last
	 * change lies in (mark, now - IDLE] are counted, each exactly once.
	 */
	public static function tick(): void {
		if ( ! self::on() ) {
			return;
		}
		$table = self::table();
		if ( '' === $table ) {
			return;
		}
		$lives = self::lives();
		$min   = min( $lives );
		$max   = max( $lives );
		$now   = time();
		$end   = $now - self::IDLE;
		$st    = self::state();
		$start = max( $st['mark'], $now - $max ); // Older rows are gone or about to go.
		if ( $end <= $start ) {
			return;
		}
		if ( ! $st['since'] ) {
			$st['since'] = $start;
		}

		global $wpdb;
		$tz   = wp_timezone();
		$last = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WooCommerce core table, name from $wpdb->prefix; read only.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT session_id, session_key, session_value, session_expiry FROM {$table} WHERE session_expiry > %d AND session_expiry <= %d AND session_id > %d ORDER BY session_id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$start + $min,
					$end + $max,
					$last,
					self::BATCH
				),
				ARRAY_A
			);
			$rows = is_array( $rows ) ? $rows : array();
			foreach ( $rows as $r ) {
				$last    = (int) $r['session_id'];
				$life    = ctype_digit( (string) $r['session_key'] ) ? $lives['user'] : $lives['guest'];
				$changed = (int) $r['session_expiry'] - $life;
				if ( $changed <= $start || $changed > $end ) {
					continue; // Another tick's window.
				}
				$value = self::cart_value( (string) $r['session_value'] );
				if ( null === $value ) {
					continue;
				}
				$day = ( new DateTimeImmutable( '@' . $changed ) )->setTimezone( $tz )->format( 'Y-m-d' );
				if ( ! isset( $st['days'][ $day ] ) ) {
					$st['days'][ $day ] = array(
						'n' => 0,
						'v' => 0.0,
					);
				}
				++$st['days'][ $day ]['n'];
				$st['days'][ $day ]['v'] = round( (float) $st['days'][ $day ]['v'] + $value, 2 );
			}
		} while ( count( $rows ) === self::BATCH );

		$st['mark'] = $end;
		$st['days'] = self::prune( $st['days'] );
		update_option( self::OPT, $st, false );
	}

	/**
	 * The product lines' value of a session's cart (incl. VAT, after
	 * discounts), or null when the session holds no products. Only the
	 * cart part of the row is looked at; nothing of it is kept.
	 */
	public static function cart_value( string $raw ): ?float {
		if ( '' === $raw || ! is_serialized( $raw ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- WooCommerce's own session format; no objects are built.
		$s = unserialize( $raw, array( 'allowed_classes' => false ) );
		if ( ! is_array( $s ) || empty( $s['cart'] ) ) {
			return null;
		}
		$cart = $s['cart'];
		if ( is_string( $cart ) ) {
			if ( ! is_serialized( $cart ) ) {
				return null;
			}
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- as above.
			$cart = unserialize( $cart, array( 'allowed_classes' => false ) );
		}
		if ( ! is_array( $cart ) || ! $cart ) {
			return null;
		}
		$v     = 0.0;
		$lines = 0;
		foreach ( $cart as $item ) {
			if ( ! is_array( $item ) || empty( $item['product_id'] ) ) {
				continue;
			}
			++$lines;
			$v += (float) ( $item['line_total'] ?? 0 ) + (float) ( $item['line_tax'] ?? 0 );
		}
		return $lines ? max( 0.0, $v ) : null;
	}

	/** Drops days older than KEEP. */
	private static function prune( array $days ): array {
		try {
			$cut = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-' . self::KEEP . ' days' )->format( 'Y-m-d' );
		} catch ( Exception $e ) {
			return $days;
		}
		$out = array();
		foreach ( $days as $d => $row ) {
			if ( is_string( $d ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && $d >= $cut && is_array( $row ) ) {
				$out[ $d ] = array(
					'n' => (int) ( $row['n'] ?? 0 ),
					'v' => (float) ( $row['v'] ?? 0 ),
				);
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * The ability's answer: carts left this week (today and the 6 days
	 * before) and this month (from the 1st), with their value.
	 *
	 * @return array|WP_Error
	 */
	public static function report() {
		if ( ! self::on() ) {
			return new WP_Error( 'sp_carts_off', 'Counting abandoned carts is switched off in Store Pulse settings.' );
		}
		if ( '' === self::table() ) {
			return new WP_Error( 'sp_no_sessions', 'This site keeps no WooCommerce sessions table, so carts cannot be counted.' );
		}
		$st = self::state();
		try {
			$tz    = wp_timezone();
			$today = new DateTimeImmutable( 'today', $tz );
		} catch ( Exception $e ) {
			return new WP_Error( 'sp_dates', 'The site time zone cannot be read.' );
		}
		$week_from  = $today->modify( '-6 days' )->format( 'Y-m-d' );
		$month_from = $today->format( 'Y-m-01' );
		$to         = $today->format( 'Y-m-d' );
		$week       = array(
			'n'     => 0,
			'value' => 0.0,
		);
		$month      = $week;
		foreach ( self::prune( $st['days'] ) as $d => $row ) {
			if ( $d > $to ) {
				continue;
			}
			if ( $d >= $week_from ) {
				$week['n']     += $row['n'];
				$week['value'] += $row['v'];
			}
			if ( $d >= $month_from ) {
				$month['n']     += $row['n'];
				$month['value'] += $row['v'];
			}
		}
		$week['value']  = round( $week['value'], 2 );
		$month['value'] = round( $month['value'], 2 );
		return array(
			'version'      => SP_VERSION,
			'source'       => 'store-pulse: WooCommerce sessions, counted hourly',
			'idle_minutes' => (int) ( self::IDLE / MINUTE_IN_SECONDS ),
			'since'        => $st['since'] ? wp_date( 'Y-m-d', $st['since'] ) : null,
			'counted_to'   => $st['mark'] ? gmdate( 'c', $st['mark'] ) : null,
			'week'         => $week,
			'month'        => $month,
			'recovered'    => null,
		);
	}
}
