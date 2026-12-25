<?php
/**
 * CKC_Settings — the ckc_settings option (autoload off), strict validation.
 *
 *  mode        off | test | live. test (default after activation) = only
 *              users with manage_options see the banner and the blocking;
 *              visitors get the site as before. live = everyone.
 *  policy      policy version (1+). A visitor whose choice was given for an
 *              older version is asked again. Raised by «Ask again» and by an
 *              import that adds a cookie or service that needs consent.
 *  policy_page page id of the privacy / cookie policy (0 = WordPress's
 *              privacy page, Settings → Privacy).
 *  title_el, text_el, title_en, text_en
 *              banner texts; empty = the built-in text. Plain text with at
 *              most links (wp_kses, a[href] only).
 *  icon        1 = floating «cookie settings» button bottom left,
 *              0 = only the [ckc_settings] link.
 *  gcm         off | basic | advanced (Google Consent Mode v2). basic =
 *              defaults «denied» and every Google tag held back until the
 *              choice; advanced = defaults «denied» but Google tags load
 *              (cookieless pings). Default basic.
 *  embeds      1 = iframes of known video, music and map services become
 *              click-to-load placeholders until Marketing consent.
 *  embeds_all  1 = in test mode the placeholders apply to every visitor
 *              (useful before the switch from another banner).
 *  code        category => HTML pasted by an administrator with
 *              unfiltered_html, printed inert until that category is allowed.
 *  log         1 = consent log on. log_years (1–10, 3), log_rows (1,000 –
 *              2,000,000, 200,000): what is older or more is pruned daily.
 *  log_per_min global limit of log writes per minute (10–600, 120).
 */

defined( 'ABSPATH' ) || exit;

final class CKC_Settings {

	const OPTION = 'ckc_settings';

	/** The categories a visitor can allow (necessary is always on). */
	const CATS = array( 'preferences', 'statistics', 'marketing' );

	/** Number limits: key => [min, max, default]. */
	const LIMITS = array(
		'log_years'   => array( 1, 10, 3 ),
		'log_rows'    => array( 1000, 2000000, 200000 ),
		'log_per_min' => array( 10, 600, 120 ),
	);

	/** Longest banner text (bytes). */
	const TEXT_MAX = 2000;

	/** Longest pasted code per category (bytes). */
	const CODE_MAX = 20000;

	/** Per-request cache. */
	private static $cache = null;

	public static function defaults(): array {
		$out = array(
			'mode'        => 'test',
			'policy'      => 1,
			'policy_page' => 0,
			'title_el'    => '',
			'text_el'     => '',
			'title_en'    => '',
			'text_en'     => '',
			'icon'        => true,
			'icon_side'   => 'left',
			'gcm'         => 'basic',
			'embeds'      => true,
			'embeds_all'  => false,
			'log'         => true,
			'code'        => array(
				'preferences' => '',
				'statistics'  => '',
				'marketing'   => '',
			),
		);
		foreach ( self::LIMITS as $k => $l ) {
			$out[ $k ] = $l[2];
		}
		return $out;
	}

	public static function get(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$raw = get_option( self::OPTION, null );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		self::$cache = self::clean( $raw );
		return self::$cache;
	}

	/** Validates a whole settings array (unknown keys dropped). */
	public static function clean( array $in ): array {
		$out = self::defaults();

		$mode        = isset( $in['mode'] ) && is_string( $in['mode'] ) ? $in['mode'] : 'test';
		$out['mode'] = in_array( $mode, array( 'off', 'test', 'live' ), true ) ? $mode : 'test';

		$out['policy']      = isset( $in['policy'] ) && is_numeric( $in['policy'] ) ? max( 1, min( 1000000, (int) $in['policy'] ) ) : 1;
		$out['policy_page'] = isset( $in['policy_page'] ) && is_numeric( $in['policy_page'] ) ? max( 0, (int) $in['policy_page'] ) : 0;

		foreach ( array( 'title_el', 'title_en' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? self::clean_title( $in[ $k ] ) : '';
		}
		foreach ( array( 'text_el', 'text_en' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? self::clean_text( $in[ $k ] ) : '';
		}
		foreach ( array( 'icon', 'embeds', 'embeds_all', 'log' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = (bool) $in[ $k ];
			}
		}
		$side             = isset( $in['icon_side'] ) && is_string( $in['icon_side'] ) ? $in['icon_side'] : 'left';
		$out['icon_side'] = 'right' === $side ? 'right' : 'left';

		$gcm        = isset( $in['gcm'] ) && is_string( $in['gcm'] ) ? $in['gcm'] : 'basic';
		$out['gcm'] = in_array( $gcm, array( 'off', 'basic', 'advanced' ), true ) ? $gcm : 'basic';

		foreach ( self::LIMITS as $k => $l ) {
			$v         = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? (int) $in[ $k ] : $l[2];
			$out[ $k ] = max( $l[0], min( $l[1], $v ) );
		}

		if ( isset( $in['code'] ) && is_array( $in['code'] ) ) {
			foreach ( self::CATS as $cat ) {
				$v                   = isset( $in['code'][ $cat ] ) && is_string( $in['code'][ $cat ] ) ? $in['code'][ $cat ] : '';
				$out['code'][ $cat ] = strlen( $v ) <= self::CODE_MAX ? trim( $v ) : '';
			}
		}
		return $out;
	}

	/** A banner title: plain text, one line. */
	public static function clean_title( string $v ): string {
		$v = sanitize_text_field( $v );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 120 ) : substr( $v, 0, 120 );
	}

	/** A banner text: plain text with at most links (a[href] only, http/https). */
	public static function clean_text( string $v ): string {
		if ( strlen( $v ) > self::TEXT_MAX ) {
			$v = substr( $v, 0, self::TEXT_MAX );
		}
		$v = wp_kses( $v, array( 'a' => array( 'href' => true ) ), array( 'http', 'https' ) );
		return trim( preg_replace( '/[ \t]+/', ' ', $v ) );
	}

	public static function save( array $s ): void {
		$s = self::clean( $s );
		update_option( self::OPTION, $s, false );
		self::$cache = $s;
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/** Raises the policy version: every visitor is asked again. */
	public static function bump_policy(): int {
		$s           = self::get();
		$s['policy'] = $s['policy'] + 1;
		self::save( $s );
		return $s['policy'];
	}

	/** URL of the policy page, '' when there is none. */
	public static function policy_url(): string {
		$id = self::get()['policy_page'];
		if ( $id <= 0 ) {
			$id = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		}
		if ( $id <= 0 || 'publish' !== get_post_status( $id ) ) {
			return '';
		}
		$url = get_permalink( $id );
		return is_string( $url ) ? $url : '';
	}
}
