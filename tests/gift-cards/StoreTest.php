<?php
/**
 * Gift Cards: codes, balances and the append-only ledger.
 *
 * GFC_Store runs its own transactions (START TRANSACTION / COMMIT), which
 * would end the test case's transaction. So this class ends that one
 * first and empties the plugin's tables itself after every test; it
 * creates no posts, users or orders that would stay behind.
 */
class GFC_StoreTest extends Nox_TestCase {

	public function set_up() {
		parent::set_up();
		global $wpdb;
		$wpdb->query( 'COMMIT' );
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . GFC_Schema::ledger() );
		$wpdb->query( 'DELETE FROM ' . GFC_Schema::cards() );
		$wpdb->query( 'COMMIT' );
		parent::tear_down();
	}

	/** An active card with a balance in cents. */
	private function card( int $cents, array $data = array() ): int {
		$res = GFC_Store::create(
			$data + array(
				'issue_key' => 'test:' . wp_generate_password( 12, false ),
				'status'    => 'active',
				'source'    => 'admin',
			),
			$cents,
			'test'
		);
		$this->assertIsArray( $res );
		$this->assertTrue( $res['created'] );
		return $res['id'];
	}

	private function balance( int $id ): int {
		return GFC_Store::get( $id )['balance'];
	}

	private function assertInvariant( int $id ): void {
		$this->assertTrue( GFC_Store::invariant_holds( $id, $this->balance( $id ) ), "card $id: balance = sum of the ledger" );
	}

	/* ---- codes ---- */

	public function test_codes_are_16_unambiguous_characters() {
		for ( $i = 0; $i < 50; $i++ ) {
			$c = GFC_Codes::generate();
			$this->assertSame( 16, strlen( $c ) );
			$this->assertSame( 16, strspn( $c, GFC_Codes::ALPHABET ) );
			$this->assertSame( $c, GFC_Codes::normalize( $c ) );
		}
		$this->assertStringNotContainsString( 'O', GFC_Codes::ALPHABET );
		$this->assertStringNotContainsString( 'I', GFC_Codes::ALPHABET );
		$this->assertStringNotContainsString( 'L', GFC_Codes::ALPHABET );
	}

	public function test_typed_codes_are_normalised() {
		$this->assertSame( '0123456789ABCDEF', GFC_Codes::normalize( ' o123-4567 89ab.cdef ' ) );
		$this->assertSame( '1111222233334444', GFC_Codes::normalize( 'IiLl-2222-3333-4444' ) );
		$this->assertSame( '', GFC_Codes::normalize( '0123456789ABCDE' ), 'too short' );
		$this->assertSame( '', GFC_Codes::normalize( '0123456789ABCDEU' ), 'U is not in the alphabet' );
		$this->assertSame( '', GFC_Codes::normalize( str_repeat( 'A', 65 ) ) );
	}

	public function test_only_the_hmac_of_a_code_is_stored_and_it_finds_the_card() {
		$id   = $this->card( 1000, array( 'status' => 'pending' ) );
		$code = GFC_Store::deliver_code( $id );
		$this->assertIsString( $code );
		$card = GFC_Store::get( $id );
		$this->assertSame( 'active', $card['status'] );
		$this->assertSame( GFC_Codes::hmac( $code ), $card['code_hmac'] );
		$this->assertStringNotContainsString( $code, wp_json_encode( $card ) );
		$this->assertSame( $id, GFC_Store::find_by_code( strtolower( GFC_Codes::format( $code ) ) )['id'] );
		$this->assertNull( GFC_Store::deliver_code( $id ), 'a code is made only once' );
	}

	/* ---- issue ---- */

	public function test_issue_is_idempotent() {
		$data = array(
			'issue_key' => 'order:77:item:5:1',
			'status'    => 'active',
		);
		$a = GFC_Store::create( $data, 2500 );
		$b = GFC_Store::create( $data, 9900 );
		$this->assertTrue( $a['created'] );
		$this->assertFalse( $b['created'] );
		$this->assertSame( $a['id'], $b['id'] );
		$this->assertSame( 2500, $this->balance( $a['id'] ) );
		$this->assertCount( 1, GFC_Store::ledger( $a['id'] ) );
	}

	public function test_no_card_without_value() {
		$this->assertNull( GFC_Store::create( array( 'issue_key' => 'x' ), 0 ) );
		$this->assertNull( GFC_Store::create( array( 'issue_key' => 'y' ), -100 ) );
		$this->assertNull( GFC_Store::create( array(), 100 ) );
	}

	/* ---- movements ---- */

	public function test_order_amount_writes_only_the_difference() {
		$id = $this->card( 5000 );
		$this->assertTrue( GFC_Store::set_order_amount( $id, 101, 3000 )['ok'] );
		$this->assertSame( 2000, $this->balance( $id ) );
		// The same checkout again: nothing more is taken.
		$res = GFC_Store::set_order_amount( $id, 101, 3000 );
		$this->assertTrue( $res['ok'] );
		$this->assertSame( 2000, $this->balance( $id ) );
		// The order total went down: the difference goes back.
		$this->assertTrue( GFC_Store::set_order_amount( $id, 101, 1200 )['ok'] );
		$this->assertSame( 3800, $this->balance( $id ) );
		$this->assertSame( 1200, GFC_Store::order_net( $id, 101 ) );
		// Cancelled: all of it back.
		$this->assertTrue( GFC_Store::set_order_amount( $id, 101, 0 )['ok'] );
		$this->assertSame( 5000, $this->balance( $id ) );
		$this->assertSame( 0, GFC_Store::order_net( $id, 101 ) );
		$this->assertInvariant( $id );
	}

	public function test_a_card_never_goes_below_zero() {
		$id  = $this->card( 1000 );
		$res = GFC_Store::set_order_amount( $id, 202, 1500 );
		$this->assertFalse( $res['ok'] );
		$this->assertSame( 'balance', $res['error'] );
		$this->assertSame( 1000, $this->balance( $id ) );
		$this->assertSame( 0, GFC_Store::order_net( $id, 202 ) );
		$this->assertTrue( GFC_Store::set_order_amount( $id, 202, 1000 )['ok'] );
		$this->assertSame( 0, $this->balance( $id ) );
		$this->assertFalse( GFC_Store::set_order_amount( $id, 203, 1 )['ok'], 'an empty card pays nothing' );
		$this->assertInvariant( $id );
	}

	public function test_two_orders_share_one_balance() {
		$id = $this->card( 5000 );
		$this->assertTrue( GFC_Store::set_order_amount( $id, 301, 3000 )['ok'] );
		$this->assertFalse( GFC_Store::set_order_amount( $id, 302, 3000 )['ok'] );
		$this->assertTrue( GFC_Store::set_order_amount( $id, 302, 2000 )['ok'] );
		$this->assertSame( 0, $this->balance( $id ) );
		$this->assertInvariant( $id );
	}

	public function test_inactive_or_expired_or_foreign_currency_cards_cannot_pay() {
		foreach ( array( 'pending', 'review', 'disabled', 'void', 'expired' ) as $status ) {
			$id  = $this->card( 1000, array( 'status' => $status ) );
			$res = GFC_Store::set_order_amount( $id, 401, 500 );
			$this->assertFalse( $res['ok'], $status );
			$this->assertSame( 'unusable', $res['error'], $status );
			$this->assertSame( 1000, $this->balance( $id ), $status );
		}
		$old = $this->card( 1000, array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		$this->assertFalse( GFC_Store::usable( GFC_Store::get( $old ) ) );
		$this->assertFalse( GFC_Store::set_order_amount( $old, 402, 500 )['ok'] );
		$other = 'EUR' === get_woocommerce_currency() ? 'USD' : 'EUR';
		$fx    = $this->card( 1000, array( 'currency' => $other ) );
		$this->assertFalse( GFC_Store::usable( GFC_Store::get( $fx ) ) );
		$this->assertTrue( GFC_Store::usable( GFC_Store::get( $this->card( 1 ) ) ) );
	}

	public function test_money_goes_back_even_to_a_disabled_card() {
		$id = $this->card( 1000 );
		$this->assertTrue( GFC_Store::set_order_amount( $id, 501, 600 )['ok'] );
		$this->assertTrue( GFC_Store::set_status( $id, 'disabled', 'test' ) );
		$this->assertTrue( GFC_Store::set_order_amount( $id, 501, 0 )['ok'], 'a restore needs no active card' );
		$this->assertSame( 1000, $this->balance( $id ) );
	}

	public function test_refund_to_card_is_capped_by_what_the_order_took_and_runs_once() {
		$id = $this->card( 5000 );
		$this->assertTrue( GFC_Store::set_order_amount( $id, 601, 2000 )['ok'] );
		$ctx = array(
			'order_id'  => 601,
			'cap_order' => true,
			'uniq'      => 'rf:token1',
		);
		$over = GFC_Store::move( $id, 2500, 'refund', array( 'uniq' => 'rf:token0' ) + $ctx );
		$this->assertFalse( $over['ok'] );
		$this->assertSame( 'over', $over['error'] );
		$this->assertTrue( GFC_Store::move( $id, 800, 'refund', $ctx )['ok'] );
		$again = GFC_Store::move( $id, 800, 'refund', $ctx );
		$this->assertTrue( $again['ok'] );
		$this->assertSame( 'duplicate', $again['error'], 'a double submit writes nothing' );
		$this->assertSame( 3800, $this->balance( $id ) );
		$this->assertSame( 1200, GFC_Store::order_net( $id, 601 ) );
		$this->assertSame( 800, GFC_Store::order_refunded( $id, 601 ) );
		$this->assertInvariant( $id );
	}

	public function test_a_broken_invariant_locks_the_card() {
		global $wpdb;
		$id = $this->card( 1000 );
		// Someone changed the balance outside the ledger.
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . GFC_Schema::cards() . ' SET balance = 9000 WHERE id = %d', $id ) );
		$wpdb->query( 'COMMIT' );
		$this->assertSame( array( array( 'id' => $id, 'balance' => 9000, 'ledger' => 1000 ) ), GFC_Store::broken() );
		$res = GFC_Store::set_order_amount( $id, 701, 500 );
		$this->assertFalse( $res['ok'] );
		$this->assertSame( 'invariant', $res['error'] );
		$card = GFC_Store::get( $id );
		$this->assertSame( 'locked', $card['status'] );
		$this->assertSame( 9000, $card['balance'], 'the movement was rolled back' );
		$this->assertSame( 0, GFC_Store::order_net( $id, 701 ) );
		$this->assertSame( 'locked', GFC_Store::move( $id, 100, 'adjust' )['error'], 'a locked card takes no movement' );
	}

	public function test_ledger_is_append_only() {
		$id = $this->card( 3000 );
		GFC_Store::set_order_amount( $id, 801, 1000 );
		GFC_Store::set_order_amount( $id, 801, 400 );
		$rows = array_reverse( GFC_Store::ledger( $id ) );
		$this->assertSame( array( 'issue', 'redeem', 'restore' ), wp_list_pluck( $rows, 'type' ) );
		$this->assertSame( array( '3000', '-1000', '600' ), array_map( 'strval', wp_list_pluck( $rows, 'delta' ) ) );
		$this->assertSame( array( '3000', '2000', '2600' ), array_map( 'strval', wp_list_pluck( $rows, 'balance_after' ) ) );
	}
}
