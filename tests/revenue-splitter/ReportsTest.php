<?php
/**
 * Revenue Splitter: the sales report that pays the beneficiaries (VAT out
 * of the gross, splits to the cent, refunds, free copies, statuses, dates).
 */
class RS_ReportsTest extends Nox_TestCase {

	const DAY = '2026-06-15';

	public function set_up() {
		parent::set_up();
		update_option( 'woocommerce_calc_taxes', 'no' );
		update_option( RS_VAT::OPTION_KEY, '24' );
		delete_option( 'rs_sales_since' );
		RS_Beneficiaries::set_defaults(
			array(
				array( 'name' => 'Συγγραφέας', 'percent' => 60 ),
				array( 'name' => 'Εκδότης', 'percent' => 40 ),
			)
		);
	}

	/** A paid order for one product line (gross price, VAT included). */
	private function order( WC_Product $p, int $qty, string $status = 'completed', string $day = self::DAY, ?float $line_total = null ): WC_Order {
		$order = wc_create_order();
		$item  = new WC_Order_Item_Product();
		$item->set_product( $p );
		$item->set_quantity( $qty );
		$total = null === $line_total ? (float) $p->get_price() * $qty : $line_total;
		$item->set_subtotal( (string) ( (float) $p->get_price() * $qty ) );
		$item->set_total( (string) $total );
		$order->add_item( $item );
		$order->calculate_totals( false );
		$order->set_date_created( ( new DateTimeImmutable( $day . ' 12:00:00', wp_timezone() ) )->getTimestamp() );
		$order->set_status( $status );
		$order->save();
		return $order;
	}

	private function report( string $from = '2026-06-01', string $to = '2026-06-30' ): array {
		RS_Reports::flush_cache();
		return RS_Reports::run(
			array(
				'date_start' => $from,
				'date_end'   => $to,
			)
		);
	}

	private function ben( array $report ): array {
		return wp_list_pluck( $report['beneficiaries'], 'amount', 'name' );
	}

	public function test_vat_comes_out_of_the_gross_and_the_net_is_split() {
		$p = $this->product( 12.40 );
		$this->order( $p, 1 );
		$r = $this->report();
		$this->assertSame( 12.40, $r['totals']['gross'] );
		$this->assertSame( 2.40, $r['totals']['vat'] );
		$this->assertSame( 10.0, $r['totals']['net'] );
		$this->assertEqualsWithDelta( 6.0, $this->ben( $r )['Συγγραφέας'], 0.001 );
		$this->assertEqualsWithDelta( 4.0, $this->ben( $r )['Εκδότης'], 0.001 );
		$this->assertSame( 1, $r['order_count'] );
	}

	public function test_product_vat_rate_is_used() {
		$p = $this->product( 10.60 );
		update_post_meta( $p->get_id(), RS_VAT::META_KEY, '6' );
		$this->order( $p, 1 );
		$this->assertSame( 10.0, $this->report()['totals']['net'] );
	}

	public function test_product_splits_add_up_to_the_cent() {
		$p = $this->product( 12.40 );
		RS_Beneficiaries::set_override(
			$p->get_id(),
			array(
				array( 'name' => 'Α', 'percent' => 33.33 ),
				array( 'name' => 'Β', 'percent' => 33.33 ),
				array( 'name' => 'Γ', 'percent' => 33.34 ),
			)
		);
		$this->order( $p, 1 );
		$r      = $this->report();
		$splits = $r['products'][0]['splits'];
		$this->assertEqualsWithDelta( 10.0, array_sum( wp_list_pluck( $splits, 'amount' ) ), 0.0001 );
		foreach ( $splits as $s ) {
			$this->assertEqualsWithDelta( 10.0 * $s['percent'] / 100, $s['amount'], 0.01, 'at most one cent from the fair share' );
		}
	}

	public function test_many_sales_lose_no_cent_in_the_splits() {
		$p = $this->product( 7.77 );
		RS_Beneficiaries::set_override(
			$p->get_id(),
			array(
				array( 'name' => 'Α', 'percent' => 12.5 ),
				array( 'name' => 'Β', 'percent' => 37.5 ),
				array( 'name' => 'Γ', 'percent' => 50 ),
			)
		);
		for ( $i = 0; $i < 7; $i++ ) {
			$this->order( $p, 1 + $i % 3 );
		}
		$r = $this->report();
		$this->assertEqualsWithDelta( $r['products'][0]['net'], array_sum( wp_list_pluck( $r['products'][0]['splits'], 'amount' ) ), 0.0001 );
		$this->assertEqualsWithDelta( $r['totals']['net'], array_sum( $this->ben( $r ) ), 0.03, 'beneficiary totals stay within a cent each of the net' );
	}

	public function test_beneficiary_totals_match_the_product_rows_to_the_cent() {
		// 1.26.4: the totals add the products' cent-exact splits, so the two
		// tables never differ by a cent (seen live: 669.60 against 669.61).
		$split = array(
			array( 'name' => 'Α', 'percent' => 33.33 ),
			array( 'name' => 'Β', 'percent' => 33.33 ),
			array( 'name' => 'Γ', 'percent' => 33.34 ),
		);
		foreach ( array( 9.99, 11.11, 13.37, 7.01 ) as $price ) {
			$p = $this->product( $price );
			RS_Beneficiaries::set_override( $p->get_id(), $split );
			$this->order( $p, 1 );
		}
		$r    = $this->report();
		$rows = array();
		foreach ( $r['products'] as $prod ) {
			foreach ( $prod['splits'] as $sp ) {
				$rows[ $sp['name'] ] = ( $rows[ $sp['name'] ] ?? 0.0 ) + $sp['amount'];
			}
		}
		foreach ( $this->ben( $r ) as $name => $amount ) {
			$this->assertEqualsWithDelta( $rows[ $name ], $amount, 0.0001, $name );
		}
		$this->assertEqualsWithDelta( $r['totals']['net'], array_sum( $this->ben( $r ) ), 0.0001 );
	}

	public function test_only_paid_statuses_count() {
		$p = $this->product( 12.40 );
		foreach ( array( 'pending', 'on-hold', 'cancelled', 'failed', 'refunded' ) as $s ) {
			$this->order( $p, 1, $s );
		}
		$this->order( $p, 1, 'processing' );
		$r = $this->report();
		$this->assertSame( 1, $r['order_count'] );
		$this->assertSame( 12.40, $r['totals']['gross'] );
	}

	public function test_period_uses_local_days() {
		update_option( 'timezone_string', 'Europe/Athens' );
		$p     = $this->product( 12.40 );
		$order = $this->order( $p, 1 );
		// 30 June 23:50 Athens = 20:50 UTC: still June.
		$order->set_date_created( ( new DateTimeImmutable( '2026-06-30 23:50:00', new DateTimeZone( 'Europe/Athens' ) ) )->getTimestamp() );
		$order->save();
		$this->assertSame( 1, $this->report( '2026-06-01', '2026-06-30' )['order_count'] );
		$this->assertSame( 0, $this->report( '2026-07-01', '2026-07-31' )['order_count'] );
		$this->order( $p, 1, 'completed', '2026-05-31' );
		$this->assertSame( 1, $this->report( '2026-06-01', '2026-06-30' )['order_count'] );
	}

	public function test_sales_since_clamps_every_period() {
		$p = $this->product( 12.40 );
		$this->order( $p, 1, 'completed', '2026-06-05' );
		$this->order( $p, 1, 'completed', '2026-06-20' );
		update_option( 'rs_sales_since', '2026-06-10' );
		$r = $this->report();
		$this->assertSame( '2026-06-10', $r['period']['start'] );
		$this->assertSame( 1, $r['order_count'] );
		$this->assertSame( 0, $this->report( '2026-06-01', '2026-06-09' )['order_count'] );
		update_option( 'rs_sales_since', 'not a date' );
		$this->assertSame( '', RS_Reports::sales_since() );
	}

	public function test_partial_refund_lowers_the_split() {
		$p     = $this->product( 12.40 );
		$order = $this->order( $p, 2 );
		$items = $order->get_items();
		$item  = reset( $items );
		wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => 12.40,
				'line_items' => array(
					$item->get_id() => array(
						'qty'          => 1,
						'refund_total' => 12.40,
					),
				),
			)
		);
		$r = $this->report();
		$this->assertSame( 12.40, $r['totals']['gross'] );
		$this->assertSame( 10.0, $r['totals']['net'] );
		$this->assertEqualsWithDelta( 6.0, $this->ben( $r )['Συγγραφέας'], 0.001 );
	}

	public function test_amount_only_refund_is_spread_over_the_lines() {
		$p     = $this->product( 24.80 );
		$order = $this->order( $p, 1 );
		wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => 12.40,
			)
		);
		$this->assertSame( 10.0, $this->report()['totals']['net'] );
	}

	public function test_full_refund_pays_nothing() {
		$p     = $this->product( 12.40 );
		$order = $this->order( $p, 1 );
		$items = $order->get_items();
		$item  = reset( $items );
		wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => 12.40,
				'line_items' => array(
					$item->get_id() => array(
						'qty'          => 1,
						'refund_total' => 12.40,
					),
				),
			)
		);
		$r = $this->report();
		$this->assertSame( 0.0, $r['totals']['net'] );
		$this->assertSame( array(), $r['beneficiaries'] );
		$this->assertSame( array(), $r['products'], 'a refunded line is not a free copy either' );
	}

	public function test_free_copies_count_as_copies_without_money() {
		$p = $this->product( 12.40 );
		$this->order( $p, 2, 'completed', self::DAY, 0.0 );
		$r = $this->report();
		$this->assertSame( 2, $r['products'][0]['qty_free'] );
		$this->assertSame( 0, $r['products'][0]['qty'] );
		$this->assertSame( 0.0, $r['totals']['gross'] );
		$this->assertSame( array(), $r['beneficiaries'] );
	}

	public function test_coupon_discount_is_split_on_what_was_paid() {
		$p = $this->product( 12.40 );
		$this->order( $p, 1, 'completed', self::DAY, 6.20 );
		$r = $this->report();
		$this->assertSame( 5.0, $r['totals']['net'] );
		$this->assertSame( 1, $r['products'][0]['qty_disc'] );
		$this->assertEqualsWithDelta( 50.0, $r['products'][0]['disc_pct'], 0.05 );
	}

	public function test_ledger_and_sales_make_the_payable_balance() {
		$p = $this->product( 12.40 );
		$this->order( $p, 1, 'completed', gmdate( 'Y-m-d' ) );
		RS_Beneficiaries::clear_names_cache();
		$this->assertTrue( RS_Ledger::add( array( 'type' => 'payment', 'date' => gmdate( 'Y-m-d' ), 'beneficiary' => 'Συγγραφέας', 'amount' => 2.5, 'note' => 'partial' ) ) );
		RS_Reports::flush_cache();
		$this->assertEqualsWithDelta( 3.5, RS_Ledger::payable( 'Συγγραφέας' ), 0.001 );
		$this->assertEqualsWithDelta( 4.0, RS_Ledger::payable( 'Εκδότης' ), 0.001 );
	}
}
