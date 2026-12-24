<?php
/**
 * Noxpress Core: Noxpress_Core::mode() and the error-log reader of the
 * hub's «Κατάσταση σουίτας» (Core 1.7.0, Bible §16 «Ενιαίο mode»).
 */
class Noxpress_StatusTest extends Nox_TestCase {

	private $active;

	public function set_up() {
		parent::set_up();
		$this->active = get_option( 'active_plugins', array() );
		Noxpress_Status::flush();
	}

	public function tear_down() {
		update_option( 'active_plugins', $this->active );
		Noxpress_Status::flush();
		parent::tear_down();
	}

	private function activate( string ...$slugs ): void {
		$list = array();
		foreach ( $slugs as $slug ) {
			$list[] = Noxpress_Core::plugin_file( $slug );
		}
		update_option( 'active_plugins', $list );
		Noxpress_Status::flush();
	}

	public function test_inactive_plugin_is_off() {
		$this->activate();
		update_option( 'lgd_settings', array( 'mode' => 'live' ) );
		$this->assertSame( 'off', Noxpress_Core::mode( 'login-guard' ) );
	}

	public function test_text_mode_and_default() {
		$this->activate( 'login-guard', 'gift-cards' );
		delete_option( 'gfc_settings' );
		$this->assertSame( 'test', Noxpress_Core::mode( 'gift-cards' ), 'Default of Gift Cards is test.' );

		update_option( 'lgd_settings', array( 'mode' => 'live' ) );
		Noxpress_Status::flush();
		$this->assertSame( 'live', Noxpress_Core::mode( 'login-guard' ) );

		update_option( 'lgd_settings', array( 'mode' => 'nonsense' ) );
		Noxpress_Status::flush();
		$this->assertSame( 'off', Noxpress_Core::mode( 'login-guard' ), 'Unknown value falls back to the default.' );
	}

	public function test_on_counts_as_live() {
		$this->activate( 'mail-relay' );
		update_option( 'mrl_settings', array( 'mode' => 'on' ) );
		$this->assertSame( 'live', Noxpress_Core::mode( 'mail-relay' ) );
	}

	public function test_flags_and_json_option() {
		$this->activate( 'theme-patcher' );
		update_option( 'tp_settings', wp_json_encode( array( 'enabled' => false, 'test_mode' => false ) ) );
		$this->assertSame( 'off', Noxpress_Core::mode( 'theme-patcher' ) );

		update_option( 'tp_settings', wp_json_encode( array( 'enabled' => true ) ) );
		Noxpress_Status::flush();
		$this->assertSame( 'test', Noxpress_Core::mode( 'theme-patcher' ), 'test_mode defaults to on.' );

		update_option( 'tp_settings', wp_json_encode( array( 'enabled' => true, 'test_mode' => false ) ) );
		Noxpress_Status::flush();
		$this->assertSame( 'live', Noxpress_Core::mode( 'theme-patcher' ) );
	}

	public function test_parts() {
		$this->activate( 'checkout-extras' );
		update_option( 'cke_settings', array( 'g_mode' => 'off', 't_mode' => 'test', 'c_mode' => 'off', 'v_mode' => 'off' ) );
		$d = Noxpress_Status::detail( 'checkout-extras' );
		$this->assertSame( 'test', $d['mode'] );
		$this->assertSame( 'test', $d['parts']['t_mode'] );

		update_option( 'cke_settings', array( 'g_mode' => 'live', 't_mode' => 'test' ) );
		Noxpress_Status::flush();
		$this->assertSame( 'live', Noxpress_Core::mode( 'checkout-extras' ) );
	}

	public function test_no_switch_is_live_and_filter() {
		$this->activate( 'revenue-splitter' );
		$this->assertSame( 'live', Noxpress_Core::mode( 'revenue-splitter' ) );
		$this->assertFalse( Noxpress_Status::detail( 'revenue-splitter' )['switch'] );

		$cb = static function ( $mode, $slug ) {
			return 'revenue-splitter' === $slug ? 'test' : 'bogus';
		};
		add_filter( 'noxpress_mode', $cb, 10, 2 );
		try {
			Noxpress_Status::flush();
			$this->assertSame( 'test', Noxpress_Core::mode( 'revenue-splitter' ) );
			$this->activate( 'login-guard' );
			update_option( 'lgd_settings', array( 'mode' => 'live' ) );
			Noxpress_Status::flush();
			$this->assertSame( 'live', Noxpress_Core::mode( 'login-guard' ), 'An invalid filter value is ignored.' );
		} finally {
			remove_filter( 'noxpress_mode', $cb, 10 );
		}
	}

	public function test_parse_log_keeps_suite_errors_only() {
		$root = rtrim( str_replace( '\\', '/', ABSPATH ), '/' );
		$log  = implode(
			"\n",
			array(
				'[24-Dec-2026 09:00:00 UTC] PHP Warning:  Undefined array key "x" in ' . $root . '/wp-content/plugins/login-guard/includes/class-settings.php on line 12',
				'[24-Dec-2026 09:01:00 UTC] PHP Deprecated:  old thing in ' . $root . '/wp-content/plugins/login-guard/login-guard.php on line 3',
				'[24-Dec-2026 09:02:00 UTC] PHP Warning:  something in ' . $root . '/wp-content/plugins/other-plugin/x.php on line 9',
				'[24-Dec-2026 09:03:00 UTC] PHP Fatal error:  Uncaught Error: Call to undefined function nope() in ' . $root . '/wp-content/plugins/login-guard/includes/class-guard.php:77',
				'Stack trace:',
				'#0 {main}',
			)
		);
		$out = Noxpress_Status::parse_log( $log, array( 'login-guard', 'gift-cards' ) );
		$this->assertSame( array( 'login-guard' ), array_keys( $out ) );
		$this->assertSame( 2, $out['login-guard']['count'], 'Deprecated lines and other plugins do not count.' );
		$last = $out['login-guard']['last'];
		$this->assertSame( 'fatal', $last['type'] );
		$this->assertSame( 'includes/class-guard.php', $last['file'] );
		$this->assertSame( 77, $last['line'] );
		$this->assertSame( 'Uncaught Error: Call to undefined function nope()', $last['message'] );
		$this->assertStringNotContainsString( $root, $last['message'] );
		$this->assertSame( strtotime( '24-Dec-2026 09:03:00 UTC' ), $last['time'] );
	}

	public function test_debug_log_setting() {
		$this->assertSame( WP_CONTENT_DIR . '/debug.log', Noxpress_Status::debug_log( true ) );
		$this->assertSame( '/var/log/wp.log', Noxpress_Status::debug_log( '/var/log/wp.log' ) );
		$this->assertSame( '', Noxpress_Status::debug_log( false ) );
		$this->assertSame( '', Noxpress_Status::debug_log( '0' ) );
	}

	public function test_ability_output_has_no_message_text() {
		$this->activate( 'login-guard' );
		$out = Noxpress_Status::ability();
		$this->assertArrayHasKey( 'plugins', $out );
		foreach ( $out['plugins'] as $row ) {
			$this->assertContains( $row['mode'], array( 'off', 'test', 'live' ) );
			if ( $row['errors'] ) {
				$this->assertArrayNotHasKey( 'message', $row['errors'] );
			}
		}
	}
}
