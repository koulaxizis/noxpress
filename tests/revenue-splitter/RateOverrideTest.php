<?php
/**
 * Revenue Splitter 1.27.0: «Υπολογισμός με άλλο συντελεστή %», the
 * withholding a shop keeps from a beneficiary's share (RS_Rate_Override).
 */
class RS_RateOverrideTest extends Nox_TestCase {

	public function set_up() {
		parent::set_up();
		update_option( 'woocommerce_calc_taxes', 'no' );
		update_option( RS_VAT::OPTION_KEY, '6' );
		delete_option( 'rs_sales_since' );
		delete_option( RS_Rate_Override::OPT );
		RS_Beneficiaries::set_defaults(
			array(
				array( 'name' => 'Συγγραφέας', 'percent' => 100 ),
			)
		);
		RS_Beneficiaries::clear_names_cache();
	}

	private function order( WC_Product $p, int $qty, string $day ): WC_Order {
		$order = wc_create_order();
		$item  = new WC_Order_Item_Product();
		$item->set_product( $p );
		$item->set_quantity( $qty );
		$item->set_subtotal( (string) ( (float) $p->get_price() * $qty ) );
		$item->set_total( (string) ( (float) $p->get_price() * $qty ) );
		$order->add_item( $item );
		$order->calculate_totals( false );
		$order->set_date_created( ( new DateTimeImmutable( $day . ' 12:00:00', wp_timezone() ) )->getTimestamp() );
		$order->set_status( 'completed' );
		$order->save();
		return $order;
	}

	private function report( string $from, string $to ): array {
		RS_Reports::flush_cache();
		return RS_Reports::run(
			array(
				'date_start' => $from,
				'date_end'   => $to,
			)
		);
	}

	private function row( array $r, string $name ): array {
		foreach ( $r['beneficiaries'] as $b ) {
			if ( $b['name'] === $name ) {
				return $b;
			}
		}
		return array();
	}

	private function set( string $name, $rate, string $from, string $reason = '' ): void {
		RS_Rate_Override::write(
			array(
				$name => array(
					'rate'   => $rate,
					'from'   => $from,
					'reason' => $reason,
				),
			)
		);
	}

	public function test_off_by_default_changes_nothing() {
		$p = $this->product( 377.00 );
		$this->order( $p, 1, '2027-01-10' );
		$b = $this->row( $this->report( '2027-01-01', '2027-01-31' ), 'Συγγραφέας' );
		$this->assertEqualsWithDelta( 355.66, $b['amount'], 0.001 );
		$this->assertSame( 0.0, $b['withholding'] );
		$this->assertSame( 0.0, RS_Ledger::net( 'Συγγραφέας', '2027-01-01', '2027-01-31' ) );
	}

	/** The two Γλαρόλυκοι 2026 figures of the design: 377,00 + 24,00 at 6 % → 24 %. */
	public function test_withholding_of_the_design_fixture() {
		$a = $this->product( 377.00 );
		$b = $this->product( 24.00 );
		$this->order( $a, 1, '2027-01-10' );
		$this->order( $b, 1, '2027-01-12' );
		$this->set( 'Συγγραφέας', '24', '2027-01-01' );

		$r   = $this->report( '2027-01-01', '2027-01-31' );
		$ben = $this->row( $r, 'Συγγραφέας' );
		$this->assertEqualsWithDelta( 378.30, $ben['amount'], 0.001 ); // 355,66 + 22,64.
		$this->assertEqualsWithDelta( 54.92, $ben['withholding'], 0.001 ); // 51,63 + 3,29.
		$this->assertEqualsWithDelta( 323.38, $ben['amount'] - $ben['withholding'], 0.001 ); // 304,03 + 19,35.

		// Product VAT and net are untouched.
		$this->assertSame( 401.0, $r['totals']['gross'] );
		$this->assertEqualsWithDelta( 378.30, $r['totals']['net'], 0.001 );

		// Each split carries its own withholding.
		$by = array();
		foreach ( $r['products'] as $p ) {
			$by[ (int) $p['product_id'] ] = $p['splits'][0]['withholding'];
		}
		$this->assertEqualsWithDelta( 51.63, $by[ $a->get_id() ], 0.001 );
		$this->assertEqualsWithDelta( 3.29, $by[ $b->get_id() ], 0.001 );

		// The balance formula subtracts it.
		$this->assertEqualsWithDelta( -54.92, RS_Ledger::net( 'Συγγραφέας', '2027-01-01', '2027-01-31' ), 0.001 );
		$this->assertEqualsWithDelta( 54.92, RS_Ledger::deductions( 'Συγγραφέας', '2027-01-01', '2027-01-31' ), 0.001 );
	}

	public function test_sales_before_the_start_date_are_not_touched() {
		$p = $this->product( 377.00 );
		$this->order( $p, 1, '2026-12-20' );
		$this->order( $p, 1, '2027-01-02' );
		$this->set( 'Συγγραφέας', '24', '2027-01-01' );
		$b = $this->row( $this->report( '2026-12-01', '2027-01-31' ), 'Συγγραφέας' );
		$this->assertEqualsWithDelta( 711.32, $b['amount'], 0.001 );
		$this->assertEqualsWithDelta( 51.63, $b['withholding'], 0.001 );
	}

	public function test_a_rate_not_above_the_product_vat_adds_nothing() {
		$p = $this->product( 124.00 );
		update_post_meta( $p->get_id(), RS_VAT::META_KEY, '24' );
		$this->order( $p, 1, '2027-01-10' );
		$this->set( 'Συγγραφέας', '6', '2027-01-01' );
		$b = $this->row( $this->report( '2027-01-01', '2027-01-31' ), 'Συγγραφέας' );
		$this->assertEqualsWithDelta( 100.0, $b['amount'], 0.001 );
		$this->assertSame( 0.0, $b['withholding'] );
	}

	public function test_only_the_beneficiary_with_the_setting_is_affected() {
		RS_Beneficiaries::set_defaults(
			array(
				array( 'name' => 'Συγγραφέας', 'percent' => 60 ),
				array( 'name' => 'Εκδότης', 'percent' => 40 ),
			)
		);
		$p = $this->product( 106.00 );
		$this->order( $p, 1, '2027-01-10' );
		$this->set( 'Συγγραφέας', '24', '2027-01-01' );
		$r = $this->report( '2027-01-01', '2027-01-31' );
		$this->assertEqualsWithDelta( 60.0, $this->row( $r, 'Συγγραφέας' )['amount'], 0.001 );
		// 60 − 60 % × 106 / 1,24 = 60 − 51,29.
		$this->assertEqualsWithDelta( 8.71, $this->row( $r, 'Συγγραφέας' )['withholding'], 0.001 );
		$this->assertSame( 0.0, $this->row( $r, 'Εκδότης' )['withholding'] );
		$this->assertEqualsWithDelta( 40.0, $this->row( $r, 'Εκδότης' )['amount'], 0.001 );
	}

	public function test_invalid_settings_are_never_stored() {
		foreach ( array( array( 'x', '2027-01-01' ), array( '0', '2027-01-01' ), array( '101', '2027-01-01' ), array( '24', '' ), array( '24', '2027-02-30' ) ) as $i => $c ) {
			$this->set( 'Συγγραφέας', $c[0], $c[1] );
			$this->assertNull( RS_Rate_Override::get( 'Συγγραφέας' ), "case $i" );
		}
		$this->set( 'Συγγραφέας', '24,5', '2027-01-01', '<b>x</b>' );
		$s = RS_Rate_Override::get( 'Συγγραφέας' );
		$this->assertSame( 24.5, $s['rate'] );
		$this->assertSame( 'x', $s['reason'] );
	}

	public function test_default_reason_when_empty() {
		$this->set( 'Συγγραφέας', '24', '2027-01-01' );
		$this->assertSame( RS_Rate_Override::default_reason(), RS_Rate_Override::reason( 'Συγγραφέας' ) );
		$this->assertStringContainsString( '24%', RS_Rate_Override::label( 'Συγγραφέας' ) );
		$this->assertStringNotContainsString( 'φόρου', RS_Rate_Override::label( 'Συγγραφέας' ) . RS_Rate_Override::reason( 'Συγγραφέας' ) );
	}
	/** 1.27.1: the abilities set, keep, read and remove a setting as the form does. */
	public function test_abilities_set_and_remove() {
		$name = 'Συγγραφέας';

		$bad = RS_Abilities::rate_override_set( array( 'name' => 'Κανείς', 'rate' => 24, 'from' => '2027-01-01' ) );
		$this->assertWPError( $bad );
		$this->assertWPError( RS_Abilities::rate_override_set( array( 'name' => $name, 'rate' => 24 ) ) );
		$this->assertWPError( RS_Abilities::rate_override_set( array( 'name' => $name, 'rate' => 120, 'from' => '2027-01-01' ) ) );
		$this->assertWPError( RS_Abilities::rate_override_set( array( 'name' => $name, 'rate' => 24, 'from' => '2027-02-30' ) ) );

		$dry = RS_Abilities::rate_override_set( array( 'name' => $name, 'rate' => 24, 'from' => '2027-01-01', 'dry_run' => true ) );
		$this->assertTrue( $dry['dry_run'] );
		$this->assertTrue( $dry['changed'] );
		$this->assertSame( 24.0, $dry['after']['rate'] );
		$this->assertNull( RS_Rate_Override::get( $name ) );

		$set = RS_Abilities::rate_override_set( array( 'name' => $name, 'rate' => 24, 'from' => '2027-01-01' ) );
		$this->assertTrue( $set['changed'] );
		$this->assertSame( '2027-01-01', RS_Rate_Override::get( $name )['from'] );
		$this->assertSame( RS_Rate_Override::default_reason( true ), $set['after']['shown_reason'] );

		$again = RS_Abilities::rate_override_set( array( 'name' => $name, 'rate' => 24 ) );
		$this->assertFalse( $again['changed'] );

		$list = RS_Abilities::rate_overrides();
		$this->assertCount( 1, $list['settings'] );
		$this->assertSame( $name, $list['settings'][0]['name'] );
		$this->assertStringNotContainsString( 'φόρου', $list['settings'][0]['shown_label'] . $list['settings'][0]['shown_reason'] );

		$off = RS_Abilities::rate_override_set( array( 'name' => $name, 'rate' => null ) );
		$this->assertTrue( $off['changed'] );
		$this->assertNull( $off['after'] );
		$this->assertFalse( RS_Rate_Override::has_any() );
		$this->assertFalse( get_option( RS_Rate_Override::OPT ) );
	}
}
