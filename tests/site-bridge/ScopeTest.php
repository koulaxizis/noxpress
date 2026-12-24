<?php
/**
 * Site Bridge 1.17.0: scoped write windows (SBR_Scope) — what a range of
 * the schedule with a scope lets through, approval by hash, the trip after
 * three refusals, proposals, and the ranges in the schedule.
 */
class SBR_ScopeTest extends Nox_TestCase {

	/** @var int */
	private $admin;

	public function set_up() {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		update_option(
			SBR_Settings::OPT,
			array(
				'site'   => true,
				'level'  => 'write',
				'run_as' => $this->admin,
			)
		);
		delete_option( SBR_Scope::OPTION );
		delete_option( SBR_Scope::STATE );
		delete_option( SBR_Schedule::OPTION );
		delete_option( SBR_Schedule::STATE );
		delete_option( SBR_Settings::WINDOW );
		self::reset_caches();
	}

	/** An approved scope, made in WP admin. */
	private function scope( array $raw = array() ): string {
		$id = SBR_Scope::save(
			'',
			$raw + array(
				'name'  => 'Book Feed: products',
				'perms' => array( 'products', 'media' ),
			),
			true,
			'chris'
		);
		$this->assertIsString( $id );
		return $id;
	}

	/** A range of the schedule from 30 minutes ago to 30 minutes ahead, with $scope. */
	private function range_now( string $scope ): void {
		$from = time() - 30 * MINUTE_IN_SECONDS;
		$days = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$days[ (string) $d ] = array();
		}
		$days[ wp_date( 'N', $from ) ] = array( array( wp_date( 'H:i', $from ), wp_date( 'H:i', time() + 30 * MINUTE_IN_SECONDS ), $scope ) );
		SBR_Schedule::save(
			array(
				'on'   => true,
				'days' => $days,
			)
		);
		self::reset_caches();
	}

	private function write( string $method, string $route, array $extra = array() ): ?array {
		return SBR_Scope::check( 'rest_write', 'write', array( 'method' => $method, 'route' => $route ) + $extra );
	}

	public function test_a_range_without_a_scope_is_full() {
		$this->range_now( '' );
		$this->assertGreaterThan( 0, SBR_Settings::window_until() );
		$this->assertNull( SBR_Scope::current() );
		$this->assertNull( $this->write( 'POST', '/wc/v3/orders/1' ) );
	}

	public function test_an_approved_scope_lets_through_only_its_routes() {
		$this->range_now( $this->scope() );
		$this->assertNotNull( SBR_Scope::current() );
		$this->assertNull( $this->write( 'PUT', '/wc/v3/products/12' ) );
		$this->assertNull( $this->write( 'POST', '/wc/v3/products/12/variations/3' ) );
		$this->assertNull( $this->write( 'POST', '/wp/v2/media/5' ) );
		$this->assertNull( $this->write( 'POST', 'wp/v2/product_cat' ) );
		$r = $this->write( 'POST', '/wc/v3/orders/1' );
		$this->assertSame( 'window_scope', $r[0] );
		$this->assertStringContainsString( 'orders', $r[1] );
		$this->assertSame( 'window_scope', $this->write( 'POST', '/wp/v2/posts/1' )[0] );
	}

	public function test_routes_that_hide_their_target_need_no_permission_at_all() {
		$this->assertSame( '', SBR_Scope::route_perm( '/wc/v3/products/../orders/1' ) );
		$this->assertSame( '', SBR_Scope::route_perm( '/wc/v3/products//1' ) );
		$this->assertSame( '', SBR_Scope::route_perm( '/wc/v3/products/1?x=1' ) );
		$this->assertSame( '', SBR_Scope::route_perm( '/wp/v2/widgets/1' ) );
		$this->assertSame( '', SBR_Scope::route_perm( '/other-plugin/v1/settings' ) );
		$this->assertSame( 'products', SBR_Scope::route_perm( '/wc/v3/products/12' ) );
		$this->assertSame( 'content', SBR_Scope::route_perm( '/wp/v2/pages/3' ) );
		$this->assertSame( 'coupons', SBR_Scope::route_perm( '/wc/v2/coupons/3' ) );
	}

	public function test_deletions_need_the_switch() {
		$this->range_now( $this->scope() );
		$this->assertSame( 'window_scope', $this->write( 'DELETE', '/wc/v3/products/12' )[0] );
		$this->assertSame( 'window_scope', $this->write( 'POST', '/wc/v3/products/12', array( 'query' => array( 'force' => 'true' ) ) )[0] );
		$this->assertNull( $this->write( 'POST', '/wc/v3/products/12', array( 'query' => array( 'force' => 'false' ) ) ) );

		$this->range_now( $this->scope( array( 'delete' => true ) ) );
		$this->assertNull( $this->write( 'DELETE', '/wc/v3/products/12' ) );
	}

	public function test_admin_tools_and_destructive_abilities_never_run_in_a_scope() {
		$this->range_now( $this->scope( array( 'abilities' => "book-feed/import\nbook-feed/rule-delete" ) ) );
		$this->assertSame( 'window_scope', SBR_Scope::check( 'plugins_update', 'admin', array( 'plugins' => array( 'all' ) ) )[0] );
		$this->assertSame( 'window_scope', SBR_Scope::check( 'ability_run', 'admin', array( 'name' => 'book-feed/rule-delete' ) )[0] );
		$this->assertNull( SBR_Scope::check( 'ability_run', 'write', array( 'name' => 'book-feed/import' ) ) );
		$this->assertSame( 'window_scope', SBR_Scope::check( 'ability_run', 'write', array( 'name' => 'book-feed/sync-start' ) )[0] );
	}

	public function test_options_and_tools_need_their_exact_names() {
		$this->range_now( $this->scope( array( 'options' => 'blogdescription' ) ) );
		$this->assertNull( SBR_Scope::check( 'option_set', 'write', array( 'name' => 'blogdescription' ) ) );
		$this->assertSame( 'window_scope', SBR_Scope::check( 'option_set', 'write', array( 'name' => 'BlogDescription' ) )[0] );
		$this->assertSame( 'window_scope', SBR_Scope::check( 'cache_flush', 'write', array() )[0] );
		$this->assertNull( SBR_Scope::check( 'write_window_close', 'write', array() ) );
	}

	public function test_uploads_attached_to_a_post_need_its_permission() {
		$this->range_now( $this->scope() );
		$page    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->assertNull( SBR_Scope::check( 'media_upload_from_url', 'write', array( 'url' => 'https://example.org/a.jpg', 'post_id' => $product ) ) );
		$this->assertSame( 'window_scope', SBR_Scope::check( 'media_upload_from_url', 'write', array( 'url' => 'https://example.org/a.jpg', 'post_id' => $page ) )[0] );
	}

	public function test_a_pending_or_changed_scope_leaves_the_range_full() {
		$id = SBR_Scope::save( '', array( 'name' => 'Pending', 'perms' => array( 'products' ) ), false, 'chris' );
		$this->range_now( $id );
		$this->assertNull( SBR_Scope::current() );
		$this->assertSame( 'Pending', SBR_Scope::current_pending()['name'] );
		$this->assertNull( $this->write( 'POST', '/wc/v3/orders/1' ) );

		SBR_Scope::approve( $id, 'admin', 'chris' );
		self::reset_caches();
		$this->assertNotNull( SBR_Scope::current() );

		// A change of what it allows needs a new approval.
		SBR_Scope::save( $id, array( 'name' => 'Pending', 'perms' => array( 'products', 'orders' ) ), false, 'chris' );
		self::reset_caches();
		$this->assertFalse( SBR_Scope::approved( SBR_Scope::get( $id ) ) );
		$this->assertNull( SBR_Scope::current() );

		// A stored scope whose permissions were edited behind its hash is not approved.
		SBR_Scope::approve( $id, 'admin', 'chris' );
		$raw                  = get_option( SBR_Scope::OPTION );
		$raw[ $id ]['perms'][] = 'content';
		update_option( SBR_Scope::OPTION, $raw );
		self::reset_caches();
		$this->assertNull( SBR_Scope::current() );
	}

	public function test_a_window_opened_by_hand_is_full() {
		$this->range_now( $this->scope() );
		SBR_Settings::open_window( 30 );
		self::reset_caches();
		$this->assertNull( SBR_Scope::current() );
		$this->assertNull( $this->write( 'POST', '/wc/v3/orders/1' ) );
	}

	public function test_the_third_refusal_pauses_the_range() {
		$this->range_now( $this->scope() );
		$this->write( 'POST', '/wc/v3/orders/1' );
		$this->write( 'POST', '/wc/v3/orders/2' );
		$this->assertGreaterThan( 0, SBR_Schedule::open_until() );
		$r = $this->write( 'POST', '/wc/v3/orders/3' );
		$this->assertStringContainsString( 'now closed', $r[1] );
		self::reset_caches();
		$this->assertSame( 0, SBR_Settings::window_until() );
		$this->assertGreaterThan( 0, SBR_Schedule::paused_until() );
	}

	public function test_writes_stop_at_the_cap() {
		$this->range_now( $this->scope( array( 'max' => 2 ) ) );
		$this->assertNull( $this->write( 'PUT', '/wc/v3/products/1' ) );
		$this->assertNull( $this->write( 'PUT', '/wc/v3/products/2' ) );
		$this->assertSame( 0, SBR_Scope::writes_left( SBR_Scope::current() ) );
		$this->assertSame( 'window_scope', $this->write( 'PUT', '/wc/v3/products/3' )[0] );
	}

	public function test_the_gate_refuses_before_the_tool_runs() {
		$this->range_now( $this->scope() );
		$r = SBR_Site::execute(
			'rest_write',
			array(
				'method' => 'POST',
				'route'  => '/wc/v3/orders',
				'body'   => array( 'status' => 'pending' ),
			),
			array(
				'scopes' => array( 'read', 'write' ),
				'client' => 'test',
			)
		);
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 'window_scope', $r['error']['code'] );
	}

	public function test_ranges_with_different_scopes_never_overlap() {
		$a       = $this->scope();
		$dropped = SBR_Schedule::save(
			array(
				'on'   => true,
				'days' => array(
					'1' => array( array( '10:30', '11:30', $a ), array( '11:00', '12:00', '' ) ),
					'2' => array( array( '10:30', '11:30', $a ), array( '11:30', '20:00', '' ) ),
				),
			)
		);
		$this->assertSame( 1, $dropped );
		$s = SBR_Schedule::get();
		$this->assertCount( 1, $s['days']['1'] );
		$this->assertCount( 2, $s['days']['2'] );

		// Touching ranges stay separate stretches, each with its own scope.
		$tue = new DateTimeImmutable( 'next tuesday 00:00', wp_timezone() );
		$w   = SBR_Schedule::windows( $tue->getTimestamp(), $tue->getTimestamp() + DAY_IN_SECONDS );
		$this->assertCount( 2, $w );
		$this->assertSame( $a, $w[0][2] );
		$this->assertSame( '', $w[1][2] );
		$this->assertSame( $w[0][1], $w[1][0] );
	}

	public function test_proposals_are_pending_and_the_hub_can_only_narrow() {
		$r = SBR_Scope::propose(
			array(
				'name'  => 'Book Feed',
				'perms' => array( 'products', 'nope' ),
				'range' => array(
					'days' => array( 1 ),
					'from' => '10:30',
					'to'   => '11:30',
				),
			)
		);
		$this->assertSame( 'pending', $r['status'] );
		$this->assertSame( array( 'products' ), $r['scope']['perms'] );
		$id = $r['id'];

		// The Hub approves: no range is added to the schedule.
		$res = SBR_Scope::approve( $id, 'hub', 'phone' );
		$this->assertSame( 'missing', $res['range'] );
		$this->assertSame( array(), SBR_Schedule::get()['days']['1'] );

		// An approved scope is not removed from the Hub.
		$this->assertWPError( SBR_Scope::remove( $id, 'hub', 'phone' ) );
		$this->assertTrue( SBR_Scope::remove( $id, 'admin', 'chris' ) );

		// A full range that matches the proposal gets the scope when the Hub approves.
		SBR_Schedule::save( array( 'on' => true, 'days' => array( '1' => array( array( '10:30', '11:30', '' ) ) ) ) );
		$id  = SBR_Scope::propose( array( 'name' => 'B', 'perms' => array( 'products' ), 'range' => array( 'days' => array( 1 ), 'from' => '10:30', 'to' => '11:30' ) ) )['id'];
		$res = SBR_Scope::approve( $id, 'hub', 'phone' );
		$this->assertSame( 'attached', $res['range'] );
		$this->assertSame( $id, SBR_Schedule::get()['days']['1'][0][2] );

		// WP admin may add the proposed range.
		$id  = SBR_Scope::propose( array( 'name' => 'C', 'perms' => array( 'orders' ), 'range' => array( 'days' => array( 3 ), 'from' => '09:00', 'to' => '10:00' ) ) )['id'];
		$res = SBR_Scope::approve( $id, 'admin', 'chris', true );
		$this->assertSame( 'added', $res['range'] );
		$this->assertSame( array( '09:00', '10:00', $id ), SBR_Schedule::get()['days']['3'][0] );
	}

	public function test_a_proposal_needs_something_to_allow_and_no_tool_writes_the_options() {
		$this->assertWPError( SBR_Scope::propose( array( 'name' => 'Empty', 'perms' => array() ) ) );
		$this->assertNotSame( '', SBR_Guard::blocked_option( SBR_Scope::OPTION ) );
		$this->assertNotSame( '', SBR_Guard::blocked_option( SBR_Scope::STATE ) );
	}

	public function test_deleting_a_scope_makes_its_ranges_full() {
		$id = $this->scope();
		$this->range_now( $id );
		$this->assertNotNull( SBR_Scope::current() );
		SBR_Scope::remove( $id, 'admin', 'chris' );
		self::reset_caches();
		$this->assertNull( SBR_Scope::current() );
		foreach ( SBR_Schedule::get()['days'] as $ranges ) {
			foreach ( $ranges as $r ) {
				$this->assertSame( '', $r[2] );
			}
		}
	}
}
