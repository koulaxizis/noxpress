<?php
/**
 * SBR_Abilities — Site Bridge in the WordPress Abilities API (1.15.0).
 *
 *  site-bridge/expiry-check   when the site's TLS certificate and its domain
 *                             registration expire (read)
 *
 * The certificate is read from the server itself: a TLS connection to the
 * site's own host and port (from the home URL), so the answer is the
 * certificate visitors get there (a CDN's, where one sits in front), and no
 * proxy of the caller stands in between. The registration date comes from
 * the registry's RDAP service, found in IANA's RDAP bootstrap list. Neither
 * target comes from the input: the host is the site's own, the RDAP server
 * is the one IANA names for the top-level domain, reached over https at a
 * public address only (Noxpress_Safe::public_get). Nothing personal is
 * returned: the registrar's name and the domain's status, no contacts.
 *
 * Runs through ability_run with the read level (annotation readonly).
 * Registered only on WordPress 6.9+, where the Abilities API exists.
 */

defined( 'ABSPATH' ) || exit;

final class SBR_Abilities {

	const CAT       = 'noxpress';
	const BOOTSTRAP = 'https://data.iana.org/rdap/dns.json';
	const T_BOOT    = 'sbr_rdap_bootstrap';
	const T_RDAP    = 'sbr_rdap_';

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
		wp_register_ability(
			'site-bridge/expiry-check',
			array(
				'label'               => 'Site Bridge: certificate and domain expiry',
				'description'         => 'When this site\'s TLS certificate expires (read by the server from its own host and port: valid_to, days_left, issuer, names, whether it is trusted and covers the host) and when its domain registration expires (RDAP of the registry: expires, days_left, registrar, status). A domain whose registry has no RDAP service says so in "reason". The RDAP answer is kept 12 hours; "fresh": true asks again. Changes nothing.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'fresh' => array(
							'type'        => 'boolean',
							'description' => 'Ask the registry again instead of the answer kept for 12 hours.',
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'expiry_check' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => false,
				),
			)
		);
	}

	public static function allowed(): bool {
		return current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' );
	}

	/* ---------------------------------------------------------------------
	 * expiry-check
	 * ------------------------------------------------------------------- */

	public static function expiry_check( $in = null ): array {
		$in    = is_array( $in ) ? $in : array();
		$fresh = ! empty( $in['fresh'] );
		$host  = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$port  = (int) wp_parse_url( home_url( '/' ), PHP_URL_PORT );
		$port  = $port > 0 ? $port : 443;
		return array(
			'host'        => $host,
			'checked_at'  => gmdate( 'c' ),
			'certificate' => self::certificate( $host, $port ),
			'domain'      => self::domain( $host, $fresh ),
		);
	}

	/** Valid host name for a connection: letters, digits, dots, hyphens. */
	private static function host_ok( string $host ): bool {
		return '' !== $host && strlen( $host ) <= 253 && 1 === preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host );
	}

	/**
	 * The certificate the site serves at its own host and port.
	 *
	 * @return array<string,mixed>
	 */
	public static function certificate( string $host, int $port ): array {
		if ( ! self::host_ok( $host ) ) {
			return array(
				'ok'     => false,
				'reason' => 'The home URL has no host name to check.',
			);
		}
		if ( ! function_exists( 'openssl_x509_parse' ) || ! function_exists( 'stream_socket_client' ) ) {
			return array(
				'ok'     => false,
				'reason' => 'This server\'s PHP has no OpenSSL extension.',
			);
		}
		$verify_error = '';
		$cert         = self::peer_cert( $host, $port, true, $verify_error );
		$trusted      = null !== $cert;
		if ( null === $cert ) {
			$err  = '';
			$cert = self::peer_cert( $host, $port, false, $err );
			if ( null === $cert ) {
				return array(
					'ok'     => false,
					'port'   => $port,
					'reason' => 'No TLS connection to ' . $host . ':' . $port . ' from the server' . ( '' !== $err ? ': ' . $err : '.' ),
				);
			}
		}
		$x = openssl_x509_parse( $cert );
		if ( ! is_array( $x ) || empty( $x['validTo_time_t'] ) ) {
			return array(
				'ok'     => false,
				'port'   => $port,
				'reason' => 'The certificate could not be read.',
			);
		}
		$names = array();
		if ( ! empty( $x['subject']['CN'] ) ) {
			$names[] = strtolower( (string) ( is_array( $x['subject']['CN'] ) ? reset( $x['subject']['CN'] ) : $x['subject']['CN'] ) );
		}
		foreach ( explode( ',', (string) ( $x['extensions']['subjectAltName'] ?? '' ) ) as $san ) {
			$san = trim( $san );
			if ( 0 === stripos( $san, 'DNS:' ) ) {
				$names[] = strtolower( trim( substr( $san, 4 ) ) );
			}
		}
		$names  = array_values( array_unique( array_filter( $names ) ) );
		$covers = false;
		foreach ( $names as $n ) {
			if ( $n === $host || ( 0 === strpos( $n, '*.' ) && substr_count( $host, '.' ) === substr_count( $n, '.' ) && substr( $host, strpos( $host, '.' ) ) === substr( $n, 1 ) ) ) {
				$covers = true;
				break;
			}
		}
		$to     = (int) $x['validTo_time_t'];
		$issuer = $x['issuer']['O'] ?? ( $x['issuer']['CN'] ?? '' );
		$issuer = is_array( $issuer ) ? (string) reset( $issuer ) : (string) $issuer;
		$out    = array(
			'ok'          => true,
			'port'        => $port,
			'valid_from'  => gmdate( 'c', (int) ( $x['validFrom_time_t'] ?? 0 ) ),
			'valid_to'    => gmdate( 'c', $to ),
			'days_left'   => (int) floor( ( $to - time() ) / DAY_IN_SECONDS ),
			'issuer'      => self::clip( $issuer, 120 ),
			'names'       => array_slice( array_map( array( __CLASS__, 'clip_name' ), $names ), 0, 20 ),
			'covers_host' => $covers,
			'trusted'     => $trusted,
		);
		if ( ! $trusted ) {
			$out['verify_error'] = self::clip( $verify_error, 200 );
		}
		return $out;
	}

	/**
	 * The peer certificate of one TLS connection, or null.
	 *
	 * @param string $error Set to the connection error, if any.
	 * @return resource|\OpenSSLCertificate|null
	 */
	private static function peer_cert( string $host, int $port, bool $verify, string &$error ) {
		$ssl = array(
			'capture_peer_cert' => true,
			'verify_peer'       => $verify,
			'verify_peer_name'  => $verify,
			'allow_self_signed' => ! $verify,
			'peer_name'         => $host,
			'SNI_enabled'       => true,
		);
		$ca  = ABSPATH . 'wp-includes/certificates/ca-bundle.crt';
		if ( $verify && is_readable( $ca ) ) {
			$ssl['cafile'] = $ca;
		}
		$ctx   = stream_context_create( array( 'ssl' => $ssl ) );
		$errno = 0;
		$errs  = '';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the error is returned, not printed.
		$fp = @stream_socket_client( 'ssl://' . $host . ':' . $port, $errno, $errs, 8, STREAM_CLIENT_CONNECT, $ctx );
		if ( ! $fp ) {
			$last  = error_get_last();
			$error = '' !== $errs ? $errs : (string) ( $last['message'] ?? '' );
			$error = preg_replace( '/^stream_socket_client\(\):\s*/', '', $error );
			return null;
		}
		$params = stream_context_get_params( $fp );
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$cert = $params['options']['ssl']['peer_certificate'] ?? null;
		return $cert ? $cert : null;
	}

	/**
	 * The registrable domain of a host: its last two labels, or three under
	 * a second-level suffix of a country code (example.com.gr, example.co.uk).
	 * Filter sbr_expiry_domain to name another.
	 */
	public static function registrable( string $host ): string {
		$d = '';
		if ( self::host_ok( $host ) && ! filter_var( $host, FILTER_VALIDATE_IP ) && false !== strpos( $host, '.' ) ) {
			$labels = explode( '.', $host );
			$n      = count( $labels );
			$take   = 2;
			if ( $n >= 3 && 2 === strlen( $labels[ $n - 1 ] ) && in_array( $labels[ $n - 2 ], array( 'com', 'net', 'org', 'gov', 'edu', 'co', 'ac', 'or', 'ne', 'go', 'mil', 'nom', 'gen', 'ltd', 'plc', 'me' ), true ) ) {
				$take = 3;
			}
			$d = implode( '.', array_slice( $labels, -$take ) );
		}
		$d = strtolower( (string) apply_filters( 'sbr_expiry_domain', $d, $host ) );
		return self::host_ok( $d ) && false !== strpos( $d, '.' ) ? $d : '';
	}

	/** @return array<string,mixed> */
	public static function domain( string $host, bool $fresh ): array {
		$domain = self::registrable( $host );
		if ( '' === $domain ) {
			return array(
				'ok'     => false,
				'reason' => 'No registered domain in the home URL (an IP address or a local name).',
			);
		}
		$key = self::T_RDAP . md5( $domain );
		if ( ! $fresh ) {
			$kept = get_transient( $key );
			if ( is_array( $kept ) && isset( $kept['ok'] ) ) {
				$kept['cached'] = true;
				return $kept;
			}
		}
		$out = self::rdap( $domain );
		// Keep answers and "no service" for 12 hours; a failed request only 1 hour.
		set_transient( $key, $out, ! empty( $out['ok'] ) || ! empty( $out['no_service'] ) ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		$out['cached'] = false;
		return $out;
	}

	/** @return array<string,mixed> */
	private static function rdap( string $domain ): array {
		$tld  = substr( $domain, strrpos( $domain, '.' ) + 1 );
		$base = self::rdap_base( $tld );
		if ( is_wp_error( $base ) ) {
			return array(
				'ok'     => false,
				'domain' => $domain,
				'reason' => $base->get_error_message(),
			);
		}
		if ( '' === $base ) {
			return array(
				'ok'         => false,
				'no_service' => true,
				'domain'     => $domain,
				'reason'     => 'The registry of .' . $tld . ' has no RDAP service in the IANA list, so its registration date cannot be read here.',
			);
		}
		$r = self::get_json( rtrim( $base, '/' ) . '/domain/' . rawurlencode( $domain ), 1048576, array( 'Accept' => 'application/rdap+json, application/json' ) );
		if ( is_wp_error( $r ) ) {
			return array(
				'ok'     => false,
				'domain' => $domain,
				'server' => self::host_of( $base ),
				'reason' => $r->get_error_message(),
			);
		}
		$exp = '';
		$reg = '';
		foreach ( (array) ( $r['events'] ?? array() ) as $e ) {
			if ( ! is_array( $e ) || ! isset( $e['eventAction'], $e['eventDate'] ) ) {
				continue;
			}
			if ( 'expiration' === $e['eventAction'] ) {
				$exp = (string) $e['eventDate'];
			} elseif ( 'registration' === $e['eventAction'] ) {
				$reg = (string) $e['eventDate'];
			}
		}
		$t_exp = '' !== $exp ? strtotime( $exp ) : false;
		$t_reg = '' !== $reg ? strtotime( $reg ) : false;
		$out   = array(
			'ok'         => false !== $t_exp,
			'domain'     => $domain,
			'server'     => self::host_of( $base ),
			'expires'    => false !== $t_exp ? gmdate( 'c', $t_exp ) : null,
			'days_left'  => false !== $t_exp ? (int) floor( ( $t_exp - time() ) / DAY_IN_SECONDS ) : null,
			'registered' => false !== $t_reg ? gmdate( 'c', $t_reg ) : null,
			'registrar'  => self::registrar( (array) ( $r['entities'] ?? array() ) ),
			'status'     => array_slice( array_map( array( __CLASS__, 'clip_name' ), array_filter( (array) ( $r['status'] ?? array() ), 'is_string' ) ), 0, 10 ),
		);
		if ( false === $t_exp ) {
			$out['reason'] = 'The registry\'s answer has no expiration date.';
		}
		return $out;
	}

	/**
	 * The RDAP base URL for a top-level domain, '' when IANA lists none.
	 *
	 * @return string|WP_Error
	 */
	private static function rdap_base( string $tld ) {
		$boot = get_transient( self::T_BOOT );
		if ( ! is_array( $boot ) ) {
			$r = self::get_json( self::BOOTSTRAP, 2097152 );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$boot = array();
			foreach ( (array) ( $r['services'] ?? array() ) as $svc ) {
				if ( ! is_array( $svc ) || ! isset( $svc[0], $svc[1] ) || ! is_array( $svc[0] ) || ! is_array( $svc[1] ) ) {
					continue;
				}
				$url = '';
				foreach ( $svc[1] as $u ) {
					if ( is_string( $u ) && 0 === strpos( $u, 'https://' ) ) {
						$url = esc_url_raw( $u, array( 'https' ) );
						break;
					}
				}
				if ( '' === $url ) {
					continue;
				}
				foreach ( $svc[0] as $t ) {
					if ( is_string( $t ) && preg_match( '/^[a-z0-9-]{2,63}$/', $t ) ) {
						$boot[ $t ] = $url;
					}
				}
			}
			if ( ! $boot ) {
				return new WP_Error( 'sbr_rdap', 'The IANA RDAP list could not be read.' );
			}
			set_transient( self::T_BOOT, $boot, WEEK_IN_SECONDS );
		}
		return isset( $boot[ $tld ] ) && is_string( $boot[ $tld ] ) ? $boot[ $tld ] : '';
	}

	/**
	 * GET a JSON document from a public https address.
	 *
	 * @return array|WP_Error
	 */
	private static function get_json( string $url, int $max, array $headers = array() ) {
		if ( 0 !== strpos( $url, 'https://' ) ) {
			return new WP_Error( 'sbr_rdap', 'Only https addresses are read.' );
		}
		$res = Noxpress_Safe::public_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 3,
				'limit_response_size' => $max,
				'headers'             => $headers,
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'sbr_rdap', 'No answer from ' . self::host_of( $url ) . ': ' . self::clip( $res->get_error_message(), 160 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 404 === $code ) {
			return new WP_Error( 'sbr_rdap', self::host_of( $url ) . ' does not know this domain (404).' );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'sbr_rdap', self::host_of( $url ) . ' answered HTTP ' . $code . '.' );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'sbr_rdap', self::host_of( $url ) . ' did not answer with JSON.' );
		}
		return $data;
	}

	/** The registrar's name (fn of the vCard), or ''. No contacts. */
	private static function registrar( array $entities ): string {
		foreach ( $entities as $e ) {
			if ( ! is_array( $e ) || ! in_array( 'registrar', (array) ( $e['roles'] ?? array() ), true ) ) {
				continue;
			}
			foreach ( (array) ( $e['vcardArray'][1] ?? array() ) as $prop ) {
				if ( is_array( $prop ) && 'fn' === ( $prop[0] ?? '' ) && isset( $prop[3] ) && is_string( $prop[3] ) ) {
					return self::clip( $prop[3], 120 );
				}
			}
		}
		return '';
	}

	private static function host_of( string $url ): string {
		return (string) wp_parse_url( $url, PHP_URL_HOST );
	}

	private static function clip( string $s, int $len ): string {
		$s = trim( wp_strip_all_tags( $s ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $len ) : substr( $s, 0, $len );
	}

	/** @param mixed $s */
	private static function clip_name( $s ): string {
		return self::clip( (string) $s, 120 );
	}
}
