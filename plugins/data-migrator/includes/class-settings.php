<?php
/**
 * NM_Settings — the nm_settings option (autoload off), strict validation.
 *
 *  storage     absolute folder for backups ('' = chosen on first use)
 *  part_mb     split archives into parts of this size (0 = one file)
 *  exclude     user exclusion patterns, one per line
 *  keep        keep the backups when the plugin is deleted (default no)
 *  sched_quota size limit of all scheduled backups in GB (0 = none)
 *  sched_mail  email the admin about scheduled runs: fail | all | none
 *  encrypt     encrypt new backups with AES-256 (default off)
 *
 * The encryption password: the constant NM_BACKUP_PASSWORD in
 * wp-config.php, else the nm_crypt_pass option (autoload off), sealed with
 * the site's keys (NM_Crypt::seal). It is never stored in plain text.
 * 1.7.0: it is stored only when wp-config.php has real salts (else the
 * seal key would be known); the option name reads as a secret to
 * secret-masking tools, the old name nm_crypt moves over on first read,
 * and the dump never includes either row.
 */

defined( 'ABSPATH' ) || exit;

final class NM_Settings {

	const OPTION = 'nm_settings';
	const CRYPT  = 'nm_crypt_pass';
	const OLD    = 'nm_crypt';

	/** Why the last set_password() refused: '' | salts | openssl. */
	public static $why = '';

	/** The sealed password option ('' when none), moving the 1.6 name over. */
	private static function sealed(): string {
		$v = get_option( self::CRYPT, '' );
		if ( is_string( $v ) && '' !== $v ) {
			return $v;
		}
		$old = get_option( self::OLD, '' );
		if ( is_string( $old ) && '' !== $old ) {
			update_option( self::CRYPT, $old, false );
			delete_option( self::OLD );
			return $old;
		}
		return '';
	}

	/** Allowed part sizes in MB. */
	const PARTS = array( 0, 100, 250, 500, 1024, 2048 );

	public static function defaults(): array {
		return array(
			'storage' => '',
			'part_mb' => 0,
			'exclude' => '',
			'keep'        => false,
			'sched_quota' => 5,
			'sched_mail'  => 'fail',
			'encrypt'     => false,
		);
	}

	public static function get(): array {
		$v = get_option( self::OPTION, array() );
		$v = is_array( $v ) ? $v : array();
		return self::clean( array_merge( self::defaults(), $v ) );
	}

	public static function save( array $v ): void {
		update_option( self::OPTION, self::clean( $v ), false );
	}

	public static function clean( array $v ): array {
		$d   = self::defaults();
		$out = array();

		$s              = isset( $v['storage'] ) && is_string( $v['storage'] ) ? trim( $v['storage'] ) : '';
		$out['storage'] = ( '' !== $s && path_is_absolute( $s ) && false === strpos( $s, '..' ) ) ? NM_Util::norm( $s ) : '';

		$p              = isset( $v['part_mb'] ) ? (int) $v['part_mb'] : 0;
		$out['part_mb'] = in_array( $p, self::PARTS, true ) ? $p : $d['part_mb'];

		$lines = array();
		$ex    = isset( $v['exclude'] ) && is_string( $v['exclude'] ) ? $v['exclude'] : '';
		foreach ( preg_split( '/\R/', $ex ) as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line && strlen( $line ) <= 200 && ! preg_match( '/[\x00-\x1f]/', $line ) ) {
				$lines[] = $line;
			}
		}
		$out['exclude'] = implode( "\n", array_slice( array_unique( $lines ), 0, 100 ) );
		$out['keep']    = ! empty( $v['keep'] );

		$out['sched_quota'] = max( 0, min( 10000, (int) ( $v['sched_quota'] ?? $d['sched_quota'] ) ) );
		$out['sched_mail']  = in_array( $v['sched_mail'] ?? '', array( 'fail', 'all', 'none' ), true ) ? $v['sched_mail'] : $d['sched_mail'];
		$out['encrypt']     = ! empty( $v['encrypt'] );
		return $out;
	}

	/** Where the password comes from: const | option | unreadable | none. */
	public static function password_source(): string {
		if ( defined( 'NM_BACKUP_PASSWORD' ) && is_string( NM_BACKUP_PASSWORD ) && '' !== NM_BACKUP_PASSWORD ) {
			return 'const';
		}
		$v = self::sealed();
		if ( '' === $v ) {
			return 'none';
		}
		return null === NM_Crypt::unseal( $v ) ? 'unreadable' : 'option';
	}

	/** The encryption password, or null when there is none to read. */
	public static function password(): ?string {
		if ( defined( 'NM_BACKUP_PASSWORD' ) && is_string( NM_BACKUP_PASSWORD ) && '' !== NM_BACKUP_PASSWORD ) {
			return NM_BACKUP_PASSWORD;
		}
		$v = self::sealed();
		return '' !== $v ? NM_Crypt::unseal( $v ) : null;
	}

	/** Store a password ('' removes it). False when it cannot be sealed. */
	public static function set_password( string $pw ): bool {
		self::$why = '';
		if ( '' === $pw ) {
			delete_option( self::CRYPT );
			delete_option( self::OLD );
			return true;
		}
		// 1.7.0: without real salts the seal key is public: refuse.
		if ( ! NM_Dropbox::salts_ok() ) {
			self::$why = 'salts';
			return false;
		}
		$sealed = NM_Crypt::seal( $pw );
		if ( '' === $sealed ) {
			self::$why = 'openssl';
			return false;
		}
		delete_option( self::OLD );
		update_option( self::CRYPT, $sealed, false );
		return true;
	}

	/** Exclusion patterns as a list. */
	public static function patterns(): array {
		$s = self::get();
		return '' === $s['exclude'] ? array() : explode( "\n", $s['exclude'] );
	}
}
