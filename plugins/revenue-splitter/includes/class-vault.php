<?php
/**
 * Revenue Splitter — private files that a web server can never send.
 *
 * 1.28.1. A deny .htaccess protects a folder only on Apache. Many hosts put
 * nginx in front, which serves static files from uploads directly and never
 * reads .htaccess. So every private file (portal documents, profile photos)
 * is stored as "<name>.php" that starts with a PHP line that stops at once:
 *
 *     <?php __halt_compiler();
 *
 * A request for the file goes to PHP like any other .php file and returns
 * nothing (or 403 where PHP in uploads is blocked). PHP never parses what
 * follows __halt_compiler(), so the stored bytes are never code. The plugin
 * reads the file back from just after that line.
 *
 * Files written before 1.28.1 (plain .pdf/.jpg/.png names) still open, and
 * RS_Documents::migrate() / RS_Profile::migrate_photos() wrap them once.
 *
 * @package RevenueSplitter
 */

defined( 'ABSPATH' ) || exit;

final class RS_Vault {

	const HEAD = "<?php __halt_compiler();\n";

	/** true when the file name is a wrapped one. */
	public static function wrapped( string $file ): bool {
		return '.php' === substr( $file, -4 );
	}

	/** Writes $bytes wrapped. */
	public static function write( string $file, string $bytes ): bool {
		if ( ! self::wrapped( $file ) ) {
			return false;
		}
		return false !== file_put_contents( $file, self::HEAD . $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/** The stored bytes (without the guard line), or null. */
	public static function read( string $file ): ?string {
		if ( ! is_file( $file ) ) {
			return null;
		}
		$raw = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local private file.
		if ( false === $raw ) {
			return null;
		}
		if ( ! self::wrapped( $file ) ) {
			return $raw;
		}
		$n = strlen( self::HEAD );
		return substr( $raw, 0, $n ) === self::HEAD ? (string) substr( $raw, $n ) : null;
	}

	/** Size of the stored bytes. */
	public static function size( string $file ): int {
		$s = (int) filesize( $file );
		return self::wrapped( $file ) ? max( 0, $s - strlen( self::HEAD ) ) : $s;
	}

	/** Sends the stored bytes (headers already sent by the caller, except the length). */
	public static function output( string $file ): bool {
		$fh = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $fh ) {
			return false;
		}
		if ( self::wrapped( $file ) ) {
			$head = fread( $fh, strlen( self::HEAD ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( self::HEAD !== $head ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return false;
			}
		}
		$size = self::size( $file );
		if ( ! headers_sent() ) {
			header( 'Content-Length: ' . (string) $size );
		}
		$sent = self::stream( $fh, $size );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $sent === $size;
	}

	/**
	 * Echoes up to $left bytes from an open handle, in chunks.
	 *
	 * Only fread and echo: hosts often disable fpassthru, readfile and
	 * passthru (glarolykoi.net disables fpassthru), and a call to a disabled
	 * function is a fatal error.
	 *
	 * @param resource $fh   Open handle, at the first byte to send.
	 * @param int      $left Bytes to send.
	 * @return int Bytes sent.
	 */
	public static function stream( $fh, int $left ): int {
		$sent = 0;
		while ( $left > 0 && ! feof( $fh ) ) {
			$chunk = fread( $fh, (int) min( 65536, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw file bytes.
			$n     = strlen( $chunk );
			$left -= $n;
			$sent += $n;
			flush();
		}
		return $sent;
	}

	/**
	 * Wraps a plain file: writes "<file>.php" and deletes the plain one.
	 *
	 * @return string The new full path, or '' on failure (the plain file stays).
	 */
	public static function wrap_existing( string $file ): string {
		if ( self::wrapped( $file ) || ! is_file( $file ) ) {
			return '';
		}
		$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local private file.
		if ( false === $bytes || ! self::write( $file . '.php', $bytes ) ) {
			return '';
		}
		wp_delete_file( $file );
		return $file . '.php';
	}
}
