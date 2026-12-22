<?php
/**
 * Revenue Splitter: the Author Portal's forms for visitors who are not
 * WordPress users accept a POST only from this site (1.26.4), and the
 * statement PDF goes to a private temporary folder.
 */
class RS_PortalTest extends Nox_TestCase {

	public function tear_down() {
		unset( $_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER'] );
		parent::tear_down();
	}

	private function home(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	public function test_a_request_without_origin_headers_passes() {
		$this->assertTrue( RS_Portal::same_origin_post() );
	}

	public function test_same_site_origin_and_referer_pass() {
		$_SERVER['HTTP_ORIGIN'] = $this->home();
		$this->assertTrue( RS_Portal::same_origin_post() );
		unset( $_SERVER['HTTP_ORIGIN'] );
		$_SERVER['HTTP_REFERER'] = $this->home() . '/portal/';
		$this->assertTrue( RS_Portal::same_origin_post() );
		$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
		$this->assertTrue( RS_Portal::same_origin_post() );
	}

	public function test_cross_site_posts_are_refused() {
		$_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
		$this->assertFalse( RS_Portal::same_origin_post(), 'Sec-Fetch-Site cross-site' );
		unset( $_SERVER['HTTP_SEC_FETCH_SITE'] );

		$_SERVER['HTTP_ORIGIN'] = 'https://attacker.example';
		$this->assertFalse( RS_Portal::same_origin_post(), 'foreign Origin' );

		$_SERVER['HTTP_ORIGIN'] = 'null';
		$this->assertFalse( RS_Portal::same_origin_post(), 'Origin null (sandboxed frame)' );

		$_SERVER['HTTP_ORIGIN'] = 'https://attacker.example';
		$_SERVER['HTTP_REFERER'] = $this->home() . '/portal/';
		$this->assertFalse( RS_Portal::same_origin_post(), 'Origin wins over a same-site Referer' );

		unset( $_SERVER['HTTP_ORIGIN'] );
		$_SERVER['HTTP_REFERER'] = 'https://' . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . '.attacker.example/';
		$this->assertFalse( RS_Portal::same_origin_post(), 'look-alike host in Referer' );
	}

	public function test_statement_pdf_goes_to_a_private_random_folder_and_is_removed() {
		$make   = new ReflectionMethod( 'RS_Statements', 'temp_pdf' );
		$remove = new ReflectionMethod( 'RS_Statements', 'temp_pdf_remove' );
		$make->setAccessible( true );
		$remove->setAccessible( true );

		$a = $make->invoke( null, '2026-12-001', '%PDF-test' );
		$b = $make->invoke( null, '2026-12-001', '%PDF-test' );
		$this->assertNotSame( '', $a );
		$this->assertNotSame( dirname( $a ), dirname( $b ), 'a new random folder each time' );
		$this->assertSame( 'katastasi-2026-12-001.pdf', basename( $a ) );
		$this->assertSame( '%PDF-test', file_get_contents( $a ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( '0700', substr( sprintf( '%o', fileperms( dirname( $a ) ) ), -4 ) );
		$this->assertSame( '0600', substr( sprintf( '%o', fileperms( $a ) ), -4 ) );

		$remove->invoke( null, $a );
		$remove->invoke( null, $b );
		$this->assertFileDoesNotExist( $a );
		$this->assertDirectoryDoesNotExist( dirname( $a ) );
		$this->assertDirectoryDoesNotExist( dirname( $b ) );
	}
}
