<?php
/**
 * SBR_Settings — the sbr_settings option and the write window (opened by
 * hand, or by SBR_Schedule from 1.12.0).
 *
 * Every value is validated against a whitelist on save; get() merges the
 * stored array over the defaults, so a missing or broken option always
 * reads as the safest setting (roles off, level read, masks on).
 */

defined( 'ABSPATH' ) || exit;

final class SBR_Settings {

	const OPT    = 'sbr_settings';
	const WINDOW = 'sbr_window_until';

	const LEVELS = array( 'off', 'read', 'write', 'admin' );

	/** Write window lengths offered in the admin, in minutes. */
	const WINDOW_MINUTES = array( 15, 30, 60, 180, 300, 720 );

	/** Per-request cache. */
	private static $cache = null;

	public static function defaults(): array {
		return array(
			'hub'           => false,
			'site'          => false,
			'level'         => 'read',
			'remote_window' => false,
			'nowin'         => false,
			'run_as'        => 0,
			'pii_mask'      => true,
			'email_admin'   => true,
			'site_ips'      => '',
			'hub_ips'       => '',
			'dcr'           => false,
			'clients'       => "https://claude.ai/\nhttps://claude.com/",
			'rate_min'      => 120,
			'rate_day'      => 10000,
			'zip_hosts'     => "https://github.com/koulaxizis/noxpress/releases/download/\nhttps://downloads.wordpress.org/",
			'log_days'      => 90,
			'app'           => false,
			'app_email'     => true,
			// 1.12.0: an e-mail for every change of the write window.
			'window_email'  => true,
			// 1.14.0: rest_write may change widgets and sidebars (owner's
			// choice in Access, off by default).
			'widgets'       => false,
		);
	}

	public static function get(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$raw = get_option( self::OPT, array() );
		$s   = self::sanitize( is_array( $raw ) ? $raw : array() );
		self::$cache = $s;
		return $s;
	}

	/** One value. */
	public static function v( string $key ) {
		$s = self::get();
		return $s[ $key ] ?? null;
	}

	public static function save( array $s ): void {
		$s = self::sanitize( $s );
		update_option( self::OPT, $s, true );
		self::$cache = null;
	}

	/** Whitelist validation of every key; unknown keys are dropped. */
	public static function sanitize( array $in ): array {
		$d   = self::defaults();
		$out = array();
		foreach ( array( 'hub', 'site', 'remote_window', 'nowin', 'pii_mask', 'email_admin', 'dcr', 'app', 'app_email', 'window_email', 'widgets' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? (bool) $in[ $k ] : $d[ $k ];
		}
		$out['level']  = isset( $in['level'] ) && in_array( $in['level'], self::LEVELS, true ) ? $in['level'] : $d['level'];
		$out['run_as'] = isset( $in['run_as'] ) ? max( 0, (int) $in['run_as'] ) : 0;
		foreach ( array( 'site_ips', 'hub_ips' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? self::clean_lines( (string) $in[ $k ], array( 'SBR_Guard', 'valid_cidr' ) ) : '';
		}
		$out['clients']   = isset( $in['clients'] ) ? self::clean_lines( (string) $in['clients'], array( __CLASS__, 'valid_prefix' ) ) : $d['clients'];
		$out['zip_hosts'] = isset( $in['zip_hosts'] ) ? self::clean_lines( (string) $in['zip_hosts'], array( __CLASS__, 'valid_prefix' ) ) : $d['zip_hosts'];
		$out['rate_min']  = isset( $in['rate_min'] ) ? min( 2000, max( 1, (int) $in['rate_min'] ) ) : $d['rate_min'];
		$out['rate_day']  = isset( $in['rate_day'] ) ? min( 1000000, max( 1, (int) $in['rate_day'] ) ) : $d['rate_day'];
		$out['log_days']  = isset( $in['log_days'] ) ? min( 3650, max( 1, (int) $in['log_days'] ) ) : $d['log_days'];
		return $out;
	}

	/** Keeps the lines that pass $check, trimmed, unique. */
	private static function clean_lines( string $text, callable $check ): string {
		$keep = array();
		foreach ( preg_split( '/[\r\n,]+/', $text ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && call_user_func( $check, $line ) ) {
				$keep[ $line ] = true;
			}
		}
		return implode( "\n", array_keys( $keep ) );
	}

	/** An https URL prefix with a host and a path ending in "/". */
	public static function valid_prefix( string $p ): bool {
		$parts = wp_parse_url( $p );
		return is_array( $parts ) && 'https' === ( $parts['scheme'] ?? '' ) && ! empty( $parts['host'] )
			&& '/' === substr( $p, -1 ) && ! isset( $parts['query'] ) && ! isset( $parts['fragment'] ) && ! isset( $parts['user'] );
	}

	/** Lines of a multi-line setting. */
	public static function lines( string $key ): array {
		$v = (string) self::v( $key );
		return '' === $v ? array() : explode( "\n", $v );
	}

	/** First activation: the activating admin becomes the "run as" user. */
	public static function first_run(): void {
		if ( false !== get_option( self::OPT, false ) ) {
			return;
		}
		$s           = self::defaults();
		$s['run_as'] = current_user_can( 'manage_options' ) ? get_current_user_id() : 0;
		if ( ! $s['run_as'] ) { // Activated by WP-CLI or a script: the first administrator.
			$admins      = get_users(
				array(
					'role'    => 'administrator',
					'number'  => 1,
					'orderby' => 'ID',
					'fields'  => 'ID',
				)
			);
			$s['run_as'] = $admins ? (int) $admins[0] : 0;
		}
		self::save( $s );
	}

	/* =====================================================================
	 * Write window
	 * =================================================================== */

	/**
	 * Unix time the window closes, 0 when closed: the later of the window
	 * opened by hand and the stretch of the schedule we are in (1.12.0).
	 */
	public static function window_until(): int {
		return max( self::manual_until(), SBR_Schedule::open_until() );
	}

	/** The window opened by hand only. */
	public static function manual_until(): int {
		$t = (int) get_option( self::WINDOW, 0 );
		return $t > time() ? $t : 0;
	}

	/** What keeps the window open now: 'schedule', 'manual' or ''. */
	public static function window_source(): string {
		$m = self::manual_until();
		$s = SBR_Schedule::open_until();
		if ( $s && $s >= $m ) {
			return 'schedule';
		}
		return $m ? 'manual' : '';
	}

	/**
	 * Opens the window by hand.
	 *
	 * @param int    $minutes One of WINDOW_MINUTES (else 30).
	 * @param string $source  Who opened it, for the e-mail: admin, hub, app, claude.
	 * @param string $who     User or device name, for the e-mail.
	 */
	public static function open_window( int $minutes, string $source = 'admin', string $who = '' ): int {
		$minutes = in_array( $minutes, self::WINDOW_MINUTES, true ) ? $minutes : 30;
		$until   = time() + 60 * $minutes;
		update_option( self::WINDOW, $until, false );
		SBR_Notify::change(
			'open',
			$source,
			array(
				'until'   => self::window_until(),
				'minutes' => $minutes,
				'who'     => $who,
			)
		);
		return $until;
	}

	/**
	 * Closes the window now. Inside a stretch of the schedule it is paused
	 * until the stretch ends; the next one opens as planned (1.12.0).
	 */
	public static function close_window( string $source = 'admin', string $who = '' ): void {
		$was = self::window_until();
		update_option( self::WINDOW, 0, false );
		$paused = SBR_Schedule::pause();
		if ( $was ) {
			SBR_Notify::change(
				'close',
				$source,
				array(
					'paused' => $paused,
					'next'   => SBR_Schedule::next_open(),
					'who'    => $who,
				)
			);
		}
	}

	/** The user tools run as: a valid administrator, or null. */
	/**
	 * 1.16.1: whether user $id still exists and may manage this site
	 * (manage_options; on multisite a member of the site or a network
	 * administrator). Connections and paired phones live only as long as
	 * the administrator who approved them stays one.
	 */
	public static function admin_ok( int $id ): bool {
		$u = $id > 0 ? get_userdata( $id ) : false;
		if ( ! $u instanceof WP_User ) {
			return false;
		}
		if ( is_multisite() && ! is_user_member_of_blog( $u->ID ) && ! is_super_admin( $u->ID ) ) {
			return false;
		}
		return user_can( $u, 'manage_options' );
	}

	public static function run_as_user(): ?WP_User {
		$id = (int) self::v( 'run_as' );
		if ( $id <= 0 ) {
			return null;
		}
		$u = get_userdata( $id );
		// 1.13.2: on multisite the user must belong to this site and must not
		// be a network administrator (a site admin could otherwise drive that
		// identity); use a site administrator account for Site Bridge.
		if ( $u instanceof WP_User && is_multisite() && ( ! is_user_member_of_blog( $u->ID ) || is_super_admin( $u->ID ) ) ) {
			return null;
		}
		return ( $u instanceof WP_User && user_can( $u, 'manage_options' ) ) ? $u : null;
	}
}
