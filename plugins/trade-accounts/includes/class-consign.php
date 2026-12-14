<?php
/**
 * TRA_Consign — module "consign": books given to a trade account on
 * consignment (παρακαταθήκη), from delivery to settlement and payment.
 *
 * One consignment = one bookstore (a trade account), the day the books were
 * given, a settle-by date, lines (product, copies, unit price) and its
 * history. Stored as a private post type tra_consignment (never public,
 * no admin screen of its own: the Consignments tab of Trade Accounts) with:
 *  - post meta _trc          the record (array, see blank())
 *  - post meta _trc_account  the account's user id (index)
 *  - post meta _trc_state    open | closed (index)
 *  - post meta _trc_due      settle-by date Y-m-d (index)
 *
 * Money is counted only when it is collected (Christos, 11/11/2026):
 *  - giving books is not a sale: copies leave the shop's stock (products
 *    that manage stock), nothing reaches orders, Revenue Splitter, the
 *    Production Ledger or reports;
 *  - a settlement («Εκκαθάριση»: the bookstore sold X, returns Y) makes an
 *    ordinary WooCommerce order for the X copies only, at the price of the
 *    delivery, in status «Σε αναμονή» (on-hold), which Revenue Splitter
 *    does not count (it counts completed and processing); the Y copies go
 *    back to stock;
 *  - «Εισπράχθηκε» completes that order: only then do Revenue Splitter,
 *    the Production Ledger and Store Pulse count it. Completing the order
 *    from the WooCommerce orders screen does the same; cancelling it puts
 *    its copies back as still at the bookstore.
 *  - «Είσπραξη ποσού» (1.6.0, for bookstores that pay round sums now and
 *    then, Christos 13/11/2026): an amount the bookstore paid is shared
 *    among all its sold, not yet paid copies, in proportion to their value
 *    (largest remainder to the cent). It makes one completed order with a
 *    line per title for its share (item meta _tra_part = 1), so Revenue
 *    Splitter splits it to the creators by their percentages; the line's
 *    quantity is the copies the payment completes (0 when it only pays a
 *    part of a copy: Revenue Splitter, Store Pulse and the Production
 *    Ledger count a _tra_part line with 0 copies as money only). A
 *    settlement order paid in full this way is cancelled (its stock flag
 *    cleared first, no e-mail), as its money now lives in the payment
 *    orders.
 *
 * Settlement orders never touch stock again (their copies left at
 * delivery: the order is marked as stock-reduced), send the shop no «new
 * order» e-mail and the bookstore no order e-mail, also when completed
 * from the orders screen, unless the setting c_mail is on (the «completed»
 * e-mail when the money is collected).
 *
 * Stock follows each product's current setting: a delivery reduces the
 * stock of products that manage stock, a return increases it. A product
 * without stock management is recorded the same way, with no stock change.
 *
 * Amounts are integer cents, VAT included, like the shop's prices
 * (Bible §20). Dates are local dates Y-m-d.
 *
 * Read by orOS (REST GET /wc/v3/tra/consignments, WooCommerce REST keys
 * with read access, manage_woocommerce) and by Revenue Splitter's author
 * portal (tra_consignment_lines(), and from 1.8.0 tra_consignment_summary():
 * per title and bookstore given, sold, returned, on the shelf, collected and
 * owed, also as of a past date for the monthly statement).
 *
 * 1.8.0 (Christos 16/11/2026): every settlement order and every «Είσπραξη
 * ποσού» order carries the Revenue Splitter channel «Παρακαταθήκες» (order
 * meta _rs_channel, RS_Checkout::CHANNEL_META) and the bookstore's name
 * (order meta _tra_store), so the author portal labels the money as a
 * receipt from that bookstore instead of a plain sale. Labels only: the
 * channel changes no amount and no share. Orders made before 1.8.0 get the
 * same two meta from the ability consignment-meta-fix (dry run first, a
 * backup of the old values, never amounts). Returns are dated from 1.8.0
 * (record key «rets»); older returns count as made before any date asked.
 */

defined( 'ABSPATH' ) || exit;

final class TRA_Consign {

	const CPT       = 'tra_consignment';
	const META      = '_trc';
	const ORDER_META = '_tra_consignment';
	const PAY_META  = '_tra_consignment_pay';
	const PART_META = '_tra_part';
	/** 1.8.0: a payment line's share in cents (exact, for summaries as of a date). */
	const SHARE_META = '_tra_share_c';
	/** 1.8.0: the bookstore's name on settlement and payment orders. */
	const STORE_META = '_tra_store';
	/** 1.8.0: Revenue Splitter's order meta for the sales channel (RS_Checkout::CHANNEL_META). */
	const RS_CHANNEL_META = '_rs_channel';
	/** 1.8.0: the channel of consignment money in Revenue Splitter. */
	const CHANNEL = 'Παρακαταθήκες';
	/** 1.8.0: backup of the meta replaced by consignment-meta-fix. */
	const FIX_BACKUP = 'tra_meta_fix_backup';
	const MAX_LINES = 60;
	const MAX_QTY   = 9999;

	/** @var bool True while this class completes an order (no loop through the status hook). */
	private static $busy = false;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_completed' ), 20, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'on_cancelled' ), 20, 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		foreach ( array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order' ) as $mail ) {
			add_filter( 'woocommerce_email_enabled_' . $mail, array( __CLASS__, 'mail_enabled' ), 99, 3 );
		}
		if ( is_admin() ) {
			add_action( 'woocommerce_product_options_stock_status', array( __CLASS__, 'product_box' ) );
		}
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_item_meta' ) );
	}

	/** 1.8.0: the exact share of a payment line is internal data. */
	public static function hide_item_meta( $keys ): array {
		$keys   = is_array( $keys ) ? $keys : array();
		$keys[] = self::SHARE_META;
		return $keys;
	}

	/**
	 * 1.8.0: the channel «Παρακαταθήκες» and the bookstore's name on a
	 * settlement or payment order (meta only, not saved here).
	 */
	private static function stamp( WC_Order $order, int $uid ): void {
		$order->update_meta_data( self::RS_CHANNEL_META, self::CHANNEL );
		$order->update_meta_data( self::STORE_META, self::account_name( $uid ) );
	}

	public static function register(): void {
		register_post_type(
			self::CPT,
			array(
				'label'               => 'Trade consignments',
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				// Shop staff only (1.6.1): every post capability maps to manage_woocommerce.
				'capabilities'        => array_fill_keys(
					array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts', 'read' ),
					'manage_woocommerce'
				),
				'map_meta_cap'        => false,
			)
		);
	}

	/* =====================================================================
	 * Record
	 * =================================================================== */

	private static function blank(): array {
		return array(
			'v'       => 1,
			'account' => 0,
			'given'   => '',
			'due'     => '',
			'doc'     => '',
			'note'    => '',
			'lines'   => array(),
			'orders'  => array(),
			'log'     => array(),
		);
	}

	/** Today as a local date Y-m-d. */
	public static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	/** A valid Y-m-d date, or ''. */
	public static function date( string $d ): string {
		$d = trim( $d );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}
		return $d;
	}

	/** A date plus a number of days. */
	public static function add_days( string $d, int $days ): string {
		$t = strtotime( $d . ' 12:00:00 UTC' );
		return false === $t ? '' : gmdate( 'Y-m-d', $t + $days * DAY_IN_SECONDS );
	}

	/** Cents from a decimal string ("12,50", "12.5") or number; null when not a price. */
	public static function cents( $v ): ?int {
		if ( is_int( $v ) || is_float( $v ) ) {
			return $v < 0 ? null : (int) round( $v * 100 );
		}
		$v = str_replace( array( ' ', '€' ), '', str_replace( ',', '.', trim( (string) $v ) ) );
		if ( '' === $v || ! is_numeric( $v ) || (float) $v < 0 ) {
			return null;
		}
		return (int) round( (float) $v * 100 );
	}

	/** Cents as a decimal string with the shop's decimals. */
	public static function money( int $c ): string {
		return number_format( $c / 100, wc_get_price_decimals(), '.', '' );
	}

	/** The record of a consignment, or null. */
	private static function raw( int $id ): ?array {
		$p = get_post( $id );
		if ( ! $p instanceof WP_Post || self::CPT !== $p->post_type || 'trash' === $p->post_status ) {
			return null;
		}
		$r = get_post_meta( $id, self::META, true );
		return is_array( $r ) ? array_merge( self::blank(), $r ) : null;
	}

	private static function store( int $id, array $r ): void {
		// 1.13.0: the local date the last copy came back or was sold; a
		// consignment that opens again (cancelled order, correction) loses it.
		if ( self::open_qty( $r ) > 0 ) {
			unset( $r['closed'] );
		} elseif ( '' === (string) ( $r['closed'] ?? '' ) ) {
			$r['closed'] = self::today();
		}
		update_post_meta( $id, self::META, $r );
		update_post_meta( $id, '_trc_account', (int) $r['account'] );
		update_post_meta( $id, '_trc_state', self::open_qty( $r ) > 0 ? 'open' : 'closed' );
		update_post_meta( $id, '_trc_due', (string) $r['due'] );
	}

	private static function log( array &$r, string $action, string $text ): void {
		$r['log'][] = array(
			't' => time(),
			'u' => get_current_user_id(),
			'a' => $action,
			'd' => mb_substr( $text, 0, 500 ),
		);
		if ( count( $r['log'] ) > 200 ) {
			$r['log'] = array_slice( $r['log'], -200 );
		}
	}

	/** Copies still at the bookstore. */
	private static function open_qty( array $r ): int {
		$n = 0;
		foreach ( $r['lines'] as $l ) {
			$n += max( 0, (int) $l['q'] - (int) $l['sold'] - (int) $l['ret'] );
		}
		return $n;
	}

	/** The account's name for people: company, else display name. */
	public static function account_name( int $uid ): string {
		$company = (string) get_user_meta( $uid, 'billing_company', true );
		if ( '' !== $company ) {
			return $company;
		}
		$u = get_userdata( $uid );
		return $u instanceof WP_User ? (string) $u->display_name : '#' . $uid;
	}

	/** The default unit price (cents, VAT included) of a product for an account. */
	public static function default_price( WC_Product $product, int $uid ): ?int {
		$discount = TRA_Accounts::discount( $uid );
		$price    = TRA_Scope::trade_price( $product, $discount );
		return null === $price ? null : self::cents( $price );
	}

	/* =====================================================================
	 * Changes
	 * =================================================================== */

	/**
	 * A new consignment. $in: account (user id of a trade account), given
	 * (Y-m-d, default today), due (Y-m-d, default given + c_days), doc
	 * (delivery note number), note, lines: list of {product, qty, price}
	 * (price as a decimal string or cents in price_c; empty = the account's
	 * trade price). Copies leave the stock of products that manage stock.
	 *
	 * @return int|WP_Error Consignment id.
	 */
	public static function create( array $in ) {
		$uid = isset( $in['account'] ) ? (int) $in['account'] : 0;
		if ( $uid <= 0 || ! TRA_Accounts::is_trade( $uid ) ) {
			return new WP_Error( 'trc_account', __( 'Διάλεξε λογαριασμό χονδρικής (βιβλιοπωλείο).', 'trade-accounts' ) );
		}
		$given = isset( $in['given'] ) && '' !== (string) $in['given'] ? self::date( (string) $in['given'] ) : self::today();
		if ( '' === $given ) {
			return new WP_Error( 'trc_date', __( 'Η ημερομηνία παράδοσης δεν είναι έγκυρη.', 'trade-accounts' ) );
		}
		$due = isset( $in['due'] ) && '' !== (string) $in['due'] ? self::date( (string) $in['due'] ) : self::add_days( $given, (int) TRA_Settings::get()['c_days'] );
		if ( '' === $due || $due < $given ) {
			return new WP_Error( 'trc_due', __( 'Η προθεσμία εκκαθάρισης δεν είναι έγκυρη (πρέπει να είναι μετά την παράδοση).', 'trade-accounts' ) );
		}

		$lines = array();
		foreach ( isset( $in['lines'] ) && is_array( $in['lines'] ) ? $in['lines'] : array() as $l ) {
			if ( ! is_array( $l ) ) {
				continue;
			}
			$pid = isset( $l['product'] ) ? (int) $l['product'] : 0;
			$qty = isset( $l['qty'] ) ? (int) $l['qty'] : 0;
			if ( $pid <= 0 && $qty <= 0 ) {
				continue; // An empty row of the form.
			}
			$product = $pid > 0 ? wc_get_product( $pid ) : null;
			if ( ! $product instanceof WC_Product || $product->is_type( array( 'variable', 'grouped', 'external' ) ) ) {
				/* translators: %d: product id */
				return new WP_Error( 'trc_product', sprintf( __( 'Το προϊόν #%d δεν υπάρχει ή δεν είναι απλό προϊόν.', 'trade-accounts' ), $pid ) );
			}
			if ( $qty < 1 || $qty > self::MAX_QTY ) {
				/* translators: %s: product name */
				return new WP_Error( 'trc_qty', sprintf( __( 'Τα τεμάχια του «%s» πρέπει να είναι από 1 έως 9999.', 'trade-accounts' ), $product->get_name() ) );
			}
			if ( isset( $lines[ $pid ] ) ) {
				/* translators: %s: product name */
				return new WP_Error( 'trc_dup', sprintf( __( 'Το «%s» υπάρχει δύο φορές: βάλε όλα τα τεμάχια σε μία γραμμή.', 'trade-accounts' ), $product->get_name() ) );
			}
			$price = null;
			if ( isset( $l['price_c'] ) && is_numeric( $l['price_c'] ) && (int) $l['price_c'] >= 0 ) {
				$price = (int) $l['price_c'];
			} elseif ( isset( $l['price'] ) && '' !== trim( (string) $l['price'] ) ) {
				$price = self::cents( (string) $l['price'] );
				if ( null === $price ) {
					/* translators: %s: product name */
					return new WP_Error( 'trc_price', sprintf( __( 'Η τιμή του «%s» δεν είναι έγκυρη.', 'trade-accounts' ), $product->get_name() ) );
				}
			}
			if ( null === $price ) {
				$price = self::default_price( $product, $uid );
			}
			if ( null === $price ) {
				/* translators: %s: product name */
				return new WP_Error( 'trc_price', sprintf( __( 'Το «%s» δεν έχει τιμή: γράψε την τιμή μονάδας.', 'trade-accounts' ), $product->get_name() ) );
			}
			$lines[ $pid ] = array(
				'p'     => $pid,
				'name'  => $product->get_name(),
				'isbn'  => self::isbn( $product ),
				'q'     => $qty,
				'pc'    => $price,
				'sold'  => 0,
				'ret'   => 0,
				'stock' => $product->managing_stock(),
			);
		}
		if ( ! $lines ) {
			return new WP_Error( 'trc_lines', __( 'Πρόσθεσε τουλάχιστον έναν τίτλο με τεμάχια.', 'trade-accounts' ) );
		}
		if ( count( $lines ) > self::MAX_LINES ) {
			return new WP_Error( 'trc_lines', __( 'Πάρα πολλές γραμμές σε μία παρακαταθήκη (έως 60).', 'trade-accounts' ) );
		}

		$name = self::account_name( $uid );
		$id   = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'post_title'  => $name . ' · ' . $given,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$id = (int) $id;

		$r            = self::blank();
		$r['account'] = $uid;
		$r['given']   = $given;
		$r['due']     = $due;
		$r['doc']     = isset( $in['doc'] ) ? mb_substr( sanitize_text_field( (string) $in['doc'] ), 0, 60 ) : '';
		$r['note']    = isset( $in['note'] ) ? mb_substr( sanitize_textarea_field( (string) $in['note'] ), 0, 2000 ) : '';
		$r['lines']   = array_values( $lines );

		$moved = array();
		foreach ( $r['lines'] as $l ) {
			if ( $l['stock'] ) {
				$product = wc_get_product( $l['p'] );
				if ( $product instanceof WC_Product ) {
					wc_update_product_stock( $product, (int) $l['q'], 'decrease' );
					$moved[] = $l['name'] . ' −' . $l['q'];
				}
			}
		}
		$total = 0;
		$count = 0;
		foreach ( $r['lines'] as $l ) {
			$total += $l['pc'] * $l['q'];
			$count += $l['q'];
		}
		self::log(
			$r,
			'give',
			/* translators: 1: copies, 2: amount, 3: stock changes */
			sprintf( __( 'Παράδοση %1$d τεμαχίων, αξία %2$s. Απόθεμα: %3$s', 'trade-accounts' ), $count, self::money( $total ), $moved ? implode( ', ', $moved ) : __( 'χωρίς αλλαγή (χωρίς διαχείριση αποθέματος)', 'trade-accounts' ) )
		);
		self::store( $id, $r );

		/**
		 * After a consignment is recorded.
		 *
		 * @param int   $id Consignment id.
		 * @param array $c  The consignment as get() answers it.
		 */
		do_action( 'tra_consignment_created', $id, self::get( $id ) );
		return $id;
	}

	/**
	 * A settlement: per product, copies sold and copies returned. Sold
	 * copies become one on-hold order; returned ones go back to stock.
	 *
	 * @param array  $sold product id => copies sold.
	 * @param array  $ret  product id => copies returned.
	 * @param string $date Y-m-d of the settlement (default today).
	 * @return array|WP_Error {order: int (0 when nothing sold), open: int}.
	 */
	public static function settle( int $id, array $sold, array $ret, string $date = '' ) {
		$r = self::raw( $id );
		if ( null === $r ) {
			return new WP_Error( 'trc_none', __( 'Η παρακαταθήκη δεν βρέθηκε.', 'trade-accounts' ) );
		}
		$date = '' !== $date ? self::date( $date ) : self::today();
		if ( '' === $date ) {
			return new WP_Error( 'trc_date', __( 'Η ημερομηνία εκκαθάρισης δεν είναι έγκυρη.', 'trade-accounts' ) );
		}

		$sell = array();
		$back = array();
		foreach ( $r['lines'] as $l ) {
			$pid  = (int) $l['p'];
			$open = (int) $l['q'] - (int) $l['sold'] - (int) $l['ret'];
			$s    = isset( $sold[ $pid ] ) ? max( 0, (int) $sold[ $pid ] ) : 0;
			$b    = isset( $ret[ $pid ] ) ? max( 0, (int) $ret[ $pid ] ) : 0;
			if ( $s + $b > $open ) {
				/* translators: 1: product name, 2: copies still at the bookstore */
				return new WP_Error( 'trc_over', sprintf( __( 'Στο «%1$s» έμειναν %2$d τεμάχια στο βιβλιοπωλείο: πουλημένα και επιστροφές δεν μπορούν να είναι περισσότερα.', 'trade-accounts' ), $l['name'], $open ) );
			}
			if ( $s > 0 ) {
				$sell[ $pid ] = $s;
			}
			if ( $b > 0 ) {
				$back[ $pid ] = $b;
			}
		}
		if ( ! $sell && ! $back ) {
			return new WP_Error( 'trc_empty', __( 'Γράψε πόσα πουλήθηκαν ή επιστράφηκαν.', 'trade-accounts' ) );
		}

		$order_id = 0;
		if ( $sell ) {
			$order_id = self::make_order( $id, $r, $sell, $date );
			if ( is_wp_error( $order_id ) ) {
				return $order_id;
			}
		}

		$moved = array();
		if ( $back ) {
			// 1.8.0: dated returns, for summaries as of a past date.
			$r['rets']   = isset( $r['rets'] ) && is_array( $r['rets'] ) ? $r['rets'] : array();
			$r['rets'][] = array(
				'date'  => $date,
				'lines' => $back,
			);
		}
		foreach ( $r['lines'] as $i => $l ) {
			$pid = (int) $l['p'];
			if ( isset( $sell[ $pid ] ) ) {
				$r['lines'][ $i ]['sold'] = (int) $l['sold'] + $sell[ $pid ];
			}
			if ( isset( $back[ $pid ] ) ) {
				$r['lines'][ $i ]['ret'] = (int) $l['ret'] + $back[ $pid ];
				$product                 = wc_get_product( $pid );
				if ( $product instanceof WC_Product && $product->managing_stock() ) {
					wc_update_product_stock( $product, $back[ $pid ], 'increase' );
					$moved[] = $l['name'] . ' +' . $back[ $pid ];
				}
			}
		}

		$parts = array();
		if ( $sell ) {
			/* translators: 1: copies, 2: order number */
			$parts[] = sprintf( __( 'πουλήθηκαν %1$d (παραγγελία #%2$d, σε αναμονή μέχρι την είσπραξη)', 'trade-accounts' ), array_sum( $sell ), $order_id );
		}
		if ( $back ) {
			/* translators: %d: copies */
			$parts[] = sprintf( __( 'επιστράφηκαν %d', 'trade-accounts' ), array_sum( $back ) );
		}
		if ( $moved ) {
			/* translators: %s: stock changes */
			$parts[] = sprintf( __( 'απόθεμα %s', 'trade-accounts' ), implode( ', ', $moved ) );
		}
		/* translators: 1: date, 2: what happened */
		self::log( $r, 'settle', sprintf( __( 'Εκκαθάριση %1$s: %2$s.', 'trade-accounts' ), $date, implode( ', ', $parts ) ) );
		if ( 0 === self::open_qty( $r ) ) {
			$r['closed'] = $date; // 1.13.0: the settlement's own date, also when back-dated.
		}
		self::store( $id, $r );

		do_action( 'tra_consignment_settled', $id, self::get( $id ), $order_id );
		return array(
			'order' => (int) $order_id,
			'open'  => self::open_qty( $r ),
		);
	}

	/**
	 * The settlement order: the sold copies at the delivery's price, for
	 * the account, on-hold, stock already reduced, no e-mails.
	 *
	 * @return int|WP_Error
	 */
	private static function make_order( int $id, array &$r, array $sell, string $date ) {
		$uid      = (int) $r['account'];
		$discount = TRA_Accounts::discount( $uid );

		$mute = static function () {
			return false;
		};
		add_filter( 'woocommerce_email_enabled_new_order', $mute, 99 );
		add_filter( 'woocommerce_email_enabled_customer_on_hold_order', $mute, 99 );
		add_filter( 'woocommerce_email_enabled_customer_processing_order', $mute, 99 );

		try {
			$order = wc_create_order(
				array(
					'customer_id' => $uid,
					'created_via' => 'tra-consignment',
				)
			);
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			if ( ! $order instanceof WC_Order ) {
				return new WP_Error( 'trc_order', __( 'Η παραγγελία δεν δημιουργήθηκε.', 'trade-accounts' ) );
			}

			if ( class_exists( 'WC_Customer' ) ) {
				$customer = new WC_Customer( $uid );
				foreach ( array( 'billing', 'shipping' ) as $type ) {
					$getter = 'get_' . $type;
					foreach ( (array) $customer->$getter() as $k => $v ) {
						$setter = 'set_' . $type . '_' . $k;
						if ( is_callable( array( $order, $setter ) ) ) {
							$order->$setter( $v );
						}
					}
				}
			}

			foreach ( $r['lines'] as $l ) {
				$pid = (int) $l['p'];
				if ( ! isset( $sell[ $pid ] ) ) {
					continue;
				}
				$product = wc_get_product( $pid );
				$qty     = (int) $sell[ $pid ];
				$gross   = ( (int) $l['pc'] * $qty ) / 100;
				$net     = $gross;
				if ( $product instanceof WC_Product && wc_tax_enabled() && $product->is_taxable() ) {
					$rates = WC_Tax::get_base_tax_rates( $product->get_tax_class( 'edit' ) );
					$net   = $gross - array_sum( WC_Tax::calc_tax( $gross, $rates, true ) );
				}
				if ( $product instanceof WC_Product ) {
					$item_id = $order->add_product(
						$product,
						$qty,
						array(
							'subtotal' => $net,
							'total'    => $net,
						)
					);
				} else {
					$item = new WC_Order_Item_Product();
					$item->set_name( (string) $l['name'] );
					$item->set_quantity( $qty );
					$item->set_subtotal( $net );
					$item->set_total( $net );
					$order->add_item( $item );
					$item->save();
					$item_id = $item->get_id();
				}
				$item = $order->get_item( $item_id );
				if ( $item instanceof WC_Order_Item_Product ) {
					$item->add_meta_data( '_tra_discount', (string) $discount, true );
					$item->save();
				}
			}

			$order->update_meta_data( '_tra_trade', (string) $discount );
			$order->update_meta_data( self::ORDER_META, (string) $id );
			self::stamp( $order, $uid );
			$order->set_payment_method_title( __( 'Εκκαθάριση παρακαταθήκης', 'trade-accounts' ) );
			$created = strtotime( $date . ' 12:00:00' );
			if ( $date !== self::today() && false !== $created ) {
				$order->set_date_created( $created );
			}
			// The copies left the stock at delivery: never again. Set on the
			// object too, or the next save() writes the flag back as false.
			if ( is_callable( array( $order, 'set_order_stock_reduced' ) ) ) {
				$order->set_order_stock_reduced( true );
			}
			$order->calculate_totals( true );
			$order->save();
			$store = $order->get_data_store();
			if ( is_object( $store ) && method_exists( $store, 'set_stock_reduced' ) ) {
				$store->set_stock_reduced( $order->get_id(), true );
			}

			$order->update_status(
				'on-hold',
				/* translators: 1: consignment id, 2: date */
				sprintf( __( 'Εκκαθάριση της παρακαταθήκης #%1$d (%2$s). Τα τεμάχια είχαν φύγει από το απόθεμα στην παράδοση. Μετράει στις πωλήσεις όταν σημειωθεί η είσπραξη.', 'trade-accounts' ), $id, $date )
			);

			$r['orders'][] = array(
				'id'    => $order->get_id(),
				'date'  => $date,
				'lines' => $sell,
				'paid'  => '',
				'gone'  => false,
			);
			return (int) $order->get_id();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'trc_order', __( 'Η παραγγελία δεν δημιουργήθηκε.', 'trade-accounts' ) . ' ' . $e->getMessage() );
		} finally {
			remove_filter( 'woocommerce_email_enabled_new_order', $mute, 99 );
			remove_filter( 'woocommerce_email_enabled_customer_on_hold_order', $mute, 99 );
			remove_filter( 'woocommerce_email_enabled_customer_processing_order', $mute, 99 );
		}
	}

	/**
	 * «Εισπράχθηκε»: the settlement order is completed (paid on $date) and
	 * from now on counts in Revenue Splitter and the reports.
	 *
	 * @return true|WP_Error
	 */
	public static function paid( int $id, int $order_id, string $date = '' ) {
		$r = self::raw( $id );
		if ( null === $r ) {
			return new WP_Error( 'trc_none', __( 'Η παρακαταθήκη δεν βρέθηκε.', 'trade-accounts' ) );
		}
		$date = '' !== $date ? self::date( $date ) : self::today();
		if ( '' === $date ) {
			return new WP_Error( 'trc_date', __( 'Η ημερομηνία είσπραξης δεν είναι έγκυρη.', 'trade-accounts' ) );
		}
		$i = self::order_index( $r, $order_id );
		if ( $i < 0 ) {
			return new WP_Error( 'trc_order', __( 'Η παραγγελία δεν ανήκει σε αυτή την παρακαταθήκη.', 'trade-accounts' ) );
		}
		if ( '' !== $r['orders'][ $i ]['paid'] ) {
			return new WP_Error( 'trc_paid', __( 'Η είσπραξη έχει ήδη σημειωθεί.', 'trade-accounts' ) );
		}
		if ( ! empty( $r['orders'][ $i ]['gone'] ) ) {
			return new WP_Error( 'trc_gone', __( 'Η παραγγελία ακυρώθηκε.', 'trade-accounts' ) );
		}
		if ( self::part_sum( $r['orders'][ $i ] ) > 0 ) {
			return new WP_Error( 'trc_part', __( 'Αυτή η εκκαθάριση έχει ήδη τμηματικές εισπράξεις: γράψε το υπόλοιπο με «Είσπραξη ποσού».', 'trade-accounts' ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'trc_order', __( 'Η παραγγελία δεν βρέθηκε.', 'trade-accounts' ) );
		}

		$r['orders'][ $i ]['paid'] = $date;
		/* translators: 1: order number, 2: amount, 3: date */
		self::log( $r, 'paid', sprintf( __( 'Είσπραξη παραγγελίας #%1$d, %2$s, στις %3$s.', 'trade-accounts' ), $order_id, wc_format_decimal( $order->get_total(), wc_get_price_decimals() ), $date ) );
		self::store( $id, $r );

		self::$busy = true;
		try {
			$paid_at = strtotime( $date . ' 12:00:00' );
			$order->set_date_paid( false !== $paid_at && $date !== self::today() ? $paid_at : time() );
			self::stamp( $order, (int) $r['account'] );
			$order->update_status( 'completed', __( 'Η είσπραξη της παρακαταθήκης σημειώθηκε.', 'trade-accounts' ) );
		} finally {
			self::$busy = false;
		}
		do_action( 'tra_consignment_paid', $id, self::get( $id ), $order_id );
		return true;
	}

	/* =====================================================================
	 * «Είσπραξη ποσού»: a round sum shared among the sold, unpaid copies
	 * =================================================================== */

	/** Cents already paid in parts on a settlement order entry. */
	private static function part_sum( array $o ): int {
		return (int) array_sum( array_map( 'intval', (array) ( $o['part'] ?? array() ) ) );
	}

	/** The unit price (cents) of a product in a consignment record. */
	private static function line_price( array $r, int $pid ): int {
		foreach ( $r['lines'] as $l ) {
			if ( (int) $l['p'] === $pid ) {
				return (int) $l['pc'];
			}
		}
		return 0;
	}

	/** The value (cents) of a settlement order entry: its copies at the delivery's prices. */
	private static function order_value( array $r, array $o ): int {
		$v = 0;
		foreach ( (array) $o['lines'] as $pid => $q ) {
			$v += self::line_price( $r, (int) $pid ) * (int) $q;
		}
		return $v;
	}

	/**
	 * What an account still owes: one row per product of every settlement
	 * order not yet paid, oldest first.
	 *
	 * @return array<int, array{c: int, o: int, order: int, p: int, pc: int, done: int, owed: int, name: string}>
	 */
	private static function owed_rows( int $account ): array {
		$rows = array();
		$list = self::query(
			array(
				'account' => $account,
				'limit'   => 500,
			)
		);
		usort(
			$list,
			static function ( $a, $b ) {
				return strcmp( $a['given'], $b['given'] ) ?: $a['id'] <=> $b['id'];
			}
		);
		foreach ( $list as $c ) {
			$r = self::raw( (int) $c['id'] );
			if ( null === $r ) {
				continue;
			}
			foreach ( $r['orders'] as $oi => $o ) {
				if ( ! empty( $o['gone'] ) || '' !== $o['paid'] ) {
					continue;
				}
				$part = (array) ( $o['part'] ?? array() );
				foreach ( (array) $o['lines'] as $pid => $q ) {
					$pid  = (int) $pid;
					$pc   = self::line_price( $r, $pid );
					$done = isset( $part[ $pid ] ) ? (int) $part[ $pid ] : 0;
					$owed = $pc * (int) $q - $done;
					if ( $owed <= 0 ) {
						continue;
					}
					$name = '';
					foreach ( $r['lines'] as $l ) {
						if ( (int) $l['p'] === $pid ) {
							$name = (string) $l['name'];
							break;
						}
					}
					$rows[] = array(
						'c'     => (int) $c['id'],
						'o'     => (int) $oi,
						'order' => (int) $o['id'],
						'p'     => $pid,
						'pc'    => $pc,
						'done'  => $done,
						'owed'  => $owed,
						'name'  => $name,
					);
				}
			}
		}
		return $rows;
	}

	/** Cents an account still owes for sold copies (settled, not yet paid). */
	public static function owed( int $account ): int {
		return (int) array_sum( wp_list_pluck( self::owed_rows( $account ), 'owed' ) );
	}

	/**
	 * Accounts that owe money for sold copies: user id => cents, largest first.
	 *
	 * @return array<int, int>
	 */
	public static function debtors(): array {
		$out = array();
		foreach ( self::query( array( 'limit' => 500 ) ) as $c ) {
			$uid = (int) $c['account']['id'];
			if ( ! isset( $out[ $uid ] ) && (int) self::cents( $c['totals']['to_collect'] ) > 0 ) {
				$out[ $uid ] = self::owed( $uid );
			}
		}
		arsort( $out );
		return array_filter( $out );
	}

	/**
	 * Shares $amount cents over $rows in proportion to what each row owes:
	 * floor shares, the cents left over to the largest remainders (oldest
	 * row first on ties). The shares add up to $amount exactly.
	 *
	 * @return int[] Share per row, same keys as $rows.
	 */
	private static function share( int $amount, array $rows ): array {
		$total = (int) array_sum( wp_list_pluck( $rows, 'owed' ) );
		$share = array();
		$rest  = array();
		foreach ( $rows as $k => $row ) {
			$share[ $k ] = intdiv( $amount * $row['owed'], $total );
			$rest[ $k ]  = ( $amount * $row['owed'] ) % $total;
		}
		$left = $amount - (int) array_sum( $share );
		$keys = array_keys( $rest );
		usort(
			$keys,
			static function ( $a, $b ) use ( $rest ) {
				return $rest[ $b ] <=> $rest[ $a ] ?: $a <=> $b;
			}
		);
		foreach ( $keys as $k ) {
			if ( $left <= 0 ) {
				break;
			}
			++$share[ $k ];
			--$left;
		}
		return $share;
	}

	/**
	 * «Είσπραξη ποσού»: $amount (VAT included) paid by an account on $date,
	 * shared among its sold, unpaid copies in proportion to their value.
	 * $dry = true only computes the sharing.
	 *
	 * @param int    $account User id of the trade account.
	 * @param mixed  $amount  Decimal string or number.
	 * @param string $date    Y-m-d, '' = today.
	 * @param string $note    Note for the order and the history.
	 * @param bool   $dry     Compute only.
	 * @return array|WP_Error {order, amount, owed_before, owed_after, lines: [{product, name, share, copies}]}
	 */
	public static function pay( int $account, $amount, string $date = '', string $note = '', bool $dry = false ) {
		if ( $account <= 0 || ! get_userdata( $account ) instanceof WP_User ) {
			return new WP_Error( 'trc_account', __( 'Διάλεξε λογαριασμό χονδρικής.', 'trade-accounts' ) );
		}
		$cents = self::cents( $amount );
		if ( null === $cents || $cents <= 0 ) {
			return new WP_Error( 'trc_amount', __( 'Γράψε το ποσό που εισπράχθηκε.', 'trade-accounts' ) );
		}
		$date = '' !== $date ? self::date( $date ) : self::today();
		if ( '' === $date ) {
			return new WP_Error( 'trc_date', __( 'Η ημερομηνία είσπραξης δεν είναι έγκυρη.', 'trade-accounts' ) );
		}
		$note = mb_substr( trim( sanitize_textarea_field( $note ) ), 0, 500 );
		$rows = self::owed_rows( $account );
		$owed = (int) array_sum( wp_list_pluck( $rows, 'owed' ) );
		if ( $owed <= 0 ) {
			return new WP_Error( 'trc_owed', __( 'Αυτός ο λογαριασμός δεν χρωστάει τίποτα: κάνε πρώτα την εκκαθάριση με τα πουλημένα.', 'trade-accounts' ) );
		}
		if ( $cents > $owed ) {
			/* translators: %s: amount still owed */
			return new WP_Error( 'trc_over', sprintf( __( 'Το ποσό είναι μεγαλύτερο από όσα χρωστάει ο λογαριασμός για πουλημένα τεμάχια (%s). Αν πούλησε κι άλλα, κάνε πρώτα την εκκαθάριση.', 'trade-accounts' ), self::money( $owed ) ) );
		}

		$share = self::share( $cents, $rows );
		$per   = array();
		foreach ( $rows as $k => $row ) {
			$pid = $row['p'];
			if ( ! isset( $per[ $pid ] ) ) {
				$per[ $pid ] = array(
					'product' => $pid,
					'name'    => $row['name'],
					'share'   => 0,
					'copies'  => 0,
				);
			}
			$per[ $pid ]['share'] += $share[ $k ];
			if ( $row['pc'] > 0 ) {
				$per[ $pid ]['copies'] += intdiv( $row['done'] + $share[ $k ], $row['pc'] ) - intdiv( $row['done'], $row['pc'] );
			}
		}
		$per = array_values(
			array_filter(
				$per,
				static function ( $l ) {
					return $l['share'] > 0;
				}
			)
		);
		$out = array(
			'order'       => 0,
			'date'        => $date,
			'amount'      => self::money( $cents ),
			'owed_before' => self::money( $owed ),
			'owed_after'  => self::money( $owed - $cents ),
			'lines'       => array_map(
				static function ( $l ) {
					$l['share'] = self::money( $l['share'] );
					return $l;
				},
				$per
			),
		);
		if ( $dry ) {
			return $out;
		}

		$order_id = self::make_pay_order( $account, $per, $date, $note );
		if ( is_wp_error( $order_id ) ) {
			return $order_id;
		}
		$out['order'] = $order_id;

		// The shares into the records; settlement orders paid in full close.
		$touched = array();
		foreach ( $rows as $k => $row ) {
			if ( $share[ $k ] <= 0 ) {
				continue;
			}
			if ( ! isset( $touched[ $row['c'] ] ) ) {
				$touched[ $row['c'] ] = array(
					'r'    => self::raw( $row['c'] ),
					'sum'  => 0,
					'full' => array(),
				);
			}
			$t = &$touched[ $row['c'] ];
			$o = &$t['r']['orders'][ $row['o'] ];
			if ( ! isset( $o['part'] ) || ! is_array( $o['part'] ) ) {
				$o['part'] = array();
			}
			$o['part'][ $row['p'] ] = ( isset( $o['part'][ $row['p'] ] ) ? (int) $o['part'][ $row['p'] ] : 0 ) + $share[ $k ];
			$t['sum']              += $share[ $k ];
			unset( $o, $t );
		}
		foreach ( $touched as $cid => $t ) {
			$r = $t['r'];
			foreach ( $r['orders'] as $oi => $o ) {
				if ( empty( $o['part'] ) || ! empty( $o['gone'] ) || '' !== $o['paid'] ) {
					continue;
				}
				if ( self::part_sum( $o ) >= self::order_value( $r, $o ) ) {
					$r['orders'][ $oi ]['paid'] = $date;
					$r['orders'][ $oi ]['by']   = 'parts';
					self::close_receivable( (int) $o['id'], $order_id );
				}
			}
			$r['pays']   = isset( $r['pays'] ) && is_array( $r['pays'] ) ? $r['pays'] : array();
			$r['pays'][] = array(
				'order'  => $order_id,
				'date'   => $date,
				'amount' => self::money( $t['sum'] ),
			);
			self::log(
				$r,
				'pay',
				/* translators: 1: amount of this consignment, 2: whole amount, 3: date, 4: order number */
				sprintf( __( 'Είσπραξη ποσού: %1$s από τα %2$s που πλήρωσε ο λογαριασμός στις %3$s (παραγγελία #%4$d).', 'trade-accounts' ), self::money( $t['sum'] ), self::money( $cents ), $date, $order_id ) . ( '' !== $note ? ' ' . $note : '' )
			);
			self::store( (int) $cid, $r );
		}

		do_action( 'tra_consignment_payment', $account, $out );
		return $out;
	}

	/**
	 * The order of a payment: one line per title for its share, completed
	 * on $date, stock untouched, no e-mails.
	 *
	 * @param array<int, array{product: int, name: string, share: int, copies: int}> $per Lines.
	 * @return int|WP_Error
	 */
	private static function make_pay_order( int $uid, array $per, string $date, string $note ) {
		$discount = TRA_Accounts::discount( $uid );
		$mute     = static function () {
			return false;
		};
		$mails    = array( 'new_order', 'customer_completed_order', 'customer_processing_order', 'customer_on_hold_order' );
		foreach ( $mails as $m ) {
			add_filter( 'woocommerce_email_enabled_' . $m, $mute, 100 );
		}
		self::$busy = true;
		try {
			$order = wc_create_order(
				array(
					'customer_id' => $uid,
					'created_via' => 'tra-consignment-pay',
				)
			);
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			if ( ! $order instanceof WC_Order ) {
				return new WP_Error( 'trc_order', __( 'Η παραγγελία δεν δημιουργήθηκε.', 'trade-accounts' ) );
			}
			if ( class_exists( 'WC_Customer' ) ) {
				$customer = new WC_Customer( $uid );
				foreach ( array( 'billing', 'shipping' ) as $type ) {
					$getter = 'get_' . $type;
					foreach ( (array) $customer->$getter() as $k => $v ) {
						$setter = 'set_' . $type . '_' . $k;
						if ( is_callable( array( $order, $setter ) ) ) {
							$order->$setter( $v );
						}
					}
				}
			}
			foreach ( $per as $l ) {
				$product = wc_get_product( (int) $l['product'] );
				$gross   = (int) $l['share'] / 100;
				$net     = $gross;
				if ( $product instanceof WC_Product && wc_tax_enabled() && $product->is_taxable() ) {
					$rates = WC_Tax::get_base_tax_rates( $product->get_tax_class( 'edit' ) );
					$net   = $gross - array_sum( WC_Tax::calc_tax( $gross, $rates, true ) );
				}
				$item = new WC_Order_Item_Product();
				if ( $product instanceof WC_Product ) {
					$item->set_product( $product );
				}
				$item->set_name( $product instanceof WC_Product ? $product->get_name() : (string) $l['name'] );
				$item->set_quantity( (int) $l['copies'] );
				$item->set_subtotal( $net );
				$item->set_total( $net );
				$item->add_meta_data( self::PART_META, '1', true );
				$item->add_meta_data( self::SHARE_META, (string) (int) $l['share'], true );
				$item->add_meta_data( '_tra_discount', (string) $discount, true );
				$order->add_item( $item );
			}
			$order->update_meta_data( '_tra_trade', (string) $discount );
			$order->update_meta_data( self::PAY_META, (string) $uid );
			self::stamp( $order, $uid );
			$order->set_payment_method_title( __( 'Είσπραξη παρακαταθήκης', 'trade-accounts' ) );
			if ( '' !== $note ) {
				$order->set_customer_note( $note );
			}
			$at = strtotime( $date . ' 12:00:00' );
			if ( $date !== self::today() && false !== $at ) {
				$order->set_date_created( $at );
			}
			$order->set_date_paid( false !== $at && $date !== self::today() ? $at : time() );
			if ( is_callable( array( $order, 'set_order_stock_reduced' ) ) ) {
				$order->set_order_stock_reduced( true );
			}
			$order->calculate_totals( true );
			$order->save();
			$store = $order->get_data_store();
			if ( is_object( $store ) && method_exists( $store, 'set_stock_reduced' ) ) {
				$store->set_stock_reduced( $order->get_id(), true );
			}
			$order->update_status(
				'completed',
				__( 'Είσπραξη ποσού από παρακαταθήκες: κάθε γραμμή είναι το μερίδιο του τίτλου, ανάλογα με την αξία των πουλημένων και απλήρωτων τεμαχίων. Τα τεμάχια είχαν φύγει από το απόθεμα στην παράδοση.', 'trade-accounts' )
			);
			return (int) $order->get_id();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'trc_order', __( 'Η παραγγελία δεν δημιουργήθηκε.', 'trade-accounts' ) . ' ' . $e->getMessage() );
		} finally {
			self::$busy = false;
			foreach ( $mails as $m ) {
				remove_filter( 'woocommerce_email_enabled_' . $m, $mute, 100 );
			}
		}
	}

	/**
	 * A settlement order paid in full by payments: cancelled without giving
	 * stock back (the flag is cleared first) and without e-mails, so that
	 * nothing counts it twice.
	 */
	private static function close_receivable( int $order_id, int $pay_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || 'cancelled' === $order->get_status() ) {
			return;
		}
		$mute = static function () {
			return false;
		};
		add_filter( 'woocommerce_email_enabled_cancelled_order', $mute, 100 );
		self::$busy = true;
		try {
			if ( is_callable( array( $order, 'set_order_stock_reduced' ) ) ) {
				$order->set_order_stock_reduced( false );
			}
			$order->save();
			$store = $order->get_data_store();
			if ( is_object( $store ) && method_exists( $store, 'set_stock_reduced' ) ) {
				$store->set_stock_reduced( $order_id, false );
			}
			$order->update_status(
				'cancelled',
				/* translators: %d: last payment order */
				sprintf( __( 'Πληρώθηκε ολόκληρη με εισπράξεις ποσού (τελευταία: παραγγελία #%d). Ακυρώνεται για να μη μετρηθεί δύο φορές· το απόθεμα δεν αλλάζει.', 'trade-accounts' ), $pay_id )
			);
		} finally {
			self::$busy = false;
			remove_filter( 'woocommerce_email_enabled_cancelled_order', $mute, 100 );
		}
	}

	/**
	 * A new settle-by date.
	 *
	 * @return true|WP_Error
	 */
	public static function extend( int $id, string $due ) {
		$r = self::raw( $id );
		if ( null === $r ) {
			return new WP_Error( 'trc_none', __( 'Η παρακαταθήκη δεν βρέθηκε.', 'trade-accounts' ) );
		}
		$due = self::date( $due );
		if ( '' === $due || $due < $r['given'] ) {
			return new WP_Error( 'trc_due', __( 'Η προθεσμία εκκαθάρισης δεν είναι έγκυρη (πρέπει να είναι μετά την παράδοση).', 'trade-accounts' ) );
		}
		/* translators: 1: old date, 2: new date */
		self::log( $r, 'extend', sprintf( __( 'Νέα προθεσμία: %1$s → %2$s.', 'trade-accounts' ), $r['due'], $due ) );
		$r['due'] = $due;
		self::store( $id, $r );
		return true;
	}

	/**
	 * A note in the history (a call, an agreement…), and/or a new delivery
	 * note number.
	 *
	 * @return true|WP_Error
	 */
	public static function note( int $id, string $text, ?string $doc = null ) {
		$r = self::raw( $id );
		if ( null === $r ) {
			return new WP_Error( 'trc_none', __( 'Η παρακαταθήκη δεν βρέθηκε.', 'trade-accounts' ) );
		}
		$text = trim( sanitize_textarea_field( $text ) );
		if ( null !== $doc ) {
			$doc = mb_substr( sanitize_text_field( $doc ), 0, 60 );
			if ( $doc !== $r['doc'] ) {
				/* translators: %s: delivery note number */
				self::log( $r, 'doc', sprintf( __( 'Αριθμός δελτίου: %s', 'trade-accounts' ), '' !== $doc ? $doc : '—' ) );
				$r['doc'] = $doc;
			}
		}
		if ( '' !== $text ) {
			self::log( $r, 'note', $text );
		}
		self::store( $id, $r );
		return true;
	}

	/**
	 * A quantity correction (1.10.0): the record was wrong, nothing moved.
	 * Sets the copies given and/or takes back copies recorded as returned
	 * on one title, with a reason in the history. It is not a return: the
	 * corrected copies never count as returned. Returns can only go down
	 * here (a real return is a settlement). Given copies stay at least
	 * sold + returned; 0 removes a title that was never settled. Stock
	 * (when WooCommerce manages it) moves by the change of copies that left
	 * the shop: (given − returned) before minus after.
	 *
	 * @param int      $pid      Product id of the line.
	 * @param int|null $given    New copies given, or null to keep.
	 * @param int|null $returned New copies returned (≤ the recorded), or null.
	 * @param string   $reason   Why (3–500 characters), shown in the history.
	 * @return array|WP_Error The consignment as get() answers it.
	 */
	public static function correct( int $id, int $pid, ?int $given, ?int $returned, string $reason ) {
		$r = self::raw( $id );
		if ( null === $r ) {
			return new WP_Error( 'trc_none', __( 'Η παρακαταθήκη δεν βρέθηκε.', 'trade-accounts' ) );
		}
		$reason = trim( sanitize_textarea_field( $reason ) );
		if ( mb_strlen( $reason ) < 3 ) {
			return new WP_Error( 'trc_reason', __( 'Γράψε τον λόγο της διόρθωσης.', 'trade-accounts' ) );
		}
		$reason = mb_substr( $reason, 0, 500 );
		$i      = null;
		foreach ( $r['lines'] as $k => $l ) {
			if ( (int) $l['p'] === $pid ) {
				$i = $k;
				break;
			}
		}
		if ( null === $i ) {
			return new WP_Error( 'trc_product', __( 'Ο τίτλος δεν υπάρχει σε αυτή την παρακαταθήκη.', 'trade-accounts' ) );
		}
		$l     = $r['lines'][ $i ];
		$old_q = (int) $l['q'];
		$old_r = (int) $l['ret'];
		$sold  = (int) $l['sold'];
		$new_q = null === $given ? $old_q : $given;
		$new_r = null === $returned ? $old_r : $returned;
		if ( $new_r < 0 || $new_r > $old_r ) {
			/* translators: %d: copies recorded as returned */
			return new WP_Error( 'trc_ret', sprintf( __( 'Οι επιστροφές διορθώνονται μόνο προς τα κάτω (από 0 έως %d). Μια πραγματική επιστροφή καταχωρείται με εκκαθάριση.', 'trade-accounts' ), $old_r ) );
		}
		if ( $new_q < 0 || $new_q > self::MAX_QTY || $new_q < $sold + $new_r ) {
			/* translators: %d: the smallest number of copies given */
			return new WP_Error( 'trc_qty', sprintf( __( 'Τα τεμάχια που δόθηκαν δεν μπορούν να είναι λιγότερα από πουλημένα και επιστροφές (%d).', 'trade-accounts' ), $sold + $new_r ) );
		}
		if ( $new_q === $old_q && $new_r === $old_r ) {
			return new WP_Error( 'trc_same', __( 'Δεν άλλαξε τίποτα.', 'trade-accounts' ) );
		}
		if ( 0 === $new_q && count( $r['lines'] ) < 2 ) {
			return new WP_Error( 'trc_lines', __( 'Ο μόνος τίτλος της παρακαταθήκης δεν αφαιρείται.', 'trade-accounts' ) );
		}

		// Returns taken back: from the latest dated returns first.
		$take = $old_r - $new_r;
		if ( $take > 0 && ! empty( $r['rets'] ) && is_array( $r['rets'] ) ) {
			for ( $k = count( $r['rets'] ) - 1; $k >= 0 && $take > 0; $k-- ) {
				$have = isset( $r['rets'][ $k ]['lines'][ $pid ] ) ? (int) $r['rets'][ $k ]['lines'][ $pid ] : 0;
				if ( $have <= 0 ) {
					continue;
				}
				$cut                                = min( $have, $take );
				$take                              -= $cut;
				$r['rets'][ $k ]['lines'][ $pid ] = $have - $cut;
				if ( 0 === $r['rets'][ $k ]['lines'][ $pid ] ) {
					unset( $r['rets'][ $k ]['lines'][ $pid ] );
				}
				if ( empty( $r['rets'][ $k ]['lines'] ) ) {
					unset( $r['rets'][ $k ] );
				}
			}
			$r['rets'] = array_values( $r['rets'] );
		}

		// Stock: copies out of the shop were old_q − old_r, now new_q − new_r.
		$delta   = ( $old_q - $old_r ) - ( $new_q - $new_r );
		$moved   = '';
		$product = wc_get_product( $pid );
		if ( 0 !== $delta && $product instanceof WC_Product && $product->managing_stock() ) {
			wc_update_product_stock( $product, abs( $delta ), $delta > 0 ? 'increase' : 'decrease' );
			$moved = ( $delta > 0 ? '+' : '−' ) . abs( $delta );
		}

		$name = (string) $l['name'];
		if ( 0 === $new_q ) {
			unset( $r['lines'][ $i ] );
			$r['lines'] = array_values( $r['lines'] );
		} else {
			$r['lines'][ $i ]['q']   = $new_q;
			$r['lines'][ $i ]['ret'] = $new_r;
		}
		$text = sprintf(
			/* translators: 1: title, 2: old given, 3: new given, 4: old returned, 5: new returned, 6: reason */
			__( 'Διόρθωση ποσότητας «%1$s»: δόθηκαν %2$d → %3$d, επιστροφές %4$d → %5$d. Λόγος: %6$s', 'trade-accounts' ),
			$name,
			$old_q,
			$new_q,
			$old_r,
			$new_r,
			$reason
		);
		if ( '' !== $moved ) {
			/* translators: %s: stock change, e.g. +2 */
			$text .= ' ' . sprintf( __( 'Απόθεμα %s.', 'trade-accounts' ), $moved );
		}
		self::log( $r, 'correct', $text );
		self::store( $id, $r );

		/**
		 * After a quantity correction.
		 *
		 * @param int   $id  Consignment id.
		 * @param array $c   The consignment as get() answers it.
		 * @param int   $pid Product id.
		 */
		do_action( 'tra_consignment_corrected', $id, self::get( $id ), $pid );
		return self::get( $id );
	}

	private static function order_index( array $r, int $order_id ): int {
		foreach ( $r['orders'] as $i => $o ) {
			if ( (int) $o['id'] === $order_id ) {
				return (int) $i;
			}
		}
		return -1;
	}

	/**
	 * Order e-mails to the bookstore: never for a settlement order, also
	 * when it is completed from the orders screen, except «completed» with
	 * the setting c_mail.
	 *
	 * @param bool          $enabled Enabled.
	 * @param WC_Order|null $order   Order.
	 * @param WC_Email|null $email   E-mail.
	 */
	public static function mail_enabled( $enabled, $order = null, $email = null ) {
		if ( ! $enabled || ! $order instanceof WC_Order || ( ! self::of_order( $order ) && ! (int) $order->get_meta( self::PAY_META ) ) ) {
			return $enabled;
		}
		$id = $email instanceof WC_Email ? (string) $email->id : '';
		return 'customer_completed_order' === $id && TRA_Settings::get()['c_mail'];
	}

	/** The consignment of a settlement order, or 0. */
	private static function of_order( $order ): int {
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order );
		return $order instanceof WC_Order ? (int) $order->get_meta( self::ORDER_META ) : 0;
	}

	/** Completed from the orders screen: the money counts as collected today. */
	public static function on_completed( $order_id ): void {
		if ( self::$busy ) {
			return;
		}
		$id = self::of_order( $order_id );
		$r  = $id ? self::raw( $id ) : null;
		if ( null === $r ) {
			return;
		}
		$i = self::order_index( $r, (int) $order_id );
		if ( $i < 0 || '' !== $r['orders'][ $i ]['paid'] ) {
			return;
		}
		$r['orders'][ $i ]['paid'] = self::today();
		$order = wc_get_order( (int) $order_id );
		if ( $order instanceof WC_Order && self::CHANNEL !== (string) $order->get_meta( self::RS_CHANNEL_META ) ) {
			self::stamp( $order, (int) $r['account'] );
			$order->save_meta_data();
		}
		/* translators: %d: order number */
		self::log( $r, 'paid', sprintf( __( 'Η παραγγελία #%d ολοκληρώθηκε από τις παραγγελίες: σημειώθηκε ως είσπραξη.', 'trade-accounts' ), (int) $order_id ) );
		if ( self::part_sum( $r['orders'][ $i ] ) > 0 ) {
			self::log( $r, 'warn', __( 'Προσοχή: είχε ήδη τμηματικές εισπράξεις, που μετράνε και αυτές. Έλεγξε τα ποσά για να μη μετρηθούν δύο φορές.', 'trade-accounts' ) );
		}
		self::store( $id, $r );
	}

	/** Cancelled: its copies are counted as still at the bookstore. */
	public static function on_cancelled( $order_id ): void {
		if ( self::$busy ) {
			return;
		}
		$id = self::of_order( $order_id );
		$r  = $id ? self::raw( $id ) : null;
		if ( null === $r ) {
			return;
		}
		$i = self::order_index( $r, (int) $order_id );
		if ( $i < 0 || ! empty( $r['orders'][ $i ]['gone'] ) ) {
			return;
		}
		$lines = (array) $r['orders'][ $i ]['lines'];
		foreach ( $r['lines'] as $k => $l ) {
			$pid = (int) $l['p'];
			if ( isset( $lines[ $pid ] ) ) {
				$r['lines'][ $k ]['sold'] = max( 0, (int) $l['sold'] - (int) $lines[ $pid ] );
			}
		}
		$r['orders'][ $i ]['gone'] = true;
		$r['orders'][ $i ]['paid'] = '';
		/* translators: %d: order number */
		self::log( $r, 'cancel', sprintf( __( 'Η παραγγελία #%d ακυρώθηκε: τα τεμάχιά της μετρούν πάλι ως στο βιβλιοπωλείο.', 'trade-accounts' ), (int) $order_id ) );
		self::store( $id, $r );
	}

	/* =====================================================================
	 * Reading
	 * =================================================================== */

	private static function isbn( WC_Product $product ): string {
		$id = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';
		return '' !== $id ? $id : (string) $product->get_sku();
	}

	/**
	 * A consignment for screens, REST and abilities, or null:
	 * id, account {id, name, email}, given, due, doc, note, state
	 * (open | overdue | closed), closed (1.13.0: Y-m-d the last copy was
	 * settled, '' while open), next_check (Y-m-d, '' when closed), lines
	 * {product, name, isbn, sku (1.13.0), given, sold, returned, open, price,
	 * open_value},
	 * totals {given, sold, returned, open, open_value, sold_value,
	 * collected, to_collect}, orders {id, date, paid, cancelled, total,
	 * status, copies}, history {time, user, action, text}.
	 */
	public static function get( int $id ): ?array {
		$r = self::raw( $id );
		if ( null === $r ) {
			return null;
		}
		$uid   = (int) $r['account'];
		$u     = get_userdata( $uid );
		$lines = array();
		$tot   = array_fill_keys( array( 'given', 'sold', 'returned', 'open' ), 0 );
		$ov    = 0;
		foreach ( $r['lines'] as $l ) {
			$open    = max( 0, (int) $l['q'] - (int) $l['sold'] - (int) $l['ret'] );
			$lp      = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $l['p'] ) : null;
			$lines[] = array(
				'product'    => (int) $l['p'],
				'name'       => (string) $l['name'],
				'isbn'       => (string) $l['isbn'],
				'sku'        => $lp instanceof WC_Product ? (string) $lp->get_sku() : '', // 1.13.0.
				'given'      => (int) $l['q'],
				'sold'       => (int) $l['sold'],
				'returned'   => (int) $l['ret'],
				'open'       => $open,
				'price'      => self::money( (int) $l['pc'] ),
				'open_value' => self::money( (int) $l['pc'] * $open ),
			);
			$tot['given']    += (int) $l['q'];
			$tot['sold']     += (int) $l['sold'];
			$tot['returned'] += (int) $l['ret'];
			$tot['open']     += $open;
			$ov              += (int) $l['pc'] * $open;
		}
		$orders    = array();
		$collected = 0;
		$pending   = 0;
		foreach ( $r['orders'] as $o ) {
			$order    = wc_get_order( (int) $o['id'] );
			$total_c  = $order instanceof WC_Order ? self::cents( (float) $order->get_total() ) : 0;
			$total_c  = null === $total_c ? 0 : $total_c;
			$gone     = ! empty( $o['gone'] );
			$orders[] = array(
				'id'        => (int) $o['id'],
				'date'      => (string) $o['date'],
				'paid'      => (string) $o['paid'],
				'cancelled' => $gone,
				'total'     => self::money( $total_c ),
				'status'    => $order instanceof WC_Order ? (string) $order->get_status() : 'deleted',
				'copies'    => array_sum( array_map( 'intval', (array) $o['lines'] ) ),
				'edit_url'  => $order instanceof WC_Order ? (string) $order->get_edit_order_url() : '',
				'part'      => self::money( 0 ),
			);
			if ( $gone ) {
				continue;
			}
			$part                               = self::part_sum( $o );
			$orders[ count( $orders ) - 1 ]['part'] = self::money( '' !== $o['paid'] ? 0 : $part );
			if ( '' !== $o['paid'] ) {
				$collected += '' !== (string) ( $o['by'] ?? '' ) ? self::order_value( $r, $o ) : $total_c;
			} else {
				$collected += $part;
				$pending   += max( 0, self::order_value( $r, $o ) - $part );
			}
		}
		$today  = self::today();
		$state  = $tot['open'] > 0 ? ( $r['due'] < $today ? 'overdue' : 'open' ) : 'closed';
		$closed = '';
		if ( 'closed' === $state ) {
			$closed = self::date( (string) ( $r['closed'] ?? '' ) );
			if ( '' === $closed ) {
				// Closed before 1.13.0: the day of the last settlement or correction.
				foreach ( $r['log'] as $e ) {
					if ( in_array( $e['a'], array( 'settle', 'correct' ), true ) ) {
						$closed = wp_date( 'Y-m-d', (int) $e['t'] );
					}
				}
			}
		}
		$check = '';
		$every = (int) TRA_Settings::get()['c_check'];
		if ( $tot['open'] > 0 && $every > 0 ) {
			$last = $r['given'];
			foreach ( $r['log'] as $e ) {
				$d = wp_date( 'Y-m-d', (int) $e['t'] );
				if ( in_array( $e['a'], array( 'settle', 'note', 'extend' ), true ) && $d > $last ) {
					$last = $d;
				}
			}
			$check = self::add_days( $last, $every );
			if ( $check > $r['due'] ) {
				$check = $r['due'];
			}
		}
		$history = array();
		foreach ( array_reverse( $r['log'] ) as $e ) {
			$by        = get_userdata( (int) $e['u'] );
			$history[] = array(
				'time'   => gmdate( 'c', (int) $e['t'] ),
				'user'   => $by instanceof WP_User ? (string) $by->display_name : '',
				'action' => (string) $e['a'],
				'text'   => (string) $e['d'],
			);
		}
		return array(
			'id'         => $id,
			'account'    => array(
				'id'    => $uid,
				'name'  => self::account_name( $uid ),
				'email' => $u instanceof WP_User ? (string) $u->user_email : '',
				'city'  => (string) get_user_meta( $uid, 'billing_city', true ),
			),
			'given'      => (string) $r['given'],
			'due'        => (string) $r['due'],
			'doc'        => (string) $r['doc'],
			'note'       => (string) $r['note'],
			'state'      => $state,
			'closed'     => $closed,
			'next_check' => $check,
			'lines'      => $lines,
			'totals'     => array(
				'given'      => $tot['given'],
				'sold'       => $tot['sold'],
				'returned'   => $tot['returned'],
				'open'       => $tot['open'],
				'open_value' => self::money( $ov ),
				'to_collect' => self::money( $pending ),
				'collected'  => self::money( $collected ),
			),
			'orders'     => $orders,
			'payments'   => array_values( (array) ( $r['pays'] ?? array() ) ),
			'history'    => $history,
		);
	}

	/**
	 * Consignments, newest delivery first. $args: state (open | closed |
	 * overdue | all, default all), account (user id), product (id),
	 * limit (default 200, at most 500).
	 */
	public static function query( array $args = array() ): array {
		$state = isset( $args['state'] ) ? (string) $args['state'] : 'all';
		$meta  = array();
		if ( 'open' === $state || 'overdue' === $state ) {
			$meta[] = array(
				'key'   => '_trc_state',
				'value' => 'open',
			);
		} elseif ( 'closed' === $state ) {
			$meta[] = array(
				'key'   => '_trc_state',
				'value' => 'closed',
			);
		}
		if ( ! empty( $args['account'] ) ) {
			$meta[] = array(
				'key'   => '_trc_account',
				'value' => (int) $args['account'],
			);
		}
		$limit = isset( $args['limit'] ) ? max( 1, min( 500, (int) $args['limit'] ) ) : 200;
		$ids   = get_posts(
			array(
				'post_type'        => self::CPT,
				'post_status'      => 'publish',
				'posts_per_page'   => $limit,
				'fields'           => 'ids',
				'orderby'          => 'date',
				'order'            => 'DESC',
				'meta_query'       => $meta ? array_merge( array( 'relation' => 'AND' ), $meta ) : array(), // phpcs:ignore WordPress.DB.SlowDBQuery -- indexed meta of a small post type.
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		$out     = array();
		$product = isset( $args['product'] ) ? (int) $args['product'] : 0;
		foreach ( $ids as $id ) {
			$c = self::get( (int) $id );
			if ( null === $c ) {
				continue;
			}
			if ( 'overdue' === $state && 'overdue' !== $c['state'] ) {
				continue;
			}
			if ( $product > 0 && ! in_array( $product, wp_list_pluck( $c['lines'], 'product' ), true ) ) {
				continue;
			}
			$out[] = $c;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( $b['given'], $a['given'] );
			}
		);
		return $out;
	}

	/**
	 * Copies still at bookstores, per product (for Revenue Splitter's
	 * author portal and the product screen): product id => list of
	 * {consignment, account, name, city, given, due, open, overdue}.
	 *
	 * @param int[] $products Product ids; empty = every product.
	 */
	public static function open_lines( array $products = array() ): array {
		$want = array_map( 'intval', $products );
		$out  = array();
		foreach ( self::query( array( 'state' => 'open' ) ) as $c ) {
			foreach ( $c['lines'] as $l ) {
				if ( $l['open'] <= 0 || ( $want && ! in_array( $l['product'], $want, true ) ) ) {
					continue;
				}
				$out[ $l['product'] ][] = array(
					'consignment' => $c['id'],
					'account'     => $c['account']['id'],
					'name'        => $c['account']['name'],
					'city'        => $c['account']['city'],
					'given'       => $c['given'],
					'due'         => $c['due'],
					'open'        => $l['open'],
					'overdue'     => 'overdue' === $c['state'],
				);
			}
		}
		return $out;
	}

	/**
	 * 1.8.0: the full picture per title and bookstore, for Revenue
	 * Splitter's author portal and monthly statement (read only): product
	 * id => list of rows, one per account, largest «given» first:
	 * {account, name, city, given, first (Y-m-d of the first delivery),
	 * sold, returned, open, due (earliest settle-by date of the copies still
	 * out, '' when none), overdue, price (last unit price, decimal),
	 * sold_value, collected, owed (decimals, VAT included) and the same
	 * three in cents (sold_value_c, collected_c, owed_c)}.
	 *
	 * Copies count as sold when settled (the order is made), money as
	 * collected only when paid: a settlement order paid in full counts its
	 * copies at the delivery's prices, a payment («Είσπραξη ποσού») counts
	 * its exact share per title. owed = sold value − collected, never below
	 * zero; cancelled settlement orders count neither.
	 *
	 * $as_of (Y-m-d, '' = today) gives the picture at the end of that day:
	 * deliveries, settlements, returns and payments dated after it are left
	 * out. Returns made before 1.8.0 have no date and always count.
	 *
	 * @param int[]  $products Product ids; empty = every product.
	 * @param string $as_of    Y-m-d or ''.
	 * @return array<int, array[]>
	 */
	public static function summary_by_product( array $products = array(), string $as_of = '' ): array {
		$want  = array_flip( array_map( 'intval', $products ) );
		$as_of = '' !== $as_of ? self::date( $as_of ) : '';
		$today = self::today();
		$upto  = '' !== $as_of ? $as_of : $today;
		$ids   = get_posts(
			array(
				'post_type'        => self::CPT,
				'post_status'      => 'publish',
				'posts_per_page'   => 1000,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		$acc   = array(); // [pid][uid] => row.
		$later = array(); // [uid] => pay order ids dated after $upto.
		foreach ( $ids as $cid ) {
			$r = self::raw( (int) $cid );
			if ( null === $r || (string) $r['given'] > $upto ) {
				continue;
			}
			$uid = (int) $r['account'];

			// Dated returns up to the day; the undated rest always counts.
			$ret_dated = array();
			$ret_after = array();
			foreach ( (array) ( $r['rets'] ?? array() ) as $rt ) {
				foreach ( (array) ( $rt['lines'] ?? array() ) as $pid => $q ) {
					$key = (string) ( $rt['date'] ?? '' ) > $upto ? 'after' : 'dated';
					if ( 'after' === $key ) {
						$ret_after[ (int) $pid ] = ( $ret_after[ (int) $pid ] ?? 0 ) + (int) $q;
					} else {
						$ret_dated[ (int) $pid ] = ( $ret_dated[ (int) $pid ] ?? 0 ) + (int) $q;
					}
				}
			}
			foreach ( (array) ( $r['pays'] ?? array() ) as $py ) {
				if ( (string) ( $py['date'] ?? '' ) > $upto ) {
					$later[ $uid ][ (int) $py['order'] ] = true;
				}
			}

			foreach ( $r['lines'] as $l ) {
				$pid = (int) $l['p'];
				if ( $want && ! isset( $want[ $pid ] ) ) {
					continue;
				}
				if ( ! isset( $acc[ $pid ][ $uid ] ) ) {
					$acc[ $pid ][ $uid ] = array(
						'account'  => $uid,
						'given'    => 0,
						'first'    => (string) $r['given'],
						'sold'     => 0,
						'returned' => 0,
						'due'      => '',
						'pc'       => (int) $l['pc'],
						'sold_c'   => 0,
						'coll_c'   => 0,
						'owed_c'   => 0,
					);
				}
				$row              = &$acc[ $pid ][ $uid ];
				$row['given']    += (int) $l['q'];
				$row['first']     = min( $row['first'], (string) $r['given'] );
				$row['pc']        = (int) $l['pc'];
				$row['returned'] += max( 0, (int) $l['ret'] - ( $ret_after[ $pid ] ?? 0 ) );
				$sold_here        = 0;
				foreach ( $r['orders'] as $o ) {
					if ( ! empty( $o['gone'] ) || (string) $o['date'] > $upto || ! isset( $o['lines'][ $pid ] ) ) {
						continue;
					}
					$q          = (int) $o['lines'][ $pid ];
					$value      = (int) $l['pc'] * $q;
					$sold_here += $q;
					$paid       = (string) $o['paid'];
					$by_parts   = '' !== (string) ( $o['by'] ?? '' );
					if ( '' !== $paid && ! $by_parts && $paid <= $upto ) {
						$col = $value;
					} else {
						$col = isset( $o['part'][ $pid ] ) ? (int) $o['part'][ $pid ] : 0;
					}
					$row['sold_c'] += $value;
					$row['coll_c'] += $col;
				}
				$row['sold'] += $sold_here;
				$open         = (int) $l['q'] - $sold_here - max( 0, (int) $l['ret'] - ( $ret_after[ $pid ] ?? 0 ) );
				if ( $open > 0 && ( '' === $row['due'] || (string) $r['due'] < $row['due'] ) ) {
					$row['due'] = (string) $r['due'];
				}
				unset( $row );
			}
		}

		// Payments dated after the day: their exact shares come off.
		foreach ( $later as $uid => $orders ) {
			foreach ( array_keys( $orders ) as $oid ) {
				$order = wc_get_order( (int) $oid );
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				foreach ( $order->get_items() as $item ) {
					if ( ! $item instanceof WC_Order_Item_Product || '1' !== (string) $item->get_meta( self::PART_META ) ) {
						continue;
					}
					$pid = (int) $item->get_product_id();
					if ( ! isset( $acc[ $pid ][ $uid ] ) ) {
						continue;
					}
					$share = $item->get_meta( self::SHARE_META );
					$cents = '' !== (string) $share ? (int) $share : (int) round( ( (float) $item->get_total() + (float) $item->get_total_tax() ) * 100 );
					$acc[ $pid ][ $uid ]['coll_c'] = max( 0, $acc[ $pid ][ $uid ]['coll_c'] - $cents );
				}
			}
		}

		$out = array();
		foreach ( $acc as $pid => $rows ) {
			foreach ( $rows as $uid => $row ) {
				$open = max( 0, $row['given'] - $row['sold'] - $row['returned'] );
				$owed = max( 0, $row['sold_c'] - $row['coll_c'] );
				$out[ (int) $pid ][] = array(
					'account'      => (int) $uid,
					'name'         => self::account_name( (int) $uid ),
					'city'         => (string) get_user_meta( (int) $uid, 'billing_city', true ),
					'given'        => (int) $row['given'],
					'first'        => (string) $row['first'],
					'sold'         => (int) $row['sold'],
					'returned'     => (int) $row['returned'],
					'open'         => $open,
					'due'          => $open > 0 ? (string) $row['due'] : '',
					'overdue'      => $open > 0 && '' !== $row['due'] && $row['due'] < $upto,
					'price'        => self::money( (int) $row['pc'] ),
					'sold_value'   => self::money( (int) $row['sold_c'] ),
					'collected'    => self::money( (int) $row['coll_c'] ),
					'owed'         => self::money( $owed ),
					'sold_value_c' => (int) $row['sold_c'],
					'collected_c'  => (int) $row['coll_c'],
					'owed_c'       => $owed,
				);
			}
			usort(
				$out[ (int) $pid ],
				static function ( $a, $b ) {
					return $b['given'] <=> $a['given'] ?: strcmp( $a['name'], $b['name'] );
				}
			);
		}
		ksort( $out );
		return $out;
	}

	/* =====================================================================
	 * 1.8.0: channel and bookstore name on orders made before 1.8.0
	 * =================================================================== */

	/**
	 * The settlement and payment orders of an account (from its consignment
	 * records): order id => kind (settlement | payment).
	 *
	 * @return array<int, string>
	 */
	private static function account_orders( int $account ): array {
		$out = array();
		foreach ( self::query( array( 'account' => $account, 'limit' => 500 ) ) as $c ) {
			$r = self::raw( (int) $c['id'] );
			if ( null === $r ) {
				continue;
			}
			foreach ( $r['orders'] as $o ) {
				$out[ (int) $o['id'] ] = 'settlement';
			}
			foreach ( (array) ( $r['pays'] ?? array() ) as $py ) {
				$out[ (int) $py['order'] ] = 'payment';
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Sets the channel «Παρακαταθήκες» and the bookstore's name on an
	 * account's settlement and payment orders made before 1.8.0. Meta only:
	 * never an amount, a status or stock. Before writing, the old values
	 * are kept in the option tra_meta_fix_backup (order id => {channel,
	 * store}, the first value seen is never overwritten); $restore puts
	 * them back. $only limits it to these order ids (they must belong to
	 * the account). $dry = true changes nothing and shows what would.
	 *
	 * @param int[] $only Order ids; empty = all of the account's.
	 * @return array|WP_Error {dry_run, restore, account, name, orders: [{order, kind, status, total, channel_before, store_before, channel_after, store_after, changed}], changed}
	 */
	public static function meta_fix( int $account, array $only = array(), bool $dry = true, bool $restore = false ) {
		if ( $account <= 0 || ! get_userdata( $account ) instanceof WP_User ) {
			return new WP_Error( 'trc_account', __( 'Διάλεξε λογαριασμό χονδρικής.', 'trade-accounts' ) );
		}
		$mine = self::account_orders( $account );
		$only = array_values( array_unique( array_filter( array_map( 'intval', $only ) ) ) );
		foreach ( $only as $oid ) {
			if ( ! isset( $mine[ $oid ] ) ) {
				/* translators: %d: order number */
				return new WP_Error( 'trc_order', sprintf( __( 'Η παραγγελία #%d δεν είναι παραγγελία παρακαταθήκης αυτού του λογαριασμού.', 'trade-accounts' ), $oid ) );
			}
		}
		$list   = $only ? array_intersect_key( $mine, array_flip( $only ) ) : $mine;
		$backup = get_option( self::FIX_BACKUP, array() );
		$backup = is_array( $backup ) ? $backup : array();
		$name   = self::account_name( $account );
		$rows   = array();
		$count  = 0;
		foreach ( $list as $oid => $kind ) {
			$order = wc_get_order( (int) $oid );
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$ch_b = (string) $order->get_meta( self::RS_CHANNEL_META );
			$st_b = (string) $order->get_meta( self::STORE_META );
			if ( $restore ) {
				if ( ! isset( $backup[ $oid ] ) ) {
					continue;
				}
				$ch_a = (string) $backup[ $oid ]['channel'];
				$st_a = (string) $backup[ $oid ]['store'];
			} else {
				$ch_a = self::CHANNEL;
				$st_a = $name;
			}
			$changed = $ch_a !== $ch_b || $st_a !== $st_b;
			$rows[]  = array(
				'order'          => (int) $oid,
				'kind'           => $kind,
				'status'         => (string) $order->get_status(),
				'total'          => wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
				'channel_before' => $ch_b,
				'store_before'   => $st_b,
				'channel_after'  => $ch_a,
				'store_after'    => $st_a,
				'changed'        => $changed,
			);
			if ( ! $changed ) {
				continue;
			}
			++$count;
			if ( $dry ) {
				continue;
			}
			if ( ! $restore && ! isset( $backup[ $oid ] ) ) {
				$backup[ $oid ] = array(
					'channel' => $ch_b,
					'store'   => $st_b,
					'at'      => gmdate( 'c' ),
				);
				update_option( self::FIX_BACKUP, $backup, false );
			}
			foreach ( array( self::RS_CHANNEL_META => $ch_a, self::STORE_META => $st_a ) as $k => $v ) {
				if ( '' === $v ) {
					$order->delete_meta_data( $k );
				} else {
					$order->update_meta_data( $k, $v );
				}
			}
			$order->save_meta_data();
			if ( $restore ) {
				unset( $backup[ $oid ] );
				update_option( self::FIX_BACKUP, $backup, false );
			}
		}
		if ( ! $dry && $count > 0 ) {
			do_action( 'rs_invalidate_cache' );
		}
		return array(
			'dry_run' => $dry,
			'restore' => $restore,
			'account' => $account,
			'name'    => $name,
			'changed' => $count,
			'orders'  => $rows,
		);
	}

	/** Open copies, overdue consignments and value at bookstores, for the tab's header. */
	public static function summary(): array {
		$open    = self::query( array( 'state' => 'open' ) );
		$copies  = 0;
		$value   = 0;
		$overdue = 0;
		$pending = 0;
		foreach ( $open as $c ) {
			$copies += $c['totals']['open'];
			$value  += (int) self::cents( $c['totals']['open_value'] );
			$overdue += 'overdue' === $c['state'] ? 1 : 0;
		}
		$sold      = 0;
		$collected = 0;
		foreach ( self::query( array( 'state' => 'all' ) ) as $c ) {
			$pending   += (int) self::cents( $c['totals']['to_collect'] );
			$collected += (int) self::cents( $c['totals']['collected'] );
		}
		$sold = $pending + $collected;
		return array(
			'consignments' => count( $open ),
			'copies'       => $copies,
			'open_value'   => self::money( $value ),
			'overdue'      => $overdue,
			'to_collect'   => self::money( $pending ),
			// 1.9.0: settled value and the part of it already collected.
			'sold_value'   => self::money( $sold ),
			'collected'    => self::money( $collected ),
		);
	}

	/* =====================================================================
	 * 1.9.0: the publisher's overview (totals, per bookstore, per title)
	 * =================================================================== */

	/**
	 * The whole consignment picture as of today, read only: totals, one row
	 * per bookstore (trade account) and one row per title, each title with
	 * its bookstores. Money in VAT-included strings plus _c cents.
	 * Collected per title is the pro rata share of the bookstore's payments
	 * («Είσπραξη ποσού»), not money paid for that title as such.
	 * No e-mail addresses or contact persons: business name and city only.
	 */
	public static function overview(): array {
		$by_pid = self::summary_by_product();
		$all    = self::query(
			array(
				'state' => 'all',
				'limit' => 500,
			)
		);

		$blank = array(
			'given'    => 0,
			'sold'     => 0,
			'returned' => 0,
			'open'     => 0,
			'open_c'   => 0,
			'sold_c'   => 0,
			'coll_c'   => 0,
			'owed_c'   => 0,
		);
		$tot   = $blank + array(
			'consignments' => 0,
			'open_cons'    => 0,
			'overdue'      => 0,
		);
		$acc   = array(); // uid => row.
		$names = array(); // pid => {name, isbn}.
		$prod  = array(); // pid => row.

		foreach ( $all as $c ) {
			$uid = (int) $c['account']['id'];
			if ( ! isset( $acc[ $uid ] ) ) {
				$acc[ $uid ] = $blank + array(
					'account'      => $uid,
					'name'         => (string) $c['account']['name'],
					'city'         => (string) $c['account']['city'],
					'consignments' => 0,
					'open_cons'    => 0,
					'overdue'      => 0,
					'last_payment' => '',
					'next_check'   => '',
					'first'        => (string) $c['given'],
				);
			}
			$a                  = &$acc[ $uid ];
			$a['consignments'] += 1;
			$a['first']         = min( $a['first'], (string) $c['given'] );
			$tot['consignments'] += 1;
			if ( 'closed' !== $c['state'] ) {
				$a['open_cons']   += 1;
				$tot['open_cons'] += 1;
				if ( '' !== $c['next_check'] && ( '' === $a['next_check'] || $c['next_check'] < $a['next_check'] ) ) {
					$a['next_check'] = (string) $c['next_check'];
				}
			}
			if ( 'overdue' === $c['state'] ) {
				$a['overdue']   += 1;
				$tot['overdue'] += 1;
			}
			foreach ( $c['payments'] as $py ) {
				$d = (string) ( $py['date'] ?? '' );
				if ( $d > $a['last_payment'] ) {
					$a['last_payment'] = $d;
				}
			}
			foreach ( $c['lines'] as $l ) {
				$pid = (int) $l['product'];
				if ( ! isset( $names[ $pid ] ) ) {
					$names[ $pid ] = array(
						'name' => (string) $l['name'],
						'isbn' => (string) $l['isbn'],
					);
				}
				$oc                     = (int) self::cents( $l['open_value'] );
				$a['open_c']           += $oc;
				$prod[ $pid ]['open_c'] = ( $prod[ $pid ]['open_c'] ?? 0 ) + $oc;
			}
			unset( $a );
		}

		foreach ( $by_pid as $pid => $rows ) {
			$p = $blank + array(
				'product'  => (int) $pid,
				'name'     => $names[ $pid ]['name'] ?? '',
				'isbn'     => $names[ $pid ]['isbn'] ?? '',
				'accounts' => 0,
				'rows'     => array(),
			);
			$p['open_c'] = (int) ( $prod[ $pid ]['open_c'] ?? 0 );
			foreach ( $rows as $r ) {
				$uid           = (int) $r['account'];
				$p['accounts'] += 1;
				foreach ( array( 'given', 'sold', 'returned', 'open' ) as $k ) {
					$p[ $k ] += (int) $r[ $k ];
					if ( isset( $acc[ $uid ] ) ) {
						$acc[ $uid ][ $k ] += (int) $r[ $k ];
					}
				}
				$map = array(
					'sold_c' => 'sold_value_c',
					'coll_c' => 'collected_c',
					'owed_c' => 'owed_c',
				);
				foreach ( $map as $k => $src ) {
					$p[ $k ] += (int) $r[ $src ];
					if ( isset( $acc[ $uid ] ) ) {
						$acc[ $uid ][ $k ] += (int) $r[ $src ];
					}
				}
				$p['rows'][] = array(
					'account'   => $uid,
					'name'      => (string) $r['name'],
					'city'      => (string) $r['city'],
					'given'     => (int) $r['given'],
					'sold'      => (int) $r['sold'],
					'returned'  => (int) $r['returned'],
					'open'      => (int) $r['open'],
					'due'       => (string) $r['due'],
					'overdue'   => (bool) $r['overdue'],
					'sold_c'    => (int) $r['sold_value_c'],
					'coll_c'    => (int) $r['collected_c'],
					'owed_c'    => (int) $r['owed_c'],
				);
			}
			if ( '' === $p['name'] ) {
				$wp        = wc_get_product( (int) $pid );
				$p['name'] = $wp instanceof WC_Product ? $wp->get_name() : '#' . (int) $pid;
			}
			$prod[ $pid ] = $p;
		}
		$prod = array_filter(
			$prod,
			static function ( $p ) {
				return isset( $p['product'] );
			}
		);

		foreach ( $acc as $a ) {
			foreach ( array_keys( $blank ) as $k ) {
				$tot[ $k ] += (int) $a[ $k ];
			}
		}

		$money = static function ( array $r ): array {
			foreach ( array( 'open', 'sold', 'coll', 'owed' ) as $k ) {
				$c                                                = (int) $r[ $k . '_c' ];
				$r[ 'open' === $k ? 'open_value' : ( 'sold' === $k ? 'sold_value' : ( 'coll' === $k ? 'collected' : 'owed' ) ) ] = self::money( $c );
			}
			$r['collected_c']  = (int) $r['coll_c'];
			$r['sold_value_c'] = (int) $r['sold_c'];
			$r['open_value_c'] = (int) $r['open_c'];
			unset( $r['coll_c'], $r['sold_c'], $r['open_c'] );
			return $r;
		};

		$accounts = array_map( $money, array_values( $acc ) );
		usort(
			$accounts,
			static function ( $a, $b ) {
				return $b['owed_c'] <=> $a['owed_c'] ?: strcmp( $a['name'], $b['name'] );
			}
		);
		$products = array();
		foreach ( $prod as $p ) {
			$p['rows']  = array_map(
				static function ( $r ) use ( $money ) {
					$r['open_c'] = 0;
					$r           = $money( $r );
					unset( $r['open_value'], $r['open_value_c'] );
					return $r;
				},
				$p['rows']
			);
			$products[] = $money( $p );
		}
		usort(
			$products,
			static function ( $a, $b ) {
				return $b['owed_c'] <=> $a['owed_c'] ?: ( $b['open'] <=> $a['open'] ?: strcmp( $a['name'], $b['name'] ) );
			}
		);

		return array(
			'as_of'    => self::today(),
			'totals'   => $money( $tot ) + array( 'accounts' => count( $accounts ) ),
			'accounts' => $accounts,
			'products' => $products,
		);
	}

	/* =====================================================================
	 * Product screen
	 * =================================================================== */

	public static function product_box(): void {
		global $product_object;
		if ( ! $product_object instanceof WC_Product || ! $product_object->get_id() ) {
			return;
		}
		$rows = self::open_lines( array( $product_object->get_id() ) );
		$rows = isset( $rows[ $product_object->get_id() ] ) ? $rows[ $product_object->get_id() ] : array();
		$n    = array_sum( wp_list_pluck( $rows, 'open' ) );
		echo '<p class="form-field"><label>' . esc_html__( 'Σε παρακαταθήκη', 'trade-accounts' ) . '</label>';
		if ( ! $rows ) {
			echo '<span class="description">' . esc_html__( 'κανένα τεμάχιο σε βιβλιοπωλεία', 'trade-accounts' ) . '</span>';
		} else {
			$per = array();
			foreach ( $rows as $row ) {
				$per[ $row['name'] ] = ( isset( $per[ $row['name'] ] ) ? $per[ $row['name'] ] : 0 ) + (int) $row['open'];
			}
			$names = array();
			foreach ( $per as $name => $open ) {
				$names[] = $name . ' (' . $open . ')';
			}
			/* translators: 1: copies, 2: list of bookstores */
			echo '<span class="description">' . esc_html( sprintf( __( '%1$d τεμάχια: %2$s', 'trade-accounts' ), $n, implode( ', ', $names ) ) ) . '</span>';
		}
		echo '</p>';
	}

	/* =====================================================================
	 * REST (read): /wc/v3/tra/consignments
	 * =================================================================== */

	public static function rest(): void {
		register_rest_route(
			'wc/v3',
			'/tra/consignments',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_list' ),
				'permission_callback' => array( __CLASS__, 'rest_allowed' ),
				'args'                => array(
					'state'   => array(
						'type'    => 'string',
						'enum'    => array( 'all', 'open', 'overdue', 'closed' ),
						'default' => 'all',
					),
					'account' => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'product' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
		register_rest_route(
			'wc/v3',
			'/tra/consignments/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_one' ),
				'permission_callback' => array( __CLASS__, 'rest_allowed' ),
			)
		);
	}

	public static function rest_allowed(): bool {
		return current_user_can( Trade_Accounts::cap() );
	}

	public static function rest_list( WP_REST_Request $req ): WP_REST_Response {
		$list = self::query(
			array(
				'state'   => (string) $req->get_param( 'state' ),
				'account' => (int) $req->get_param( 'account' ),
				'product' => (int) $req->get_param( 'product' ),
			)
		);
		$res = new WP_REST_Response(
			array(
				'v'            => 1,
				'sent'         => gmdate( 'c' ),
				'summary'      => self::summary(),
				'consignments' => $list,
			)
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/** @return WP_REST_Response|WP_Error */
	public static function rest_one( WP_REST_Request $req ) {
		$c = self::get( (int) $req['id'] );
		if ( null === $c ) {
			return new WP_Error( 'trc_none', 'Consignment not found.', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( $c );
	}

	/* =====================================================================
	 * Abilities (registered by TRA_Abilities when the module is on)
	 * =================================================================== */

	public static function ability_defs(): array {
		$id    = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'Consignment id (from consignments-list).',
		);
		$date  = array(
			'type'        => 'string',
			'description' => 'Local date YYYY-MM-DD; empty = today.',
		);
		$count = array(
			'type'                 => 'object',
			'description'          => 'Product id => copies, e.g. {"77133": 2}.',
			'additionalProperties' => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
		);
		return array(
			'consignments-list'  => array(
				'label'       => 'Trade Accounts: consignments',
				'description' => 'Books given to bookstores on consignment: account, delivery and settle-by dates, state (open, overdue, closed), next check date, lines (given, sold, returned, still at the bookstore, unit price), settlement orders (on-hold until paid, then completed) and history. Filters: state, account, product. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'state'   => array(
							'type' => 'string',
							'enum' => array( 'all', 'open', 'overdue', 'closed' ),
						),
						'account' => array( 'type' => 'integer' ),
						'product' => array( 'type' => 'integer' ),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'ab_list' ),
			),
			'consignment-create' => array(
				'label'       => 'Trade Accounts: record a consignment',
				'description' => 'Records books given to a trade account on consignment. Copies leave the stock of products that manage stock; nothing is a sale yet (no order, nothing in Revenue Splitter). Price per line as a decimal string, VAT included; empty = the account\'s trade price. due empty = delivery + the default days of the settings.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'account' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'User id of the trade account (accounts-list).',
						),
						'given'   => $date,
						'due'     => $date,
						'doc'     => array(
							'type'      => 'string',
							'maxLength' => 60,
						),
						'note'    => array(
							'type'      => 'string',
							'maxLength' => 2000,
						),
						'lines'   => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => self::MAX_LINES,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'product' => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
									'qty'     => array(
										'type'    => 'integer',
										'minimum' => 1,
										'maximum' => self::MAX_QTY,
									),
									'price'   => array( 'type' => 'string' ),
								),
								'required'             => array( 'product', 'qty' ),
								'additionalProperties' => false,
							),
						),
					),
					'required'             => array( 'account', 'lines' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ab_create' ),
			),
			'consignment-settle' => array(
				'label'       => 'Trade Accounts: settle a consignment',
				'description' => 'Records what the bookstore sold and returned. Sold copies become one WooCommerce order for the account in status on-hold (not counted by Revenue Splitter until paid; no e-mails; stock not touched again). Returned copies go back to stock.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'       => $id,
						'sold'     => $count,
						'returned' => $count,
						'date'     => $date,
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ab_settle' ),
			),
			'consignment-paid'   => array(
				'label'       => 'Trade Accounts: mark a settlement paid',
				'description' => 'The money of a settlement order was collected: the order becomes completed (paid on date) and from then on counts in Revenue Splitter and the reports. Sends the bookstore no e-mail unless the setting says so.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'    => $id,
						'order' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'date'  => $date,
					),
					'required'             => array( 'id', 'order' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ab_paid' ),
			),
			'consignment-payment' => array(
				'label'       => 'Trade Accounts: amount paid by a bookstore',
				'description' => 'A bookstore paid a round sum (VAT included) for consignments: it is shared among all its sold, not yet paid copies in proportion to their value, and one completed order is made with a line per title for its share (quantity = copies this payment completes, 0 for a part of a copy), so Revenue Splitter splits it to the creators. Settlement orders paid in full this way are cancelled without stock change. dry_run = true only shows the sharing. Refused when the amount is more than what the account owes for settled copies.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'account' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'User id of the trade account (accounts-list).',
						),
						'amount'  => array(
							'type'        => 'string',
							'description' => 'Amount paid, VAT included, decimal string (e.g. "150" or "150,00").',
						),
						'date'    => $date,
						'note'    => array(
							'type'      => 'string',
							'maxLength' => 500,
						),
						'dry_run' => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'account', 'amount' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ab_pay' ),
			),
			'consignment-summary'  => array(
				'label'       => 'Trade Accounts: consignments per title and bookstore',
				'description' => 'Per product and bookstore (trade account): copies given (and first delivery date), sold (settled), returned, still on the shelf (with the earliest settle-by date), sold value, money collected and money still owed (VAT included). Optional product_ids and as_of (YYYY-MM-DD: the picture at the end of that day). Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'product_ids' => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'maxItems' => 200,
						),
						'as_of'       => array( 'type' => 'string' ),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'ab_summary' ),
			),
			'consignment-overview' => array(
				'label'       => 'Trade Accounts: consignments overview',
				'description' => 'The publisher\'s whole consignment picture as of today: totals (consignments, open, overdue, copies given / sold / returned / on the shelf, shelf value, sold value, collected, still owed), one row per bookstore (business name and city only, with last payment date and next check) and one row per title with its bookstores. Money VAT included, as strings plus _c cents. Collected per title is the pro rata share of the bookstore\'s payments. No e-mail addresses or contact persons. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'ab_overview' ),
			),
			'consignment-meta-fix' => array(
				'label'       => 'Trade Accounts: label older consignment orders',
				'description' => 'Sets the Revenue Splitter channel «Παρακαταθήκες» (order meta _rs_channel) and the bookstore\'s name (order meta _tra_store) on an account\'s settlement and payment orders made before Trade Accounts 1.8.0, so the author portal shows them as receipts from that bookstore. Meta only: never amounts, statuses or stock; no share changes. dry_run (default true) only lists the orders with their values before and after. The old values are kept in a backup first; restore = true puts them back. Optional orders limits it to these order ids of the account.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'account' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'User id of the trade account (accounts-list).',
						),
						'orders'  => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'maxItems' => 500,
						),
						'dry_run' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'restore' => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'account' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'ab_meta_fix' ),
			),
			'consignment-correct' => array(
				'label'       => 'Trade Accounts: correct a quantity',
				'description' => 'Fixes a wrong record on one title of a consignment (nothing physically moved): sets the copies given and/or lowers the copies recorded as returned, with a reason kept in the history. Corrected copies never count as returned; a real return is a settlement. given ≥ sold + returned; given 0 removes a title never settled. Stock (if managed) moves by the change of copies out of the shop.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'       => $id,
						'product'  => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'given'    => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => self::MAX_QTY,
						),
						'returned' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'reason'   => array(
							'type'      => 'string',
							'minLength' => 3,
							'maxLength' => 500,
						),
					),
					'required'             => array( 'id', 'product', 'reason' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ab_correct' ),
			),
			'consignment-extend' => array(
				'label'       => 'Trade Accounts: new settle-by date',
				'description' => 'Moves the settle-by date of a consignment and/or adds a note to its history (doc = delivery note number).',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'   => $id,
						'due'  => array( 'type' => 'string' ),
						'note' => array(
							'type'      => 'string',
							'maxLength' => 2000,
						),
						'doc'  => array(
							'type'      => 'string',
							'maxLength' => 60,
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'ab_extend' ),
			),
		);
	}

	public static function ab_list( $in = null ): array {
		$in   = is_array( $in ) ? $in : array();
		$list = self::query( $in );
		return array(
			'summary'      => self::summary(),
			'count'        => count( $list ),
			'consignments' => $list,
		);
	}

	public static function ab_create( $in = null ) {
		$id = self::create( is_array( $in ) ? $in : array() );
		return is_wp_error( $id ) ? $id : self::get( (int) $id );
	}

	public static function ab_settle( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$res = self::settle(
			isset( $in['id'] ) ? (int) $in['id'] : 0,
			isset( $in['sold'] ) && is_array( $in['sold'] ) ? $in['sold'] : array(),
			isset( $in['returned'] ) && is_array( $in['returned'] ) ? $in['returned'] : array(),
			isset( $in['date'] ) ? (string) $in['date'] : ''
		);
		return is_wp_error( $res ) ? $res : array_merge( $res, array( 'consignment' => self::get( (int) $in['id'] ) ) );
	}

	public static function ab_paid( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$res = self::paid( isset( $in['id'] ) ? (int) $in['id'] : 0, isset( $in['order'] ) ? (int) $in['order'] : 0, isset( $in['date'] ) ? (string) $in['date'] : '' );
		return is_wp_error( $res ) ? $res : self::get( (int) $in['id'] );
	}

	public static function ab_pay( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		return self::pay(
			isset( $in['account'] ) ? (int) $in['account'] : 0,
			isset( $in['amount'] ) ? (string) $in['amount'] : '',
			isset( $in['date'] ) ? (string) $in['date'] : '',
			isset( $in['note'] ) ? (string) $in['note'] : '',
			! empty( $in['dry_run'] )
		);
	}

	public static function ab_summary( $in = null ): array {
		$in   = is_array( $in ) ? $in : array();
		$ids  = isset( $in['product_ids'] ) && is_array( $in['product_ids'] ) ? array_slice( array_map( 'absint', $in['product_ids'] ), 0, 200 ) : array();
		$date = isset( $in['as_of'] ) ? self::date( (string) $in['as_of'] ) : '';
		return array(
			'as_of'    => '' !== $date ? $date : self::today(),
			'products' => self::summary_by_product( array_filter( $ids ), $date ),
		);
	}

	public static function ab_overview( $in = null ): array {
		unset( $in );
		return self::overview();
	}

	public static function ab_meta_fix( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		return self::meta_fix(
			isset( $in['account'] ) ? (int) $in['account'] : 0,
			isset( $in['orders'] ) && is_array( $in['orders'] ) ? $in['orders'] : array(),
			! isset( $in['dry_run'] ) || ! empty( $in['dry_run'] ),
			! empty( $in['restore'] )
		);
	}

	public static function ab_correct( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		return self::correct(
			isset( $in['id'] ) ? (int) $in['id'] : 0,
			isset( $in['product'] ) ? (int) $in['product'] : 0,
			isset( $in['given'] ) && is_numeric( $in['given'] ) ? (int) $in['given'] : null,
			isset( $in['returned'] ) && is_numeric( $in['returned'] ) ? (int) $in['returned'] : null,
			isset( $in['reason'] ) ? (string) $in['reason'] : ''
		);
	}

		public static function ab_extend( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		$id = isset( $in['id'] ) ? (int) $in['id'] : 0;
		if ( ! empty( $in['due'] ) ) {
			$res = self::extend( $id, (string) $in['due'] );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		if ( isset( $in['note'] ) || isset( $in['doc'] ) ) {
			$res = self::note( $id, isset( $in['note'] ) ? (string) $in['note'] : '', isset( $in['doc'] ) ? (string) $in['doc'] : null );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		$c = self::get( $id );
		return null === $c ? new WP_Error( 'trc_none', 'Consignment not found.' ) : $c;
	}
}
