<?php
/**
 * Noxpress Core — private files that a web server never sends (Bible §12
 * «Ιδιωτικά αρχεία», «Τύλιγμα»).
 *
 * A deny .htaccess or web.config closes a folder only on Apache or IIS.
 * nginx serves static files from uploads/ directly and never reads them,
 * so a plain file there opens for anyone who knows its address. A wrapped
 * file is stored as "<name>.php" and starts with a PHP line that stops at
 * once:
 *
 *     <?php __halt_compiler();
 *
 * A request for it goes to PHP like any other .php file and gets nothing
 * (or 403 where PHP in uploads is blocked). PHP never parses what follows
 * __halt_compiler(), so the stored bytes are never code. Plugins read the
 * bytes back from just after that line, with the methods of this class.
 *
 *  - write():     whole content, atomic (hidden temporary file + rename).
 *  - wrap_file(): a plain file (e.g. a freshly stamped ebook) streamed into
 *                 a wrapped one, atomic; never loads the file in memory.
 *  - append():    one more line of a log, under flock; the guard line is
 *                 written first when the file is new or empty.
 *  - migrate():   a plain file of an older version becomes "<file>.php",
 *                 keeping its time; with $merge (logs) its bytes are
 *                 appended under the lock of "<file>.php", which may exist
 *                 already (lines written before and after an upgrade or
 *                 a rollback, or by a visitor at this very moment).
 *  - open(), read(), size(): the stored bytes. open() returns a handle
 *                 positioned after the guard line.
 *  - send():      the stored bytes to the browser, with single byte ranges
 *                 (resumed and partial downloads) and Content-Length.
 *  - probe():     HTTP self-test of a folder with a wrapped probe file.
 *  - clean_tmp(): temporary files left by an interrupted write.
 *
 * A file whose name does not end in ".php" is read as it is, so code that
 * still finds an old plain file keeps working until migrate() wraps it.
 * The API is stable: a newer Core may add methods, never change these.
 *
 * @package Noxpress
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Noxpress_Private', false ) ) :

	final class Noxpress_Private {

		/** The guard line: PHP stops at it, nothing after it is ever parsed. */
		const HEAD = "<?php __halt_compiler();\n";

		/** Suffix of a wrapped file. */
		const EXT = '.php';

		/** Temporary files of write() / wrap_file(): hidden, wrapped from the first byte. */
		const TMP_RE = '/^\.nxp-[a-f0-9]{16}\.tmp\.php$/';

		/** Read and copy chunk. */
		const CHUNK = 1048576;

		/** The wrapped name of a plain name ("404-2026-12.log" → "404-2026-12.log.php"). */
		public static function name( string $name ): string {
			return self::wrapped( $name ) ? $name : $name . self::EXT;
		}

		/** True when the name is a wrapped one. */
		public static function wrapped( string $path ): bool {
			return self::EXT === substr( $path, -strlen( self::EXT ) );
		}

		/** The plain name of a wrapped one ("x.pdf.php" → "x.pdf"). */
		public static function plain( string $name ): string {
			return self::wrapped( $name ) ? (string) substr( $name, 0, -strlen( self::EXT ) ) : $name;
		}

		/** A fresh temporary path in the folder of $path. */
		private static function tmp( string $path ): string {
			return dirname( $path ) . '/.nxp-' . bin2hex( random_bytes( 8 ) ) . '.tmp.php';
		}

		/** Writes $bytes wrapped, atomically. $path must be a wrapped name. */
		public static function write( string $path, string $bytes ): bool {
			if ( ! self::wrapped( $path ) ) {
				return false;
			}
			$tmp = self::tmp( $path );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === @file_put_contents( $tmp, self::HEAD . $bytes ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				return false;
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! @rename( $tmp, $path ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				return false;
			}
			return true;
		}

		/**
		 * Streams the plain file $src into the wrapped file $dst, atomically.
		 * $src stays; the caller deletes it. With $mtime the new file keeps
		 * that modification time.
		 */
		public static function wrap_file( string $src, string $dst, int $mtime = 0 ): bool {
			if ( ! self::wrapped( $dst ) || ! is_file( $src ) ) {
				return false;
			}
			$in = @fopen( $src, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( false === $in ) {
				return false;
			}
			$tmp = self::tmp( $dst );
			$out = @fopen( $tmp, 'xb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( false === $out ) {
				fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return false;
			}
			$size = (int) @filesize( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$ok   = strlen( self::HEAD ) === fwrite( $out, self::HEAD ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			$ok   = $ok && stream_copy_to_stream( $in, $out ) === $size;
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$ok = fclose( $out ) && $ok; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			if ( $ok && $mtime > 0 ) {
				@touch( $tmp, $mtime ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! $ok || ! @rename( $tmp, $dst ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				return false;
			}
			return true;
		}

		/**
		 * Appends $data to the wrapped file $path (made when missing), under
		 * an exclusive lock. With $max > 0 nothing is written once the stored
		 * bytes reach $max.
		 */
		public static function append( string $path, string $data, int $max = 0 ): bool {
			if ( ! self::wrapped( $path ) ) {
				return false;
			}
			$fh = @fopen( $path, 'ab' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( false === $fh ) {
				return false;
			}
			$ok = false;
			if ( flock( $fh, LOCK_EX ) ) {
				$st   = fstat( $fh );
				$size = is_array( $st ) ? (int) $st['size'] : 0;
				$head = strlen( self::HEAD );
				if ( $max <= 0 || $size - $head < $max ) {
					$ok = true;
					if ( 0 === $size ) {
						$ok = $head === fwrite( $fh, self::HEAD ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					}
					$ok = $ok && strlen( $data ) === fwrite( $fh, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					fflush( $fh );
				}
				flock( $fh, LOCK_UN );
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $ok;
		}

		/**
		 * Wraps a plain file of an older version: "<file>" becomes
		 * "<file>.php" with the same time, and the plain file is deleted.
		 * When "<file>.php" exists already: with $merge the plain bytes are
		 * appended to it (logs), without $merge the plain file is only
		 * deleted. Safe when two requests run it at once.
		 *
		 * @return string The wrapped path, or '' when nothing was done (the plain file stays).
		 */
		public static function migrate( string $file, bool $merge = false ): string {
			if ( self::wrapped( $file ) || ! is_file( $file ) || is_link( $file ) ) {
				return '';
			}
			$dst = $file . self::EXT;
			$in  = @fopen( $file, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( false === $in ) {
				return '';
			}
			$done = '';
			if ( flock( $in, LOCK_EX ) ) {
				$st = fstat( $in );
				// Another request wrapped and deleted it while this one waited.
				if ( is_array( $st ) && (int) $st['nlink'] > 0 ) {
					if ( ! $merge ) {
						$done = is_file( $dst ) || self::wrap_file( $file, $dst, (int) $st['mtime'] ) ? $dst : '';
					} else {
						// Always through append under the lock of $dst: a writer that
						// creates $dst meanwhile never loses its lines to a rename.
						$out = @fopen( $dst, 'ab' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
						if ( false !== $out && flock( $out, LOCK_EX ) ) {
							$ost = fstat( $out );
							$ok  = true;
							if ( is_array( $ost ) && 0 === (int) $ost['size'] ) {
								$ok = strlen( self::HEAD ) === fwrite( $out, self::HEAD ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
							}
							$new = $ok && is_array( $ost ) && 0 === (int) $ost['size'];
							$ok  = $ok && stream_copy_to_stream( $in, $out ) === (int) $st['size'];
							fflush( $out );
							flock( $out, LOCK_UN );
							$done = $ok ? $dst : '';
							if ( $ok && $new ) {
								@touch( $dst, (int) $st['mtime'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
							}
						}
						if ( false !== $out ) {
							fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
						}
					}
					if ( '' !== $done ) {
						@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
					}
				}
				flock( $in, LOCK_UN );
			}
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $done;
		}

		/**
		 * A read handle positioned at the first stored byte, or null (missing
		 * file, or a wrapped name without the guard line). A plain name is
		 * opened at 0. The caller closes it.
		 *
		 * @return resource|null
		 */
		public static function open( string $path ) {
			if ( ! is_file( $path ) ) {
				return null;
			}
			$fh = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( false === $fh ) {
				return null;
			}
			if ( self::wrapped( $path ) && self::HEAD !== fread( $fh, strlen( self::HEAD ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return null;
			}
			return $fh;
		}

		/** The stored bytes, or null. For small files (backups, documents); stream big ones with open() or send(). */
		public static function read( string $path ): ?string {
			$fh = self::open( $path );
			if ( null === $fh ) {
				return null;
			}
			$raw = stream_get_contents( $fh );
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return false === $raw ? null : (string) $raw;
		}

		/** Number of stored bytes (0 when missing). */
		public static function size( string $path ): int {
			clearstatcache( true, $path );
			$s = is_file( $path ) ? (int) @filesize( $path ) : 0; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return self::wrapped( $path ) ? max( 0, $s - strlen( self::HEAD ) ) : $s;
		}

		/**
		 * Sends the stored bytes and exits. Honours one byte range (Range:
		 * bytes=a-b, a-, -n) with 206, answers 416 to a range it cannot
		 * serve, and sends the whole file otherwise.
		 *
		 * @param string $path File.
		 * @param array  $args type (Content-Type), filename (already safe for the header),
		 *                     disposition (attachment | inline), ranges (bool, default true).
		 * @return bool false when the file cannot be opened (nothing was sent: the caller answers).
		 */
		public static function send( string $path, array $args = array() ): bool {
			$fh = self::open( $path );
			if ( null === $fh ) {
				return false;
			}
			$size  = self::size( $path );
			$start = 0;
			$end   = $size - 1;
			$range = ! empty( $args['ranges'] ) || ! array_key_exists( 'ranges', $args );
			$hdr   = isset( $_SERVER['HTTP_RANGE'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed by the pattern below.
			$part  = false;
			if ( $range && '' !== $hdr && $size > 0 ) {
				$m = array();
				if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/', $hdr, $m ) || ( '' === $m[1] && '' === $m[2] ) ) {
					fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					self::clean_buffers();
					status_header( 416 );
					header( 'Content-Range: bytes */' . $size );
					exit;
				}
				if ( '' === $m[1] ) {
					$start = max( 0, $size - (int) $m[2] );
				} else {
					$start = (int) $m[1];
					$end   = '' === $m[2] ? $end : min( $end, (int) $m[2] );
				}
				if ( $start > $end || $start >= $size ) {
					fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					self::clean_buffers();
					status_header( 416 );
					header( 'Content-Range: bytes */' . $size );
					exit;
				}
				$part = true;
			}
			if ( function_exists( 'wc_set_time_limit' ) ) {
				wc_set_time_limit( 0 );
			} elseif ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			@ini_set( 'zlib.output_compression', 'Off' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.IniSet.Risky
			@session_write_close(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			self::clean_buffers();
			nocache_headers();
			$type = isset( $args['type'] ) && preg_match( '#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', (string) $args['type'] ) ? (string) $args['type'] : 'application/octet-stream';
			$disp = isset( $args['disposition'] ) && 'inline' === $args['disposition'] ? 'inline' : 'attachment';
			$name = isset( $args['filename'] ) ? str_replace( array( '"', "\r", "\n", '\\' ), '', (string) $args['filename'] ) : '';
			header( 'X-Robots-Tag: noindex, nofollow', true );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Type: ' . $type );
			header( 'Content-Disposition: ' . $disp . ( '' !== $name ? '; filename="' . $name . '"' : '' ) );
			header( 'Accept-Ranges: ' . ( $range ? 'bytes' : 'none' ) );
			if ( $part ) {
				status_header( 206 );
				header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
			}
			$left = $size > 0 ? $end - $start + 1 : 0;
			header( 'Content-Length: ' . $left );
			if ( $start > 0 ) {
				fseek( $fh, $start, SEEK_CUR );
			}
			while ( $left > 0 && ! feof( $fh ) ) {
				$chunk = fread( $fh, (int) min( self::CHUNK, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				if ( false === $chunk || '' === $chunk ) {
					break;
				}
				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw file bytes.
				$left -= strlen( $chunk );
				if ( ob_get_level() > 0 ) {
					@ob_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				flush();
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			exit;
		}

		/** Removes every removable output buffer, so no earlier output goes before the file. */
		private static function clean_buffers(): void {
			$n = 0;
			while ( ob_get_level() > 0 && $n++ < 20 ) {
				if ( ! @ob_end_clean() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					break;
				}
			}
		}

		/**
		 * HTTP self-test of a private folder: writes a wrapped probe with a
		 * random token, requests it from outside and deletes it.
		 *
		 * @param string $dir Folder (no trailing slash).
		 * @param string $url The folder's URL (no trailing slash).
		 * @return string 'safe' (the token did not come back), 'exposed', or 'unknown' (no answer).
		 */
		public static function probe( string $dir, string $url ): string {
			if ( '' === $dir || '' === $url || ! is_dir( $dir ) ) {
				return 'unknown';
			}
			$name  = 'probe-' . bin2hex( random_bytes( 8 ) ) . '.txt.php';
			$token = bin2hex( random_bytes( 8 ) );
			if ( ! self::write( $dir . '/' . $name, $token ) ) {
				return 'unknown';
			}
			$r = wp_remote_get(
				$url . '/' . $name,
				array(
					'timeout'     => 8,
					'redirection' => 0,
					'sslverify'   => false,
				)
			);
			@unlink( $dir . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			if ( is_wp_error( $r ) ) {
				return 'unknown';
			}
			return false !== strpos( (string) wp_remote_retrieve_body( $r ), $token ) ? 'exposed' : 'safe';
		}

		/**
		 * Deletes temporary files of write() / wrap_file() and probe files
		 * older than $age seconds in a folder. Returns the number deleted.
		 */
		public static function clean_tmp( string $dir, int $age = 3600 ): int {
			if ( '' === $dir || ! is_dir( $dir ) ) {
				return 0;
			}
			$n    = 0;
			$edge = time() - max( 60, $age );
			foreach ( (array) scandir( $dir ) as $f ) {
				$f = (string) $f;
				if ( ! preg_match( self::TMP_RE, $f ) && ! preg_match( '/^probe-[a-f0-9]{16}\.txt\.php$/', $f ) ) {
					continue;
				}
				$p = $dir . '/' . $f;
				if ( (int) @filemtime( $p ) < $edge && @unlink( $p ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
					++$n;
				}
			}
			return $n;
		}
	}

endif;
