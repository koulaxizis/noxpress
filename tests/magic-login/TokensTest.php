<?php
/**
 * Magic Login: one-time tokens, who may log in by link, rate limits.
 */
class MGL_TokensTest extends Nox_TestCase {

	/** @var WP_User */
	private $customer;

	public function set_up() {
		parent::set_up();
		MGL_Settings::save( array( 'mode' => 'live', 'ttl' => 15 ) );
		$this->customer = self::factory()->user->create_and_get(
			array(
				'role'       => 'customer',
				'user_email' => 'reader@example.org',
				'user_login' => 'reader',
			)
		);
		$_SERVER['REMOTE_ADDR'] = '203.0.113.20';
	}

	public function tear_down() {
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		parent::tear_down();
	}

	private function uid(): int {
		return (int) $this->customer->ID;
	}

	public function test_token_is_long_random_and_only_its_hmac_is_stored() {
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43}$/', $token );
		$raw = (string) get_user_meta( $this->uid(), MGL_Tokens::META, true );
		$this->assertStringNotContainsString( $token, $raw );
		$this->assertNotSame( $token, MGL_Tokens::issue( $this->customer, '', 'el' ) );
	}

	public function test_link_round_trips_through_parse() {
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		$link  = MGL_Tokens::link( $this->uid(), $token );
		parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $q );
		$this->assertSame( array( $this->uid(), $token ), MGL_Tokens::parse( $q['mgl'] ) );
	}

	public function test_parse_refuses_wrong_shapes() {
		$t = str_repeat( 'a', 43 );
		foreach ( array( '', "0-$t", "-1-$t", "12-$t" . 'b', "12-" . str_repeat( 'a', 42 ), "12_$t", "12-$t/", "x-$t" ) as $bad ) {
			$this->assertNull( MGL_Tokens::parse( $bad ), $bad );
		}
	}

	public function test_token_works_exactly_once() {
		$token = MGL_Tokens::issue( $this->customer, 'https://example.org/my-account/', 'en' );
		$entry = MGL_Tokens::consume( $this->uid(), $token );
		$this->assertIsArray( $entry );
		$this->assertSame( 'https://example.org/my-account/', $entry['r'] );
		$this->assertSame( 'en', $entry['l'] );
		$this->assertArrayNotHasKey( 'raw', $entry );
		$this->assertNull( MGL_Tokens::consume( $this->uid(), $token ), 'second click' );
	}

	public function test_a_new_token_replaces_the_old_one() {
		$old = MGL_Tokens::issue( $this->customer, '', 'el' );
		$new = MGL_Tokens::issue( $this->customer, '', 'el' );
		$this->assertNull( MGL_Tokens::check( $this->uid(), $old ) );
		$this->assertIsArray( MGL_Tokens::check( $this->uid(), $new ) );
	}

	public function test_token_of_one_user_does_not_open_another() {
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		$other = self::factory()->user->create( array( 'role' => 'customer' ) );
		MGL_Tokens::issue( get_userdata( $other ), '', 'el' );
		$this->assertNull( MGL_Tokens::consume( $other, $token ) );
		$this->assertIsArray( MGL_Tokens::check( $this->uid(), $token ), 'still valid for its owner' );
	}

	public function test_expired_token_is_refused() {
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		$entry = json_decode( (string) get_user_meta( $this->uid(), MGL_Tokens::META, true ), true );
		$entry['x'] = time() - 1;
		update_user_meta( $this->uid(), MGL_Tokens::META, wp_slash( wp_json_encode( $entry ) ) );
		$this->assertNull( MGL_Tokens::consume( $this->uid(), $token ) );
	}

	public function test_password_change_forgets_the_token() {
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		wp_set_password( 'a-new-password-456', $this->uid() );
		$this->assertNull( MGL_Tokens::check( $this->uid(), $token ) );
	}

	public function test_email_change_forgets_the_token() {
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		wp_update_user( array( 'ID' => $this->uid(), 'user_email' => 'new-address@example.org' ) );
		$this->assertNull( MGL_Tokens::check( $this->uid(), $token ) );
	}

	public function test_staff_never_log_in_by_link() {
		foreach ( array( 'administrator', 'shop_manager', 'editor', 'author', 'contributor' ) as $role ) {
			$staff = self::factory()->user->create_and_get( array( 'role' => $role ) );
			$this->assertFalse( MGL_Tokens::allowed( $staff ), $role );
			$token = MGL_Tokens::issue( $staff, '', 'el' );
			$this->assertNull( MGL_Tokens::consume( (int) $staff->ID, $token ), "$role token" );
		}
		$this->assertTrue( MGL_Tokens::allowed( $this->customer ) );
	}

	public function test_filter_cannot_let_staff_in() {
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		add_filter( 'mgl_user_allowed', '__return_true' );
		$this->assertFalse( MGL_Tokens::allowed( $admin ) );
		remove_filter( 'mgl_user_allowed', '__return_true' );
	}

	public function test_a_customer_promoted_to_staff_loses_the_link() {
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		$this->customer->set_role( 'shop_manager' );
		$this->assertNull( MGL_Tokens::consume( $this->uid(), $token ) );
	}

	public function test_test_mode_lets_only_testers_in() {
		MGL_Settings::save( array( 'mode' => 'test', 'testers' => 'tester@example.org' ) );
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		$this->assertNull( MGL_Tokens::check( $this->uid(), $token ) );
		$tester = self::factory()->user->create_and_get( array( 'role' => 'customer', 'user_email' => 'Tester@Example.org' ) );
		$token  = MGL_Tokens::issue( $tester, '', 'el' );
		$this->assertIsArray( MGL_Tokens::check( (int) $tester->ID, $token ) );
	}

	public function test_rate_limit_per_account_counts_email_and_username_together() {
		MGL_Settings::save( array( 'mode' => 'live', 'per_acct' => 3, 'per_ip' => 200 ) );
		$this->assertFalse( MGL_Tokens::over_limit( 'reader@example.org' ) );
		$this->assertFalse( MGL_Tokens::over_limit( 'reader' ) );
		$this->assertFalse( MGL_Tokens::over_limit( 'READER@example.org' ) );
		$this->assertTrue( MGL_Tokens::over_limit( 'reader' ) );
		$this->assertFalse( MGL_Tokens::over_limit( 'someone@example.org' ), 'another account has its own limit' );
	}

	public function test_rate_limit_per_ip_also_counts_unknown_accounts() {
		MGL_Settings::save( array( 'mode' => 'live', 'per_acct' => 10, 'per_ip' => 5 ) );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertFalse( MGL_Tokens::over_limit( "nobody$i@example.org" ) );
		}
		$this->assertTrue( MGL_Tokens::over_limit( 'reader@example.org' ) );
		$_SERVER['REMOTE_ADDR'] = '198.51.100.30';
		$this->assertFalse( MGL_Tokens::over_limit( 'reader@example.org' ), 'another address' );
	}

	public function test_account_limit_answers_like_any_other_request() {
		MGL_Settings::save( array( 'mode' => 'live', 'per_acct' => 2, 'per_ip' => 200 ) );
		$this->assertSame( array( '', false ), MGL_Tokens::limit( 'reader' ) );
		$this->assertSame( array( '', false ), MGL_Tokens::limit( 'reader@example.org' ) );
		$this->assertSame( array( 'acct', true ), MGL_Tokens::limit( 'reader' ), 'the first refusal is the one that is logged' );
		$this->assertSame( array( 'acct', false ), MGL_Tokens::limit( 'reader' ) );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame( array( '', false ), MGL_Tokens::limit( 'nobody' ), 'an unknown name has no account limit' );
		}
	}

	public function test_ip_limit_is_logged_once_per_window() {
		MGL_Settings::save( array( 'mode' => 'live', 'per_acct' => 10, 'per_ip' => 5 ) );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame( array( '', false ), MGL_Tokens::limit( "a$i" ) );
		}
		$this->assertSame( array( 'ip', true ), MGL_Tokens::limit( 'b' ) );
		$this->assertSame( array( 'ip', false ), MGL_Tokens::limit( 'c' ) );
	}

	public function test_ipv6_counts_by_its_64_network() {
		MGL_Settings::save( array( 'mode' => 'live', 'per_acct' => 10, 'per_ip' => 5 ) );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::5';
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertFalse( MGL_Tokens::over_limit( "a$i" ) );
		}
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::9';
		$this->assertTrue( MGL_Tokens::over_limit( 'b' ), 'same /64' );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::5';
		$this->assertFalse( MGL_Tokens::over_limit( 'c' ), 'another /64' );
	}

	public function test_password_reset_action_cancels_a_pending_link() {
		$token = MGL_Tokens::issue( $this->customer, '', 'el' );
		do_action( 'password_reset', $this->customer, 'new-pass' );
		$this->assertNull( MGL_Tokens::check( $this->uid(), $token ) );
	}

	public function test_forwarded_headers_do_not_change_the_address() {
		$_SERVER['HTTP_X_FORWARDED_FOR']  = '192.0.2.1';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '192.0.2.2';
		$this->assertSame( '203.0.113.20', MGL_Tokens::client_ip(), 'CF-Connecting-IP counts only from Cloudflare' );
		$_SERVER['REMOTE_ADDR'] = '173.245.48.10';
		$this->assertSame( '192.0.2.2', MGL_Tokens::client_ip() );
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
	}

	public function test_masked_email_hides_the_mailbox() {
		$masked = MGL_Tokens::mask_email( 'reader@example.org' );
		$this->assertStringNotContainsString( 'reader', $masked );
		$this->assertStringContainsString( '@', $masked );
	}
}
