<?php
/**
 * RS_Author_Shop — «Αγόρασε αντίτυπα» in the Author Portal (1.34.0).
 *
 * 1.34.1 (Chris 2026-12-29): a button near the top of the portal with
 * both discounts, and the terms as a list (each discount, other
 * publishers' titles not included, shipping charged as usual). The title
 * tables take the portal's own table style, so a theme's light table
 * background no longer hides their text.
 *
 * Asked by Chris on 2026-12-29: a creator signed in to the portal buys
 * copies of their own titles at the author's discount (default 50 %) and
 * of our other authors' titles at a smaller one (default 40 %). Design and
 * his answers (cards 2026-12-29): notes/rs-author-purchase/01-sxediasmos.md.
 *
 *  - Off by default. Settings (option rs_ap_settings, box at the end of
 *    «RS Αντίτυπα», abilities author-purchase-get / author-purchase-set):
 *    on, the two percentages (0 = that group closed), the most copies per
 *    title in one cart, beneficiaries who are not authors (e.g. the
 *    publisher itself), excluded categories, digital products allowed.
 *  - Own titles: RS_Profile::titles() (the product's own split names the
 *    beneficiary, or the Featured Creators author term). Other authors'
 *    titles: products with their own split (not the default one) that
 *    name a beneficiary who is not the buyer and not in «not authors».
 *    Never: products without their own split (e.g. Book Feed titles of
 *    other publishers), gift cards, bundles and other product types,
 *    drafts, products without a regular price, excluded categories, and
 *    digital products unless the setting allows them.
 *  - Price: regular price × (100 − percent) / 100, rounded to the shop's
 *    decimals; a lower sale price wins.
 *  - Cart: the form adds normal WooCommerce cart lines with the cart item
 *    data rs_ap {ben, kind}. The price is set on every calculation
 *    (priority 50, after Product Bundles 20 and Discount Rules 30) and when
 *    the cart loads from the session, and only while the portal session
 *    of the same beneficiary is open (RS_Portal::current()). Otherwise the
 *    line is removed with a notice, so it is never charged at the author's
 *    price without the session, and never silently at full price either.
 *    No coupon (also not a Discount Rules cart rule) applies to these
 *    lines; Discount Rules' line data is dropped. The quantity is cut to
 *    the setting per title.
 *  - Fixed book price (card 4, «Όλα ελεύθερα»): the lines are exempt from
 *    Product Formats' safety net through noxpress_book_price_exempt (PF
 *    1.7.0+), for that cart line's product object only.
 *  - Order: line meta _rs_ap_ben, _rs_ap_kind, _rs_ap_pct, _rs_ap_regular;
 *    order meta _rs_ap_ben. Own titles (card 2, «Όχι, εκτός ποσοστών») are
 *    flagged «Εκτός ποσοστών» with the reason author_buyout through
 *    RS_Exclude::apply(), so they never count in shares and become «Αγορά
 *    από τον συγγραφέα» movements of the copies register once paid. Other
 *    authors' titles (card 3) count normally, on the price paid. An order
 *    note and a line in the admin's order e-mails say who bought.
 *  - Portal: «Οι αγορές σου» from the log rs_ap_log (latest 2000 purchases,
 *    order id, beneficiary, date, lines, total), with the order's current
 *    status.
 *  - Limits: nonce + same-origin POST, the beneficiary of the session
 *    only, 30 «Στο καλάθι» per beneficiary per hour.
 *
 * @package RevenueSplitter
 */

defined( 'ABSPATH' ) || exit;

final class RS_Author_Shop {

	const OPT       = 'rs_ap_settings';
	const LOG       = 'rs_ap_log';
	const LOG_MAX   = 2000;
	const KEY       = 'rs_ap';
	const ACT       = 'rs_ap_add';
	const NONCE     = 'rs_ap_add';
	const ADMIN_ACT = 'rs_ap_save';
	const MSG       = 'rs_ap_msg';
	const RL_MAX    = 30;
	const QTY_CAP   = 500;
	const SHOW      = 20;

	/** @var array<int,bool> spl_object_id of the product objects that carry the author's price. */
	private static $marked = array();

	/** @var array<string,array> beneficiary => eligible rows (this request). */
	private static $rows = array();

	/** @var bool */
	private static $notified = false;

	public static function init(): void {
		add_action( 'wp_loaded', array( __CLASS__, 'route' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'route_admin' ) );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'from_session' ), 50, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'prices' ), 50, 1 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart' ), 5 );
		add_filter( 'woocommerce_coupon_get_discount_amount', array( __CLASS__, 'no_coupon' ), 100, 5 );
		add_filter( 'noxpress_book_price_exempt', array( __CLASS__, 'price_exempt' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'line_meta' ), 10, 4 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'finish' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'finish' ), 20, 1 );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email_line' ), 20, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_meta' ) );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'line_badge' ), 11, 2 );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/* =====================================================================
	 * Settings
	 * =================================================================== */

	/** @return array{on:bool,own:float,other:float,max:int,not_authors:string[],cats:int[],digital:bool} */
	public static function settings(): array {
		$s = get_option( self::OPT, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'on'          => ! empty( $s['on'] ),
			'own'         => isset( $s['own'] ) ? self::pct( $s['own'] ) : 50.0,
			'other'       => isset( $s['other'] ) ? self::pct( $s['other'] ) : 40.0,
			'max'         => isset( $s['max'] ) ? max( 1, min( self::QTY_CAP, (int) $s['max'] ) ) : 50,
			'not_authors' => isset( $s['not_authors'] ) && is_array( $s['not_authors'] ) ? array_values( array_map( 'strval', $s['not_authors'] ) ) : array(),
			'cats'        => isset( $s['cats'] ) && is_array( $s['cats'] ) ? array_values( array_filter( array_map( 'absint', $s['cats'] ) ) ) : array(),
			'digital'     => ! empty( $s['digital'] ),
		);
	}

	private static function pct( $v ): float {
		$p = class_exists( 'RS_Beneficiaries' ) ? RS_Beneficiaries::parse_percent( $v ) : ( is_numeric( $v ) ? (float) $v : null );
		return null === $p ? 0.0 : max( 0.0, min( 100.0, (float) $p ) );
	}

	/**
	 * Checks and stores new settings (keys that are left out keep their
	 * value). $dry only shows the result.
	 *
	 * @return array|WP_Error {dry_run, before, after}
	 */
	public static function save_settings( array $in, bool $dry = false ) {
		$before = self::settings();
		$after  = $before;
		if ( isset( $in['on'] ) ) {
			$after['on'] = (bool) $in['on'];
		}
		foreach ( array( 'own', 'other' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$p = RS_Beneficiaries::parse_percent( $in[ $k ] );
				if ( null === $p || $p < 0 || $p > 100 ) {
					return new WP_Error( 'rs_ap_pct', __( 'Το ποσοστό έκπτωσης είναι από 0 έως 100.', 'revenue-splitter' ) );
				}
				$after[ $k ] = (float) $p;
			}
		}
		if ( isset( $in['max'] ) ) {
			$m = (int) $in['max'];
			if ( $m < 1 || $m > self::QTY_CAP ) {
				/* translators: %d: largest allowed number */
				return new WP_Error( 'rs_ap_max', sprintf( __( 'Τα αντίτυπα ανά τίτλο είναι από 1 έως %d.', 'revenue-splitter' ), self::QTY_CAP ) );
			}
			$after['max'] = $m;
		}
		if ( isset( $in['not_authors'] ) ) {
			$names = RS_Beneficiaries::collect_names();
			$list  = array();
			foreach ( (array) $in['not_authors'] as $n ) {
				$n = trim( sanitize_text_field( (string) $n ) );
				if ( '' === $n ) {
					continue;
				}
				if ( ! in_array( $n, $names, true ) ) {
					/* translators: %s: name */
					return new WP_Error( 'rs_ap_ben', sprintf( __( 'Ο δικαιούχος «%s» δεν υπάρχει στο Revenue Splitter.', 'revenue-splitter' ), $n ) );
				}
				$list[] = $n;
			}
			$after['not_authors'] = array_values( array_unique( $list ) );
		}
		if ( isset( $in['cats'] ) ) {
			$cats = array();
			foreach ( (array) $in['cats'] as $c ) {
				$c = absint( $c );
				if ( $c > 0 && term_exists( $c, 'product_cat' ) ) {
					$cats[] = $c;
				}
			}
			$after['cats'] = array_values( array_unique( $cats ) );
		}
		if ( isset( $in['digital'] ) ) {
			$after['digital'] = (bool) $in['digital'];
		}
		if ( ! $dry ) {
			update_option( self::OPT, $after, false );
			self::$rows = array();
		}
		return array(
			'dry_run' => $dry,
			'before'  => $before,
			'after'   => $after,
		);
	}

	/* =====================================================================
	 * Which titles, at which price
	 * =================================================================== */

	/**
	 * The rows the beneficiary may buy, keyed "pid" or "pid:vid".
	 *
	 * @return array<string,array{pid:int,vid:int,kind:string,pct:float,title:string,regular:float,price:float,stock:?int}>
	 */
	public static function rows( string $who ): array {
		if ( isset( self::$rows[ $who ] ) ) {
			return self::$rows[ $who ];
		}
		$set = self::settings();
		$out = array();
		if ( ! $set['on'] || '' === $who ) {
			self::$rows[ $who ] = $out;
			return $out;
		}
		$own = $set['own'] > 0 && class_exists( 'RS_Profile' ) ? array_map( 'intval', RS_Profile::titles( $who ) ) : array();
		$all = array();
		foreach ( $own as $pid ) {
			$all[ $pid ] = 'own';
		}
		if ( $set['other'] > 0 ) {
			foreach ( self::other_titles( $who, $set ) as $pid ) {
				if ( ! isset( $all[ $pid ] ) ) {
					$all[ $pid ] = 'other';
				}
			}
		}
		foreach ( $all as $pid => $kind ) {
			$p = wc_get_product( $pid );
			if ( ! $p instanceof WC_Product || ! self::product_ok( $p, $set ) ) {
				continue;
			}
			$pct = 'own' === $kind ? $set['own'] : $set['other'];
			if ( $p->is_type( 'variable' ) ) {
				foreach ( $p->get_children() as $vid ) {
					$v = wc_get_product( $vid );
					if ( ! $v instanceof WC_Product_Variation || ! self::item_ok( $v, $set ) || ! self::attrs_complete( $v ) ) {
						continue;
					}
					$row = self::row( $pid, (int) $vid, $kind, $pct, $v );
					if ( null !== $row ) {
						$out[ $pid . ':' . $vid ] = $row;
					}
				}
			} elseif ( $p->is_type( 'simple' ) && self::item_ok( $p, $set ) ) {
				$row = self::row( $pid, 0, $kind, $pct, $p );
				if ( null !== $row ) {
					$out[ (string) $pid ] = $row;
				}
			}
		}
		uasort(
			$out,
			static function ( $a, $b ) {
				return array( 'own' === $a['kind'] ? 0 : 1, $a['title'] ) <=> array( 'own' === $b['kind'] ? 0 : 1, $b['title'] );
			}
		);
		self::$rows[ $who ] = $out;
		return $out;
	}

	/** Products with their own split that name another author. @return int[] */
	private static function other_titles( string $who, array $set ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only, one query per request.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''", RS_Beneficiaries::META_KEY ) );
		$out = array();
		foreach ( (array) $ids as $pid ) {
			$pid = (int) $pid;
			if ( 'product' !== get_post_type( $pid ) || ! RS_Beneficiaries::has_override( $pid ) ) {
				continue;
			}
			foreach ( RS_Beneficiaries::get_map( $pid ) as $s ) {
				$n = isset( $s['name'] ) ? (string) $s['name'] : '';
				if ( '' !== $n && $n !== $who && ! in_array( $n, $set['not_authors'], true ) ) {
					$out[] = $pid;
					break;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** The parent product: published, a book we sell, not excluded. */
	private static function product_ok( WC_Product $p, array $set ): bool {
		if ( 'publish' !== $p->get_status() || ! ( $p->is_type( 'simple' ) || $p->is_type( 'variable' ) ) ) {
			return false;
		}
		if ( function_exists( 'gfc_is_gift_card_product' ) && gfc_is_gift_card_product( $p ) ) {
			return false;
		}
		if ( ! empty( $set['cats'] ) && array_intersect( array_map( 'intval', $p->get_category_ids() ), $set['cats'] ) ) {
			return false;
		}
		return true;
	}

	/** A buyable item (simple product or variation). */
	private static function item_ok( WC_Product $p, array $set ): bool {
		if ( ! $p->is_purchasable() || ! $p->is_in_stock() ) {
			return false;
		}
		if ( ! $set['digital'] && ( $p->is_virtual() || $p->is_downloadable() ) ) {
			return false;
		}
		return true;
	}

	private static function attrs_complete( WC_Product_Variation $v ): bool {
		foreach ( $v->get_variation_attributes() as $val ) {
			if ( '' === (string) $val ) {
				return false; // «Any …»: the buyer would have to choose.
			}
		}
		return true;
	}

	private static function row( int $pid, int $vid, string $kind, float $pct, WC_Product $item ): ?array {
		$regular = (string) $item->get_regular_price( 'edit' );
		if ( '' === $regular || ! is_numeric( $regular ) || (float) $regular <= 0 ) {
			return null;
		}
		$price = self::author_price( $item, $pct );
		$title = wp_strip_all_tags( (string) get_the_title( $pid ) );
		if ( $vid > 0 && $item instanceof WC_Product_Variation ) {
			$attrs = wc_get_formatted_variation( $item, true, false, false );
			if ( '' !== trim( wp_strip_all_tags( $attrs ) ) ) {
				$title .= ' — ' . wp_strip_all_tags( $attrs );
			}
		}
		return array(
			'pid'     => $pid,
			'vid'     => $vid,
			'kind'    => $kind,
			'pct'     => $pct,
			'title'   => $title,
			'regular' => (float) $regular,
			'price'   => $price,
			'stock'   => $item->managing_stock() ? (int) $item->get_stock_quantity() : null,
		);
	}

	/** regular × (100 − pct) / 100; a lower sale price wins. */
	public static function author_price( WC_Product $item, float $pct ): float {
		$regular = (float) $item->get_regular_price( 'edit' );
		$dec     = wc_get_price_decimals();
		$price   = round( $regular * ( 100 - $pct ) / 100, $dec );
		$sale    = (string) $item->get_sale_price( 'edit' );
		if ( '' !== $sale && is_numeric( $sale ) && $item->is_on_sale( 'edit' ) && (float) $sale < $price ) {
			$price = (float) $sale;
		}
		return max( 0.0, $price );
	}

	/* =====================================================================
	 * Portal: «Στο καλάθι»
	 * =================================================================== */

	public static function route(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked right below.
		if ( is_admin() || ! isset( $_POST[ self::ACT ] ) ) {
			return;
		}
		if ( ! isset( $_POST['rs_ap_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rs_ap_nonce'] ) ), self::NONCE )
			|| ! RS_Portal::same_origin_post() ) {
			return;
		}
		$back = RS_Portal::portal_url();
		$who  = RS_Portal::current();
		if ( null === $who ) {
			wp_safe_redirect( $back );
			exit;
		}
		$qty = isset( $_POST['rs_ap_qty'] ) && is_array( $_POST['rs_ap_qty'] ) ? wp_unslash( $_POST['rs_ap_qty'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each key and value checked in add().
		$res = self::add( $who, (array) $qty );
		if ( 'ok' !== $res['code'] ) {
			wp_safe_redirect( add_query_arg( self::MSG, $res['code'], $back ) . '#rs-ap' );
			exit;
		}
		wc_add_notice(
			sprintf(
				1 === (int) $res['copies']
					/* translators: %d: number of copies */
					? __( 'Στο καλάθι μπήκε %d αντίτυπο με τιμή συγγραφέα.', 'revenue-splitter' )
					/* translators: %d: number of copies */
					: __( 'Στο καλάθι μπήκαν %d αντίτυπα με τιμή συγγραφέα.', 'revenue-splitter' ),
				(int) $res['copies']
			) . ' ' . __( 'Τα μεταφορικά χρεώνονται κανονικά, ανάλογα με την παραγγελία και τον τρόπο αποστολής που θα διαλέξεις.', 'revenue-splitter' ),
			'success'
		);
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	/**
	 * Adds the chosen rows to the cart.
	 *
	 * @param array $qty "pid" or "pid:vid" => quantity.
	 * @return array{code:string,copies:int} code ok | none | bad | rl | off | cart
	 */
	public static function add( string $who, array $qty ): array {
		$set = self::settings();
		if ( ! $set['on'] ) {
			return array( 'code' => 'off', 'copies' => 0 );
		}
		$rows = self::rows( $who );
		$want = array();
		foreach ( $qty as $k => $n ) {
			$k = (string) $k;
			$n = is_numeric( $n ) ? (int) $n : 0;
			if ( $n <= 0 ) {
				continue;
			}
			if ( ! isset( $rows[ $k ] ) || $n > $set['max'] ) {
				return array( 'code' => 'bad', 'copies' => 0 );
			}
			$want[ $k ] = $n;
		}
		if ( empty( $want ) ) {
			return array( 'code' => 'none', 'copies' => 0 );
		}
		if ( ! self::take_slot( $who ) ) {
			return array( 'code' => 'rl', 'copies' => 0 );
		}
		if ( ! function_exists( 'WC' ) || null === WC()->cart ) {
			if ( function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
			}
			if ( null === WC()->cart ) {
				return array( 'code' => 'cart', 'copies' => 0 );
			}
		}
		$copies = 0;
		foreach ( $want as $k => $n ) {
			$r     = $rows[ $k ];
			$have  = self::in_cart( $who, $r['pid'], $r['vid'] );
			$n     = min( $n, max( 0, $set['max'] - $have ) );
			if ( $n <= 0 ) {
				continue;
			}
			$attrs = array();
			if ( $r['vid'] > 0 ) {
				$v     = wc_get_product( $r['vid'] );
				$attrs = $v instanceof WC_Product_Variation ? $v->get_variation_attributes() : array();
			}
			$key = WC()->cart->add_to_cart(
				$r['pid'],
				$n,
				$r['vid'],
				$attrs,
				array(
					self::KEY => array(
						'ben'  => $who,
						'kind' => $r['kind'],
					),
				)
			);
			if ( $key ) {
				$copies += $n;
			}
		}
		if ( $copies <= 0 ) {
			return array( 'code' => 'bad', 'copies' => 0 );
		}
		// The guest's cart session cookie, before the redirect (WooCommerce sets
		// the cart cookies itself on woocommerce_add_to_cart and shutdown).
		if ( WC()->session instanceof WC_Session_Handler ) {
			WC()->session->set_customer_session_cookie( true );
		}
		return array( 'code' => 'ok', 'copies' => $copies );
	}

	/** Copies of this row already in the cart at the author's price. */
	private static function in_cart( string $who, int $pid, int $vid ): int {
		$n = 0;
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item[ self::KEY ]['ben'] ) && $item[ self::KEY ]['ben'] === $who && (int) $item['product_id'] === $pid && (int) $item['variation_id'] === $vid ) {
				$n += (int) $item['quantity'];
			}
		}
		return $n;
	}

	private static function take_slot( string $who ): bool {
		$k = 'rs_rl_ap_' . md5( $who );
		$n = (int) get_transient( $k );
		if ( $n >= self::RL_MAX ) {
			return false;
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	/* =====================================================================
	 * Cart
	 * =================================================================== */

	/**
	 * Whether a cart line may keep the author's price now: the same
	 * beneficiary's portal session, the feature on, the row still offered.
	 * Returns the row or null.
	 */
	private static function valid( array $item ): ?array {
		if ( empty( $item[ self::KEY ]['ben'] ) ) {
			return null;
		}
		$who = (string) $item[ self::KEY ]['ben'];
		if ( RS_Portal::current() !== $who ) {
			return null;
		}
		$k    = (int) ( $item['variation_id'] ?? 0 ) > 0 ? (int) $item['product_id'] . ':' . (int) $item['variation_id'] : (string) (int) $item['product_id'];
		$rows = self::rows( $who );
		return $rows[ $k ] ?? null;
	}

	/** Sets the author's price on one cart line's product object. */
	private static function set_line_price( array $item, array $row ): void {
		if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
			return;
		}
		self::$marked[ spl_object_id( $item['data'] ) ] = true;
		$item['data']->set_price( wc_format_decimal( $row['price'], wc_get_price_decimals() ) );
	}

	/**
	 * woocommerce_get_cart_item_from_session: the price shows right also
	 * where the cart is read before a calculation (mini-cart).
	 *
	 * @param mixed $item   Cart item.
	 * @param mixed $values Session values.
	 * @return mixed
	 */
	public static function from_session( $item, $values = array() ) {
		try {
			if ( is_array( $item ) && ! empty( $item[ self::KEY ] ) ) {
				$row = self::valid( $item );
				if ( null !== $row ) {
					self::set_line_price( $item, $row );
				}
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		return $item;
	}

	/**
	 * Every cart calculation (priority 50): the author's price, or the line
	 * goes with a notice.
	 *
	 * @param mixed $cart Cart.
	 */
	public static function prices( $cart ): void {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		try {
			$max    = self::settings()['max'];
			$counts = array();
			foreach ( $cart->get_cart() as $key => $item ) {
				if ( empty( $item[ self::KEY ] ) ) {
					continue;
				}
				$row = self::valid( $item );
				if ( null === $row ) {
					unset( $cart->cart_contents[ $key ] );
					self::notice_removed();
					continue;
				}
				$ck   = (string) $item[ self::KEY ]['ben'] . '|' . (int) $item['product_id'] . ':' . (int) $item['variation_id'];
				$have = $counts[ $ck ] ?? 0;
				$qty  = (int) $item['quantity'];
				if ( $have + $qty > $max ) {
					$qty = $max - $have;
					if ( $qty <= 0 ) {
						unset( $cart->cart_contents[ $key ] );
						continue;
					}
					$cart->cart_contents[ $key ]['quantity'] = $qty;
				}
				$counts[ $ck ] = $have + $qty;
				// Discount Rules' line data: this line keeps the author's price only.
				unset( $cart->cart_contents[ $key ]['dsr'] );
				$cart->cart_contents[ $key ][ self::KEY ]['kind'] = $row['kind'];
				self::set_line_price( $cart->cart_contents[ $key ], $row );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/** woocommerce_check_cart_items (also before checkout): same check. */
	public static function check_cart(): void {
		if ( function_exists( 'WC' ) ) {
			self::prices( WC()->cart ); // prices() checks the type (no cart in some requests).
		}
	}

	private static function notice_removed(): void {
		if ( self::$notified || ! function_exists( 'wc_add_notice' ) || wp_doing_cron() ) {
			return;
		}
		self::$notified = true;
		wc_add_notice( __( 'Τα αντίτυπα με τιμή συγγραφέα βγήκαν από το καλάθι, γιατί δεν είσαι πια συνδεδεμένος στο Author Portal. Μπες ξανά στο portal και πρόσθεσέ τα από εκεί.', 'revenue-splitter' ), 'notice' );
	}

	/**
	 * No coupon on a line at the author's price.
	 *
	 * @param mixed $discount Discount.
	 * @param mixed $amount   Discounting amount.
	 * @param mixed $item     Cart item.
	 * @return mixed
	 */
	public static function no_coupon( $discount, $amount = 0, $item = null, $single = false, $coupon = null ) {
		return is_array( $item ) && ! empty( $item[ self::KEY ] ) ? 0 : $discount;
	}

	/**
	 * noxpress_book_price_exempt: only the cart line's own product object.
	 *
	 * @param mixed $exempt  Exempt so far.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public static function price_exempt( $exempt, $product = null ) {
		if ( $product instanceof WC_Product && isset( self::$marked[ spl_object_id( $product ) ] ) ) {
			return true;
		}
		return $exempt;
	}

	/**
	 * «Τιμή συγγραφέα −50 %» under the line in the cart and checkout.
	 *
	 * @param mixed $data Item data.
	 * @param mixed $item Cart item.
	 * @return mixed
	 */
	public static function item_data( $data, $item = null ) {
		if ( is_array( $data ) && is_array( $item ) && ! empty( $item[ self::KEY ] ) ) {
			$row = self::valid( $item );
			if ( null !== $row ) {
				$data[] = array(
					'key'   => __( 'Τιμή συγγραφέα', 'revenue-splitter' ),
					'value' => '−' . wc_format_localized_decimal( (string) round( $row['pct'], 2 ) ) . ' %',
				);
			}
		}
		return $data;
	}

	/* =====================================================================
	 * Order
	 * =================================================================== */

	/**
	 * @param mixed $line   Order line.
	 * @param mixed $key    Cart key.
	 * @param mixed $values Cart item.
	 * @param mixed $order  Order.
	 */
	public static function line_meta( $line, $key = '', $values = array(), $order = null ): void {
		if ( ! $line instanceof WC_Order_Item_Product || ! is_array( $values ) || empty( $values[ self::KEY ] ) ) {
			return;
		}
		$row = self::valid( $values );
		if ( null === $row ) {
			return; // prices() removed it already; never stamp a line without the session.
		}
		$line->update_meta_data( '_rs_ap_ben', (string) $values[ self::KEY ]['ben'] );
		$line->update_meta_data( '_rs_ap_kind', $row['kind'] );
		$line->update_meta_data( '_rs_ap_pct', (string) $row['pct'] );
		$line->update_meta_data( '_rs_ap_regular', (string) $row['regular'] );
		if ( $order instanceof WC_Order ) {
			$order->update_meta_data( '_rs_ap_ben', (string) $values[ self::KEY ]['ben'] );
		}
	}

	/**
	 * After the order exists: own titles «Εκτός ποσοστών», a note, the log.
	 * Idempotent (_rs_ap_done).
	 *
	 * @param mixed $order Order or id.
	 */
	public static function finish( $order ): void {
		$order = is_numeric( $order ) ? wc_get_order( (int) $order ) : $order;
		if ( ! $order instanceof WC_Order || '1' === (string) $order->get_meta( '_rs_ap_done' ) ) {
			return;
		}
		$who   = (string) $order->get_meta( '_rs_ap_ben' );
		$own   = array();
		$lines = array();
		foreach ( $order->get_items( 'line_item' ) as $id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product || '' === (string) $item->get_meta( '_rs_ap_ben' ) ) {
				continue;
			}
			$who     = '' !== $who ? $who : (string) $item->get_meta( '_rs_ap_ben' );
			$kind    = (string) $item->get_meta( '_rs_ap_kind' );
			$lines[] = array(
				'title' => wp_strip_all_tags( $item->get_name() ),
				'qty'   => (int) $item->get_quantity(),
				'kind'  => $kind,
				'total' => (float) $item->get_total() + (float) $item->get_total_tax(),
			);
			if ( 'own' === $kind ) {
				$own[] = (int) $id;
			}
		}
		if ( '' === $who || empty( $lines ) ) {
			return;
		}
		$order->update_meta_data( '_rs_ap_ben', $who );
		$order->update_meta_data( '_rs_ap_done', '1' );
		$order->save();
		if ( ! empty( $own ) && class_exists( 'RS_Exclude' ) ) {
			$r = RS_Exclude::apply(
				(int) $order->get_id(),
				array(
					'exclude'  => true,
					'line_ids' => $own,
					'reason'   => 'author_buyout',
					'ben'      => $who,
					'note'     => __( 'Αγορά από το Author Portal με τιμή συγγραφέα.', 'revenue-splitter' ),
				)
			);
			if ( is_wp_error( $r ) ) {
				/* translators: %s: error */
				$order->add_order_note( sprintf( __( 'Revenue Splitter: δεν μπήκε το «Εκτός ποσοστών» στους τίτλους του συγγραφέα: %s', 'revenue-splitter' ), $r->get_error_message() ) );
			}
		}
		/* translators: %s: beneficiary */
		$order->add_order_note( sprintf( __( 'Revenue Splitter: αγορά αντιτύπων από το Author Portal με τιμή συγγραφέα (%s). Οι δικοί του τίτλοι μένουν εκτός ποσοστών· οι τίτλοι άλλων συγγραφέων μετράνε στα ποσοστά τους με την τιμή που πληρώθηκε.', 'revenue-splitter' ), $who ) );
		self::log_add(
			array(
				'order' => (int) $order->get_id(),
				'ben'   => $who,
				'at'    => gmdate( 'c' ),
				'lines' => $lines,
			)
		);
		do_action( 'rs_invalidate_cache' );
	}

	/**
	 * One line in the admin's order e-mails.
	 *
	 * @param mixed $order Order.
	 * @param mixed $admin Sent to admin.
	 * @param mixed $plain Plain text.
	 */
	public static function email_line( $order, $admin = false, $plain = false ): void {
		if ( ! $admin || ! $order instanceof WC_Order ) {
			return;
		}
		$who = (string) $order->get_meta( '_rs_ap_ben' );
		if ( '' === $who ) {
			return;
		}
		/* translators: %s: beneficiary */
		$t = sprintf( __( 'Αγορά συγγραφέα από το Author Portal: %s', 'revenue-splitter' ), $who );
		if ( $plain ) {
			echo "\n" . esc_html( $t ) . "\n";
		} else {
			echo '<p><strong>' . esc_html( $t ) . '</strong></p>';
		}
	}

	/** @param mixed $keys Hidden keys. @return mixed */
	public static function hide_meta( $keys ) {
		if ( is_array( $keys ) ) {
			$keys = array_merge( $keys, array( '_rs_ap_ben', '_rs_ap_kind', '_rs_ap_pct', '_rs_ap_regular' ) );
		}
		return $keys;
	}

	/**
	 * @param mixed $item_id Item id.
	 * @param mixed $item    Item.
	 */
	public static function line_badge( $item_id, $item = null ): void {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return;
		}
		$ben = (string) $item->get_meta( '_rs_ap_ben' );
		if ( '' === $ben ) {
			return;
		}
		$pct = (float) $item->get_meta( '_rs_ap_pct' );
		$txt = 'own' === (string) $item->get_meta( '_rs_ap_kind' )
			/* translators: 1: percent, 2: beneficiary */
			? sprintf( __( 'Τιμή συγγραφέα −%1$s %% (δικός του τίτλος, %2$s)', 'revenue-splitter' ), wc_format_localized_decimal( (string) round( $pct, 2 ) ), $ben )
			/* translators: 1: percent, 2: beneficiary */
			: sprintf( __( 'Τιμή συγγραφέα −%1$s %% (τίτλος άλλου συγγραφέα, αγορά από %2$s)', 'revenue-splitter' ), wc_format_localized_decimal( (string) round( $pct, 2 ) ), $ben );
		echo '<div class="rs-ap-badge" style="margin-top:4px;font-size:12px;"><strong>' . esc_html( $txt ) . '</strong></div>';
	}

	/* =====================================================================
	 * Log
	 * =================================================================== */

	/** @return array[] Newest first. */
	public static function log( string $who = '' ): array {
		$raw = get_option( self::LOG, '' );
		$d   = is_array( $raw ) ? $raw : json_decode( is_string( $raw ) ? $raw : '', true );
		$out = array();
		foreach ( is_array( $d ) ? $d : array() as $e ) {
			if ( is_array( $e ) && isset( $e['order'], $e['ben'], $e['at'], $e['lines'] ) && ( '' === $who || $e['ben'] === $who ) ) {
				$out[] = $e;
			}
		}
		return $out;
	}

	private static function log_add( array $e ): void {
		$all = self::log();
		foreach ( $all as $x ) {
			if ( (int) $x['order'] === (int) $e['order'] ) {
				return;
			}
		}
		array_unshift( $all, $e );
		update_option( self::LOG, (string) wp_json_encode( array_slice( $all, 0, self::LOG_MAX ), JSON_UNESCAPED_UNICODE ), false );
	}

	/* =====================================================================
	 * Portal section
	 * =================================================================== */

	public static function render_portal( string $who ): void {
		$set = self::settings();
		if ( ! $set['on'] ) {
			return;
		}
		$rows = self::rows( $who );
		$mine = array_slice( self::log( $who ), 0, self::SHOW );
		if ( empty( $rows ) && empty( $mine ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only message flag.
		$msg = isset( $_GET[ self::MSG ] ) ? sanitize_key( wp_unslash( $_GET[ self::MSG ] ) ) : '';
		$cur = RS_Portal::currency_fmt();
		$own = array_filter(
			$rows,
			static function ( $r ) {
				return 'own' === $r['kind'];
			}
		);
		$oth = array_filter(
			$rows,
			static function ( $r ) {
				return 'other' === $r['kind'];
			}
		);
		?>
		<hr class="rs-pt-sep" />
		<section class="rs-ap" id="rs-ap" aria-labelledby="rs-ap-h">
			<h3 id="rs-ap-h"><?php esc_html_e( 'Αγόρασε αντίτυπα', 'revenue-splitter' ); ?></h3>
			<?php if ( 'bad' === $msg ) : ?>
				<p class="rs-pt-error" role="alert">
					<?php
					/* translators: %d: most copies per title */
					echo esc_html( sprintf( __( 'Διάλεξε από 1 έως %d αντίτυπα ανά τίτλο, από τους τίτλους της λίστας.', 'revenue-splitter' ), (int) $set['max'] ) );
					?>
				</p>
			<?php elseif ( 'none' === $msg ) : ?>
				<p class="rs-pt-error" role="alert"><?php esc_html_e( 'Γράψε πόσα αντίτυπα θέλεις σε τουλάχιστον έναν τίτλο.', 'revenue-splitter' ); ?></p>
			<?php elseif ( 'rl' === $msg ) : ?>
				<p class="rs-pt-error" role="alert"><?php esc_html_e( 'Πολλές προσθήκες σε λίγη ώρα. Δοκίμασε ξανά αργότερα.', 'revenue-splitter' ); ?></p>
			<?php elseif ( 'off' === $msg || 'cart' === $msg ) : ?>
				<p class="rs-pt-error" role="alert"><?php esc_html_e( 'Η αγορά αντιτύπων δεν είναι διαθέσιμη αυτή τη στιγμή.', 'revenue-splitter' ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $rows ) ) : ?>
				<?php self::render_terms( $set, ! empty( $own ), ! empty( $oth ) ); ?>
				<form method="post" class="rs-ap-form">
					<?php wp_nonce_field( self::NONCE, 'rs_ap_nonce' ); ?>
					<input type="hidden" name="<?php echo esc_attr( self::ACT ); ?>" value="1" />
					<?php
					if ( ! empty( $own ) ) {
						/* translators: %s: percent */
						self::render_group( sprintf( __( 'Οι τίτλοι σου (−%s %%)', 'revenue-splitter' ), wc_format_localized_decimal( (string) round( $set['own'], 2 ) ) ), $own, $set, $cur, true );
					}
					if ( ! empty( $oth ) ) {
						/* translators: %s: percent */
						self::render_group( sprintf( __( 'Τίτλοι άλλων συγγραφέων μας (−%s %%)', 'revenue-splitter' ), wc_format_localized_decimal( (string) round( $set['other'], 2 ) ) ), $oth, $set, $cur, empty( $own ) );
					}
					?>
					<button type="submit" class="rs-pt-btn"><?php esc_html_e( 'Στο καλάθι', 'revenue-splitter' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( ! empty( $mine ) ) : ?>
				<h4><?php esc_html_e( 'Οι αγορές σου', 'revenue-splitter' ); ?></h4>
				<ul class="rs-ap-buys">
				<?php foreach ( $mine as $e ) : ?>
					<?php
					$o      = wc_get_order( (int) $e['order'] );
					$status = $o instanceof WC_Order ? wc_get_order_status_name( $o->get_status() ) : __( 'δεν υπάρχει πια', 'revenue-splitter' );
					$total  = 0.0;
					$parts  = array();
					foreach ( (array) $e['lines'] as $l ) {
						$total  += (float) ( $l['total'] ?? 0 );
						$parts[] = sprintf( '%d × %s', (int) ( $l['qty'] ?? 0 ), (string) ( $l['title'] ?? '' ) );
					}
					?>
					<li>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: date, 2: lines, 3: amount, 4: order status */
								__( '%1$s · %2$s · %3$s · %4$s', 'revenue-splitter' ),
								wp_date( 'd/m/Y', (int) strtotime( (string) $e['at'] ) ),
								implode( ', ', $parts ),
								$cur( $total ),
								$status
							)
						);
						?>
					</li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<style>
		.rs-portal .rs-ap table { width: 100%; border-collapse: collapse; margin: 0.4em 0 0.8em; }
		.rs-portal .rs-ap th, .rs-portal .rs-ap td { text-align: left; padding: 0.35em 0.4em; border-bottom: 1px solid rgba(127,127,127,0.25); vertical-align: middle; }
		.rs-portal .rs-ap td.rs-ap-n { width: 6.5em; }
		.rs-portal .rs-ap input[type=number] { width: 5.5em; }
		.rs-portal .rs-ap del { font-size: 0.9em; }
		.rs-portal .rs-ap summary { cursor: pointer; color: #beb1ff; font-size: 0.95em; margin: 0.4em 0; }
		.rs-portal .rs-ap h4 { color: #f6f4ff; margin: 1.2em 0 0.3em; }
		.rs-portal .rs-ap del { color: #b7b2d6; }
		.rs-portal .rs-ap-terms { margin: 0.4em 0 0.9em 1.1em; }
		.rs-portal .rs-ap-buys { margin: 0.4em 0 0 1.1em; }
		@media (max-width: 600px) { .rs-portal .rs-ap th.rs-ap-stock, .rs-portal .rs-ap td.rs-ap-stock { display: none; } }
		</style>
		<?php
	}

	/**
	 * 1.34.1 (Chris 2026-12-29): a button near the top of the portal that
	 * names both discounts and jumps to «Αγόρασε αντίτυπα», shown only when
	 * the section has titles to offer.
	 */
	public static function render_jump( string $who ): void {
		$set = self::settings();
		if ( ! $set['on'] ) {
			return;
		}
		$own = false;
		$oth = false;
		foreach ( self::rows( $who ) as $r ) {
			if ( 'own' === $r['kind'] ) {
				$own = true;
			} else {
				$oth = true;
			}
		}
		if ( ! $own && ! $oth ) {
			return;
		}
		$parts = array();
		if ( $own ) {
			/* translators: %s: percent */
			$parts[] = sprintf( __( '−%s %% στους δικούς σου τίτλους', 'revenue-splitter' ), self::pct_txt( $set['own'] ) );
		}
		if ( $oth ) {
			/* translators: %s: percent */
			$parts[] = sprintf( __( '−%s %% σε τίτλους άλλων συγγραφέων μας', 'revenue-splitter' ), self::pct_txt( $set['other'] ) );
		}
		/* translators: %s: the discounts, e.g. «−50 % on your own titles, −40 % on …» */
		$txt = sprintf( __( 'Αγόρασε αντίτυπα: %s', 'revenue-splitter' ), implode( ', ', $parts ) );
		echo '<p class="rs-docs-jump"><a class="rs-docs-jump-btn" href="#rs-ap">' . esc_html( $txt ) . '</a></p>';
	}

	private static function pct_txt( $v ): string {
		return (string) wc_format_localized_decimal( (string) round( (float) $v, 2 ) );
	}

	/**
	 * 1.34.1: the terms as a short list at the top of the section: each
	 * discount, that other publishers' titles are not included, shipping
	 * charged as usual, and the session/coupon rule.
	 */
	private static function render_terms( array $set, bool $own, bool $oth ): void {
		$li = array();
		if ( $own ) {
			/* translators: %s: percent */
			$li[] = sprintf( __( 'Δικοί σου τίτλοι: έκπτωση %s %%.', 'revenue-splitter' ), self::pct_txt( $set['own'] ) );
		}
		if ( $oth ) {
			/* translators: %s: percent */
			$li[] = sprintf( __( 'Τίτλοι άλλων συγγραφέων και συνεργατών των εκδόσεών μας: έκπτωση %s %%.', 'revenue-splitter' ), self::pct_txt( $set['other'] ) );
		}
		$li[] = __( 'Δεν ισχύει για τίτλους άλλων εκδόσεων που διαθέτει το κατάστημα, ούτε για κάρτες δώρου.', 'revenue-splitter' );
		$li[] = __( 'Τα μεταφορικά χρεώνονται κανονικά, ανάλογα με την παραγγελία και τον τρόπο αποστολής που θα διαλέξεις στο ταμείο.', 'revenue-splitter' );
		$li[] = __( 'Η τιμή συγγραφέα ισχύει όσο είσαι συνδεδεμένος στο portal και δεν συνδυάζεται με κουπόνια.', 'revenue-splitter' );
		echo '<ul class="rs-ap-terms">';
		foreach ( $li as $t ) {
			echo '<li>' . esc_html( $t ) . '</li>';
		}
		echo '</ul>';
	}

	private static function render_group( string $label, array $rows, array $set, callable $cur, bool $open ): void {
		?>
		<details<?php echo $open ? ' open' : ''; ?>>
			<summary><?php echo esc_html( $label ); ?> · <?php echo esc_html( (string) count( $rows ) ); ?></summary>
			<div class="rs-pt-table-wrap">
			<table class="rs-pt-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Τίτλος', 'revenue-splitter' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Τιμή', 'revenue-splitter' ); ?></th>
						<th scope="col" class="rs-ap-stock"><?php esc_html_e( 'Απόθεμα', 'revenue-splitter' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Αντίτυπα', 'revenue-splitter' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $rows as $k => $r ) : ?>
					<?php
					$id  = 'rs-ap-' . sanitize_html_class( str_replace( ':', '-', (string) $k ) );
					$max = null !== $r['stock'] && $r['stock'] > 0 ? min( (int) $set['max'], (int) $r['stock'] ) : (int) $set['max'];
					?>
					<tr>
						<td><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $r['title'] ); ?></label></td>
						<td><del aria-label="<?php esc_attr_e( 'Κανονική τιμή', 'revenue-splitter' ); ?>"><?php echo esc_html( $cur( $r['regular'] ) ); ?></del> <strong><?php echo esc_html( $cur( $r['price'] ) ); ?></strong></td>
						<td class="rs-ap-stock"><?php echo null === $r['stock'] ? esc_html__( 'διαθέσιμο', 'revenue-splitter' ) : esc_html( (string) max( 0, (int) $r['stock'] ) ); ?></td>
						<td class="rs-ap-n"><input type="number" id="<?php echo esc_attr( $id ); ?>" name="rs_ap_qty[<?php echo esc_attr( (string) $k ); ?>]" min="0" max="<?php echo esc_attr( (string) $max ); ?>" step="1" value="0" inputmode="numeric" /></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		</details>
		<?php
	}

	/* =====================================================================
	 * Admin box (end of «RS Αντίτυπα»)
	 * =================================================================== */

	public static function route_admin(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked right below.
		if ( ! isset( $_POST[ self::ADMIN_ACT ] ) ) {
			return;
		}
		if ( ! isset( $_POST['rs_ap_admin_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rs_ap_admin_nonce'] ) ), self::ADMIN_ACT )
			|| ! current_user_can( RS_Admin_UI::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'revenue-splitter' ) );
		}
		$in = array(
			'on'          => ! empty( $_POST['rs_ap_on'] ),
			'own'         => isset( $_POST['rs_ap_own'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ap_own'] ) ) : '',
			'other'       => isset( $_POST['rs_ap_other'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ap_other'] ) ) : '',
			'max'         => isset( $_POST['rs_ap_max'] ) ? absint( $_POST['rs_ap_max'] ) : 0,
			'not_authors' => isset( $_POST['rs_ap_not'] ) && is_array( $_POST['rs_ap_not'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['rs_ap_not'] ) ) : array(),
			'cats'        => isset( $_POST['rs_ap_cats'] ) && is_array( $_POST['rs_ap_cats'] ) ? array_map( 'absint', $_POST['rs_ap_cats'] ) : array(),
			'digital'     => ! empty( $_POST['rs_ap_digital'] ),
		);
		$res = self::save_settings( $in );
		$msg = is_wp_error( $res ) ? array( 'error' => $res->get_error_message() ) : array( 'ok' => __( 'Οι ρυθμίσεις της αγοράς αντιτύπων αποθηκεύτηκαν.', 'revenue-splitter' ) );
		set_transient( 'rs_ap_amsg_' . get_current_user_id(), $msg, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . RS_Copies::SLUG . '&rs_ap_done=1#rs-ap-settings' ) );
		exit;
	}

	public static function render_admin(): void {
		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			return;
		}
		$s   = self::settings();
		$msg = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only message flag.
		if ( isset( $_GET['rs_ap_done'] ) ) {
			$msg = get_transient( 'rs_ap_amsg_' . get_current_user_id() );
			delete_transient( 'rs_ap_amsg_' . get_current_user_id() );
			$msg = is_array( $msg ) ? $msg : array();
		}
		$names = RS_Beneficiaries::collect_names();
		$cats  = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 300,
			)
		);
		$log   = array_slice( self::log(), 0, 20 );
		?>
		<h2 class="rs-h2" id="rs-ap-settings"><?php esc_html_e( 'Αγορά αντιτύπων από το Author Portal', 'revenue-splitter' ); ?></h2>
		<?php if ( ! empty( $msg['error'] ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( (string) $msg['error'] ); ?></p></div>
		<?php elseif ( ! empty( $msg['ok'] ) ) : ?>
			<div class="notice notice-success inline"><p><?php echo esc_html( (string) $msg['ok'] ); ?></p></div>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Ο συνδεδεμένος δημιουργός αγοράζει από το portal αντίτυπα των δικών του τίτλων και των τίτλων άλλων συγγραφέων με έκπτωση, μέσα από το κανονικό καλάθι και ταμείο. Οι δικοί του τίτλοι μπαίνουν αυτόματα «Εκτός ποσοστών» (αγορά από τον συγγραφέα)· οι τίτλοι άλλων μετράνε στα ποσοστά τους με την τιμή που πληρώθηκε. Οι γραμμές αυτές δεν παίρνουν κουπόνια και εξαιρούνται από το όριο ενιαίας τιμής του Product Formats.', 'revenue-splitter' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( self::ADMIN_ACT, 'rs_ap_admin_nonce' ); ?>
			<input type="hidden" name="<?php echo esc_attr( self::ADMIN_ACT ); ?>" value="1" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Ενεργό', 'revenue-splitter' ); ?></th>
					<td><label><input type="checkbox" name="rs_ap_on" value="1" <?php checked( $s['on'] ); ?> /> <?php esc_html_e( 'Ενότητα «Αγόρασε αντίτυπα» στο portal', 'revenue-splitter' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="rs-ap-own"><?php esc_html_e( 'Έκπτωση στους δικούς του τίτλους (%)', 'revenue-splitter' ); ?></label></th>
					<td><input type="text" inputmode="decimal" id="rs-ap-own" name="rs_ap_own" value="<?php echo esc_attr( wc_format_localized_decimal( (string) $s['own'] ) ); ?>" class="small-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="rs-ap-other"><?php esc_html_e( 'Έκπτωση σε τίτλους άλλων συγγραφέων (%)', 'revenue-splitter' ); ?></label></th>
					<td><input type="text" inputmode="decimal" id="rs-ap-other" name="rs_ap_other" value="<?php echo esc_attr( wc_format_localized_decimal( (string) $s['other'] ) ); ?>" class="small-text" /> <span class="description"><?php esc_html_e( '0 = μόνο οι δικοί του τίτλοι.', 'revenue-splitter' ); ?></span></td>
				</tr>
				<tr>
					<th scope="row"><label for="rs-ap-max"><?php esc_html_e( 'Αντίτυπα ανά τίτλο', 'revenue-splitter' ); ?></label></th>
					<td><input type="number" id="rs-ap-max" name="rs_ap_max" min="1" max="<?php echo esc_attr( (string) self::QTY_CAP ); ?>" value="<?php echo esc_attr( (string) $s['max'] ); ?>" class="small-text" /> <span class="description"><?php esc_html_e( 'Το πολύ σε ένα καλάθι.', 'revenue-splitter' ); ?></span></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Δικαιούχοι που δεν είναι συγγραφείς', 'revenue-splitter' ); ?></th>
					<td>
						<fieldset style="max-height:12em;overflow:auto;">
						<?php foreach ( $names as $n ) : ?>
							<label style="display:block;"><input type="checkbox" name="rs_ap_not[]" value="<?php echo esc_attr( $n ); ?>" <?php checked( in_array( $n, $s['not_authors'], true ) ); ?> /> <?php echo esc_html( $n ); ?></label>
						<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Π.χ. ο ίδιος ο εκδότης. Ένας τίτλος είναι «άλλου συγγραφέα» όταν το δικό του split ονομάζει κάποιον που δεν είναι εδώ. Τίτλοι χωρίς δικό τους split (π.χ. άλλων εκδοτών) δεν μπαίνουν ποτέ.', 'revenue-splitter' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Κατηγορίες εκτός', 'revenue-splitter' ); ?></th>
					<td>
						<fieldset style="max-height:12em;overflow:auto;">
						<?php foreach ( is_array( $cats ) ? $cats : array() as $t ) : ?>
							<label style="display:block;"><input type="checkbox" name="rs_ap_cats[]" value="<?php echo esc_attr( (string) $t->term_id ); ?>" <?php checked( in_array( (int) $t->term_id, $s['cats'], true ) ); ?> /> <?php echo esc_html( $t->name ); ?></label>
						<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Ψηφιακά', 'revenue-splitter' ); ?></th>
					<td><label><input type="checkbox" name="rs_ap_digital" value="1" <?php checked( $s['digital'] ); ?> /> <?php esc_html_e( 'Και ψηφιακά προϊόντα (ebook, ηχητικά)', 'revenue-splitter' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button( __( 'Αποθήκευση', 'revenue-splitter' ) ); ?>
		</form>
		<?php if ( ! empty( $log ) ) : ?>
			<h3><?php esc_html_e( 'Τελευταίες αγορές από το portal', 'revenue-splitter' ); ?></h3>
			<ul>
			<?php foreach ( $log as $e ) : ?>
				<?php
				$parts = array();
				foreach ( (array) $e['lines'] as $l ) {
					$parts[] = sprintf( '%d × %s', (int) ( $l['qty'] ?? 0 ), (string) ( $l['title'] ?? '' ) );
				}
				$o = wc_get_order( (int) $e['order'] );
				?>
				<li>
					<?php echo esc_html( wp_date( 'd/m/Y', (int) strtotime( (string) $e['at'] ) ) . ' · ' . (string) $e['ben'] . ' · ' ); ?>
					<?php if ( $o instanceof WC_Order ) : ?>
						<a href="<?php echo esc_url( $o->get_edit_order_url() ); ?>">#<?php echo esc_html( $o->get_order_number() ); ?></a>
					<?php else : ?>
						#<?php echo esc_html( (string) (int) $e['order'] ); ?>
					<?php endif; ?>
					<?php echo esc_html( ' · ' . implode( ', ', $parts ) ); ?>
				</li>
			<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	/* =====================================================================
	 * Abilities
	 * =================================================================== */

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			'revenue-splitter/author-purchase-get',
			array(
				'label'               => 'Revenue Splitter: author purchases from the portal',
				'description'         => 'Settings of «Αγόρασε αντίτυπα» in the Author Portal (1.34.0): on, own (discount % on the beneficiary\'s own titles), other (discount % on other authors\' titles, 0 = closed), max (copies per title in one cart), not_authors (beneficiary names that do not make a title «another author\'s», e.g. the publisher), cats (excluded product_cat ids), digital (virtual/downloadable allowed), and the latest purchases (order, ben, at, lines {title, qty, kind own|other, total}). Optional ben: also the titles that beneficiary would see now (key, pid, vid, kind, pct, title, regular, price, stock). Changes nothing.',
				'category'            => RS_Abilities::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'ben'   => array( 'type' => 'string' ),
						'limit' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 500,
							'default' => 50,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'ab_get' ),
				'permission_callback' => array( 'RS_Abilities', 'allowed' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
		wp_register_ability(
			'revenue-splitter/author-purchase-set',
			array(
				'label'               => 'Revenue Splitter: author purchase settings',
				'description'         => 'Changes the settings of «Αγόρασε αντίτυπα» (1.34.0). Keys left out keep their value: on (bool), own and other (0–100, dot or comma), max (1–500), not_authors (existing beneficiary names), cats (product_cat ids), digital (bool). dry_run (default true) only shows before and after.',
				'category'            => RS_Abilities::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'on'          => array( 'type' => 'boolean' ),
						'own'         => array( 'type' => array( 'number', 'string' ) ),
						'other'       => array( 'type' => array( 'number', 'string' ) ),
						'max'         => array( 'type' => 'integer' ),
						'not_authors' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'cats'        => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
						'digital'     => array( 'type' => 'boolean' ),
						'dry_run'     => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'ab_set' ),
				'permission_callback' => array( 'RS_Abilities', 'allowed' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	public static function ab_get( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$lim = isset( $in['limit'] ) ? max( 0, min( 500, (int) $in['limit'] ) ) : 50;
		$out = array(
			'settings'  => self::settings(),
			'purchases' => array_slice( self::log(), 0, $lim ),
		);
		if ( ! empty( $in['ben'] ) ) {
			$ben = (string) $in['ben'];
			if ( ! in_array( $ben, RS_Beneficiaries::collect_names(), true ) ) {
				return new WP_Error( 'rs_ap_ben', 'Unknown beneficiary.' );
			}
			$titles = array();
			foreach ( self::rows( $ben ) as $k => $r ) {
				$titles[] = array( 'key' => (string) $k ) + $r;
			}
			$out['titles'] = $titles;
		}
		return $out;
	}

	public static function ab_set( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$dry = ! isset( $in['dry_run'] ) || (bool) $in['dry_run'];
		unset( $in['dry_run'] );
		return self::save_settings( $in, $dry );
	}
}
