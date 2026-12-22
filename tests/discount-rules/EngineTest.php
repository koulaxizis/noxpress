<?php
/**
 * Discount Rules: the calculation (DSR_Engine::compute and sale_for), rule
 * validation, category limits, the order cap and the fixed book price.
 */
class DSR_EngineTest extends Nox_TestCase {

	public function set_up() {
		parent::set_up();
		update_option( 'woocommerce_price_num_decimals', 2 );
		$this->settings( array() );
	}

	private function settings( array $s ): void {
		DSR_Settings::save( $s + array( 'mode' => 'live', 'cap' => 100 ) );
		DSR_Engine::flush();
	}

	/** Saves a rule (on, all products unless said otherwise) and returns its id. */
	private function rule( array $r ): int {
		$res = DSR_Rules::save( $r + array( 'name' => 'Rule ' . wp_generate_password( 4, false ), 'on' => 'yes', 'all' => 'yes' ) );
		$this->assertSame( array(), $res['errors'] );
		DSR_Engine::flush();
		return $res['id'];
	}

	/** Lines from [ product, qty ] pairs, at the product's own price. */
	private function lines( array $pairs ): array {
		$out = array();
		foreach ( $pairs as $i => $pair ) {
			$out[ 'l' . $i ] = array(
				'product' => $pair[0],
				'qty'     => $pair[1],
				'price'   => (float) $pair[0]->get_price( 'edit' ),
			);
		}
		return $out;
	}

	private function compute( array $pairs, bool $logged_in = false ): array {
		$lines    = $this->lines( $pairs );
		$subtotal = 0.0;
		foreach ( $lines as $l ) {
			$subtotal += $l['price'] * $l['qty'];
		}
		return DSR_Engine::compute(
			$lines,
			array(
				'ts'        => time(),
				'logged_in' => $logged_in,
				'subtotal'  => $subtotal,
			)
		);
	}

	/* ---- validation ---- */

	public function test_rules_are_validated() {
		$bad = array(
			array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 0 ),
			array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 101 ),
			array( 'type' => 'sale', 'kind' => 'fixed', 'amount' => -5 ),
			array( 'type' => 'cart', 'kind' => 'fixed', 'amount' => 5 ),
			array( 'type' => 'tiers', 'tiers' => array( array( 'min' => 1, 'kind' => 'percent', 'amount' => 10 ) ) ),
			array( 'type' => 'xy', 'buy' => 3, 'pay' => 3 ),
			array( 'type' => 'xy', 'buy' => 1, 'pay' => 0 ),
			array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 10, 'all' => 'no' ),
			array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 10, 'from' => '2027-02-01', 'to' => '2027-01-01' ),
			array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 10, 'name' => '' ),
		);
		foreach ( $bad as $i => $r ) {
			$res = DSR_Rules::save( $r + array( 'name' => 'x', 'on' => 'yes', 'all' => 'yes' ) );
			$this->assertSame( 0, $res['id'], "case $i is refused" );
			$this->assertNotEmpty( $res['errors'], "case $i has an error" );
		}
		$this->assertSame( array(), DSR_Rules::all() );
	}

	public function test_amounts_accept_a_decimal_comma() {
		$id = $this->rule( array( 'type' => 'sale', 'kind' => 'fixed', 'amount' => '2,50' ) );
		$this->assertSame( 2.5, DSR_Rules::get( $id )['amount'] );
	}

	/* ---- line rules ---- */

	public function test_percent_sale() {
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 20 ) );
		$p   = $this->product( 25 );
		$res = $this->compute( array( array( $p, 2 ) ) );
		$this->assertEqualsWithDelta( 10.0, $res['lines']['l0']['discount'], 0.0001 );
		$this->assertEqualsWithDelta( 20.0, $res['lines']['l0']['unit'], 0.0001 );
		$this->assertEqualsWithDelta( 10.0, $res['total'], 0.0001 );
	}

	public function test_fixed_sale_never_below_zero() {
		$this->rule( array( 'type' => 'sale', 'kind' => 'fixed', 'amount' => 50 ) );
		$res = $this->compute( array( array( $this->product( 30 ), 1 ) ) );
		$this->assertEqualsWithDelta( 30.0, $res['lines']['l0']['discount'], 0.0001 );
		$this->assertEqualsWithDelta( 0.0, $res['lines']['l0']['unit'], 0.0001 );
	}

	public function test_a_lower_woocommerce_sale_price_wins() {
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 10 ) );
		$p   = $this->product( 20, 15 );
		$res = $this->compute( array( array( $p, 1 ) ) );
		$this->assertArrayNotHasKey( 'l0', $res['lines'], '10% off 20 = 18 is not below the sale price 15' );
		$this->assertNull( DSR_Engine::sale_for( $p, array( 'ts' => time(), 'logged_in' => false, 'subtotal' => 0 ) ) );
	}

	public function test_best_rule_wins_one_rule_per_line() {
		$small = $this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 10 ) );
		$big   = $this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 30 ) );
		$res   = $this->compute( array( array( $this->product( 10 ), 1 ) ) );
		$this->assertSame( $big, $res['lines']['l0']['rule'] );
		$this->assertEqualsWithDelta( 3.0, $res['lines']['l0']['discount'], 0.0001, 'never 10% + 30%' );
		$this->assertNotSame( $small, $big );
	}

	public function test_tiers() {
		$this->rule(
			array(
				'type'  => 'tiers',
				'count' => 'product',
				'tiers' => array(
					array( 'min' => 3, 'kind' => 'percent', 'amount' => 10 ),
					array( 'min' => 5, 'kind' => 'percent', 'amount' => 20 ),
				),
			)
		);
		$p = $this->product( 10 );
		$this->assertArrayNotHasKey( 'l0', $this->compute( array( array( $p, 2 ) ) )['lines'] );
		$this->assertEqualsWithDelta( 3.0, $this->compute( array( array( $p, 3 ) ) )['lines']['l0']['discount'], 0.0001 );
		$this->assertEqualsWithDelta( 12.0, $this->compute( array( array( $p, 6 ) ) )['lines']['l0']['discount'], 0.0001 );
	}

	public function test_buy_x_pay_y_gives_the_cheapest_free() {
		$this->rule( array( 'type' => 'xy', 'buy' => 3, 'pay' => 2, 'count' => 'set' ) );
		$a   = $this->product( 10 );
		$b   = $this->product( 6 );
		$c   = $this->product( 8 );
		$res = $this->compute( array( array( $a, 1 ), array( $b, 1 ), array( $c, 1 ) ) );
		$this->assertSame( array( 'l1' ), array_keys( $res['lines'] ) );
		$this->assertEqualsWithDelta( 6.0, $res['total'], 0.0001 );
		// Six items: the two cheapest are free.
		$res = $this->compute( array( array( $a, 2 ), array( $b, 1 ), array( $c, 3 ) ) );
		$this->assertEqualsWithDelta( 14.0, $res['total'], 0.0001 );
	}

	public function test_hint_one_unit_away() {
		$this->rule( array( 'type' => 'xy', 'buy' => 3, 'pay' => 2, 'name' => 'Three for two' ) );
		$res = $this->compute( array( array( $this->product( 10 ), 2 ) ) );
		$this->assertCount( 1, $res['hints'] );
		$this->assertSame( 1, $res['hints'][0]['n'] );
	}

	/* ---- scope and visitors ---- */

	public function test_scope_by_category_includes_children_and_respects_exclusions() {
		$books  = $this->category( 'Books' );
		$poetry = $this->category( 'Poetry', $books );
		$other  = $this->category( 'Other' );
		$in     = $this->product( 10, null, array( $poetry ) );
		$out    = $this->product( 10, null, array( $other ) );
		$ex     = $this->product( 10, null, array( $poetry ) );
		$this->rule(
			array(
				'type'        => 'sale',
				'kind'        => 'percent',
				'amount'      => 50,
				'all'         => 'no',
				'cats'        => array( $books ),
				'ex_products' => array( $ex->get_id() ),
			)
		);
		$res = $this->compute( array( array( $in, 1 ), array( $out, 1 ), array( $ex, 1 ) ) );
		$this->assertSame( array( 'l0' ), array_keys( $res['lines'] ) );
	}

	public function test_customers_only_rule_skips_guests() {
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 10, 'who' => 'customers' ) );
		$p = $this->product( 10 );
		$this->assertSame( array(), $this->compute( array( array( $p, 1 ) ), false )['lines'] );
		$this->assertArrayHasKey( 'l0', $this->compute( array( array( $p, 1 ) ), true )['lines'] );
	}

	public function test_schedule_window() {
		$tz   = wp_timezone();
		$past = ( new DateTimeImmutable( '-2 days', $tz ) )->format( 'Y-m-d H:i' );
		$soon = ( new DateTimeImmutable( '+2 days', $tz ) )->format( 'Y-m-d H:i' );
		$late = ( new DateTimeImmutable( '+5 days', $tz ) )->format( 'Y-m-d H:i' );
		$id1 = $this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 10, 'from' => $soon, 'to' => $late ) );
		$id2 = $this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 20, 'from' => $past, 'to' => $soon ) );
		$res = $this->compute( array( array( $this->product( 10 ), 1 ) ) );
		$this->assertSame( $id2, $res['lines']['l0']['rule'] );
		$this->assertSame( 'scheduled', DSR_Rules::status( DSR_Rules::get( $id1 ) ) );
		$this->assertSame( 'expired', DSR_Rules::status( DSR_Rules::get( $id2 ), DSR_Rules::ts( $late ) ) );
	}

	public function test_rules_that_are_off_or_a_mode_off_give_nothing() {
		$id = $this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 10 ) );
		DSR_Rules::set_on( $id, false );
		DSR_Engine::flush();
		$this->assertSame( array(), $this->compute( array( array( $this->product( 10 ), 1 ) ) )['lines'] );
		DSR_Rules::set_on( $id, true );
		$this->settings( array( 'mode' => 'off' ) );
		$this->assertFalse( DSR_Settings::visible() );
		$this->assertNull( DSR_Engine::public_price( $this->product( 10 ) ) );
	}

	public function test_gift_cards_never_get_a_rule() {
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 50 ) );
		require_once GFC_PATH . 'includes/class-product-type.php';
		$gc = new GFC_Product_Gift_Card();
		$gc->set_name( 'Gift card' );
		$gc->set_regular_price( '25' );
		$gc->set_price( '25' );
		$gc->save();
		$this->assertTrue( gfc_is_gift_card_product( $gc ) );
		$this->assertFalse( DSR_Engine::eligible( $gc ) );
		$this->assertSame( array(), $this->compute( array( array( $gc, 1 ) ) )['lines'] );
	}

	/* ---- limits ---- */

	public function test_category_limit_keeps_the_regular_price_minus_the_limit() {
		$cat = $this->category( 'Limited' );
		$this->settings( array( 'cat_max' => array( $cat => 10 ) ) );
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 40 ) );
		$p   = $this->product( 20, null, array( $cat ) );
		$res = $this->compute( array( array( $p, 3 ) ) );
		$this->assertEqualsWithDelta( 6.0, $res['lines']['l0']['discount'], 0.0001, '10% of 20 × 3, not 40%' );
		$this->assertEqualsWithDelta( 18.0, DSR_Engine::sale_for( $p, array( 'ts' => time(), 'logged_in' => false, 'subtotal' => 0 ) )['price'], 0.0001 );
	}

	public function test_fixed_book_price_floor() {
		$p     = $this->product( 20 );
		$floor = static function ( $f, $product ) use ( $p ) {
			return $product->get_id() === $p->get_id() ? 18.0 : $f;
		};
		add_filter( 'noxpress_book_price_floor', $floor, 10, 2 );
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 30 ) );
		$this->rule( array( 'type' => 'cart', 'kind' => 'percent', 'amount' => 10 ) );
		$free = $this->product( 20 );
		$res  = $this->compute( array( array( $p, 2 ), array( $free, 1 ) ) );
		$this->assertEqualsWithDelta( 4.0, $res['lines']['l0']['discount'], 0.0001, 'the book stays at 18' );
		$this->assertEqualsWithDelta( 6.0, $res['lines']['l1']['discount'], 0.0001 );
		$this->assertNotNull( $res['cart'] );
		$this->assertSame( array( 'l1' ), $res['cart']['keys'], 'the cart rule leaves the book out' );
		$this->assertEqualsWithDelta( 1.4, $res['cart']['amount'], 0.0001 );
		$this->assertEqualsWithDelta( 18.0, DSR_Engine::sale_for( $p, array( 'ts' => time(), 'logged_in' => false, 'subtotal' => 0 ) )['price'], 0.0001 );
		remove_filter( 'noxpress_book_price_floor', $floor, 10 );
	}

	public function test_book_already_below_its_floor_is_not_raised() {
		$p     = $this->product( 20, 15 );
		$floor = static function () {
			return 18.0;
		};
		add_filter( 'noxpress_book_price_floor', $floor );
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 50 ) );
		$this->assertSame( array(), $this->compute( array( array( $p, 1 ) ) )['lines'], 'no discount, and never a surcharge' );
		remove_filter( 'noxpress_book_price_floor', $floor );
	}

	public function test_order_cap_scales_line_discounts_down() {
		$this->settings( array( 'cap' => 20 ) );
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 50 ) );
		$res = $this->compute( array( array( $this->product( 10 ), 2 ), array( $this->product( 30 ), 1 ) ) );
		$this->assertTrue( $res['capped'] );
		$this->assertEqualsWithDelta( 10.0, $res['total'], 0.0001, '20% of 50' );
		$this->assertEqualsWithDelta( 4.0, $res['lines']['l0']['discount'], 0.0001 );
		$this->assertEqualsWithDelta( 6.0, $res['lines']['l1']['discount'], 0.0001 );
	}

	public function test_cart_rule_fits_in_what_the_cap_leaves() {
		$this->settings( array( 'cap' => 25 ) );
		$this->rule( array( 'type' => 'sale', 'kind' => 'percent', 'amount' => 20 ) );
		$this->rule( array( 'type' => 'cart', 'kind' => 'percent', 'amount' => 50 ) );
		$res = $this->compute( array( array( $this->product( 100 ), 1 ) ) );
		$this->assertEqualsWithDelta( 20.0, $res['lines']['l0']['discount'], 0.0001 );
		$this->assertEqualsWithDelta( 5.0, $res['cart']['amount'], 0.0001 );
		$this->assertEqualsWithDelta( 25.0, $res['total'], 0.0001 );
		$this->assertTrue( $res['capped'] );
	}

	public function test_cart_rule_minimum() {
		$this->rule( array( 'type' => 'cart', 'kind' => 'fixed', 'amount' => 5, 'min' => 50 ) );
		$this->assertNull( $this->compute( array( array( $this->product( 49.99 ), 1 ) ) )['cart'] );
		$this->assertEqualsWithDelta( 5.0, $this->compute( array( array( $this->product( 50 ), 1 ) ) )['cart']['amount'], 0.0001 );
	}

	public function test_total_equals_lines_plus_cart_and_no_line_goes_negative() {
		$this->rule( array( 'type' => 'sale', 'kind' => 'fixed', 'amount' => 3.33 ) );
		$this->rule( array( 'type' => 'cart', 'kind' => 'percent', 'amount' => 7 ) );
		$pairs = array();
		foreach ( array( 1.99, 4.5, 12.75, 33.3 ) as $price ) {
			$pairs[] = array( $this->product( $price ), 3 );
		}
		$res = $this->compute( $pairs );
		$sum = 0.0;
		foreach ( $res['lines'] as $l ) {
			$this->assertGreaterThanOrEqual( 0.0, $l['unit'] );
			$sum += $l['discount'];
		}
		$this->assertEqualsWithDelta( round( $sum + $res['cart']['amount'], 2 ), $res['total'], 0.00001 );
	}

	public function test_customer_coupon_gives_nothing_on_a_rule_line() {
		$coupon = new WC_Coupon();
		$coupon->set_code( 'news5' );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( 5 );
		$this->assertSame( 0, DSR_Cart::coupon_amount( 2.5, 10, array( 'key' => 'a', DSR_Cart::KEY => array( 'rule' => 1 ) ), false, $coupon ) );
		$this->assertSame( 2.5, DSR_Cart::coupon_amount( 2.5, 10, array( 'key' => 'b' ), false, $coupon ) );

		$full = new WC_Coupon();
		$full->set_code( 'free' );
		$full->set_discount_type( 'percent' );
		$full->set_amount( 100 );
		$this->assertSame( 10.0, DSR_Cart::coupon_amount( 10.0, 10, array( 'key' => 'a', DSR_Cart::KEY => array( 'rule' => 1 ) ), false, $full ), 'A 100% coupon still applies.' );
	}
}
