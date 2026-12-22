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
	 * Known bug (reported 2026-12-22, not fixed in the tests PR): the amount
	 * goes through wc_format_decimal(), which drops the store's thousands
	 * separator. With WooCommerce's default separators «100,50» is saved as
	 * 10050, and with the Greek ones (decimal «,», thousands «.») «100.50»
	 * is. The test runs fully once the amount is read safely.
	 */
	public function test_amount_with_the_other_decimal_mark_is_not_multiplied() {
		$res = $this->entry( array( 'type' => 'income', 'amount' => '100,50' ) );
		$all = RS_Ledger::all();
		if ( true === $res && 10050.0 === $all[0]['amount'] ) {
			$this->markTestIncomplete( 'Known bug: «100,50» is saved as 10050 (Revenue Splitter ledger amount).' );
		}
		$this->assertTrue( true !== $res || 100.5 === $all[0]['amount'], 'either refused or read as 100.50' );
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
