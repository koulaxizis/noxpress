<?php
/**
 * SHN_Courier_Api — module «Courier (API)» (1.8.0, off by default):
 * courier vouchers straight from WooCommerce orders through the courier's
 * web service, without the Excel round trip of «Courier (Excel)». First
 * driver: AllOver «PEL» (SHN_Allover_Pel).
 *
 *  - Order screen box (classic and HPOS), for orders of the module's
 *    carrier: «Create voucher» with parcels, weight and cash on delivery
 *    for that order; then the voucher number(s), «Label A6» / «Label A4»
 *    (the courier's PDF), «Status» (tracking) and «Cancel voucher».
 *  - Bulk actions of the orders list: create vouchers (at most 50 orders)
 *    and labels (one .zip of PDFs).
 *  - Live: the voucher number goes to the order's tracking numbers (meta
 *    _shn_tracking, carrier of the module), so it reaches the customer in
 *    the «Completed order» email; optionally the order is completed.
 *    Test: the test credentials (e.g. the courier's demo user); the
 *    voucher is kept only in _shn_ca_voucher with mode test and never
 *    reaches a customer.
 *  - Abilities (WordPress 6.9+): shipping-notes/courier-api-create (write,
 *    dry_run by default), courier-api-status and courier-api-label (read).
 *    No cancel ability: a cancel cannot be undone.
 *
 * Safety (Bible §11, §12, §20):
 *  - One voucher per order: an atomic lock (add_option) around the call and
 *    the voucher meta checked after the lock. When the courier did not
 *    answer (time-out) the outcome is unknown: the order keeps the meta
 *    _shn_ca_pending and a new create needs an explicit «I checked, no
 *    voucher was made», so a slow answer never becomes two paid vouchers.
 *  - Passwords: a wp-config.php constant (SHN_CA_LIVE_PASS /
 *    SHN_CA_TEST_PASS) or the options shn_ca_secret_live / _test (autoload
 *    off, AES-256-GCM with the salts, bound to endpoint + customer code +
 *    user code; a change of any of them deletes it). A constant password
 *    goes only to the built-in endpoint or to SHN_CA_ENDPOINT. Changing the
 *    endpoint needs manage_options. Never shown, logged or exported.
 *  - Live over plain http:// needs the setting ca_http_ok («I know the
 *    connection is not encrypted»); without it live refuses to send.
 *  - Every action: manage_woocommerce and a nonce; writes only the order
 *    meta / notes above. No visitor request ever calls the courier.
 */

defined( 'ABSPATH' ) || exit;

final class SHN_Courier_Api {

	const META         = '_shn_ca_voucher';
	const META_PENDING = '_shn_ca_pending';
	const CAP          = 'manage_woocommerce';
	const NONCE_FIELD  = 'shn_ca_nonce';

	/**
	 * Box actions: admin-post.php?shn_ca_do=<name>, routed on admin_init.
	 * Not admin-post's own «action» argument: the buttons post the order
	 * form, whose field action=editpost / edit_order would win in $_REQUEST.
	 */
	const ACT_CREATE = 'create';
	const ACT_LABEL  = 'label';
	const ACT_CANCEL = 'cancel';
	const ACT_TRACK  = 'track';
	const DO_ARG     = 'shn_ca_do';

	const BULK_CREATE = 'shn_ca_create_bulk';
	const BULK_LABELS = 'shn_ca_labels_bulk';

	/** Most orders in one bulk action. */
	const MAX_BULK = 50;

	/** Seconds a lock of one order is honoured. */
	const LOCK_TTL = 120;

	/** Secret options (names contain "secret": Site Bridge shows ***). */
	const SECRET_OPT = 'shn_ca_secret_';

	/** wp-config.php constants: password per set, fixed endpoint. */
	const PASS_CONST     = array(
		'live' => 'SHN_CA_LIVE_PASS',
		'test' => 'SHN_CA_TEST_PASS',
	);
	const ENDPOINT_CONST = 'SHN_CA_ENDPOINT';

	public static function init(): void {
		if ( 'off' === SHN_Settings::get()['ca_mode'] ) {
			return;
		}
		if ( is_admin() ) {
			foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
				add_filter( 'bulk_actions-' . $screen, array( __CLASS__, 'bulk_actions' ), 31 );
				add_filter( 'handle_bulk_actions-' . $screen, array( __CLASS__, 'handle_bulk' ), 10, 3 );
			}
			add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'order_box' ), 32, 2 );
			add_action( 'admin_init', array( __CLASS__, 'route' ) );
			add_action( 'admin_init', array( __CLASS__, 'policy' ) );
		}
		add_action( 'wp_abilities_api_categories_init', array( 'SHN_Abilities', 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/** Suggested text for the privacy policy (Settings → Privacy), Bible §12 «Προσωπικά δεδομένα». */
	public static function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'Όταν το κατάστημα φτιάχνει την αποστολή μιας παραγγελίας μέσω του web service της μεταφορικής, στέλνει στη μεταφορική το όνομα, τη διεύθυνση αποστολής, τα τηλέφωνα του παραλήπτη, τον αριθμό και τη σημείωση της παραγγελίας και το ποσό της αντικαταβολής, μόνο για να γίνει η παράδοση.', 'shipping-notes' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Στην παραγγελία μένει μόνο ο αριθμός της αποστολής, όσο μένει και η παραγγελία. Η κατάσταση της αποστολής από τη μεταφορική κρατιέται προσωρινά για 30 λεπτά. Από τους επισκέπτες το plugin δεν κρατά τίποτα.', 'shipping-notes' ) . '</p>';
		wp_add_privacy_policy_content( 'Shipping Notes', wp_kses_post( $text ) );
	}

	/* =====================================================================
	 * Settings, endpoint, credentials
	 * =================================================================== */

	/** The module's carrier { id, name, url } or null. */
	public static function carrier(): ?array {
		$id = SHN_Settings::get()['ca_carrier'];
		$c  = SHN_Tracking::carriers();
		return '' !== $id && isset( $c[ $id ] ) ? $c[ $id ] : null;
	}

	/** True when the order ships with the module's carrier. */
	public static function is_ours( WC_Order $order ): bool {
		$c = self::carrier();
		return null !== $c && SHN_Tracking::order_carrier( $order ) === $c['id'];
	}

	/** True when the endpoint is fixed in wp-config.php. */
	public static function endpoint_fixed(): bool {
		return defined( self::ENDPOINT_CONST ) && is_string( constant( self::ENDPOINT_CONST ) ) && '' !== SHN_Settings::endpoint( (string) constant( self::ENDPOINT_CONST ) );
	}

	/** The endpoint in use: wp-config.php, the setting, else the driver's. */
	public static function endpoint(): string {
		if ( self::endpoint_fixed() ) {
			return SHN_Settings::endpoint( (string) constant( self::ENDPOINT_CONST ) );
		}
		$e = SHN_Settings::get()['ca_endpoint'];
		return '' !== $e ? $e : SHN_Allover_Pel::ENDPOINT;
	}

	public static function is_plain_http(): bool {
		return 0 === stripos( self::endpoint(), 'http://' );
	}

	/** Codes of a set: { pel, sub, user }. */
	public static function codes( string $set ): array {
		$s = SHN_Settings::get();
		$p = 'live' === $set ? 'ca_live_' : 'ca_test_';
		return array(
			'pel'  => $s[ $p . 'pel' ],
			'sub'  => $s[ $p . 'sub' ],
			'user' => $s[ $p . 'user' ],
		);
	}

	/** What a sealed password belongs to: endpoint + customer + user code. */
	public static function bind( string $endpoint, string $pel, string $user ): string {
		return hash( 'sha256', strtolower( $endpoint ) . '|' . $pel . '|' . $user );
	}

	public static function can_seal(): bool {
		return Noxpress_Safe::has_salts() && function_exists( 'openssl_encrypt' )
			&& in_array( 'aes-256-gcm', array_map( 'strtolower', (array) openssl_get_cipher_methods() ), true );
	}

	private static function key(): string {
		$m = '';
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT' ) as $c ) {
			$m .= defined( $c ) ? (string) constant( $c ) : '';
		}
		return hash( 'sha256', 'shipping-notes-ca|' . $m, true );
	}

	/** True when the set's password comes from wp-config.php. */
	public static function from_constant( string $set ): bool {
		$c = self::PASS_CONST[ $set ] ?? '';
		return '' !== $c && defined( $c ) && is_string( constant( $c ) ) && '' !== constant( $c );
	}

	/**
	 * Stores the password of a set, sealed and bound to the current endpoint
	 * and codes. False when sealing is not possible (no salts / OpenSSL).
	 */
	public static function put_secret( string $set, string $pass ): bool {
		if ( ! isset( self::PASS_CONST[ $set ] ) || '' === $pass || ! self::can_seal() ) {
			return false;
		}
		$c     = self::codes( $set );
		$plain = wp_json_encode(
			array(
				'v' => $pass,
				'b' => self::bind( self::endpoint(), $c['pel'], $c['user'] ),
			)
		);
		$iv    = random_bytes( 12 );
		$tag   = '';
		$ct    = openssl_encrypt( (string) $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $ct ) {
			return false;
		}
		delete_option( self::SECRET_OPT . $set );
		return add_option( self::SECRET_OPT . $set, 'g1.' . base64_encode( $iv . $tag . $ct ), '', false );
	}

	public static function delete_secret( string $set ): void {
		delete_option( self::SECRET_OPT . $set );
	}

	/**
	 * State of a set's password: 'constant' | 'stored' | 'none' |
	 * 'unreadable' (salts changed) | 'other' (stored for another endpoint
	 * or codes) | 'constant_endpoint' (constant, but the endpoint is not
	 * the built-in one nor fixed in wp-config.php).
	 */
	public static function secret_state( string $set ): string {
		return self::secret( $set )['state'];
	}

	/** { state, pass } of a set. */
	private static function secret( string $set ): array {
		if ( self::from_constant( $set ) ) {
			if ( ! self::endpoint_fixed() && self::endpoint() !== SHN_Allover_Pel::ENDPOINT ) {
				return array(
					'state' => 'constant_endpoint',
					'pass'  => '',
				);
			}
			return array(
				'state' => 'constant',
				'pass'  => (string) constant( self::PASS_CONST[ $set ] ),
			);
		}
		$sealed = get_option( self::SECRET_OPT . $set, '' );
		if ( ! is_string( $sealed ) || '' === $sealed ) {
			return array(
				'state' => 'none',
				'pass'  => '',
			);
		}
		$raw   = 0 === strpos( $sealed, 'g1.' ) && self::can_seal() ? base64_decode( substr( $sealed, 3 ), true ) : false;
		$plain = false !== $raw && strlen( $raw ) > 28
			? openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) )
			: false;
		$rec   = false !== $plain ? json_decode( $plain, true ) : null;
		if ( ! is_array( $rec ) || ! isset( $rec['v'], $rec['b'] ) || ! is_string( $rec['v'] ) || ! is_string( $rec['b'] ) ) {
			return array(
				'state' => 'unreadable',
				'pass'  => '',
			);
		}
		$c = self::codes( $set );
		if ( ! hash_equals( self::bind( self::endpoint(), $c['pel'], $c['user'] ), $rec['b'] ) ) {
			return array(
				'state' => 'other',
				'pass'  => '',
			);
		}
		return array(
			'state' => 'stored',
			'pass'  => $rec['v'],
		);
	}

	/**
	 * Everything a call of the set needs, or a WP_Error that says what is
	 * missing (never the password).
	 *
	 * @return array|WP_Error { endpoint, pel, sub, user, pass }
	 */
	public static function auth( string $set ) {
		$c = self::codes( $set );
		if ( '' === $c['pel'] || '' === $c['user'] ) {
			return new WP_Error( 'shn_ca_codes', 'live' === $set ? __( 'Λείπουν ο κωδικός πελάτη ή ο κωδικός χρήστη (live).', 'shipping-notes' ) : __( 'Λείπουν ο κωδικός πελάτη ή ο κωδικός χρήστη (δοκιμή).', 'shipping-notes' ) );
		}
		if ( 'live' === $set && self::is_plain_http() && ! SHN_Settings::get()['ca_http_ok'] ) {
			return new WP_Error( 'shn_ca_http', __( 'Η σύνδεση με τη μεταφορική είναι http:// χωρίς κρυπτογράφηση. Για live, επιβεβαίωσέ το στις ρυθμίσεις του Courier (API).', 'shipping-notes' ) );
		}
		$sec = self::secret( $set );
		if ( '' === $sec['pass'] ) {
			$why = array(
				'none'              => __( 'Λείπει το συνθηματικό.', 'shipping-notes' ),
				'unreadable'        => __( 'Το συνθηματικό δεν διαβάζεται πια (άλλαξαν τα salts του wp-config.php): γράψ’ το ξανά.', 'shipping-notes' ),
				'other'             => __( 'Το συνθηματικό είχε αποθηκευτεί για άλλη διεύθυνση ή άλλους κωδικούς: γράψ’ το ξανά.', 'shipping-notes' ),
				'constant_endpoint' => __( 'Το συνθηματικό του wp-config.php στέλνεται μόνο στη βασική διεύθυνση ή στο SHN_CA_ENDPOINT.', 'shipping-notes' ),
			);
			return new WP_Error( 'shn_ca_pass', $why[ $sec['state'] ] ?? $why['none'] );
		}
		return array(
			'endpoint' => self::endpoint(),
			'pel'      => $c['pel'],
			'sub'      => $c['sub'],
			'user'     => $c['user'],
			'pass'     => $sec['pass'],
		);
	}

	/** The set of the current mode: 'live' | 'test'. */
	public static function mode_set(): string {
		return 'live' === SHN_Settings::get()['ca_mode'] ? 'live' : 'test';
	}

	/* =====================================================================
	 * Shipment of an order
	 * =================================================================== */

	/** Digits of a Greek phone, 10 of them (+30 / 0030 dropped), or ''. */
	public static function phone( $v ): string {
		$d = (string) preg_replace( '/\D+/', '', (string) $v );
		if ( 14 === strlen( $d ) && 0 === strpos( $d, '0030' ) ) {
			$d = substr( $d, 4 );
		} elseif ( 12 === strlen( $d ) && 0 === strpos( $d, '30' ) ) {
			$d = substr( $d, 2 );
		}
		return 10 === strlen( $d ) ? $d : '';
	}

	/** One line of plain text, cut to $len characters ($cut set when cut). */
	private static function line( $v, int $len, &$cut = false ): string {
		$v   = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $v ) ) );
		$cut = mb_strlen( $v ) > $len;
		return $cut ? rtrim( mb_substr( $v, 0, $len ) ) : $v;
	}

	/** Weight of the order's products in kg, 0 when none has a weight. */
	public static function order_weight( WC_Order $order ): float {
		$kg = 0.0;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$p = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			$w = $p && is_callable( array( $p, 'get_weight' ) ) ? (float) $p->get_weight() : 0.0;
			if ( $w > 0 ) {
				$kg += (float) wc_get_weight( $w, 'kg' ) * max( 1, (int) $item->get_quantity() );
			}
		}
		return round( $kg, 3 );
	}

	/** Default parcels, weight and cash on delivery of an order. */
	public static function defaults( WC_Order $order ): array {
		$s  = SHN_Settings::get();
		$kg = $s['ca_weight_products'] ? self::order_weight( $order ) : 0.0;
		return array(
			'pieces' => $s['ca_pieces'],
			'weight' => $kg > 0 ? $kg : $s['ca_weight'],
			'cod'    => in_array( (string) $order->get_payment_method(), $s['ca_cod'], true ) ? round( (float) $order->get_total(), 2 ) : 0.0,
		);
	}

	/**
	 * The shipment of an order: { fields (driver), missing [labels], cut
	 * [labels] }. Shipping address first, billing where it is empty.
	 *
	 * @param array $over Optional { pieces, weight, cod }.
	 */
	public static function shipment( WC_Order $order, array $over = array() ): array {
		$ship = '' !== trim( (string) $order->get_shipping_address_1() );
		$get  = static function ( string $field ) use ( $order, $ship ) {
			$s = $ship && is_callable( array( $order, 'get_shipping_' . $field ) ) ? (string) $order->{'get_shipping_' . $field}() : '';
			$b = is_callable( array( $order, 'get_billing_' . $field ) ) ? (string) $order->{'get_billing_' . $field}() : '';
			return '' !== trim( $s ) ? $s : $b;
		};
		$s    = SHN_Settings::get();
		$d    = self::defaults( $order );
		$cut  = array();

		$name    = trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) );
		$company = trim( $get( 'company' ) );
		$title   = self::line( '' !== $company ? ( '' !== $name ? $company . ' / ' . $name : $company ) : $name, SHN_Allover_Pel::LEN_TITLE, $c1 );
		$address = self::line( trim( $get( 'address_1' ) . ' ' . $get( 'address_2' ) ), SHN_Allover_Pel::LEN_ADDRESS, $c2 );
		$area    = self::line( $get( 'city' ), SHN_Allover_Pel::LEN_AREA, $c3 );
		$tk      = (string) preg_replace( '/\D+/', '', $get( 'postcode' ) );

		$mobile = '';
		$fixed  = '';
		foreach ( array( is_callable( array( $order, 'get_shipping_phone' ) ) ? $order->get_shipping_phone() : '', $order->get_billing_phone() ) as $p ) {
			$p = self::phone( $p );
			if ( '' === $p ) {
				continue;
			}
			if ( '' === $mobile && 0 === strpos( $p, '69' ) ) {
				$mobile = $p;
			} elseif ( '' === $fixed && $p !== $mobile ) {
				$fixed = $p;
			}
		}

		$note    = $s['ca_note'] ? trim( (string) $order->get_customer_note() ) : '';
		$remarks = self::line( '#' . $order->get_order_number() . ( '' !== $note ? ' · ' . $note : '' ), SHN_Allover_Pel::LEN_REMARKS, $c4 );

		foreach ( array(
			array( $c1, __( 'επωνυμία', 'shipping-notes' ) ),
			array( $c2, __( 'διεύθυνση', 'shipping-notes' ) ),
			array( $c3, __( 'περιοχή', 'shipping-notes' ) ),
			array( $c4, __( 'σχόλια', 'shipping-notes' ) ),
		) as $x ) {
			if ( $x[0] ) {
				$cut[] = $x[1];
			}
		}

		$missing = array();
		if ( '' === $title ) {
			$missing[] = __( 'επωνυμία', 'shipping-notes' );
		}
		if ( '' === $address ) {
			$missing[] = __( 'διεύθυνση', 'shipping-notes' );
		}
		if ( '' === $area ) {
			$missing[] = __( 'περιοχή', 'shipping-notes' );
		}
		if ( 5 !== strlen( $tk ) ) {
			$missing[] = __( 'Τ.Κ. (5 ψηφία)', 'shipping-notes' );
		}
		if ( '' === $mobile && '' === $fixed ) {
			$missing[] = __( 'τηλέφωνο (10 ψηφία)', 'shipping-notes' );
		}

		$pieces = isset( $over['pieces'] ) && is_numeric( $over['pieces'] ) ? (int) $over['pieces'] : $d['pieces'];
		$weight = isset( $over['weight'] ) && '' !== $over['weight'] && null !== $over['weight'] ? SHN_Settings::amount( $over['weight'] ) : $d['weight'];
		$cod    = isset( $over['cod'] ) && '' !== $over['cod'] && null !== $over['cod'] ? SHN_Settings::amount( $over['cod'] ) : $d['cod'];
		$pieces = min( 99, max( 1, $pieces ) );
		$weight = min( 99999.0, max( 0.001, round( $weight, 3 ) ) );
		$cod    = min( 999999.0, max( 0.0, round( $cod, 2 ) ) );

		return array(
			'fields'  => array(
				'title'   => $title,
				'address' => $address,
				'area'    => $area,
				'tk'      => $tk,
				'phone1'  => '' !== $fixed ? $fixed : $mobile,
				'phone2'  => '' !== $mobile ? $mobile : $fixed,
				'pieces'  => $pieces,
				'weight'  => $weight,
				'remarks' => $remarks,
				'cod'     => $cod,
				'sur'     => $s['ca_sur'],
			),
			'missing' => $missing,
			'cut'     => $cut,
		);
	}

	/** The voucher record of an order, or null. */
	public static function voucher( WC_Order $order ): ?array {
		$v = $order->get_meta( self::META );
		if ( ! is_array( $v ) || empty( $v['vg'] ) || ! is_string( $v['vg'] ) ) {
			return null;
		}
		return array(
			'vg'       => $v['vg'],
			'children' => isset( $v['children'] ) && is_array( $v['children'] ) ? array_values( array_filter( array_map( 'strval', $v['children'] ) ) ) : array(),
			'mode'     => isset( $v['mode'] ) && 'live' === $v['mode'] ? 'live' : 'test',
			'time'     => isset( $v['time'] ) ? (int) $v['time'] : 0,
			'pieces'   => isset( $v['pieces'] ) ? (int) $v['pieces'] : 1,
			'weight'   => isset( $v['weight'] ) ? (float) $v['weight'] : 0.0,
			'cod'      => isset( $v['cod'] ) ? (float) $v['cod'] : 0.0,
			'driver'   => isset( $v['driver'] ) ? (string) $v['driver'] : SHN_Allover_Pel::ID,
		);
	}

	/**
	 * Takes the order's voucher lock. Atomic: INSERT IGNORE succeeds for one
	 * request only (add_option() is INSERT … ON DUPLICATE KEY UPDATE, so two
	 * requests at the same moment would both "add" it). A lock older than
	 * LOCK_TTL is left from a request that died and is taken over.
	 */
	private static function lock( int $id ): bool {
		global $wpdb;
		$key = 'shn_ca_lock_' . $id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an atomic lock cannot go through the options cache.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", $key, time() - self::LOCK_TTL ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above.
		$rows = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, (string) time() ) );
		wp_cache_delete( $key, 'options' );
		return 1 === (int) $rows;
	}

	private static function unlock( int $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the lock is kept outside the options cache.
		$wpdb->delete( $wpdb->options, array( 'option_name' => 'shn_ca_lock_' . $id ) );
		wp_cache_delete( 'shn_ca_lock_' . $id, 'options' );
	}

	/**
	 * Creates the voucher of an order in the current mode.
	 *
	 * @param array $over  { pieces, weight, cod } for this order.
	 * @param bool  $force A create after a time-out without an answer is
	 *                     allowed only when the user checked the courier's
	 *                     program and no voucher was made.
	 * @return array { ok, vg, children, mode, error }
	 */
	public static function create( WC_Order $order, array $over = array(), bool $force = false, bool $dry_run = false ): array {
		$set = self::mode_set();
		$out = array(
			'ok'       => false,
			'vg'       => '',
			'children' => array(),
			'mode'     => $set,
			'error'    => '',
		);
		if ( ! self::is_ours( $order ) ) {
			$out['error'] = __( 'Η παραγγελία δεν στέλνεται με τη μεταφορική του Courier (API).', 'shipping-notes' );
			return $out;
		}
		$id = (int) $order->get_id();
		if ( ! $dry_run && ! self::lock( $id ) ) {
			$out['error'] = __( 'Ένα voucher γι’ αυτή την παραγγελία φτιάχνεται ήδη. Περίμενε λίγο και ξαναφόρτωσε.', 'shipping-notes' );
			return $out;
		}
		try {
			// Fresh copy after the lock: another request may have made it.
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order ) {
				$out['error'] = __( 'Η παραγγελία δεν βρέθηκε.', 'shipping-notes' );
				return $out;
			}
			$have = self::voucher( $order );
			if ( null !== $have ) {
				/* translators: %s: voucher number */
				$out['error'] = sprintf( __( 'Η παραγγελία έχει ήδη voucher %s. Για νέο, ακύρωσε πρώτα αυτό.', 'shipping-notes' ), $have['vg'] );
				return $out;
			}
			if ( (int) $order->get_meta( self::META_PENDING ) > 0 && ! $force ) {
				$out['error'] = __( 'Η προηγούμενη προσπάθεια δεν πήρε απάντηση από τη μεταφορική: ίσως φτιάχτηκε voucher. Έλεγξε στο πρόγραμμά της και τσέκαρε «Έλεγξα, δεν φτιάχτηκε» για να ξαναδοκιμάσεις.', 'shipping-notes' );
				return $out;
			}
			$sh = self::shipment( $order, $over );
			if ( $sh['missing'] ) {
				/* translators: %s: missing fields */
				$out['error'] = sprintf( __( 'Λείπει: %s', 'shipping-notes' ), implode( ', ', $sh['missing'] ) );
				return $out;
			}
			$auth = self::auth( $set );
			if ( is_wp_error( $auth ) ) {
				$out['error'] = $auth->get_error_message();
				return $out;
			}
			if ( $dry_run ) {
				$out['ok']       = true;
				$out['shipment'] = $sh['fields'];
				$out['cut']      = $sh['cut'];
				return $out;
			}

			$order->update_meta_data( self::META_PENDING, time() );
			$order->save();
			$r = SHN_Allover_Pel::create( $auth, $sh['fields'] );
			if ( $r['sent'] || $r['ok'] ) {
				$order->delete_meta_data( self::META_PENDING );
			}
			if ( ! $r['ok'] ) {
				$order->save();
				$out['error'] = $r['error'];
				/* translators: %s: error */
				$order->add_order_note( sprintf( __( 'Courier (API): το voucher δεν φτιάχτηκε: %s', 'shipping-notes' ), $r['error'] ) );
				return $out;
			}
			$order->update_meta_data(
				self::META,
				array(
					'vg'       => $r['vg'],
					'children' => $r['children'],
					'mode'     => $set,
					'time'     => time(),
					'pieces'   => $sh['fields']['pieces'],
					'weight'   => $sh['fields']['weight'],
					'cod'      => $sh['fields']['cod'],
					'driver'   => SHN_Allover_Pel::ID,
					'user'     => get_current_user_id(),
				)
			);
			$order->save();
			$c = self::carrier();
			if ( 'live' === $set && $c ) {
				$typed = SHN_Tracking::typed( $order );
				if ( count( $typed ) < SHN_Tracking::MAX_ROWS ) {
					$typed[] = array(
						'carrier' => $c['id'],
						'number'  => $r['vg'],
					);
					SHN_Tracking::store( $order, $typed );
				}
			}
			$parcels = $r['children'] ? ' (+' . implode( ', ', $r['children'] ) . ')' : '';
			$order->add_order_note(
				'live' === $set
					/* translators: 1: voucher number, 2: extra parcel numbers */
					? sprintf( __( 'Courier (API): voucher %1$s%2$s.', 'shipping-notes' ), $r['vg'], $parcels )
					/* translators: 1: voucher number, 2: extra parcel numbers */
					: sprintf( __( 'Courier (API), ΔΟΚΙΜΗ: voucher %1$s%2$s (δεν φτάνει στον πελάτη).', 'shipping-notes' ), $r['vg'], $parcels )
			);
			if ( 'live' === $set && SHN_Settings::get()['ca_complete'] && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
				$order->update_status( 'completed' );
			}
			$out['ok']       = true;
			$out['vg']       = $r['vg'];
			$out['children'] = $r['children'];
			return $out;
		} finally {
			if ( ! $dry_run ) {
				self::unlock( $id );
			}
		}
	}

	/** Cancels the voucher of an order. @return array { ok, error } */
	public static function cancel( WC_Order $order ): array {
		$v = self::voucher( $order );
		if ( null === $v ) {
			return array(
				'ok'    => false,
				'error' => __( 'Η παραγγελία δεν έχει voucher.', 'shipping-notes' ),
			);
		}
		$auth = self::auth( $v['mode'] );
		if ( is_wp_error( $auth ) ) {
			return array(
				'ok'    => false,
				'error' => $auth->get_error_message(),
			);
		}
		$r = SHN_Allover_Pel::cancel( $auth, $v['vg'] );
		if ( ! $r['ok'] ) {
			return array(
				'ok'    => false,
				'error' => $r['error'],
			);
		}
		$order->delete_meta_data( self::META );
		$order->save();
		if ( 'live' === $v['mode'] ) {
			$keep = array();
			foreach ( SHN_Tracking::typed( $order ) as $t ) {
				if ( $t['number'] !== $v['vg'] ) {
					$keep[] = $t;
				}
			}
			SHN_Tracking::store( $order, $keep );
		}
		delete_transient( 'shn_ca_tt_' . $order->get_id() );
		/* translators: %s: voucher number */
		$order->add_order_note( sprintf( __( 'Courier (API): το voucher %s ακυρώθηκε.', 'shipping-notes' ), $v['vg'] ) );
		return array(
			'ok'    => true,
			'error' => '',
		);
	}

	/** Label PDF of an order's voucher. @return array { ok, pdf, name, error } */
	public static function label( WC_Order $order, string $size ): array {
		$size = 'a4' === $size ? 'a4' : 'a6';
		$v    = self::voucher( $order );
		if ( null === $v ) {
			return array(
				'ok'    => false,
				'pdf'   => '',
				'name'  => '',
				'error' => __( 'Η παραγγελία δεν έχει voucher.', 'shipping-notes' ),
			);
		}
		$auth = self::auth( $v['mode'] );
		if ( is_wp_error( $auth ) ) {
			return array(
				'ok'    => false,
				'pdf'   => '',
				'name'  => '',
				'error' => $auth->get_error_message(),
			);
		}
		$r = SHN_Allover_Pel::label( $auth, $v['vg'], $size );
		return array(
			'ok'    => $r['ok'],
			'pdf'   => $r['pdf'],
			'name'  => sanitize_file_name( 'voucher-' . $v['vg'] . '-' . $size . '.pdf' ),
			'error' => $r['error'],
		);
	}

	/** Tracking of an order's voucher (kept 30 minutes for the box). */
	public static function track( WC_Order $order ): array {
		$v = self::voucher( $order );
		if ( null === $v ) {
			return array(
				'ok'    => false,
				'error' => __( 'Η παραγγελία δεν έχει voucher.', 'shipping-notes' ),
			);
		}
		$r         = SHN_Allover_Pel::track( self::endpoint(), $v['vg'] );
		$r['time'] = time();
		if ( $r['ok'] ) {
			set_transient( 'shn_ca_tt_' . $order->get_id(), $r, 30 * MINUTE_IN_SECONDS );
		}
		return $r;
	}

	/* =====================================================================
	 * Messages (PRG)
	 * =================================================================== */

	private static function say( string $type, string $text ): void {
		$key   = 'shn_ca_msg_' . get_current_user_id();
		$list  = get_transient( $key );
		$list  = is_array( $list ) ? $list : array();
		$list[] = array(
			'type' => 'error' === $type ? 'error' : ( 'warning' === $type ? 'warning' : 'success' ),
			'text' => $text,
		);
		set_transient( $key, array_slice( $list, -60 ), 600 );
	}

	public static function admin_notice(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$key  = 'shn_ca_msg_' . get_current_user_id();
		$list = get_transient( $key );
		if ( ! is_array( $list ) || ! $list ) {
			return;
		}
		delete_transient( $key );
		foreach ( $list as $m ) {
			if ( is_array( $m ) && isset( $m['type'], $m['text'] ) ) {
				echo '<div class="notice notice-' . esc_attr( (string) $m['type'] ) . ' is-dismissible"><p>' . esc_html( (string) $m['text'] ) . '</p></div>';
			}
		}
	}

	/* =====================================================================
	 * Order screen box (classic and HPOS)
	 * =================================================================== */

	/**
	 * @param string           $screen Screen id or post type.
	 * @param WP_Post|WC_Order $object Order or its post.
	 */
	public static function order_box( $screen = '', $object = null ): void {
		if ( ! in_array( $screen, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object instanceof WP_Post ? $object->ID : 0 );
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund || ! $order->get_id() ) {
			return;
		}
		if ( ! self::is_ours( $order ) && null === self::voucher( $order ) ) {
			return;
		}
		add_meta_box( 'shn-courier-api', __( 'Courier (API)', 'shipping-notes' ), array( __CLASS__, 'render_order_box' ), $screen, 'side', 'high' );
	}

	/** A submit button of the box that posts the order form to admin-post. */
	private static function button( string $action, string $label, bool $primary = false, string $confirm = '', bool $new_tab = false, string $extra = '' ): string {
		$url = add_query_arg( self::DO_ARG, $action, admin_url( 'admin-post.php' ) );
		$js  = '' !== $confirm ? ' onclick="return window.confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '';
		return '<button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '" formmethod="post" formnovalidate="formnovalidate" formaction="' . esc_url( $url ) . '"' . ( $new_tab ? ' formtarget="_blank"' : '' ) . $js . $extra . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * @param WP_Post|WC_Order $object Order or its post.
	 */
	public static function render_order_box( $object ): void {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object instanceof WP_Post ? $object->ID : 0 );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$id  = (int) $order->get_id();
		$v   = self::voucher( $order );
		$set = self::mode_set();
		echo '<input type="hidden" name="shn_ca_order" value="' . (int) $id . '" />';
		echo '<input type="hidden" name="' . esc_attr( self::NONCE_FIELD ) . '" value="' . esc_attr( wp_create_nonce( 'shn_ca_' . $id ) ) . '" />';

		if ( null !== $v ) {
			echo '<p><strong>' . esc_html__( 'Voucher', 'shipping-notes' ) . ':</strong> <code>' . esc_html( $v['vg'] ) . '</code>';
			if ( 'test' === $v['mode'] ) {
				echo ' <span style="color:#b26200;font-weight:600">' . esc_html__( 'ΔΟΚΙΜΗ', 'shipping-notes' ) . '</span>';
			}
			echo '</p>';
			if ( $v['children'] ) {
				echo '<p class="description">' . esc_html__( 'Άλλα δέματα:', 'shipping-notes' ) . ' ' . esc_html( implode( ', ', $v['children'] ) ) . '</p>';
			}
			/* translators: 1: date, 2: parcels, 3: weight kg, 4: cash on delivery */
			echo '<p class="description">' . esc_html( sprintf( __( '%1$s · %2$d δέμα(τα) · %3$s kg · αντικαταβολή %4$s', 'shipping-notes' ), $v['time'] ? wp_date( 'j/n/Y H:i', $v['time'] ) : '—', $v['pieces'], wc_format_localized_decimal( $v['weight'] ), $v['cod'] > 0 ? wp_strip_all_tags( wc_price( $v['cod'] ) ) : '—' ) ) . '</p>';
			echo '<p>' . self::button( self::ACT_LABEL, __( 'Ετικέτα A6', 'shipping-notes' ), true, '', true, ' name="shn_ca_size" value="a6"' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
			echo self::button( self::ACT_LABEL, __( 'A4', 'shipping-notes' ), false, '', true, ' name="shn_ca_size" value="a4"' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
			echo '<p>' . self::button( self::ACT_TRACK, __( 'Κατάσταση', 'shipping-notes' ) ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
			echo self::button( self::ACT_CANCEL, __( 'Ακύρωση voucher', 'shipping-notes' ), false, __( 'Να ακυρωθεί το voucher στη μεταφορική; Δεν αναιρείται.', 'shipping-notes' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
			$tt = get_transient( 'shn_ca_tt_' . $id );
			if ( is_array( $tt ) && ! empty( $tt['ok'] ) ) {
				if ( ! empty( $tt['delivered'] ) ) {
					/* translators: 1: date, 2: time, 3: name */
					echo '<p style="color:#008a20"><strong>' . esc_html( sprintf( __( 'Παραδόθηκε %1$s %2$s σε: %3$s', 'shipping-notes' ), $tt['delivered']['date'], $tt['delivered']['time'], $tt['delivered']['name'] ) ) . '</strong></p>';
				}
				$events = array_slice( array_reverse( (array) $tt['events'] ), 0, 5 );
				if ( $events ) {
					echo '<ul style="margin:0 0 8px 1.2em;list-style:disc">';
					foreach ( $events as $e ) {
						echo '<li>' . esc_html( trim( $e['date'] . ' ' . $e['time'] . ' · ' . $e['status'] . ( '' !== $e['station'] ? ' (' . $e['station'] . ')' : '' ), ' ·' ) ) . '</li>';
					}
					echo '</ul>';
				} elseif ( empty( $tt['delivered'] ) ) {
					echo '<p class="description">' . esc_html__( 'Καμία κίνηση ακόμα.', 'shipping-notes' ) . '</p>';
				}
				/* translators: %s: time */
				echo '<p class="description">' . esc_html( sprintf( __( 'Έλεγχος στις %s', 'shipping-notes' ), wp_date( 'H:i', (int) $tt['time'] ) ) ) . '</p>';
			}
			return;
		}

		if ( ! self::is_ours( $order ) ) {
			return;
		}
		$sh = self::shipment( $order );
		if ( 'test' === $set ) {
			echo '<p style="color:#b26200;font-weight:600">' . esc_html__( 'Λειτουργία δοκιμής: κωδικοί δοκιμής, ο αριθμός δεν φτάνει στον πελάτη.', 'shipping-notes' ) . '</p>';
		}
		if ( $sh['missing'] ) {
			/* translators: %s: missing fields */
			echo '<p style="color:#b32d2e">' . esc_html( sprintf( __( 'Λείπει: %s', 'shipping-notes' ), implode( ', ', $sh['missing'] ) ) ) . '</p>';
			echo '<p class="description">' . esc_html__( 'Συμπλήρωσε τα στοιχεία της παραγγελίας και αποθήκευσέ την.', 'shipping-notes' ) . '</p>';
			return;
		}
		$f = $sh['fields'];
		echo '<p class="description">' . esc_html( $f['title'] . ' · ' . $f['address'] . ', ' . $f['tk'] . ' ' . $f['area'] ) . '</p>';
		if ( $sh['cut'] ) {
			/* translators: %s: fields */
			echo '<p class="description" style="color:#b26200">' . esc_html( sprintf( __( 'Κόβεται στο όριο της μεταφορικής: %s', 'shipping-notes' ), implode( ', ', $sh['cut'] ) ) ) . '</p>';
		}
		echo '<p><label>' . esc_html__( 'Δέματα', 'shipping-notes' ) . ' <input type="number" name="shn_ca_pieces" min="1" max="99" step="1" value="' . (int) $f['pieces'] . '" style="width:4.5em" /></label> ';
		echo '<label>' . esc_html__( 'Βάρος (kg)', 'shipping-notes' ) . ' <input type="text" inputmode="decimal" name="shn_ca_weight" value="' . esc_attr( wc_format_localized_decimal( $f['weight'] ) ) . '" style="width:5em" /></label></p>';
		echo '<p><label>' . esc_html__( 'Αντικαταβολή (€, 0 = όχι)', 'shipping-notes' ) . ' <input type="text" inputmode="decimal" name="shn_ca_cod" value="' . esc_attr( wc_format_localized_decimal( $f['cod'] ) ) . '" style="width:6em" /></label></p>';
		if ( (int) $order->get_meta( self::META_PENDING ) > 0 ) {
			echo '<p style="color:#b32d2e">' . esc_html__( 'Η προηγούμενη προσπάθεια δεν πήρε απάντηση: ίσως φτιάχτηκε voucher. Έλεγξε στο πρόγραμμα της μεταφορικής.', 'shipping-notes' ) . '</p>';
			echo '<p><label><input type="checkbox" name="shn_ca_force" value="1" /> ' . esc_html__( 'Έλεγξα, δεν φτιάχτηκε', 'shipping-notes' ) . '</label></p>';
		}
		$c = self::carrier();
		/* translators: %s: carrier name */
		echo '<p>' . self::button( self::ACT_CREATE, sprintf( __( 'Δημιουργία voucher (%s)', 'shipping-notes' ), $c ? $c['name'] : 'AllOver' ), true ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
		echo '<p class="description">' . esc_html__( 'Οι αλλαγές στα πεδία της παραγγελίας μετρούν αφού την αποθηκεύσεις.', 'shipping-notes' ) . '</p>';
	}

	/** Runs a box action (admin-post.php, POST, shn_ca_do) and stops. */
	public static function route(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the handlers check the nonce.
		$do = isset( $_GET[ self::DO_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::DO_ARG ] ) ) : '';
		if ( '' === $do || wp_doing_ajax() || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		$map = array(
			self::ACT_CREATE => 'handle_create',
			self::ACT_LABEL  => 'handle_label',
			self::ACT_CANCEL => 'handle_cancel',
			self::ACT_TRACK  => 'handle_track',
		);
		if ( isset( $map[ $do ] ) && isset( $GLOBALS['pagenow'] ) && 'admin-post.php' === $GLOBALS['pagenow'] ) {
			call_user_func( array( __CLASS__, $map[ $do ] ) );
			exit;
		}
	}

	/** The order of a box action, after nonce and capability. */
	private static function posted_order(): WC_Order {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked right below with the order id.
		$id = isset( $_POST['shn_ca_order'] ) ? absint( wp_unslash( $_POST['shn_ca_order'] ) ) : 0;
		$n  = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the nonce.
		if ( ! $id || ! current_user_can( self::CAP ) || ! wp_verify_nonce( $n, 'shn_ca_' . $id ) ) {
			wp_die( esc_html__( 'Δεν επιτρέπεται.', 'shipping-notes' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
			wp_die( esc_html__( 'Η παραγγελία δεν βρέθηκε.', 'shipping-notes' ), '', array( 'response' => 404 ) );
		}
		return $order;
	}

	private static function back( WC_Order $order ): void {
		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/** A posted scalar, unslashed. */
	private static function field( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in posted_order().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( (string) wp_unslash( $_POST[ $key ] ) ) : '';
	}

	public static function handle_create(): void {
		$order = self::posted_order();
		$r     = self::create(
			$order,
			array(
				'pieces' => self::field( 'shn_ca_pieces' ),
				'weight' => self::field( 'shn_ca_weight' ),
				'cod'    => self::field( 'shn_ca_cod' ),
			),
			'1' === self::field( 'shn_ca_force' )
		);
		if ( $r['ok'] ) {
			/* translators: %s: voucher number */
			self::say( 'success', sprintf( 'live' === $r['mode'] ? __( 'Courier (API): voucher %s.', 'shipping-notes' ) : __( 'Courier (API), ΔΟΚΙΜΗ: voucher %s.', 'shipping-notes' ), $r['vg'] ) );
		} else {
			self::say( 'error', __( 'Courier (API):', 'shipping-notes' ) . ' ' . $r['error'] );
		}
		self::back( $order );
	}

	public static function handle_cancel(): void {
		$order = self::posted_order();
		$r     = self::cancel( $order );
		self::say( $r['ok'] ? 'success' : 'error', $r['ok'] ? __( 'Courier (API): το voucher ακυρώθηκε.', 'shipping-notes' ) : __( 'Courier (API):', 'shipping-notes' ) . ' ' . $r['error'] );
		self::back( $order );
	}

	public static function handle_track(): void {
		$order = self::posted_order();
		$r     = self::track( $order );
		if ( ! $r['ok'] ) {
			self::say( 'error', __( 'Courier (API):', 'shipping-notes' ) . ' ' . $r['error'] );
		}
		self::back( $order );
	}

	public static function handle_label(): void {
		$order = self::posted_order();
		$r     = self::label( $order, self::field( 'shn_ca_size' ) );
		if ( ! $r['ok'] ) {
			wp_die( esc_html( __( 'Courier (API):', 'shipping-notes' ) . ' ' . $r['error'] ), '', array( 'response' => 502 ) );
		}
		self::send_file( $r['pdf'], $r['name'], 'application/pdf', true );
	}

	/** Sends bytes as a file and stops. */
	private static function send_file( string $bytes, string $name, string $type, bool $inline ): void {
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file.
		exit;
	}

	/* =====================================================================
	 * Orders list bulk actions (classic and HPOS)
	 * =================================================================== */

	public static function bulk_actions( $actions ) {
		$c = self::carrier();
		if ( is_array( $actions ) && $c && current_user_can( self::CAP ) ) {
			/* translators: %s: carrier name */
			$actions[ self::BULK_CREATE ] = sprintf( __( 'Δημιουργία voucher %s', 'shipping-notes' ), $c['name'] );
			/* translators: %s: carrier name */
			$actions[ self::BULK_LABELS ] = sprintf( __( 'Ετικέτες %s (A6, zip)', 'shipping-notes' ), $c['name'] );
		}
		return $actions;
	}

	/**
	 * WordPress has checked the list table's nonce before this filter.
	 *
	 * @param string $redirect Redirect url.
	 * @param string $action   Bulk action.
	 * @param array  $ids      Order ids.
	 */
	public static function handle_bulk( $redirect, $action = '', $ids = array() ) {
		if ( ! in_array( $action, array( self::BULK_CREATE, self::BULK_LABELS ), true ) || ! current_user_can( self::CAP ) ) {
			return $redirect;
		}
		$ids = array_slice( array_map( 'absint', (array) $ids ), 0, self::MAX_BULK );
		if ( self::BULK_LABELS === $action ) {
			return self::bulk_labels( $ids, (string) $redirect );
		}
		$made = array();
		$fail = array();
		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );
			if ( ! $o instanceof WC_Order || $o instanceof WC_Order_Refund ) {
				continue;
			}
			$r = self::create( $o );
			if ( $r['ok'] ) {
				$made[] = '#' . $o->get_order_number() . ' ' . $r['vg'];
			} else {
				$fail[] = '#' . $o->get_order_number() . ' (' . $r['error'] . ')';
			}
		}
		if ( $made ) {
			/* translators: %s: orders and voucher numbers */
			self::say( 'success', sprintf( 'live' === self::mode_set() ? __( 'Courier (API): vouchers %s', 'shipping-notes' ) : __( 'Courier (API), ΔΟΚΙΜΗ: vouchers %s', 'shipping-notes' ), implode( '; ', $made ) ) );
		}
		if ( $fail ) {
			/* translators: %s: orders and reasons */
			self::say( 'error', sprintf( __( 'Courier (API): χωρίς voucher: %s', 'shipping-notes' ), implode( '; ', $fail ) ) );
		}
		return $redirect;
	}

	/** One .zip with the A6 label of every chosen order that has a voucher. */
	private static function bulk_labels( array $ids, string $redirect ): string {
		$files = array();
		$fail  = array();
		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );
			if ( ! $o instanceof WC_Order || $o instanceof WC_Order_Refund ) {
				continue;
			}
			$r = self::label( $o, 'a6' );
			if ( $r['ok'] ) {
				$files[ $r['name'] ] = $r['pdf'];
			} else {
				$fail[] = '#' . $o->get_order_number() . ' (' . $r['error'] . ')';
			}
		}
		if ( $fail ) {
			/* translators: %s: orders and reasons */
			self::say( 'warning', sprintf( __( 'Courier (API): χωρίς ετικέτα: %s', 'shipping-notes' ), implode( '; ', $fail ) ) );
		}
		if ( ! $files ) {
			return $redirect;
		}
		self::send_file( self::zip( $files ), sanitize_file_name( 'vouchers-' . wp_date( 'Y-m-d-Hi' ) . '.zip' ), 'application/zip', false );
		return $redirect;
	}

	/** A stored (uncompressed) zip of name => bytes. */
	public static function zip( array $files ): string {
		$data = '';
		$dir  = '';
		$n    = 0;
		foreach ( $files as $name => $bytes ) {
			$name  = (string) $name;
			$bytes = (string) $bytes;
			$crc   = crc32( $bytes );
			$len   = strlen( $bytes );
			$head  = pack( 'VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0x21, $crc, $len, $len, strlen( $name ), 0 );
			$dir  .= pack( 'VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0x21, $crc, $len, $len, strlen( $name ), 0, 0, 0, 0, 0, strlen( $data ) ) . $name;
			$data .= $head . $name . $bytes;
			++$n;
		}
		return $data . $dir . pack( 'VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen( $dir ), strlen( $data ), 0 );
	}

	/* =====================================================================
	 * Abilities (WordPress 6.9+)
	 * =================================================================== */

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$order_id = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$defs     = array(
			'courier-api-create' => array(
				'label'       => 'Shipping Notes: create a courier voucher',
				'description' => 'Creates the courier voucher of one order through the courier\'s web service (module «Courier (API)», driver AllOver PEL), in the module\'s mode: live (the number becomes the order\'s tracking number) or test (test credentials, kept only on the order). dry_run (default true) only validates and shows the shipment that would be sent, without the credentials. pieces (1–99), weight (kg) and cod (amount, 0 = none) override the defaults. One voucher per order: refused when the order has one, or when an earlier try got no answer unless force (after checking the courier\'s program). Each real create is a paid shipment.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'order_id' => $order_id,
						'dry_run'  => array( 'type' => 'boolean' ),
						'pieces'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 99,
						),
						'weight'   => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'cod'      => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'force'    => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'order_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ability_create' ),
			),
			'courier-api-status' => array(
				'label'       => 'Shipping Notes: courier voucher status',
				'description' => 'The courier voucher of an order (number, extra parcels, mode live/test, parcels, weight, cash on delivery, created) and, when it has one, the courier\'s tracking: delivered { date, time, name } and the events (date, time, station, status). Changes nothing on the order.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array( 'order_id' => $order_id ),
					'required'             => array( 'order_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'ability_status' ),
			),
			'courier-api-label'  => array(
				'label'       => 'Shipping Notes: courier voucher label',
				'description' => 'The courier\'s label PDF of an order\'s voucher as base64 (size a6, default, or a4). Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'order_id' => $order_id,
						'size'     => array(
							'type' => 'string',
							'enum' => array( 'a6', 'a4' ),
						),
					),
					'required'             => array( 'order_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'ability_label' ),
			),
		);
		foreach ( $defs as $name => $d ) {
			wp_register_ability(
				'shipping-notes/' . $name,
				array(
					'label'               => $d['label'],
					'description'         => $d['description'],
					'category'            => SHN_Abilities::CAT,
					'input_schema'        => $d['input'],
					'execute_callback'    => $d['run'],
					'permission_callback' => static function () {
						return current_user_can( self::CAP );
					},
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

	/** @return WC_Order|WP_Error */
	private static function ability_order( $in ) {
		$id    = is_array( $in ) && isset( $in['order_id'] ) && is_numeric( $in['order_id'] ) ? (int) $in['order_id'] : 0;
		$order = $id > 0 ? wc_get_order( $id ) : false;
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
			return new WP_Error( 'shn_no_order', 'No such order.' );
		}
		return $order;
	}

	/** @return array|WP_Error */
	public static function ability_create( $in = null ) {
		$order = self::ability_order( $in );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$in  = is_array( $in ) ? $in : array();
		$dry = ! isset( $in['dry_run'] ) || ! empty( $in['dry_run'] );
		$r   = self::create(
			$order,
			array(
				'pieces' => $in['pieces'] ?? null,
				'weight' => isset( $in['weight'] ) ? (string) $in['weight'] : null,
				'cod'    => isset( $in['cod'] ) ? (string) $in['cod'] : null,
			),
			! empty( $in['force'] ),
			$dry
		);
		if ( ! $r['ok'] ) {
			return new WP_Error( 'shn_ca_create', $r['error'] );
		}
		$r['dry_run'] = $dry;
		unset( $r['error'] );
		return $r;
	}

	/** @return array|WP_Error */
	public static function ability_status( $in = null ) {
		$order = self::ability_order( $in );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$v   = self::voucher( $order );
		$out = array(
			'order_id'     => (int) $order->get_id(),
			'order_number' => (string) $order->get_order_number(),
			'ours'         => self::is_ours( $order ),
			'mode'         => SHN_Settings::get()['ca_mode'],
			'pending'      => (int) $order->get_meta( self::META_PENDING ) > 0,
			'voucher'      => $v,
			'tracking'     => null,
		);
		if ( null !== $v ) {
			$t               = self::track( $order );
			$out['tracking'] = $t['ok'] ? array(
				'delivered' => $t['delivered'],
				'events'    => $t['events'],
			) : array( 'error' => $t['error'] );
		}
		return $out;
	}

	/** @return array|WP_Error */
	public static function ability_label( $in = null ) {
		$order = self::ability_order( $in );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$r = self::label( $order, is_array( $in ) && isset( $in['size'] ) ? (string) $in['size'] : 'a6' );
		if ( ! $r['ok'] ) {
			return new WP_Error( 'shn_ca_label', $r['error'] );
		}
		return array(
			'name'   => $r['name'],
			'base64' => base64_encode( $r['pdf'] ),
		);
	}
}
