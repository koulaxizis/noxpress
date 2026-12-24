<?php
/**
 * Site Bridge: the read-only SQL checks, the masks and what tools may write
 * (SBR_Guard), the audit row (SBR_Store), and the connections that end
 * with their administrator (SBR_OAuth, SBR_App).
 */
class SBR_GuardTest extends Nox_TestCase {

	public function set_up() {
		parent::set_up();
		update_option( SBR_Settings::OPT, array( 'pii_mask' => true ) );
		self::reset_caches();
	}

	private function refused( string $sql ): string {
		$r = SBR_Guard::sql( $sql, 100 );
		$this->assertArrayHasKey( 'error', $r, 'Should be refused: ' . $sql );
		return (string) $r['error'];
	}

	private function allowed( string $sql ): void {
		$r = SBR_Guard::sql( $sql, 100 );
		$this->assertArrayNotHasKey( 'error', $r, 'Should be allowed: ' . $sql . ' (' . ( $r['error'] ?? '' ) . ')' );
	}

	/* ------------------------------------------------------------------ SQL */

	public function test_quoted_alias_cannot_pose_as_a_name_column() {
		global $wpdb;
		$o = $wpdb->options;
		$this->refused( "SELECT option_value, 'blogname' AS 'option_name' FROM {$o} WHERE option_id = 1" );
		$this->refused( "SELECT option_value, 'blogname' \"option_name\" FROM {$o} WHERE option_id = 1" );
		$this->refused( "SELECT 'x' AS \"meta_key\", meta_value FROM {$wpdb->postmeta} WHERE meta_id = 1" );
		$this->allowed( "SELECT option_name, option_value FROM {$o} WHERE option_name = 'blogname'" );
		$this->allowed( "SELECT post_title AS `title` FROM {$wpdb->posts} WHERE post_title LIKE 'a%'" );
	}

	public function test_select_lists_keep_values_in_a_form_the_masks_read() {
		global $wpdb;
		$p = $wpdb->posts;
		foreach ( array( 'HEX(post_content)', 'REVERSE(post_title)', "REPLACE(post_content, '@', '#')", 'CONCAT(post_title, post_excerpt)', 'SUBSTRING(post_content, 3, 5)', 'TO_BASE64(post_content)', "GROUP_CONCAT(post_title SEPARATOR '')", "post_content->'$.a'" ) as $expr ) {
			$this->refused( "SELECT {$expr} FROM {$p}" );
		}
		$this->allowed( "SELECT COUNT(*) AS n, MAX(ID) AS top FROM {$p}" );
		$this->allowed( "SELECT DATE_FORMAT(post_date, '%Y-%m') AS m, COUNT(*) AS n FROM {$p} GROUP BY m ORDER BY m" );
		$this->allowed( "SELECT ID, CAST(post_date AS DATE) AS d, CAST(ID AS UNSIGNED) AS c FROM {$p}" );
		// 1.17.0: functions that change or cut serialized data.
		foreach ( array( 'LOWER(post_content)', 'UPPER(post_title)', "TRIM(LEADING 'a' FROM post_title)", 'RTRIM(post_title)', 'GROUP_CONCAT(post_content)', 'GROUP_CONCAT(ID, post_content)', 'CAST(post_content AS CHAR(10))' ) as $expr ) {
			$this->refused( "SELECT {$expr} AS x FROM {$p}" );
		}
	}

	public function test_star_only_in_the_outer_query_or_exists() {
		global $wpdb;
		$this->refused( "SELECT ID FROM {$wpdb->users} WHERE (SELECT * FROM {$wpdb->users} LIMIT 1) > (1, 'a', 'b')" );
		$this->refused( "SELECT * FROM (SELECT * FROM {$wpdb->users}) t" );
		$this->refused( "SELECT ID FROM {$wpdb->users} WHERE ID IN (TABLE {$wpdb->users})" );
		$this->allowed( "SELECT ID FROM {$wpdb->posts} p WHERE EXISTS (SELECT * FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID)" );
		$this->allowed( "SELECT * FROM {$wpdb->posts} LIMIT 5" );
	}

	public function test_personal_columns_get_ten_guesses_per_query_in_any_form() {
		global $wpdb;
		$u     = $wpdb->users;
		$eq    = array();
		$items = array();
		for ( $i = 1; $i <= 11; $i++ ) {
			$eq[]    = "user_email = 'a{$i}@example.org'";
			$items[] = "'a{$i}@example.org'";
		}
		$this->refused( "SELECT ID FROM {$u} WHERE " . implode( ' OR ', $eq ) );
		$this->refused( "SELECT ID FROM {$u} WHERE user_email IN (" . implode( ', ', array_slice( $items, 0, 6 ) ) . ') OR user_email IN (' . implode( ', ', array_slice( $items, 6 ) ) . ')' );
		$this->allowed( "SELECT ID FROM {$u} WHERE " . implode( ' OR ', array_slice( $eq, 0, 3 ) ) );
	}

	public function test_value_comparisons_need_named_rows() {
		global $wpdb;
		$o = $wpdb->options;
		$m = $wpdb->postmeta;
		$this->refused( "SELECT option_id FROM {$o} WHERE option_id = 5 AND option_value = 'guess'" );
		$this->refused( "SELECT option_name, option_value FROM {$o} WHERE (option_name = 'blogname' OR option_id = 5) AND option_value = 'guess'" );
		$this->refused( "SELECT option_name, option_value FROM {$o} WHERE NOT option_name = 'blogname' AND option_value = 'guess'" );
		$this->refused( "SELECT meta_key, meta_value FROM {$m} WHERE meta_key = 'color' AND meta_value IN ('1','2','3','4','5','6','7','8','9','10','11')" );
		$this->allowed( "SELECT option_name, option_value FROM {$o} WHERE option_name = 'blogname' AND option_value = 'Test Blog'" );
		$this->allowed( "SELECT m.meta_key, m.meta_value FROM {$m} m WHERE m.meta_key IN ('color', 'size') AND m.meta_value = 'red'" );
		$this->allowed( "SELECT post_id FROM {$m} WHERE meta_value IS NULL" );
	}

	public function test_secret_names_are_judged_as_the_server_compares_them() {
		global $wpdb;
		$this->refused( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name = 'nonce_salt '" );
		$this->refused( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name = 'nonce_sàlt'" );
	}

	public function test_column_numbers_show_and_explain_limits() {
		global $wpdb;
		$this->refused( "SELECT post_type, COUNT(*) AS n FROM {$wpdb->posts} GROUP BY 1" );
		$this->refused( "SELECT * FROM {$wpdb->users} ORDER BY 3 DESC" );
		$this->refused( "SHOW TABLES WHERE Tables_in_x LIKE 'wp%'" );
		$this->refused( "EXPLAIN SELECT ID FROM {$wpdb->posts} WHERE ID IN (SELECT post_id FROM {$wpdb->postmeta})" );
		$this->allowed( "SHOW TABLES LIKE 'wp%'" );
		$this->allowed( "EXPLAIN SELECT ID FROM {$wpdb->posts} WHERE ID = 1" );
		$this->allowed( "SELECT post_type, COUNT(*) AS n FROM {$wpdb->posts} GROUP BY post_type ORDER BY n DESC" );
	}

	public function test_rows_with_fake_name_columns_stay_masked() {
		$rows = array(
			array(
				'option_value' => 'top-secret-value',
				'option_name'  => 'blogname',
			),
		);
		$origin = array(
			'option_value' => array( 'option_value', 'wp_options' ),
			'option_name'  => array( '', '' ),
		);
		$out = SBR_Guard::clean_rows( $rows, 'SELECT … FROM wp_options', $origin );
		$this->assertStringNotContainsString( 'top-secret-value', (string) $out[0]['option_value'] );
		$real = SBR_Guard::clean_rows( $rows, 'SELECT … FROM wp_options', array( 'option_value' => array( 'option_value', 'o' ), 'option_name' => array( 'option_name', 'o' ) ) );
		$this->assertSame( 'top-secret-value', $real[0]['option_value'] );
	}

	/* ---------------------------------------------------------------- masks */

	public function test_json_text_is_cleaned_by_its_keys() {
		$out = SBR_Guard::clean_string( '{"api_key":"live-abc-123","title":"Hello","nested":{"password":"hunter2"}}' );
		$this->assertStringNotContainsString( 'live-abc-123', $out );
		$this->assertStringNotContainsString( 'hunter2', $out );
		$this->assertStringContainsString( 'Hello', $out );
		$this->assertSame( '{"a":1}', SBR_Guard::clean_string( '{"a":1}' ) );
		$dup = SBR_Guard::clean_string( '{"a":"reader@example.org","a":0}' );
		$this->assertStringNotContainsString( 'reader@example.org', $dup, 'A dropped duplicate key never comes back raw.' );
		$this->assertStringNotContainsString( '6912345678', SBR_Guard::clean_string( '{"tel":6912345678}' ), 'A phone stored as a number is masked.' );
		$rows = SBR_Guard::clean_rows( array( array( 'data' => '{"secret":"s3cr3t"}' ) ), 'SELECT data FROM wp_x' );
		$this->assertStringNotContainsString( 's3cr3t', (string) $rows[0]['data'] );
	}

	public function test_text_masks_cover_print_r_var_dump_query_strings_and_xml() {
		$text = implode(
			"\n",
			array(
				'Array',
				'(',
				'    [password] => hunter2',
				'    [user] => bob',
				')',
				'array(1) {',
				'  ["api_key"]=>',
				'  string(9) "abcdefghi"',
				'}',
				'GET /cb?token=tok-123456&page=2 HTTP/1.1',
				'<config><password>xml-pass</password><add key="ApiKey" value="xml-key"/><item secret="attr-secret">ok</item></config>',
				'<pwd><![CDATA[cdata-pass]]></pwd>',
			)
		);
		$out = SBR_Guard::mask_file_text( $text );
		foreach ( array( 'hunter2', 'abcdefghi', 'tok-123456', 'xml-pass', 'xml-key', 'attr-secret', 'cdata-pass' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $out, $secret );
		}
		$this->assertStringContainsString( '[user] => bob', $out );
		$this->assertStringContainsString( 'page=2', $out );
		$this->assertSame( substr_count( $text, "\n" ), substr_count( $out, "\n" ), 'Line count stays.' );
	}

	public function test_private_key_body_is_hidden_and_lines_are_kept() {
		$tag = 'PRIVATE' . ' KEY'; // Built here, so secret scanners do not take the fixture for a key.
		$pem = "a\n-----BEGIN {$tag}-----\nMIIBVgIBADANBgkqh\nkiG9w0BAQEFAASCAUAw\n-----END {$tag}-----\nb";
		$out = SBR_Guard::mask_tokens( $pem );
		$this->assertStringNotContainsString( 'MIIBVgIBADANBgkqh', $out );
		$this->assertSame( substr_count( $pem, "\n" ), substr_count( $out, "\n" ) );
		$this->assertStringNotContainsString( 'ck_' . str_repeat( 'a1', 20 ), SBR_Guard::mask_tokens( 'key ck_' . str_repeat( 'a1', 20 ) ) );
	}

	public function test_name_value_pairs_are_judged_by_their_name() {
		$args = SBR_Guard::redact_args(
			array(
				'name'  => 'smtp_password',
				'value' => 'pw-in-the-log',
			)
		);
		$this->assertSame( SBR_Guard::MASK, $args['value'] );
		$tree = SBR_Guard::clean_tree(
			array(
				'name'  => 'stripe_secret',
				'value' => 'pw-2',
			)
		);
		$this->assertSame( SBR_Guard::MASK, $tree['value'] );
		$plain = SBR_Guard::clean_tree(
			array(
				'name'  => 'Color',
				'value' => 'red',
			)
		);
		$this->assertSame( 'red', $plain['value'] );
	}

	public function test_unmasking_never_puts_back_a_value_the_masks_would_miss() {
		$old    = 'Call 6912345678 today';
		$masked = SBR_Guard::mask_text( $old );
		$this->assertNotSame( $old, $masked );
		$this->assertSame( 'Call 6912345678 tomorrow', SBR_Guard::unmask_from( str_replace( 'today', 'tomorrow', $masked ), $old ) );
		$stuck = str_replace( ' today', '9', $masked );
		$this->assertSame( $stuck, SBR_Guard::unmask_from( $stuck, $old ), 'A phone with a digit stuck to it stays masked.' );
	}

	/* ------------------------------------------------------- writes, routes */

	public function test_options_that_send_requests_or_hold_gateway_settings_are_refused() {
		$this->assertNotSame( '', SBR_Guard::blocked_option( 'ping_sites' ) );
		$this->assertNotSame( '', SBR_Guard::blocked_option( 'woocommerce_my-gateway_settings' ) );
		$this->assertSame( '', SBR_Guard::blocked_option( 'blogdescription' ) );
	}

	public function test_product_downloads_only_from_the_uploads_folder() {
		$up = wp_upload_dir();
		wp_mkdir_p( $up['path'] );
		$file = trailingslashit( $up['path'] ) . 'book-' . wp_generate_password( 6, false ) . '.pdf';
		file_put_contents( $file, '%PDF-1.4 test' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$url = trailingslashit( $up['url'] ) . basename( $file );
		$ok  = array( 'downloads' => array( array( 'name' => 'Book', 'file' => $url ) ) );
		$this->assertSame( '', SBR_Guard::blocked_downloads( $ok ) );
		foreach ( array( '/etc/passwd', 'file:///etc/passwd', ABSPATH . 'wp-config.php', 'https://elsewhere.example/a.pdf', trailingslashit( $up['url'] ) . 'missing.pdf' ) as $bad ) {
			$body = array( 'variations' => array( array( 'downloads' => array( array( 'file' => $bad ) ) ) ) );
			$this->assertNotSame( '', SBR_Guard::blocked_downloads( $body ), $bad );
		}
		wp_delete_file( $file );
	}

	public function test_widget_writes_name_the_widget_by_the_route_only() {
		$this->assertNotSame( '', SBR_Guard::blocked_widget_ids( '/wp/v2/widgets', 'POST', array( array( 'id' => 'text-3', 'id_base' => 'text' ) ) ) );
		$this->assertSame( '', SBR_Guard::blocked_widget_ids( '/wp/v2/widgets', 'POST', array( array( 'id_base' => 'text' ) ) ) );
		$this->assertNotSame( '', SBR_Guard::blocked_widget_ids( '/wp/v2/widgets/text-2', 'PUT', array( array(), array( 'id' => 'text-3' ) ) ) );
		$this->assertNotSame( '', SBR_Guard::blocked_widget_ids( '/wp/v2/widgets/text-2', 'PUT', array( array( 'id_base' => 'custom_html' ) ) ) );
		$this->assertSame( '', SBR_Guard::blocked_widget_ids( '/wp/v2/widgets/text-2', 'PUT', array( array( 'id' => 'text-2', 'instance' => array( 'raw' => array() ) ) ) ) );
	}

	public function test_routes_that_send_their_own_body_are_refused() {
		$this->assertNotSame( '', SBR_Guard::blocked_route( '/wp-block-editor/v1/export', 'GET' ) );
		$this->assertNotSame( '', SBR_Guard::blocked_route( '/wp-block-editor/v1/navigation-fallback', 'GET' ) );
		$this->assertSame( '', SBR_Guard::blocked_route( '/wp/v2/posts', 'GET' ) );
	}

	/* ---------------------------------------------------------- audit log */

	public function test_stored_arguments_stay_valid_json_within_the_limit() {
		$args = array(
			'route' => '/wp/v2/posts/12',
			'body'  => array(
				'content' => str_repeat( 'Ελληνικό κείμενο ', 400 ),
				'meta'    => array_fill( 0, 50, str_repeat( 'α', 120 ) ),
			),
		);
		$json = SBR_Store::args_json( SBR_Guard::redact_args( $args ) );
		$this->assertLessThanOrEqual( 4000, strlen( $json ) );
		$data = json_decode( $json, true );
		$this->assertIsArray( $data );
		$this->assertSame( '/wp/v2/posts/12', $data['route'] );
		$this->assertSame( 'αβ…', SBR_Guard::cut( 'αβγ', 4 ) );
	}

	public function test_audit_row_is_written_before_and_completed_after() {
		$id = SBR_Store::log(
			array(
				'side'   => 'site',
				'tool'   => 'site_info',
				'class'  => 'read',
				'args'   => array( 'x' => 'ä' . str_repeat( 'ü', 3000 ) ),
				'status' => 'start',
			)
		);
		$this->assertGreaterThan( 0, $id, 'A long multibyte argument no longer drops the row.' );
		$this->assertTrue( SBR_Store::finish( $id, array( 'status' => 'ok', 'bytes' => 10 ) ) );
		$rows = SBR_Store::log_rows( array( 'tool' => 'site_info' ), 1 );
		$this->assertSame( 'ok', $rows[0]['status'] );
	}

	/* ------------------------------------------------ connections, phones */

	private function grant_for_user( int $uid ): string {
		global $wpdb;
		$access = 'sbr_at_' . wp_generate_password( 40, false );
		$wpdb->insert(
			SBR_Store::grants_table(),
			array(
				'client_id'    => 'https://claude.ai/test',
				'client_name'  => 'Test',
				'user_id'      => $uid,
				'scope'        => 'read',
				'sites'        => '["*"]',
				'access_hash'  => SBR_Crypto::hash( $access ),
				'access_exp'   => time() + 3600,
				'refresh_hash' => '',
				'refresh_exp'  => time() + 3600,
				'created'      => time(),
				'consent_exp'  => time() + 3600,
				'last_ip'      => '',
			)
		);
		return $access;
	}

	public function test_connections_and_phones_end_when_the_admin_is_demoted() {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$access = $this->grant_for_user( $admin );
		$this->assertNotNull( SBR_OAuth::grant_for( $access ) );
		update_option(
			SBR_App::DEVICES,
			array(
				'0123456789abcdef' => array(
					'name' => 'Phone',
					'user' => $admin,
				),
			),
			false
		);
		( new WP_User( $admin ) )->set_role( 'subscriber' );
		$this->assertNull( SBR_OAuth::grant_for( $access ), 'The connection ended with the role.' );
		$this->assertArrayNotHasKey( '0123456789abcdef', SBR_App::devices(), 'The phone was dropped.' );
	}

	public function test_a_connection_of_a_deleted_admin_does_not_work() {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$access = $this->grant_for_user( $admin );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $admin );
		$this->assertNull( SBR_OAuth::grant_for( $access ) );
		$this->assertFalse( SBR_Settings::admin_ok( $admin ) );
	}

	public function test_redirect_addresses_with_backslashes_or_user_info_are_refused() {
		$this->assertTrue( SBR_OAuth::redirect_policy( 'http://127.0.0.1:33418/callback' ) );
		$this->assertFalse( SBR_OAuth::redirect_policy( 'http://127.0.0.1\\@evil.example/callback' ) );
		$this->assertFalse( SBR_OAuth::redirect_policy( 'http://user@127.0.0.1/callback' ) );
		$this->assertFalse( SBR_OAuth::redirect_policy( "http://127.0.0.1/cb\t" ) );
	}

	public function test_a_named_site_must_have_been_paired_before_the_approval() {
		update_option(
			SBR_Hub::SITES,
			array(
				'shop' => array(
					'id'    => 'shop',
					'url'   => 'https://shop.example/wp-json/site-bridge/v1/',
					'added' => time(),
				),
			),
			false
		);
		$old = array(
			'sites'   => '["shop"]',
			'created' => time() - 3600,
		);
		$new = array(
			'sites'   => '["shop"]',
			'created' => time() + 1,
		);
		$this->assertFalse( SBR_Hub::grant_allows( $old, 'shop' ) );
		$this->assertTrue( SBR_Hub::grant_allows( $new, 'shop' ) );
		$this->assertTrue( SBR_Hub::grant_allows( array( 'sites' => '["*"]', 'created' => 1 ), 'shop' ) );
	}
}
