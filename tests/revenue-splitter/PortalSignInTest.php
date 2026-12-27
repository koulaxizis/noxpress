<?php
/**
 * Revenue Splitter 1.29.0: «Σύνδεση με link στο email» (a one-time login
 * link the beneficiary asks for on the login screen), a first key through
 * «Δημιουργία ή επαναφορά κλειδιού», and the portal-access counts.
 */
class RS_PortalSignInTest extends Nox_TestCase {

	public function set_up() {
		parent::set_up();
		update_option( RS_Beneficiaries::OPTION_KEY, wp_json_encode( array( array( 'name' => 'Άννα Δοκιμή', 'percent' => 10 ), array( 'name' => 'Χωρίς Διεύθυνση', 'percent' => 5 ) ) ) );
		delete_option( 'rs_portal_keys' );
		self::reset_caches();
		RS_Emails::clear_cache();
		$this->assertTrue( RS_Emails::set_email_map( array( 'Άννα Δοκιμή' => 'anna@example.com' ) ) );
		$this->mails = array();
		add_filter( 'wp_mail', array( $this, 'capture' ) );
		// The portal speaks Greek to visitors (the msgids); tests run in en_US.
		$this->lang( 'el' );
	}

	public function tear_down() {
		remove_filter( 'wp_mail', array( $this, 'capture' ) );
		$this->lang( null );
		parent::tear_down();
	}

	/** @var array[] wp_mail() arguments of this test. */
	private $mails = array();

	public function capture( $args ) {
		$this->mails[] = $args;
		return $args;
	}

	private function lang( ?string $v ): void {
		$p = new ReflectionProperty( 'RS_Lang', 'current' );
		$p->setAccessible( true );
		$p->setValue( null, $v );
	}

	private function sent(): array {
		return array_map(
			static function ( $a ) {
				return array(
					'to'      => array( array( is_array( $a['to'] ) ? $a['to'][0] : $a['to'] ) ),
					'subject' => (string) $a['subject'],
					'body'    => (string) $a['message'],
				);
			},
			$this->mails
		);
	}

	private function link_in( string $body ): string {
		$this->assertSame( 1, preg_match( '/rs_ol=([A-Za-z0-9]{40})/', $body, $m ), 'a one-time link in the mail' );
		return $m[1];
	}

	public function test_link_goes_to_the_address_on_file_and_signs_in_once() {
		RS_Portal::link_send( 'ANNA@example.com ' );
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertSame( 'anna@example.com', $sent[0]['to'][0][0] );
		$tok = $this->link_in( $sent[0]['body'] );

		$req = self::call( 'RS_Portal', 'ol_request', array( $tok ) );
		$this->assertIsArray( $req );
		$this->assertSame( 'Άννα Δοκιμή', $req['who'] );
		$this->assertTrue( $req['self'] );
		$this->assertFalse( RS_Portal::has_key( 'Άννα Δοκιμή' ), 'a link does not create or change a key' );

		// One hour only.
		$slot = self::call( 'RS_Portal', 'ol_slot', array( $tok ) );
		$this->assertLessThanOrEqual( time() + HOUR_IN_SECONDS, (int) get_option( '_transient_timeout_' . $slot ) );
	}

	public function test_unknown_or_bad_address_sends_nothing() {
		RS_Portal::link_send( 'nobody@example.com' );
		RS_Portal::link_send( 'not an email' );
		RS_Portal::link_send( array( 'anna@example.com' ) );
		$this->assertCount( 0, $this->sent() );
	}

	public function test_link_stops_working_when_the_address_changes() {
		RS_Portal::link_send( 'anna@example.com' );
		$tok = $this->link_in( $this->sent()[0]['body'] );
		$this->assertTrue( RS_Emails::set_email_map( array( 'Άννα Δοκιμή' => 'other@example.com' ) ) );
		$this->assertNull( self::call( 'RS_Portal', 'ol_request', array( $tok ) ) );
	}

	public function test_three_links_per_hour_per_beneficiary() {
		for ( $i = 0; $i < 5; $i++ ) {
			RS_Portal::link_send( 'anna@example.com' );
		}
		$this->assertCount( 3, $this->sent() );
	}

	public function test_first_key_is_worded_as_a_first_key() {
		RS_Portal::reset_send( 'anna@example.com' );
		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( 'Δημιουργία κλειδιού', $sent[0]['body'] );
		$this->assertStringContainsString( 'Το κλειδί σου για το portal', $sent[0]['subject'] );
		$this->assertFalse( RS_Portal::has_key( 'Άννα Δοκιμή' ), 'nothing is created before the confirm' );

		// The reset link is valid for a person who never had a key.
		$this->assertSame( 1, preg_match( '/rs_rk=([A-Za-z0-9]{40})/', $sent[0]['body'], $m ) );
		$this->assertIsArray( self::call( 'RS_Portal', 'reset_request', array( $m[1] ) ) );

		$this->mails = array();
		RS_Emails::send_key( 'Άννα Δοκιμή', 'KEY123', 'anna@example.com', true );
		$this->assertStringContainsString( 'Δημιουργήθηκε το κλειδί σου', $this->sent()[0]['body'] );
		$this->assertStringNotContainsString( 'ακυρώθηκε', $this->sent()[0]['body'] );
	}

	public function test_reset_for_someone_with_a_key_keeps_the_reset_wording() {
		self::call( 'RS_Portal', 'rotate_key', array( 'Άννα Δοκιμή' ) );
		RS_Portal::reset_send( 'anna@example.com' );
		$this->assertStringContainsString( '«Νέο κλειδί»', $this->sent()[0]['body'] );
		$this->assertStringContainsString( 'Νέο κλειδί portal', $this->sent()[0]['subject'] );
	}

	public function test_portal_access_counts_without_addresses_or_keys() {
		self::call( 'RS_Portal', 'rotate_key', array( 'Άννα Δοκιμή' ) );
		$r = RS_Abilities::portal_access();
		$this->assertSame( 2, $r['beneficiaries'] );
		$this->assertSame( 1, $r['with_address'] );
		$this->assertSame( 1, $r['without_address'] );
		$this->assertSame( 1, $r['with_key'] );
		$this->assertSame( array( 'Χωρίς Διεύθυνση' ), $r['names_without_address'] );
		$this->assertStringNotContainsString( '@', wp_json_encode( $r ) );
		$this->assertStringNotContainsString( 'sha256', wp_json_encode( $r ) );
	}
}
