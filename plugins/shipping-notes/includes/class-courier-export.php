<?php
/**
 * SHN_Courier_Export — orders to a courier's desktop program as an Excel
 * file, and its voucher numbers back into the orders (1.7.0, module
 * «Courier (Excel)», off by default).
 *
 * Made for courier programs that import shipments from Excel with a
 * column template of their own (e.g. the AllOver Courier desktop program:
 * ΣΥ.ΔΕ.ΤΑ. → Εισαγωγή από Excel), so no voucher is typed by hand:
 *
 *  - Export: the open orders (processing, on hold) that ship with the
 *    carrier chosen in the settings (cx_carrier, the carrier of the
 *    order's shipping method in the tracking part, SHN_Tracking), as one
 *    .xlsx with fixed columns A–J and a header row: Recipient, Address,
 *    Area, Postcode, Mobile, Phone, Email, Reference No (= the order
 *    number), Cash on delivery (only for the payment methods in cx_cod),
 *    Comments (the customer's note, cx_note). From the module's tab (a
 *    list with check boxes) or as a bulk action of the orders list
 *    (classic and HPOS). An order without recipient, address, area,
 *    postcode or phone is not exported and is listed with what it lacks.
 *    Exported orders get the order meta _shn_cx_exported (time) and a
 *    note, so the list shows them as exported.
 *    The order screen (classic and HPOS) has a box with a «Download
 *    Excel» button for that one order (1.7.1), shown only for orders of
 *    the module's carrier; it lists what the order lacks instead.
 *  - Numbers back: the program's own Excel export (.xlsx or .csv) or rows
 *    copied from it and pasted. Each row is matched to an exported order
 *    by its order number (Reference No) and its voucher number is added
 *    to the tracking numbers of the order (meta _shn_tracking, with the
 *    module's carrier), so it reaches the customer in the «Completed
 *    order» email. A row whose order already has another number of that
 *    carrier is skipped, never overwritten. Optionally the matched orders
 *    are marked completed (WooCommerce then sends that email).
 *  - Ability shipping-notes/courier-export (read-only): the same file as
 *    base64, for a remote tool (e.g. Site Bridge's ability_run).
 *
 * The .xlsx is written and read here without any library (a stored zip
 * with the minimal SpreadsheetML parts; a zip reader with gzinflate), so
 * the module needs neither ZipArchive nor third-party code.
 *
 * Rules (Bible §11, §20): an off module loads no code (the bootstrap does
 * not require this file); admin only, manage_woocommerce and a nonce on
 * every action; the only writes are the order meta and notes above, from
 * the shop's own actions; uploads are size-limited and parsed as data.
 */

defined( 'ABSPATH' ) || exit;

final class SHN_Courier_Export {

	const META        = '_shn_cx_exported';
	const BULK        = 'shn_cx_export';
	const NONCE       = 'shn_courier';
	const NONCE_FIELD = 'shn_cx_nonce';
	const CAP         = 'manage_woocommerce';

	/** admin-post action of the order screen's download button (1.7.1). */
	const ORDER_ACTION = 'shn_cx_order';

	/** Most orders in one file and in the tab's list. */
	const MAX_ORDERS = 200;

	/** Largest upload (bytes) and largest unpacked part of an .xlsx. */
	const MAX_UPLOAD = 2097152;
	const MAX_PART   = 8388608;

	/** Most rows read back from one file or paste. */
	const MAX_ROWS = 2000;

	/** Days back the numbers are matched against exported orders. */
	const MATCH_DAYS = 120;

	public static function init(): void {
		if ( 'on' !== SHN_Settings::get()['cx_mode'] ) {
			return;
		}
		if ( is_admin() ) {
			foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
				add_filter( 'bulk_actions-' . $screen, array( __CLASS__, 'bulk_actions' ), 30 );
				add_filter( 'handle_bulk_actions-' . $screen, array( __CLASS__, 'handle_bulk' ), 10, 3 );
			}
			add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'order_box' ), 31, 2 );
			add_action( 'admin_post_' . self::ORDER_ACTION, array( __CLASS__, 'handle_order' ) );
		}
		add_action( 'wp_abilities_api_categories_init', array( 'SHN_Abilities', 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_ability' ) );
	}

	/* =====================================================================
	 * Data
	 * =================================================================== */

	/** The module's carrier { id, name, url } or null when none is chosen. */
	public static function carrier(): ?array {
		$id = SHN_Settings::get()['cx_carrier'];
		$c  = SHN_Tracking::carriers();
		return '' !== $id && isset( $c[ $id ] ) ? $c[ $id ] : null;
	}

	/** Header row of the file (columns A–J). */
	public static function headers(): array {
		return array( 'Επωνυμία', 'Διεύθυνση', 'Περιοχή', 'Τ.Κ.', 'Κινητό', 'Τηλέφωνο', 'Email', 'Reference No', 'Αντικαταβολή', 'Σχόλια' );
	}

	/** True when the order ships with the module's carrier. */
	public static function is_ours( WC_Order $order ): bool {
		$c = self::carrier();
		return null !== $c && SHN_Tracking::order_carrier( $order ) === $c['id'];
	}

	/** Open orders of the module's carrier, newest first. */
	public static function candidates(): array {
		if ( null === self::carrier() ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'status'       => array( 'processing', 'on-hold' ),
				'limit'        => self::MAX_ORDERS,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'type'         => 'shop_order',
				'date_created' => '>' . ( time() - 90 * DAY_IN_SECONDS ),
			)
		);
		$out    = array();
		foreach ( is_array( $orders ) ? $orders : array() as $o ) {
			if ( $o instanceof WC_Order && self::is_ours( $o ) ) {
				$out[] = $o;
			}
		}
		return $out;
	}

	/** One line of text: no tabs or line breaks, trimmed, at most $len. */
	private static function line( $v, int $len = 120 ): string {
		$v = is_scalar( $v ) ? (string) $v : '';
		$v = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $v ) ) );
		return mb_substr( $v, 0, $len );
	}

	/** Greek phone digits: '' or 10 digits (+30 / 0030 removed). */
	public static function phone( $v ): string {
		$d = preg_replace( '/\D/', '', is_scalar( $v ) ? (string) $v : '' );
		$d = (string) $d;
		if ( 14 === strlen( $d ) && 0 === strpos( $d, '0030' ) ) {
			$d = substr( $d, 4 );
		} elseif ( 12 === strlen( $d ) && 0 === strpos( $d, '30' ) ) {
			$d = substr( $d, 2 );
		}
		return strlen( $d ) >= 10 && strlen( $d ) <= 15 ? $d : '';
	}

	/**
	 * The row of an order: { cells (A–J), missing (labels) }. Shipping
	 * address first, billing address where it is empty.
	 */
	public static function row( WC_Order $order ): array {
		$ship = '' !== trim( (string) $order->get_shipping_address_1() );
		$get  = static function ( string $field ) use ( $order, $ship ) {
			$s = $ship && is_callable( array( $order, 'get_shipping_' . $field ) ) ? (string) $order->{'get_shipping_' . $field}() : '';
			$b = is_callable( array( $order, 'get_billing_' . $field ) ) ? (string) $order->{'get_billing_' . $field}() : '';
			return '' !== trim( $s ) ? $s : $b;
		};

		$name    = self::line( trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ), 80 );
		$company = self::line( $get( 'company' ), 80 );
		if ( '' !== $company ) {
			$name = '' !== $name ? $company . ' / ' . $name : $company;
		}
		$address = self::line( trim( $get( 'address_1' ) . ' ' . $get( 'address_2' ) ), 150 );
		$area    = self::line( $get( 'city' ), 60 );
		$zip     = self::line( preg_replace( '/\s+/', '', $get( 'postcode' ) ), 10 );

		$phones = array();
		foreach ( array( is_callable( array( $order, 'get_shipping_phone' ) ) ? $order->get_shipping_phone() : '', $order->get_billing_phone() ) as $p ) {
			$p = self::phone( $p );
			if ( '' !== $p && ! in_array( $p, $phones, true ) ) {
				$phones[] = $p;
			}
		}
		$mobile = '';
		$fixed  = '';
		foreach ( $phones as $p ) {
			if ( '' === $mobile && 0 === strpos( $p, '69' ) ) {
				$mobile = $p;
			} elseif ( '' === $fixed ) {
				$fixed = $p;
			}
		}

		$s   = SHN_Settings::get();
		$cod = in_array( (string) $order->get_payment_method(), $s['cx_cod'], true ) ? round( (float) $order->get_total(), 2 ) : '';

		$missing = array();
		if ( '' === $name ) {
			$missing[] = __( 'επωνυμία', 'shipping-notes' );
		}
		if ( '' === $address ) {
			$missing[] = __( 'διεύθυνση', 'shipping-notes' );
		}
		if ( '' === $area ) {
			$missing[] = __( 'περιοχή', 'shipping-notes' );
		}
		if ( '' === $zip ) {
			$missing[] = __( 'Τ.Κ.', 'shipping-notes' );
		}
		if ( '' === $mobile && '' === $fixed ) {
			$missing[] = __( 'τηλέφωνο', 'shipping-notes' );
		}

		return array(
			'cells'   => array(
				$name,
				$address,
				$area,
				$zip,
				$mobile,
				$fixed,
				self::line( $order->get_billing_email(), 100 ),
				(string) $order->get_order_number(),
				$cod,
				$s['cx_note'] ? self::line( $order->get_customer_note(), 200 ) : '',
			),
			'missing' => $missing,
		);
	}

	/**
	 * The file of the given orders: { name, bytes, orders (exported), skipped
	 * ( { order, missing } ) }. Orders of another carrier are skipped too.
	 */
	public static function build( array $orders ): array {
		$rows    = array( self::headers() );
		$done    = array();
		$skipped = array();
		foreach ( array_slice( $orders, 0, self::MAX_ORDERS ) as $o ) {
			if ( ! $o instanceof WC_Order ) {
				continue;
			}
			if ( ! self::is_ours( $o ) ) {
				$skipped[] = array(
					'order'   => $o,
					'missing' => array( __( 'άλλη μεταφορική', 'shipping-notes' ) ),
				);
				continue;
			}
			$r = self::row( $o );
			if ( $r['missing'] ) {
				$skipped[] = array(
					'order'   => $o,
					'missing' => $r['missing'],
				);
				continue;
			}
			$rows[] = $r['cells'];
			$done[] = $o;
		}
		$c = self::carrier();
		return array(
			'name'    => sanitize_file_name( ( $c ? $c['id'] : 'courier' ) . '-' . wp_date( 'Y-m-d-Hi' ) . '.xlsx' ),
			'bytes'   => count( $rows ) > 1 ? self::xlsx( $rows ) : '',
			'orders'  => $done,
			'skipped' => $skipped,
		);
	}

	/** Marks orders as exported (meta + note). */
	public static function mark( array $orders, string $file ): void {
		foreach ( $orders as $o ) {
			if ( ! $o instanceof WC_Order ) {
				continue;
			}
			$o->update_meta_data( self::META, time() );
			$o->save();
			/* translators: %s: file name */
			$o->add_order_note( sprintf( __( 'Shipping Notes: εξήχθη για το πρόγραμμα της μεταφορικής (%s).', 'shipping-notes' ), $file ) );
		}
	}

	/** Sends the file as a download and stops (admin POST / bulk action). */
	public static function send( array $built ): void {
		self::mark( $built['orders'], $built['name'] );
		self::remember_skipped( $built['skipped'] );
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . $built['name'] . '"' );
		header( 'Content-Length: ' . strlen( $built['bytes'] ) );
		echo $built['bytes']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary attachment.
		exit;
	}

	/** Skipped orders of the last export, shown on the next admin page. */
	private static function remember_skipped( array $skipped ): void {
		if ( ! $skipped ) {
			return;
		}
		$list = array();
		foreach ( array_slice( $skipped, 0, 50 ) as $s ) {
			$list[] = '#' . $s['order']->get_order_number() . ' (' . implode( ', ', $s['missing'] ) . ')';
		}
		set_transient( 'shn_cx_skip_' . get_current_user_id(), $list, 600 );
	}

	/** The skipped list of the last export, once. */
	public static function take_skipped(): array {
		$key  = 'shn_cx_skip_' . get_current_user_id();
		$list = get_transient( $key );
		if ( ! is_array( $list ) || ! $list ) {
			return array();
		}
		delete_transient( $key );
		return array_map( 'strval', $list );
	}

	/** Orders left out of the last export (shown on the next admin page). */
	public static function admin_notice(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$list = self::take_skipped();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
		$none = isset( $_GET['shn_cx_none'] );
		if ( ! $list && ! $none ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible"><p>';
		if ( $none ) {
			echo esc_html__( 'Shipping Notes: καμία από τις παραγγελίες δεν μπορεί να εξαχθεί για τη μεταφορική.', 'shipping-notes' ) . ' ';
		}
		if ( $list ) {
			echo esc_html__( 'Δεν μπήκαν στο αρχείο:', 'shipping-notes' ) . ' ' . esc_html( implode( '; ', $list ) );
		}
		echo '</p></div>';
	}

	/* =====================================================================
	 * Orders list bulk action (classic and HPOS)
	 * =================================================================== */

	public static function bulk_actions( $actions ) {
		$c = self::carrier();
		if ( is_array( $actions ) && $c && current_user_can( self::CAP ) ) {
			/* translators: %s: carrier name */
			$actions[ self::BULK ] = sprintf( __( 'Εξαγωγή για %s (Excel)', 'shipping-notes' ), $c['name'] );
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
		if ( self::BULK !== $action || ! current_user_can( self::CAP ) ) {
			return $redirect;
		}
		$orders = array();
		foreach ( array_slice( (array) $ids, 0, self::MAX_ORDERS ) as $id ) {
			$o = wc_get_order( absint( $id ) );
			if ( $o instanceof WC_Order && ! $o instanceof WC_Order_Refund ) {
				$orders[] = $o;
			}
		}
		$built = self::build( $orders );
		if ( '' === $built['bytes'] ) {
			self::remember_skipped( $built['skipped'] );
			return add_query_arg( 'shn_cx_none', 1, (string) $redirect );
		}
		self::send( $built );
		return $redirect;
	}

	/* =====================================================================
	 * Order screen box (classic and HPOS, 1.7.1)
	 * =================================================================== */

	/**
	 * Adds the box on the order screen when the order ships with the
	 * module's carrier.
	 *
	 * @param string           $screen Screen id or post type.
	 * @param WP_Post|WC_Order $object Order or its post.
	 */
	public static function order_box( $screen = '', $object = null ): void {
		if ( ! in_array( $screen, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object instanceof WP_Post ? $object->ID : 0 );
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund || ! $order->get_id() || ! self::is_ours( $order ) ) {
			return;
		}
		add_meta_box( 'shn-courier-export', __( 'Courier (Excel)', 'shipping-notes' ), array( __CLASS__, 'render_order_box' ), $screen, 'side', 'high' );
	}

	/**
	 * @param WP_Post|WC_Order $object Order or its post.
	 */
	public static function render_order_box( $object ): void {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object instanceof WP_Post ? $object->ID : 0 );
		$c     = self::carrier();
		if ( ! $order instanceof WC_Order || null === $c ) {
			return;
		}
		$row   = self::row( $order );
		$when  = (int) $order->get_meta( self::META );
		/* translators: %s: carrier name */
		$label = sprintf( __( 'Λήψη Excel (%s)', 'shipping-notes' ), $c['name'] );
		if ( $row['missing'] ) {
			echo '<p><button type="button" class="button" disabled="disabled">' . esc_html( $label ) . '</button></p>';
			/* translators: %s: missing fields */
			echo '<p class="shn-warn" style="color:#b32d2e">' . esc_html( sprintf( __( 'Λείπει: %s', 'shipping-notes' ), implode( ', ', $row['missing'] ) ) ) . '</p>';
			echo '<p class="description">' . esc_html__( 'Συμπλήρωσε τα στοιχεία της παραγγελίας και αποθήκευσέ την.', 'shipping-notes' ) . '</p>';
			return;
		}
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::ORDER_ACTION,
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			self::ORDER_ACTION . '_' . $order->get_id()
		);
		echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
		if ( $when ) {
			/* translators: %s: date and time */
			echo '<p class="description">' . esc_html( sprintf( __( 'Εξήχθη στις %s', 'shipping-notes' ), wp_date( 'j/n/Y H:i', $when ) ) ) . '</p>';
		}
	}

	/** Streams the .xlsx of one order (admin-post, nonce, manage_woocommerce). */
	public static function handle_order(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below with the order id.
		$id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		if ( ! $id || ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Δεν επιτρέπεται.', 'shipping-notes' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ORDER_ACTION . '_' . $id );
		$order = wc_get_order( $id );
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
			wp_die( esc_html__( 'Η παραγγελία δεν βρέθηκε.', 'shipping-notes' ), '', array( 'response' => 404 ) );
		}
		$built = self::build( array( $order ) );
		if ( '' === $built['bytes'] ) {
			self::remember_skipped( $built['skipped'] );
			wp_safe_redirect( add_query_arg( 'shn_cx_none', 1, $order->get_edit_order_url() ) );
			exit;
		}
		self::send( $built );
	}

	/* =====================================================================
	 * Numbers back
	 * =================================================================== */

	/**
	 * Rows (lists of cell strings) of pasted text or a .csv: the delimiter of
	 * each line is a tab when it has one, else ';', else ','.
	 */
	public static function parse_text( string $text ): array {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		$rows = array();
		foreach ( explode( "\n", (string) $text ) as $l ) {
			if ( '' === trim( $l ) ) {
				continue;
			}
			$sep    = false !== strpos( $l, "\t" ) ? "\t" : ( false !== strpos( $l, ';' ) ? ';' : ',' );
			$rows[] = array_map( 'strval', str_getcsv( $l, $sep, '"', '\\' ) );
			if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}
		}
		return $rows;
	}

	/**
	 * Matches rows to exported orders and adds their voucher numbers.
	 *
	 * @return array { added: [order => number], already, conflict, unknown (rows without an order) }
	 */
	public static function apply( array $rows, bool $complete = false ): array {
		$out = array(
			'added'    => array(),
			'already'  => array(),
			'conflict' => array(),
			'unknown'  => 0,
		);
		$c   = self::carrier();
		if ( null === $c ) {
			return $out;
		}
		$map = self::exported_map();

		// A header row names its columns: Reference No and the voucher.
		$ref_col = -1;
		$num_col = -1;
		foreach ( $rows as $i => $cells ) {
			$ref_col = -1;
			$num_col = -1;
			foreach ( $cells as $j => $cell ) {
				$h = mb_strtoupper( (string) preg_replace( '/[\s\.\-_]/u', '', (string) $cell ) );
				if ( -1 === $ref_col && false !== strpos( $h, 'REF' ) ) {
					$ref_col = $j;
				} elseif ( -1 === $num_col && ( false !== strpos( $h, 'ΣΥΔΕΤΑ' ) || false !== strpos( $h, 'VOUCHER' ) || false !== strpos( $h, 'AWB' ) ) && false === strpos( $h, 'REF' ) ) {
					$num_col = $j;
				}
			}
			if ( $ref_col >= 0 && $num_col >= 0 ) {
				$rows = array_slice( $rows, $i + 1 );
				break;
			}
			if ( $i >= 10 ) {
				break;
			}
		}
		if ( $ref_col < 0 || $num_col < 0 ) {
			$ref_col = -1;
			$num_col = -1;
		}

		$seen = array();
		foreach ( $rows as $cells ) {
			$order  = null;
			$ref_at = -1;
			if ( $ref_col >= 0 ) {
				$ref   = ltrim( trim( (string) ( $cells[ $ref_col ] ?? '' ) ), '#' );
				$order = $map[ $ref ] ?? null;
			} else {
				foreach ( $cells as $j => $cell ) {
					$ref = ltrim( trim( (string) $cell ), '#' );
					if ( '' !== $ref && isset( $map[ $ref ] ) ) {
						$order  = $map[ $ref ];
						$ref_at = $j;
						break;
					}
				}
			}
			if ( ! $order instanceof WC_Order ) {
				++$out['unknown'];
				continue;
			}
			$number = $num_col >= 0 ? SHN_Tracking::clean_number( $cells[ $num_col ] ?? '' ) : self::guess_number( $cells, $ref_at, $order );
			if ( '' === $number || isset( $seen[ $order->get_id() . '|' . $number ] ) ) {
				++$out['unknown'];
				continue;
			}
			$seen[ $order->get_id() . '|' . $number ] = true;

			$typed = SHN_Tracking::typed( $order );
			$label = '#' . $order->get_order_number();
			$clash = false;
			foreach ( $typed as $t ) {
				if ( $t['number'] === $number ) {
					$out['already'][] = $label;
					continue 2;
				}
				if ( $t['carrier'] === $c['id'] ) {
					$clash = true;
				}
			}
			if ( $clash || count( $typed ) >= SHN_Tracking::MAX_ROWS ) {
				$out['conflict'][] = $label;
				continue;
			}
			$typed[] = array(
				'carrier' => $c['id'],
				'number'  => $number,
			);
			SHN_Tracking::store( $order, $typed );
			/* translators: 1: carrier name, 2: tracking number */
			$order->add_order_note( sprintf( __( 'Shipping Notes: αριθμός αποστολής %1$s από το αρχείο της μεταφορικής: %2$s', 'shipping-notes' ), $c['name'], $number ) );
			if ( $complete && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
				$order->update_status( 'completed' );
			}
			$out['added'][ $label ] = $number;
		}
		return $out;
	}

	/**
	 * A voucher number in a row without a header: the first cell that is a
	 * code of letters/digits/dashes with at least 6 digits and is not the
	 * order number, a phone of the order or a date.
	 */
	private static function guess_number( array $cells, int $ref_at, WC_Order $order ): string {
		$phones = array_filter( array( self::phone( $order->get_billing_phone() ), self::phone( is_callable( array( $order, 'get_shipping_phone' ) ) ? $order->get_shipping_phone() : '' ) ) );
		foreach ( $cells as $j => $cell ) {
			$raw = strtoupper( trim( (string) $cell ) );
			if ( $j === $ref_at || ! preg_match( '/^[A-Z0-9\-]{6,40}$/', $raw ) || preg_match_all( '/\d/', $raw ) < 6 ) {
				continue;
			}
			if ( in_array( self::phone( $raw ), $phones, true ) || $raw === (string) $order->get_order_number() ) {
				continue;
			}
			return SHN_Tracking::clean_number( $raw );
		}
		return '';
	}

	/** Order number => order, for orders exported in the last MATCH_DAYS days. */
	private static function exported_map(): array {
		$orders = wc_get_orders(
			array(
				'limit'        => 500,
				'type'         => 'shop_order',
				'status'       => array_keys( wc_get_order_statuses() ),
				'date_created' => '>' . ( time() - self::MATCH_DAYS * DAY_IN_SECONDS ),
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- few orders, admin action.
					array(
						'key'     => self::META,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$map    = array();
		foreach ( is_array( $orders ) ? $orders : array() as $o ) {
			if ( $o instanceof WC_Order && $o->get_meta( self::META ) ) {
				$map[ (string) $o->get_order_number() ] = $o;
			}
		}
		return $map;
	}

	/* =====================================================================
	 * Ability (read-only)
	 * =================================================================== */

	public static function register_ability(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			'shipping-notes/courier-export',
			array(
				'label'               => 'Shipping Notes: courier Excel file',
				'description'         => 'The .xlsx file for the courier\'s desktop program (columns: recipient, address, area, postcode, mobile, phone, email, Reference No = order number, cash on delivery, comments; header row), as base64. order_ids = the orders (default: the open orders of the module\'s carrier not exported yet). Orders of another carrier or without address, area, postcode or phone are listed in skipped. Changes nothing (the orders are not marked as exported).',
				'category'            => SHN_Abilities::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'order_ids' => array(
							'type'     => 'array',
							'maxItems' => self::MAX_ORDERS,
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
					),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'ability_export' ),
				'permission_callback' => static function () {
					return current_user_can( self::CAP );
				},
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

	/** @return array|WP_Error */
	public static function ability_export( $in = null ) {
		$c = self::carrier();
		if ( null === $c ) {
			return new WP_Error( 'shn_no_carrier', 'No carrier is chosen in the Courier (Excel) settings.' );
		}
		$ids = is_array( $in ) && isset( $in['order_ids'] ) && is_array( $in['order_ids'] ) ? $in['order_ids'] : null;
		if ( null === $ids ) {
			$orders = array_values(
				array_filter(
					self::candidates(),
					static function ( $o ) {
						return ! $o->get_meta( self::META );
					}
				)
			);
		} else {
			$orders = array();
			foreach ( $ids as $id ) {
				$o = wc_get_order( absint( $id ) );
				if ( $o instanceof WC_Order && ! $o instanceof WC_Order_Refund ) {
					$orders[] = $o;
				}
			}
		}
		$built = self::build( $orders );
		return array(
			'carrier'     => $c['id'],
			'file_name'   => $built['name'],
			'xlsx_base64' => '' === $built['bytes'] ? '' : base64_encode( $built['bytes'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary file in JSON.
			'orders'      => array_map(
				static function ( $o ) {
					return array(
						'order_id'     => $o->get_id(),
						'order_number' => (string) $o->get_order_number(),
					);
				},
				$built['orders']
			),
			'skipped'     => array_map(
				static function ( $s ) {
					return array(
						'order_id'     => $s['order']->get_id(),
						'order_number' => (string) $s['order']->get_order_number(),
						'missing'      => $s['missing'],
					);
				},
				$built['skipped']
			),
		);
	}

	/* =====================================================================
	 * .xlsx writer and reader (no library)
	 * =================================================================== */

	/** Column letter of a 0-based index (A–Z, AA–…). */
	private static function col( int $i ): string {
		$s = '';
		for ( $i++; $i > 0; $i = intdiv( $i - 1, 26 ) ) {
			$s = chr( 65 + ( $i - 1 ) % 26 ) . $s;
		}
		return $s;
	}

	private static function xml( string $v ): string {
		// Characters XML 1.0 does not allow are dropped.
		$v = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $v );
		return htmlspecialchars( $v, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/** An .xlsx of rows: strings as shared strings, numbers (float/int) as numbers. */
	public static function xlsx( array $rows ): string {
		$strings = array();
		$index   = array();
		$sheet   = '';
		foreach ( array_values( $rows ) as $r => $cells ) {
			$sheet .= '<row r="' . ( $r + 1 ) . '">';
			foreach ( array_values( $cells ) as $c => $v ) {
				$ref = self::col( $c ) . ( $r + 1 );
				if ( is_int( $v ) || is_float( $v ) ) {
					$sheet .= '<c r="' . $ref . '"><v>' . self::xml( (string) $v ) . '</v></c>';
					continue;
				}
				$v = (string) $v;
				if ( '' === $v ) {
					continue;
				}
				if ( ! isset( $index[ $v ] ) ) {
					$index[ $v ] = count( $strings );
					$strings[]   = $v;
				}
				$sheet .= '<c r="' . $ref . '" t="s"><v>' . $index[ $v ] . '</v></c>';
			}
			$sheet .= '</row>';
		}
		$sst = '';
		foreach ( $strings as $s ) {
			$sst .= '<si><t xml:space="preserve">' . self::xml( $s ) . '</t></si>';
		}
		$head  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
		$ns    = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$rel   = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
		$parts = array(
			'[Content_Types].xml'        => $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
			'_rels/.rels'                => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
			'xl/workbook.xml'            => $head . '<workbook xmlns="' . $ns . '" xmlns:r="' . $rel . '"><sheets><sheet name="Orders" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $rel . '/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>',
			'xl/styles.xml'              => $head . '<styleSheet xmlns="' . $ns . '"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
			'xl/sharedStrings.xml'       => $head . '<sst xmlns="' . $ns . '" count="' . count( $strings ) . '" uniqueCount="' . count( $strings ) . '">' . $sst . '</sst>',
			'xl/worksheets/sheet1.xml'   => $head . '<worksheet xmlns="' . $ns . '"><sheetData>' . $sheet . '</sheetData></worksheet>',
		);
		return self::zip( $parts );
	}

	/** A zip of name => bytes, stored (no compression). */
	private static function zip( array $files ): string {
		$data    = '';
		$central = '';
		$dt      = getdate();
		$time    = ( $dt['hours'] << 11 ) | ( $dt['minutes'] << 5 ) | intdiv( $dt['seconds'], 2 );
		$date    = ( ( $dt['year'] - 1980 ) << 9 ) | ( $dt['mon'] << 5 ) | $dt['mday'];
		foreach ( $files as $name => $bytes ) {
			$name     = (string) $name;
			$crc      = crc32( $bytes );
			$len      = strlen( $bytes );
			$offset   = strlen( $data );
			$data    .= pack( 'VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $time, $date, $crc, $len, $len, strlen( $name ), 0 ) . $name . $bytes;
			$central .= pack( 'VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $time, $date, $crc, $len, $len, strlen( $name ), 0, 0, 0, 0, 0, $offset ) . $name;
		}
		return $data . $central . pack( 'VvvvvVVv', 0x06054b50, 0, 0, count( $files ), count( $files ), strlen( $central ), strlen( $data ), 0 );
	}

	/** The parts of a zip: name => bytes (stored or deflated), size-limited. */
	public static function unzip( string $zip ): array {
		$out = array();
		$eocd = strrpos( $zip, "PK\x05\x06" );
		if ( false === $eocd || strlen( $zip ) < $eocd + 22 ) {
			return $out;
		}
		$e   = unpack( 'vdisk/vcdisk/ventries/vtotal/Vsize/Voffset', substr( $zip, $eocd + 4, 16 ) );
		$pos = (int) $e['offset'];
		for ( $i = 0; $i < (int) $e['total'] && $i < 200; $i++ ) {
			if ( "PK\x01\x02" !== substr( $zip, $pos, 4 ) ) {
				break;
			}
			$h    = unpack( 'vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/vint/Vext/Voffset', substr( $zip, $pos + 4, 42 ) );
			$name = substr( $zip, $pos + 46, (int) $h['nlen'] );
			$pos += 46 + (int) $h['nlen'] + (int) $h['elen'] + (int) $h['clen'];
			if ( (int) $h['usize'] > self::MAX_PART || "PK\x03\x04" !== substr( $zip, (int) $h['offset'], 4 ) ) {
				continue;
			}
			$l     = unpack( 'vnlen/velen', substr( $zip, (int) $h['offset'] + 26, 4 ) );
			$start = (int) $h['offset'] + 30 + (int) $l['nlen'] + (int) $l['elen'];
			$raw   = substr( $zip, $start, (int) $h['csize'] );
			if ( 0 === (int) $h['method'] ) {
				$out[ $name ] = $raw;
			} elseif ( 8 === (int) $h['method'] && function_exists( 'gzinflate' ) ) {
				$bytes = @gzinflate( $raw, self::MAX_PART ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken part is skipped.
				if ( false !== $bytes ) {
					$out[ $name ] = $bytes;
				}
			}
		}
		return $out;
	}

	/** Rows of the first worksheet of an .xlsx (cell strings; empty cells ''). */
	public static function read_xlsx( string $bytes ): array {
		$parts = self::unzip( $bytes );
		$names = array_values( array_filter( array_keys( $parts ), static function ( $n ) {
			return (bool) preg_match( '#^xl/worksheets/sheet\d+\.xml$#', $n );
		} ) );
		natsort( $names );
		$names = array_values( $names );
		if ( ! $names || ! function_exists( 'simplexml_load_string' ) ) {
			return array();
		}
		$prev   = libxml_use_internal_errors( true );
		$shared = array();
		if ( isset( $parts['xl/sharedStrings.xml'] ) ) {
			$sst = simplexml_load_string( $parts['xl/sharedStrings.xml'], 'SimpleXMLElement', LIBXML_NONET );
			if ( $sst ) {
				foreach ( $sst->si as $si ) {
					$t = '';
					if ( isset( $si->t ) ) {
						$t = (string) $si->t;
					}
					foreach ( $si->r as $run ) {
						$t .= (string) $run->t;
					}
					$shared[] = $t;
				}
			}
		}
		$sheet = simplexml_load_string( $parts[ $names[0] ], 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $prev );
		$rows = array();
		if ( ! $sheet || ! isset( $sheet->sheetData ) ) {
			return $rows;
		}
		foreach ( $sheet->sheetData->row as $row ) {
			$cells = array();
			foreach ( $row->c as $c ) {
				$ref = (string) $c['r'];
				$at  = count( $cells );
				if ( preg_match( '/^([A-Z]+)/', $ref, $m ) ) {
					$at = 0;
					foreach ( str_split( $m[1] ) as $ch ) {
						$at = $at * 26 + ( ord( $ch ) - 64 );
					}
					--$at;
				}
				if ( $at > 100 ) {
					continue;
				}
				$type = (string) $c['t'];
				if ( 's' === $type ) {
					$v = $shared[ (int) $c->v ] ?? '';
				} elseif ( 'inlineStr' === $type ) {
					$v = (string) $c->is->t;
				} else {
					$v = (string) $c->v;
					// Whole numbers stored as floats (e.g. 1.234567E+10) back to digits.
					if ( is_numeric( $v ) && false !== stripos( $v, 'e' ) ) {
						$v = number_format( (float) $v, 0, '', '' );
					} elseif ( preg_match( '/^\d+\.0+$/', $v ) ) {
						$v = (string) strstr( $v, '.', true );
					}
				}
				$cells = $cells + array_fill( 0, $at + 1, '' );
				$cells[ $at ] = $v;
			}
			ksort( $cells );
			$rows[] = array_values( $cells );
			if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}
		}
		return $rows;
	}
}
