<?php
/**
 * SBR_App — the Android app of the Hub (from 1.6.0).
 *
 * The app opens and closes the write window of the Hub's sites, through
 * the Hub (SBR_Hub::window(), the same signed op the Sites tab uses), and
 * shows the Hub's log. From 1.7.0 it also runs the abilities of a short
 * allow-list per plugin (MODULES, e.g. Book Feed), through the Hub's own
 * ability_run, so each site keeps applying its level and its window.
 * From 1.11.0 also Broadcast's queue: the waiting items, send (with an
 * edited text) and reject.
 *
 * REST routes (namespace site-bridge/v1), only while the Hub role and the
 * "Mobile app" switch are on (404 otherwise):
 *  - POST /app/pair    one-time code from the Hub's admin (QR, 15 minutes)
 *                      + the device's two public keys
 *  - GET  /app/sites   sites with level write or admin, fresh status
 *  - POST /app/window  open (minutes > 0) or close (0) one site's window
 *  - GET  /app/log     the latest rows of the Hub's log
 *  - POST /app/ability one allow-listed ability on one site (1.7.0): read
 *                      ones with the read key; the others with the act key
 *                      (fingerprint), and when the site's window is closed
 *                      and the Hub may open it, the Hub opens it for
 *                      AUTO_WINDOW minutes first (logged and e-mailed like
 *                      any opening from the app)
 *  - POST /app/scope   approve or reject one pending scope of a site
 *                      (1.17.0, act key), through the Hub
 *                      (SBR_Hub::scope_decide(); it can only narrow what
 *                      the site allows)
 *  - POST /app/forget  the device removes itself
 *
 * Devices (option sbr_app_devices, autoload off): two ECDSA P-256 keys
 * made in the Android Keystore, which never leave the phone. The "read"
 * key signs without a fingerprint; the "act" key signs only after one
 * (the Keystore enforces it), and opening a window accepts only it.
 * Closing a window shuts access, so the read key is enough.
 *
 * Request signature (SHA256withECDSA, DER, base64):
 *   SBA1|<METHOD>|<route>|<device id>|<unix time>|<nonce>|<sha256 hex of body>
 * route as WordPress sees it, e.g. /site-bridge/v1/app/window. Headers
 * X-SBA-Device, X-SBA-Ts, X-SBA-Nonce, X-SBA-Key (read|act), X-SBA-Sig.
 * Time window ±300 s, a nonce is accepted once. No Authorization header
 * and no password: hosts that strip that header do not matter.
 *
 * Pairing proof: the read key signs SBA1|PAIR|<code token>|<sha256 of body>.
 */

defined( 'ABSPATH' ) || exit;

final class SBR_App {

	const DEVICES     = 'sbr_app_devices';
	const PAIRING     = 'sbr_app_pairing';
	const MAX_DEVICES = 10;
	const CODE_TTL    = 900;
	const LOG_MAX     = 100;
	const AUTO_WINDOW = 15;

	/**
	 * Abilities the app may run, per plugin: name => read | write. "probe"
	 * marks a plugin version that has them all (sites list it in "modules").
	 * Nothing else reaches ability_run from the app.
	 */
	const MODULES = array(
		'book-feed' => array(
			'probe'     => 'book-feed/notices',
			'abilities' => array(
				'book-feed/status'       => 'read',
				'book-feed/history'      => 'read',
				'book-feed/rules'        => 'read',
				'book-feed/rule-preview' => 'read',
				'book-feed/publishers'   => 'read',
				'book-feed/options'      => 'read',
				'book-feed/isbn'         => 'read',
				'book-feed/notices'      => 'read',
				'book-feed/price-check'  => 'read',
				'book-feed/sync-start'   => 'write',
				'book-feed/sync-cancel'  => 'write',
				'book-feed/rule-save'    => 'write',
				'book-feed/rule-delete'  => 'write',
				'book-feed/import'       => 'write',
			),
		),
		'broadcast' => array(
			'probe'     => 'broadcast/queue-reject',
			'abilities' => array(
				'broadcast/queue-list'   => 'read',
				'broadcast/status'       => 'read',
				'broadcast/queue-send'   => 'write',
				'broadcast/queue-reject' => 'write',
			),
		),
	);

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$routes = array(
			'/app/pair'    => array( 'POST', 'pair' ),
			'/app/sites'   => array( 'GET', 'sites' ),
			'/app/window'  => array( 'POST', 'window' ),
			'/app/log'     => array( 'GET', 'log' ),
			'/app/ability' => array( 'POST', 'ability' ),
			'/app/scope'   => array( 'POST', 'scope' ),
			'/app/forget'  => array( 'POST', 'forget' ),
		);
		foreach ( $routes as $path => $r ) {
			register_rest_route(
				Site_Bridge::REST_NS,
				$path,
				array(
					'methods'             => $r[0],
					'callback'            => array( __CLASS__, $r[1] ),
					'permission_callback' => '__return_true', // Device signature checked in each callback.
				)
			);
		}
	}

	/** Whether ECDSA P-256 can be checked here (PHP openssl). */
	public static function supported(): bool {
		return function_exists( 'openssl_verify' ) && function_exists( 'openssl_pkey_get_public' ) && defined( 'OPENSSL_KEYTYPE_EC' );
	}

	public static function enabled(): bool {
		return SBR_Hub::enabled() && (bool) SBR_Settings::v( 'app' ) && self::supported();
	}

	/** The MODULES this site can serve (SBR_Site::status() reports them). */
	public static function modules_here(): array {
		$out = array();
		if ( ! function_exists( 'wp_get_ability' ) ) {
			return $out;
		}
		foreach ( self::MODULES as $m => $def ) {
			// 1.17.0: wp_has_ability() first, so a missing probe is no notice (WP 6.9+).
			if ( function_exists( 'wp_has_ability' ) ? wp_has_ability( $def['probe'] ) : wp_get_ability( $def['probe'] ) ) {
				$out[] = $m;
			}
		}
		return $out;
	}

	/** read | write for an allow-listed ability, else ''. */
	public static function ability_need( string $name ): string {
		foreach ( self::MODULES as $def ) {
			if ( isset( $def['abilities'][ $name ] ) ) {
				return $def['abilities'][ $name ];
			}
		}
		return '';
	}

	/* =====================================================================
	 * Devices and pairing codes
	 * =================================================================== */

	/** id => device. */
	public static function devices(): array {
		$d = get_option( self::DEVICES, array() );
		return is_array( $d ) ? $d : array();
	}

	private static function save_devices( array $d ): void {
		update_option( self::DEVICES, $d, false );
	}

	/**
	 * 1.17.0: every change of the device list runs here: under a database
	 * lock and from a fresh read, so a revoke and a device's own request
	 * at the same time cannot write an old list back. $fn gets the list by
	 * reference and returns its result; the list is saved when it changed.
	 *
	 * @return mixed $fn's result, or null when the lock was not got.
	 */
	private static function with_devices( callable $fn ) {
		global $wpdb;
		$lock = substr( 'sbr_app_' . md5( $wpdb->options ), 0, 64 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return null;
		}
		try {
			wp_cache_delete( self::DEVICES, 'options' );
			$d   = self::devices();
			$old = $d;
			$res = $fn( $d );
			if ( $d !== $old ) {
				self::save_devices( $d );
			}
			return $res;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	public static function revoke( string $id ): bool {
		return true === self::with_devices(
			static function ( array &$d ) use ( $id ): bool {
				if ( ! isset( $d[ $id ] ) ) {
					return false;
				}
				unset( $d[ $id ] );
				return true;
			}
		);
	}

	/** 1.16.1: drops every device that user $uid paired. Returns how many. */
	public static function revoke_user( int $uid ): int {
		return (int) self::with_devices(
			static function ( array &$d ) use ( $uid ): int {
				$n = 0;
				foreach ( $d as $id => $dev ) {
					if ( (int) ( $dev['user'] ?? 0 ) === $uid ) {
						unset( $d[ $id ] );
						++$n;
					}
				}
				return $n;
			}
		);
	}

	/** A new one-time pairing code (the previous one stops working). */
	public static function new_code(): string {
		$token = SBR_Crypto::token();
		$exp   = time() + self::CODE_TTL;
		update_option(
			self::PAIRING,
			array(
				'hash' => SBR_Crypto::hash( $token ),
				'exp'  => $exp,
				'user' => get_current_user_id(),
			),
			false
		);
		$payload = array(
			'u' => Site_Bridge::rest( '' ),
			't' => $token,
			'x' => $exp,
			'n' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
		return 'sba1.' . SBR_Crypto::b64url( Site_Bridge::json( $payload ) );
	}

	/** A base64 DER SubjectPublicKeyInfo of an EC P-256 key. */
	public static function valid_key( string $b64 ): bool {
		if ( ! self::supported() || strlen( $b64 ) > 400 ) {
			return false;
		}
		$der = base64_decode( $b64, true );
		if ( false === $der || '' === $der ) {
			return false;
		}
		$key = openssl_pkey_get_public( self::pem( $der ) );
		if ( false === $key ) {
			return false;
		}
		$det = openssl_pkey_get_details( $key );
		return is_array( $det ) && OPENSSL_KEYTYPE_EC === ( $det['type'] ?? null ) && 'prime256v1' === ( $det['ec']['curve_name'] ?? '' );
	}

	private static function pem( string $der ): string {
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	/** SHA256withECDSA (DER) check against a base64 DER P-256 public key. */
	public static function verify( string $msg, string $sig_b64, string $key_b64 ): bool {
		$sig = base64_decode( $sig_b64, true );
		$der = base64_decode( $key_b64, true );
		if ( false === $sig || false === $der || '' === $sig || strlen( $sig ) > 80 ) {
			return false;
		}
		$key = openssl_pkey_get_public( self::pem( $der ) );
		return false !== $key && 1 === openssl_verify( $msg, $sig, $key, OPENSSL_ALGO_SHA256 );
	}

	/* =====================================================================
	 * Routes
	 * =================================================================== */

	public static function pair( WP_REST_Request $req ): WP_REST_Response {
		if ( ! self::enabled() ) {
			return self::off();
		}
		if ( ! SBR_Store::hit( 'app_pair|' . Site_Bridge::ip(), 10, 50 ) ) {
			return self::fail( 429, 'rate', 'Too many pairing attempts; wait a minute.' );
		}
		$body = (string) $req->get_body();
		$data = json_decode( $body, true );
		$p    = get_option( self::PAIRING, array() );
		$tok  = is_array( $data ) ? (string) ( $data['t'] ?? '' ) : '';
		if ( '' === $tok || ! is_array( $p ) || empty( $p['hash'] ) || ! hash_equals( (string) $p['hash'], SBR_Crypto::hash( $tok ) ) ) {
			self::audit( 'app_pair', 'denied', 'Unknown or used code', array() );
			return self::fail( 403, 'bad_code', 'The pairing code is wrong or was already used. Make a new one in the Hub\'s admin.' );
		}
		if ( (int) ( $p['exp'] ?? 0 ) < time() ) {
			delete_option( self::PAIRING );
			return self::fail( 403, 'expired', 'The pairing code expired. Make a new one in the Hub\'s admin.' );
		}
		$read = (string) ( $data['read'] ?? '' );
		$act  = (string) ( $data['act'] ?? '' );
		if ( $read === $act || ! self::valid_key( $read ) || ! self::valid_key( $act ) ) {
			return self::fail( 400, 'bad_keys', 'Two different EC P-256 public keys are needed.' );
		}
		if ( ! self::verify( 'SBA1|PAIR|' . $tok . '|' . hash( 'sha256', $body ), (string) $req->get_header( 'x-sba-sig' ), $read ) ) {
			return self::fail( 401, 'bad_signature', 'The pairing request was not signed with the device key.' );
		}
		$name = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 );
		$name = '' === $name ? 'Android' : $name;
		$id   = bin2hex( random_bytes( 8 ) );
		$dev  = array(
			'id'        => $id,
			'name'      => $name,
			'read'      => $read,
			'act'       => $act,
			'user'      => (int) ( $p['user'] ?? 0 ),
			'created'   => time(),
			'last_used' => time(),
			'ip'        => Site_Bridge::ip(),
		);
		$added = self::with_devices(
			static function ( array &$d ) use ( $id, $dev ): string {
				if ( count( $d ) >= self::MAX_DEVICES ) {
					return 'too_many';
				}
				$d[ $id ] = $dev;
				return 'ok';
			}
		);
		if ( 'too_many' === $added ) {
			return self::fail( 403, 'too_many', 'This Hub already has the most devices it allows. Revoke one in the admin first.' );
		}
		if ( 'ok' !== $added ) {
			return self::fail( 503, 'busy', 'The Hub is busy; try again in a moment.' );
		}
		delete_option( self::PAIRING ); // One use only.
		self::audit( 'app_pair', 'ok', '', array( 'device' => $name ), $dev );

		return self::ok(
			array(
				'device'  => $id,
				'hub'     => array(
					'name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'url'    => home_url( '/' ),
					'key_id' => SBR_Hub::hub_id(),
				),
				'minutes' => SBR_Settings::WINDOW_MINUTES,
			)
		);
	}

	public static function sites( WP_REST_Request $req ): WP_REST_Response {
		$dev = self::auth( $req, 'read' );
		if ( $dev instanceof WP_REST_Response ) {
			return $dev;
		}
		$out = array();
		foreach ( SBR_Hub::sites() as $site ) {
			$row = self::site_row( $site, true );
			if ( $row ) {
				$out[] = $row;
			}
		}
		self::audit( 'app_sites', 'ok', '', array(), $dev );
		return self::ok(
			array(
				'sites'   => $out,
				'minutes' => SBR_Settings::WINDOW_MINUTES,
				'now'     => time(),
			)
		);
	}

	public static function window( WP_REST_Request $req ): WP_REST_Response {
		$data = json_decode( (string) $req->get_body(), true );
		$data = is_array( $data ) ? $data : array();
		$min  = (int) ( $data['minutes'] ?? -1 );
		// Opening needs the fingerprint key; closing shuts access, so read is enough.
		$dev = self::auth( $req, $min > 0 ? 'act' : 'read' );
		if ( $dev instanceof WP_REST_Response ) {
			return $dev;
		}
		if ( 0 !== $min && ! in_array( $min, SBR_Settings::WINDOW_MINUTES, true ) ) {
			return self::fail( 400, 'bad_minutes', 'Unknown window length.' );
		}
		$tool  = $min > 0 ? 'app_window_open' : 'app_window_close';
		$id    = sanitize_key( (string) ( $data['site'] ?? '' ) );
		$sites = SBR_Hub::sites();
		$row   = isset( $sites[ $id ] ) ? self::site_row( $sites[ $id ], false ) : null;
		if ( ! $row ) {
			self::audit( $tool, 'denied', 'Unknown site or level read', array( 'site' => $id ), $dev );
			return self::fail( 404, 'unknown_site', 'This site is not on the Hub, or its level is not write or admin.' );
		}
		if ( $min > 0 && ! $row['can_open'] ) {
			self::audit( $tool, 'denied', 'The site does not let the Hub open its window', array( 'site' => $id ), $dev );
			return self::fail( 403, 'remote_window', 'This site does not let the Hub open its write window (its Access tab).' );
		}
		$args = array(
			'site'    => $id,
			'minutes' => $min,
		);
		$r    = SBR_Hub::window( $sites[ $id ], $min, 'app', (string) $dev['name'] );
		if ( is_wp_error( $r ) ) {
			self::audit( $tool, 'error', $r->get_error_message(), $args, $dev );
			return self::fail( 409, 'site', $r->get_error_message() );
		}
		self::audit( $tool, 'ok', '', $args, $dev );
		// The Hub's own site already mails every change itself (1.12.0).
		if ( $min > 0 && SBR_Settings::v( 'app_email' ) && ! ( ! empty( $sites[ $id ]['self'] ) && SBR_Settings::v( 'window_email' ) ) ) {
			self::mail_open( $dev, (string) $row['label'], (int) ( $r['window_until'] ?? 0 ) );
		}
		$fresh = self::site_row( array_merge( $sites[ $id ], array( 'status' => $r ) ), false );
		return self::ok(
			array(
				'site' => $fresh ? $fresh : $row,
				'now'  => time(),
			)
		);
	}

	/** 1.17.0: approve or reject a pending scope (fingerprint key). */
	public static function scope( WP_REST_Request $req ): WP_REST_Response {
		$dev = self::auth( $req, 'act' );
		if ( $dev instanceof WP_REST_Response ) {
			return $dev;
		}
		$data     = json_decode( (string) $req->get_body(), true );
		$data     = is_array( $data ) ? $data : array();
		$id       = sanitize_key( (string) ( $data['site'] ?? '' ) );
		$scope    = is_string( $data['id'] ?? null ) ? (string) $data['id'] : '';
		$decision = is_string( $data['decision'] ?? null ) ? (string) $data['decision'] : '';
		$args     = array(
			'site'     => $id,
			'scope'    => $scope,
			'decision' => $decision,
		);
		if ( ! SBR_Scope::valid_id( $scope ) || ! in_array( $decision, array( 'approve', 'reject' ), true ) ) {
			self::audit( 'app_scope', 'denied', 'Invalid scope or decision', $args, $dev );
			return self::fail( 400, 'bad_args', 'Invalid scope or decision.' );
		}
		$sites = SBR_Hub::sites();
		$row   = isset( $sites[ $id ] ) ? self::site_row( $sites[ $id ], false ) : null;
		if ( ! $row ) {
			self::audit( 'app_scope', 'denied', 'Unknown site or level read', $args, $dev );
			return self::fail( 404, 'unknown_site', 'This site is not on the Hub, or its level is not write or admin.' );
		}
		$r = SBR_Hub::scope_decide( $sites[ $id ], $scope, $decision, 'app', (string) $dev['name'] );
		if ( is_wp_error( $r ) ) {
			self::audit( 'app_scope', 'error', $r->get_error_message(), $args, $dev );
			return self::fail( 409, 'site', $r->get_error_message() );
		}
		self::audit( 'app_scope', 'ok', '', $args + array( 'range' => (string) ( $r['range'] ?? '' ) ), $dev );
		$fresh = self::site_row( array_merge( $sites[ $id ], array( 'status' => $r ) ), false );
		return self::ok(
			array(
				'site'  => $fresh ? $fresh : $row,
				'range' => (string) ( $r['range'] ?? 'none' ),
				'now'   => time(),
			)
		);
	}

	public static function ability( WP_REST_Request $req ): WP_REST_Response {
		$data  = json_decode( (string) $req->get_body(), true );
		$data  = is_array( $data ) ? $data : array();
		$name  = is_string( $data['name'] ?? null ) ? (string) $data['name'] : '';
		$need  = self::ability_need( $name );
		$input = isset( $data['input'] ) && is_array( $data['input'] ) ? $data['input'] : array();
		// Anything that changes a site needs the fingerprint key.
		$dev = self::auth( $req, 'read' === $need ? 'read' : 'act' );
		if ( $dev instanceof WP_REST_Response ) {
			return $dev;
		}
		$id   = sanitize_key( (string) ( $data['site'] ?? '' ) );
		$args = array(
			'site'    => $id,
			'ability' => $name,
		);
		if ( '' === $need ) {
			self::audit( 'app_ability', 'denied', 'Not on the app\'s list', $args, $dev );
			return self::fail( 403, 'not_allowed', 'The app may not run this ability.' );
		}
		$sites = SBR_Hub::sites();
		$row   = isset( $sites[ $id ] ) ? self::site_row( $sites[ $id ], 'write' === $need ) : null;
		if ( ! $row ) {
			self::audit( 'app_ability', 'denied', 'Unknown site or level read', $args, $dev );
			return self::fail( 404, 'unknown_site', 'This site is not on the Hub, or its level is not write or admin.' );
		}
		$opened = 0;
		if ( 'write' === $need && ! $row['window_until'] ) {
			if ( ! $row['can_open'] ) {
				self::audit( 'app_ability', 'denied', 'Window closed and the Hub may not open it', $args, $dev );
				return self::fail( 403, 'window_closed', 'The write window of this site is closed, and it does not let the Hub open it. Open it on the site (Site Bridge → Access).' );
			}
			$w      = SBR_Hub::window( $sites[ $id ], self::AUTO_WINDOW, 'app', (string) $dev['name'] );
			$w_args = array(
				'site'    => $id,
				'minutes' => self::AUTO_WINDOW,
				'for'     => $name,
			);
			if ( is_wp_error( $w ) ) {
				self::audit( 'app_window_open', 'error', $w->get_error_message(), $w_args, $dev );
				return self::fail( 409, 'site', $w->get_error_message() );
			}
			$opened = (int) ( $w['window_until'] ?? 0 );
			self::audit( 'app_window_open', 'ok', '', $w_args, $dev );
			if ( SBR_Settings::v( 'app_email' ) ) {
				self::mail_open( $dev, (string) $row['label'], $opened );
			}
		}
		$grant = array(
			'id'          => 0,
			'client_name' => 'app: ' . (string) $dev['name'],
			'scope'       => 'read write',
			'sites'       => '["' . $id . '"]',
		);
		$r     = SBR_Hub::call(
			$grant,
			'ability_run',
			array(
				'site'  => $id,
				'name'  => $name,
				'input' => $input,
			)
		);
		if ( empty( $r['ok'] ) ) {
			return self::fail( 409, 'site', (string) ( $r['error'] ?? 'Error.' ), array( 'window_opened' => $opened ) );
		}
		$res = is_array( $r['result'] ) && array_key_exists( 'result', $r['result'] ) ? $r['result']['result'] : $r['result'];
		return self::ok(
			array(
				'result'        => $res,
				'window_opened' => $opened,
				'now'           => time(),
			)
		);
	}

	public static function log( WP_REST_Request $req ): WP_REST_Response {
		$dev = self::auth( $req, 'read' );
		if ( $dev instanceof WP_REST_Response ) {
			return $dev;
		}
		$f    = array();
		$site = sanitize_key( (string) $req->get_param( 'site' ) );
		if ( '' !== $site ) {
			$f['site'] = $site;
		}
		$limit = min( self::LOG_MAX, max( 1, (int) ( $req->get_param( 'limit' ) ? $req->get_param( 'limit' ) : 50 ) ) );
		$rows  = array();
		foreach ( SBR_Store::log_rows( $f, $limit, 0 ) as $r ) {
			$args   = (string) $r['args'];
			$rows[] = array(
				'ts'      => (int) strtotime( (string) $r['ts'] . ' UTC' ),
				'side'    => (string) $r['side'],
				'site'    => (string) $r['site'],
				'tool'    => (string) $r['tool'],
				'class'   => (string) $r['class'],
				'status'  => (string) $r['status'],
				'message' => (string) $r['message'],
				'client'  => (string) $r['client'],
				'args'    => strlen( $args ) > 300 ? substr( $args, 0, 300 ) . '…' : $args,
			);
		}
		return self::ok( array( 'rows' => $rows ) );
	}

	public static function forget( WP_REST_Request $req ): WP_REST_Response {
		$dev = self::auth( $req, 'read' );
		if ( $dev instanceof WP_REST_Response ) {
			return $dev;
		}
		self::revoke( (string) $dev['id'] );
		self::audit( 'app_forget', 'ok', '', array(), $dev );
		return self::ok( array( 'forgotten' => true ) );
	}

	/* =====================================================================
	 * Helpers
	 * =================================================================== */

	/**
	 * What the app shows for a site, or null when it is not shown (level
	 * read / off, or unknown). $fresh asks a remote site for its status.
	 */
	private static function site_row( array $site, bool $fresh ): ?array {
		$self  = ! empty( $site['self'] );
		$error = '';
		if ( $self ) {
			$st = SBR_Site::status();
		} elseif ( $fresh ) {
			$st = SBR_Hub::status( $site );
			if ( is_wp_error( $st ) ) {
				$error = $st->get_error_message();
				$st    = (array) ( $site['status'] ?? array() );
			}
		} else {
			$st = (array) ( $site['status'] ?? array() );
		}
		$level = (string) ( $st['level'] ?? '' );
		if ( ! in_array( $level, array( 'write', 'admin' ), true ) ) {
			return null;
		}
		$until = (int) ( $st['window_until'] ?? 0 );
		return array(
			'id'           => (string) $site['id'],
			'label'        => (string) $site['label'],
			'url'          => (string) ( $st['url'] ?? preg_replace( '#/wp-json/site-bridge/v1/?$#', '/', (string) $site['url'] ) ),
			'self'         => $self,
			'level'        => $level,
			'window_until' => $until > time() ? $until : 0,
			// 1.12.0 (older sites send nothing: '' / false / 0).
			'source'       => $until > time() ? (string) ( $st['window_source'] ?? '' ) : '',
			'schedule_on'  => ! empty( $st['schedule_on'] ),
			'next_open'    => (int) ( $st['next_open'] ?? 0 ),
			'paused_until' => (int) ( $st['paused_until'] ?? 0 ),
			// The Hub's own site follows the Sites tab: the owner is here.
			'can_open'     => $self || ! empty( $st['remote_window'] ),
			'reachable'    => '' === $error,
			'error'        => $error,
			'modules'      => array_values( array_intersect( array_keys( self::MODULES ), (array) ( $st['modules'] ?? array() ) ) ),
			// 1.17.0 (older sites send nothing).
			'scope'        => $until > time() ? self::scope_row( $st['scope'] ?? null ) : null,
			'scope_pending' => $until > time() && is_string( $st['scope_pending'] ?? null ) ? (string) $st['scope_pending'] : '',
			'scope_requests' => array_values(
				array_filter(
					array_map( array( __CLASS__, 'scope_row' ), array_slice( (array) ( $st['scope_requests'] ?? array() ), 0, SBR_Scope::MAX_PENDING ) )
				)
			),
		);
	}

	/** A scope as the app shows it (only known keys, plain types), or null. */
	private static function scope_row( $sc ): ?array {
		if ( ! is_array( $sc ) || ! isset( $sc['name'] ) ) {
			return null;
		}
		$strs  = static function ( $v ): array {
			return array_values( array_map( 'strval', array_filter( (array) $v, 'is_scalar' ) ) );
		};
		$range = isset( $sc['range'] ) && is_array( $sc['range'] ) ? array(
			'days' => array_values( array_map( 'intval', (array) ( $sc['range']['days'] ?? array() ) ) ),
			'from' => (string) ( $sc['range']['from'] ?? '' ),
			'to'   => (string) ( $sc['range']['to'] ?? '' ),
		) : null;
		return array(
			'id'          => isset( $sc['id'] ) && SBR_Scope::valid_id( (string) $sc['id'] ) ? (string) $sc['id'] : '',
			'name'        => (string) $sc['name'],
			'perms'       => $strs( $sc['perms'] ?? array() ),
			'abilities'   => $strs( $sc['abilities'] ?? array() ),
			'options'     => $strs( $sc['options'] ?? array() ),
			'delete'      => ! empty( $sc['delete'] ),
			'max_writes'  => (int) ( $sc['max_writes'] ?? 0 ),
			'writes_left' => (int) ( $sc['writes_left'] ?? 0 ),
			'until'       => (int) ( $sc['until'] ?? 0 ),
			'range'       => $range,
			'note'        => (string) ( $sc['note'] ?? '' ),
			'source'      => 'claude' === ( $sc['source'] ?? '' ) ? 'claude' : 'admin',
		);
	}

	/**
	 * Checks the device signature. Returns the device, or the error
	 * response to send back.
	 *
	 * @return array|WP_REST_Response
	 */
	private static function auth( WP_REST_Request $req, string $need ) {
		if ( ! self::enabled() ) {
			return self::off();
		}
		if ( ! SBR_Store::hit( 'app_ip|' . Site_Bridge::ip(), 60, 5000 ) ) {
			return self::fail( 429, 'rate', 'Too many calls from this address; wait a minute.' );
		}
		$id    = (string) $req->get_header( 'x-sba-device' );
		$ts    = (string) $req->get_header( 'x-sba-ts' );
		$nonce = (string) $req->get_header( 'x-sba-nonce' );
		$key   = (string) $req->get_header( 'x-sba-key' );
		$sig   = (string) $req->get_header( 'x-sba-sig' );
		$devs  = self::devices();
		if ( ! preg_match( '/^[a-f0-9]{16}$/', $id ) || ! isset( $devs[ $id ] ) ) {
			self::audit( 'app_auth', 'denied', 'Unknown device', array() );
			return self::fail( 401, 'unknown_device', 'This device is not paired with the Hub (or was revoked). Pair it again.' );
		}
		$dev = $devs[ $id ];
		// 1.16.1: a phone works only while the administrator who paired it
		// is still one; otherwise it is dropped.
		if ( ! SBR_Settings::admin_ok( (int) ( $dev['user'] ?? 0 ) ) ) {
			self::revoke( $id );
			self::audit( 'app_auth', 'denied', 'The pairing administrator is no longer an administrator; device removed', array(), $dev );
			return self::fail( 401, 'unknown_device', 'This device is not paired with the Hub (or was revoked). Pair it again.' );
		}
		if ( ! ctype_digit( $ts ) || abs( time() - (int) $ts ) > SBR_Site::SKEW ) {
			return self::fail( 401, 'clock', 'The phone\'s clock is too far from the Hub\'s.', array( 'now' => time() ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $nonce ) || ! in_array( $key, array( 'read', 'act' ), true ) ) {
			return self::fail( 401, 'bad_headers', 'Missing or invalid signature headers.' );
		}
		if ( 'act' === $need && 'act' !== $key ) {
			self::audit( 'app_auth', 'denied', 'Needs the fingerprint key', array(), $dev );
			return self::fail( 403, 'need_act', 'This needs the fingerprint key.' );
		}
		$msg = 'SBA1|' . $req->get_method() . '|' . $req->get_route() . '|' . $id . '|' . $ts . '|' . $nonce . '|' . hash( 'sha256', (string) $req->get_body() );
		if ( ! self::verify( $msg, $sig, (string) $dev[ $key ] ) ) {
			self::audit( 'app_auth', 'denied', 'Bad signature', array(), $dev );
			return self::fail( 401, 'bad_signature', 'The request was not signed by this device.' );
		}
		$seen = 'sbr_app_n_' . md5( $id . '|' . $nonce );
		if ( get_transient( $seen ) ) {
			return self::fail( 401, 'replay', 'Replayed request.' );
		}
		set_transient( $seen, 1, 2 * SBR_Site::SKEW );
		if ( ! SBR_Store::hit( 'app|' . $id, 30, 2000 ) ) {
			return self::fail( 429, 'rate', 'Too many calls from this device; wait a minute.' );
		}
		// 1.12.1: the last use, at most once a minute, only while the device
		// is still paired; 1.17.0: under the lock of with_devices(), so this
		// write cannot bring back a device revoked during the request.
		if ( time() - (int) ( $devs[ $id ]['last_used'] ?? 0 ) >= 60 ) {
			$cur = self::with_devices(
				static function ( array &$d ) use ( $id ) {
					if ( ! isset( $d[ $id ] ) ) {
						return false;
					}
					$d[ $id ]['last_used'] = time();
					$d[ $id ]['ip']        = Site_Bridge::ip();
					return $d[ $id ];
				}
			);
			if ( false === $cur ) {
				return self::fail( 401, 'unknown_device', 'This device is not paired with the Hub.' );
			}
			return is_array( $cur ) ? $cur : $devs[ $id ]; // No lock: the last use waits for the next call.
		}
		return $devs[ $id ];
	}

	private static function ok( array $data ): WP_REST_Response {
		return Site_Bridge::raw( 200, Site_Bridge::json( array( 'ok' => true ) + $data ) );
	}

	private static function fail( int $status, string $code, string $message, array $extra = array() ): WP_REST_Response {
		return Site_Bridge::raw(
			$status,
			Site_Bridge::json(
				array(
					'ok'      => false,
					'error'   => $code,
					'message' => $message,
				) + $extra
			)
		);
	}

	private static function off(): WP_REST_Response {
		return self::fail( 404, 'app_off', 'The mobile app is off on this Hub (Site Bridge → App).' );
	}

	/** One row in the Hub's log. */
	private static function audit( string $tool, string $status, string $message, array $args, array $dev = array() ): void {
		$site = isset( $args['site'] ) ? (string) $args['site'] : '';
		unset( $args['site'] );
		SBR_Store::log(
			array(
				'side'    => 'hub',
				'client'  => 'app: ' . ( $dev ? (string) $dev['name'] : '?' ),
				'site'    => $site,
				'tool'    => $tool,
				'class'   => 'app_window_open' === $tool ? 'admin' : ( 'app_window_close' === $tool ? 'write' : 'read' ),
				'args'    => $args,
				'status'  => $status,
				'message' => $message,
			)
		);
	}

	private static function mail_open( array $dev, string $label, int $until ): void {
		$subject = sprintf( '[%s] Site Bridge: write window opened from the app', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$body    = sprintf(
			"The write window of %1\$s was opened from the Site Bridge app.\n\nDevice: %2\$s\nOpen until (UTC): %3\$s\nIP: %4\$s\n\nIf this was not you, revoke the device: %5\$s\n",
			$label,
			(string) $dev['name'],
			$until > 0 ? gmdate( 'Y-m-d H:i', $until ) : '—',
			Site_Bridge::ip(),
			admin_url( 'admin.php?page=sbr-settings&tab=app' )
		);
		wp_mail( get_option( 'admin_email' ), $subject, $body );
	}
}
