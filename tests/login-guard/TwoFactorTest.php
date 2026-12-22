<?php
/**
 * Login Guard: the second step (app codes and recovery codes).
 */
class LGD_TwoFactorTest extends Nox_TestCase {

	/** @var WP_User */
	private $user;

	/** @var string */
	private $secret;

	public function set_up() {
		parent::set_up();
		LGD_Settings::save( array( 'mode' => 'live' ) );
		$this->user   = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$this->secret = LGD_TOTP::new_secret();
		reset_phpmailer_instance();
	}

	private function enable(): array {
		return LGD_TwoFA::enable( $this->user, $this->secret, 0 );
	}

	public function test_server_can_keep_secrets() {
		$this->assertTrue( LGD_TwoFA::possible(), 'OpenSSL AES-256-GCM and real salts' );
		$this->assertTrue( LGD_TwoFA::active() );
	}

	public function test_secret_is_sealed_and_bound_to_the_user() {
		$this->enable();
		$rec = LGD_TwoFA::rec( (int) $this->user->ID );
		$this->assertStringStartsWith( 'g1.', $rec['s'] );
		$this->assertStringNotContainsString( $this->secret, $rec['s'] );
		$this->assertSame( $this->secret, LGD_Crypt::unseal( $rec['s'], (int) $this->user->ID ) );
		$this->assertNull( LGD_Crypt::unseal( $rec['s'], (int) $this->user->ID + 1 ), 'another user id cannot open it' );
	}

	public function test_enable_gives_ten_recovery_codes_stored_as_hashes() {
		$codes = $this->enable();
		$this->assertCount( 10, $codes );
		$this->assertCount( 10, array_unique( $codes ) );
		$rec = LGD_TwoFA::rec( (int) $this->user->ID );
		foreach ( $codes as $c ) {
			$this->assertMatchesRegularExpression( '/^[A-Z2-7]{5}-[A-Z2-7]{5}$/', $c );
			$this->assertNotContains( $c, $rec['rc'] );
		}
	}

	public function test_app_code_works_once() {
		$this->enable();
		$uid  = (int) $this->user->ID;
		$code = LGD_TOTP::code( $this->secret, LGD_TOTP::step() );
		$this->assertSame( 'totp', LGD_TwoFA::check( $uid, $code ) );
		$this->assertSame( '', LGD_TwoFA::check( $uid, $code ), 'a replayed code is refused' );
	}

	public function test_wrong_app_code_is_refused() {
		$this->enable();
		$code = LGD_TOTP::code( $this->secret, LGD_TOTP::step() );
		$bad  = str_pad( (string) ( ( (int) $code + 1 ) % 1000000 ), 6, '0', STR_PAD_LEFT );
		$this->assertSame( '', LGD_TwoFA::check( (int) $this->user->ID, $bad ) );
	}

	public function test_recovery_code_works_once_in_any_spelling() {
		$codes = $this->enable();
		$uid   = (int) $this->user->ID;
		$this->assertSame( 'rc', LGD_TwoFA::check( $uid, strtolower( str_replace( '-', ' ', $codes[3] ) ) ) );
		$this->assertSame( '', LGD_TwoFA::check( $uid, $codes[3] ), 'a used recovery code is gone' );
		$this->assertCount( 9, LGD_TwoFA::rec( $uid )['rc'] );
		$this->assertSame( 'rc', LGD_TwoFA::check( $uid, $codes[4] ) );
	}

	public function test_recovery_codes_of_one_user_do_not_work_for_another() {
		$codes = $this->enable();
		$other = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		LGD_TwoFA::enable( $other, LGD_TOTP::new_secret(), 0 );
		$this->assertSame( '', LGD_TwoFA::check( (int) $other->ID, $codes[0] ) );
	}

	public function test_regenerate_replaces_the_recovery_codes() {
		$old = $this->enable();
		$new = LGD_TwoFA::regenerate( $this->user );
		$this->assertCount( 10, $new );
		$this->assertSame( '', LGD_TwoFA::check( (int) $this->user->ID, $old[0] ) );
		$this->assertSame( 'rc', LGD_TwoFA::check( (int) $this->user->ID, $new[0] ) );
	}

	public function test_user_without_2fa_gets_nothing() {
		$this->assertSame( '', LGD_TwoFA::check( (int) $this->user->ID, '123456' ) );
		$this->assertFalse( LGD_TwoFA::is_on( (int) $this->user->ID ) );
	}

	public function test_disable_removes_the_secret() {
		$this->enable();
		$this->assertTrue( LGD_TwoFA::is_on( (int) $this->user->ID ) );
		LGD_TwoFA::disable( $this->user, 'admin' );
		$this->assertFalse( LGD_TwoFA::is_on( (int) $this->user->ID ) );
		$this->assertSame( '', LGD_TwoFA::check( (int) $this->user->ID, LGD_TOTP::code( $this->secret, LGD_TOTP::step() ) ) );
	}

	public function test_password_alone_does_not_log_in_a_2fa_user() {
		$this->enable();
		wp_set_password( 'right-password-123', (int) $this->user->ID );
		$this->assertTrue( wp_check_password( 'right-password-123', get_userdata( $this->user->ID )->user_pass, $this->user->ID ) );
		$res = LGD_TwoFA::intercept( get_userdata( $this->user->ID ), $this->user->user_login, 'right-password-123' );
		$this->assertWPError( $res, 'a 2FA user never comes out of authenticate with the password alone' );
		$this->assertSame( 'lgd_2fa_api', $res->get_error_code() );
	}
}
