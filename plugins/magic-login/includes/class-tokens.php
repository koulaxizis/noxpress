<?php
/**
 * MGL_Tokens — one-time login tokens, rate limits, the event log and the
 * rule of who may log in by link.
 *
 * Token: 32 random bytes (random_bytes), base64url in the link. The user
 * meta _mgl_token keeps only a JSON string { h: HMAC-SHA256 of
 * "<user id>|<token>" with wp_salt( 'auth' ), x: expiry (Unix time),
 * r: where to go after the login, l: e-mail language }. One token per
 * user: a new request replaces it, a password change or reset deletes it,
 * and using it deletes it with a compare-and-delete (only the request whose
 * DELETE removed the row logs in, so two quick clicks never make two
 * logins).
 *
 * Rate limits (transients, sliding windows): per account (the e-mail or
 * username as typed, lowercased, hashed) and per IP address (REMOTE_ADDR,
 * or CF-Connecting-IP behind Cloudflare; hashed with a salt, never stored
 * as is). They count whether the account exists or
 * not, so they say nothing about it.
 *
 * Log: option mgl_log (autoload off), the newest 200 events, each
 * { t: time, u: user id or 0, e: event }. No e-mail, no IP.
 */

defined( 'ABSPATH' ) || exit;

final class MGL_Tokens {

	const META    = '_mgl_token';
	const LOG     = 'mgl_log';
	const LOG_MAX = 200;

	/** Events of the log: key => label msgid. */
	public static function events(): array {
		return array(
			'sent'      => __( 'Στάλθηκε σύνδεσμος', 'magic-login' ),
			'used'      => __( 'Σύνδεση με σύνδεσμο', 'magic-login' ),
			'invalid'   => __( 'Σύνδεσμος που έληξε ή χρησιμοποιήθηκε', 'magic-login' ),
			'unknown'   => __( 'Αίτημα για email χωρίς λογαριασμό', 'magic-login' ),
			'staff'     => __( 'Αίτημα για λογαριασμό προσωπικού (χωρίς email)', 'magic-login' ),
			'test_skip' => __( 'Λειτουργία δοκιμής: ο λογαριασμός δεν είναι στη λίστα δοκιμής', 'magic-login' ),
			'limited'   => __( 'Όριο αιτημάτων', 'magic-login' ),
			'mail_fail' => __( 'Το email δεν στάλθηκε', 'magic-login' ),
		);
	}

	public static function init(): void {
		// A new password ends any pending link.
		add_action( 'after_password_reset', array( __CLASS__, 'forget_user' ) );
		// 1.1.7: password_reset fires on every supported version, also for
		// WooCommerce's lost-password form (wp_set_password needs 6.2).
		add_action( 'password_reset', array( __CLASS__, 'forget_user' ) );
		add_action( 'wp_set_password', array( __CLASS__, 'forget_on_set_password' ), 10, 2 );
		// 1.0.4: so does a new password or e-mail address from the profile.
		add_action( 'profile_update', array( __CLASS__, 'forget_on_profile' ), 10, 2 );
	}

	/** profile_update action: ( $user_id, $old_user_data ). */
	public static function forget_on_profile( $user_id, $old = null ): void {
		$user = get_userdata( (int) $user_id );
		if ( ! $user instanceof WP_User || ! $old instanceof WP_User ) {
			return;
		}
		if ( $user->user_pass !== $old->user_pass || strtolower( (string) $user->user_email ) !== strtolower( (string) $old->user_email ) ) {
			self::forget_user( (int) $user_id );
		}
	}

	/** @param WP_User|int $user */
	public static function forget_user( $user ): void {
		$uid = $user instanceof WP_User ? (int) $user->ID : (int) $user;
		if ( $uid > 0 ) {
			delete_user_meta( $uid, self::META );
		}
	}

	/** wp_set_password action (WordPress 6.2+): ( $password, $user_id ). */
	public static function forget_on_set_password( $password, $user_id = 0 ): void {
		self::forget_user( (int) $user_id );
	}

	/* =====================================================================
	 * Who may log in by link
	 * =================================================================== */

	/**
	 * Customers and trade accounts may; staff never (a stolen mailbox
	 * must not open the admin): edit_posts, manage_woocommerce or
	 * manage_options means "password only".
	 */
	public static function allowed( WP_User $user ): bool {
		$ok = ! ( user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_woocommerce' ) || user_can( $user, 'manage_options' ) );
		/**
		 * Filters whether a user may log in by link. Staff stay excluded
		 * whatever the filter says.
		 *
		 * @param bool    $ok   Default decision.
		 * @param WP_User $user User.
		 */
		$ok = (bool) apply_filters( 'mgl_user_allowed', $ok, $user );
		return $ok && ! self::staff_here( $user ) && ! self::staff_elsewhere( $user );
	}

	private static function staff_here( WP_User $user ): bool {
		return user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_woocommerce' ) || user_can( $user, 'manage_options' );
	}

	/** Multisite (1.0.4): a super admin, or staff on any other site of the network, is staff here too. */
	private static function staff_elsewhere( WP_User $user ): bool {
		if ( ! is_multisite() ) {
			return false;
		}
		if ( is_super_admin( $user->ID ) ) {
			return true;
		}
		$here = get_current_blog_id();
		// 1.1.7: archived, spam and deactivated sites count too.
		foreach ( array_keys( (array) get_blogs_of_user( $user->ID, true ) ) as $blog ) {
			if ( (int) $blog === $here ) {
				continue;
			}
			switch_to_blog( (int) $blog );
			$staff = self::staff_here( new WP_User( $user->ID ) );
			restore_current_blog();
			if ( $staff ) {
				return true;
			}
		}
		return false;
	}

	/** In test mode only the listed test accounts get links. */
	public static function is_tester( WP_User $user ): bool {
		return in_array( strtolower( (string) $user->user_email ), MGL_Settings::get()['testers'], true );
	}

	/** The user behind what was typed in the login form (e-mail or username), or null. */
	public static function find_user( string $ident ) {
		$ident = trim( $ident );
		if ( '' === $ident ) {
			return null;
		}
		$user = is_email( $ident ) ? get_user_by( 'email', $ident ) : false;
		if ( ! $user ) {
			$user = get_user_by( 'login', $ident );
		}
		return $user instanceof WP_User ? $user : null;
	}

	/* =====================================================================
	 * Tokens
	 * =================================================================== */

	private static function hmac( int $uid, string $token ): string {
		return hash_hmac( 'sha256', $uid . '|' . $token, wp_salt( 'auth' ) );
	}

	/**
	 * Makes a new token for the user (the old one stops working) and
	 * returns it; only its HMAC is stored.
	 *
	 * @param WP_User $user     User.
	 * @param string  $redirect Validated local URL to go to after the login.
	 * @param string  $lang     'el' | 'en'.
	 */
	public static function issue( WP_User $user, string $redirect, string $lang ): string {
		$token = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		$entry = wp_json_encode(
			array(
				'h' => self::hmac( (int) $user->ID, $token ),
				'x' => time() + 60 * (int) MGL_Settings::get()['ttl'],
				'r' => $redirect,
				'l' => 'en' === $lang ? 'en' : 'el',
			)
		);
		// The meta API unslashes values: slash the JSON so it is stored as is.
		update_user_meta( (int) $user->ID, self::META, wp_slash( (string) $entry ) );
		return $token;
	}

	/** The link that goes in the e-mail: the My Account page with ?mgl=<id>-<token>. */
	public static function link( int $uid, string $token ): string {
		$base = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
		return add_query_arg( 'mgl', rawurlencode( $uid . '-' . $token ), $base );
	}

	/**
	 * Splits the ?mgl= value into user id and token, or null when it has
	 * the wrong shape.
	 *
	 * @return array{0:int,1:string}|null
	 */
	public static function parse( string $raw ) {
		if ( ! preg_match( '/^([1-9][0-9]{0,19})-([A-Za-z0-9_-]{43})$/', $raw, $m ) ) {
			return null;
		}
		return array( (int) $m[1], $m[2] );
	}

	/**
	 * The stored entry when the token is valid for the user (and the user
	 * may still use links), without using it up; null otherwise.
	 */
	public static function check( int $uid, string $token ) {
		$raw   = (string) get_user_meta( $uid, self::META, true );
		$entry = '' !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $entry ) || ! isset( $entry['h'], $entry['x'] ) ) {
			return null;
		}
		if ( (int) $entry['x'] < time() || ! hash_equals( (string) $entry['h'], self::hmac( $uid, $token ) ) ) {
			return null;
		}
		$user = get_user_by( 'id', $uid );
		if ( ! $user instanceof WP_User || ! self::allowed( $user ) ) {
			return null;
		}
		if ( 'test' === MGL_Settings::mode() && ! self::is_tester( $user ) ) {
			return null;
		}
		$entry['raw'] = $raw;
		return $entry;
	}

	/**
	 * Uses the token up: returns its entry when this request deleted it,
	 * null when it was not valid or another request was first.
	 */
	public static function consume( int $uid, string $token ) {
		$entry = self::check( $uid, $token );
		if ( null === $entry ) {
			return null;
		}
		// Compare-and-delete: only one request removes the row.
		if ( ! delete_user_meta( $uid, self::META, wp_slash( $entry['raw'] ) ) ) {
			return null;
		}
		unset( $entry['raw'] );
		return $entry;
	}

	/* =====================================================================
	 * Rate limits
	 * =================================================================== */

	/** Per-account limit key: by user id, so e-mail and username share one limit (1.0.4). */
	private static function key_user( WP_User $user ): string {
		return 'mgl_ra_u' . (int) $user->ID;
	}

	/** Cloudflare's published ranges (cloudflare.com/ips), for CF-Connecting-IP. */
	const CF_RANGES = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);

	/**
	 * The visitor's address for the rate limit. 1.0.2: REMOTE_ADDR, the
	 * only value a visitor cannot choose; CF-Connecting-IP only when the
	 * request really comes from Cloudflare. Headers such as X-Forwarded-For
	 * are not read: anyone can send them, which made the limit per IP
	 * easy to get around.
	 */
	public static function client_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' !== $remote && isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::in_ranges( $remote, self::CF_RANGES ) ) {
			$cf = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( false !== filter_var( $cf, FILTER_VALIDATE_IP ) ) {
				return $cf;
			}
		}
		return $remote;
	}

	/** True when $ip is inside one of the CIDR ranges (IPv4 or IPv6). */
	public static function in_ranges( string $ip, array $ranges ): bool {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- an invalid address is simply not in a range.
		if ( false === $bin ) {
			return false;
		}
		foreach ( $ranges as $cidr ) {
			list( $net, $bits ) = explode( '/', $cidr );
			$nbin               = @inet_pton( $net ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( false === $nbin || strlen( $nbin ) !== strlen( $bin ) ) {
				continue;
			}
			$bits  = (int) $bits;
			$bytes = intdiv( $bits, 8 );
			if ( substr( $bin, 0, $bytes ) !== substr( $nbin, 0, $bytes ) ) {
				continue;
			}
			$rest = $bits % 8;
			if ( 0 === $rest ) {
				return true;
			}
			$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
			if ( ( ord( $bin[ $bytes ] ) & $mask ) === ( ord( $nbin[ $bytes ] ) & $mask ) ) {
				return true;
			}
		}
		return false;
	}

	/** Per-IP limit key; an IPv6 address counts by its /64 network (1.1.7). */
	private static function key_ip(): string {
		$ip  = self::client_ip();
		$bin = '' !== $ip ? @inet_pton( $ip ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- an invalid address is used as it is.
		if ( false !== $bin && 16 === strlen( $bin ) ) {
			$ip = 'ip6:' . bin2hex( substr( $bin, 0, 8 ) );
		}
		return 'mgl_ri_' . md5( $ip . '|' . wp_salt( 'nonce' ) );
	}

	/**
	 * Counts one request for the visitor's IP and, when the typed text is an
	 * account, for that account. Returns [ state, first ]: state '' (go on),
	 * 'ip' (the address is over its limit: say so), 'acct' (the account is
	 * over its limit: answer as usual and send nothing, so the answer never
	 * shows whether an account exists); first is true only for the first
	 * refused request of a window, the only one that is logged (1.1.7).
	 * The read and the write run under one database lock, so parallel
	 * requests cannot pass on the same count.
	 *
	 * @return array{0:string,1:bool}
	 */
	public static function limit( string $ident ): array {
		$lock = self::lock();
		if ( false === $lock ) {
			return array( 'ip', false );
		}
		try {
			return self::count( self::find_user( $ident ) );
		} finally {
			if ( true === $lock ) {
				self::unlock();
			}
		}
	}

	/** Whether the request is over a limit (see limit()). */
	public static function over_limit( string $ident ): bool {
		return '' !== self::limit( $ident )[0];
	}

	private static function count( ?WP_User $user ): array {
		$s     = MGL_Settings::get();
		$k_ip  = self::key_ip();
		$n_ip  = (int) get_transient( $k_ip );
		$max_i = (int) $s['per_ip'];
		if ( $n_ip >= $max_i ) {
			$first = $n_ip === $max_i;
			if ( $first ) {
				set_transient( $k_ip, $n_ip + 1, HOUR_IN_SECONDS );
			}
			return array( 'ip', $first );
		}
		set_transient( $k_ip, $n_ip + 1, HOUR_IN_SECONDS );
		if ( ! $user instanceof WP_User ) {
			return array( '', false ); // Nothing is sent for an unknown name: no counter of its own.
		}
		$k_acc = self::key_user( $user );
		$n_acc = (int) get_transient( $k_acc );
		$max_a = (int) $s['per_acct'];
		if ( $n_acc >= $max_a ) {
			$first = $n_acc === $max_a;
			if ( $first ) {
				set_transient( $k_acc, $n_acc + 1, MGL_Settings::ACCT_WINDOW );
			}
			return array( 'acct', $first );
		}
		set_transient( $k_acc, $n_acc + 1, MGL_Settings::ACCT_WINDOW );
		return array( '', false );
	}

	/** A named database lock around the counters: true, false (busy) or null (not supported). */
	private static function lock(): ?bool {
		global $wpdb;
		$old = $wpdb->suppress_errors( true );
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', substr( $wpdb->prefix . 'mgl_limits', 0, 64 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- named lock, nothing to cache.
		$wpdb->suppress_errors( $old );
		if ( '1' === (string) $got ) {
			return true;
		}
		return '0' === (string) $got ? false : null;
	}

	private static function unlock(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', substr( $wpdb->prefix . 'mgl_limits', 0, 64 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- named lock, nothing to cache.
	}

	/* =====================================================================
	 * Log
	 * =================================================================== */

	public static function log( string $event, int $uid = 0 ): void {
		if ( ! isset( self::events()[ $event ] ) ) {
			return;
		}
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				't' => time(),
				'u' => max( 0, $uid ),
				'e' => $event,
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	/** The newest events first. */
	public static function entries( int $limit = self::LOG_MAX ): array {
		$log = get_option( self::LOG, array() );
		$out = array();
		foreach ( is_array( $log ) ? $log : array() as $row ) {
			if ( is_array( $row ) && isset( $row['t'], $row['e'] ) && isset( self::events()[ $row['e'] ] ) ) {
				$out[] = array(
					't' => (int) $row['t'],
					'u' => isset( $row['u'] ) ? (int) $row['u'] : 0,
					'e' => (string) $row['e'],
				);
			}
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/** «k***@example.gr»: enough for the customer to recognise the account. */
	public static function mask_email( string $email ): string {
		$at = strrpos( $email, '@' );
		if ( false === $at || $at < 1 ) {
			return '***';
		}
		return mb_substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}
}
