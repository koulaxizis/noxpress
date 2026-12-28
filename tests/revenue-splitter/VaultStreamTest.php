<?php
/**
 * Revenue Splitter 1.30.1: private files and the portal guide are streamed
 * with fread and echo only. Many hosts disable fpassthru, readfile and
 * passthru (glarolykoi.net disables fpassthru), and calling a disabled
 * function is a fatal error, so the plugin must never call them.
 */
class RS_VaultStreamTest extends Nox_TestCase {

	private $files = array();

	public function tear_down() {
		foreach ( $this->files as $f ) {
			if ( is_file( $f ) ) {
				unlink( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		parent::tear_down();
	}

	private function tmp( string $suffix ): string {
		$f             = wp_tempnam( 'rs-vault' ) . $suffix;
		$this->files[] = $f;
		return $f;
	}

	public function test_a_wrapped_file_streams_its_bytes_without_the_guard() {
		$bytes = str_repeat( "%PDF-1.4 bytes\0\xff", 9000 ); // Larger than one chunk.
		$file  = $this->tmp( '.pdf.php' );
		$this->assertTrue( RS_Vault::write( $file, $bytes ) );

		ob_start();
		$ok  = RS_Vault::output( $file );
		$out = ob_get_clean();

		$this->assertTrue( $ok );
		$this->assertSame( $bytes, $out );
	}

	public function test_a_plain_file_streams_whole() {
		$bytes = random_bytes( 70000 );
		$file  = $this->tmp( '.bin' );
		file_put_contents( $file, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		ob_start();
		$ok  = RS_Vault::output( $file );
		$out = ob_get_clean();

		$this->assertTrue( $ok );
		$this->assertSame( $bytes, $out );
	}

	public function test_stream_sends_at_most_the_bytes_asked() {
		$file = $this->tmp( '.bin' );
		file_put_contents( $file, 'abcdefghij' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$fh = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		ob_start();
		$sent = RS_Vault::stream( $fh, 4 );
		$out  = ob_get_clean();
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$this->assertSame( 4, $sent );
		$this->assertSame( 'abcd', $out );
	}

	/**
	 * PHP cannot undefine a function inside a test, so this checks the
	 * source: no file of the plugin calls a function that hosts disable.
	 */
	public function test_no_plugin_file_calls_a_function_hosts_disable() {
		$root  = dirname( __DIR__, 2 ) . '/plugins/revenue-splitter';
		$found = array();
		$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( 'php' !== $f->getExtension() ) {
				continue;
			}
			$code = (string) file_get_contents( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			foreach ( token_get_all( $code ) as $i => $t ) {
				if ( is_array( $t ) && T_STRING === $t[0] && in_array( strtolower( $t[1] ), array( 'fpassthru', 'readfile', 'passthru' ), true ) ) {
					$found[] = substr( $f->getPathname(), strlen( $root ) + 1 ) . ':' . $t[2] . ' ' . $t[1];
				}
			}
		}
		$this->assertSame( array(), $found );
	}
}
