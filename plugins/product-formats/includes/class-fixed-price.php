<?php
/**
 * PFM_Fixed_Price — fixed book price (1.6.0): the rule a book may not be
 * sold below a share of the publisher's price for a time after its
 * release (Greece: ν. 4549/2018, at most −10 % for 18 months from the
 * month of release, a reprint at least 80 % for 12 months). Generic: every
 * number is a setting, so a shop in another country sets its own rule.
 * Not legal advice: the shop decides what the law asks of it.
 *
 * Settings (option pfm_fixed, autoload): on / off (off by default), the
 * cart safety net, the largest discount and the window in months, the
 * reprint rule, «year only = January», which products are books (ISBN-13
 * or a book format, or categories), excluded categories (magazines),
 * free copies (a 100 % coupon) allowed.
 *
 * Release month per product (parent for variations), first that exists:
 *  1. _pfm_release (YYYY-MM), set in the «Μορφές» tab of the product or by
 *     the ability product-formats/fixed-price-set;
 *  2. Pre-Orders: _por_released_on, then _por_date (Y-m-d) of the
 *     variation or the product;
 *  3. the «Έτος έκδοσης» of the book details, as January of that year
 *     (setting);
 *  4. none: the book is listed «χωρίς ημερομηνία» and is not limited.
 * Another plugin may give a last day instead (filter
 * noxpress_book_price_dates, Book Feed 1.15.0+: the catalogue's date of
 * another publisher's title, source «feed»; such titles never count from
 * the year alone). A month of 1–2 still wins over it.
 * _pfm_reprint (YYYY-MM) starts the reprint window.
 *
 * Floor = regular price × (100 − largest discount) / 100, rounded up to
 * the shop's decimals. Other plugins ask through filters and never depend
 * on this class (Bible §6, §14 «Ενιαία τιμή βιβλίου»):
 *  - noxpress_book_price_floor( null, $product ) → float floor or null;
 *  - noxpress_book_price_info( null, $product )  → array (see info()) or null;
 *  - noxpress_book_price_window( array() )        → ids limited today (admin
 *    lists only: it reads the index).
 *
 * Safety net (setting, on by default): while a book is in its window,
 *  - its price and sale price read in «view» context never go below the
 *    floor (product page, lists, variation ranges, and so every cart line
 *    whose price Product Bundles (20) or Discount Rules (30) set lower);
 *  - coupons give a book line at most what is left down to the floor
 *    (woocommerce_coupon_get_discount_amount, across all coupons of the
 *    cart). A 100 % coupon (free copies) stays whole when the setting says so.
 * Not limited: trade accounts (Trade Accounts: sales to shops), a product
 * object another plugin marks with the filter noxpress_book_price_exempt
 * (1.7.0: Revenue Splitter 1.34.0, author copies bought from the Author
 * Portal at the author's price), gift cards
 * (a payment, not a discount), products that are not books (a T-shirt in a
 * bundle keeps its discount), orders edited by hand in the admin.
 *
 * Index (transient pfm_fixed_idx, 6 hours, cleared on every product save
 * and settings save): the books with their dates, for the admin tab, the
 * product list column and filter, the abilities and the attention items.
 * Built only in the admin, in an ability or in the orOS Connect feed,
 * never on a shop page.
 *
 * PFM_DISABLE stops the safety net with every other front-end hook.
 */

defined( 'ABSPATH' ) || exit;

final class PFM_Fixed_Price {

	const OPT          = 'pfm_fixed';
	const META_RELEASE = '_pfm_release';
	const META_REPRINT = '_pfm_reprint';
	const INDEX        = 'pfm_fixed_idx';
	const INDEX_TTL    = 6 * HOUR_IN_SECONDS;
	const MAX_INDEX    = 5000;
	const ENDED_DAYS   = 30;
	const CAT          = 'noxpress';

	/** Per-request state. */
	private static $settings = null;
	private static $info     = array();
	private static $busy     = false;
	private static $exempt   = null;
	private static $used     = array();
	private static $cats     = array();

	/* =====================================================================
	 * Settings
	 * =================================================================== */

	public static function defaults(): array {
		return array(
			'enabled'        => false,
			'net'            => true,
			'max_pct'        => 10,
			'months'         => 18,
			'reprint_pct'    => 20,
			'reprint_months' => 12,
			'year_jan'       => true,
			'mode'           => 'auto',
			'formats'        => array( 'print', 'ebook' ),
			'book_cats'      => array(),
			'exclude_cats'   => array(),
			'free_copies'    => true,
		);
	}

	public static function get(): array {
		if ( null === self::$settings ) {
			$raw            = get_option( self::OPT, array() );
			self::$settings = self::sanitize( is_array( $raw ) ? $raw : array() );
		}
		return self::$settings;
	}

	public static function sanitize( array $in ): array {
		$d   = self::defaults();
		$out = array();
		foreach ( array( 'enabled', 'net', 'year_jan', 'free_copies' ) as $k ) {
			$out[ $k ] = array_key_exists( $k, $in ) ? (bool) $in[ $k ] : $d[ $k ];
		}
		$ints = array(
			'max_pct'        => array( 0, 90 ),
			'months'         => array( 1, 120 ),
			'reprint_pct'    => array( 0, 90 ),
			'reprint_months' => array( 0, 120 ),
		);
		foreach ( $ints as $k => $range ) {
			$v         = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? (int) $in[ $k ] : $d[ $k ];
			$out[ $k ] = max( $range[0], min( $range[1], $v ) );
		}
		$out['mode']    = isset( $in['mode'] ) && 'cats' === $in['mode'] ? 'cats' : 'auto';
		$formats        = isset( $in['formats'] ) && is_array( $in['formats'] ) ? $in['formats'] : $d['formats'];
		$out['formats'] = array();
		foreach ( $formats as $f ) {
			$f = is_scalar( $f ) ? sanitize_key( (string) $f ) : '';
			if ( '' !== $f && strlen( $f ) <= 20 && ! in_array( $f, $out['formats'], true ) ) {
				$out['formats'][] = $f;
			}
		}
		foreach ( array( 'book_cats', 'exclude_cats' ) as $k ) {
			$out[ $k ] = array();
			foreach ( isset( $in[ $k ] ) && is_array( $in[ $k ] ) ? $in[ $k ] : array() as $id ) {
				$id = (int) $id;
				if ( $id > 0 && ! in_array( $id, $out[ $k ], true ) && count( $out[ $k ] ) < 200 ) {
					$out[ $k ][] = $id;
				}
			}
		}
		return $out;
	}

	public static function save( array $in ): void {
		$clean = self::sanitize( $in );
		foreach ( array( 'book_cats', 'exclude_cats' ) as $k ) {
			$clean[ $k ] = PFM_Settings::sanitize_cats( $clean[ $k ] );
		}
		update_option( self::OPT, $clean, true );
		self::$settings = $clean;
		self::forget();
	}

	public static function enabled(): bool {
		return ! empty( self::get()['enabled'] );
	}

	/** The safety net is on (section and net). */
	public static function net_on(): bool {
		$s = self::get();
		return ! empty( $s['enabled'] ) && ! empty( $s['net'] );
	}

	/** Clears every per-request and cached result (settings or products changed). */
	public static function forget(): void {
		self::$info = array();
		self::$cats = array();
		delete_transient( self::INDEX );
	}

	/* =====================================================================
	 * Hooks
	 * =================================================================== */

	/**
	 * Always (with WooCommerce): the filters other plugins ask, the
	 * abilities, the attention items and the index cleanup. The safety net
	 * only when the section and the net are on, and never with PFM_DISABLE.
	 */
	public static function init(): void {
		add_filter( 'noxpress_book_price_floor', array( __CLASS__, 'floor_filter' ), 10, 2 );
		add_filter( 'noxpress_book_price_info', array( __CLASS__, 'info_filter' ), 10, 2 );
		add_filter( 'noxpress_book_price_window', array( __CLASS__, 'window_filter' ), 10, 1 );
		add_filter( 'noxpress_attention_items', array( __CLASS__, 'attention' ), 10, 2 );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'ability_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'abilities' ) );
		foreach ( array( 'woocommerce_update_product', 'woocommerce_new_product', 'woocommerce_update_product_variation', 'woocommerce_delete_product', 'woocommerce_trash_product' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget' ) );
		}

		// The safety net: hooked whenever PFM_DISABLE is off, and each
		// callback asks net_on() first, so a settings change counts at once.
		if ( Product_Formats::killed() ) {
			return;
		}
		foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price', 'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_sale_price' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'clamp' ), 99, 2 );
		}
		add_filter( 'woocommerce_variation_prices_price', array( __CLASS__, 'clamp_variation' ), 99, 3 );
		add_filter( 'woocommerce_variation_prices_sale_price', array( __CLASS__, 'clamp_variation' ), 99, 3 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'prices_hash' ), 99, 3 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'reset_coupons' ), 1 );
		add_filter( 'woocommerce_coupon_get_discount_amount', array( __CLASS__, 'coupon_cap' ), 99, 5 );
		add_action( 'set_current_user', array( __CLASS__, 'reset_user' ) );
	}

	/* =====================================================================
	 * What a product is
	 * =================================================================== */

	/** Today in the site's time zone, Y-m-d. */
	public static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	/** A valid YYYY-MM or ''. */
	public static function month( $v ): string {
		$v = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( preg_match( '/^(\d{4})-(\d{2})/', $v, $m ) && (int) $m[1] >= 1900 && (int) $m[1] <= 2100 && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
			return $m[1] . '-' . $m[2];
		}
		return '';
	}

	/** First day of the month $n months after YYYY-MM, Y-m-d. */
	public static function add_months( string $ym, int $n ): string {
		$total = (int) substr( $ym, 0, 4 ) * 12 + (int) substr( $ym, 5, 2 ) - 1 + $n;
		return sprintf( '%04d-%02d-01', intdiv( $total, 12 ), $total % 12 + 1 );
	}

	/** The catalog product (the parent of a variation). */
	private static function main( WC_Product $p ): WC_Product {
		if ( $p->get_parent_id() ) {
			$parent = wc_get_product( $p->get_parent_id() );
			if ( $parent instanceof WC_Product ) {
				return $parent;
			}
		}
		return $p;
	}

	/** Category ids with all their children. */
	private static function with_children( array $ids ): array {
		$key = implode( ',', $ids );
		if ( ! isset( self::$cats[ $key ] ) ) {
			$all = $ids;
			foreach ( $ids as $id ) {
				$kids = get_term_children( (int) $id, 'product_cat' );
				if ( is_array( $kids ) ) {
					$all = array_merge( $all, array_map( 'intval', $kids ) );
				}
			}
			self::$cats[ $key ] = array_values( array_unique( $all ) );
		}
		return self::$cats[ $key ];
	}

	/** Whether the product counts as a book for the rule. */
	public static function is_book( WC_Product $p ): bool {
		$s    = self::get();
		$main = self::main( $p );
		if ( $main->is_type( array( 'nox_bundle', 'grouped', 'external' ) ) ) {
			return false;
		}
		if ( function_exists( 'gfc_is_gift_card_product' ) && ( gfc_is_gift_card_product( $p ) || gfc_is_gift_card_product( $main ) ) ) {
			return false;
		}
		$cats = array_map( 'intval', $main->get_category_ids( 'edit' ) );
		if ( $s['exclude_cats'] && array_intersect( $cats, self::with_children( $s['exclude_cats'] ) ) ) {
			return false;
		}
		if ( 'cats' === $s['mode'] ) {
			return (bool) ( $s['book_cats'] && array_intersect( $cats, self::with_children( $s['book_cats'] ) ) );
		}
		if ( '' !== PFM_Book::isbn( $p ) || ( $main !== $p && '' !== PFM_Book::isbn( $main ) ) ) {
			return true;
		}
		$format = PFM_Works::format_of( (int) $main->get_id() );
		return '' !== $format && in_array( $format, $s['formats'], true );
	}

	/**
	 * Release month and where it came from.
	 *
	 * @return array { month: 'YYYY-MM'|'', source: field|preorder|year|'' }
	 */
	public static function release( WC_Product $p ): array {
		$main = self::main( $p );
		$m    = self::month( $main->get_meta( self::META_RELEASE, true, 'edit' ) );
		if ( '' !== $m ) {
			return array(
				'month'  => $m,
				'source' => 'field',
			);
		}
		foreach ( array( '_por_released_on', '_por_date' ) as $key ) {
			foreach ( $main === $p ? array( $p ) : array( $p, $main ) as $obj ) {
				$v = (string) $obj->get_meta( $key, true, 'edit' );
				if ( '' !== $v && 0 !== strpos( $v, '9999' ) ) {
					$m = self::month( $v );
					if ( '' !== $m ) {
						return array(
							'month'  => $m,
							'source' => 'preorder',
						);
					}
				}
			}
		}
		if ( self::get()['year_jan'] ) {
			$y = PFM_Book::year( $p );
			if ( '' !== $y ) {
				return array(
					'month'  => $y . '-01',
					'source' => 'year',
				);
			}
		}
		return array(
			'month'  => '',
			'source' => '',
		);
	}

	/**
	 * Everything the rule says about a product today.
	 *
	 * @return array {
	 *   book: bool, release: YYYY-MM|'', source: field|preorder|feed|year|'',
	 *   ends: Y-m-d|'' (first day outside the window), reprint: YYYY-MM|'',
	 *   reprint_ends: Y-m-d|'', active: bool, kind: release|reprint|'',
	 *   max_pct: int|null, regular: float|null, floor: float|null,
	 *   until: Y-m-d|'' (last day of the limit in force)
	 * }
	 */
	public static function info( WC_Product $p, string $today = '' ): array {
		$today = '' !== $today ? $today : self::today();
		$key   = $p->get_id() . '|' . $today;
		if ( isset( self::$info[ $key ] ) ) {
			return self::$info[ $key ];
		}
		$s   = self::get();
		$out = array(
			'book'         => false,
			'release'      => '',
			'source'       => '',
			'ends'         => '',
			'reprint'      => '',
			'reprint_ends' => '',
			'active'       => false,
			'kind'         => '',
			'max_pct'      => null,
			'regular'      => null,
			'floor'        => null,
			'until'        => '',
		);
		if ( self::is_book( $p ) ) {
			$out['book'] = true;
			$rel         = self::release( $p );
			$main        = self::main( $p );
			/**
			 * Dates another plugin knows (Book Feed: the catalogue's fixed
			 * price date of another publisher's title).
			 *
			 * @param array      $dates   { until: Y-m-d (last day), pct: largest discount, no_year: bool }.
			 * @param WC_Product $product Catalog product.
			 */
			$ext = apply_filters( 'noxpress_book_price_dates', array(), $main );
			$ext = is_array( $ext ) ? $ext : array();
			if ( 'year' === $rel['source'] && ! empty( $ext['no_year'] ) ) {
				$rel = array(
					'month'  => '',
					'source' => '',
				);
			}
			$until = isset( $ext['until'] ) && is_string( $ext['until'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ext['until'] ) ? $ext['until'] : '';
			if ( '' !== $rel['month'] && 'year' !== $rel['source'] ) {
				$out['release'] = $rel['month'];
				$out['source']  = $rel['source'];
				$out['ends']    = self::add_months( $rel['month'], $s['months'] );
			} elseif ( '' !== $until ) {
				$out['release'] = substr( $until, 0, 7 );
				$out['source']  = 'feed';
				$out['ends']    = gmdate( 'Y-m-d', (int) strtotime( $until . ' +1 day' ) );
			} elseif ( '' !== $rel['month'] ) {
				$out['release'] = $rel['month'];
				$out['source']  = $rel['source'];
				$out['ends']    = self::add_months( $rel['month'], $s['months'] );
			}
			$rp = self::month( $main->get_meta( self::META_REPRINT, true, 'edit' ) );
			if ( '' !== $rp && $s['reprint_months'] > 0 ) {
				$out['reprint']      = $rp;
				$out['reprint_ends'] = self::add_months( $rp, $s['reprint_months'] );
			}
			if ( '' !== $out['ends'] && $today < $out['ends'] ) {
				$out['active']  = true;
				$out['kind']    = 'release';
				$out['max_pct'] = 'feed' === $out['source'] && isset( $ext['pct'] ) && is_numeric( $ext['pct'] ) ? (int) max( 0, min( 90, round( (float) $ext['pct'] ) ) ) : $s['max_pct'];
				$out['until']   = gmdate( 'Y-m-d', (int) strtotime( $out['ends'] . ' -1 day' ) );
			} elseif ( '' !== $out['reprint'] && $today >= $out['reprint'] . '-01' && $today < $out['reprint_ends'] ) {
				$out['active']  = true;
				$out['kind']    = 'reprint';
				$out['max_pct'] = $s['reprint_pct'];
				$out['until']   = gmdate( 'Y-m-d', (int) strtotime( $out['reprint_ends'] . ' -1 day' ) );
			}
			$reg = (string) $p->get_regular_price( 'edit' );
			if ( '' !== $reg && is_numeric( $reg ) && (float) $reg > 0 && ! $p->is_type( 'variable' ) ) {
				$out['regular'] = (float) $reg;
				if ( $out['active'] ) {
					$out['floor'] = self::round_up( (float) $reg * ( 100 - (int) $out['max_pct'] ) / 100 );
				}
			}
		}
		self::$info[ $key ] = $out;
		return $out;
	}

	/** Rounded up to the shop's decimals (never a cent below the limit). */
	public static function round_up( float $v ): float {
		$f = 10 ** max( 0, (int) wc_get_price_decimals() );
		return ceil( round( $v * $f, 6 ) ) / $f;
	}

	/** The floor of a product today, or null. */
	public static function floor( WC_Product $p ): ?float {
		if ( ! self::enabled() ) {
			return null;
		}
		$i = self::info( $p );
		return $i['floor'];
	}

	/**
	 * noxpress_book_price_floor.
	 *
	 * @param mixed $floor   Floor from an earlier filter.
	 * @param mixed $product Product or id.
	 * @return mixed
	 */
	public static function floor_filter( $floor, $product = null ) {
		if ( null !== $floor ) {
			return $floor;
		}
		$p = $product instanceof WC_Product ? $product : ( is_numeric( $product ) ? wc_get_product( (int) $product ) : null );
		return $p instanceof WC_Product ? self::floor( $p ) : null;
	}

	/**
	 * noxpress_book_price_info.
	 *
	 * @param mixed $info    Info from an earlier filter.
	 * @param mixed $product Product or id.
	 * @return mixed
	 */
	public static function info_filter( $info, $product = null ) {
		if ( null !== $info || ! self::enabled() ) {
			return $info;
		}
		$p = $product instanceof WC_Product ? $product : ( is_numeric( $product ) ? wc_get_product( (int) $product ) : null );
		return $p instanceof WC_Product ? self::info( $p ) : null;
	}

	/**
	 * noxpress_book_price_window: ids of the catalog products limited today
	 * (from the index; for admin lists, never for a shop page).
	 *
	 * @param mixed $ids Ids from an earlier filter.
	 * @return mixed
	 */
	public static function window_filter( $ids ) {
		if ( ! self::enabled() ) {
			return $ids;
		}
		$ids = is_array( $ids ) ? $ids : array();
		foreach ( self::index() as $r ) {
			if ( $r['active'] ) {
				$ids[] = (int) $r['id'];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/* =====================================================================
	 * Safety net
	 * =================================================================== */

	/** Trade accounts buy at trade terms: the rule is for retail sales. */
	public static function exempt(): bool {
		if ( null === self::$exempt ) {
			self::$exempt = function_exists( 'tra_is_trade' ) && tra_is_trade();
		}
		return self::$exempt;
	}

	/**
	 * 1.7.0: one product object (a cart line) that another plugin exempts,
	 * e.g. Revenue Splitter's author price. Only that object: the same
	 * product elsewhere keeps the rule.
	 *
	 * @param mixed $product Product.
	 */
	public static function exempt_line( $product ): bool {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		try {
			return (bool) apply_filters( 'noxpress_book_price_exempt', false, $product );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	public static function reset_user(): void {
		self::$exempt = null;
	}

	/**
	 * Price and sale price read in «view» context: never below the floor.
	 *
	 * @param mixed $price   Price.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public static function clamp( $price, $product ) {
		if ( self::$busy || ! $product instanceof WC_Product || '' === $price || null === $price || ! is_numeric( $price ) || ! self::net_on() ) {
			return $price;
		}
		self::$busy = true;
		try {
			if ( ! self::exempt() && ! self::exempt_line( $product ) ) {
				$floor = self::floor( $product );
				if ( null !== $floor && (float) $price < $floor - 0.00001 ) {
					$price = wc_format_decimal( $floor, wc_get_price_decimals() );
				}
			}
		} catch ( \Throwable $e ) {
			unset( $e ); // Never break a price: the value stays as it was.
		} finally {
			self::$busy = false;
		}
		return $price;
	}

	/**
	 * Variation price ranges (woocommerce_variation_prices_*).
	 *
	 * @param mixed $price     Price.
	 * @param mixed $variation Variation.
	 * @param mixed $product   Parent.
	 * @return mixed
	 */
	public static function clamp_variation( $price, $variation = null, $product = null ) {
		return self::clamp( $price, $variation );
	}

	/**
	 * The cached variation prices depend on the month and on trade accounts.
	 *
	 * @param mixed $hash Hash parts.
	 * @return mixed
	 */
	public static function prices_hash( $hash, $product = null, $for_display = false ) {
		if ( is_array( $hash ) && self::net_on() ) {
			$hash[] = 'pfm-fixed-' . substr( md5( wp_json_encode( self::get() ) ), 0, 8 ) . '-' . self::today() . ( self::exempt() ? '-t' : '' );
		}
		return $hash;
	}

	public static function reset_coupons(): void {
		self::$used = array();
	}

	/**
	 * Coupons give a book line at most what is left down to the floor.
	 *
	 * @param mixed $discount  Discount of this coupon on the line.
	 * @param mixed $amount    Amount being discounted.
	 * @param mixed $item      Cart item.
	 * @param mixed $single    Per unit.
	 * @param mixed $coupon    Coupon.
	 * @return mixed
	 */
	public static function coupon_cap( $discount, $amount = 0, $item = null, $single = false, $coupon = null ) {
		if ( ! is_numeric( $discount ) || (float) $discount <= 0 || ! is_array( $item ) || empty( $item['data'] ) || ! $item['data'] instanceof WC_Product || ! self::net_on() ) {
			return $discount;
		}
		try {
			if ( self::exempt() || self::exempt_line( $item['data'] ) ) {
				return $discount;
			}
			if ( self::get()['free_copies'] && $coupon instanceof WC_Coupon && 'percent' === $coupon->get_discount_type() && (float) $coupon->get_amount() >= 100 ) {
				return $discount;
			}
			$floor = self::floor( $item['data'] );
			if ( null === $floor ) {
				return $discount;
			}
			$qty   = max( 0.0, (float) ( $item['quantity'] ?? 1 ) );
			$price = (float) $item['data']->get_price();
			$allow = max( 0.0, ( $price - $floor ) * ( $single ? 1 : $qty ) );
			$key   = isset( $item['key'] ) ? (string) $item['key'] : spl_object_hash( $item['data'] );
			$used  = self::$used[ $key ] ?? 0.0;
			$give  = min( (float) $discount, max( 0.0, $allow - $used ) );
			$give  = floor( round( $give * 100, 6 ) ) / 100;

			self::$used[ $key ] = $used + $give;
			return $give;
		} catch ( \Throwable $e ) {
			return $discount;
		}
	}

	/* =====================================================================
	 * Index of the books (admin, abilities, attention)
	 * =================================================================== */

	/**
	 * Every book with its dates, keyed by product id (catalog products).
	 *
	 * @return array id => { id, title, sku, isbn, type, status, release, source, ends, reprint, reprint_ends, active, kind, max_pct, until, regular, floor, below: [ variation or product ids with a sale price below the floor ] }
	 */
	public static function index(): array {
		$cached = get_transient( self::INDEX );
		if ( is_array( $cached ) && ( $cached['day'] ?? '' ) === self::today() && isset( $cached['rows'] ) ) {
			return $cached['rows'];
		}
		$ids = get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => array( 'publish', 'future', 'private', 'draft', 'pending' ),
				'posts_per_page'   => self::MAX_INDEX,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		$rows = array();
		foreach ( array_chunk( array_map( 'intval', $ids ), 200 ) as $chunk ) {
			_prime_post_caches( $chunk, true, true );
			foreach ( $chunk as $id ) {
				$p = wc_get_product( $id );
				if ( ! $p instanceof WC_Product ) {
					continue;
				}
				$i = self::info( $p );
				if ( ! $i['book'] ) {
					continue;
				}
				$below = array();
				$items = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p );
				foreach ( $items as $v ) {
					$vi   = $v === $p ? $i : self::info( $v );
					$sale = (string) $v->get_sale_price( 'edit' );
					if ( null !== $vi['floor'] && '' !== $sale && is_numeric( $sale ) && (float) $sale < $vi['floor'] - 0.00001 ) {
						$below[] = (int) $v->get_id();
					}
					if ( null === $i['floor'] && null !== $vi['floor'] ) {
						$i['floor']   = $vi['floor'];
						$i['regular'] = $vi['regular'];
					}
				}
				$rows[ $id ] = array(
					'id'           => $id,
					'title'        => $p->get_name( 'edit' ),
					'sku'          => (string) $p->get_sku( 'edit' ),
					'isbn'         => PFM_Book::isbn( $p ),
					'type'         => $p->get_type(),
					'status'       => $p->get_status( 'edit' ),
					'release'      => $i['release'],
					'source'       => $i['source'],
					'ends'         => $i['ends'],
					'reprint'      => $i['reprint'],
					'reprint_ends' => $i['reprint_ends'],
					'active'       => $i['active'],
					'kind'         => $i['kind'],
					'max_pct'      => $i['max_pct'],
					'until'        => $i['until'],
					'regular'      => $i['regular'],
					'floor'        => $i['floor'],
					'below'        => $below,
				);
			}
		}
		set_transient(
			self::INDEX,
			array(
				'day'  => self::today(),
				'rows' => $rows,
			),
			self::INDEX_TTL
		);
		return $rows;
	}

	/**
	 * Books whose limit ended in the last $days days (release or reprint).
	 *
	 * @return array rows of index() plus 'ended' (Y-m-d).
	 */
	public static function recently_ended( int $days = self::ENDED_DAYS ): array {
		$today = self::today();
		$from  = gmdate( 'Y-m-d', (int) strtotime( $today . ' -' . $days . ' days' ) );
		$out   = array();
		foreach ( self::index() as $r ) {
			if ( $r['active'] ) {
				continue;
			}
			foreach ( array( $r['ends'], $r['reprint_ends'] ) as $end ) {
				if ( '' !== $end && $end > $from && $end <= $today ) {
					$r['ended'] = $end;
					$out[]      = $r;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Offers that touch books in the window: products with a sale price
	 * below the floor, public coupons above the largest discount, and what
	 * other plugins add (filter noxpress_book_price_offers: rows
	 * { source, title, why, link }).
	 */
	public static function offers(): array {
		if ( ! self::enabled() ) {
			return array();
		}
		$s    = self::get();
		$rows = array();
		foreach ( self::index() as $r ) {
			if ( $r['active'] && $r['below'] ) {
				$rows[] = array(
					'source' => 'WooCommerce',
					'title'  => $r['title'],
					/* translators: 1: floor price, 2: largest discount in % */
					'why'    => sprintf( __( 'Τιμή προσφοράς κάτω από το όριο %1$s (−%2$d%%).', 'product-formats' ), wp_strip_all_tags( wc_price( (float) $r['floor'] ) ), (int) $r['max_pct'] ),
					'link'   => (string) get_edit_post_link( $r['id'], 'raw' ),
				);
			}
		}
		$coupons = get_posts(
			array(
				'post_type'        => 'shop_coupon',
				'post_status'      => 'publish',
				'posts_per_page'   => 500,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		foreach ( $coupons as $cid ) {
			$c = new WC_Coupon( (int) $cid );
			if ( ! $c->get_id() || $c->get_email_restrictions( 'edit' ) ) {
				continue;
			}
			$exp = $c->get_date_expires( 'edit' );
			if ( $exp && $exp->getTimestamp() < time() ) {
				continue;
			}
			$type = $c->get_discount_type( 'edit' );
			$amt  = (float) $c->get_amount( 'edit' );
			if ( 'percent' === $type && $amt > $s['max_pct'] && ! ( $s['free_copies'] && $amt >= 100 ) ) {
				$rows[] = array(
					'source' => __( 'Κουπόνι', 'product-formats' ),
					'title'  => $c->get_code( 'edit' ),
					/* translators: 1: coupon discount in %, 2: largest discount in % */
					'why'    => sprintf( __( 'Δημόσιο κουπόνι −%1$s%% (πάνω από −%2$d%%): στα βιβλία σε ενιαία τιμή περιορίζεται στο καλάθι.', 'product-formats' ), wc_format_localized_decimal( $amt ), (int) $s['max_pct'] ),
					'link'   => (string) get_edit_post_link( (int) $cid, 'raw' ),
				);
			} elseif ( in_array( $type, array( 'fixed_cart', 'fixed_product' ), true ) && $amt > 0 ) {
				$rows[] = array(
					'source' => __( 'Κουπόνι', 'product-formats' ),
					'title'  => $c->get_code( 'edit' ),
					/* translators: %s: coupon amount */
					'why'    => sprintf( __( 'Δημόσιο κουπόνι σταθερού ποσού (%s): μπορεί να ξεπεράσει το όριο σε φθηνά βιβλία· στο καλάθι περιορίζεται.', 'product-formats' ), wp_strip_all_tags( wc_price( $amt ) ) ),
					'link'   => (string) get_edit_post_link( (int) $cid, 'raw' ),
				);
			}
		}
		/**
		 * Other plugins list their offers that touch books in the window.
		 *
		 * @param array $rows Rows { source, title, why, link }.
		 */
		$more = apply_filters( 'noxpress_book_price_offers', array() );
		foreach ( is_array( $more ) ? $more : array() as $r ) {
			if ( is_array( $r ) && isset( $r['title'], $r['why'] ) ) {
				$rows[] = array(
					'source' => isset( $r['source'] ) ? (string) $r['source'] : '',
					'title'  => (string) $r['title'],
					'why'    => (string) $r['why'],
					'link'   => isset( $r['link'] ) ? (string) $r['link'] : '',
				);
			}
		}
		return $rows;
	}

	/* =====================================================================
	 * orOS Πίνακας (orOS Connect: noxpress_attention_items)
	 * =================================================================== */

	/**
	 * @param mixed  $items Items so far.
	 * @param string $lang  'el' | 'en'.
	 * @return mixed
	 */
	public static function attention( $items, $lang = 'el' ) {
		if ( ! is_array( $items ) || ! self::enabled() ) {
			return $items;
		}
		try {
			$en  = 'en' === $lang;
			$url = admin_url( 'admin.php?page=pfm-formats&tab=fixed' );
			foreach ( array_slice( self::recently_ended(), 0, 50 ) as $r ) {
				$items[] = array(
					'id'     => 'pfm-fixed-free-' . $r['id'] . '-' . str_replace( '-', '', $r['ended'] ),
					'title'  => ( $en ? 'Larger discount now allowed: ' : 'Μπορεί πλέον μεγαλύτερη έκπτωση: ' ) . $r['title'],
					'level'  => 'fyi',
					'due'    => $r['ended'],
					'source' => 'Product Formats',
					'area'   => 'shop',
					'link'   => (string) get_edit_post_link( $r['id'], 'raw' ),
					'why'    => $en ? 'The fixed book price window ended on ' . $r['ended'] . '.' : 'Το παράθυρο της ενιαίας τιμής έληξε στις ' . $r['ended'] . '.',
				);
			}
			$below = 0;
			foreach ( self::index() as $r ) {
				if ( $r['active'] && $r['below'] ) {
					++$below;
				}
			}
			if ( $below ) {
				$net     = ! empty( self::get()['net'] );
				$items[] = array(
					'id'     => 'pfm-fixed-below',
					'title'  => $en
						? $below . ' books in the fixed price window have a sale price below the limit'
						: $below . ' βιβλία σε ενιαία τιμή έχουν τιμή προσφοράς κάτω από το όριο',
					'level'  => $net ? 'fyi' : 'soon',
					'source' => 'Product Formats',
					'area'   => 'shop',
					'link'   => $url,
					'why'    => $net
						? ( $en ? 'The cart safety net already sells them at the limit.' : 'Το δίχτυ ασφαλείας τα πουλά ήδη στο όριο.' )
						: ( $en ? 'The cart safety net is off.' : 'Το δίχτυ ασφαλείας είναι κλειστό.' ),
				);
			}
		} catch ( \Throwable $e ) {
			return $items;
		}
		return $items;
	}

	/* =====================================================================
	 * Abilities (WordPress 6.9+)
	 * =================================================================== */

	public static function ability_category(): void {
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

	public static function abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$perm  = static function () {
			return current_user_can( 'manage_woocommerce' );
		};
		$month = array(
			'type'    => 'string',
			'pattern' => '^(|\d{4}-(0[1-9]|1[0-2]))$',
		);
		wp_register_ability(
			'product-formats/fixed-price-status',
			array(
				'label'               => 'Product Formats: fixed book price status',
				'description'         => 'The fixed book price rule (settings) and the books it covers: show = window (books limited today, default), ended (limit ended in the last 30 days), nodate (books without a release month), all. Each book: id, title, sku, isbn, release month and its source (field, preorder, year), window end, reprint, limit in force (release or reprint, max_pct, until), regular price, floor, ids with a sale price below the floor. Plus the offers that touch books in the window. Changes nothing.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'show'  => array(
							'type'    => 'string',
							'enum'    => array( 'window', 'ended', 'nodate', 'all' ),
							'default' => 'window',
						),
						'limit' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 1000,
							'default' => 200,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'ability_status' ),
				'permission_callback' => $perm,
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
			'product-formats/fixed-price-set',
			array(
				'label'               => 'Product Formats: set release months',
				'description'         => 'Sets the release month (and optionally the reprint month) of books, YYYY-MM, \'\' to clear. items: at most 200, each found by id, sku or isbn (ISBN-13, the GTIN field); a variation counts as its product. dry_run = true (default) only shows before / after. Needs the right to edit each product. Idempotent.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'items'   => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 200,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'id'      => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
									'sku'     => array(
										'type'      => 'string',
										'maxLength' => 100,
									),
									'isbn'    => array(
										'type'      => 'string',
										'maxLength' => 20,
									),
									'release' => $month,
									'reprint' => $month,
								),
								'additionalProperties' => false,
							),
						),
						'dry_run' => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
					'required'             => array( 'items' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'ability_set' ),
				'permission_callback' => $perm,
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

	/**
	 * @param mixed $in Input.
	 * @return array
	 */
	public static function ability_status( $in = array() ): array {
		$in    = is_array( $in ) ? $in : array();
		$show  = isset( $in['show'] ) && in_array( $in['show'], array( 'window', 'ended', 'nodate', 'all' ), true ) ? $in['show'] : 'window';
		$limit = isset( $in['limit'] ) ? max( 1, min( 1000, (int) $in['limit'] ) ) : 200;
		$s     = self::get();
		$rows  = 'ended' === $show ? self::recently_ended() : array_values( self::index() );
		$books = array();
		$count = 0;
		foreach ( $rows as $r ) {
			if ( ( 'window' === $show && ! $r['active'] ) || ( 'nodate' === $show && '' !== $r['release'] ) ) {
				continue;
			}
			++$count;
			if ( count( $books ) < $limit ) {
				$books[] = $r;
			}
		}
		return array(
			'enabled'  => $s['enabled'],
			'settings' => $s,
			'today'    => self::today(),
			'show'     => $show,
			'count'    => $count,
			'books'    => $books,
			'offers'   => self::offers(),
		);
	}

	/**
	 * @param mixed $in Input.
	 * @return array|WP_Error
	 */
	public static function ability_set( $in = array() ) {
		$in      = is_array( $in ) ? $in : array();
		$dry     = ! array_key_exists( 'dry_run', $in ) || ! empty( $in['dry_run'] );
		$items   = isset( $in['items'] ) && is_array( $in['items'] ) ? array_slice( $in['items'], 0, 200 ) : array();
		$results = array();
		$changed = 0;
		foreach ( $items as $n => $it ) {
			$it  = is_array( $it ) ? $it : array();
			$res = array( 'index' => $n );
			$pid = self::find( $it );
			if ( ! $pid ) {
				$res['error'] = 'not_found';
				$results[]    = $res;
				continue;
			}
			$p = wc_get_product( $pid );
			if ( $p instanceof WC_Product && $p->get_parent_id() ) {
				$p = wc_get_product( $p->get_parent_id() );
			}
			if ( ! $p instanceof WC_Product || ! current_user_can( 'edit_post', $p->get_id() ) ) {
				$res['error'] = $p instanceof WC_Product ? 'forbidden' : 'not_found';
				$results[]    = $res;
				continue;
			}
			$res['id']    = (int) $p->get_id();
			$res['title'] = $p->get_name( 'edit' );
			$before       = array(
				'release' => self::month( $p->get_meta( self::META_RELEASE, true, 'edit' ) ),
				'reprint' => self::month( $p->get_meta( self::META_REPRINT, true, 'edit' ) ),
			);
			$after        = $before;
			foreach ( array( 'release', 'reprint' ) as $k ) {
				if ( array_key_exists( $k, $it ) ) {
					$v = is_scalar( $it[ $k ] ) ? trim( (string) $it[ $k ] ) : '';
					if ( '' !== $v && ( self::month( $v ) !== $v ) ) {
						$res['error'] = 'bad_' . $k;
						$results[]    = $res;
						continue 2;
					}
					$after[ $k ] = $v;
				}
			}
			$res['before']  = $before;
			$res['after']   = $after;
			$res['changed'] = $before !== $after;
			if ( $res['changed'] && ! $dry ) {
				self::write( $p, $after['release'], $after['reprint'] );
				++$changed;
			}
			$results[] = $res;
		}
		return array(
			'dry_run' => $dry,
			'changed' => $changed,
			'items'   => $results,
		);
	}

	/** Product id from { id | sku | isbn }, 0 when none. */
	private static function find( array $it ): int {
		if ( ! empty( $it['id'] ) ) {
			$p = wc_get_product( (int) $it['id'] );
			return $p instanceof WC_Product ? (int) $p->get_id() : 0;
		}
		if ( ! empty( $it['sku'] ) && is_string( $it['sku'] ) ) {
			return (int) wc_get_product_id_by_sku( wc_clean( $it['sku'] ) );
		}
		if ( ! empty( $it['isbn'] ) && is_string( $it['isbn'] ) ) {
			$d = (string) preg_replace( '/[^0-9]/', '', $it['isbn'] );
			if ( 13 !== strlen( $d ) ) {
				return 0;
			}
			if ( function_exists( 'wc_get_product_id_by_global_unique_id' ) ) {
				$id = (int) wc_get_product_id_by_global_unique_id( $d );
				if ( $id ) {
					return $id;
				}
			}
			$q = get_posts(
				array(
					'post_type'        => array( 'product', 'product_variation' ),
					'post_status'      => 'any',
					'posts_per_page'   => 1,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => true,
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one lookup by GTIN, in an ability.
						array(
							'key'     => '_global_unique_id',
							'value'   => array( $d, substr( $d, 0, 3 ) . '-' . substr( $d, 3 ) ),
							'compare' => 'IN',
						),
					),
				)
			);
			return $q ? (int) $q[0] : 0;
		}
		return 0;
	}

	/** Writes the two months of a catalog product (CRUD: caches and feeds hear it). */
	public static function write( WC_Product $p, string $release, string $reprint ): void {
		foreach ( array(
			self::META_RELEASE => $release,
			self::META_REPRINT => $reprint,
		) as $key => $v ) {
			if ( '' === $v ) {
				$p->delete_meta_data( $key );
			} else {
				$p->update_meta_data( $key, $v );
			}
		}
		$p->save();
		self::forget();
	}
}
