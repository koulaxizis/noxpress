<?php
/**
 * Login Guard: the TOTP codes (RFC 6238) and base32.
 */
class LGD_TotpTest extends Nox_TestCase {

	/** base32 of the public RFC 6238 SHA-1 test key "12345678901234567890" (not a secret). */
	const RFC_KEY = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // gitleaks:allow

	public function data_rfc6238() {
		// Time => the last 6 digits of the RFC 6238 appendix B SHA-1 codes.
		return array(
			array( 59, '287082' ),
			array( 1111111109, '081804' ),
			array( 1111111111, '050471' ),
			array( 1234567890, '005924' ),
			array( 2000000000, '279037' ),
			array( 20000000000, '353130' ),
		);
	}

	/** @dataProvider data_rfc6238 */
	public function test_codes_match_rfc6238( $time, $code ) {
		$this->assertSame( $code, LGD_TOTP::code( self::RFC_KEY, LGD_TOTP::step( $time ) ) );
	}

	public function test_base32_round_trip() {
		$this->assertSame( self::RFC_KEY, LGD_TOTP::b32_encode( '12345678901234567890' ) );
		$this->assertSame( '12345678901234567890', LGD_TOTP::b32_decode( strtolower( 'GEZD GNBV-GY3T QOJQ GEZDGNBVGY3TQOJQ==' ) ) );
		$bin = random_bytes( 20 );
		$this->assertSame( $bin, LGD_TOTP::b32_decode( LGD_TOTP::b32_encode( $bin ) ) );
	}

	public function test_invalid_base32_gives_no_code() {
		$this->assertSame( '', LGD_TOTP::b32_decode( 'ABC1' ) );
		$this->assertSame( '', LGD_TOTP::code( 'ABC1', 1 ) );
	}

	public function test_new_secret_is_160_bits() {
		$s = LGD_TOTP::new_secret();
		$this->assertSame( 32, strlen( $s ) );
		$this->assertSame( 20, strlen( LGD_TOTP::b32_decode( $s ) ) );
		$this->assertNotSame( $s, LGD_TOTP::new_secret() );
	}

	public function test_verify_accepts_one_step_of_drift_only() {
		$t    = 1234567890;
		$step = LGD_TOTP::step( $t );
		$this->assertSame( $step, LGD_TOTP::verify( self::RFC_KEY, LGD_TOTP::code( self::RFC_KEY, $step ), 0, $t ) );
		$this->assertSame( $step - 1, LGD_TOTP::verify( self::RFC_KEY, LGD_TOTP::code( self::RFC_KEY, $step - 1 ), 0, $t ) );
		$this->assertSame( $step + 1, LGD_TOTP::verify( self::RFC_KEY, LGD_TOTP::code( self::RFC_KEY, $step + 1 ), 0, $t ) );
		$this->assertSame( 0, LGD_TOTP::verify( self::RFC_KEY, LGD_TOTP::code( self::RFC_KEY, $step - 2 ), 0, $t ) );
		$this->assertSame( 0, LGD_TOTP::verify( self::RFC_KEY, LGD_TOTP::code( self::RFC_KEY, $step + 2 ), 0, $t ) );
	}

	public function test_verify_refuses_a_used_or_older_step() {
		$t    = 1234567890;
		$step = LGD_TOTP::step( $t );
		$code = LGD_TOTP::code( self::RFC_KEY, $step );
		$this->assertSame( 0, LGD_TOTP::verify( self::RFC_KEY, $code, $step, $t ), 'same step twice' );
		$this->assertSame( 0, LGD_TOTP::verify( self::RFC_KEY, LGD_TOTP::code( self::RFC_KEY, $step - 1 ), $step, $t ), 'older step' );
	}

	public function test_verify_refuses_malformed_codes() {
		$t    = 1234567890;
		$code = LGD_TOTP::code( self::RFC_KEY, LGD_TOTP::step( $t ) );
		$this->assertSame( LGD_TOTP::step( $t ), LGD_TOTP::verify( self::RFC_KEY, substr( $code, 0, 3 ) . ' ' . substr( $code, 3 ), 0, $t ) );
		foreach ( array( '', '12345', '1234567', 'abcdef', $code . 'x' ) as $bad ) {
			$this->assertSame( 0, LGD_TOTP::verify( self::RFC_KEY, $bad, 0, $t ), $bad );
		}
	}

	public function test_uri_has_no_colon_injection() {
		$uri = LGD_TOTP::uri( self::RFC_KEY, 'My:Shop', 'a:b@example.org' );
		$this->assertStringStartsWith( 'otpauth://totp/MyShop:ab%40example.org?secret=' . self::RFC_KEY . '&issuer=MyShop', $uri );
		$this->assertStringContainsString( '&digits=6&period=30', $uri );
	}
}
