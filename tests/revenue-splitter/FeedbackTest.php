<?php
/**
 * Revenue Splitter 1.32.0: «Βαθμολόγησε το portal» (RS_Feedback): star
 * links in the «RS Αποστολή» e-mail with a personal token, a form that
 * stores nothing before «Αποστολή», one answer per beneficiary, test
 * answers kept apart, the summary, privacy export and erasure.
 */
class RS_FeedbackTest extends Nox_TestCase {

	/** @var array[] wp_mail() arguments of this test. */
	private $mails = array();

	/** @var int The portal page. */
	private $page = 0;

	public function set_up() {
		parent::set_up();
		update_option(
			RS_Beneficiaries::OPTION_KEY,
			wp_json_encode(
				array(
					array( 'name' => 'Άννα', 'percent' => 10 ),
					array( 'name' => 'Βασίλης', 'percent' => 10 ),
					array( 'name' => 'ΓΛΑΡΟΛΥΚΟΙ', 'percent' => 10 ),
				)
			)
		);
		self::reset_caches();
		RS_Emails::clear_cache();
		$this->assertTrue(
			RS_Emails::set_email_map(
				array(
					'Άννα'       => 'anna@example.com',
					'Βασίλης'    => 'vas@example.com',
					'ΓΛΑΡΟΛΥΚΟΙ' => 'hub@example.com',
				)
			)
		);
		delete_option( RS_Feedback::OPT );
		delete_option( RS_Feedback::OPT_SET );
		delete_option( RS_Mailout::OPT );
		delete_option( RS_Mailout::OPT_DB );
		delete_option( RS_Mailout::LOCK );
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . RS_Mailout::table() ); // phpcs:ignore
		delete_transient( 'rs_mailout_tests' );
		delete_transient( 'rs_portal_page' );
		$this->page = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Portal',
				'post_content' => '[author_portal]',
			)
		);
		update_option( 'admin_email', 'admin@example.com' );
		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture' ), 10, 2 );
		add_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		$this->lang( 'el' );
	}

	public function tear_down() {
		remove_filter( 'pre_wp_mail', array( $this, 'capture' ), 10 );
		remove_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$this->lang( null );
		parent::tear_down();
	}

	public function capture( $null, $atts ) {
		$atts['sensitive'] = (bool) apply_filters( 'noxpress_mail_sensitive', false, $atts );
		$this->mails[]     = $atts;
		return true;
	}

	public function stop_redirect( $url ) {
		throw new RuntimeException( 'redirect:' . $url );
	}

	private function lang( ?string $v ): void {
		$p = new ReflectionProperty( 'RS_Lang', 'current' );
		$p->setAccessible( true );
		$p->setValue( null, $v );
	}

	private function draft(): void {
		$r = RS_Mailout::save_draft(
			array(
				'subject' => 'Το portal, {όνομα}',
				'body'    => "<p>Γεια σου {όνομα}</p>\n\n{αστέρια}\n\n<p>Ευχαριστούμε</p>",
			)
		);
		$this->assertIsArray( $r );
	}

	private function token_in( string $html ): string {
		$this->assertSame( 1, preg_match( '/rs_fb=([A-Za-z0-9]{40})/', $html, $m ), 'a rating token in the mail' );
		return $m[1];
	}

	/** Runs the POST handler and returns where it redirected. */
	private function submit( array $post ): string {
		$_POST    = array_merge(
			array(
				'rs_fb_submit' => '1',
				'rs_fb_nonce'  => wp_create_nonce( 'rs_fb' ),
			),
			$post
		);
		$_REQUEST = $_POST;
		try {
			RS_Feedback::route();
		} catch ( RuntimeException $e ) {
			return substr( $e->getMessage(), strlen( 'redirect:' ) );
		}
		$this->fail( 'route() did not redirect' );
		return '';
	}

	public function test_mail_has_five_star_links_with_one_token_and_is_sensitive() {
		$this->draft();
		$r = RS_Mailout::test( 'Άννα' );
		$this->assertTrue( $r['accepted'] );
		$this->assertCount( 1, $this->mails );
		$html = (string) $this->mails[0]['message'];
		$this->assertStringNotContainsString( '{αστέρια}', $html );
		$this->assertSame( 5, preg_match_all( '/rs_fb=([A-Za-z0-9]{40})&(?:amp;|#038;)?rs_fs=([1-5])/', $html, $m ) );
		$this->assertCount( 1, array_unique( $m[1] ), 'one token for the five stars' );
		$this->assertSame( array( '1', '2', '3', '4', '5' ), $m[2] );
		$this->assertStringContainsString( (string) get_permalink( $this->page ), html_entity_decode( $html ) );
		$this->assertStringNotContainsString( '<p><table', $html, 'the star table is not inside a paragraph' );
		$this->assertTrue( $this->mails[0]['sensitive'], 'an e-mail with tokens is declared sensitive' );

		$req = RS_Feedback::token_request( $m[1][0] );
		$this->assertSame( 'Άννα', $req['who'] );
		$this->assertTrue( $req['test'], 'a test e-mail makes a test token' );

		// 30 days, and kept only as an HMAC slot.
		$slot = self::call( 'RS_Feedback', 'slot', array( $m[1][0] ) );
		$this->assertStringNotContainsString( $m[1][0], $slot );
		$this->assertLessThanOrEqual( time() + 30 * DAY_IN_SECONDS, (int) get_option( '_transient_timeout_' . $slot ) );
		$this->assertGreaterThan( time() + 29 * DAY_IN_SECONDS, (int) get_option( '_transient_timeout_' . $slot ) );
	}

	public function test_mail_without_the_variable_is_not_sensitive_and_has_no_token() {
		RS_Mailout::save_draft(
			array(
				'subject' => 'Θέμα',
				'body'    => '<p>Χωρίς αστέρια</p>',
			)
		);
		RS_Mailout::test( 'Άννα' );
		$this->assertStringNotContainsString( 'rs_fb=', (string) $this->mails[0]['message'] );
		$this->assertFalse( $this->mails[0]['sensitive'] );
	}

	public function test_preview_shows_stars_without_a_token() {
		$this->draft();
		$p = RS_Mailout::preview();
		$this->assertStringContainsString( '&#9733;', $p['html'] );
		$this->assertStringNotContainsString( 'rs_fb=', $p['html'] );
		$this->assertSame( false, get_transient( 'rs_fb_x' ) );
	}

	public function test_variable_needs_a_portal_page() {
		wp_delete_post( $this->page, true );
		delete_transient( 'rs_portal_page' );
		$this->draft();
		$this->assertWPError( RS_Mailout::problem( RS_Mailout::campaign() ) );
	}

	public function test_real_send_makes_real_tokens() {
		$this->draft();
		$this->assertIsArray( RS_Mailout::schedule( 'now', 3 ) );
		for ( $i = 0; $i < 10 && in_array( RS_Mailout::campaign()['state'], array( 'scheduled', 'running' ), true ); $i++ ) {
			RS_Mailout::tick();
		}
		$this->assertCount( 3, $this->mails );
		$whos = array();
		foreach ( $this->mails as $mail ) {
			$req = RS_Feedback::token_request( $this->token_in( (string) $mail['message'] ) );
			$this->assertFalse( $req['test'] );
			$whos[] = $req['who'];
		}
		sort( $whos );
		$this->assertSame( array( 'Άννα', 'Βασίλης', 'ΓΛΑΡΟΛΥΚΟΙ' ), $whos );
	}

	public function test_opening_every_star_link_stores_nothing() {
		$tok = RS_Feedback::token( 'Άννα' );
		for ( $n = 1; $n <= 5; $n++ ) {
			$_GET     = array(
				RS_Feedback::QV   => $tok,
				RS_Feedback::STAR => (string) $n,
			);
			$_REQUEST = $_GET;
			RS_Feedback::route();
			$out = do_shortcode( '[author_portal]' );
			$this->assertStringContainsString( 'rs_fb_submit', $out );
			$this->assertMatchableHtml( $out, $n );
		}
		$this->assertFalse( get_option( RS_Feedback::OPT ), 'a GET never writes an answer' );
		$this->assertSame( 0, RS_Feedback::summary()['count'] );
	}

	private function assertMatchableHtml( string $out, int $n ): void {
		$this->assertSame( 1, preg_match( '/id="rs-fb-s-' . $n . '"[^>]*checked/', $out ), 'the clicked star is chosen' );
		$this->assertStringNotContainsString( 'anna@example.com', $out );
	}

	public function test_submit_with_token_stores_one_answer_and_the_last_counts() {
		$tok = RS_Feedback::token( 'Άννα' );
		$to  = $this->submit(
			array(
				RS_Feedback::QV => $tok,
				'rs_fb_s'       => '4',
				'rs_fb_speed'   => '5',
				'rs_fb_useful'  => '9',
				'rs_fb_comment' => "Θα ήθελα <b>γραφήματα</b>\nανά μήνα",
			)
		);
		$this->assertStringContainsString( 'rs_fb_msg=ok', $to );
		$a = RS_Feedback::answer( 'Άννα' );
		$this->assertSame( 4, $a['s'] );
		$this->assertSame( 5, $a['speed'] );
		$this->assertSame( 0, $a['useful'], 'out of range = not given' );
		$this->assertSame( 0, $a['ease'] );
		$this->assertSame( "Θα ήθελα γραφήματα\nανά μήνα", $a['comment'] );
		$this->assertSame( 'email', $a['source'] );
		$this->assertCount( 1, $this->mails, 'admin notified of the comment' );
		$this->assertSame( 'admin@example.com', $this->mails[0]['to'] );
		$this->assertStringContainsString( 'Άννα', $this->mails[0]['subject'] );

		// The same link again: replaces it; the same comment notifies nobody.
		$this->submit(
			array(
				RS_Feedback::QV => $tok,
				'rs_fb_s'       => '2',
				'rs_fb_comment' => "Θα ήθελα γραφήματα\nανά μήνα",
			)
		);
		$this->assertSame( 2, RS_Feedback::answer( 'Άννα' )['s'] );
		$this->assertCount( 1, $this->mails );
		$sum = RS_Feedback::summary();
		$this->assertSame( 1, $sum['count'] );
		$this->assertSame( 2.0, (float) $sum['average'] );
		$this->assertSame( 1, $sum['distribution'][2] );
	}

	public function test_bad_or_expired_token_or_missing_stars_store_nothing() {
		$this->assertStringContainsString( 'rs_fb_msg=x', $this->submit( array( RS_Feedback::QV => str_repeat( 'a', 40 ), 'rs_fb_s' => '5' ) ) );
		$tok = RS_Feedback::token( 'Άννα' );
		$this->assertStringContainsString( 'rs_fb_msg=need', $this->submit( array( RS_Feedback::QV => $tok, 'rs_fb_s' => '0' ) ) );
		$this->assertTrue( RS_Emails::set_email_map( array( 'Άννα' => 'new@example.com' ) ) );
		$this->assertStringContainsString( 'rs_fb_msg=x', $this->submit( array( RS_Feedback::QV => $tok, 'rs_fb_s' => '5' ) ) );
		$this->assertNull( RS_Feedback::answer( 'Άννα' ) );
	}

	public function test_bad_nonce_or_cross_site_post_does_nothing() {
		$tok      = RS_Feedback::token( 'Άννα' );
		$_POST    = array(
			'rs_fb_submit'  => '1',
			'rs_fb_nonce'   => 'nope',
			RS_Feedback::QV => $tok,
			'rs_fb_s'       => '5',
		);
		$_REQUEST = $_POST;
		RS_Feedback::route();
		$_POST['rs_fb_nonce']            = wp_create_nonce( 'rs_fb' );
		$_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
		RS_Feedback::route();
		unset( $_SERVER['HTTP_SEC_FETCH_SITE'] );
		$this->assertNull( RS_Feedback::answer( 'Άννα' ) );
	}

	public function test_test_answers_stay_out_of_averages_and_can_be_cleared() {
		RS_Feedback::save( 'Άννα', array( 's' => 5 ), 'email' );
		RS_Feedback::save( 'ΓΛΑΡΟΛΥΚΟΙ', array( 's' => 1, 'comment' => 'δοκιμή' ), 'email', true );
		$sum = RS_Feedback::summary();
		$this->assertSame( 1, $sum['count'] );
		$this->assertSame( 5.0, (float) $sum['average'] );
		$this->assertSame( 1, $sum['tests'] );
		$this->assertCount( 2, $sum['answers'] );
		$this->assertCount( 1, RS_Feedback::summary( false )['answers'] );
		$this->assertSame( 0, $sum['comments'] );
		$this->assertSame( 1, RS_Feedback::clear_tests() );
		$this->assertSame( 0, RS_Feedback::summary()['tests'] );
		$this->assertSame( 5, RS_Feedback::answer( 'Άννα' )['s'] );
	}

	public function test_sub_averages_count_only_given_ratings() {
		RS_Feedback::save( 'Άννα', array( 's' => 4, 'speed' => 5 ), 'email' );
		RS_Feedback::save( 'Βασίλης', array( 's' => 2, 'speed' => 2, 'ease' => 3 ), 'portal' );
		$sum = RS_Feedback::summary();
		$this->assertSame( 3.0, (float) $sum['average'] );
		$this->assertSame( 3.5, (float) $sum['subs']['speed']['average'] );
		$this->assertSame( 2, $sum['subs']['speed']['count'] );
		$this->assertNull( $sum['subs']['useful']['average'] );
		$this->assertSame( 3.0, (float) $sum['subs']['ease']['average'] );
		$this->assertSame( 3, $sum['beneficiaries'] );
	}

	public function test_only_beneficiaries_can_be_saved() {
		$this->assertWPError( RS_Feedback::save( 'Κάποιος', array( 's' => 5 ), 'email' ) );
		$this->assertSame( '', RS_Feedback::token( 'Κάποιος' ) );
	}

	public function test_comment_is_capped_and_labels_fall_back() {
		RS_Feedback::save( 'Άννα', array( 's' => 3, 'comment' => str_repeat( 'α', 1500 ) ), 'email' );
		$this->assertSame( RS_Feedback::MAX_COMMENT, mb_strlen( RS_Feedback::answer( 'Άννα' )['comment'] ) );
		$s = RS_Feedback::save_settings( false, array( 'speed' => '<b>Γρήγορο</b>', 'useful' => '' ) );
		$this->assertSame( 'Γρήγορο', $s['labels']['speed'] );
		$this->assertSame( 'Χρησιμότητα', $s['labels']['useful'] );
		$this->assertFalse( $s['notify'] );
	}

	public function test_csv_cells_cannot_start_a_formula() {
		// csv() writes every row through Core's Noxpress_Safe::csv_row().
		$this->assertSame( "'=1+1", Noxpress_Safe::csv_cell( '=1+1' ) );
		$this->assertSame( "'@x", Noxpress_Safe::csv_cell( '@x' ) );
		$this->assertSame( 'Καλό', Noxpress_Safe::csv_cell( 'Καλό' ) );
	}

	public function test_privacy_export_and_erase() {
		RS_Feedback::save( 'Άννα', array( 's' => 4, 'comment' => 'ωραίο' ), 'email' );
		$ex  = RS_Privacy::export( 'anna@example.com' );
		$grp = array_column( $ex['data'], 'group_id' );
		$this->assertContains( 'rs-portal-feedback', $grp );
		$er = RS_Privacy::erase( 'anna@example.com' );
		$this->assertTrue( $er['items_removed'] );
		$this->assertNull( RS_Feedback::answer( 'Άννα' ) );
	}

	public function test_ability_lists_names_without_addresses() {
		RS_Feedback::save( 'Άννα', array( 's' => 4, 'comment' => 'ωραίο' ), 'email' );
		$r = RS_Feedback::ab_list( array() );
		$this->assertSame( 'Άννα', $r['answers'][0]['name'] );
		$this->assertStringNotContainsString( '@', wp_json_encode( $r ) );
	}
}
