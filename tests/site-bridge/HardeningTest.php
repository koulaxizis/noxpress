<?php
/**
 * Site Bridge 1.17.0: the hardening that came with scoped windows — batch
 * and theme routes, stored data that does not decode, {name, value} rows,
 * secret names, order e-mails, stored fetch targets, widget queries, rate
 * counters, registrations, the Hub's view of a site and the device list.
 */
class SBR_HardeningTest extends Nox_TestCase {

	public function set_up() {
		parent::set_up();
		update_option( SBR_Settings::OPT, array( 'pii_mask' => true ) );
		self::reset_caches();
	}

	public function test_batch_and_theme_routes_are_refused() {
		foreach ( array( '/wc/v3/products/batch', '/wc/v3/orders/batch', '/wc/v3/products/12/variations/batch', '/wc/v3/products/categories/batch' ) as $r ) {
			$this->assertNotSame( '', SBR_Guard::blocked_route( $r, 'POST' ), $r );
			$this->assertSame( '', SBR_Scope::route_perm( $r ), $r );
		}
		foreach ( array( '/wp/v2/templates', '/wp/v2/template-parts/twentytwentyfive//header', '/wc/v3/orders/5/actions/send_email', '/wc/v3/orders/5/anything' ) as $r ) {
			$this->assertNotSame( '', SBR_Guard::blocked_route( $r, 'POST' ), $r );
		}
		$this->assertSame( '', SBR_Scope::route_perm( '/wp/v2/templates' ) );
		foreach ( array( '/wc/v3/products/12', '/wc/v3/orders', '/wc/v3/orders/5/notes', '/wc/v3/products/12/variations/3', '/wc/v3/products/categories/4', '/wp/v2/posts/1' ) as $r ) {
			$this->assertSame( '', SBR_Guard::blocked_route( $r, 'PUT' ), $r );
		}
	}

	public function test_stored_data_that_does_not_decode_is_hidden() {
		$cut  = substr( serialize( array( 'customer' => array( 'address_1' => 'Odos 1', 'postcode' => '12345' ) ) ), 0, 40 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$rows = SBR_Guard::clean_rows( array( array( 'session_value' => $cut ) ), 'SELECT session_value FROM wp_woocommerce_sessions' );
		$this->assertStringStartsWith( SBR_Guard::MASK, $rows[0]['session_value'] );
		$json = SBR_Guard::clean_rows( array( array( 'data' => '{"postcode":"12345","x":' ) ), 'SELECT data FROM t' );
		$this->assertStringStartsWith( SBR_Guard::MASK, $json[0]['data'] );
		$text = SBR_Guard::clean_rows( array( array( 'post_title' => '[Sale] A book: part 2' ) ), 'SELECT post_title FROM t' );
		$this->assertSame( '[Sale] A book: part 2', $text[0]['post_title'] );
	}

	public function test_name_value_rows_of_any_table_are_judged_by_their_name() {
		$rows = SBR_Guard::clean_rows(
			array(
				array( 'name' => 'smtp_password', 'value' => 'hunter2' ),
				array( 'name' => 'postcode', 'value' => '12345' ),
				array( 'name' => 'color', 'value' => 'red' ),
			),
			'SELECT name, value FROM wp_x_settings'
		);
		$this->assertSame( SBR_Guard::MASK, $rows[0]['value'] );
		$this->assertNotSame( '12345', $rows[1]['value'] );
		$this->assertSame( 'red', $rows[2]['value'] );
	}

	public function test_more_secret_names_and_settings_items() {
		foreach ( array( 'encryption_key', 'app_key', 'client_key', '_two_factor_totp_key', 'passcode', 'dbpass', 'privkey' ) as $n ) {
			$this->assertTrue( SBR_Guard::is_secret( $n ), $n );
		}
		foreach ( array( 'meta_key', 'option_name', 'session_key', 'cache_key', 'post_title' ) as $n ) {
			$this->assertFalse( SBR_Guard::is_secret( $n ), $n );
		}
		$wc = SBR_Guard::clean_tree(
			array(
				array( 'id' => 'my_courier_api_key', 'value' => 'abc123', 'type' => 'text' ),
				array( 'id' => 'some_field', 'value' => 'pw', 'type' => 'password', 'default' => 'x' ),
				array( 'id' => 'woocommerce_store_postcode', 'value' => '12345' ),
				array( 'id' => 'woocommerce_currency', 'value' => 'EUR' ),
			)
		);
		$this->assertSame( SBR_Guard::MASK, $wc[0]['value'] );
		$this->assertSame( SBR_Guard::MASK, $wc[1]['value'] );
		$this->assertSame( SBR_Guard::MASK, $wc[1]['default'] );
		$this->assertNotSame( '12345', $wc[2]['value'] );
		$this->assertSame( 'EUR', $wc[3]['value'] );
		$variant = SBR_Guard::clean_tree( array( 'mailserver_pass ' => 'secret1', 'mailserver_páss' => 'secret2' ) );
		$this->assertSame( SBR_Guard::MASK, $variant['mailserver_pass '] );
		$this->assertSame( SBR_Guard::MASK, $variant['mailserver_páss'] );
		$bare = SBR_Guard::clean_tree( array( 'key' => 'LIC-' . 'TEST-VALUE' ) ); // A made-up licence string.
		$this->assertSame( SBR_Guard::MASK, $bare['key'] );
		$meta = SBR_Guard::clean_tree( array( 'id' => 1, 'key' => 'color', 'value' => 'red' ) );
		$this->assertSame( 'color', $meta['key'] );
	}

	public function test_sql_names_only_in_ascii_and_no_probing_of_personal_fields() {
		global $wpdb;
		$this->assertArrayHasKey( 'error', SBR_Guard::sql( "SELECT `user_emaİl` FROM {$wpdb->users}", 10 ) );
		$this->assertArrayHasKey( 'error', SBR_Guard::sql( "SELECT session_key FROM {$wpdb->prefix}woocommerce_sessions WHERE session_value LIKE '%\"postcode\";s:5:\"1%'", 10 ) );
		$this->assertArrayHasKey( 'error', SBR_Guard::sql( "SELECT session_key FROM {$wpdb->prefix}woocommerce_sessions WHERE session_value LIKE '%@gmail%'", 10 ) );
		$this->assertArrayNotHasKey( 'error', SBR_Guard::sql( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_billing_phone'", 10 ) );
	}

	public function test_adminhash_is_never_written() {
		$this->assertNotSame( '', SBR_Guard::blocked_option( 'adminhash' ) );
	}

	public function test_an_order_e_mail_does_not_change_while_personal_data_is_masked() {
		$this->assertNotSame( '', SBR_Guard::blocked_order_mail( '/wc/v3/orders/5', 'PUT', array( 'billing' => array( 'email' => 'me@attacker.example' ) ) ) );
		$this->assertSame( '', SBR_Guard::blocked_order_mail( '/wc/v3/orders/5', 'PUT', array( 'status' => 'completed' ) ) );
		$this->assertSame( '', SBR_Guard::blocked_order_mail( '/wc/v3/orders', 'POST', array( 'billing' => array( 'email' => 'new@example.org' ) ) ) );
		update_option( SBR_Settings::OPT, array( 'pii_mask' => false ) );
		self::reset_caches();
		$this->assertSame( '', SBR_Guard::blocked_order_mail( '/wc/v3/orders/5', 'PUT', array( 'billing' => array( 'email' => 'me@attacker.example' ) ) ) );
	}

	public function test_stored_content_may_not_point_to_private_addresses() {
		$this->assertNotSame( '', SBR_Guard::blocked_fetch_targets( array( 'content' => '<!-- wp:rss {"feedURL":"http://127.0.0.1/feed"} /-->' ) ) );
		$this->assertNotSame( '', SBR_Guard::blocked_fetch_targets( array( 'content' => array( 'raw' => "Hello\n\nhttp://169.254.169.254/latest\n" ) ) ) );
		$this->assertNotSame( '', SBR_Guard::blocked_fetch_targets( array( 'content' => '{"url":"http:\/\/10.0.0.5\/x"}' ) ) );
		$this->assertSame( '', SBR_Guard::blocked_fetch_targets( array( 'content' => 'See <a href="https://93.184.216.34/">this</a> and ' . home_url( '/shop/' ) ) ) );
		$this->assertSame( '', SBR_Guard::blocked_fetch_targets( array( 'title' => 'no content' ) ) );
	}

	public function test_widget_instance_only_in_the_body() {
		update_option( SBR_Settings::OPT, array( 'pii_mask' => true, 'widgets' => true ) );
		self::reset_caches();
		$q = SBR_Tools_Write::tool_rest_write(
			array(
				'method' => 'PUT',
				'route'  => '/wp/v2/widgets/text-2',
				'query'  => array( 'instance' => array( 'raw' => array( 'text' => '<script>x</script>' ) ) ),
			)
		);
		$this->assertWPError( $q );
		$f = SBR_Tools_Write::tool_rest_write(
			array(
				'method' => 'PUT',
				'route'  => '/wp/v2/widgets/text-2',
				'body'   => array( 'form_data' => 'widget-text%5B3%5D%5Btext%5D=%3Cscript%3E' ),
			)
		);
		$this->assertWPError( $f );
	}

	public function test_rate_counters_group_ipv6_by_network_and_stop_growing() {
		$ok = SBR_Store::hit( 'pair|2001:db8:1:2::1', 2, 100 ) && SBR_Store::hit( 'pair|2001:db8:1:2::ffff', 2, 100 );
		$this->assertTrue( $ok );
		$this->assertFalse( SBR_Store::hit( 'pair|2001:db8:1:2:aaaa::9', 2, 100 ), 'A third address of the same /64 shares the bucket.' );
		$this->assertTrue( SBR_Store::hit( 'pair|::ffff:198.51.100.7', 1, 100 ) );
		$this->assertTrue( SBR_Store::hit( 'pair|::ffff:198.51.100.8', 1, 100 ), 'IPv4 addresses written as IPv6 keep their own buckets.' );
		// Past the budget of new counters, nothing new is written and no caller is refused for it.
		$slot = (int) floor( time() / 60 );
		set_transient( 'sbr_rl_new_' . $slot, SBR_Store::NEW_PER_MIN, 120 );
		$ip = '198.51.100.' . wp_rand( 10, 250 );
		$this->assertTrue( SBR_Store::hit( 'pair|' . $ip, 20, 100 ) );
		$this->assertFalse( get_transient( 'sbr_rl_m_' . substr( md5( 'pair|' . $ip ), 0, 16 ) . '_' . $slot ) );
		$this->assertTrue( SBR_Store::hit( 'site', 300, 100000 ) );
	}

	public function test_a_site_status_is_kept_small() {
		$big = array(
			'name'           => str_repeat( 'n', 5000 ),
			'level'          => 'write',
			'junk'           => str_repeat( 'j', 100000 ),
			'scope_requests' => array_fill( 0, 50, array( 'name' => str_repeat( 's', 1000 ) ) ),
		);
		$out = SBR_Hub::slim_status( $big );
		$this->assertArrayNotHasKey( 'junk', $out );
		$this->assertLessThanOrEqual( 200, mb_strlen( $out['name'] ) );
		$this->assertLessThanOrEqual( 10, count( $out['scope_requests'] ) );
		$this->assertLessThanOrEqual( SBR_Hub::STATUS_MAX, strlen( (string) wp_json_encode( $out ) ) );
		$this->assertSame( 'write', $out['level'] );
	}

	public function test_scope_counters_are_read_fresh_and_checked_last() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		update_option( SBR_Settings::OPT, array( 'site' => true, 'level' => 'write', 'run_as' => $admin ) );
		delete_option( SBR_Scope::STATE );
		$id   = SBR_Scope::save( '', array( 'name' => 'P', 'perms' => array( 'products' ) ), true, 'chris' );
		$from = time() - 30 * MINUTE_IN_SECONDS;
		$days = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$days[ (string) $d ] = array();
		}
		$days[ wp_date( 'N', $from ) ] = array( array( wp_date( 'H:i', $from ), wp_date( 'H:i', time() + 30 * MINUTE_IN_SECONDS ), $id ) );
		SBR_Schedule::save( array( 'on' => true, 'days' => $days ) );
		self::reset_caches();
		// A read-only connection never reaches the scope's counters.
		for ( $i = 0; $i < 4; $i++ ) {
			$r = SBR_Site::execute( 'rest_write', array( 'method' => 'POST', 'route' => '/wp/v2/posts/1' ), array( 'scopes' => array( 'read' ), 'client' => 't' ) );
			$this->assertSame( 'scope', $r['error']['code'] );
		}
		$this->assertNotNull( SBR_Scope::current(), 'The range is still open.' );
		$st = get_option( SBR_Scope::STATE, array() );
		$this->assertSame( 0, (int) ( $st['denied'] ?? 0 ) );
	}
}
