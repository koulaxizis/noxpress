<?php
/**
 * Revenue Splitter: beneficiary lists and the ledger (income, payments,
 * deductions) that the balances come from.
 */
class RS_LedgerTest extends Nox_TestCase {

	public function set_up() {
		parent::set_up();
		$this->assertTrue(
			RS_Beneficiaries::set_defaults(
				array(
					array( 'name' => 'Συγγραφέας', 'percent' => 60 ),
					array( 'name' => 'Εκδότης', 'percent' => 40 ),
				)
			)
		);
		RS_Beneficiaries::clear_names_cache();
	}

	private function entry( array $e ) {
		return RS_Ledger::add(
			$e + array(
				'date'        => '2026-06-15',
				'beneficiary' => 'Συγγραφέας',
				'note'        => 'test',
			)
		);
	}

	/* ---- beneficiary lists ---- */

	public function test_split_must_add_up_to_100() {
		$this->assertNull( RS_Beneficiaries::sanitize_list( array( array( 'name' => 'A', 'percent' => 60 ), array( 'name' => 'B', 'percent' => 30 ) ) ) );
		$this->assertNull( RS_Beneficiaries::sanitize_list( array( array( 'name' => 'A', 'percent' => 60 ), array( 'name' => 'B', 'percent' => 41 ) ) ) );
		$this->assertNotNull( RS_Beneficiaries::sanitize_list( array( array( 'name' => 'A', 'percent' => '33.33' ), array( 'name' => 'B', 'percent' => 33.33 ), array( 'name' => 'C', 'percent' => 33.34 ) ) ) );
		$this->assertNotNull( RS_Beneficiaries::sanitize_list( array( array( 'name' => 'A', 'percent' => 66.67 ), array( 'name' => 'B', 'percent' => 33.33 ) ) ) );
	}

	public function test_split_refuses_bad_rows() {
		$bad = array(
			array( array( 'name' => 'A', 'percent' => 0 ), array( 'name' => 'B', 'percent' => 100 ) ),
			array( array( 'name' => 'A', 'percent' => -10 ), array( 'name' => 'B', 'percent' => 110 ) ),
			array( array( 'name' => '', 'percent' => 100 ) ),
			array( array( 'name' => 'A|B', 'percent' => 100 ) ),
			array( array( 'name' => array( 'x' ), 'percent' => 100 ) ),
			array( array( 'name' => 'A', 'percent' => array( 100 ) ) ),
			array(),
			'not a list',
		);
		foreach ( $bad as $i => $list ) {
			$this->assertNull( RS_Beneficiaries::sanitize_list( $list ), "case $i" );
		}
	}

	/**
	 * 1.26.3: shares and VAT rates are read with either decimal mark
	 * (wc_format_decimal() turned «33,33» into 3333 and «6,5» into 65 on a
	 * store whose decimal mark is the dot).
	 */
	public function test_percent_with_either_decimal_mark() {
		$ok = array( '33,33' => 33.33, '33.33' => 33.33, '6,5' => 6.5, ' 24 % ' => 24.0, '33.333' => 33.333, '100' => 100.0, 60 => 60.0 );
		foreach ( $ok as $typed => $want ) {
			$this->assertSame( $want, RS_Beneficiaries::parse_percent( is_int( $typed ) ? $typed : (string) $typed ), "«{$typed}»" );
		}
		foreach ( array( '1.000,5', '1,2,3', 'abc', '', '5,', '1e2' ) as $typed ) {
			$this->assertNull( RS_Beneficiaries::parse_percent( $typed ), "«{$typed}» is refused" );
		}
		$this->assertNull( RS_Beneficiaries::parse_percent( true ) );
		$this->assertNull( RS_Beneficiaries::parse_percent( array( 50 ) ) );

		foreach ( array( array( '.', ',' ), array( ',', '.' ) ) as $seps ) {
			update_option( 'woocommerce_price_decimal_sep', $seps[0] );
			update_option( 'woocommerce_price_thousand_sep', $seps[1] );
			$comma = RS_Beneficiaries::sanitize_list( array( array( 'name' => 'A', 'percent' => '33,33' ), array( 'name' => 'B', 'percent' => '33,33' ), array( 'name' => 'C', 'percent' => '33,34' ) ) );
			$this->assertNotNull( $comma, "commas with decimal «{$seps[0]}»" );
			$this->assertSame( 33.33, $comma[0]['percent'] );
			$this->assertNotNull( RS_Beneficiaries::sanitize_list( array( array( 'name' => 'A', 'percent' => '66.67' ), array( 'name' => 'B', 'percent' => '33.33' ) ) ), "dots with decimal «{$seps[0]}»" );
			$this->assertNull( RS_Beneficiaries::sanitize_list( array( array( 'name' => 'A', 'percent' => '1.000,5' ) ) ) );

			$product = $this->product( 10.0 );
			$pid     = $product->get_id();
			$_POST[ RS_VAT::META_KEY ] = '6,5';
			RS_VAT::save_field( $product );
			$this->assertSame( '6.5', get_post_meta( $pid, RS_VAT::META_KEY, true ), "VAT «6,5» with decimal «{$seps[0]}»" );
			$this->assertSame( 6.5, RS_VAT::get_rate( $pid ) );
			foreach ( array( '65,5,1', '101', 'abc' ) as $bad ) {
				$_POST[ RS_VAT::META_KEY ] = $bad;
				RS_VAT::save_field( $product );
				$this->assertSame( '6.5', get_post_meta( $pid, RS_VAT::META_KEY, true ), "VAT «{$bad}» leaves the rate as it was" );
			}
			unset( $_POST[ RS_VAT::META_KEY ] );
		}
	}

	public function test_greek_names_survive_a_product_split() {
		$pid   = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$split = array(
			array( 'name' => 'Μαρία "Μ." Παπά', 'percent' => 70 ),
			array( 'name' => 'Γλαρόλυκοι', 'percent' => 30 ),
		);
		$this->assertSame( $split, array_map( static function ( $r ) { return array( 'name' => $r['name'], 'percent' => (int) $r['percent'] ); }, RS_Beneficiaries::set_override( $pid, $split ) ) );
		$this->assertSame( 'Μαρία "Μ." Παπά', RS_Beneficiaries::get_map( $pid )[0]['name'] );
		$this->assertTrue( RS_Beneficiaries::has_override( $pid ) );
		$this->assertSame( array(), RS_Beneficiaries::set_override( $pid, array() ) );
		$this->assertSame( 'Συγγραφέας', RS_Beneficiaries::get_map( $pid )[0]['name'], 'back to the default split' );
	}

	public function test_old_broken_unicode_names_are_repaired() {
		$pid = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $pid, RS_Beneficiaries::META_KEY, wp_slash( '[{"name":"u0393u03bbu03b1u03c1u03ccu03bbu03c5u03bau03bfu03b9","percent":100}]' ) );
		$this->assertSame( 'Γλαρόλυκοι', RS_Beneficiaries::get_map( $pid )[0]['name'] );
	}

	/* ---- ledger ---- */

	public function test_entries_are_validated() {
		$this->assertIsString( $this->entry( array( 'type' => 'payment', 'amount' => 0 ) ) );
		$this->assertIsString( $this->entry( array( 'type' => 'payment', 'amount' => -5 ) ), 'a payment is always positive' );
		$this->assertIsString( $this->entry( array( 'type' => 'expense', 'amount' => -5 ) ), 'a deduction is always positive' );
		$this->assertIsString( $this->entry( array( 'type' => 'income', 'amount' => 0 ) ) );
		$this->assertIsString( $this->entry( array( 'type' => 'income', 'amount' => 10, 'note' => ' ' ) ), 'a note is required' );
		$this->assertIsString( $this->entry( array( 'type' => 'income', 'amount' => 10, 'beneficiary' => 'Άγνωστος' ) ) );
		$this->assertIsString( $this->entry( array( 'type' => 'income', 'amount' => 10, 'date' => '2026-02-30' ) ) );
		$this->assertIsString( $this->entry( array( 'type' => 'gift', 'amount' => 10 ) ) );
		$this->assertIsString( $this->entry( array( 'type' => 'income', 'amount' => 'abc' ) ) );
		$this->assertIsString( $this->entry( array( 'type' => 'income', 'amount' => 10, 'channel' => 'Not a channel' ) ) );
		$this->assertSame( array(), RS_Ledger::all() );
		$this->assertTrue( $this->entry( array( 'type' => 'income', 'amount' => -12.5 ) ), 'a negative income is a correction' );
	}

	public function test_balance_is_income_minus_deductions_minus_payments() {
		$this->assertTrue( $this->entry( array( 'type' => 'income', 'amount' => '100.50' ) ) );
		$this->assertTrue( $this->entry( array( 'type' => 'expense', 'amount' => 20.25 ) ) );
		$this->assertTrue( $this->entry( array( 'type' => 'payment', 'amount' => 30 ) ) );
		$this->assertTrue( $this->entry( array( 'type' => 'income', 'amount' => 999, 'beneficiary' => 'Εκδότης' ) ) );
		$this->assertTrue( $this->entry( array( 'type' => 'payment', 'amount' => 5, 'date' => '2026-07-01' ) ) );

		$this->assertEqualsWithDelta( 50.25, RS_Ledger::net( 'Συγγραφέας', '2026-06-01', '2026-06-30' ), 0.001 );
		$this->assertEqualsWithDelta( 45.25, RS_Ledger::net( 'Συγγραφέας', '2026-01-01', '2026-12-31' ), 0.001 );
		$this->assertEqualsWithDelta( 999.0, RS_Ledger::net( 'Εκδότης', '2026-01-01', '2026-12-31' ), 0.001 );
		// Callers that only know income and payment still get the right balance.
		$this->assertEqualsWithDelta( 80.25, RS_Ledger::sum( 'Συγγραφέας', '2026-06-01', '2026-06-30', 'income' ), 0.001 );
		$this->assertEqualsWithDelta( 100.5, RS_Ledger::sum( 'Συγγραφέας', '2026-06-01', '2026-06-30', 'income', true ), 0.001 );
		$this->assertEqualsWithDelta( 30.0, RS_Ledger::sum( 'Συγγραφέας', '2026-06-01', '2026-06-30', 'payment' ), 0.001 );
		$this->assertEqualsWithDelta(
			RS_Ledger::net( 'Συγγραφέας', '2026-06-01', '2026-06-30' ),
			RS_Ledger::sum( 'Συγγραφέας', '2026-06-01', '2026-06-30', 'income' ) - RS_Ledger::sum( 'Συγγραφέας', '2026-06-01', '2026-06-30', 'payment' ),
			0.001
		);
	}

	/**
	 * 1.26.2: the amount is read with either decimal mark, whatever the
	 * store's separators (it went through wc_format_decimal() before, which
	 * dropped the mark the store does not use: «100,50» became 10050 with
	 * WooCommerce's default separators and «1.500» became 1.50 with the
	 * Greek ones). A single mark followed by exactly three digits is
	 * ambiguous and refused.
	 */
	public function test_amount_with_the_other_decimal_mark_is_not_multiplied() {
		$cases = array(
			'100,50'   => 100.5,
			'100.50'   => 100.5,
			'1.234,50' => 1234.5,
			'1,234.50' => 1234.5,
			'1.234.567' => 1234567.0,
			'-12,5'    => -12.5,
			'0,125'    => 0.13,
		);
		foreach ( array( array( '.', ',' ), array( ',', '.' ) ) as $seps ) {
			update_option( 'woocommerce_price_decimal_sep', $seps[0] );
			update_option( 'woocommerce_price_thousand_sep', $seps[1] );
			foreach ( $cases as $typed => $want ) {
				RS_Ledger::wipe();
				$this->assertTrue( $this->entry( array( 'type' => 'income', 'amount' => $typed ) ), "«{$typed}» with decimal «{$seps[0]}»" );
				$this->assertSame( $want, RS_Ledger::all()[0]['amount'], "«{$typed}» with decimal «{$seps[0]}»" );
			}
			foreach ( array( '1.234', '1,500', '10.005' ) as $typed ) {
				RS_Ledger::wipe();
				$res = $this->entry( array( 'type' => 'income', 'amount' => $typed ) );
				$this->assertIsString( $res, "«{$typed}» is ambiguous" );
				$this->assertStringContainsString( $typed, $res, 'the message repeats what was typed' );
				$this->assertSame( array(), RS_Ledger::all() );
			}
		}
		foreach ( array( '1.2.3', '1,23.4', '12,', 'abc', '1e5' ) as $typed ) {
			$this->assertIsString( $this->entry( array( 'type' => 'income', 'amount' => $typed ) ), "«{$typed}» is refused" );
		}
	}

	public function test_period_bounds_are_inclusive() {
		$this->entry( array( 'type' => 'income', 'amount' => 1, 'date' => '2026-06-01' ) );
		$this->entry( array( 'type' => 'income', 'amount' => 2, 'date' => '2026-06-30' ) );
		$this->entry( array( 'type' => 'income', 'amount' => 4, 'date' => '2026-07-01' ) );
		$this->assertEqualsWithDelta( 3.0, RS_Ledger::net( 'Συγγραφέας', '2026-06-01', '2026-06-30' ), 0.001 );
	}

	public function test_signed_amounts() {
		$this->assertSame( 10.0, RS_Ledger::signed( array( 'type' => 'income', 'amount' => 10 ) ) );
		$this->assertSame( -10.0, RS_Ledger::signed( array( 'type' => 'payment', 'amount' => 10 ) ) );
		$this->assertSame( -10.0, RS_Ledger::signed( array( 'type' => 'expense', 'amount' => 10 ) ) );
	}

	public function test_deduction_never_has_a_channel_and_amounts_are_rounded_to_cents() {
		update_option( RS_Admin_UI::OPT_CHANNELS, wp_json_encode( array( 'Έκθεση' ) ) );
		$this->assertTrue( $this->entry( array( 'type' => 'expense', 'amount' => 10.005, 'channel' => 'Έκθεση' ) ) );
		$this->assertTrue( $this->entry( array( 'type' => 'income', 'amount' => 3.333, 'channel' => 'Έκθεση' ) ) );
		$all = RS_Ledger::all();
		$by  = array_column( $all, null, 'type' );
		$this->assertSame( '', $by['expense']['channel'] );
		$this->assertSame( 'Έκθεση', $by['income']['channel'] );
		$this->assertSame( 3.33, $by['income']['amount'] );
		$this->assertSame( 10.01, $by['expense']['amount'] );
	}

	public function test_ids_are_unique_and_delete_removes_only_one() {
		$this->entry( array( 'type' => 'income', 'amount' => 1 ) );
		$this->entry( array( 'type' => 'income', 'amount' => 2 ) );
		$this->entry( array( 'type' => 'income', 'amount' => 4 ) );
		$ids = wp_list_pluck( RS_Ledger::all(), 'id' );
		$this->assertCount( 3, array_unique( $ids ) );
		$this->assertTrue( RS_Ledger::delete( (int) $ids[1] ) );
		$this->assertFalse( RS_Ledger::delete( (int) $ids[1] ) );
		$this->assertCount( 2, RS_Ledger::all() );
	}
}
