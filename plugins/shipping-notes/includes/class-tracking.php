<?php
/**
 * SHN_Tracking — the tracking number and link of an order (1.6.0).
 *
 *  - Numbers: typed by the shop in the order screen (box «Αριθμός αποστολής»,
 *    order meta _shn_tracking, rows { carrier, number }), and, with
 *    tr_boxnow, the voucher numbers the BOX NOW Delivery plugin keeps on
 *    the order (meta _boxnow_parcel_ids), read live and never copied, so a
 *    cancelled voucher disappears with it. Filter shn_tracking_numbers.
 *  - Carrier of an order: the carrier mapped to the shipping method type of
 *    its own shipping lines (tr_methods); partner parcels (e.g. Printful,
 *    SHN_Parcels) are left out, since the partner sends its own tracking.
 *  - Customer: a block with each number and a «Track parcel» button in the
 *    «Completed order» email (HTML and plain text, before the order table)
 *    and in My account → order. A carrier url without {number} links the
 *    tracking page and asks the customer to type the number there.
 *  - Shop: the box saves before WooCommerce changes the status (priority 5
 *    of woocommerce_process_shop_order_meta, WooCommerce's own save is at
 *    40), so a number typed together with «Completed» goes out in that
 *    email. Completing an order that ships with a carrier but has no number
 *    adds an order note and an admin notice (tr_warn); it never blocks.
 *    Order action «resend the Completed email»; order note when the email
 *    with the number is sent (tr_note).
 *
 * Rules (Bible §14): off until enabled; test mode = only orders whose
 * customer is a shop manager get the block (the box, the warnings and the
 * order action work in both modes); SHN_DISABLE (not initialised); the
 * only writes are the order meta and notes from the order screen, the
 * order action and the abilities, never from a visitor request; every
 * callback in try/catch with the original output kept.
 *
 * Reads the order meta of BOX NOW Delivery (a carrier plugin, not part of
 * the suite) as a signal, like the $package['printful'] flag of SHN_Parcels
 * (Bible §1.1: no option or table of another plugin is read).
 */

defined( 'ABSPATH' ) || exit;

final class SHN_Tracking {

	const META        = '_shn_tracking';
	const BOXNOW_META = '_boxnow_parcel_ids';
	const BOXNOW      = 'boxnow';
	const NONCE       = 'shn_tracking';
	const NONCE_FIELD = 'shn_tracking_nonce';
	const ACTION      = 'shn_resend_completed';
	const EMAIL_ID    = 'customer_completed_order';

	/** Most numbers typed on one order. */
	const MAX_ROWS = 5;

	/** @var bool Stops the part for the rest of the request after an error. */
	private static $broken = false;

	public static function init(): void {
		if ( 'off' === SHN_Settings::get()['tr_mode'] ) {
			return;
		}
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'print_email' ), 5, 4 );
		add_action( 'woocommerce_email_sent', array( __CLASS__, 'email_sent' ), 10, 3 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'print_account' ), 15 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'completed' ), 20, 2 );
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
			add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_box' ), 5, 2 );
			add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 20, 2 );
			add_action( 'woocommerce_order_action_' . self::ACTION, array( __CLASS__, 'resend' ) );
			add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		}
	}

	private static function fail( \Throwable $e ): void {
		self::$broken = true;
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug only.
			error_log( 'Shipping Notes (tracking): ' . $e->getMessage() );
		}
	}

	/* =====================================================================
	 * Data
	 * =================================================================== */

	/** Carrier id => { id, name, url }. */
	public static function carriers(): array {
		$out = array();
		foreach ( SHN_Settings::get()['tr_carriers'] as $c ) {
			$out[ $c['id'] ] = $c;
		}
		return $out;
	}

	/** A tracking number: letters, digits, dash, dot, slash; at most 40. */
	public static function clean_number( $v ): string {
		$v = is_scalar( $v ) ? strtoupper( trim( (string) $v ) ) : '';
		$v = preg_replace( '/[^A-Z0-9\-\.\/]/', '', $v );
		return substr( (string) $v, 0, 40 );
	}

	/** The rows typed on the order: [ { carrier, number } ]. */
	public static function typed( WC_Order $order ): array {
		$raw = $order->get_meta( self::META );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$number = self::clean_number( $row['number'] ?? '' );
			if ( '' !== $number && count( $out ) < self::MAX_ROWS ) {
				$out[] = array(
					'carrier' => sanitize_key( (string) ( $row['carrier'] ?? '' ) ),
					'number'  => $number,
				);
			}
		}
		return $out;
	}

	/** BOX NOW voucher numbers of the order (meta of the BOX NOW Delivery plugin). */
	public static function boxnow_numbers( WC_Order $order ): array {
		if ( ! SHN_Settings::get()['tr_boxnow'] ) {
			return array();
		}
		$raw = $order->get_meta( self::BOXNOW_META );
		$raw = is_array( $raw ) ? $raw : ( is_scalar( $raw ) && '' !== (string) $raw ? array( $raw ) : array() );
		$out = array();
		foreach ( $raw as $v ) {
			$n = self::clean_number( $v );
			if ( '' !== $n && ! in_array( $n, $out, true ) && count( $out ) < 20 ) {
				$out[] = $n;
			}
		}
		return $out;
	}

	/** The carrier id the order ships with ('' = none, e.g. pickup or only the partner's parcel). */
	public static function order_carrier( WC_Order $order ): string {
		$map = SHN_Settings::get()['tr_methods'];
		foreach ( $order->get_shipping_methods() as $line ) {
			$method = (string) $line->get_method_id();
			if ( SHN_Parcels::is_partner_rate( $method ) ) {
				continue;
			}
			if ( isset( $map[ $method ] ) ) {
				return $map[ $method ];
			}
		}
		return '';
	}

	/**
	 * Everything to show: rows { carrier, name, number, url, typed } —
	 * typed numbers first, then BOX NOW's. A row whose carrier is unknown
	 * takes the order's carrier.
	 */
	public static function rows( WC_Order $order ): array {
		$carriers = self::carriers();
		$default  = self::order_carrier( $order );
		$rows     = array();
		$seen     = array();
		foreach ( self::typed( $order ) as $r ) {
			$cid = isset( $carriers[ $r['carrier'] ] ) ? $r['carrier'] : $default;
			$rows[]                 = self::row( $cid, $r['number'], true, $carriers );
			$seen[ $r['number'] ] = true;
		}
		foreach ( self::boxnow_numbers( $order ) as $n ) {
			if ( ! isset( $seen[ $n ] ) ) {
				$rows[] = self::row( self::BOXNOW, $n, false, $carriers );
			}
		}
		/**
		 * Filters the tracking rows of an order.
		 *
		 * @param array    $rows  Rows { carrier, name, number, url, typed }.
		 * @param WC_Order $order Order.
		 */
		$rows = apply_filters( 'shn_tracking_numbers', $rows, $order );
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	}

	private static function row( string $cid, string $number, bool $typed, array $carriers ): array {
		$c   = $carriers[ $cid ] ?? null;
		$url = '';
		if ( $c ) {
			$url = false !== strpos( $c['url'], SHN_Settings::NUMBER ) ? str_replace( SHN_Settings::NUMBER, rawurlencode( $number ), $c['url'] ) : $c['url'];
		}
		/**
		 * Filters the tracking url of one number ('' = no link).
		 *
		 * @param string $url     Url.
		 * @param string $number  Tracking number.
		 * @param string $carrier Carrier id.
		 */
		$url = (string) apply_filters( 'shn_tracking_url', $url, $number, $cid );
		return array(
			'carrier' => $cid,
			'name'    => $c ? $c['name'] : '',
			'number'  => $number,
			'url'     => $url,
			'direct'  => $c && false !== strpos( $c['url'], SHN_Settings::NUMBER ),
			'typed'   => $typed,
		);
	}

	/** True when the order ships with a carrier, so a number is expected. */
	public static function expects_number( WC_Order $order ): bool {
		return '' !== self::order_carrier( $order );
	}

	/** Whether the customer gets the block (test mode: orders of shop managers only). */
	private static function customer_on( WC_Order $order ): bool {
		$s = SHN_Settings::get();
		if ( self::$broken || Shipping_Notes::killed() || 'off' === $s['tr_mode'] ) {
			return false;
		}
		if ( 'test' === $s['tr_mode'] ) {
			$uid = (int) $order->get_customer_id();
			return $uid > 0 && user_can( $uid, 'manage_woocommerce' );
		}
		return true;
	}

	/* =====================================================================
	 * Customer
	 * =================================================================== */

	private static function fill( string $text, array $r ): string {
		return strtr(
			$text,
			array(
				'{carrier}' => '' !== $r['name'] ? $r['name'] : SHN_Settings::text( 'tr_t_title' ),
				'{number}'  => $r['number'],
			)
		);
	}

	/** HTML of the block (email or My account). */
	private static function html( array $rows, bool $email ): string {
		$color = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color', '#7f54b3' ) );
		$color = $color ? $color : '#7f54b3';
		$out   = $email
			? '<div class="shn-tracking-email" style="margin:0 0 32px;"><h2>' . esc_html( SHN_Settings::text( 'tr_t_title' ) ) . '</h2>'
			: '<section class="shn-tracking"><h2 class="woocommerce-column__title">' . esc_html( SHN_Settings::text( 'tr_t_title' ) ) . '</h2>';
		foreach ( $rows as $r ) {
			$out .= '<p class="shn-tracking__line" style="margin:0 0 8px;">' . esc_html( self::fill( SHN_Settings::text( 'tr_t_line' ), $r ) ) . '</p>';
			if ( '' !== $r['url'] ) {
				$style = $email ? ' style="display:inline-block;padding:10px 18px;background:' . esc_attr( $color ) . ';color:#ffffff;text-decoration:none;border-radius:4px;font-weight:bold;"' : '';
				$out  .= '<p style="margin:0 0 8px;"><a class="button shn-tracking__button" href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener noreferrer"' . $style . '>' . esc_html( SHN_Settings::text( 'tr_t_button' ) ) . '</a></p>';
				if ( ! $r['direct'] ) {
					$out .= '<p class="shn-tracking__copy" style="margin:0 0 16px;">' . esc_html( self::fill( SHN_Settings::text( 'tr_t_copy' ), $r ) ) . '</p>';
				}
			}
		}
		return $out . ( $email ? '</div>' : '</section>' );
	}

	/** Plain-text email block, escaped (texts with esc_html, links with esc_url_raw). */
	private static function plain( array $rows ): string {
		$out = "\n" . esc_html( SHN_Settings::text( 'tr_t_title' ) ) . "\n\n";
		foreach ( $rows as $r ) {
			$out .= esc_html( self::fill( SHN_Settings::text( 'tr_t_line' ), $r ) ) . "\n";
			if ( '' !== $r['url'] ) {
				$out .= esc_html( SHN_Settings::text( 'tr_t_button' ) ) . ': ' . esc_url_raw( $r['url'] ) . "\n";
				if ( ! $r['direct'] ) {
					$out .= esc_html( self::fill( SHN_Settings::text( 'tr_t_copy' ), $r ) ) . "\n";
				}
			}
			$out .= "\n";
		}
		return $out;
	}

	/**
	 * woocommerce_email_before_order_table: the block in the «Completed
	 * order» email only.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Admin email.
	 * @param bool     $plain_text    Plain-text email.
	 * @param WC_Email $email         Email.
	 */
	public static function print_email( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
		try {
			if ( $sent_to_admin || ! $order instanceof WC_Order || ! is_object( $email ) || self::EMAIL_ID !== ( $email->id ?? '' ) || ! self::customer_on( $order ) ) {
				return;
			}
			$rows = self::rows( $order );
			if ( ! $rows ) {
				return;
			}
			if ( $plain_text ) {
				echo self::plain( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece in plain().
				return;
			}
			echo wp_kses_post( self::html( $rows, true ) );
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	/**
	 * woocommerce_email_sent: an order note once the «Completed order» email
	 * with the numbers has gone out.
	 *
	 * @param bool     $sent     Whether wp_mail() succeeded.
	 * @param string   $email_id Email id.
	 * @param WC_Email $email    Email.
	 */
	public static function email_sent( $sent = false, $email_id = '', $email = null ): void {
		try {
			if ( ! $sent || self::EMAIL_ID !== $email_id || ! SHN_Settings::get()['tr_note'] || ! is_object( $email ) ) {
				return;
			}
			$order = $email->object ?? null;
			if ( ! $order instanceof WC_Order || $order->get_id() <= 0 || ! self::customer_on( $order ) ) {
				return;
			}
			$rows = self::rows( $order );
			if ( ! $rows ) {
				return;
			}
			$list = array();
			foreach ( $rows as $r ) {
				$list[] = trim( $r['name'] . ' ' . $r['number'] );
			}
			/* translators: %s: carriers and tracking numbers */
			$order->add_order_note( sprintf( __( 'Shipping Notes: ο αριθμός αποστολής στάλθηκε στον πελάτη με το email «Ολοκληρωμένη παραγγελία» (%s).', 'shipping-notes' ), implode( ', ', $list ) ) );
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	/**
	 * My account → order: the block under the order table of a completed order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function print_account( $order ): void {
		try {
			if ( ! $order instanceof WC_Order || ! SHN_Settings::get()['tr_account'] || ! $order->has_status( 'completed' ) || ! self::customer_on( $order ) ) {
				return;
			}
			$rows = self::rows( $order );
			if ( $rows ) {
				echo wp_kses_post( self::html( $rows, false ) );
			}
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	/* =====================================================================
	 * Shop
	 * =================================================================== */

	/**
	 * woocommerce_order_status_completed: an order that ships with a carrier
	 * and has no number gets a note and, in admin, a notice. Never blocks.
	 *
	 * @param int      $order_id Order id.
	 * @param WC_Order $order    Order.
	 */
	public static function completed( $order_id, $order = null ): void {
		try {
			if ( self::$broken || Shipping_Notes::killed() || ! SHN_Settings::get()['tr_warn'] ) {
				return;
			}
			$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order || ! self::expects_number( $order ) || self::rows( $order ) ) {
				return;
			}
			$order->add_order_note( __( 'Shipping Notes: η παραγγελία ολοκληρώθηκε χωρίς αριθμό αποστολής, οπότε το email δεν είχε σύνδεσμο παρακολούθησης.', 'shipping-notes' ) );
			$uid = get_current_user_id();
			if ( $uid > 0 && is_admin() ) {
				$key  = 'shn_tr_warn_' . $uid;
				$list = get_transient( $key );
				$list = is_array( $list ) ? $list : array();
				if ( count( $list ) < 50 ) {
					$list[ $order->get_id() ] = $order->get_order_number();
				}
				set_transient( $key, $list, 600 );
			}
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	public static function admin_notice(): void {
		try {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			$key  = 'shn_tr_warn_' . get_current_user_id();
			$list = get_transient( $key );
			if ( ! is_array( $list ) || ! $list ) {
				return;
			}
			delete_transient( $key );
			$links = array();
			foreach ( $list as $id => $number ) {
				$order   = wc_get_order( (int) $id );
				$url     = $order instanceof WC_Order ? $order->get_edit_order_url() : '';
				$links[] = '' !== $url ? '<a href="' . esc_url( $url ) . '">#' . esc_html( (string) $number ) . '</a>' : '#' . esc_html( (string) $number );
			}
			echo '<div class="notice notice-warning is-dismissible"><p>'
				. esc_html__( 'Shipping Notes: ολοκληρώθηκαν παραγγελίες χωρίς αριθμό αποστολής, οπότε ο πελάτης δεν πήρε σύνδεσμο παρακολούθησης. Γράψε τον αριθμό στην παραγγελία και διάλεξε «Ξαναστείλε το email Ολοκληρωμένη παραγγελία» από τις ενέργειες:', 'shipping-notes' )
				. ' ' . wp_kses_post( implode( ', ', $links ) ) . '</p></div>';
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	/** The box on the order screen (classic and HPOS). */
	public static function meta_box(): void {
		foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_meta_box( 'shn-tracking', __( 'Αριθμός αποστολής', 'shipping-notes' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'high' );
		}
	}

	/**
	 * @param WP_Post|WC_Order $object Order or its post.
	 */
	public static function render_box( $object ): void {
		try {
			$order = $object instanceof WC_Order ? $object : wc_get_order( $object instanceof WP_Post ? $object->ID : 0 );
			if ( ! $order instanceof WC_Order ) {
				return;
			}
			$carriers = self::carriers();
			$default  = self::order_carrier( $order );
			$typed    = self::typed( $order );
			$boxnow   = self::boxnow_numbers( $order );
			wp_nonce_field( self::NONCE, self::NONCE_FIELD );

			if ( '' !== $default && isset( $carriers[ $default ] ) ) {
				/* translators: %s: carrier name */
				echo '<p>' . esc_html( sprintf( __( 'Μεταφορική από τον τρόπο αποστολής: %s', 'shipping-notes' ), $carriers[ $default ]['name'] ) ) . '</p>';
			} elseif ( ! $typed && ! $boxnow ) {
				echo '<p class="description">' . esc_html__( 'Ο τρόπος αποστολής αυτής της παραγγελίας δεν έχει μεταφορική στις ρυθμίσεις: χρειάζεται αριθμός μόνο αν τον στείλεις με courier.', 'shipping-notes' ) . '</p>';
			}

			if ( $boxnow ) {
				echo '<p><strong>' . esc_html__( 'Από το BOX NOW (αυτόματα)', 'shipping-notes' ) . '</strong></p><ul>';
				foreach ( $boxnow as $n ) {
					$r = self::row( self::BOXNOW, $n, false, $carriers );
					echo '<li>' . ( '' !== $r['url'] ? '<a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $n ) . '</a>' : esc_html( $n ) ) . '</li>';
				}
				echo '</ul>';
			}

			$count = min( self::MAX_ROWS, max( 1, count( $typed ) + 1 ) );
			for ( $i = 0; $i < $count; $i++ ) {
				$row = $typed[ $i ] ?? array(
					'carrier' => $default,
					'number'  => '',
				);
				echo '<p class="shn-tracking-row" style="display:flex;gap:4px;flex-wrap:wrap;">';
				echo '<label class="screen-reader-text" for="shn-tr-carrier-' . (int) $i . '">' . esc_html__( 'Μεταφορική', 'shipping-notes' ) . '</label>';
				echo '<select id="shn-tr-carrier-' . (int) $i . '" name="shn_tr[' . (int) $i . '][carrier]" style="max-width:40%;">';
				foreach ( $carriers as $c ) {
					echo '<option value="' . esc_attr( $c['id'] ) . '" ' . selected( $row['carrier'], $c['id'], false ) . '>' . esc_html( $c['name'] ) . '</option>';
				}
				echo '</select>';
				echo '<label class="screen-reader-text" for="shn-tr-number-' . (int) $i . '">' . esc_html__( 'Αριθμός αποστολής', 'shipping-notes' ) . '</label>';
				echo '<input type="text" id="shn-tr-number-' . (int) $i . '" name="shn_tr[' . (int) $i . '][number]" value="' . esc_attr( $row['number'] ) . '" maxlength="40" style="flex:1;min-width:0;" placeholder="' . esc_attr__( 'π.χ. 1234567890', 'shipping-notes' ) . '" />';
				echo '</p>';
			}
			echo '<p class="description">' . esc_html__( 'Γράψε τον αριθμό πριν σημειώσεις την παραγγελία «Ολοκληρωμένη» και αποθηκεύσεις: πηγαίνει στο ίδιο email. Κενό πεδίο = σβήνει τον αριθμό.', 'shipping-notes' ) . '</p>';
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	/**
	 * woocommerce_process_shop_order_meta (priority 5, before WooCommerce
	 * changes the status at 40): saves the typed numbers.
	 *
	 * @param int                   $order_id Order id.
	 * @param WC_Order|WP_Post|null $object   Order (HPOS) or post.
	 */
	public static function save_box( $order_id, $object = null ): void {
		try {
			if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE ) || ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			$order = $object instanceof WC_Order ? $object : wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				return;
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cleaned below.
			$raw = isset( $_POST['shn_tr'] ) && is_array( $_POST['shn_tr'] ) ? wp_unslash( $_POST['shn_tr'] ) : array();
			self::store( $order, $raw );
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	/** Validates rows { carrier, number } and saves them on the order (empty = meta removed). */
	public static function store( WC_Order $order, array $raw ): array {
		$carriers = self::carriers();
		$rows     = array();
		foreach ( $raw as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$number  = self::clean_number( $r['number'] ?? '' );
			$carrier = sanitize_key( (string) ( $r['carrier'] ?? '' ) );
			if ( '' === $number || count( $rows ) >= self::MAX_ROWS ) {
				continue;
			}
			$rows[] = array(
				'carrier' => isset( $carriers[ $carrier ] ) ? $carrier : self::order_carrier( $order ),
				'number'  => $number,
			);
		}
		if ( $rows ) {
			$order->update_meta_data( self::META, $rows );
		} else {
			$order->delete_meta_data( self::META );
		}
		$order->save();
		return $rows;
	}

	/**
	 * Order actions: resend the «Completed order» email of a completed order.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order (WooCommerce 8.x+).
	 */
	public static function order_actions( $actions, $order = null ) {
		try {
			if ( ! is_array( $actions ) ) {
				return $actions;
			}
			if ( ! $order instanceof WC_Order ) {
				global $theorder;
				$order = $theorder instanceof WC_Order ? $theorder : null;
			}
			if ( $order instanceof WC_Order && $order->has_status( 'completed' ) ) {
				$actions[ self::ACTION ] = __( 'Ξαναστείλε το email «Ολοκληρωμένη παραγγελία» (με αριθμό αποστολής)', 'shipping-notes' );
			}
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
		return $actions;
	}

	/** Sends the «Completed order» email again. True when WooCommerce had the email. */
	public static function send_completed( WC_Order $order ): bool {
		$mailer = WC()->mailer();
		$emails = $mailer ? $mailer->get_emails() : array();
		$mail   = $emails['WC_Email_Customer_Completed_Order'] ?? null;
		if ( ! $mail instanceof WC_Email ) {
			return false;
		}
		$mail->trigger( $order->get_id(), $order );
		return true;
	}

	/**
	 * woocommerce_order_action_shn_resend_completed.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function resend( $order ): void {
		try {
			if ( $order instanceof WC_Order && current_user_can( 'manage_woocommerce' ) && $order->has_status( 'completed' ) ) {
				self::send_completed( $order );
			}
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}
}
