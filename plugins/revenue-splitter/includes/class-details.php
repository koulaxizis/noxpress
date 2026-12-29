<?php
/**
 * RS_Details — the creator's own details and payment method in the Author
 * Portal (1.31.0).
 *
 * Asked by Christos 2026-12-27 (design and his card answers:
 * notes/rs-creator-details/01-sxediasmos.md): the creator fills in or
 * changes the details of the creator form (birth date, name, address,
 * phones, occupation, ΑΦΜ, ΔΟΥ, IBAN and bank, bibliographic registries,
 * social networks; the short bio stays with «Η σελίδα σου») and picks how
 * to be paid (IBAN, IRIS or other).
 *
 *  - Each submission is a request; nothing changes until the publisher
 *    presses «Εφαρμογή» here or orOS marks the request applied. A stolen
 *    sign-in link can therefore never move a payment by itself.
 *  - Every submission e-mails the site's admin address with the names of
 *    the fields that changed, never their values. A change of the payment
 *    details also e-mails the beneficiary («if this was not you, reply»),
 *    without the number. Test mode (on until turned off) sends that e-mail
 *    to the admin address instead.
 *  - Values are sealed with AES-256-GCM (Bible §12 «Μυστικά που φυλάει ένα
 *    plugin»): the key is the constant RS_DETAILS_KEY in wp-config.php
 *    when it is defined (32 characters or more), else the wp-config salts.
 *    A database copy alone never shows a value. When the key changes, the
 *    old values cannot be read: the screen says so and orOS can send them
 *    again (POST rs/v1/details).
 *  - The portal shows the sensitive fields masked (last digits only) and
 *    leaves them empty in the form: empty = keep.
 *  - orOS pulls the requests (rs/v1/details-requests) and reads or fills
 *    the current details (rs/v1/details) with the narrow contracts key,
 *    over HTTPS only. Every read of values (screen, REST) is logged.
 *  - Site Bridge and abilities never see a value: details-status says only
 *    who has details and which payment method. The one-off import of the
 *    creator forms (1.33.0, details-import-key + details-import) takes the
 *    values sealed to a one-time public key the site made, so the call, its
 *    logs and the Site Bridge history hold only ciphertext; its answer holds
 *    field keys, never values.
 *
 * Options (autoload no): rs_details (beneficiary → sealed values),
 * rs_details_requests, rs_details_settings, rs_details_log (last 500).
 * Transients: rs_rl_d_* (rate limits).
 */

defined( 'ABSPATH' ) || exit;

final class RS_Details {

	const OPT     = 'rs_details';
	const OPT_REQ = 'rs_details_requests';
	const OPT_SET = 'rs_details_settings';
	const OPT_LOG = 'rs_details_log';
	const SLUG    = 'revenue-splitter-details';

	const LOG_MAX     = 500;
	const OPEN_MAX    = 300;
	const BEN_DAY     = 3;
	const IP_HOUR     = 10;
	const NOTE_MAX    = 1000;
	const REPLY_MAX   = 500;
	const KEEP_DAYS   = 365; // Closed requests (without values) stay a year.
	const VALUE_DAYS  = 30;  // Values of a closed request go after 30 days.
	const SHOW_DAYS   = 60;
	const API_MAX     = 200;
	const METHODS     = array( 'iban', 'iris', 'other' );
	const PAY_FIELDS  = array( 'pay_method', 'iban', 'bank', 'iban_holder', 'iris' );

	/* =====================================================================
	 * Setup
	 * =================================================================== */

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'route_portal' ), 11 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 9 );
		add_action( 'admin_init', array( __CLASS__, 'route_admin' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		add_action( RS_Emails::CRON_HOOK, array( __CLASS__, 'cleanup' ), 31 );
	}

	/**
	 * The fields of the creator form, in order. Other plugins or a site may
	 * add or drop fields with the filter rs_details_fields.
	 *
	 * group: a key of groups(). secret: shown masked, never put
	 * back in the form. check: the validator in check().
	 *
	 * @return array<string,array{label:string,group:string,max:int,secret:bool,check:string,options?:array<string,string>,help?:string}>
	 */
	public static function fields(): array {
		// 1.31.0: the fields of Γλαρόλυκοι's creator form (Chris 2026-12-27), in its order.
		$f = array(
			'birth_date' => array( 'label' => __( 'Ημερομηνία γέννησης', 'revenue-splitter' ), 'group' => 'person', 'max' => 10, 'secret' => true, 'check' => 'date', 'help' => __( 'Μορφή ΗΗ/ΜΜ/ΕΕΕΕ.', 'revenue-splitter' ) ),
			'first_name' => array( 'label' => __( 'Όνομα', 'revenue-splitter' ), 'group' => 'person', 'max' => 80, 'secret' => false, 'check' => 'text' ),
			'last_name' => array( 'label' => __( 'Επώνυμο', 'revenue-splitter' ), 'group' => 'person', 'max' => 80, 'secret' => false, 'check' => 'text' ),
			'father_name' => array( 'label' => __( 'Πατρώνυμο', 'revenue-splitter' ), 'group' => 'person', 'max' => 80, 'secret' => false, 'check' => 'text' ),
			'street' => array( 'label' => __( 'Οδός (και αριθμός)', 'revenue-splitter' ), 'group' => 'contact', 'max' => 160, 'secret' => false, 'check' => 'text' ),
			'city' => array( 'label' => __( 'Πόλη', 'revenue-splitter' ), 'group' => 'contact', 'max' => 80, 'secret' => false, 'check' => 'text' ),
			'area' => array( 'label' => __( 'Περιοχή', 'revenue-splitter' ), 'group' => 'contact', 'max' => 80, 'secret' => false, 'check' => 'text' ),
			'postcode' => array( 'label' => __( 'Τ.Κ.', 'revenue-splitter' ), 'group' => 'contact', 'max' => 10, 'secret' => false, 'check' => 'postcode' ),
			'phone_land' => array( 'label' => __( 'Σταθερό τηλέφωνο', 'revenue-splitter' ), 'group' => 'contact', 'max' => 20, 'secret' => true, 'check' => 'phone' ),
			'phone_mobile' => array( 'label' => __( 'Κινητό τηλέφωνο', 'revenue-splitter' ), 'group' => 'contact', 'max' => 20, 'secret' => true, 'check' => 'phone' ),
			'viber' => array( 'label' => __( 'Αριθμός Viber', 'revenue-splitter' ), 'group' => 'contact', 'max' => 20, 'secret' => true, 'check' => 'phone' ),
			'occupation' => array(
				'label'   => __( 'Επαγγελματική ιδιότητα', 'revenue-splitter' ),
				'group'   => 'tax',
				'max'     => 20,
				'secret'  => false,
				'check'   => 'option',
				'options' => array(
					'freelancer' => __( 'Ελεύθερος/η επαγγελματίας', 'revenue-splitter' ),
					'employee'   => __( 'Μισθωτός/ή', 'revenue-splitter' ),
					'unemployed' => __( 'Άνεργος/η', 'revenue-splitter' ),
					'retired'    => __( 'Συνταξιούχος', 'revenue-splitter' ),
					'other'      => __( 'Άλλο', 'revenue-splitter' ),
				),
			),
			'afm' => array( 'label' => __( 'ΑΦΜ', 'revenue-splitter' ), 'group' => 'tax', 'max' => 9, 'secret' => true, 'check' => 'afm' ),
			'doy' => array( 'label' => __( 'ΔΟΥ', 'revenue-splitter' ), 'group' => 'tax', 'max' => 80, 'secret' => false, 'check' => 'text' ),
			'pay_method' => array(
				'label'   => __( 'Τρόπος πληρωμής', 'revenue-splitter' ),
				'group'   => 'pay',
				'max'     => 10,
				'secret'  => false,
				'check'   => 'option',
				'options' => array(
					'iban'  => __( 'Κατάθεση σε λογαριασμό (IBAN)', 'revenue-splitter' ),
					'iris'  => __( 'IRIS', 'revenue-splitter' ),
					'other' => __( 'Άλλος τρόπος', 'revenue-splitter' ),
				),
			),
			'iban' => array( 'label' => __( 'Προτιμώμενο IBAN', 'revenue-splitter' ), 'group' => 'pay', 'max' => 42, 'secret' => true, 'check' => 'iban' ),
			'bank' => array( 'label' => __( 'Τράπεζα', 'revenue-splitter' ), 'group' => 'pay', 'max' => 80, 'secret' => false, 'check' => 'text', 'help' => __( 'Για ελληνικό IBAN συμπληρώνεται μόνη της, αν την αφήσεις κενή.', 'revenue-splitter' ) ),
			'iban_holder' => array( 'label' => __( 'Δικαιούχος του λογαριασμού (αν δεν είσαι εσύ)', 'revenue-splitter' ), 'group' => 'pay', 'max' => 120, 'secret' => false, 'check' => 'text' ),
			'iris' => array( 'label' => __( 'IRIS: κινητό ή ΑΦΜ', 'revenue-splitter' ), 'group' => 'pay', 'max' => 16, 'secret' => true, 'check' => 'iris', 'help' => __( 'Ο αριθμός κινητού (ή ο ΑΦΜ) που έχεις δηλώσει στο IRIS της τράπεζάς σου.', 'revenue-splitter' ) ),
			'pay_note' => array( 'label' => __( 'Σημείωση για την πληρωμή', 'revenue-splitter' ), 'group' => 'pay', 'max' => 300, 'secret' => false, 'check' => 'text' ),
			'reg_nlg' => array(
				'label'   => __( 'Είσαι καταχωρημένος/η στην Εθνική Βιβλιοθήκη;', 'revenue-splitter' ),
				'group'   => 'registries',
				'max'     => 10,
				'secret'  => false,
				'check'   => 'option',
				'options' => array(
					'yes'     => __( 'Ναι', 'revenue-splitter' ),
					'no'      => __( 'Όχι', 'revenue-splitter' ),
					'unknown' => __( 'Δεν γνωρίζω', 'revenue-splitter' ),
				),
			),
			'reg_biblionet' => array(
				'label'   => __( 'Είσαι καταχωρημένος/η στη Biblionet;', 'revenue-splitter' ),
				'group'   => 'registries',
				'max'     => 10,
				'secret'  => false,
				'check'   => 'option',
				'options' => array(
					'yes'     => __( 'Ναι', 'revenue-splitter' ),
					'no'      => __( 'Όχι', 'revenue-splitter' ),
					'unknown' => __( 'Δεν γνωρίζω', 'revenue-splitter' ),
				),
			),
			'reg_osdel' => array(
				'label'   => __( 'Είσαι καταχωρημένος/η στην ΟΣΔΕΛnet (Bookpoint);', 'revenue-splitter' ),
				'group'   => 'registries',
				'max'     => 10,
				'secret'  => false,
				'check'   => 'option',
				'options' => array(
					'yes'     => __( 'Ναι', 'revenue-splitter' ),
					'no'      => __( 'Όχι', 'revenue-splitter' ),
					'unknown' => __( 'Δεν γνωρίζω', 'revenue-splitter' ),
				),
			),
			'reg_goodreads' => array(
				'label'   => __( 'Είσαι καταχωρημένος/η στο Goodreads;', 'revenue-splitter' ),
				'group'   => 'registries',
				'max'     => 10,
				'secret'  => false,
				'check'   => 'option',
				'options' => array(
					'yes'     => __( 'Ναι', 'revenue-splitter' ),
					'no'      => __( 'Όχι', 'revenue-splitter' ),
					'unknown' => __( 'Δεν γνωρίζω', 'revenue-splitter' ),
				),
			),
			'facebook' => array( 'label' => __( 'Facebook', 'revenue-splitter' ), 'group' => 'online', 'max' => 200, 'secret' => false, 'check' => 'text' ),
			'instagram' => array( 'label' => __( 'Instagram', 'revenue-splitter' ), 'group' => 'online', 'max' => 200, 'secret' => false, 'check' => 'text' ),
			'tiktok' => array( 'label' => __( 'TikTok', 'revenue-splitter' ), 'group' => 'online', 'max' => 200, 'secret' => false, 'check' => 'text' ),
			'youtube' => array( 'label' => __( 'YouTube', 'revenue-splitter' ), 'group' => 'online', 'max' => 200, 'secret' => false, 'check' => 'text' ),
			'spotify' => array( 'label' => __( 'Spotify (προφίλ καλλιτέχνη)', 'revenue-splitter' ), 'group' => 'online', 'max' => 200, 'secret' => false, 'check' => 'text' ),
			'other_social' => array( 'label' => __( 'Άλλο δίκτυο', 'revenue-splitter' ), 'group' => 'online', 'max' => 200, 'secret' => false, 'check' => 'text' ),
			'website' => array( 'label' => __( 'Προσωπική ιστοσελίδα ή blog', 'revenue-splitter' ), 'group' => 'online', 'max' => 200, 'secret' => false, 'check' => 'text' ),
			// Consent of the person, never assumed (GDPR art. 7): starts empty.
			'newsletter' => array(
				'label'   => __( 'Θέλω να λαμβάνω το newsletter του εκδότη', 'revenue-splitter' ),
				'group'   => 'consent',
				'max'     => 3,
				'secret'  => false,
				'check'   => 'option',
				'options' => array(
					'yes' => __( 'Ναι', 'revenue-splitter' ),
					'no'  => __( 'Όχι', 'revenue-splitter' ),
				),
				'help'    => __( 'Προαιρετικό. Μπορείς να το αλλάξεις όποτε θέλεις.', 'revenue-splitter' ),
			),
		);
		$f = apply_filters( 'rs_details_fields', $f );
		$f = is_array( $f ) ? $f : array();
		$s = self::settings();
		if ( isset( $f['pay_method']['options'] ) ) {
			$f['pay_method']['options'] = array_intersect_key( (array) $f['pay_method']['options'], array_flip( $s['methods'] ) );
		}
		$out = array();
		foreach ( $f as $k => $d ) {
			if ( ! is_string( $k ) || ! preg_match( '/^[a-z][a-z0-9_]{0,30}$/', $k ) || ! is_array( $d ) || empty( $d['label'] ) ) {
				continue;
			}
			// Clamp without nested min()/max(): PHPStan 2.4 recursed on that
			// over the 35-shape field array.
			$len = isset( $d['max'] ) ? (int) $d['max'] : 120;
			$len = $len < 1 ? 1 : ( $len > 500 ? 500 : $len );
			$out[ $k ] = array(
				'label'  => (string) $d['label'],
				'group'  => isset( self::groups()[ (string) ( $d['group'] ?? '' ) ] ) ? (string) $d['group'] : 'person',
				'max'    => $len,
				'secret' => ! empty( $d['secret'] ),
				'check'  => (string) ( $d['check'] ?? 'text' ),
			) + array_intersect_key( $d, array_flip( array( 'options', 'help' ) ) );
		}
		return $out;
	}

	/** Longest accepted input: the field's max, at least 42 (room for spaces). */
	private static function input_len( array $d ): int {
		$m = (int) ( $d['max'] ?? 0 );
		return $m > 42 ? $m : 42;
	}

	public static function groups(): array {
		return array(
			'person'     => __( 'Στοιχεία', 'revenue-splitter' ),
			'contact'    => __( 'Διεύθυνση και τηλέφωνα', 'revenue-splitter' ),
			'tax'        => __( 'Φορολογικά', 'revenue-splitter' ),
			'pay'        => __( 'Πληρωμή', 'revenue-splitter' ),
			'registries' => __( 'Βιβλιογραφικές βάσεις', 'revenue-splitter' ),
			'online'     => __( 'Κοινωνικά δίκτυα και ιστοσελίδα', 'revenue-splitter' ),
			'consent'    => __( 'Newsletter', 'revenue-splitter' ),
		);
	}

	/** @return array{methods:string[],test:bool,test_to:string} */
	public static function settings(): array {
		$raw = get_option( self::OPT_SET, array() );
		$raw = is_array( $raw ) ? $raw : array();
		$m   = isset( $raw['methods'] ) && is_array( $raw['methods'] ) ? array_values( array_intersect( self::METHODS, $raw['methods'] ) ) : self::METHODS;
		$to  = isset( $raw['test_to'] ) && is_string( $raw['test_to'] ) && is_email( $raw['test_to'] ) ? strtolower( $raw['test_to'] ) : '';
		return array(
			'methods' => array() === $m ? self::METHODS : $m,
			// Test mode is on until the publisher turns it off.
			'test'    => ! isset( $raw['test'] ) || ! empty( $raw['test'] ),
			'test_to' => $to,
		);
	}

	/* =====================================================================
	 * Sealing (AES-256-GCM, Bible §12)
	 * =================================================================== */

	/** RS_DETAILS_KEY is defined and long enough. */
	public static function has_constant(): bool {
		return defined( 'RS_DETAILS_KEY' ) && strlen( (string) constant( 'RS_DETAILS_KEY' ) ) >= 32;
	}

	/** The four wp-config salts exist and are not the sample's placeholder. */
	public static function has_salts(): bool {
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT' ) as $c ) {
			$v = defined( $c ) ? (string) constant( $c ) : '';
			if ( strlen( $v ) < 16 || false !== stripos( $v, 'put your unique phrase here' ) ) {
				return false;
			}
		}
		return true;
	}

	public static function available(): bool {
		return ( self::has_constant() || self::has_salts() )
			&& function_exists( 'openssl_encrypt' )
			&& in_array( 'aes-256-gcm', array_map( 'strtolower', (array) openssl_get_cipher_methods() ), true );
	}

	private static function key(): string {
		if ( self::has_constant() ) {
			return hash( 'sha256', 'rs-details|const|' . (string) constant( 'RS_DETAILS_KEY' ), true );
		}
		$m = '';
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT' ) as $c ) {
			$m .= defined( $c ) ? (string) constant( $c ) : '';
		}
		return hash( 'sha256', 'rs-details|salts|' . $m, true );
	}

	/** A short fingerprint of the key in use, kept beside each sealed value. */
	public static function key_id(): string {
		return substr( hash( 'sha256', 'rs-details-id|' . self::key() ), 0, 10 );
	}

	/** @param array<string,string> $values */
	private static function seal( array $values ): string {
		if ( ! self::available() ) {
			return '';
		}
		$plain = (string) wp_json_encode( $values, JSON_UNESCAPED_UNICODE );
		$iv    = random_bytes( 12 );
		$tag   = '';
		$ct    = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		return false === $ct ? '' : 'g1.' . base64_encode( $iv . $tag . $ct );
	}

	/** @return array<string,string>|null null = other key, damaged or no OpenSSL. */
	private static function unseal( string $sealed ): ?array {
		if ( '' === $sealed ) {
			return array();
		}
		if ( 0 !== strpos( $sealed, 'g1.' ) || ! self::available() ) {
			return null;
		}
		$raw = base64_decode( substr( $sealed, 3 ), true );
		if ( false === $raw || strlen( $raw ) < 28 ) {
			return null;
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		if ( false === $plain ) {
			return null;
		}
		$v = json_decode( $plain, true );
		if ( ! is_array( $v ) ) {
			return null;
		}
		$out = array();
		foreach ( $v as $k => $x ) {
			if ( is_string( $k ) && is_scalar( $x ) ) {
				$out[ $k ] = (string) $x;
			}
		}
		return $out;
	}

	/* =====================================================================
	 * Storage
	 * =================================================================== */

	private static function read( string $opt ): array {
		$raw = get_option( $opt, array() );
		if ( is_string( $raw ) && '' !== $raw ) {
			$raw = json_decode( $raw, true );
		}
		return is_array( $raw ) ? $raw : array();
	}

	private static function write( string $opt, array $value ): void {
		update_option( $opt, $value, false );
	}

	/** @return array<string,array{c:string,k:string,at:string,by:string,pay:string}> */
	private static function all_current(): array {
		$out = array();
		foreach ( self::read( self::OPT ) as $ben => $row ) {
			if ( is_string( $ben ) && is_array( $row ) ) {
				$out[ $ben ] = array(
					'c'   => (string) ( $row['c'] ?? '' ),
					'k'   => (string) ( $row['k'] ?? '' ),
					'at'  => (string) ( $row['at'] ?? '' ),
					'by'  => (string) ( $row['by'] ?? '' ),
					'pay' => (string) ( $row['pay'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * The current values of a beneficiary. null = stored but cannot be read
	 * (the key changed).
	 *
	 * @return array<string,string>|null
	 */
	public static function current( string $ben ): ?array {
		$all = self::all_current();
		if ( ! isset( $all[ $ben ] ) ) {
			return array();
		}
		return self::unseal( $all[ $ben ]['c'] );
	}

	/** Meta of the current details without values. */
	public static function meta( string $ben ): array {
		$all = self::all_current();
		return $all[ $ben ] ?? array(
			'c'   => '',
			'k'   => '',
			'at'  => '',
			'by'  => '',
			'pay' => '',
		);
	}

	/**
	 * Saves the full set of values (empty values are dropped).
	 *
	 * @param array<string,string> $values
	 */
	private static function put_current( string $ben, array $values, string $by ): bool {
		$values = array_filter(
			$values,
			static function ( $v ) {
				return '' !== (string) $v;
			}
		);
		$all = self::all_current();
		if ( array() === $values ) {
			unset( $all[ $ben ] );
			self::write( self::OPT, $all );
			return true;
		}
		$c = self::seal( $values );
		if ( '' === $c ) {
			return false;
		}
		$all[ $ben ] = array(
			'c'   => $c,
			'k'   => self::key_id(),
			'at'  => gmdate( 'c' ),
			'by'  => $by,
			'pay' => (string) ( $values['pay_method'] ?? '' ),
		);
		self::write( self::OPT, $all );
		return true;
	}

	/** @return array[] newest first */
	public static function requests( string $state = 'all', string $ben = '' ): array {
		$out = array();
		foreach ( self::read( self::OPT_REQ ) as $r ) {
			if ( ! is_array( $r ) || empty( $r['id'] ) || empty( $r['ben'] ) ) {
				continue;
			}
			if ( ( 'all' === $state || ( $r['state'] ?? '' ) === $state ) && ( '' === $ben || $r['ben'] === $ben ) ) {
				$out[] = $r;
			}
		}
		return $out;
	}

	public static function request( string $id ): ?array {
		foreach ( self::requests() as $r ) {
			if ( (string) $r['id'] === $id ) {
				return $r;
			}
		}
		return null;
	}

	public static function open_request( string $ben ): ?array {
		foreach ( self::requests( 'new', $ben ) as $r ) {
			return $r;
		}
		return null;
	}

	public static function new_count(): int {
		return count( self::requests( 'new' ) );
	}

	private static function save_requests( array $all ): void {
		self::write( self::OPT_REQ, array_values( $all ) );
	}

	/* =====================================================================
	 * Checks
	 * =================================================================== */

	/** Greek ΑΦΜ: nine digits and the check digit. */
	public static function valid_afm( string $v ): bool {
		if ( ! preg_match( '/^\d{9}$/', $v ) || '000000000' === $v ) {
			return false;
		}
		$sum = 0;
		for ( $i = 0; $i < 8; $i++ ) {
			$sum += (int) $v[ $i ] * ( 1 << ( 8 - $i ) );
		}
		return ( $sum % 11 ) % 10 === (int) $v[8];
	}

	/** ΑΜΚΑ: eleven digits, Luhn. */
	public static function valid_amka( string $v ): bool {
		if ( ! preg_match( '/^\d{11}$/', $v ) ) {
			return false;
		}
		$sum = 0;
		for ( $i = 0; $i < 11; $i++ ) {
			$d = (int) $v[ 10 - $i ];
			if ( 1 === $i % 2 ) {
				$d *= 2;
				if ( $d > 9 ) {
					$d -= 9;
				}
			}
			$sum += $d;
		}
		return 0 === $sum % 10;
	}

	/** IBAN of any country: length 15–34 and mod 97 = 1 (ISO 13616). */
	public static function valid_iban( string $v ): bool {
		if ( ! preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $v ) ) {
			return false;
		}
		if ( 0 === strpos( $v, 'GR' ) && 27 !== strlen( $v ) ) {
			return false;
		}
		$s   = substr( $v, 4 ) . substr( $v, 0, 4 );
		$num = '';
		$len = strlen( $s );
		for ( $i = 0; $i < $len; $i++ ) {
			$c    = $s[ $i ];
			$num .= ctype_digit( $c ) ? $c : (string) ( ord( $c ) - 55 );
		}
		$rem = 0;
		$len = strlen( $num );
		for ( $i = 0; $i < $len; $i += 7 ) {
			$rem = (int) ( (string) $rem . substr( $num, $i, 7 ) ) % 97;
		}
		return 1 === $rem;
	}

	/** The bank of a Greek IBAN, by its code, or ''. */
	public static function bank_of( string $iban ): string {
		if ( 0 !== strpos( $iban, 'GR' ) || strlen( $iban ) < 7 ) {
			return '';
		}
		$banks = array(
			'011' => 'Εθνική Τράπεζα',
			'014' => 'Alpha Bank',
			'016' => 'Attica Bank',
			'017' => 'Τράπεζα Πειραιώς',
			'026' => 'Eurobank',
		);
		return $banks[ substr( $iban, 4, 3 ) ] ?? '';
	}

	/** The bank of a Greek IBAN when the bank field is empty. */
	private static function fill_bank( array $v ): array {
		if ( '' !== (string) ( $v['iban'] ?? '' ) && '' === (string) ( $v['bank'] ?? '' ) ) {
			$b = self::bank_of( (string) $v['iban'] );
			if ( '' !== $b ) {
				$v['bank'] = $b;
			}
		}
		return $v;
	}

	/**
	 * Normalises and checks one value.
	 *
	 * @return array{0:bool,1:string} [ok, normalised value]
	 */
	public static function check( string $key, string $value, array $values = array() ): array {
		$f = self::fields();
		if ( ! isset( $f[ $key ] ) ) {
			return array( false, '' );
		}
		$d = $f[ $key ];
		$v = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $value ) ) );
		if ( '' === $v ) {
			return array( true, '' );
		}
		if ( mb_strlen( $v, 'UTF-8' ) > self::input_len( $d ) ) {
			return array( false, '' );
		}
		switch ( $d['check'] ) {
			case 'afm':
				$v = preg_replace( '/\D/', '', $v );
				return array( self::valid_afm( $v ), $v );
			case 'amka':
				$v = preg_replace( '/\D/', '', $v );
				return array( self::valid_amka( $v ), $v );
			case 'iban':
				$v = strtoupper( preg_replace( '/[\s-]/', '', $v ) );
				return array( self::valid_iban( $v ), $v );
			case 'iris':
				$n = preg_replace( '/[\s\-().]/', '', $v );
				$n = preg_replace( '/^(\+30|0030)/', '', $n );
				if ( preg_match( '/^69\d{8}$/', $n ) ) {
					return array( true, $n );
				}
				return array( self::valid_afm( $n ), $n );
			case 'phone':
				$n = preg_replace( '/[\s\-().]/', '', $v );
				return array( (bool) preg_match( '/^\+?\d{7,15}$/', $n ), $n );
			case 'postcode':
				$country = mb_strtolower( (string) ( $values['country'] ?? '' ), 'UTF-8' );
				if ( '' === $country || in_array( $country, array( 'ελλάδα', 'ελλαδα', 'greece', 'gr', 'hellas' ), true ) ) {
					$n = preg_replace( '/\s/', '', $v );
					return array( (bool) preg_match( '/^\d{5}$/', $n ), $n );
				}
				return array( (bool) preg_match( '/^[A-Za-z0-9 \-]{2,10}$/', $v ), $v );
			case 'date':
				// ISO input (YYYY-MM-DD, e.g. from orOS) is stored as DD/MM/YYYY too.
				if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $iso ) ) {
					$v = $iso[3] . '/' . $iso[2] . '/' . $iso[1];
				}
				if ( ! preg_match( '/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $v, $m ) || ! checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) || (int) $m[3] < 1900 || (int) $m[3] > (int) gmdate( 'Y' ) ) {
					return array( false, '' );
				}
				return array( true, sprintf( '%02d/%02d/%04d', (int) $m[1], (int) $m[2], (int) $m[3] ) );
			case 'id':
				$n = mb_strtoupper( preg_replace( '/[\s\-]/', '', $v ), 'UTF-8' );
				return array( (bool) preg_match( '/^[\p{L}\d]{4,20}$/u', $n ), $n );
			case 'option':
				return array( isset( $d['options'][ $v ] ), $v );
			default:
				return array( mb_strlen( $v, 'UTF-8' ) <= $d['max'], $v );
		}
	}

	/** «GR16 0110 …» → «•••• 1234»; ΑΦΜ / ΑΜΚΑ keep the last 3. */
	public static function mask( string $key, string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		$f = self::fields();
		if ( empty( $f[ $key ]['secret'] ) ) {
			return $value;
		}
		if ( 'birth_date' === $key ) {
			return '••/••/' . substr( $value, -4 );
		}
		$keep = in_array( $key, array( 'afm', 'amka', 'id_number' ), true ) ? 3 : 4;
		$tail = mb_substr( $value, -$keep, null, 'UTF-8' );
		$head = 'iban' === $key ? mb_substr( $value, 0, 2, 'UTF-8' ) . '•• ' : '';
		return $head . '•••• ' . $tail;
	}

	/** One line for the payment, for the publisher: «IBAN GR•• •••• 1234 (Eurobank)». */
	public static function pay_summary( string $ben ): string {
		$v = self::current( $ben );
		if ( null === $v || empty( $v['pay_method'] ) ) {
			return '';
		}
		switch ( $v['pay_method'] ) {
			case 'iban':
				$bank = self::bank_of( (string) ( $v['iban'] ?? '' ) );
				return trim( 'IBAN ' . self::mask( 'iban', (string) ( $v['iban'] ?? '' ) ) . ( '' !== $bank ? ' (' . $bank . ')' : '' ) );
			case 'iris':
				return 'IRIS ' . self::mask( 'iris', (string) ( $v['iris'] ?? '' ) );
			default:
				return __( 'Άλλος τρόπος', 'revenue-splitter' ) . ( ! empty( $v['pay_note'] ) ? ': ' . $v['pay_note'] : '' );
		}
	}

	/* =====================================================================
	 * Requests
	 * =================================================================== */

	/** Rate limits; true = allowed (and counted). */
	private static function take_slot( string $ben, string $ip ): bool {
		$k_ben = 'rs_rl_d_b_' . md5( $ben );
		$k_ip  = 'rs_rl_d_i_' . substr( hash( 'sha256', wp_salt( 'nonce' ) . '|' . $ip ), 0, 32 );
		$n_ben = (int) get_transient( $k_ben );
		$n_ip  = (int) get_transient( $k_ip );
		if ( $n_ben >= self::BEN_DAY || $n_ip >= self::IP_HOUR ) {
			return false;
		}
		set_transient( $k_ben, $n_ben + 1, DAY_IN_SECONDS );
		set_transient( $k_ip, $n_ip + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * The creator's values as they would be with the open request applied.
	 *
	 * @return array<string,string>|null
	 */
	private static function pending_values( string $ben ): ?array {
		$cur = self::current( $ben );
		if ( null === $cur ) {
			return null;
		}
		$open = self::open_request( $ben );
		if ( null !== $open ) {
			$v = self::unseal( (string) ( $open['c'] ?? '' ) );
			if ( is_array( $v ) ) {
				foreach ( $v as $k => $x ) {
					$cur[ $k ] = $x;
				}
			}
		}
		return array_filter(
			$cur,
			static function ( $x ) {
				return '' !== $x;
			}
		);
	}

	/**
	 * A submission from the portal.
	 *
	 * @param array<string,string> $in Raw form values; a secret left empty = keep.
	 * @return array{code:string,field?:string} sent | empty | rl | full | off | bad (field) | key
	 */
	public static function submit( string $ben, array $in, string $note, string $ip ): array {
		if ( ! self::available() ) {
			return array( 'code' => 'off' );
		}
		$base = self::pending_values( $ben );
		if ( null === $base ) {
			return array( 'code' => 'key' );
		}
		$cur    = (array) self::current( $ben );
		$fields = self::fields();
		$next   = $base;
		foreach ( $fields as $k => $d ) {
			if ( ! array_key_exists( $k, $in ) ) {
				continue;
			}
			$raw = (string) $in[ $k ];
			if ( $d['secret'] && '' === trim( $raw ) ) {
				continue; // Empty secret = keep.
			}
			$next[ $k ] = $raw;
		}
		$clear = isset( $in['_clear'] ) ? array_intersect( (array) $in['_clear'], array_keys( $fields ) ) : array();
		foreach ( $clear as $k ) {
			$next[ $k ] = '';
		}
		$ok = array();
		foreach ( $next as $k => $v ) {
			if ( ! isset( $fields[ $k ] ) ) {
				continue;
			}
			list( $good, $norm ) = self::check( $k, (string) $v, $next );
			if ( ! $good ) {
				return array(
					'code'  => 'bad',
					'field' => $k,
				);
			}
			$ok[ $k ] = $norm;
		}
		$ok = self::fill_bank( $ok );
		// The request keeps only what differs from the current details.
		$diff = array();
		foreach ( $ok as $k => $v ) {
			if ( (string) ( $cur[ $k ] ?? '' ) !== $v ) {
				$diff[ $k ] = $v;
			}
		}
		foreach ( $cur as $k => $v ) {
			if ( ! isset( $ok[ $k ] ) && isset( $fields[ $k ] ) ) {
				$diff[ $k ] = '';
			}
		}
		$note = self::cut( trim( $note ), self::NOTE_MAX );
		if ( array() === $diff && '' === $note ) {
			return array( 'code' => 'empty' );
		}
		if ( count( self::requests( 'new' ) ) >= self::OPEN_MAX ) {
			return array( 'code' => 'full' );
		}
		if ( ! self::take_slot( $ben, $ip ) ) {
			return array( 'code' => 'rl' );
		}
		$sealed = self::seal( $diff );
		if ( '' === $sealed ) {
			return array( 'code' => 'off' );
		}
		$pay = array() !== array_intersect( array_keys( $diff ), self::PAY_FIELDS );
		$req = array(
			'id'      => 'd' . strtolower( wp_generate_password( 15, false, false ) ),
			'ben'     => $ben,
			'at'      => gmdate( 'c' ),
			'state'   => 'new',
			'changed' => array_keys( $diff ),
			'pay'     => $pay,
			'note'    => $note,
			'c'       => $sealed,
			'k'       => self::key_id(),
		);
		// A new request replaces the open one (it already holds its values).
		$all = array( $req );
		foreach ( self::requests() as $r ) {
			if ( ! ( $r['ben'] === $ben && 'new' === $r['state'] ) ) {
				$all[] = $r;
			}
		}
		self::save_requests( $all );
		self::notify_admin( $req );
		if ( $pay ) {
			self::notify_beneficiary( $ben );
		}
		return array( 'code' => 'sent' );
	}

	/**
	 * Applies or declines an open request; also «oros» = taken by orOS.
	 *
	 * @return string ok | unknown | closed | key | off
	 */
	public static function close( string $id, string $state, string $reply, string $by ): string {
		$all = self::requests();
		foreach ( $all as $i => $r ) {
			if ( (string) $r['id'] !== $id ) {
				continue;
			}
			if ( 'new' !== $r['state'] ) {
				return 'closed';
			}
			if ( 'oros' === $state ) {
				if ( empty( $r['oros_at'] ) ) {
					$all[ $i ]['oros_at'] = gmdate( 'c' );
					self::save_requests( $all );
				}
				return 'ok';
			}
			if ( 'applied' === $state ) {
				$vals = self::unseal( (string) ( $r['c'] ?? '' ) );
				$cur  = self::current( (string) $r['ben'] );
				if ( null === $vals || null === $cur ) {
					return 'key';
				}
				foreach ( $vals as $k => $v ) {
					$cur[ $k ] = $v;
				}
				if ( ! self::put_current( (string) $r['ben'], $cur, $by ) ) {
					return 'off';
				}
			}
			$all[ $i ]['state']     = 'applied' === $state ? 'applied' : 'declined';
			$all[ $i ]['closed_at'] = gmdate( 'c' );
			$all[ $i ]['closed_by'] = $by;
			$all[ $i ]['reply']     = self::cut( sanitize_textarea_field( $reply ), self::REPLY_MAX );
			self::save_requests( $all );
			self::log( 'applied' === $state ? 'apply' : 'decline', (string) $r['ben'], $by );
			return 'ok';
		}
		return 'unknown';
	}

	/**
	 * Values for one beneficiary set by the publisher or orOS (no request).
	 *
	 * @param array<string,mixed> $in Raw values (the REST body may hold anything).
	 * @return array{set:string[],skipped:string[],errors:array<string,string>,ok:bool}
	 */
	public static function set_values( string $ben, array $in, bool $overwrite, string $by, bool $dry = false ): array {
		$res    = array(
			'set'     => array(),
			'skipped' => array(),
			'errors'  => array(),
			'ok'      => false,
		);
		$cur    = self::current( $ben );
		$fields = self::fields();
		if ( null === $cur && ! $overwrite ) {
			$res['errors']['_'] = 'key';
			return $res;
		}
		$cur  = (array) $cur;
		$next = $cur;
		foreach ( $in as $k => $v ) {
			$k = (string) $k;
			if ( ! isset( $fields[ $k ] ) || ! is_scalar( $v ) ) {
				$res['errors'][ $k ] = 'unknown';
				continue;
			}
			if ( ! $overwrite && '' !== (string) ( $cur[ $k ] ?? '' ) ) {
				$res['skipped'][] = $k;
				continue;
			}
			$next[ $k ] = (string) $v;
		}
		foreach ( $next as $k => $v ) {
			if ( ! isset( $fields[ $k ] ) ) {
				unset( $next[ $k ] );
				continue;
			}
			list( $good, $norm ) = self::check( $k, (string) $v, $next );
			if ( ! $good ) {
				$res['errors'][ $k ] = 'bad';
				continue;
			}
			$next[ $k ] = $norm;
			if ( (string) ( $cur[ $k ] ?? '' ) !== $norm ) {
				$res['set'][] = $k;
			}
		}
		if ( array() !== $res['errors'] ) {
			$res['set'] = array();
			return $res;
		}
		$filled = self::fill_bank( $next );
		if ( ( $filled['bank'] ?? '' ) !== ( $next['bank'] ?? '' ) ) {
			$next          = $filled;
			$res['set'][]  = 'bank';
		}
		$res['ok'] = true;
		if ( ! $dry && array() !== $res['set'] ) {
			$res['ok'] = self::put_current( $ben, $next, $by );
			if ( $res['ok'] ) {
				self::log( 'set', $ben, $by );
			}
		}
		return $res;
	}

	private static function cut( string $v, int $max ): string {
		return mb_substr( $v, 0, $max, 'UTF-8' );
	}

	/** Labels of field keys. */
	public static function labels( array $keys ): array {
		$f   = self::fields();
		$out = array();
		foreach ( $keys as $k ) {
			$out[] = isset( $f[ $k ] ) ? $f[ $k ]['label'] : (string) $k;
		}
		return $out;
	}

	/* =====================================================================
	 * E-mails (never a value)
	 * =================================================================== */

	private static function notify_admin( array $req ): void {
		$to = (string) get_option( 'admin_email', '' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: site name, 2: beneficiary */
		$subject = sprintf( __( '[%1$s] Στοιχεία δημιουργού από %2$s', 'revenue-splitter' ), $site, (string) $req['ben'] );
		$what    = array() === $req['changed'] ? __( '(μόνο σημείωμα)', 'revenue-splitter' ) : implode( ', ', self::labels( (array) $req['changed'] ) );
		$body    = sprintf(
			/* translators: 1: beneficiary, 2: list of fields */
			__( 'Ο δημιουργός %1$s έστειλε από το Author Portal αλλαγή στα στοιχεία του: %2$s.', 'revenue-splitter' ),
			(string) $req['ben'],
			$what
		) . "\n";
		if ( ! empty( $req['pay'] ) ) {
			$body .= __( 'Αλλάζουν τα στοιχεία πληρωμής: έλεγξέ τα πριν από την επόμενη πληρωμή.', 'revenue-splitter' ) . "\n";
		}
		$body .= __( 'Τα νέα στοιχεία ισχύουν μόνο αφού πατήσεις «Εφαρμογή». Οι τιμές δεν μπαίνουν σε email.', 'revenue-splitter' ) . "\n\n"
			. admin_url( 'admin.php?page=' . self::SLUG ) . "\n";
		wp_mail( $to, $subject, $body );
	}

	/** «Your payment details were changed», to the beneficiary, without the number. */
	private static function notify_beneficiary( string $ben ): void {
		$s     = self::settings();
		$email = RS_Emails::get_email( $ben );
		if ( ! is_email( $email ) ) {
			return;
		}
		$to = $email;
		if ( $s['test'] ) {
			$to = '' !== $s['test_to'] ? $s['test_to'] : (string) get_option( 'admin_email', '' );
			if ( ! is_email( $to ) ) {
				return;
			}
		}
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Αλλαγή στα στοιχεία πληρωμής σου', 'revenue-splitter' ), $site );
		$inner   = '<p style="margin:0 0 12px;">' . esc_html(
			sprintf(
				/* translators: %s: beneficiary */
				__( 'Γεια σου %s,', 'revenue-splitter' ),
				$ben
			)
		) . '</p>'
			. '<p style="margin:0 0 12px;">' . esc_html__( 'Από το Author Portal ζητήθηκε αλλαγή στα στοιχεία πληρωμής σου. Θα ισχύσει αφού την ελέγξει ο εκδότης.', 'revenue-splitter' ) . '</p>'
			. '<p style="margin:0 0 12px;">' . esc_html__( 'Αν δεν το ζήτησες εσύ, απάντησε σε αυτό το email ή επικοινώνησε με τον εκδότη το συντομότερο.', 'revenue-splitter' ) . '</p>';
		if ( $s['test'] ) {
			$subject = '[ΔΟΚΙΜΗ για ' . $ben . '] ' . $subject;
			$inner   = '<p style="margin:0 0 12px;padding:8px 10px;background:#3a2a00;color:#ffd27a;border-radius:4px;">' . esc_html(
				sprintf(
					/* translators: %s: beneficiary */
					__( 'Λειτουργία δοκιμής: αυτό το email θα πήγαινε στον δικαιούχο %s. Ο δικαιούχος δεν το έλαβε.', 'revenue-splitter' ),
					$ben
				)
			) . '</p>' . $inner;
		}
		$admin   = (string) get_option( 'admin_email', '' );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( $admin ) ) {
			$headers[] = 'Reply-To: ' . $admin;
		}
		wp_mail( $to, $subject, RS_Emails::wrap( $inner ), $headers );
	}

	/* =====================================================================
	 * Access log (who read or changed values; never the values)
	 * =================================================================== */

	public static function log( string $act, string $ben, string $by ): void {
		$log = self::read( self::OPT_LOG );
		array_unshift(
			$log,
			array(
				'at'  => gmdate( 'c' ),
				'act' => $act,
				'ben' => $ben,
				'by'  => $by,
			)
		);
		self::write( self::OPT_LOG, array_slice( $log, 0, self::LOG_MAX ) );
	}

	private static function who(): string {
		$u = wp_get_current_user();
		return $u->exists() ? 'user:' . (string) $u->user_login : 'oros';
	}

	/** Daily: values of closed requests after 30 days, closed requests after a year. */
	public static function cleanup(): void {
		$all     = self::requests();
		$keep    = array();
		$changed = false;
		$now     = time();
		foreach ( $all as $r ) {
			if ( 'new' !== $r['state'] ) {
				$age = $now - (int) strtotime( (string) ( $r['closed_at'] ?? '' ) );
				if ( $age > self::KEEP_DAYS * DAY_IN_SECONDS ) {
					$changed = true;
					continue;
				}
				if ( $age > self::VALUE_DAYS * DAY_IN_SECONDS && '' !== (string) ( $r['c'] ?? '' ) ) {
					$r['c']  = '';
					$changed = true;
				}
			}
			$keep[] = $r;
		}
		if ( $changed ) {
			self::save_requests( $keep );
		}
	}

	/* =====================================================================
	 * Portal
	 * =================================================================== */

	public static function route_portal(): void {
		if ( is_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked right below.
		if ( ! isset( $_POST['rs_dt_act'] ) || 'save' !== sanitize_key( wp_unslash( $_POST['rs_dt_act'] ) ) ) {
			return;
		}
		if ( ! isset( $_POST['rs_dt_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rs_dt_nonce'] ) ), 'rs_dt_save' ) ) {
			return;
		}
		$back = RS_Portal::portal_url();
		$who  = RS_Portal::current();
		if ( null === $who || ! RS_Portal::same_origin_post() ) {
			wp_safe_redirect( $back );
			exit;
		}
		$in = array();
		if ( isset( $_POST['rs_dt'] ) && is_array( $_POST['rs_dt'] ) ) {
			foreach ( wp_unslash( $_POST['rs_dt'] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value sanitized below and checked in submit().
				if ( is_string( $k ) && is_string( $v ) ) {
					$in[ sanitize_key( $k ) ] = sanitize_text_field( $v );
				}
			}
		}
		if ( isset( $_POST['rs_dt_clear'] ) && is_array( $_POST['rs_dt_clear'] ) ) {
			$in['_clear'] = array_map( 'sanitize_key', wp_unslash( $_POST['rs_dt_clear'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitize_key.
		}
		$note = isset( $_POST['rs_dt_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rs_dt_note'] ) ) : '';
		$res  = self::submit( $who, $in, $note, RS_Portal::client_ip() );
		$args = array( 'rs_dt_msg' => $res['code'] );
		if ( isset( $res['field'] ) ) {
			$args['rs_dt_f'] = $res['field'];
		}
		wp_safe_redirect( add_query_arg( $args, $back ) . '#rs-details' );
		exit;
	}

	private static function dmy( string $iso ): string {
		$t = strtotime( $iso );
		return $t ? wp_date( 'd/m/Y', $t ) : '';
	}

	/** «Τα στοιχεία σου» in the portal. */
	public static function render_portal( string $who ): void {
		$fields = self::fields();
		$groups = self::groups();
		$cur    = self::current( $who );
		$open   = self::open_request( $who );
		$pend   = null !== $open ? self::unseal( (string) ( $open['c'] ?? '' ) ) : array();
		$last   = null;
		foreach ( self::requests( 'all', $who ) as $r ) {
			if ( 'new' !== $r['state'] ) {
				$last = $r;
				break;
			}
		}
		if ( null !== $last && ( time() - (int) strtotime( (string) ( $last['closed_at'] ?? '' ) ) ) > self::SHOW_DAYS * DAY_IN_SECONDS ) {
			$last = null;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only message flags.
		$msg = isset( $_GET['rs_dt_msg'] ) ? sanitize_key( wp_unslash( $_GET['rs_dt_msg'] ) ) : '';
		$bad = isset( $_GET['rs_dt_f'] ) ? sanitize_key( wp_unslash( $_GET['rs_dt_f'] ) ) : '';
		// phpcs:enable
		$shown = is_array( $cur ) ? $cur : array();
		if ( is_array( $pend ) ) {
			foreach ( $pend as $k => $v ) {
				$shown[ $k ] = $v;
			}
		}
		?>
		<style>
			.rs-dt{margin:1.5em 0;padding:1em 1.2em;border:1px solid rgba(127,127,127,.35);border-radius:8px}
			.rs-dt h3{margin-top:0}
			.rs-dt dl{display:grid;grid-template-columns:minmax(8em,14em) 1fr;gap:.3em 1em;margin:.6em 0}
			.rs-dt dt{font-weight:600}
			.rs-dt dd{margin:0;overflow-wrap:anywhere}
			.rs-dt-form fieldset{border:1px solid rgba(127,127,127,.35);border-radius:6px;margin:0 0 1em;padding:.6em .9em}
			.rs-dt-form label{display:block;margin:.6em 0 .2em;font-weight:600}
			.rs-dt-form input[type=text],.rs-dt-form select,.rs-dt-form textarea{width:100%;max-width:32em;box-sizing:border-box}
			.rs-dt-form .rs-dt-help{display:block;font-size:.9em;margin:.2em 0 0}
			.rs-dt-form .rs-dt-clear{font-weight:400;display:inline-block;margin:.2em 0 0}
			.rs-dt-bad{outline:2px solid #c0392b}
			@media (max-width:600px){.rs-dt dl{grid-template-columns:1fr}.rs-dt dd{margin-bottom:.5em}}
		</style>
		<div class="rs-dt" id="rs-details">
			<h3><?php esc_html_e( 'Τα στοιχεία σου', 'revenue-splitter' ); ?></h3>
			<p class="rs-pt-note"><?php esc_html_e( 'Τα στοιχεία της φόρμας δημιουργού και ο τρόπος που θέλεις να πληρώνεσαι. Τα βλέπεις μόνο εσύ και ο εκδότης. Οι αριθμοί φαίνονται κρυμμένοι.', 'revenue-splitter' ); ?></p>

			<?php if ( 'sent' === $msg ) : ?>
				<p class="rs-pt-msg-ok"><?php esc_html_e( 'Τα στοιχεία σου στάλθηκαν στον εκδότη. Ισχύουν μόλις τα ελέγξει.', 'revenue-splitter' ); ?></p>
			<?php elseif ( 'empty' === $msg ) : ?>
				<p class="rs-pt-error"><?php esc_html_e( 'Δεν άλλαξε τίποτα.', 'revenue-splitter' ); ?></p>
			<?php elseif ( 'bad' === $msg && isset( $fields[ $bad ] ) ) : ?>
				<p class="rs-pt-error">
					<?php
					/* translators: %s: field label */
					echo esc_html( sprintf( __( 'Έλεγξε το πεδίο «%s»: η τιμή δεν είναι σωστή. Δεν στάλθηκε τίποτα.', 'revenue-splitter' ), $fields[ $bad ]['label'] ) );
					?>
				</p>
			<?php elseif ( 'rl' === $msg || 'full' === $msg ) : ?>
				<p class="rs-pt-error"><?php esc_html_e( 'Πολλά αιτήματα σε λίγο χρόνο — δοκίμασε ξανά αργότερα.', 'revenue-splitter' ); ?></p>
			<?php elseif ( 'off' === $msg || 'key' === $msg ) : ?>
				<p class="rs-pt-error"><?php esc_html_e( 'Τα στοιχεία δεν μπορούν να αποθηκευτούν αυτή τη στιγμή. Ο εκδότης θα το δει.', 'revenue-splitter' ); ?></p>
			<?php endif; ?>

			<?php if ( ! self::available() ) : ?>
				<p class="rs-pt-muted"><?php esc_html_e( 'Η συμπλήρωση στοιχείων δεν είναι διαθέσιμη ακόμη σε αυτό το site.', 'revenue-splitter' ); ?></p>
		</div>
				<?php
				return;
			endif;
			?>

			<?php if ( null === $cur ) : ?>
				<p class="rs-pt-muted"><?php esc_html_e( 'Τα αποθηκευμένα στοιχεία σου δεν διαβάζονται προσωρινά. Μπορείς να τα στείλεις ξανά.', 'revenue-splitter' ); ?></p>
			<?php elseif ( array() === $shown ) : ?>
				<p class="rs-pt-muted"><?php esc_html_e( 'Δεν έχουμε ακόμη στοιχεία σου. Συμπλήρωσέ τα παρακάτω.', 'revenue-splitter' ); ?></p>
			<?php else : ?>
				<dl>
					<?php
					foreach ( $fields as $k => $d ) :
						if ( '' === (string) ( $shown[ $k ] ?? '' ) ) {
							continue;
						}
						$v = (string) $shown[ $k ];
						$t = isset( $d['options'][ $v ] ) ? (string) $d['options'][ $v ] : self::mask( $k, $v );
						if ( 'iban' === $k && '' !== self::bank_of( $v ) ) {
							$t .= ' (' . self::bank_of( $v ) . ')';
						}
						?>
						<dt><?php echo esc_html( $d['label'] ); ?></dt>
						<dd><?php echo esc_html( $t ); ?><?php echo is_array( $pend ) && array_key_exists( $k, $pend ) ? ' <em>' . esc_html__( '(περιμένει έλεγχο)', 'revenue-splitter' ) . '</em>' : ''; ?></dd>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>

			<?php if ( null !== $open ) : ?>
				<p class="rs-pf-state rs-pf-wait">
					<?php
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'Η αλλαγή σου στάλθηκε στις %s και περιμένει τον εκδότη.', 'revenue-splitter' ), self::dmy( (string) $open['at'] ) ) );
					?>
				</p>
			<?php elseif ( null !== $last ) : ?>
				<p class="rs-pf-state <?php echo 'applied' === $last['state'] ? 'rs-pf-done' : 'rs-pf-no'; ?>">
					<?php
					if ( 'applied' === $last['state'] ) {
						/* translators: %s: date */
						echo esc_html( sprintf( __( 'Τα στοιχεία σου ενημερώθηκαν στις %s.', 'revenue-splitter' ), self::dmy( (string) $last['closed_at'] ) ) );
					} else {
						/* translators: %s: date */
						echo esc_html( sprintf( __( 'Η αλλαγή σου της %s δεν έγινε.', 'revenue-splitter' ), self::dmy( (string) $last['at'] ) ) );
					}
					?>
					<?php if ( ! empty( $last['reply'] ) ) : ?>
						<br /><em><?php echo esc_html( (string) $last['reply'] ); ?></em>
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<details class="rs-pf-ask"<?php echo ( 'bad' === $msg || array() === $shown ) ? ' open' : ''; ?>>
				<summary><?php echo null !== $open ? esc_html__( 'Νέα αλλαγή (αντικαθιστά αυτή που περιμένει)', 'revenue-splitter' ) : esc_html__( 'Αλλαγή ή συμπλήρωση', 'revenue-splitter' ); ?></summary>
				<form method="post" class="rs-dt-form" autocomplete="off">
					<?php wp_nonce_field( 'rs_dt_save', 'rs_dt_nonce' ); ?>
					<input type="hidden" name="rs_dt_act" value="save" />
					<p class="rs-pt-note"><?php esc_html_e( 'Δεν αλλάζει τίποτα αμέσως: η αλλαγή έρχεται σε εμάς και ισχύει μόλις την ελέγξουμε. Στα πεδία με κρυμμένους αριθμούς γράψε μόνο αν θέλεις να τους αλλάξεις· κενό = μένει ο τωρινός.', 'revenue-splitter' ); ?></p>
					<?php
					foreach ( $groups as $g => $g_label ) :
						$in_g = array_filter(
							$fields,
							static function ( $d ) use ( $g ) {
								return $d['group'] === $g;
							}
						);
						if ( array() === $in_g ) {
							continue;
						}
						?>
						<fieldset>
							<legend><?php echo esc_html( $g_label ); ?></legend>
							<?php
							foreach ( $in_g as $k => $d ) :
								$id  = 'rs-dt-' . $k;
								$val = (string) ( $shown[ $k ] ?? '' );
								$cls = $bad === $k ? ' class="rs-dt-bad"' : '';
								?>
								<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $d['label'] ); ?></label>
								<?php if ( isset( $d['options'] ) ) : ?>
									<select id="<?php echo esc_attr( $id ); ?>" name="rs_dt[<?php echo esc_attr( $k ); ?>]"<?php echo $cls; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup. ?>>
										<option value=""><?php esc_html_e( '—', 'revenue-splitter' ); ?></option>
										<?php foreach ( (array) $d['options'] as $ov => $ol ) : ?>
											<option value="<?php echo esc_attr( (string) $ov ); ?>"<?php selected( $val, (string) $ov ); ?>><?php echo esc_html( (string) $ol ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php elseif ( $d['secret'] ) : ?>
									<input type="text" id="<?php echo esc_attr( $id ); ?>" name="rs_dt[<?php echo esc_attr( $k ); ?>]" value="" maxlength="<?php echo esc_attr( (string) self::input_len( $d ) ); ?>" placeholder="<?php echo esc_attr( '' !== $val ? self::mask( $k, $val ) : '' ); ?>" autocomplete="off" spellcheck="false"<?php echo $cls; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup. ?> />
									<?php if ( '' !== $val ) : ?>
										<label class="rs-dt-clear"><input type="checkbox" name="rs_dt_clear[]" value="<?php echo esc_attr( $k ); ?>" /> <?php esc_html_e( 'Διαγραφή', 'revenue-splitter' ); ?></label>
									<?php endif; ?>
								<?php else : ?>
									<input type="text" id="<?php echo esc_attr( $id ); ?>" name="rs_dt[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $val ); ?>" maxlength="<?php echo esc_attr( (string) $d['max'] ); ?>"<?php echo $cls; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup. ?> />
								<?php endif; ?>
								<?php if ( ! empty( $d['help'] ) ) : ?>
									<span class="rs-dt-help rs-pt-muted"><?php echo esc_html( (string) $d['help'] ); ?></span>
								<?php endif; ?>
							<?php endforeach; ?>
						</fieldset>
					<?php endforeach; ?>
					<p class="rs-pt-note"><?php esc_html_e( 'Το βιογραφικό σημείωμα και τη φωτογραφία σου τα στέλνεις από την ενότητα «Η σελίδα σου», πιο πάνω.', 'revenue-splitter' ); ?></p>
					<label for="rs-dt-note"><?php esc_html_e( 'Σημείωμα προς τον εκδότη (προαιρετικό)', 'revenue-splitter' ); ?></label>
					<textarea id="rs-dt-note" name="rs_dt_note" rows="3" maxlength="<?php echo esc_attr( (string) self::NOTE_MAX ); ?>"></textarea>
					<p><button type="submit" class="rs-pt-btn"><?php esc_html_e( 'Αποστολή στοιχείων', 'revenue-splitter' ); ?></button></p>
				</form>
			</details>
		</div>
		<?php
	}

	/* =====================================================================
	 * Admin
	 * =================================================================== */

	public static function admin_menu(): void {
		$n     = self::new_count();
		$badge = $n > 0 ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '';
		add_submenu_page(
			RS_Admin_UI::SLUG_MENU,
			__( 'Revenue Splitter — Στοιχεία δημιουργών', 'revenue-splitter' ),
			__( 'RS Στοιχεία', 'revenue-splitter' ) . $badge,
			RS_Admin_UI::CAP,
			self::SLUG,
			array( __CLASS__, 'render_admin' )
		);
	}

	private static function admin_url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	public static function route_admin(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked right below.
		if ( ! isset( $_POST['rs_dt_admin'] ) ) {
			return;
		}
		if ( ! isset( $_POST['rs_dt_admin_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rs_dt_admin_nonce'] ) ), 'rs_dt_admin' )
			|| ! current_user_can( RS_Admin_UI::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'revenue-splitter' ) );
		}
		$act  = sanitize_key( wp_unslash( $_POST['rs_dt_admin'] ) );
		$done = 'none';
		if ( 'apply' === $act || 'decline' === $act ) {
			$id    = isset( $_POST['rs_dt_id'] ) ? sanitize_key( wp_unslash( $_POST['rs_dt_id'] ) ) : '';
			$reply = isset( $_POST['rs_dt_reply'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rs_dt_reply'] ) ) : '';
			$r     = self::close( $id, 'apply' === $act ? 'applied' : 'declined', $reply, self::who() );
			$done  = 'ok' === $r ? $act : 'err_' . $r;
		} elseif ( 'edit' === $act ) {
			$ben   = isset( $_POST['rs_dt_ben'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_dt_ben'] ) ) : '';
			$names = RS_Beneficiaries::collect_names();
			if ( in_array( $ben, $names, true ) ) {
				$in = array();
				if ( isset( $_POST['rs_dt'] ) && is_array( $_POST['rs_dt'] ) ) {
					foreach ( wp_unslash( $_POST['rs_dt'] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value sanitized below.
						if ( is_string( $k ) && is_string( $v ) ) {
							$in[ sanitize_key( $k ) ] = sanitize_text_field( $v );
						}
					}
				}
				$res  = self::set_values( $ben, $in, true, self::who() );
				$done = $res['ok'] ? 'edit' : 'err_bad_' . implode( '_', array_keys( $res['errors'] ) );
			}
		} elseif ( 'settings' === $act ) {
			$m = isset( $_POST['rs_dt_methods'] ) && is_array( $_POST['rs_dt_methods'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['rs_dt_methods'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitize_key.
			$to = isset( $_POST['rs_dt_test_to'] ) ? sanitize_email( wp_unslash( $_POST['rs_dt_test_to'] ) ) : '';
			update_option(
				self::OPT_SET,
				array(
					'methods' => array_values( array_intersect( self::METHODS, $m ) ),
					'test'    => ! empty( $_POST['rs_dt_test'] ),
					'test_to' => is_email( $to ) ? $to : '',
				),
				false
			);
			$done = 'settings';
		}
		wp_safe_redirect( self::admin_url( array( 'rs_dt_done' => $done ) ) );
		exit;
	}

	/** The admin page. Values are shown only after «Εμφάνιση», and each view is logged. */
	public static function render_admin(): void {
		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			return;
		}
		$fields = self::fields();
		$s      = self::settings();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the view links carry their own nonce, checked below.
		$done   = isset( $_GET['rs_dt_done'] ) ? sanitize_key( wp_unslash( $_GET['rs_dt_done'] ) ) : '';
		$v_req  = isset( $_GET['rs_dt_vr'] ) ? sanitize_key( wp_unslash( $_GET['rs_dt_vr'] ) ) : '';
		$v_ben  = isset( $_GET['rs_dt_vb'] ) ? sanitize_text_field( wp_unslash( $_GET['rs_dt_vb'] ) ) : '';
		$v_ok   = isset( $_GET['_rsdt'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_rsdt'] ) ), 'rs_dt_view' );
		// phpcs:enable
		$names = RS_Beneficiaries::collect_names();
		?>
		<div class="wrap rs-wrap">
			<h1><?php esc_html_e( 'Στοιχεία δημιουργών', 'revenue-splitter' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Τα στοιχεία της φόρμας δημιουργού και ο τρόπος πληρωμής κάθε δικαιούχου, όπως τα στέλνει από το Author Portal. Κάθε αλλαγή ισχύει μόνο αφού πατήσεις «Εφαρμογή». Οι τιμές φαίνονται μόνο με «Εμφάνιση» και κάθε εμφάνιση γράφεται στο ιστορικό.', 'revenue-splitter' ); ?></p>

			<?php if ( ! self::available() ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Τα στοιχεία δεν μπορούν να αποθηκευτούν: λείπει το OpenSSL (aes-256-gcm) ή τα salts του wp-config.php. Πρόσθεσε τη σταθερά RS_DETAILS_KEY (32+ χαρακτήρες) στο wp-config.php ή φτιάξε τα salts.', 'revenue-splitter' ); ?></p></div>
			<?php else : ?>
				<p class="description">
					<?php
					echo esc_html(
						self::has_constant()
							? __( 'Κλειδί κρυπτογράφησης: η σταθερά RS_DETAILS_KEY στο wp-config.php.', 'revenue-splitter' )
							: __( 'Κλειδί κρυπτογράφησης: τα salts του wp-config.php. Αν αλλάξουν, τα αποθηκευμένα στοιχεία δεν διαβάζονται πια· για να μην εξαρτώνται από τα salts, όρισε τη σταθερά RS_DETAILS_KEY (32+ χαρακτήρες) στο wp-config.php πριν από τα πρώτα στοιχεία.', 'revenue-splitter' )
					);
					?>
				</p>
			<?php endif; ?>

			<?php if ( in_array( $done, array( 'apply', 'decline', 'edit', 'settings' ), true ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Αποθηκεύτηκε.', 'revenue-splitter' ); ?></p></div>
			<?php elseif ( 0 === strpos( $done, 'err_' ) ) : ?>
				<div class="notice notice-error"><p>
					<?php
					if ( 0 === strpos( $done, 'err_bad_' ) ) {
						$bad = array_filter( explode( '_', substr( $done, 8 ) ) );
						/* translators: %s: field keys */
						echo esc_html( sprintf( __( 'Δεν αποθηκεύτηκε: λάθος τιμή στο %s.', 'revenue-splitter' ), implode( ', ', self::labels( $bad ) ) ) );
					} elseif ( 'err_key' === $done ) {
						esc_html_e( 'Δεν αποθηκεύτηκε: τα στοιχεία δεν διαβάζονται με το τωρινό κλειδί.', 'revenue-splitter' );
					} else {
						esc_html_e( 'Δεν αποθηκεύτηκε.', 'revenue-splitter' );
					}
					?>
				</p></div>
			<?php endif; ?>

			<?php
			if ( $v_ok && '' !== $v_req ) {
				self::render_view_request( $v_req );
			} elseif ( $v_ok && '' !== $v_ben && in_array( $v_ben, $names, true ) ) {
				self::render_view_ben( $v_ben );
			}
			?>

			<h2 class="rs-h2"><?php esc_html_e( 'Αλλαγές που περιμένουν', 'revenue-splitter' ); ?></h2>
			<?php $open = self::requests( 'new' ); ?>
			<?php if ( array() === $open ) : ?>
				<p><?php esc_html_e( 'Καμία αλλαγή δεν περιμένει.', 'revenue-splitter' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Πότε', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Τι αλλάζει', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'orOS', 'revenue-splitter' ); ?></th>
						<th></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $open as $r ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $r['ben'] ); ?></td>
							<td><?php echo esc_html( self::dmy( (string) $r['at'] ) ); ?></td>
							<td>
								<?php echo esc_html( implode( ', ', self::labels( (array) ( $r['changed'] ?? array() ) ) ) ); ?>
								<?php if ( ! empty( $r['pay'] ) ) : ?>
									<br /><strong><?php esc_html_e( 'Αλλάζει η πληρωμή', 'revenue-splitter' ); ?></strong>
								<?php endif; ?>
							</td>
							<td><?php echo ! empty( $r['oros_at'] ) ? esc_html( self::dmy( (string) $r['oros_at'] ) ) : '—'; ?></td>
							<td><a class="button" href="<?php echo esc_url( wp_nonce_url( self::admin_url( array( 'rs_dt_vr' => (string) $r['id'] ) ), 'rs_dt_view', '_rsdt' ) ); ?>"><?php esc_html_e( 'Εμφάνιση και έλεγχος', 'revenue-splitter' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2 class="rs-h2"><?php esc_html_e( 'Δικαιούχοι', 'revenue-splitter' ); ?></h2>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Τρόπος πληρωμής', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Ενημέρωση', 'revenue-splitter' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $names as $ben ) :
					$m  = self::meta( $ben );
					$po = isset( $fields['pay_method']['options'][ $m['pay'] ] ) ? (string) $fields['pay_method']['options'][ $m['pay'] ] : ( '' !== $m['pay'] ? $m['pay'] : '—' );
					?>
					<tr>
						<td><?php echo esc_html( $ben ); ?></td>
						<td><?php echo '' === $m['c'] ? esc_html__( 'Χωρίς στοιχεία', 'revenue-splitter' ) : esc_html( $po ); ?><?php echo ( '' !== $m['k'] && self::available() && self::key_id() !== $m['k'] ) ? ' <strong>' . esc_html__( '(άλλο κλειδί)', 'revenue-splitter' ) . '</strong>' : ''; ?></td>
						<td><?php echo '' !== $m['at'] ? esc_html( self::dmy( $m['at'] ) ) : '—'; ?></td>
						<td><a class="button" href="<?php echo esc_url( wp_nonce_url( self::admin_url( array( 'rs_dt_vb' => $ben ) ), 'rs_dt_view', '_rsdt' ) ); ?>"><?php esc_html_e( 'Εμφάνιση ή αλλαγή', 'revenue-splitter' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2 class="rs-h2"><?php esc_html_e( 'Ρυθμίσεις', 'revenue-splitter' ); ?></h2>
			<form method="post">
				<?php wp_nonce_field( 'rs_dt_admin', 'rs_dt_admin_nonce' ); ?>
				<input type="hidden" name="rs_dt_admin" value="settings" />
				<p><strong><?php esc_html_e( 'Τρόποι πληρωμής που φαίνονται στο portal', 'revenue-splitter' ); ?></strong><br />
				<?php
				$all_opts = array(
					'iban'  => __( 'Κατάθεση σε λογαριασμό (IBAN)', 'revenue-splitter' ),
					'iris'  => __( 'IRIS', 'revenue-splitter' ),
					'other' => __( 'Άλλος τρόπος', 'revenue-splitter' ),
				);
				foreach ( $all_opts as $mk => $ml ) :
					?>
					<label><input type="checkbox" name="rs_dt_methods[]" value="<?php echo esc_attr( $mk ); ?>"<?php checked( in_array( $mk, $s['methods'], true ) ); ?> /> <?php echo esc_html( $ml ); ?></label><br />
				<?php endforeach; ?>
				</p>
				<p><label><input type="checkbox" name="rs_dt_test" value="1"<?php checked( $s['test'] ); ?> /> <?php esc_html_e( 'Λειτουργία δοκιμής: το email «Αλλαγή στα στοιχεία πληρωμής σου» πηγαίνει μόνο στη διεύθυνση δοκιμής, όχι στον δικαιούχο', 'revenue-splitter' ); ?></label></p>
				<p><label><?php esc_html_e( 'Διεύθυνση δοκιμής (κενό = το email διαχειριστή του site)', 'revenue-splitter' ); ?><br />
					<input type="email" name="rs_dt_test_to" value="<?php echo esc_attr( $s['test_to'] ); ?>" class="regular-text" /></label></p>
				<?php submit_button( __( 'Αποθήκευση', 'revenue-splitter' ) ); ?>
			</form>

			<h2 class="rs-h2"><?php esc_html_e( 'Ιστορικό πρόσβασης', 'revenue-splitter' ); ?></h2>
			<?php $log = array_slice( self::read( self::OPT_LOG ), 0, 50 ); ?>
			<?php if ( array() === $log ) : ?>
				<p><?php esc_html_e( 'Κανείς δεν έχει δει ή αλλάξει στοιχεία ακόμη.', 'revenue-splitter' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Πότε', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Ποιος', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Τι', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $log as $l ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'd/m/Y H:i', (int) strtotime( (string) ( $l['at'] ?? '' ) ) ) ); ?></td>
							<td><?php echo esc_html( (string) ( $l['by'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( self::act_label( (string) ( $l['act'] ?? '' ) ) ); ?></td>
							<td><?php echo esc_html( (string) ( $l['ben'] ?? '' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function act_label( string $a ): string {
		$m = array(
			'view'    => __( 'εμφάνιση', 'revenue-splitter' ),
			'apply'   => __( 'εφαρμογή', 'revenue-splitter' ),
			'decline' => __( 'απόρριψη', 'revenue-splitter' ),
			'set'     => __( 'αλλαγή', 'revenue-splitter' ),
			'api_get' => __( 'ανάγνωση από orOS', 'revenue-splitter' ),
		);
		return $m[ $a ] ?? $a;
	}

	/** A value as text for the publisher (option label, IBAN with bank). */
	private static function show( string $k, string $v ): string {
		$f = self::fields();
		if ( isset( $f[ $k ]['options'][ $v ] ) ) {
			return (string) $f[ $k ]['options'][ $v ];
		}
		if ( 'iban' === $k ) {
			$b = self::bank_of( $v );
			return trim( chunk_split( $v, 4, ' ' ) ) . ( '' !== $b ? ' (' . $b . ')' : '' );
		}
		return $v;
	}

	private static function render_view_request( string $id ): void {
		$r = self::request( $id );
		if ( null === $r ) {
			return;
		}
		$vals = self::unseal( (string) ( $r['c'] ?? '' ) );
		$cur  = self::current( (string) $r['ben'] );
		self::log( 'view', (string) $r['ben'], self::who() );
		?>
		<div class="card" style="max-width:900px">
			<h2>
				<?php
				/* translators: 1: beneficiary, 2: date */
				echo esc_html( sprintf( __( 'Αλλαγή από %1$s, %2$s', 'revenue-splitter' ), (string) $r['ben'], self::dmy( (string) $r['at'] ) ) );
				?>
			</h2>
			<?php if ( null === $vals || null === $cur ) : ?>
				<p><?php esc_html_e( 'Οι τιμές δεν διαβάζονται με το τωρινό κλειδί.', 'revenue-splitter' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Πεδίο', 'revenue-splitter' ); ?></th><th><?php esc_html_e( 'Τώρα', 'revenue-splitter' ); ?></th><th><?php esc_html_e( 'Νέο', 'revenue-splitter' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $vals as $k => $v ) : ?>
						<tr>
							<td><?php echo esc_html( implode( '', self::labels( array( $k ) ) ) ); ?></td>
							<td><?php echo esc_html( self::show( $k, (string) ( $cur[ $k ] ?? '' ) ) ); ?></td>
							<td><strong><?php echo '' === $v ? esc_html__( '(διαγραφή)', 'revenue-splitter' ) : esc_html( self::show( $k, $v ) ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php if ( '' !== (string) ( $r['note'] ?? '' ) ) : ?>
				<p><strong><?php esc_html_e( 'Σημείωμα:', 'revenue-splitter' ); ?></strong> <?php echo esc_html( (string) $r['note'] ); ?></p>
			<?php endif; ?>
			<?php if ( 'new' === $r['state'] ) : ?>
				<form method="post">
					<?php wp_nonce_field( 'rs_dt_admin', 'rs_dt_admin_nonce' ); ?>
					<input type="hidden" name="rs_dt_id" value="<?php echo esc_attr( (string) $r['id'] ); ?>" />
					<p><label><?php esc_html_e( 'Απάντηση προς τον δημιουργό (προαιρετική, φαίνεται στο portal)', 'revenue-splitter' ); ?><br />
						<textarea name="rs_dt_reply" rows="2" cols="60" maxlength="<?php echo esc_attr( (string) self::REPLY_MAX ); ?>"></textarea></label></p>
					<p>
						<button type="submit" name="rs_dt_admin" value="apply" class="button button-primary"><?php esc_html_e( 'Εφαρμογή', 'revenue-splitter' ); ?></button>
						<button type="submit" name="rs_dt_admin" value="decline" class="button"><?php esc_html_e( 'Απόρριψη', 'revenue-splitter' ); ?></button>
					</p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_view_ben( string $ben ): void {
		$cur    = self::current( $ben );
		$fields = self::fields();
		self::log( 'view', $ben, self::who() );
		?>
		<div class="card" style="max-width:900px">
			<h2><?php echo esc_html( $ben ); ?></h2>
			<?php if ( null === $cur ) : ?>
				<p><?php esc_html_e( 'Τα αποθηκευμένα στοιχεία δεν διαβάζονται με το τωρινό κλειδί. Μπορείς να τα γράψεις ξανά ή να τα στείλει ξανά το orOS.', 'revenue-splitter' ); ?></p>
				<?php $cur = array(); ?>
			<?php endif; ?>
			<form method="post" autocomplete="off">
				<?php wp_nonce_field( 'rs_dt_admin', 'rs_dt_admin_nonce' ); ?>
				<input type="hidden" name="rs_dt_admin" value="edit" />
				<input type="hidden" name="rs_dt_ben" value="<?php echo esc_attr( $ben ); ?>" />
				<table class="form-table" role="presentation">
					<?php
					foreach ( $fields as $k => $d ) :
						$v = (string) ( $cur[ $k ] ?? '' );
						?>
						<tr>
							<th scope="row"><label for="rs-dta-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $d['label'] ); ?></label></th>
							<td>
								<?php if ( isset( $d['options'] ) ) : ?>
									<select id="rs-dta-<?php echo esc_attr( $k ); ?>" name="rs_dt[<?php echo esc_attr( $k ); ?>]">
										<option value="">—</option>
										<?php foreach ( (array) $d['options'] as $ov => $ol ) : ?>
											<option value="<?php echo esc_attr( (string) $ov ); ?>"<?php selected( $v, (string) $ov ); ?>><?php echo esc_html( (string) $ol ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php else : ?>
									<input type="text" class="regular-text" id="rs-dta-<?php echo esc_attr( $k ); ?>" name="rs_dt[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $v ); ?>" maxlength="<?php echo esc_attr( (string) self::input_len( $d ) ); ?>" />
									<?php if ( 'iban' === $k && '' !== self::bank_of( $v ) ) : ?>
										<span class="description"><?php echo esc_html( self::bank_of( $v ) ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<p class="description"><?php esc_html_e( 'Η αλλαγή εδώ ισχύει αμέσως, χωρίς email στον δικαιούχο.', 'revenue-splitter' ); ?></p>
				<?php submit_button( __( 'Αποθήκευση στοιχείων', 'revenue-splitter' ) ); ?>
			</form>
		</div>
		<?php
	}

	/* =====================================================================
	 * orOS routes (rs/v1, the narrow contracts key, HTTPS only)
	 * =================================================================== */

	public static function routes(): void {
		register_rest_route(
			RS_REST::NS_CT,
			'/details-requests',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'api_requests' ),
				'permission_callback' => array( __CLASS__, 'api_allowed' ),
				'args'                => array(
					'state' => array(
						'type'    => 'string',
						'enum'    => array( 'new', 'oros', 'closed', 'all' ),
						'default' => 'new',
					),
				),
			)
		);
		register_rest_route(
			RS_REST::NS_CT,
			'/details-requests/(?P<id>[a-z0-9]{1,32})',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'api_request_post' ),
				'permission_callback' => array( __CLASS__, 'api_allowed' ),
				'args'                => array(
					'state' => array(
						'type'     => 'string',
						'enum'     => array( 'oros', 'applied', 'declined' ),
						'required' => true,
					),
					'reply' => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 2000,
					),
				),
			)
		);
		register_rest_route(
			RS_REST::NS_CT,
			'/details',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'api_details_get' ),
					'permission_callback' => array( __CLASS__, 'api_allowed' ),
					'args'                => array(
						'ben'  => array(
							'type'      => 'string',
							'default'   => '',
							'maxLength' => 200,
						),
						'keys' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'api_details_post' ),
					'permission_callback' => array( __CLASS__, 'api_allowed' ),
				),
			)
		);
	}

	/** The contracts key (or a shop manager), and HTTPS. */
	public static function api_allowed( WP_REST_Request $req ) {
		if ( ! is_ssl() && ! apply_filters( 'rs_details_allow_http', false ) ) {
			return new WP_Error( 'rs_https', 'The creator details travel only over HTTPS.', array( 'status' => 403 ) );
		}
		if ( ! self::available() ) {
			return new WP_Error( 'rs_details_off', 'Creator details cannot be sealed on this site (OpenSSL aes-256-gcm or the wp-config salts are missing).', array( 'status' => 503 ) );
		}
		return RS_REST::contracts_allowed( $req );
	}

	private static function api_row( array $r ): array {
		$row = array(
			'id'      => (string) $r['id'],
			'ben'     => (string) $r['ben'],
			'at'      => (string) $r['at'],
			'state'   => 'new' === $r['state'] ? ( empty( $r['oros_at'] ) ? 'new' : 'oros' ) : (string) $r['state'],
			'changed' => array_values( (array) ( $r['changed'] ?? array() ) ),
			'payment' => ! empty( $r['pay'] ),
			'note'    => (string) ( $r['note'] ?? '' ),
		);
		$vals = self::unseal( (string) ( $r['c'] ?? '' ) );
		if ( null === $vals ) {
			$row['unreadable'] = true;
		} elseif ( '' !== (string) ( $r['c'] ?? '' ) ) {
			$row['fields'] = (object) $vals;
		}
		if ( ! empty( $r['oros_at'] ) ) {
			$row['oros_at'] = (string) $r['oros_at'];
		}
		if ( 'new' !== $r['state'] ) {
			$row['closed_at'] = (string) ( $r['closed_at'] ?? '' );
			$row['reply']     = (string) ( $r['reply'] ?? '' );
		}
		return $row;
	}

	public static function api_requests( WP_REST_Request $req ) {
		$state = (string) $req->get_param( 'state' );
		$out   = array();
		foreach ( self::requests() as $r ) {
			$open  = 'new' === $r['state'];
			$taken = ! empty( $r['oros_at'] );
			if ( ( 'new' === $state && ( ! $open || $taken ) )
				|| ( 'oros' === $state && ( ! $open || ! $taken ) )
				|| ( 'closed' === $state && $open ) ) {
				continue;
			}
			$out[] = self::api_row( $r );
			self::log( 'api_get', (string) $r['ben'], 'oros' );
		}
		return rest_ensure_response(
			array(
				'v'        => 1,
				'fields'   => self::api_fields(),
				'requests' => $out,
			)
		);
	}

	public static function api_request_post( WP_REST_Request $req ) {
		$r = self::close( (string) $req['id'], (string) $req->get_param( 'state' ), (string) $req->get_param( 'reply' ), 'oros' );
		if ( 'ok' === $r ) {
			$row = self::request( (string) $req['id'] );
			return rest_ensure_response(
				array(
					'ok'      => true,
					'request' => null !== $row ? self::api_row( $row ) : null,
				)
			);
		}
		$status = 'unknown' === $r ? 404 : 409;
		return new WP_Error( 'rs_details_' . $r, 'unknown' === $r ? 'No such request.' : ( 'closed' === $r ? 'The request is already closed.' : 'The request could not be applied (' . $r . ').' ), array( 'status' => $status ) );
	}

	/** The field list, so orOS can map them. */
	private static function api_fields(): array {
		$out = array();
		foreach ( self::fields() as $k => $d ) {
			$out[] = array(
				'key'     => $k,
				'label'   => $d['label'],
				'group'   => $d['group'],
				'secret'  => $d['secret'],
				'options' => isset( $d['options'] ) ? array_keys( (array) $d['options'] ) : null,
			);
		}
		return $out;
	}

	public static function api_details_get( WP_REST_Request $req ) {
		$one   = trim( (string) $req->get_param( 'ben' ) );
		$keys  = rest_sanitize_boolean( $req->get_param( 'keys' ) );
		$names = RS_Beneficiaries::collect_names();
		if ( '' !== $one && ! in_array( $one, $names, true ) ) {
			return new WP_Error( 'rs_details_ben', 'Unknown beneficiary.', array( 'status' => 404 ) );
		}
		$out = array();
		foreach ( '' !== $one ? array( $one ) : $names as $ben ) {
			$m = self::meta( $ben );
			if ( '' === $m['c'] ) {
				continue;
			}
			$v   = self::current( $ben );
			$row = array(
				'ben'     => $ben,
				'updated' => $m['at'],
				'by'      => $m['by'],
			);
			if ( null === $v ) {
				$row['unreadable'] = true;
			} elseif ( $keys ) {
				// keys=1: which fields are filled, never their values (not logged as a read).
				$row['filled'] = array_keys( array_filter( $v, static function ( $x ) { return '' !== (string) $x; } ) );
			} else {
				$row['fields'] = (object) $v;
			}
			$out[] = $row;
			if ( ! $keys ) {
				self::log( 'api_get', $ben, 'oros' );
			}
		}
		return rest_ensure_response(
			array(
				'v'       => 1,
				'fields'  => self::api_fields(),
				'details' => $out,
			)
		);
	}

	/**
	 * orOS fills the current details: {items:[{ben, fields:{key:value}}],
	 * overwrite (default false: only empty fields), dry_run}. All checked
	 * first; an item with a bad value changes nothing for that beneficiary.
	 */
	public static function api_details_post( WP_REST_Request $req ) {
		$body = $req->get_json_params();
		if ( ! is_array( $body ) || ! isset( $body['items'] ) || ! is_array( $body['items'] ) ) {
			return new WP_Error( 'rs_details_body', 'Send {"items":[{"ben":"…","fields":{…}}], "overwrite":false, "dry_run":false}.', array( 'status' => 400 ) );
		}
		if ( count( $body['items'] ) > self::API_MAX ) {
			return new WP_Error( 'rs_details_many', 'At most ' . self::API_MAX . ' items per call.', array( 'status' => 400 ) );
		}
		$over = ! empty( $body['overwrite'] );
		$dry  = ! empty( $body['dry_run'] );
		$out  = self::import_items( $body['items'], $over, $dry, 'oros' );
		return rest_ensure_response(
			array(
				'dry_run' => $dry,
				'items'   => $out,
			)
		);
	}

	/**
	 * Fill the details of several beneficiaries: [{ben, fields}] → per item
	 * {ben, set[], skipped[], errors{}, ok} or {ben, ok:false, error}.
	 * Keys only in the answer, never values.
	 */
	private static function import_items( array $items, bool $over, bool $dry, string $by ): array {
		$names = RS_Beneficiaries::collect_names();
		$out   = array();
		foreach ( $items as $it ) {
			$ben = is_array( $it ) && isset( $it['ben'] ) && is_string( $it['ben'] ) ? trim( $it['ben'] ) : '';
			if ( '' === $ben || ! in_array( $ben, $names, true ) ) {
				$out[] = array(
					'ben'   => $ben,
					'ok'    => false,
					'error' => 'unknown_ben',
				);
				continue;
			}
			$fields = isset( $it['fields'] ) && is_array( $it['fields'] ) ? $it['fields'] : array();
			$res    = self::set_values( $ben, $fields, $over, $by, $dry );
			$out[]  = array( 'ben' => $ben ) + $res;
		}
		return $out;
	}

	/* =====================================================================
	 * Ability (no values, ever)
	 * =================================================================== */

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			'revenue-splitter/details-status',
			array(
				'label'               => 'Revenue Splitter: who has creator details',
				'description'         => 'Per beneficiary (1.31.0): whether creator details are on file (has_details), the payment method key (iban, iris, other or ""), the number of fields filled, when they were last updated and by whom (portal request applied by a user, orOS, or the admin), whether a change waits (open_request, payment_change), and whether the values can be read with the current key. Never returns a value: names, tax numbers, IBAN and IRIS stay on the site.',
				'category'            => RS_Abilities::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'ab_status' ),
				'permission_callback' => array( 'RS_Abilities', 'allowed' ),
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

		// 1.33.0: the one-off import of the creator forms, sealed end to end.
		wp_register_ability(
			'revenue-splitter/details-import-key',
			array(
				'label'               => 'Revenue Splitter: key for a sealed details import',
				'description'         => 'Makes a one-time X25519 public key (1.33.0) for revenue-splitter/details-import and returns it as base64 with its expiry (2 hours). Seal the JSON {"items":[{"ben":"exact beneficiary name","fields":{"key":"value"}}]} (at most 200 items, field keys as in rs/v1/details) with libsodium crypto_box_seal to this key. A new call replaces the previous key. Holds no values.',
				'category'            => RS_Abilities::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'ab_import_key' ),
				'permission_callback' => array( 'RS_Abilities', 'allowed' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'show_in_rest' => false,
				),
			)
		);
		wp_register_ability(
			'revenue-splitter/details-import',
			array(
				'label'               => 'Revenue Splitter: import creator details (sealed)',
				'description'         => 'Fills empty creator-detail fields from a payload sealed to the key of revenue-splitter/details-import-key (1.33.0). Never overwrites a filled field. Every value is checked as in the portal; an item with a bad value changes nothing for that beneficiary. dry_run (default true) checks only. A real run uses the key up. Returns per beneficiary the field keys set, skipped (already filled) and in error (unknown or bad), never a value.',
				'category'            => RS_Abilities::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'sealed'  => array(
							'type'        => 'string',
							'description' => 'base64 of crypto_box_seal(JSON, public key).',
							'maxLength'   => 2000000,
						),
						'dry_run' => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
					'required'             => array( 'sealed' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'ab_import' ),
				'permission_callback' => array( 'RS_Abilities', 'allowed' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => false,
				),
			)
		);
	}

	public static function ab_status( $in = null ): array {
		unset( $in );
		$out = array();
		foreach ( RS_Beneficiaries::collect_names() as $ben ) {
			$m    = self::meta( $ben );
			$open = self::open_request( $ben );
			$v    = '' !== $m['c'] ? self::current( $ben ) : array();
			$out[] = array(
				'beneficiary'    => $ben,
				'has_details'    => '' !== $m['c'],
				'readable'       => null !== $v,
				'payment_method' => $m['pay'],
				'filled'         => is_array( $v ) ? count( $v ) : 0,
				'updated'        => $m['at'],
				'by'             => 0 === strpos( $m['by'], 'user:' ) ? 'admin' : $m['by'],
				'open_request'   => null !== $open,
				'payment_change' => null !== $open && ! empty( $open['pay'] ),
			);
		}
		return array(
			'available'     => self::available(),
			'key'           => self::has_constant() ? 'constant' : 'salts',
			'beneficiaries' => $out,
		);
	}

	const IMPORT_KEY = 'rs_details_import_key';

	/** Whether this PHP can open sealed boxes. */
	private static function can_import(): bool {
		return function_exists( 'sodium_crypto_box_keypair' ) && function_exists( 'sodium_crypto_box_seal_open' ) && self::available();
	}

	public static function ab_import_key( $in = null ) {
		unset( $in );
		if ( ! self::can_import() ) {
			return new WP_Error( 'rs_details_import_off', 'This site cannot open sealed imports (libsodium or the details key is missing).' );
		}
		$pair = sodium_crypto_box_keypair();
		$exp  = time() + 2 * HOUR_IN_SECONDS;
		// The key pair is itself sealed with the details key and lives 2 hours.
		set_transient( self::IMPORT_KEY, self::seal( array( 'pair' => base64_encode( $pair ), 'exp' => (string) $exp ) ), 2 * HOUR_IN_SECONDS );
		self::log( 'import_key', '', 'bridge' );
		return array(
			'public_key' => base64_encode( sodium_crypto_box_publickey( $pair ) ),
			'expires'    => gmdate( 'c', $exp ),
			'max_items'  => self::API_MAX,
		);
	}

	public static function ab_import( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$dry = ! array_key_exists( 'dry_run', $in ) || ! empty( $in['dry_run'] );
		if ( ! self::can_import() ) {
			return new WP_Error( 'rs_details_import_off', 'This site cannot open sealed imports (libsodium or the details key is missing).' );
		}
		$stored = get_transient( self::IMPORT_KEY );
		$kp     = is_string( $stored ) ? self::unseal( $stored ) : null;
		$pair   = is_array( $kp ) && isset( $kp['pair'], $kp['exp'] ) && (int) $kp['exp'] > time() ? base64_decode( (string) $kp['pair'], true ) : false;
		if ( ! is_string( $pair ) || SODIUM_CRYPTO_BOX_KEYPAIRBYTES !== strlen( $pair ) ) {
			return new WP_Error( 'rs_details_import_key', 'No valid import key: run revenue-splitter/details-import-key first (it lasts 2 hours).' );
		}
		$box  = base64_decode( (string) ( $in['sealed'] ?? '' ), true );
		$json = is_string( $box ) && '' !== $box ? sodium_crypto_box_seal_open( $box, $pair ) : false;
		$body = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $body ) || ! isset( $body['items'] ) || ! is_array( $body['items'] ) ) {
			return new WP_Error( 'rs_details_import_box', 'The sealed payload could not be opened with the current import key, or it is not {"items":[…]}.' );
		}
		if ( count( $body['items'] ) > self::API_MAX ) {
			return new WP_Error( 'rs_details_many', 'At most ' . self::API_MAX . ' items per call.' );
		}
		$out = self::import_items( $body['items'], false, $dry, 'import' );
		if ( ! $dry ) {
			delete_transient( self::IMPORT_KEY );
		}
		$sum = array(
			'items'   => count( $out ),
			'ok'      => 0,
			'failed'  => 0,
			'fields'  => 0,
		);
		foreach ( $out as $r ) {
			if ( ! empty( $r['ok'] ) ) {
				++$sum['ok'];
				$sum['fields'] += count( (array) ( $r['set'] ?? array() ) );
			} else {
				++$sum['failed'];
			}
		}
		return array(
			'dry_run' => $dry,
			'summary' => $sum,
			'items'   => $out,
		);
	}

	/* =====================================================================
	 * Privacy (export only; kept on erase as accounting records)
	 * =================================================================== */

	/** For the WordPress personal data export: label → value, unmasked. */
	public static function export_rows( string $ben ): array {
		$v = self::current( $ben );
		if ( ! is_array( $v ) || array() === $v ) {
			return array();
		}
		$out = array();
		foreach ( self::fields() as $k => $d ) {
			if ( isset( $v[ $k ] ) && '' !== $v[ $k ] ) {
				$out[ $d['label'] ] = self::show( $k, $v[ $k ] );
			}
		}
		self::log( 'view', $ben, 'export' );
		return $out;
	}

	/** On erase: closed requests go; the current details stay (tax law). */
	public static function erase_closed( string $ben ): int {
		$n    = 0;
		$keep = array();
		foreach ( self::requests() as $r ) {
			if ( $r['ben'] === $ben && 'new' !== $r['state'] ) {
				++$n;
				continue;
			}
			$keep[] = $r;
		}
		if ( $n > 0 ) {
			self::save_requests( $keep );
		}
		return $n;
	}
}
