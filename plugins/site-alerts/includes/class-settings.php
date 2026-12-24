<?php
/**
 * SAL_Settings — the sal_settings option (autoload off), strict validation.
 *
 *  mode    off | test | live. test (default after activation) = the checks
 *          run and show on the page and in the ability, but no alert email
 *          goes out (the test email button still works). live = alerts are
 *          emailed. off = nothing runs, the hourly event is removed.
 *  to      up to 5 addresses, comma-separated; empty = the site's
 *          administration email (Settings → General).
 *  checks  id => bool (a check is on unless switched off here).
 *  Limits: orders_days (1–60, 4), visits_pct (10–90, 40), feed_days (1–14,
 *  2), remind_days (1–30, 3), max_day (1–20, 5).
 */

defined( 'ABSPATH' ) || exit;

final class SAL_Settings {

	const OPTION = 'sal_settings';

	/** Number limits: key => [min, max, default]. */
	const LIMITS = array(
		'orders_days' => array( 1, 60, 4 ),
		'visits_pct'  => array( 10, 90, 40 ),
		'feed_days'   => array( 1, 14, 2 ),
		'remind_days' => array( 1, 30, 3 ),
		'max_day'     => array( 1, 20, 5 ),
	);

	/** Per-request cache. */
	private static $cache = null;

	public static function defaults(): array {
		$out = array(
			'mode'   => 'test',
			'to'     => '',
			'checks' => array(),
		);
		foreach ( self::LIMITS as $k => $l ) {
			$out[ $k ] = $l[2];
		}
		return $out;
	}

	public static function get(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$raw = get_option( self::OPTION, null );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		self::$cache = self::clean( $raw );
		return self::$cache;
	}

	/** Validates a whole settings array (unknown keys dropped). */
	public static function clean( array $in ): array {
		$out  = self::defaults();
		$mode = isset( $in['mode'] ) && is_string( $in['mode'] ) ? $in['mode'] : 'test';
		$out['mode'] = in_array( $mode, array( 'off', 'test', 'live' ), true ) ? $mode : 'test';
		$out['to']   = self::clean_to( isset( $in['to'] ) && is_string( $in['to'] ) ? $in['to'] : '' );
		foreach ( self::LIMITS as $k => $l ) {
			$v         = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? (int) $in[ $k ] : $l[2];
			$out[ $k ] = max( $l[0], min( $l[1], $v ) );
		}
		if ( isset( $in['checks'] ) && is_array( $in['checks'] ) ) {
			foreach ( $in['checks'] as $id => $on ) {
				$id = sanitize_key( (string) $id );
				if ( '' !== $id && strlen( $id ) <= 40 && count( $out['checks'] ) < 50 ) {
					$out['checks'][ $id ] = (bool) $on;
				}
			}
		}
		return $out;
	}

	/** Comma-separated valid addresses, at most 5, without duplicates. */
	public static function clean_to( string $raw ): string {
		$list = array();
		foreach ( preg_split( '/[\s,;]+/', $raw ) as $a ) {
			$a = sanitize_email( $a );
			if ( '' !== $a && is_email( $a ) && ! in_array( strtolower( $a ), array_map( 'strtolower', $list ), true ) ) {
				$list[] = $a;
			}
			if ( count( $list ) >= 5 ) {
				break;
			}
		}
		return implode( ', ', $list );
	}

	public static function save( array $s ): void {
		$s = self::clean( $s );
		update_option( self::OPTION, $s, false );
		self::$cache = $s;
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/** The addresses alerts go to (never empty while the site has an admin email). */
	public static function recipients(): array {
		$to = self::get()['to'];
		if ( '' === $to ) {
			$admin = (string) get_option( 'admin_email', '' );
			return is_email( $admin ) ? array( $admin ) : array();
		}
		return array_map( 'trim', explode( ',', $to ) );
	}

	/** Whether a check is switched on. */
	public static function check_on( string $id ): bool {
		$c = self::get()['checks'];
		return ! isset( $c[ $id ] ) || $c[ $id ];
	}
}
