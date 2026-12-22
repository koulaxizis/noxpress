<?php
/**
 * Login Guard: failed-login counting, lockouts per IP and per account,
 * escalation, trusted addresses, test mode and unlock.
 */
class LGD_LockoutTest extends Nox_TestCase {

	const IP = '203.0.113.7';

	public function set_up() {
		parent::set_up();
		$_SERVER['REMOTE_ADDR'] = self::IP;
		unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
		$this->settings( array() );
	}

	public function tear_down() {
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		parent::tear_down();
	}

	private function settings( array $s ): void {
		LGD_Settings::save(
			$s + array(
				'mode'         => 'live',
				'ip_fails'     => 3,
				'ip_window'    => 15,
				'ip_lock'      => 15,
				'esc_count'    => 3,
				'esc_hours'    => 24,
				'acct_fails'   => 5,
				'acct_window'  => 60,
				'acct_lock'    => 30,
				'notify_surge' => false,
			)
		);
	}

	private function failed_login( string $ident, int $times = 1 ): void {
		for ( $i = 0; $i < $times; $i++ ) {
			LGD_Guard::count( $ident );
		}
	}

	public function test_ip_is_locked_after_the_limit() {
		$key = LGD_Store::key_ip( self::IP );
		$this->failed_login( 'nobody', 2 );
		$this->assertSame( 0, LGD_Store::locked( $key ), 'two failures: not yet' );
		$this->failed_login( 'nobody' );
		$left = LGD_Store::locked( $key );
		$this->assertGreaterThan( 14 * 60, $left );
		$this->assertLessThanOrEqual( 15 * 60, $left );
		$err = LGD_Guard::lock_error( self::IP, 'nobody' );
		$this->assertWPError( $err );
		$this->assertSame( 'lgd_locked', $err->get_error_code() );
	}

	public function test_a_locked_ip_cannot_log_in_with_the_right_password() {
		// The plugin adds its login hooks at load time only when it is not
		// off; the test site loads with it off.
		LGD_Guard::init();
		$uid = self::factory()->user->create( array( 'user_login' => 'reader', 'user_pass' => 'right-password-123' ) );
		$this->failed_login( 'someone-else', 3 );
		$res = wp_authenticate( 'reader', 'right-password-123' );
		$this->assertWPError( $res );
		$this->assertSame( 'lgd_locked', $res->get_error_code() );
		$this->assertGreaterThan( 0, $uid );
	}

	public function test_other_addresses_are_not_locked() {
		$this->failed_login( 'nobody', 3 );
		$this->assertSame( 0, LGD_Store::locked( LGD_Store::key_ip( '198.51.100.9' ) ) );
		$this->assertNull( LGD_Guard::lock_error( '198.51.100.9', 'other' ) );
	}

	public function test_ipv6_is_counted_per_64() {
		$this->assertSame( LGD_Store::key_ip( '2001:db8:1:2::5' ), LGD_Store::key_ip( '2001:db8:1:2:ffff::9' ) );
		$this->assertNotSame( LGD_Store::key_ip( '2001:db8:1:2::5' ), LGD_Store::key_ip( '2001:db8:1:3::5' ) );
		$this->assertSame( '2001:db8:1::x', LGD_Store::trunc( '2001:db8:1:2::5' ) );
		$this->assertSame( '203.0.113.x', LGD_Store::trunc( self::IP ) );
	}

	public function test_lockouts_escalate() {
		$key = LGD_Store::key_ip( self::IP );
		for ( $round = 1; $round <= 2; $round++ ) {
			$this->failed_login( 'nobody', 3 );
			$this->assertLessThanOrEqual( 15 * 60, LGD_Store::locked( $key ), "round $round is short" );
			LGD_Store::unlock( $key, 'admin' );
		}
		$this->failed_login( 'nobody', 3 );
		$this->assertGreaterThan( 23 * HOUR_IN_SECONDS, LGD_Store::locked( $key ), 'the third lockout in a day is long' );
	}

	public function test_account_is_locked_from_many_addresses() {
		$uid = self::factory()->user->create( array( 'user_login' => 'victim', 'user_email' => 'victim@example.org' ) );
		$ips = array( '198.51.100.1', '198.51.100.2', '198.51.100.3', '198.51.100.4', '198.51.100.5' );
		foreach ( $ips as $i => $ip ) {
			$_SERVER['REMOTE_ADDR'] = $ip;
			// Username and e-mail count on the same account.
			$this->failed_login( 0 === $i % 2 ? 'Victim' : 'victim@example.org' );
		}
		$kac = LGD_Store::key_user( $uid );
		$this->assertGreaterThan( 29 * 60, LGD_Store::locked( $kac ) );
		$err = LGD_Guard::lock_error( '192.0.2.200', 'victim' );
		$this->assertWPError( $err );
		$this->assertSame( 'lgd_locked_acct', $err->get_error_code() );
		$this->assertSame( 0, LGD_Store::locked( LGD_Store::key_ip( '198.51.100.1' ) ), 'no single address reached its own limit' );
	}

	public function test_unknown_names_are_locked_without_telling() {
		$this->settings( array( 'ip_fails' => 50 ) );
		$this->failed_login( 'ghost', 5 );
		$this->assertGreaterThan( 0, LGD_Store::locked( LGD_Store::key_ident( 'ghost' ) ) );
		$this->assertSame( 'lgd_locked_acct', LGD_Guard::lock_error( '192.0.2.1', 'GHOST' )->get_error_code() );
	}

	public function test_trusted_address_is_not_locked_per_ip_but_still_counts_for_the_account() {
		$this->settings( array( 'allow' => array( '203.0.113.0/24' ) ) );
		$this->assertTrue( LGD_Store::trusted( self::IP ) );
		$this->failed_login( 'admin-name', 5 );
		$this->assertSame( 0, LGD_Store::locked( LGD_Store::key_ip( self::IP ) ) );
		$this->assertGreaterThan( 0, LGD_Store::locked( LGD_Store::key_ident( 'admin-name' ) ) );
	}

	public function test_test_mode_counts_but_never_locks() {
		$this->settings( array( 'mode' => 'test' ) );
		$this->failed_login( 'nobody', 10 );
		$this->assertSame( 0, LGD_Store::locked( LGD_Store::key_ip( self::IP ) ) );
		$this->assertSame( array(), LGD_Store::locks() );
		$events = wp_list_pluck( LGD_Store::rows( 50 ), 'ev' );
		$this->assertContains( 'test_ip', $events );
	}

	public function test_off_mode_never_blocks_a_login() {
		$this->failed_login( 'nobody', 3 );
		$this->settings( array( 'mode' => 'off' ) );
		$this->assertInstanceOf( WP_User::class, LGD_Guard::gate( new WP_User( 1 ), 'admin', 'x' ) );
	}

	public function test_unlock_ends_the_lockout_and_the_counter() {
		$key = LGD_Store::key_ip( self::IP );
		$this->failed_login( 'nobody', 3 );
		$this->assertArrayHasKey( $key, LGD_Store::locks() );
		$this->assertTrue( LGD_Store::unlock( $key, 'admin' ) );
		$this->assertSame( 0, LGD_Store::locked( $key ) );
		$this->assertArrayNotHasKey( $key, LGD_Store::locks() );
		$this->assertFalse( LGD_Store::unlock( $key, 'admin' ), 'nothing left to unlock' );
		$this->failed_login( 'nobody', 2 );
		$this->assertSame( 0, LGD_Store::locked( $key ), 'the counter started again' );
	}

	public function test_lock_index_never_holds_a_full_address() {
		$this->failed_login( 'nobody', 3 );
		$flat = wp_json_encode( get_option( LGD_Store::LOCKS ) );
		$this->assertStringNotContainsString( self::IP, $flat );
		$this->assertStringContainsString( '203.0.113.x', $flat );
	}

	public function test_window_counter_does_not_slide() {
		set_transient( 'lgd_test_w', array( 4, time() - 100 ), 60 );
		$this->assertSame( 1, LGD_Store::bump( 'lgd_test_w', 60 ), 'an old window starts again' );
		$this->assertSame( 2, LGD_Store::bump( 'lgd_test_w', 60 ) );
		$this->assertSame( 2, LGD_Store::peek( 'lgd_test_w', 60 ) );
	}
}
