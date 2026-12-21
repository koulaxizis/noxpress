<?php
/**
 * ORC_Settings — the orc_settings option and its strict validation
 * (Bible §11, whitelists; unknown keys dropped, bad values → defaults).
 *
 * Keys:
 *  - mods        array  module => bool. Only "newsletter" exists in 1.0.0;
 *                       every module is off until switched on.
 *  - mode        string 'test' (managers only, default) | 'live' | 'off'
 *  - lang        string visitor texts: 'auto' (site locale) | 'el' | 'en'
 *  - nl_url      string the list's sign-up address on the orOS relay,
 *                       https://<host>/nl/s/<16 a-z0-9>, or ''
 *  - nl_name     bool   name field in the form (default on)
 *  - nl_checkout bool   consent checkbox at checkout (WooCommerce, off)
 *  - nl_doi      bool   confirmation e-mail for checkout sign-ups too
 *                       (off by default: the checkout consent is enough)
 *  - nl_key      string shop key, 32 letters/digits, or '' (signs checkout
 *                       sign-ups so orOS can skip the confirmation)
 *  - nl_popup    bool   the form in a popup too (1.3.0, off)
 *  - nl_pop_delay  int  seconds before it opens, 5–300 (20)
 *  - nl_pop_scroll int  or after this % of the page, 0 (time only) or
 *                       10–100 (50)
 *  - nl_pop_days   int  at most once in this many days per browser,
 *                       1–365 (30)
 *  - od_areas    array  area => bool for the module «Δεδομένα για orOS»
 *                       (1.4.0): which areas orOS may read (ORC_Data::areas());
 *                       all on by default, the module itself is off
 *  - pn_rules    array  rule => bool (1.7.0): the orOS «Πίνακας» attention
 *                       rules (ORC_Pinakas::rules()), all on by default
 *  - pn_<rule>   int    a rule's threshold (days, hours or amount), within
 *                       the rule's limits, else its default
 *  - pn_skip_consign bool  (1.7.1) order_onhold leaves out the settlement
 *                       orders of Trade Accounts consignments, which stay on
 *                       hold on purpose until the bookstore pays (on)
 *  - pn_rs_own   string (1.7.1) Revenue Splitter beneficiaries that are the
 *                       shop itself, comma-separated: not owed to creators
 *  - t_<key>_el / t_<key>_en  visitor texts (Bible §14.17), keys in texts()
 *
 * Autoloaded: the front end reads it on every request where a form or the
 * checkout can show.
 */

defined( 'ABSPATH' ) || exit;

final class ORC_Settings {

	const OPT = 'orc_settings';

	/** Modules of this version. Future ones (stock, receipt, inbox) join here. */
	const MODULES = array( 'newsletter', 'offers', 'data' );

	/** Areas of the module «Δεδομένα για orOS» (= ORC_Data::areas() keys). */
	const AREAS = array( 'sales', 'titles', 'stock', 'splits', 'costs', 'bookstores', 'dates', 'attention', 'widgets', 'coupons', 'carts' );

	/** @var array|null Per-request cache. */
	private static $cache = null;

	/**
	 * Visitor texts: key => array( default EL, default EN, max length ).
	 * Plain text (sanitize_text_field), never msgids (Bible §14.17).
	 */
	public static function texts(): array {
		return array(
			'title'     => array( 'Newsletter', 'Newsletter', 120 ),
			'intro'     => array( 'Νέα και προσφορές στο email σου.', 'News and offers in your inbox.', 300 ),
			'email'     => array( 'Το email σου', 'Your email', 80 ),
			'name'      => array( 'Όνομα (προαιρετικό)', 'Name (optional)', 80 ),
			'button'    => array( 'Εγγραφή', 'Subscribe', 40 ),
			'note'      => array( 'Θα λάβεις email επιβεβαίωσης. Μπορείς να διαγραφείς όποτε θέλεις.', 'You will get a confirmation email. You can unsubscribe at any time.', 300 ),
			'checkbox'  => array( 'Θέλω να λαμβάνω το newsletter με νέα και προσφορές.', 'I want to receive the newsletter with news and offers.', 300 ),
			// Popup (1.3.0): empty title / intro = the form's.
			'pop_title' => array( '', '', 120 ),
			'pop_intro' => array( '', '', 300 ),
			'close'     => array( 'Κλείσιμο', 'Close', 40 ),
		);
	}

	public static function defaults(): array {
		$d = array(
			'mods'          => array_fill_keys( self::MODULES, false ),
			'mode'          => 'test',
			'lang'          => 'auto',
			'nl_url'        => '',
			'nl_name'       => true,
			'nl_checkout'   => false,
			'nl_doi'        => false,
			'nl_key'        => '',
			'nl_popup'      => false,
			'nl_pop_delay'  => 20,
			'nl_pop_scroll' => 50,
			'nl_pop_days'   => 30,
			'od_areas'      => array_fill_keys( self::AREAS, true ),
			'pn_rules'      => array_fill_keys( array_keys( self::pn_rules() ), true ),
			'pn_skip_consign' => true,
			'pn_rs_own'       => '',
		);
		foreach ( self::pn_rules() as $r => $t ) {
			if ( null !== $t ) {
				$d[ 'pn_' . $r ] = $t[0];
			}
		}
		foreach ( self::texts() as $k => $t ) {
			$d[ 't_' . $k . '_el' ] = $t[0];
			$d[ 't_' . $k . '_en' ] = $t[1];
		}
		return $d;
	}

	public static function get(): array {
		if ( null === self::$cache ) {
			$raw         = get_option( self::OPT, array() );
			self::$cache = self::sanitize( is_array( $raw ) ? $raw : array() );
		}
		return self::$cache;
	}

	public static function save( array $raw ): void {
		$clean = self::sanitize( $raw );
		update_option( self::OPT, $clean, true );
		self::$cache = $clean;
	}

	public static function sanitize( array $raw ): array {
		$d = self::defaults();
		$s = array();

		$s['mods'] = array();
		$mods      = isset( $raw['mods'] ) && is_array( $raw['mods'] ) ? $raw['mods'] : array();
		foreach ( self::MODULES as $m ) {
			$s['mods'][ $m ] = ! empty( $mods[ $m ] );
		}

		$s['mode'] = isset( $raw['mode'] ) && in_array( $raw['mode'], array( 'test', 'live', 'off' ), true ) ? $raw['mode'] : $d['mode'];
		$s['lang'] = isset( $raw['lang'] ) && in_array( $raw['lang'], array( 'auto', 'el', 'en' ), true ) ? $raw['lang'] : $d['lang'];

		$url         = isset( $raw['nl_url'] ) && is_string( $raw['nl_url'] ) ? $raw['nl_url'] : '';
		$s['nl_url'] = ORC_Relay::parse_link( $url );

		foreach ( array( 'nl_name', 'nl_checkout', 'nl_doi', 'nl_popup' ) as $k ) {
			$s[ $k ] = isset( $raw[ $k ] ) ? (bool) $raw[ $k ] : $d[ $k ];
		}

		$s['nl_pop_delay']  = self::int_in( $raw, 'nl_pop_delay', 5, 300, $d['nl_pop_delay'] );
		$s['nl_pop_scroll'] = self::int_in( $raw, 'nl_pop_scroll', 0, 100, $d['nl_pop_scroll'] );
		if ( $s['nl_pop_scroll'] > 0 && $s['nl_pop_scroll'] < 10 ) {
			$s['nl_pop_scroll'] = 10;
		}
		$s['nl_pop_days'] = self::int_in( $raw, 'nl_pop_days', 1, 365, $d['nl_pop_days'] );

		$s['od_areas'] = array();
		$areas         = isset( $raw['od_areas'] ) && is_array( $raw['od_areas'] ) ? $raw['od_areas'] : null;
		foreach ( self::AREAS as $a ) {
			// 1.6.0: an area newer than the saved settings starts on, like a fresh install
			// (the settings form always saves every area, so an unticked one stays off).
			$s['od_areas'][ $a ] = null === $areas || ! array_key_exists( $a, $areas ) ? true : ! empty( $areas[ $a ] );
		}

		// 1.7.0: Πίνακας rules (a rule newer than the saved settings starts on).
		$s['pn_rules'] = array();
		$rules         = isset( $raw['pn_rules'] ) && is_array( $raw['pn_rules'] ) ? $raw['pn_rules'] : null;
		foreach ( self::pn_rules() as $r => $t ) {
			$s['pn_rules'][ $r ] = null === $rules || ! array_key_exists( $r, $rules ) ? true : ! empty( $rules[ $r ] );
			if ( null !== $t ) {
				$s[ 'pn_' . $r ] = self::int_in( $raw, 'pn_' . $r, $t[1], $t[2], $t[0] );
			}
		}

		// 1.7.1: settings saved before it have no such key: on.
		$s['pn_skip_consign'] = array_key_exists( 'pn_skip_consign', $raw ) ? ! empty( $raw['pn_skip_consign'] ) : true;
		$own                  = isset( $raw['pn_rs_own'] ) && is_string( $raw['pn_rs_own'] ) ? sanitize_text_field( $raw['pn_rs_own'] ) : '';
		$s['pn_rs_own']       = mb_substr( trim( $own ), 0, 200 );

		$key         = isset( $raw['nl_key'] ) && is_string( $raw['nl_key'] ) ? trim( $raw['nl_key'] ) : '';
		$s['nl_key'] = preg_match( '/^[A-Za-z0-9]{32}$/', $key ) ? $key : '';

		foreach ( self::texts() as $k => $t ) {
			foreach ( array( 'el', 'en' ) as $i => $l ) {
				$f       = 't_' . $k . '_' . $l;
				$v       = isset( $raw[ $f ] ) && is_string( $raw[ $f ] ) ? trim( sanitize_text_field( $raw[ $f ] ) ) : null;
				$s[ $f ] = null === $v ? $d[ $f ] : mb_substr( $v, 0, $t[2] );
			}
		}
		// Required texts never stay empty (the English one may: it falls back to Greek).
		foreach ( array( 'email', 'button', 'checkbox', 'close' ) as $k ) {
			if ( '' === $s[ 't_' . $k . '_el' ] ) {
				$s[ 't_' . $k . '_el' ] = $d[ 't_' . $k . '_el' ];
			}
		}

		return $s;
	}

	/**
	 * Πίνακας rules: key => array( default, min, max ) or null. The same
	 * list as ORC_Pinakas::rules(), kept here so the settings load without
	 * the module.
	 */
	public static function pn_rules(): array {
		return array(
			'order_stuck'   => array( 3, 1, 60 ),
			'order_pending' => array( 24, 1, 720 ),
			'order_onhold'  => array( 3, 1, 60 ),
			'stock_out'     => null,
			'stock_low'     => null,
			'rs_owed'       => array( 1, 0, 100000 ),
			'ta_overdue'    => null,
			'ta_collect'    => null,
			'updates'       => null,
			'php_eol'       => array( 90, 7, 365 ),
			'cache_off'     => null,
			'preload_stuck' => array( 6, 1, 72 ),
			'cron_late'     => array( 2, 1, 72 ),
			// 1.8.0 (orOS request oros-20261221-pinakas-digest-asks, item 2).
			'backup_old'    => array( 7, 1, 90 ),
			'ssl_expiry'    => array( 14, 1, 60 ),
			'fatal_errors'  => null,
			'health_critical' => null,
		);
	}

	/** A whole number within [min, max]; anything else → the default. */
	private static function int_in( array $raw, string $k, int $min, int $max, int $def ): int {
		if ( ! isset( $raw[ $k ] ) || ! is_scalar( $raw[ $k ] ) || ! preg_match( '/^\d{1,6}$/', trim( (string) $raw[ $k ] ) ) ) {
			return $def;
		}
		$v = (int) trim( (string) $raw[ $k ] );
		return $v < $min || $v > $max ? $def : $v;
	}

	/** True when the module is switched on (and the plugin is not killed). */
	public static function module( string $m ): bool {
		$s = self::get();
		return ! empty( $s['mods'][ $m ] );
	}

	/**
	 * Whether the current visitor sees the front-end parts: live for
	 * everyone, test for managers only, off for nobody.
	 */
	public static function visible(): bool {
		if ( Oros_Connect::killed() ) {
			return false;
		}
		$mode = self::get()['mode'];
		if ( 'live' === $mode ) {
			return true;
		}
		return 'test' === $mode && current_user_can( Oros_Connect::cap() );
	}

	/** Visitor language: the setting, or the site locale ('auto'). */
	public static function visitor_lang(): string {
		$l = self::get()['lang'];
		if ( 'el' === $l || 'en' === $l ) {
			return $l;
		}
		$locale = function_exists( 'determine_locale' ) && ! is_admin() ? determine_locale() : get_locale();
		return ORC_Lang::from_locale( (string) $locale );
	}

	/**
	 * A visitor text in the visitor language; an empty English text shows
	 * the Greek one (Bible §14.17).
	 */
	public static function text( string $key, string $lang = '' ): string {
		$s    = self::get();
		$lang = '' !== $lang ? $lang : self::visitor_lang();
		$v    = isset( $s[ 't_' . $key . '_' . $lang ] ) ? (string) $s[ 't_' . $key . '_' . $lang ] : '';
		if ( '' === $v && 'en' === $lang ) {
			$v = isset( $s[ 't_' . $key . '_el' ] ) ? (string) $s[ 't_' . $key . '_el' ] : '';
		}
		/**
		 * Filters a visitor text (e.g. for WPML / Polylang).
		 *
		 * @param string $v    Text.
		 * @param string $key  title | intro | email | name | button | note | checkbox |
		 *                     pop_title | pop_intro | close.
		 * @param string $lang 'el' | 'en'.
		 */
		return (string) apply_filters( 'orc_text', $v, $key, $lang );
	}

	/** A fresh random shop key (32 letters and digits). */
	public static function new_key(): string {
		return wp_generate_password( 32, false, false );
	}
}
