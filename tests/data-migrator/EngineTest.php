<?php
/**
 * Data Migrator engine 1.7.0: archive entry names bound to their
 * encrypted data, bounded inflate, safe names, the undo journal.
 *
 * The engine classes are loaded on their own (the plugin is not active
 * in the test site), the way the installer and runner.php use them.
 */
class NM_EngineTest extends Nox_TestCase {

	const PW = 'correct horse battery staple';

	/** @var string */
	private $dir = '';

	public static function set_up_before_class() {
		parent::set_up_before_class();
		$base = NOX_REPO . '/plugins/data-migrator/';
		foreach ( array( 'engine/class-nm-util.php', 'engine/class-nm-crypt.php', 'engine/class-nm-zip-reader.php', 'engine/class-nm-zip-writer.php', 'engine/class-nm-restorer.php', 'includes/class-lang.php' ) as $f ) {
			require_once $base . $f;
		}
	}

	public function set_up() {
		parent::set_up();
		$this->dir = sys_get_temp_dir() . '/nm-engine-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir );
	}

	public function tear_down() {
		NM_Util::rrmdir( $this->dir, dirname( $this->dir ) );
		parent::tear_down();
	}

	/** An archive with the given entries; returns its path. */
	private function zip( array $entries, string $pw = '' ): string {
		$path = $this->dir . '/a.zip';
		$zw   = new NM_Zip_Writer(
			array(
				'path' => $path,
				'cd'   => $this->dir . '/a.cd',
				'enc'  => '' !== $pw,
			)
		);
		$zw->set_password( $pw );
		$this->assertTrue( $zw->open() );
		foreach ( $entries as $name => $bytes ) {
			$this->assertTrue( $zw->add_string( $name, $bytes ) );
		}
		$this->assertTrue( $zw->finish() );
		$zw->close();
		return $path;
	}

	/** Replace bytes in a file (same length). */
	private function patch( string $path, string $from, string $to, int $count = 1 ): void {
		$raw = (string) file_get_contents( $path );
		$this->assertSame( $count, substr_count( $raw, $from ), 'pattern count' );
		file_put_contents( $path, str_replace( $from, $to, $raw ) );
	}

	private function reader( string $path, string $pw = '', bool $names = false ): NM_Zip_Reader {
		$zr = new NM_Zip_Reader( $path );
		$this->assertTrue( $zr->open() );
		$zr->set_password( $pw );
		$zr->require_names( $names );
		return $zr;
	}

	public function test_encrypted_entries_carry_a_valid_name_tag() {
		$zr = $this->reader( $this->zip( array( 'files/root/a.txt' => str_repeat( 'hello ', 50 ) ), self::PW ), self::PW, true );
		$e  = $zr->find( 'files/root/a.txt' );
		$this->assertSame( NM_Crypt::TAG, strlen( $e['ntag'] ) );
		$this->assertSame( str_repeat( 'hello ', 50 ), $zr->read( $e ) );
		$this->assertTrue( $zr->tagged );
		$done = 0;
		$this->assertSame( 'done', $zr->extract( $e, $this->dir . '/out.txt', $done, microtime( true ) + 30 ) );
		$zr->close();
	}

	public function test_renamed_encrypted_entry_is_refused() {
		// Rename in both the local header and the central record, same length:
		// the data and its MAC are genuine, the name is not.
		$path = $this->zip( array( 'files/root/a.txt' => 'genuine content' ), self::PW );
		$this->patch( $path, 'files/root/a.txt', 'files/root/x.php', 2 );
		$zr = $this->reader( $path, self::PW, true );
		$e  = $zr->find( 'files/root/x.php' );
		$this->assertFalse( $zr->read( $e ) );
		$this->assertSame( 'auth', $zr->error );
		$done = 0;
		$this->assertSame( 'auth', $zr->extract( $e, $this->dir . '/x.php', $done, microtime( true ) + 30 ) );
		$this->assertFileDoesNotExist( $this->dir . '/x.php' );
		$zr->close();
	}

	public function test_record_pointing_at_another_entry_is_refused() {
		// Only the central record renamed: it no longer matches its local header.
		$path = $this->zip( array( 'files/root/a.txt' => 'genuine content' ), self::PW );
		$raw  = (string) file_get_contents( $path );
		$cd   = strrpos( $raw, 'files/root/a.txt' );
		file_put_contents( $path, substr_replace( $raw, 'files/root/x.php', $cd, 16 ) );
		$zr = $this->reader( $path, self::PW, true );
		$this->assertFalse( $zr->read( $zr->find( 'files/root/x.php' ) ) );
		$this->assertSame( 'read', $zr->error );
		$zr->close();
	}

	public function test_stripped_name_tag_is_refused_when_required() {
		$path = $this->zip( array( 'db/00001.sql' => 'INSERT 1;' ), self::PW );
		$this->patch( $path, pack( 'vv', 0x4e4d, NM_Crypt::TAG ), pack( 'vv', 0x5858, NM_Crypt::TAG ) );
		$zr = $this->reader( $path, self::PW, true );
		$this->assertFalse( $zr->read( $zr->find( 'db/00001.sql' ) ) );
		$this->assertSame( 'auth', $zr->error );
		$zr->close();
		// Archives from before 1.7.0 (no tags, no promise in the manifest) still read.
		$zr = $this->reader( $path, self::PW, false );
		$this->assertSame( 'INSERT 1;', $zr->read( $zr->find( 'db/00001.sql' ) ) );
		$this->assertFalse( $zr->tagged );
		$zr->close();
	}

	public function test_inflate_never_grows_past_the_declared_size() {
		$bytes = str_repeat( 'A', 200000 );
		$path  = $this->zip( array( 'files/root/big.txt' => $bytes ) );
		// Declare 1000 bytes in both headers; the deflated data holds 200000.
		$this->patch( $path, pack( 'V', 200000 ), pack( 'V', 1000 ), 2 );
		$zr = $this->reader( $path );
		$e  = $zr->find( 'files/root/big.txt' );
		$this->assertSame( 1000, $e['usize'] );
		$this->assertFalse( $zr->read( $e ) );
		$done = 0;
		$this->assertSame( 'crc', $zr->extract( $e, $this->dir . '/big.txt', $done, microtime( true ) + 30 ) );
		$this->assertFileDoesNotExist( $this->dir . '/big.txt' );
		$zr->close();
	}

	public function test_safe_rel_refuses_control_characters() {
		$this->assertTrue( NM_Util::safe_rel( 'wp-content/a b.txt' ) );
		foreach ( array( "wp-config.php\r", "a\nb", "a\tb", "a\0b", "a\x1bb", "a\x7f" ) as $bad ) {
			$this->assertFalse( NM_Util::safe_rel( $bad ), bin2hex( $bad ) );
		}
	}

	public function test_journal_keeps_a_carriage_return_in_the_name() {
		$j = $this->dir . '/journal.txt';
		file_put_contents( $j, "0\tcore\tkeep.php\r\n1\tcore\tb.php\n" );
		$m = new ReflectionMethod( 'NM_Restorer', 'journal_lines' );
		$m->setAccessible( true );
		$lines = $m->invoke( null, $j );
		$this->assertSame( array( "0\tcore\tkeep.php\r", "1\tcore\tb.php" ), $lines );
		// The rollback skips a name that is not safe, so keep.php is never touched.
		$p = explode( "\t", $lines[0], 3 );
		$this->assertFalse( NM_Util::safe_rel( $p[2] ) );
	}

	public function test_plain_note_drops_control_characters() {
		$this->assertSame( 'a [2Jb', NM_Util::plain_note( "a\x1b[2Jb" ) );
		$this->assertStringNotContainsString( "\x1b", NM_Util::plain_note( "x\x1b]0;t\x07y" ) );
		$this->assertLessThanOrEqual( 120, mb_strlen( NM_Util::plain_note( str_repeat( 'é', 300 ) ) ) );
	}
}
