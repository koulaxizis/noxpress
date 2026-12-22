<?php
/**
 * Noxpress Core: Noxpress_Safe::resolve_public() and the site's own host
 * (Core 1.6.4, Bible §11 «Εξωτερικά URLs μόνο δημόσια»).
 *
 * The test site is http://example.org, which WordPress allows through
 * http_request_host_is_external (allowed_redirect_hosts).
 */
class Noxpress_SafeTest extends Nox_TestCase {

	public function test_private_ip_is_refused() {
		$this->assertNull( Noxpress_Safe::resolve_public( 'http://127.0.0.1/' ) );
		$this->assertNull( Noxpress_Safe::resolve_public( 'http://169.254.169.254/latest/' ) );
	}

	public function test_own_origin_is_allowed() {
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$this->assertNotNull( Noxpress_Safe::resolve_public( home_url( '/wp-json/' ) ), 'The site may call itself.' );
		$this->assertSame( $home, Noxpress_Safe::resolve_public( home_url( '/' ) )['host'] );
	}

	public function test_own_host_on_another_port_is_not_trusted() {
		$cb = static function () {
			return array( '127.0.0.1' );
		};
		add_filter( 'allowed_redirect_hosts', $cb );
		try {
			// The filter makes 127.0.0.1 "external" for WordPress, but on a
			// port that is not this site's own it must still pass the IP check.
			$this->assertNull( Noxpress_Safe::resolve_public( 'http://127.0.0.1:6379/' ) );
		} finally {
			remove_filter( 'allowed_redirect_hosts', $cb );
		}
	}

	public function test_allowed_host_with_private_address_is_refused() {
		$cb = static function ( $hosts ) {
			$hosts[] = '10.0.0.5';
			return $hosts;
		};
		add_filter( 'allowed_redirect_hosts', $cb );
		try {
			$this->assertNull( Noxpress_Safe::resolve_public( 'http://10.0.0.5/' ) );
		} finally {
			remove_filter( 'allowed_redirect_hosts', $cb );
		}
	}
}
