<?php
/**
 * LOP_Crypt — sealed secrets (Bible §12, 1.42).
 *
 * The private VAPID key of the push notifications is kept in the lop_vapid
 * option (autoload off), sealed with AES-256-GCM. The key comes from the
 * salts in wp-config.php, so a copy of the database alone does not reveal
 * it. When the salts change the key can no longer be read: a new key pair
 * is made and every phone subscribes again (the settings page says so).
 */

defined( 'ABSPATH' ) || exit;

final class LOP_Crypt {

	public static function available(): bool {
		return function_exists( 'openssl_encrypt' )
			&& in_array( 'aes-256-gcm', array_map( 'strtolower', (array) openssl_get_cipher_methods() ), true );
	}

	/**
	 * The sealing key. 1.6.9: when a salt of wp-config.php is missing, empty
	 * or still the sample text, WordPress's own salts are used instead
	 * (wp_salt() then falls back to random values kept in the database), so
	 * the key is never a value anyone can know.
	 */
	private static function key(): string {
		$m  = '';
		$ok = true;
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT' ) as $c ) {
			$v   = defined( $c ) ? (string) constant( $c ) : '';
			$ok  = $ok && '' !== $v && 'put your unique phrase here' !== $v;
			$m  .= $v;
		}
		if ( ! $ok ) {
			$m = 'wp_salt|' . wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' );
		}
		return hash( 'sha256', 'live-operator-seal|' . $m, true );
	}

	/** AES-256-GCM, base64 with the prefix g1. '' when OpenSSL is missing. */
	public static function seal( string $plain ): string {
		if ( ! self::available() ) {
			return '';
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		return false === $ct ? '' : 'g1.' . base64_encode( $iv . $tag . $ct );
	}

	/** The sealed value, or null (other key, damaged, no OpenSSL). */
	public static function unseal( string $sealed ): ?string {
		if ( 0 !== strpos( $sealed, 'g1.' ) || ! self::available() ) {
			return null;
		}
		$raw = base64_decode( substr( $sealed, 3 ), true );
		if ( false === $raw || strlen( $raw ) < 28 ) {
			return null;
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? null : $plain;
	}
}
