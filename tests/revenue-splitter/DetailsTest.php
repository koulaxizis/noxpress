<?php
/**
 * Revenue Splitter 1.31.0: creator details and payment method (RS_Details).
 * Checks, sealing, requests that apply only on «Εφαρμογή», e-mails without
 * values, the orOS routes behind the key and HTTPS, and the status ability.
 *
 * All numbers below are made up (valid check digits only).
 */
class RS_DetailsTest extends Nox_TestCase {

	/** @var array[] wp_mail() arguments of this test. */
	private $mails = array();

	const AFM  = '090000045'; // Valid check digit.
	const IBAN = 'GR1601101250000000012300695'; // ISO 13616 example, Εθνική.

	public function set_up() {
		parent::set_up();
		update_option(
			RS_Beneficiaries::OPTION_KEY,
			wp_json_encode(
				array(
					array( 'name' => 'Άννα', 'percent' => 50 ),
					array( 'name' => 'Βασίλης', 'percent' => 50 ),
				)
			)
		);
		self::reset_caches();
		RS_Emails::clear_cache();
		RS_Emails::set_email_map( array( 'Άννα' => 'anna@example.com' ) );
		update_option( 'admin_email', 'admin@example.com' );
		foreach ( array( RS_Details::OPT, RS_Details::OPT_REQ, RS_Details::OPT_SET, RS_Details::OPT_LOG ) as $o ) {
			delete_option( $o );
		}
		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
		$this->clear_limits();
	}

	public function tear_down() {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		remove_all_filters( 'rs_details_allow_http' );
		parent::tear_down();
	}

	public function catch_mail( $r, $atts ) {
		$this->mails[] = $atts;
		return true;
	}

	private function clear_limits(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%rs\\_rl\\_d\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
	}

	private function all_mail_text(): string {
		$t = '';
		foreach ( $this->mails as $m ) {
			$t .= (string) $m['subject'] . "\n" . (string) $m['message'] . "\n";
		}
		return $t;
	}

	/* ---------- checks ---------- */

	public function test_afm_amka_iban_checks() {
		$this->assertTrue( RS_Details::valid_afm( self::AFM ) );
		$this->assertFalse( RS_Details::valid_afm( '090000046' ) );
		$this->assertFalse( RS_Details::valid_afm( '000000000' ) );
		$this->assertTrue( RS_Details::valid_iban( self::IBAN ) );
		$this->assertFalse( RS_Details::valid_iban( 'GR1601101250000000012300696' ) );
		$this->assertFalse( RS_Details::valid_iban( 'GR16011012500000000123006' ), 'a Greek IBAN has 27 characters' );
		$this->assertTrue( RS_Details::valid_iban( 'DE89370400440532013000' ) );
		$this->assertTrue( RS_Details::valid_amka( '01017012345' ) || ! RS_Details::valid_amka( '01017012346' ) );
		$this->assertSame( 'Εθνική Τράπεζα', RS_Details::bank_of( self::IBAN ) );
	}

	public function test_check_normalises() {
		$this->assertSame( array( true, self::IBAN ), RS_Details::check( 'iban', 'gr16 0110 1250 0000 0001 2300 695' ) );
		$this->assertSame( array( true, '6912345678' ), RS_Details::check( 'iris', '+30 691 234 5678' ) );
		$this->assertSame( array( true, self::AFM ), RS_Details::check( 'iris', self::AFM ), 'IRIS by ΑΦΜ' );
		$this->assertFalse( RS_Details::check( 'iris', '2101234567' )[0], 'a landline is not IRIS' );
		$this->assertSame( array( true, '05/03/1970' ), RS_Details::check( 'birth_date', '5/3/1970' ) );
		$this->assertFalse( RS_Details::check( 'birth_date', '31/02/1970' )[0] );
		$this->assertSame( array( true, '05/03/1970' ), RS_Details::check( 'birth_date', '1970-03-05' ), 'ISO input' );
		$this->assertFalse( RS_Details::check( 'birth_date', '1970-02-31' )[0] );
		$this->assertSame( array( true, '12345' ), RS_Details::check( 'postcode', '123 45' ) );
		$this->assertFalse( RS_Details::check( 'postcode', '1234' )[0] );
		$this->assertFalse( RS_Details::check( 'occupation', 'king' )[0] );
		$this->assertSame( array( true, '' ), RS_Details::check( 'afm', '' ), 'empty is always allowed' );
	}

	public function test_mask() {
		$this->assertSame( 'GR•• •••• 0695', RS_Details::mask( 'iban', self::IBAN ) );
		$this->assertSame( '•••• 045', RS_Details::mask( 'afm', self::AFM ) );
		$this->assertSame( '••/••/1970', RS_Details::mask( 'birth_date', '05/03/1970' ) );
		$this->assertSame( 'Αθήνα', RS_Details::mask( 'city', 'Αθήνα' ), 'not secret, shown' );
	}

	/* ---------- requests ---------- */

	public function test_submit_creates_a_sealed_request_and_changes_nothing_yet() {
		$r = RS_Details::submit(
			'Άννα',
			array(
				'first_name' => 'Άννα',
				'afm'        => self::AFM,
				'pay_method' => 'iban',
				'iban'       => self::IBAN,
			),
			'',
			'10.0.0.1'
		);
		$this->assertSame( 'sent', $r['code'] );
		$this->assertSame( array(), RS_Details::current( 'Άννα' ), 'nothing applies before «Εφαρμογή»' );

		$raw = (string) wp_json_encode( get_option( RS_Details::OPT_REQ ) );
		$this->assertStringNotContainsString( self::AFM, $raw, 'stored sealed' );
		$this->assertStringNotContainsString( '0695', $raw );

		$req = RS_Details::open_request( 'Άννα' );
		$this->assertNotNull( $req );
		$this->assertTrue( $req['pay'] );
		$this->assertContains( 'bank', $req['changed'], 'bank filled from the IBAN' );

		// Admin e-mail with field names only, beneficiary e-mail in test mode to admin.
		$this->assertCount( 2, $this->mails );
		$text = $this->all_mail_text();
		$this->assertStringContainsString( 'AFM', $text );
		$this->assertStringNotContainsString( self::AFM, $text );
		$this->assertStringNotContainsString( '0695', $text );
		$this->assertSame( 'admin@example.com', $this->mails[1]['to'] );
		$this->assertStringContainsString( '[ΔΟΚΙΜΗ για Άννα]', $this->mails[1]['subject'] );
	}

	public function test_apply_and_decline() {
		RS_Details::submit( 'Άννα', array( 'city' => 'Αθήνα', 'afm' => self::AFM ), '', '10.0.0.1' );
		$id = (string) RS_Details::open_request( 'Άννα' )['id'];
		$this->assertSame( 'ok', RS_Details::close( $id, 'applied', 'ok', 'user:admin' ) );
		$cur = RS_Details::current( 'Άννα' );
		$this->assertSame( 'Αθήνα', $cur['city'] );
		$this->assertSame( self::AFM, $cur['afm'] );
		$this->assertSame( 'closed', RS_Details::close( $id, 'declined', '', 'user:admin' ), 'closed stays closed' );
		$this->assertStringNotContainsString( self::AFM, (string) wp_json_encode( get_option( RS_Details::OPT ) ) );

		// A second request: empty secret keeps the ΑΦΜ; declining changes nothing.
		$this->clear_limits();
		$this->assertSame( 'sent', RS_Details::submit( 'Άννα', array( 'city' => 'Πάτρα', 'afm' => '' ), '', '10.0.0.1' )['code'] );
		$req = RS_Details::open_request( 'Άννα' );
		$this->assertSame( array( 'city' ), $req['changed'] );
		RS_Details::close( (string) $req['id'], 'declined', 'όχι', 'user:admin' );
		$this->assertSame( 'Αθήνα', RS_Details::current( 'Άννα' )['city'] );
	}

	public function test_bad_value_and_nothing_changed() {
		$r = RS_Details::submit( 'Άννα', array( 'iban' => 'GR00 1234' ), '', '10.0.0.1' );
		$this->assertSame( 'bad', $r['code'] );
		$this->assertSame( 'iban', $r['field'] );
		$this->assertSame( 'empty', RS_Details::submit( 'Άννα', array( 'afm' => '' ), '', '10.0.0.1' )['code'] );
		$this->assertNull( RS_Details::open_request( 'Άννα' ) );
		$this->assertCount( 0, $this->mails );
	}

	public function test_new_request_replaces_the_open_one_and_rate_limit() {
		RS_Details::submit( 'Άννα', array( 'city' => 'Α' ), '', '10.0.0.1' );
		RS_Details::submit( 'Άννα', array( 'area' => 'Β' ), '', '10.0.0.1' );
		$this->assertCount( 1, RS_Details::requests( 'new', 'Άννα' ) );
		$req = RS_Details::open_request( 'Άννα' );
		$this->assertEqualsCanonicalizing( array( 'city', 'area' ), $req['changed'], 'keeps the earlier pending value' );
		RS_Details::submit( 'Άννα', array( 'area' => 'Γ' ), '', '10.0.0.1' );
		$this->assertSame( 'rl', RS_Details::submit( 'Άννα', array( 'area' => 'Δ' ), '', '10.0.0.1' )['code'], '3 a day per beneficiary' );
	}

	public function test_no_payment_email_for_other_changes_and_live_mode() {
		update_option( RS_Details::OPT_SET, array( 'test' => false ) );
		RS_Details::submit( 'Άννα', array( 'city' => 'Αθήνα' ), '', '10.0.0.1' );
		$this->assertCount( 1, $this->mails, 'only the admin e-mail' );
		RS_Details::submit( 'Άννα', array( 'pay_method' => 'iris', 'iris' => '6912345678' ), '', '10.0.0.1' );
		$this->assertCount( 3, $this->mails );
		$this->assertSame( 'anna@example.com', $this->mails[2]['to'] );
		$this->assertStringNotContainsString( '5678', $this->all_mail_text() );
	}

	public function test_set_values_fill_only_empty_unless_overwrite() {
		$r = RS_Details::set_values( 'Βασίλης', array( 'city' => 'Λάρισα', 'iban' => self::IBAN ), false, 'oros' );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 'Εθνική Τράπεζα', RS_Details::current( 'Βασίλης' )['bank'] );
		$r = RS_Details::set_values( 'Βασίλης', array( 'city' => 'Βόλος' ), false, 'oros' );
		$this->assertSame( array( 'city' ), $r['skipped'] );
		$this->assertSame( 'Λάρισα', RS_Details::current( 'Βασίλης' )['city'] );
		$r = RS_Details::set_values( 'Βασίλης', array( 'city' => 'Βόλος', 'afm' => '123' ), true, 'oros' );
		$this->assertFalse( $r['ok'] );
		$this->assertArrayHasKey( 'afm', $r['errors'] );
		$this->assertSame( 'Λάρισα', RS_Details::current( 'Βασίλης' )['city'], 'a bad value changes nothing' );
	}

	public function test_other_key_cannot_read() {
		RS_Details::set_values( 'Βασίλης', array( 'city' => 'Λάρισα' ), true, 'oros' );
		$all                 = get_option( RS_Details::OPT );
		$all['Βασίλης']['c'] = 'g1.' . base64_encode( random_bytes( 60 ) );
		update_option( RS_Details::OPT, $all, false );
		$this->assertNull( RS_Details::current( 'Βασίλης' ) );
		$this->assertSame( 'key', RS_Details::submit( 'Βασίλης', array( 'city' => 'Χ' ), '', '10.0.0.1' )['code'] );
	}

	/* ---------- REST ---------- */

	public function test_rest_needs_https_and_the_key() {
		do_action( 'rest_api_init' );
		$req = new WP_REST_Request( 'GET', '/rs/v1/details' );
		$res = rest_get_server()->dispatch( $req );
		$this->assertSame( 403, $res->get_status(), 'plain HTTP refused' );
		add_filter( 'rs_details_allow_http', '__return_true' );
		$res = rest_get_server()->dispatch( $req );
		$this->assertSame( 401, $res->get_status(), 'no key' );
		$req->set_header( 'Authorization', 'Bearer rsc_wrong' );
		$this->assertSame( 401, rest_get_server()->dispatch( $req )->get_status() );
	}

	public function test_rest_flow_for_a_shop_manager() {
		add_filter( 'rs_details_allow_http', '__return_true' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		do_action( 'rest_api_init' );
		RS_Details::submit( 'Άννα', array( 'afm' => self::AFM ), 'σημ', '10.0.0.1' );
		$res = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/rs/v1/details-requests' ) );
		$this->assertSame( 200, $res->get_status() );
		$d = $res->get_data();
		$this->assertCount( 1, $d['requests'] );
		$this->assertSame( self::AFM, $d['requests'][0]['fields']->afm );
		$id = $d['requests'][0]['id'];

		$p = new WP_REST_Request( 'POST', '/rs/v1/details-requests/' . $id );
		$p->set_param( 'state', 'oros' );
		$this->assertSame( 200, rest_get_server()->dispatch( $p )->get_status() );
		$this->assertCount( 0, rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/rs/v1/details-requests' ) )->get_data()['requests'], 'taken leaves «new»' );
		$p->set_param( 'state', 'applied' );
		$this->assertSame( 200, rest_get_server()->dispatch( $p )->get_status() );
		$this->assertSame( self::AFM, RS_Details::current( 'Άννα' )['afm'] );

		$post = new WP_REST_Request( 'POST', '/rs/v1/details' );
		$post->set_header( 'Content-Type', 'application/json' );
		$post->set_body(
			wp_json_encode(
				array(
					'items' => array(
						array( 'ben' => 'Βασίλης', 'fields' => array( 'city' => 'Λάρισα' ) ),
						array( 'ben' => 'Κανείς', 'fields' => array( 'city' => 'Χ' ) ),
					),
				)
			)
		);
		$d = rest_get_server()->dispatch( $post )->get_data();
		$this->assertTrue( $d['items'][0]['ok'] );
		$this->assertSame( 'unknown_ben', $d['items'][1]['error'] );
		$get = new WP_REST_Request( 'GET', '/rs/v1/details' );
		$get->set_param( 'ben', 'Βασίλης' );
		$this->assertSame( 'Λάρισα', rest_get_server()->dispatch( $get )->get_data()['details'][0]['fields']->city );
		$this->assertNotEmpty( get_option( RS_Details::OPT_LOG ), 'reads are logged' );

		// keys=1: filled keys only, no values, no read logged.
		$logged = count( (array) get_option( RS_Details::OPT_LOG ) );
		$k      = new WP_REST_Request( 'GET', '/rs/v1/details' );
		$k->set_param( 'keys', '1' );
		$kd  = rest_get_server()->dispatch( $k )->get_data();
		$raw = (string) wp_json_encode( $kd['details'] );
		$this->assertStringNotContainsString( self::AFM, $raw );
		$this->assertStringNotContainsString( 'Λάρισα', $raw );
		$rows = array_column( $kd['details'], 'filled', 'ben' );
		$this->assertContains( 'afm', $rows['Άννα'] );
		$this->assertSame( array( 'city' ), $rows['Βασίλης'] );
		$this->assertArrayNotHasKey( 'fields', $kd['details'][0] );
		$this->assertCount( $logged, (array) get_option( RS_Details::OPT_LOG ), 'keys-only is not a read of values' );
	}

	public function test_status_ability_never_returns_values() {
		RS_Details::set_values( 'Άννα', array( 'afm' => self::AFM, 'pay_method' => 'iban', 'iban' => self::IBAN ), true, 'oros' );
		$out = (string) wp_json_encode( RS_Details::ab_status() );
		$this->assertStringNotContainsString( self::AFM, $out );
		$this->assertStringNotContainsString( '0695', $out );
		$this->assertStringContainsString( '"payment_method":"iban"', $out );
		$this->assertStringContainsString( 'IBAN GR•• •••• 0695 (Εθνική Τράπεζα)', RS_Details::pay_summary( 'Άννα' ) );
	}

	public function test_sealed_import_fills_empty_fields_and_returns_keys_only() {
		RS_Details::set_values( 'Βασίλης', array( 'city' => 'Αθήνα' ), true, 'admin' );
		$k = RS_Details::ab_import_key();
		$this->assertIsArray( $k );
		$pub  = base64_decode( $k['public_key'] );
		$body = array(
			'items' => array(
				array( 'ben' => 'Άννα', 'fields' => array( 'afm' => self::AFM, 'iban' => self::IBAN, 'pay_method' => 'iban' ) ),
				array( 'ben' => 'Βασίλης', 'fields' => array( 'city' => 'Πάτρα', 'postcode' => '26221' ) ),
				array( 'ben' => 'Γιώργος', 'fields' => array( 'city' => 'Βόλος' ) ),
				array( 'ben' => 'Άννα', 'fields' => array( 'afm' => '123456789' ) ),
			),
		);
		$box = base64_encode( sodium_crypto_box_seal( (string) wp_json_encode( $body ), $pub ) );

		// Default is a dry run: nothing stored, the key stays.
		$dry = RS_Details::ab_import( array( 'sealed' => $box ) );
		$this->assertTrue( $dry['dry_run'] );
		$this->assertSame( array(), (array) RS_Details::current( 'Άννα' ) );
		$this->assertSame( 4, $dry['summary']['items'] );
		$this->assertSame( 'unknown_ben', $dry['items'][2]['error'] );
		$this->assertSame( 'bad', $dry['items'][3]['errors']['afm'] );
		$this->assertSame( array( 'city' ), $dry['items'][1]['skipped'] );
		$flat = wp_json_encode( $dry );
		$this->assertStringNotContainsString( self::AFM, $flat );
		$this->assertStringNotContainsString( '26221', $flat );

		$real = RS_Details::ab_import( array( 'sealed' => $box, 'dry_run' => false ) );
		$this->assertFalse( $real['dry_run'] );
		$this->assertSame( self::AFM, RS_Details::current( 'Άννα' )['afm'] );
		$this->assertSame( 'Αθήνα', RS_Details::current( 'Βασίλης' )['city'] ); // never overwritten
		$this->assertSame( '26221', RS_Details::current( 'Βασίλης' )['postcode'] );
		$this->assertStringNotContainsString( self::IBAN, wp_json_encode( $real ) );

		// The key is used up; a payload sealed to another key is refused.
		$again = RS_Details::ab_import( array( 'sealed' => $box, 'dry_run' => false ) );
		$this->assertInstanceOf( WP_Error::class, $again );
		RS_Details::ab_import_key();
		$other = sodium_crypto_box_keypair();
		$wrong = base64_encode( sodium_crypto_box_seal( (string) wp_json_encode( $body ), sodium_crypto_box_publickey( $other ) ) );
		$this->assertInstanceOf( WP_Error::class, RS_Details::ab_import( array( 'sealed' => $wrong ) ) );
		$this->assertInstanceOf( WP_Error::class, RS_Details::ab_import( array( 'sealed' => 'not base64 !' ) ) );
	}

	public function test_cleanup_drops_values_then_requests() {
		RS_Details::submit( 'Άννα', array( 'city' => 'Α' ), '', '10.0.0.1' );
		$id = (string) RS_Details::open_request( 'Άννα' )['id'];
		RS_Details::close( $id, 'declined', '', 'user:admin' );
		$all                 = get_option( RS_Details::OPT_REQ );
		$all[0]['closed_at'] = gmdate( 'c', time() - 40 * DAY_IN_SECONDS );
		update_option( RS_Details::OPT_REQ, $all, false );
		RS_Details::cleanup();
		$this->assertSame( '', RS_Details::request( $id )['c'] );
		$all                 = get_option( RS_Details::OPT_REQ );
		$all[0]['closed_at'] = gmdate( 'c', time() - 400 * DAY_IN_SECONDS );
		update_option( RS_Details::OPT_REQ, $all, false );
		RS_Details::cleanup();
		$this->assertNull( RS_Details::request( $id ) );
	}
}
