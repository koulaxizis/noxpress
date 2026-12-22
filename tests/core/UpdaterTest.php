<?php
/**
 * Noxpress Core: the signed release list (updates.json) and the package
 * checks of the updater (Bible §16).
 *
 * The positive cases read this repo's own updates.json, signed by the
 * release workflow with the real key. It is valid for 14 days: on a branch
 * older than that they are skipped (merge main to run them again).
 */
class Noxpress_UpdaterTest extends Nox_TestCase {

	/** @var string */
	private static $json = '';

	/** @var array */
	private static $signed = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();
		self::$json   = (string) file_get_contents( NOX_REPO . '/updates.json' );
		$outer        = json_decode( self::$json, true );
		self::$signed = json_decode( $outer['signed'], true );
	}

	private function need_fresh_list(): void {
		if ( self::$signed['expires'] < time() ) {
			$this->markTestSkipped( 'updates.json of this branch has expired: merge main.' );
		}
	}

	/** A copy of updates.json with one change inside the signed part. */
	private function tampered( callable $change ): string {
		$outer           = json_decode( self::$json, true );
		$inner           = json_decode( $outer['signed'], true );
		$inner           = $change( $inner );
		$outer['signed'] = wp_json_encode( $inner, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return (string) wp_json_encode( $outer );
	}

	/** One release of the list (the first plugin that has a stable or beta). */
	private function a_release(): array {
		foreach ( self::$signed['plugins'] as $slug => $p ) {
			foreach ( array( 'stable', 'beta' ) as $ch ) {
				if ( ! empty( $p[ $ch ] ) ) {
					return array( $slug, $ch, $p[ $ch ] );
				}
			}
		}
		$this->fail( 'updates.json has no release' );
	}

	public function test_real_list_is_accepted() {
		$this->need_fresh_list();
		$problem = 'x';
		$data    = Noxpress_Updater::parse( self::$json, $problem );
		$this->assertSame( '', $problem );
		$this->assertNotEmpty( $data );
		foreach ( $data as $slug => $entry ) {
			$this->assertMatchesRegularExpression( Noxpress_Core::SLUG_RE, $slug );
			$this->assertTrue( $entry['stable'] || $entry['beta'], $slug );
			foreach ( array( 'stable', 'beta' ) as $ch ) {
				if ( $entry[ $ch ] ) {
					$this->assertSame( $ch, $entry[ $ch ]['channel'] );
					$this->assertStringStartsWith( Noxpress_Updater::PACKAGE_PREFIX, $entry[ $ch ]['zip'] );
					$this->assertStringEndsWith( '/' . $slug . '.zip', $entry[ $ch ]['zip'] );
				}
			}
		}
	}

	public function test_a_change_inside_the_signed_list_refuses_it_whole() {
		list( $slug, $ch ) = $this->a_release();
		$json              = $this->tampered(
			static function ( $inner ) use ( $slug, $ch ) {
				$inner['plugins'][ $slug ][ $ch ]['zip'] = 'https://evil.example/' . $slug . '.zip';
				return $inner;
			}
		);
		$problem = '';
		$this->assertSame( array(), Noxpress_Updater::parse( $json, $problem ) );
		$this->assertSame( 'signature', $problem );
	}

	public function test_a_foreign_signature_is_refused() {
		$outer         = json_decode( self::$json, true );
		$outer['sig3'] = base64_encode( str_repeat( "\x01", 64 ) );
		$problem       = '';
		$this->assertSame( array(), Noxpress_Updater::parse( (string) wp_json_encode( $outer ), $problem ) );
		$this->assertSame( 'signature', $problem );
	}

	public function test_junk_is_refused() {
		foreach ( array( '', 'null', '[]', '{"plugins":{}}', '{"signed":"{}","sig3":"abc"}', 'not json' ) as $junk ) {
			$problem = '';
			$this->assertSame( array(), Noxpress_Updater::parse( $junk, $problem ), $junk );
			$this->assertSame( 'signature', $problem, $junk );
		}
	}

	public function test_an_older_list_than_the_last_one_seen_is_a_rollback() {
		$this->need_fresh_list();
		update_site_option( Noxpress_Updater::OPT_TRUST, array( 'serial' => self::$signed['serial'] + 1, 'problem' => '' ) );
		$problem = '';
		$this->assertSame( array(), Noxpress_Updater::parse( self::$json, $problem ) );
		$this->assertSame( 'rollback', $problem );
	}

	public function test_manifest_remembers_the_newest_serial() {
		$this->need_fresh_list();
		$serve = static function ( $pre, $args, $url ) {
			if ( Noxpress_Updater::MANIFEST_URL !== $url ) {
				return $pre;
			}
			return array(
				'headers'  => array(),
				'body'     => self::$json,
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $serve, 10, 3 );
		$data = Noxpress_Updater::manifest( true );
		remove_filter( 'pre_http_request', $serve, 10 );
		$this->assertNotEmpty( $data );
		$this->assertSame( self::$signed['serial'], Noxpress_Updater::trusted_serial() );
		$this->assertSame( '', Noxpress_Updater::problem() );
	}

	public function test_unreachable_list_gives_nothing() {
		$fail = static function () {
			return new WP_Error( 'http_request_failed', 'offline' );
		};
		add_filter( 'pre_http_request', $fail );
		$this->assertSame( array(), Noxpress_Updater::manifest( true ) );
		remove_filter( 'pre_http_request', $fail );
		$this->assertSame( 'unavailable', Noxpress_Updater::problem() );
	}

	public function test_package_with_another_sha256_is_refused() {
		list( $slug, $ch, $r ) = $this->a_release();
		$file                  = wp_tempnam( 'nox' );
		file_put_contents( $file, 'not the real zip' );
		$rel = array(
			'version'   => $r['version'],
			'sha256'    => $r['sha256'],
			'signature' => $r['sig2'],
			'channel'   => $ch,
			'serial'    => self::$signed['serial'],
			'expires'   => self::$signed['expires'],
		);
		$err = Noxpress_Updater::verify( $file, $slug, $rel );
		$this->assertWPError( $err );
		$this->assertSame( 'noxpress_sha256', $err->get_error_code() );
		unlink( $file );
	}

	public function test_package_whose_sha256_was_swapped_in_the_list_fails_the_signature() {
		list( $slug, $ch, $r ) = $this->a_release();
		$file                  = wp_tempnam( 'nox' );
		file_put_contents( $file, 'a different package' );
		$rel = array(
			'version'   => $r['version'],
			'sha256'    => hash_file( 'sha256', $file ),
			'signature' => $r['sig2'],
			'channel'   => $ch,
			'serial'    => self::$signed['serial'],
			'expires'   => self::$signed['expires'],
		);
		$err = Noxpress_Updater::verify( $file, $slug, $rel );
		$this->assertWPError( $err );
		$this->assertSame( 'noxpress_signature', $err->get_error_code() );
		unlink( $file );
	}

	public function test_release_signature_binds_slug_channel_and_list() {
		list( $slug, $ch, $r ) = $this->a_release();
		$rel                   = array(
			'version' => $r['version'],
			'sha256'  => $r['sha256'],
			'channel' => $ch,
			'serial'  => self::$signed['serial'],
			'expires' => self::$signed['expires'],
		);
		$this->assertSame(
			'noxpress2|' . $slug . '|' . $ch . '|' . $r['version'] . '|' . $r['sha256'] . '|' . self::$signed['serial'] . '|' . self::$signed['expires'],
			Noxpress_Updater::message( $slug, $rel )
		);
		$key = base64_decode( Noxpress_Updater::PUBLIC_KEY, true );
		$sig = base64_decode( $r['sig2'], true );
		$this->assertTrue( sodium_crypto_sign_verify_detached( $sig, Noxpress_Updater::message( $slug, $rel ), $key ) );
		$other = 'stable' === $ch ? 'beta' : 'stable';
		$this->assertFalse( sodium_crypto_sign_verify_detached( $sig, Noxpress_Updater::message( $slug, array( 'channel' => $other ) + $rel ), $key ), 'a beta cannot pass as stable' );
		$this->assertFalse( sodium_crypto_sign_verify_detached( $sig, Noxpress_Updater::message( 'x' . $slug, $rel ), $key ), 'another plugin' );
	}

	public function test_downloads_outside_the_repo_are_left_alone_and_unknown_packages_refused() {
		$this->assertFalse( Noxpress_Updater::pre_download( false, 'https://downloads.wordpress.org/plugin/akismet.zip', null ) );
		set_site_transient( Noxpress_Updater::CACHE, array(), HOUR_IN_SECONDS );
		$err = Noxpress_Updater::pre_download( false, Noxpress_Updater::PACKAGE_PREFIX . 'rs-9.9.9/revenue-splitter.zip', null );
		$this->assertWPError( $err );
		$this->assertSame( 'noxpress_unknown_package', $err->get_error_code() );
	}

	public function test_suite_slug_never_falls_back_to_wordpress_org() {
		set_site_transient( Noxpress_Updater::CACHE, array(), HOUR_IN_SECONDS );
		// No fresh signed release: an error, so WordPress does not ask WordPress.org.
		$err = Noxpress_Updater::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'redirects' ) );
		$this->assertWPError( $err );
		$this->assertSame( 'noxpress_no_release', $err->get_error_code() );
		$this->assertWPError( Noxpress_Updater::plugins_api_last( false, 'plugin_information', (object) array( 'slug' => 'redirects' ) ) );
		// Other plugins are left alone.
		$this->assertFalse( Noxpress_Updater::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		$this->assertFalse( Noxpress_Updater::plugins_api( false, 'query_plugins', (object) array( 'slug' => 'redirects' ) ) );
	}

	public function test_wordpress_org_package_with_a_suite_name_is_refused() {
		foreach ( array( 'https://downloads.wordpress.org/plugin/redirects.zip', 'https://downloads.wordpress.org/plugin/magic-login.2.1.3.zip' ) as $package ) {
			$err = Noxpress_Updater::pre_download( false, $package, null );
			$this->assertWPError( $err, $package );
			$this->assertSame( 'noxpress_foreign_package', $err->get_error_code() );
		}
		$this->assertFalse( Noxpress_Updater::pre_download( false, 'https://downloads.wordpress.org/plugin/akismet.5.3.zip', null ) );
	}

	public function test_slugs_of_a_signed_list_stay_known() {
		$this->assertFalse( Noxpress_Updater::known( 'some-future-plugin' ) );
		$m = new ReflectionMethod( 'Noxpress_Updater', 'remember' );
		$m->setAccessible( true );
		$m->invoke( null, array( 'some-future-plugin' => array( 'stable' => null, 'beta' => null ) ), '' );
		delete_site_transient( Noxpress_Updater::CACHE );
		$this->assertTrue( Noxpress_Updater::known( 'some-future-plugin' ), 'Known after the cached list is gone.' );
		$this->assertSame( 0, Noxpress_Updater::trusted_serial() );
	}
}
