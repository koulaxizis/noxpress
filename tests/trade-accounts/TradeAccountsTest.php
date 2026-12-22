<?php
/**
 * Trade Accounts 1.13.2: feed passwords, existing customers, background
 * work and the feed's rate limit (full scan before stable, 2026-12).
 */
class TradeAccountsTest extends Nox_TestCase {

	private function admin(): int {
		$id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $id );
		return $id;
	}

	public function test_feed_password_signs_in_nowhere_without_the_feed() {
		if ( class_exists( 'TRA_Feed' ) ) {
			$this->markTestSkipped( 'The feed module is loaded in this run.' );
		}
		$this->assertNotFalse( has_action( 'wp_authenticate_application_password_errors', array( 'TRA_Accounts', 'scope_password' ) ) );
		$error = new WP_Error();
		TRA_Accounts::scope_password( $error, null, array( 'app_id' => TRA_Accounts::APP_ID ) );
		$this->assertSame( array( 'tra_feed_only' ), $error->get_error_codes() );

		$other = new WP_Error();
		TRA_Accounts::scope_password( $other, null, array( 'app_id' => 'something-else' ) );
		$this->assertFalse( $other->has_errors() );
	}

	public function test_existing_customer_becomes_trade_only_when_confirmed() {
		$this->admin();
		$cust = self::factory()->user->create(
			array(
				'role'       => 'customer',
				'user_email' => 'shop@bookstore.test',
			)
		);
		$err = TRA_Accounts::create( array( 'email' => 'shop@bookstore.test' ) );
		$this->assertWPError( $err );
		$this->assertSame( 'tra_exists', $err->get_error_code() );
		$this->assertFalse( TRA_Accounts::is_trade( $cust ) );

		$this->assertSame( $cust, TRA_Accounts::create( array( 'email' => 'shop@bookstore.test', 'convert' => true ) ) );
		TRA_Accounts::flush();
		$this->assertTrue( TRA_Accounts::is_trade( $cust ) );

		// A new e-mail needs no confirmation.
		$new = TRA_Accounts::create( array( 'email' => 'new@bookstore.test' ) );
		$this->assertIsInt( $new );
	}

	public function test_feed_passwords_are_parked_while_deactivated() {
		$this->admin();
		$uid = (int) TRA_Accounts::create( array( 'email' => 'park@bookstore.test' ) );
		WP_Application_Passwords::create_new_application_password( $uid, array( 'name' => TRA_Accounts::APP_NAME, 'app_id' => TRA_Accounts::APP_ID ) );
		WP_Application_Passwords::create_new_application_password( $uid, array( 'name' => 'Other app' ) );
		$this->assertCount( 1, TRA_Accounts::passwords( $uid ) );

		$this->assertSame( 1, TRA_Accounts::park() );
		$this->assertCount( 0, TRA_Accounts::passwords( $uid ) );
		$this->assertCount( 1, WP_Application_Passwords::get_user_application_passwords( $uid ), 'Other passwords stay.' );

		$this->assertSame( 1, TRA_Accounts::unpark() );
		$this->assertCount( 1, TRA_Accounts::passwords( $uid ) );
		$this->assertCount( 2, WP_Application_Passwords::get_user_application_passwords( $uid ) );
		$this->assertSame( '', get_user_meta( $uid, 'tra_pw_parked', true ) );
	}

	public function test_no_trade_prices_in_background_work() {
		require_once NOX_REPO . '/plugins/trade-accounts/includes/class-pricing.php';
		$m = new ReflectionMethod( 'TRA_Pricing', 'background' );
		$m->setAccessible( true );
		$this->assertFalse( $m->invoke( null ) );
		do_action( 'action_scheduler_before_process_queue' );
		$this->assertTrue( $m->invoke( null ), 'Inside an Action Scheduler queue run.' );
		do_action( 'action_scheduler_after_process_queue' );
		$this->assertFalse( $m->invoke( null ) );
		do_action( 'action_scheduler_before_execute', 1 );
		$this->assertTrue( $m->invoke( null ), 'Inside one action.' );
		do_action( 'action_scheduler_failed_execution', 1, new Exception( 'x' ) );
		$this->assertFalse( $m->invoke( null ) );
	}

	public function test_feed_rate_limit_counts_and_releases_its_lock() {
		require_once NOX_REPO . '/plugins/trade-accounts/includes/class-feed.php';
		global $wpdb;
		$m = new ReflectionMethod( 'TRA_Feed', 'rate' );
		$m->setAccessible( true );
		$this->assertTrue( $m->invoke( null, 4242 ) );
		$this->assertTrue( $m->invoke( null, 4242 ) );
		$w = get_transient( 'tra_rl_4242' );
		$this->assertSame( 2, (int) $w['n'] );
		$this->assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $wpdb->prefix . 'tra_rl_4242' ) ) );
	}
}
