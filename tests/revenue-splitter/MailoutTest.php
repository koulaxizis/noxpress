<?php
/**
 * Revenue Splitter 1.30.0: «RS Αποστολή» (one e-mail per beneficiary,
 * exactly once, throttle, pause, cancel, late guard) and the portal guide
 * («Στείλε μου τον οδηγό», fixed address).
 */
class RS_MailoutTest extends Nox_TestCase {

	/** @var array[] wp_mail() arguments of this test. */
	private $mails = array();

	/** @var bool What pre_wp_mail answers (null = really "send"). */
	private $fail = false;

	/** @var int A PDF attachment. */
	private $pdf = 0;

	public function set_up() {
		parent::set_up();
		update_option(
			RS_Beneficiaries::OPTION_KEY,
			wp_json_encode(
				array(
					array( 'name' => 'Άννα', 'percent' => 10 ),
					array( 'name' => 'Βασίλης', 'percent' => 10 ),
					array( 'name' => 'Γιώργος', 'percent' => 10 ),
					array( 'name' => 'ΓΛΑΡΟΛΥΚΟΙ', 'percent' => 10 ),
					array( 'name' => 'Χωρίς Email', 'percent' => 5 ),
					array( 'name' => 'Ίδιο Email', 'percent' => 5 ),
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
					'Γιώργος'    => 'gio@example.com',
					'ΓΛΑΡΟΛΥΚΟΙ' => 'hub@example.com',
					'Ίδιο Email' => 'anna@example.com',
				)
			)
		);
		delete_option( RS_Mailout::OPT );
		delete_option( RS_Mailout::OPT_DB );
		delete_option( RS_Mailout::LOCK );
		delete_option( RS_Guide::OPT );
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . RS_Mailout::table() ); // phpcs:ignore
		delete_transient( 'rs_mailout_tests' );
		wp_clear_scheduled_hook( RS_Mailout::HOOK );
		$this->mails = array();
		$this->fail  = false;
		add_filter( 'pre_wp_mail', array( $this, 'capture' ), 10, 2 );
		$this->pdf = $this->make_pdf();
	}

	public function tear_down() {
		remove_filter( 'pre_wp_mail', array( $this, 'capture' ), 10 );
		parent::tear_down();
	}

	public function capture( $null, $atts ) {
		if ( $this->fail ) {
			do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'SMTP Error: could not reach x@y.z' ) );
			return false;
		}
		$this->mails[] = $atts;
		return true;
	}

	private function make_pdf(): int {
		$up   = wp_upload_dir();
		$path = trailingslashit( $up['path'] ) . 'odigos-' . wp_generate_password( 6, false ) . '.pdf';
		file_put_contents( $path, "%PDF-1.4\n% test\n" . str_repeat( 'x', 2000 ) . "\n%%EOF\n" ); // phpcs:ignore
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'application/pdf',
				'post_title'     => 'Οδηγός',
				'post_status'    => 'inherit',
			),
			$path
		);
		return (int) $id;
	}

	private function draft( array $more = array() ): void {
		$r = RS_Mailout::save_draft(
			array_merge(
				array(
					'subject'    => 'Το portal σου, {όνομα}',
					'body'       => '<p>Γεια σου {όνομα}</p><p><a href="{portal}">Portal</a></p><script>alert(1)</script>',
					'attachment' => $this->pdf,
					'reply_to'   => 'hub@example.com',
					'rate'       => 2,
					'exclude'    => array( 'ΓΛΑΡΟΛΥΚΟΙ' ),
				),
				$more
			)
		);
		$this->assertIsArray( $r );
	}

	private function to( array $m ): string {
		return is_array( $m['to'] ) ? implode( ',', $m['to'] ) : (string) $m['to'];
	}

	private function run_until_done( int $max = 20 ): int {
		$ticks = 0;
		while ( $ticks < $max && in_array( RS_Mailout::campaign()['state'], array( 'scheduled', 'running' ), true ) ) {
			RS_Mailout::tick();
			++$ticks;
		}
		return $ticks;
	}

	public function test_recipients_skip_missing_excluded_and_shared_addresses() {
		$this->draft();
		$r = RS_Mailout::recipients( RS_Mailout::campaign() );
		$this->assertSame( array( 'Άννα', 'Βασίλης', 'Γιώργος' ), array_column( $r['send'], 'who' ) );
		$this->assertSame( array( 'ΓΛΑΡΟΛΥΚΟΙ' ), $r['excluded'] );
		$this->assertSame( array( 'Χωρίς Email' ), $r['no_email'] );
		$this->assertSame( array( 'Ίδιο Email' ), $r['duplicate'] );
	}

	public function test_message_escapes_name_strips_script_and_fills_portal() {
		$this->draft();
		$m = RS_Mailout::message( RS_Mailout::campaign(), '<b>Άννα</b>' );
		$this->assertStringNotContainsString( '<script', $m['html'] );
		$this->assertStringContainsString( '&lt;b&gt;Άννα&lt;/b&gt;', $m['html'] );
		$this->assertStringNotContainsString( '{portal}', $m['html'] );
		$this->assertSame( 'Το portal σου, <b>Άννα</b>', $m['subject'] );
	}

	public function test_schedule_needs_the_dry_run_count() {
		$this->draft();
		$r = RS_Mailout::schedule( 'now', 5 );
		$this->assertWPError( $r );
		$this->assertSame( 'draft', RS_Mailout::campaign()['state'] );
		$this->assertIsArray( RS_Mailout::schedule( 'now', 3 ) );
		$this->assertSame( 'scheduled', RS_Mailout::campaign()['state'] );
		// Nothing changes while scheduled.
		$this->assertWPError( RS_Mailout::save_draft( array( 'subject' => 'x' ) ) );
		$this->assertWPError( RS_Mailout::schedule( 'now', 3 ) );
	}

	public function test_each_person_gets_exactly_one_mail_with_one_recipient_and_the_pdf() {
		$this->draft();
		RS_Mailout::schedule( 'now', 3 );
		$this->run_until_done();
		$this->assertSame( 'done', RS_Mailout::campaign()['state'] );
		$this->assertCount( 3, $this->mails );
		$tos = array_map( array( $this, 'to' ), $this->mails );
		sort( $tos );
		$this->assertSame( array( 'anna@example.com', 'gio@example.com', 'vas@example.com' ), $tos );
		foreach ( $this->mails as $m ) {
			$this->assertStringNotContainsString( ',', $this->to( $m ) );
			$h = implode( "\n", (array) $m['headers'] );
			$this->assertStringNotContainsStringIgnoringCase( 'bcc', $h );
			$this->assertStringNotContainsStringIgnoringCase( 'cc:', $h );
			$this->assertStringContainsString( 'Reply-To: hub@example.com', $h );
			$this->assertCount( 1, (array) $m['attachments'] );
		}
		// More cron runs, a double click: nothing more goes.
		RS_Mailout::tick();
		RS_Mailout::tick();
		$this->assertCount( 3, $this->mails );
		$st = RS_Mailout::status();
		$this->assertSame( 3, $st['counts']['sent'] );
		$this->assertStringNotContainsString( 'anna@example.com', wp_json_encode( $st ), 'the ability status masks addresses' );
	}

	public function test_throttle_sends_rate_per_run() {
		$this->draft( array( 'rate' => 1 ) );
		RS_Mailout::schedule( 'now', 3 );
		RS_Mailout::tick();
		$this->assertCount( 1, $this->mails );
		$this->assertNotFalse( wp_next_scheduled( RS_Mailout::HOOK ) );
		RS_Mailout::tick();
		$this->assertCount( 2, $this->mails );
	}

	public function test_a_held_lock_sends_nothing() {
		$this->draft();
		RS_Mailout::schedule( 'now', 3 );
		add_option( RS_Mailout::LOCK, (string) time(), '', 'no' );
		RS_Mailout::tick();
		$this->assertCount( 0, $this->mails );
		// A lock of a dead request (older than 5 minutes) is taken over.
		update_option( RS_Mailout::LOCK, (string) ( time() - 400 ) );
		RS_Mailout::tick();
		$this->assertCount( 2, $this->mails );
	}

	public function test_interrupted_send_is_unknown_and_never_resent() {
		$this->draft();
		RS_Mailout::schedule( 'now', 3 );
		global $wpdb;
		$t = RS_Mailout::table();
		// Anna's row was claimed by a request that died during wp_mail.
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET state = 'sending', tries = 1, updated = %s WHERE email = %s", gmdate( 'Y-m-d H:i:s', time() - 3600 ), 'anna@example.com' ) ); // phpcs:ignore
		$this->run_until_done();
		$tos = array_map( array( $this, 'to' ), $this->mails );
		$this->assertNotContains( 'anna@example.com', $tos );
		$this->assertCount( 2, $this->mails );
		$this->assertSame( 1, RS_Mailout::status()['counts']['unknown'] );
	}

	public function test_failed_mail_is_tried_three_times_then_failed() {
		$this->draft( array( 'rate' => 5 ) );
		RS_Mailout::schedule( 'now', 3 );
		$this->fail = true;
		$this->run_until_done();
		$st = RS_Mailout::status();
		$this->assertSame( 3, $st['counts']['failed'] );
		foreach ( $st['rows'] as $row ) {
			$this->assertSame( 3, $row['tries'] );
			$this->assertStringNotContainsString( 'x@y.z', $row['note'], 'addresses are scrubbed from errors' );
		}
	}

	public function test_pause_resume_and_cancel() {
		$this->draft( array( 'rate' => 1 ) );
		RS_Mailout::schedule( 'now', 3 );
		RS_Mailout::tick();
		$this->assertCount( 1, $this->mails );
		$this->assertIsArray( RS_Mailout::control( 'pause' ) );
		RS_Mailout::tick();
		$this->assertCount( 1, $this->mails, 'nothing goes while paused' );
		RS_Mailout::control( 'resume' );
		RS_Mailout::tick();
		$this->assertCount( 2, $this->mails );
		RS_Mailout::control( 'cancel' );
		RS_Mailout::tick();
		$this->assertCount( 2, $this->mails );
		$this->assertSame( 1, RS_Mailout::status()['counts']['cancelled'] );
		$this->assertWPError( RS_Mailout::control( 'resume' ) );
	}

	public function test_future_schedule_waits_and_late_one_pauses() {
		$this->draft();
		$when = wp_date( 'Y-m-d H:i', time() + 2 * HOUR_IN_SECONDS );
		$this->assertIsArray( RS_Mailout::schedule( $when, 3 ) );
		RS_Mailout::tick();
		$this->assertCount( 0, $this->mails );
		$c          = RS_Mailout::campaign();
		$c['start'] = time() - 13 * HOUR_IN_SECONDS;
		update_option( RS_Mailout::OPT, $c, false );
		RS_Mailout::tick();
		$this->assertCount( 0, $this->mails );
		$c = RS_Mailout::campaign();
		$this->assertSame( 'paused', $c['state'] );
		$this->assertSame( 'late', $c['note'] );
		$this->assertWPError( RS_Mailout::schedule( '2020-01-01 11:00', 3 ) );
	}

	public function test_changed_address_after_scheduling_is_skipped() {
		$this->draft();
		RS_Mailout::schedule( 'now', 3 );
		RS_Emails::merge_email_map( array( 'Βασίλης' => 'new@example.com' ) );
		RS_Emails::clear_cache();
		$this->run_until_done();
		$tos = array_map( array( $this, 'to' ), $this->mails );
		$this->assertNotContains( 'new@example.com', $tos );
		$this->assertNotContains( 'vas@example.com', $tos );
		$this->assertSame( 1, RS_Mailout::status()['counts']['skipped'] );
	}

	public function test_test_mail_is_marked_and_not_part_of_the_send() {
		$this->draft();
		$r = RS_Mailout::test( 'ΓΛΑΡΟΛΥΚΟΙ' );
		$this->assertTrue( $r['accepted'] );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'hub@example.com', $this->to( $this->mails[0] ) );
		$this->assertStringStartsWith( '[ΔΟΚΙΜΗ]', $this->mails[0]['subject'] );
		$this->assertSame( 'draft', RS_Mailout::campaign()['state'] );
		$this->assertWPError( RS_Mailout::test( 'Χωρίς Email' ) );
	}

	public function test_attachment_must_be_a_pdf() {
		$up   = wp_upload_dir();
		$path = trailingslashit( $up['path'] ) . 'fake.pdf';
		file_put_contents( $path, 'not a pdf' ); // phpcs:ignore
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'application/pdf',
				'post_title'     => 'Fake',
				'post_status'    => 'inherit',
			),
			$path
		);
		$this->assertWPError( RS_Mailout::save_draft( array( 'attachment' => $id ) ) );
		$this->assertWPError( RS_Guide::save( $id, true ) );
	}

	public function test_guide_goes_only_to_an_address_on_file_with_a_limit() {
		$this->assertIsArray( RS_Guide::save( $this->pdf, true ) );
		RS_Guide::send( 'nobody@example.com' );
		$this->assertCount( 0, $this->mails );
		RS_Guide::send( 'GIO@example.com' );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'gio@example.com', $this->to( $this->mails[0] ) );
		$this->assertCount( 1, (array) $this->mails[0]['attachments'] );
		RS_Guide::send( 'gio@example.com' );
		RS_Guide::send( 'gio@example.com' );
		RS_Guide::send( 'gio@example.com' );
		$this->assertCount( 3, $this->mails, 'three an hour per beneficiary' );
		delete_transient( 'rs_rl_g_' . md5( 'Γιώργος' ) );
	}

	public function test_guide_url_is_fixed_when_the_file_changes() {
		RS_Guide::save( $this->pdf, true );
		$a = RS_Guide::info();
		RS_Guide::save( $this->make_pdf(), true );
		$b = RS_Guide::info();
		$this->assertNotSame( $a['attachment_id'], $b['attachment_id'] );
		$this->assertSame( $a['url'], $b['url'] );
		$this->assertStringContainsString( 'rs_guide=pdf', $b['url'] );
	}
}
