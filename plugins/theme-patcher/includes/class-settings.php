<?php
/**
 * TP_Settings — single option `tp_settings` (JSON, autoloaded: it is read
 * on every front-end request and stays small).
 *
 * Shape:
 *  {
 *    "enabled":   bool,                 master switch (default false)
 *    "test_mode": bool,                 changes visible to shop managers only (default true)
 *    "prices": {                        price labels, for the whole store (not per theme)
 *      "zero": bool, "zero_text": { "el": str, "en": str }, "cart": bool,
 *      "empty": bool, "empty_text": { "el", "en" },
 *      "rules": [ { "cat": term id, "children": bool, "el": str, "en": str } ],
 *      "map":   { "<term id>": rule index },   derived from rules on save (§14.10)
 *      "lang":  "auto"|"el"|"en"      also the language of the sale badge texts
 *    },
 *    "sale": {                          sale badge text, for the whole store (not per theme)
 *      "on": bool,
 *      "text":     { "el", "en" },      template: {percent}, {amount}
 *      "upto":     { "el", "en" },      variable / grouped with different discounts
 *      "fallback": { "el", "en" },      no percentage (or below "min"); '' = theme's badge
 *      "single":   { "el", "en" },      product page; '' = same as "text"
 *      "round":    "floor"|"round",
 *      "min":      int 0–99             below this percentage the fallback text shows
 *    },
 *    "badges": {                        product badges (1.7.0), for the whole store (not per theme)
 *      "on":  bool,  "max": int 1–4,  "pos": "left"|"right"|"inline",
 *      "new": { "on": bool, "days": int 1–365, "text": { "el", "en" }, "color": "#rrggbb" },
 *      "low": { "on": bool, "qty": int 0–9999 (0 = WooCommerce's low stock amount), "text", "color" },
 *      "out": { "on": bool, "text", "color" },
 *      "own": { "on": bool, "color" },  per-product text (product meta _tp_badge)
 *      "rules": [ { "tax": "product_tag"|"product_cat", "term": term id, "el", "en" } ],
 *      "rule_color": "#rrggbb", "fg": "#rrggbb"
 *    },
 *    "consent": {                       scripts after cookie consent (1.8.0), store-wide
 *      "on": bool, "handles": [ script handle, … ] (max 10),
 *      "cats": [ "functional"|"analytics"|"performance"|"advertisement", … ]  any one unlocks
 *    },
 *    "a11y": {                          accessibility repairs (1.10.0), store-wide
 *      "on": bool, "labels": bool (aria-label that hides the visible text),
 *      "qty": bool (quantity +/- links become keyboard buttons),
 *      "contrast": bool, "scope": [ CSS selector, … ] (max 10) where text contrast is repaired
 *    },
 *    "themes": {
 *      "<stylesheet>": {
 *        "areas":  { "<area id>": { area config } },
 *        "texts":  [ { "find": str, "replace": "wc_title"|"custom", "custom": html, "scope": "all"|"shop"|"home"|"product" } ],
 *        "page":   { "same_tab": bool, "img_alt": bool, "aria": bool, "cat_img_size": size,
 *                    "remove": [ "tag.class" | ".class" | "#id", … ], "css": str },
 *        "guard":  bool,                theme settings cannot be written by page views
 *        "local_files": bool,           theme reads its own files from disk, not over HTTP
 *        "mods":   { "<theme setting>": value },   values forced on the front end
 *        "cats":   { "fallback": bool, "source": "recent"|"popular",
 *                    "lists": [ { "file": path, "include": [ term ids ], "hide_empty": bool } ] },
 *        "fingerprints": { "<theme-relative path>": "<sha1>" },
 *        "suspended":    [ "<area id>", … ]
 *      }
 *    }
 *  }
 *
 * Settings are stored per theme (stylesheet): with another theme active,
 * nothing applies (Bible §14 — safe theme switching). Price labels do not
 * depend on the theme, so they live outside the per-theme blocks.
 *
 * Every value is validated against a whitelist on save AND on import
 * (one implementation, Bible §11).
 */

defined( 'ABSPATH' ) || exit;

final class TP_Settings {

	const OPT = 'tp_settings';

	const MODES   = array( 'off', 'inject', 'replace' );
	const PARTS   = array( 'sale_badge', 'rating', 'price', 'button' );
	const ANCHORS = array( 'title', 'thumbnail' );
	const TAGS    = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'p', 'div', 'span' );
	const ALIGNS  = array( '', 'left', 'center', 'right' );
	const STYLE_COLORS = array( 'price', 'price_hover', 'btn_bg', 'btn_text', 'badge_bg', 'badge_text' );
	const SCOPES  = array( 'all', 'shop', 'home', 'product' );
	const SOURCES = array( 'recent', 'popular' );
	const LANGS   = array( 'auto', 'el', 'en' );

	const MAX_FILE_AREAS = 20;
	const MAX_TEXTS      = 40;
	const MAX_FIND_LEN   = 300;
	const MAX_CUSTOM_LEN = 500;
	const MAX_CSS_LEN    = 5120;
	const MAX_CAT_LISTS  = 5;
	const MAX_CAT_IDS    = 200;
	const MAX_REMOVE     = 10;
	const MAX_MODS       = 30;
	const MAX_MOD_LEN    = 500;

	const MAX_PRICE_RULES = 30;
	const MAX_LABEL_LEN   = 40;

	const MAX_BADGE_RULES = 10;
	const BADGE_POS       = array( 'left', 'right', 'inline' );
	const BADGE_TAX       = array( 'product_tag', 'product_cat' );

	const CONSENT_CATS        = array( 'functional', 'analytics', 'performance', 'advertisement' );
	const MAX_CONSENT_HANDLES = 10;
	const MAX_A11Y_SCOPE      = 10;

	/** Per-request cache of the decoded option. */
	private static $cache = null;

	/* =====================================================================
	 * Defaults
	 * =================================================================== */

	public static function defaults(): array {
		return array(
			'enabled'   => false,
			'test_mode' => true,
			'prices'    => self::prices_defaults(),
			'sale'      => self::sale_defaults(),
			'badges'    => self::badges_defaults(),
			'consent'   => self::consent_defaults(),
			'a11y'      => self::a11y_defaults(),
			'themes'    => array(),
		);
	}

	/** Scripts after cookie consent (1.8.0): off; MailerLite for WooCommerce listed. */
	public static function consent_defaults(): array {
		return array(
			'on'      => false,
			'handles' => array( 'mailerlite-rewrite-universal', 'mailerlite-classic-universal' ),
			'cats'    => array( 'functional', 'analytics' ),
		);
	}

	/**
	 * Accessibility repairs (1.10.0): off; once on, every repair is on.
	 * The default scope covers WooCommerce's stock text, the footer and
	 * the CookieYes bar (the low-contrast spots of a classic theme).
	 */
	public static function a11y_defaults(): array {
		return array(
			'on'       => false,
			'labels'   => true,
			'qty'      => true,
			'contrast' => true,
			'scope'    => array( '.stock', '.site-footer', '#cookie-law-info-bar', '.cky-consent-container' ),
		);
	}

	/** Product badges (1.7.0). Each badge is on once the module is on (Chris 2026-11-16). */
	public static function badges_defaults(): array {
		return array(
			'on'         => false,
			'max'        => 2,
			'pos'        => 'left',
			'new'        => array(
				'on'    => true,
				'days'  => 30,
				'text'  => array(
					'el' => 'Νέο',
					'en' => 'New',
				),
				'color' => '#6d4aff',
			),
			'low'        => array(
				'on'    => true,
				'qty'   => 0,
				'text'  => array(
					'el' => 'Τελευταία κομμάτια',
					'en' => 'Last pieces',
				),
				'color' => '#b45309',
			),
			'out'        => array(
				'on'    => true,
				'text'  => array(
					'el' => 'Εξαντλήθηκε',
					'en' => 'Sold out',
				),
				'color' => '#4b5563',
			),
			'own'        => array(
				'on'    => true,
				'color' => '#1f2937',
			),
			'rules'      => array(),
			'rule_color' => '#0f766e',
			'fg'         => '#ffffff',
		);
	}

	public static function prices_defaults(): array {
		return array(
			'zero'       => false,
			'zero_text'  => array(
				'el' => 'Δωρεάν',
				'en' => 'Free',
			),
			'cart'       => true,
			'empty'      => false,
			'empty_text' => array(
				'el' => '',
				'en' => '',
			),
			'rules'      => array(),
			'map'        => array(),
			'lang'       => 'auto',
		);
	}

	public static function sale_defaults(): array {
		return array(
			'on'       => false,
			'text'     => array(
				'el' => 'Έκπτωση {percent}',
				'en' => 'Sale {percent}',
			),
			'upto'     => array(
				'el' => 'Έως {percent}',
				'en' => 'Up to {percent}',
			),
			'fallback' => array(
				'el' => 'Προσφορά',
				'en' => 'Sale',
			),
			'single'   => array(
				'el' => '',
				'en' => '',
			),
			'round'    => 'floor',
			'min'      => 0,
		);
	}

	public static function theme_defaults(): array {
		return array(
			'areas'        => array(),
			'texts'        => array(),
			'page'         => self::page_defaults(),
			'guard'        => false,
			'local_files'  => false,
			'mods'         => array(),
			'cats'         => array(
				'fallback' => false,
				'source'   => 'recent',
				'lists'    => array(),
			),
			'fingerprints' => array(),
			'suspended'    => array(),
		);
	}

	public static function page_defaults(): array {
		return array(
			'same_tab'     => false,
			'img_alt'      => false,
			'aria'         => false,
			'cat_img_size' => '',
			'remove'       => array(),
			'css'          => '',
		);
	}

	public static function area_defaults(): array {
		return array(
			'mode'       => 'off',
			'parts'      => array( 'price', 'button' ),
			'hooks'      => false,
			'anchor'     => 'title',
			'tag'        => 'h3',
			'card'       => '',
			'badge_hide' => '',
			'thumb'      => '',
			'title'      => array(
				'sel'   => '',
				'lines' => '',
				'size'  => '',
			),
			'style'      => array(
				'price'       => '',
				'price_hover' => '',
				'btn_bg'      => '',
				'btn_text'    => '',
				'badge_bg'    => '',
				'badge_text'  => '',
				'align'       => '',
				'gap'         => '',
			),
			'css'        => '',
		);
	}

	/* =====================================================================
	 * Read
	 * =================================================================== */

	public static function get(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$raw = get_option( self::OPT, '' );
		// JSON string (own writes); an array is accepted too (written by an
		// option tool such as Site Bridge). The next save stores JSON again.
		$decoded = is_array( $raw ) ? $raw : ( is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null );
		// Stored data was validated on write; sanitize again anyway (cheap, defensive).
		self::$cache = is_array( $decoded ) ? self::sanitize_all( $decoded ) : self::defaults();
		return self::$cache;
	}

	/** Price label settings (store-wide). */
	public static function prices(): array {
		return self::get()['prices'];
	}

	/** Sale badge settings (store-wide). */
	public static function sale(): array {
		return self::get()['sale'];
	}

	/** Product badge settings (store-wide). */
	public static function badges(): array {
		return self::get()['badges'];
	}

	/** Scripts after cookie consent (store-wide). */
	public static function consent(): array {
		return self::get()['consent'];
	}

	/** Accessibility repairs (store-wide). */
	public static function a11y(): array {
		return self::get()['a11y'];
	}

	/** Active theme key (child theme stylesheet when a child is active). */
	public static function theme_key(): string {
		return (string) get_stylesheet();
	}

	/** Settings block of the active theme (defaults when none). */
	public static function theme( ?string $key = null ): array {
		$all = self::get();
		$key = null === $key ? self::theme_key() : $key;
		return isset( $all['themes'][ $key ] ) ? $all['themes'][ $key ] : self::theme_defaults();
	}

	/** Config of one area of the active theme (defaults when unset). */
	public static function area( string $id ): array {
		$t = self::theme();
		return isset( $t['areas'][ $id ] ) ? $t['areas'][ $id ] : self::area_defaults();
	}

	public static function is_suspended( string $id ): bool {
		$t = self::theme();
		return in_array( $id, $t['suspended'], true );
	}

	/** Mode of an area, 'off' when suspended. */
	public static function mode( string $id ): string {
		if ( self::is_suspended( $id ) ) {
			return 'off';
		}
		$a = self::area( $id );
		return $a['mode'];
	}

	/** True when the active theme has at least one area that is not off. */
	public static function has_active_areas(): bool {
		$t = self::theme();
		foreach ( $t['areas'] as $id => $a ) {
			if ( 'off' !== $a['mode'] && ! in_array( (string) $id, $t['suspended'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/** True when page-level features (texts / HTML rules / CSS) are configured. */
	public static function has_page_features(): bool {
		$t = self::theme();
		$p = $t['page'];
		return ! empty( $t['texts'] ) || $p['same_tab'] || $p['img_alt'] || $p['aria'] || '' !== $p['cat_img_size'] || ! empty( $p['remove'] ) || '' !== $p['css'];
	}

	/** True when anything at all is configured for the active theme. */
	public static function has_anything(): bool {
		$t = self::theme();
		return self::has_active_areas() || self::has_page_features() || $t['guard'] || $t['local_files'] || ! empty( $t['mods'] ) || $t['cats']['fallback'] || ! empty( $t['cats']['lists'] );
	}

	/* =====================================================================
	 * Write
	 * =================================================================== */

	public static function save( array $data ): bool {
		$clean = self::trust_texts( self::sanitize_all( $data ) );
		self::$cache = $clean;
		return false !== update_option( self::OPT, wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), true );
	}

	/**
	 * 1.9.3: sanitize_option_tp_settings. Raw text rows are written into
	 * every page as they are, so a write by anyone without unfiltered_html
	 * (an option tool, an import) keeps only the raw rows already stored,
	 * as save() does, whatever path it took.
	 *
	 * @param mixed $value Option value (JSON, or an array from an option tool).
	 * @return mixed
	 */
	public static function filter_option( $value ) {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'unfiltered_html' ) ) {
			return $value;
		}
		$decoded = is_array( $value ) ? $value : ( is_string( $value ) && '' !== $value ? json_decode( $value, true ) : null );
		if ( ! is_array( $decoded ) ) {
			return $value;
		}
		self::$cache = null;
		$shown       = self::$demoted; // save() already counted its own.
		$clean       = self::trust_texts( self::sanitize_all( $decoded ) );
		self::$demoted += $shown;
		return wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/** Text rows turned text-only by the last save() (shown to the user). */
	public static $demoted = 0;

	/**
	 * Text rows that write raw HTML ("raw") need unfiltered_html, which
	 * WooCommerce takes from shop managers. Without it, a new or changed
	 * row is saved text-only; rows already stored exactly as they are stay
	 * raw, so saving another tab never drops them (1.6.2).
	 */
	private static function trust_texts( array $all ): array {
		self::$demoted = 0;
		// 1.9.4: also for users with unfiltered_html. A row already stored
		// keeps its stored kind (a text-only row stays text-only when an
		// administrator saves the tab); only new rows by such a user may be
		// raw.
		$trusted = current_user_can( 'unfiltered_html' );
		$raw     = get_option( self::OPT, '' );
		$stored = is_array( $raw ) ? $raw : ( is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null );
		$stored = is_array( $stored ) ? self::sanitize_all( $stored ) : self::defaults();
		$kept   = array();
		foreach ( $stored['themes'] as $theme ) {
			foreach ( $theme['texts'] as $fix ) {
				$kept[ self::text_sig( $fix ) ] = $fix['raw'];
			}
		}
		foreach ( $all['themes'] as $key => $theme ) {
			foreach ( $theme['texts'] as $i => $fix ) {
				$sig = self::text_sig( $fix );
				if ( $trusted && ! isset( $kept[ $sig ] ) ) {
					continue; // A new row by a user who may write raw HTML.
				}
				if ( $fix['raw'] && empty( $kept[ $sig ] ) ) {
					$all['themes'][ $key ]['texts'][ $i ]['raw'] = false;
					if ( ! isset( $kept[ $sig ] ) ) {
						++self::$demoted;
					}
				}
			}
		}
		return $all;
	}

	private static function text_sig( array $fix ): string {
		$n = static function ( string $s ): string {
			return trim( str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), $s ) );
		};
		return md5( $n( (string) $fix['find'] ) . "\0" . $fix['replace'] . "\0" . $n( (string) $fix['custom'] ) );
	}

	/** Replace the settings block of one theme (others untouched). */
	public static function save_theme( array $theme, ?string $key = null ): bool {
		$all = self::get();
		$key = null === $key ? self::theme_key() : $key;
		$all['themes'][ $key ] = $theme;
		return self::save( $all );
	}

	/** Drop the per-request cache (after external option changes). */
	public static function flush(): void {
		self::$cache = null;
	}

	/* =====================================================================
	 * Validation (one implementation — admin POST, import, read)
	 * =================================================================== */

	public static function sanitize_all( array $raw ): array {
		$out = self::defaults();

		$out['enabled']   = ! empty( $raw['enabled'] );
		$out['test_mode'] = array_key_exists( 'test_mode', $raw ) ? ! empty( $raw['test_mode'] ) : true;

		if ( isset( $raw['prices'] ) && is_array( $raw['prices'] ) ) {
			$out['prices'] = self::sanitize_prices( $raw['prices'] );
		}
		if ( isset( $raw['sale'] ) && is_array( $raw['sale'] ) ) {
			$out['sale'] = self::sanitize_sale( $raw['sale'] );
		}
		if ( isset( $raw['badges'] ) && is_array( $raw['badges'] ) ) {
			$out['badges'] = self::sanitize_badges( $raw['badges'] );
		}
		if ( isset( $raw['consent'] ) && is_array( $raw['consent'] ) ) {
			$out['consent'] = self::sanitize_consent( $raw['consent'] );
		}
		if ( isset( $raw['a11y'] ) && is_array( $raw['a11y'] ) ) {
			$out['a11y'] = self::sanitize_a11y( $raw['a11y'] );
		}

		if ( isset( $raw['themes'] ) && is_array( $raw['themes'] ) ) {
			foreach ( $raw['themes'] as $key => $theme ) {
				$key = self::valid_theme_key( (string) $key );
				if ( '' === $key || ! is_array( $theme ) ) {
					continue;
				}
				$out['themes'][ $key ] = self::sanitize_theme( $theme );
			}
		}
		return $out;
	}

	public static function valid_theme_key( string $key ): string {
		return 1 === preg_match( '/^[A-Za-z0-9._-]{1,100}$/', $key ) ? $key : '';
	}

	public static function sanitize_theme( array $raw ): array {
		$out = self::theme_defaults();

		if ( isset( $raw['areas'] ) && is_array( $raw['areas'] ) ) {
			$files = 0;
			foreach ( $raw['areas'] as $id => $area ) {
				$id = self::valid_area_id( (string) $id );
				if ( '' === $id || ! is_array( $area ) ) {
					continue;
				}
				$is_file = TP_Areas::is_file_area( $id );
				if ( $is_file && ++$files > self::MAX_FILE_AREAS ) {
					continue;
				}
				$out['areas'][ $id ] = self::sanitize_area( $area, $id );
			}
		}

		$texts = isset( $raw['texts'] ) && is_array( $raw['texts'] ) ? $raw['texts'] : array();
		foreach ( $texts as $fix ) {
			if ( count( $out['texts'] ) >= self::MAX_TEXTS ) {
				break;
			}
			$fix = is_array( $fix ) ? self::sanitize_text( $fix ) : null;
			if ( null !== $fix ) {
				$out['texts'][] = $fix;
			}
		}

		if ( isset( $raw['page'] ) && is_array( $raw['page'] ) ) {
			$out['page'] = self::sanitize_page( $raw['page'] );
		}

		$out['guard']       = ! empty( $raw['guard'] );
		$out['local_files'] = ! empty( $raw['local_files'] );
		$out['mods']        = self::sanitize_mods( isset( $raw['mods'] ) && is_array( $raw['mods'] ) ? $raw['mods'] : array() );

		if ( isset( $raw['cats'] ) && is_array( $raw['cats'] ) ) {
			$out['cats'] = self::sanitize_cats( $raw['cats'] );
		}

		if ( isset( $raw['fingerprints'] ) && is_array( $raw['fingerprints'] ) ) {
			foreach ( $raw['fingerprints'] as $path => $hash ) {
				$path = self::valid_rel_path( (string) $path );
				if ( '' !== $path && is_string( $hash ) && 1 === preg_match( '/^[a-f0-9]{40}$/', $hash ) ) {
					$out['fingerprints'][ $path ] = $hash;
				}
			}
		}

		if ( isset( $raw['suspended'] ) && is_array( $raw['suspended'] ) ) {
			foreach ( $raw['suspended'] as $id ) {
				$id = self::valid_area_id( (string) $id );
				if ( '' !== $id && ! in_array( $id, $out['suspended'], true ) ) {
					$out['suspended'][] = $id;
				}
			}
		}

		return $out;
	}

	/**
	 * Price labels. Texts are plain text (no HTML), at most 40 characters.
	 * The map is kept only for term ids that a rule names or covers; it is
	 * rebuilt from the rules whenever the admin saves them.
	 */
	public static function sanitize_prices( array $raw ): array {
		$out = self::prices_defaults();

		$out['zero']  = ! empty( $raw['zero'] );
		$out['cart']  = array_key_exists( 'cart', $raw ) ? ! empty( $raw['cart'] ) : true;
		$out['empty'] = ! empty( $raw['empty'] );
		$out['lang']  = isset( $raw['lang'] ) && in_array( $raw['lang'], self::LANGS, true ) ? $raw['lang'] : 'auto';

		$zero             = isset( $raw['zero_text'] ) && is_array( $raw['zero_text'] ) ? $raw['zero_text'] : array();
		$out['zero_text'] = array(
			'el' => self::valid_label( isset( $zero['el'] ) ? $zero['el'] : '' ),
			'en' => self::valid_label( isset( $zero['en'] ) ? $zero['en'] : '' ),
		);
		if ( '' === $out['zero_text']['el'] ) {
			$out['zero_text']['el'] = 'Δωρεάν';
		}

		$empty             = isset( $raw['empty_text'] ) && is_array( $raw['empty_text'] ) ? $raw['empty_text'] : array();
		$out['empty_text'] = array(
			'el' => self::valid_label( isset( $empty['el'] ) ? $empty['el'] : '' ),
			'en' => self::valid_label( isset( $empty['en'] ) ? $empty['en'] : '' ),
		);

		$cats = array();
		foreach ( ( isset( $raw['rules'] ) && is_array( $raw['rules'] ) ) ? $raw['rules'] : array() as $r ) {
			if ( ! is_array( $r ) || count( $out['rules'] ) >= self::MAX_PRICE_RULES ) {
				continue;
			}
			$cat = isset( $r['cat'] ) ? (int) $r['cat'] : 0;
			$el  = self::valid_label( isset( $r['el'] ) ? $r['el'] : '' );
			$en  = self::valid_label( isset( $r['en'] ) ? $r['en'] : '' );
			if ( $cat <= 0 || isset( $cats[ $cat ] ) || ( '' === $el && '' === $en ) ) {
				continue;
			}
			$cats[ $cat ]   = true;
			$out['rules'][] = array(
				'cat'      => $cat,
				'children' => ! empty( $r['children'] ),
				'el'       => '' !== $el ? $el : $en,
				'en'       => $en,
			);
		}

		$n = count( $out['rules'] );
		foreach ( ( isset( $raw['map'] ) && is_array( $raw['map'] ) ) ? $raw['map'] : array() as $tid => $idx ) {
			$tid = (int) $tid;
			$idx = is_numeric( $idx ) ? (int) $idx : -1;
			if ( $tid > 0 && $idx >= 0 && $idx < $n ) {
				$out['map'][ $tid ] = $idx;
			}
		}
		return $out;
	}

	/**
	 * Scripts after consent: handles as WordPress registers them (letters,
	 * digits, - _ .), unique, at most MAX_CONSENT_HANDLES; categories from
	 * the whitelist. A missing list (older data) keeps its default.
	 */
	public static function sanitize_consent( array $raw ): array {
		$def = self::consent_defaults();
		$out = array(
			'on'      => ! empty( $raw['on'] ),
			'handles' => array(),
			'cats'    => array(),
		);
		$handles = isset( $raw['handles'] ) && is_array( $raw['handles'] ) ? $raw['handles'] : $def['handles'];
		foreach ( $handles as $h ) {
			$h = is_string( $h ) ? trim( $h ) : '';
			if ( 1 === preg_match( '/^[A-Za-z0-9._-]{1,80}$/', $h ) && ! in_array( $h, $out['handles'], true ) ) {
				$out['handles'][] = $h;
			}
			if ( count( $out['handles'] ) >= self::MAX_CONSENT_HANDLES ) {
				break;
			}
		}
		$cats = isset( $raw['cats'] ) && is_array( $raw['cats'] ) ? $raw['cats'] : $def['cats'];
		foreach ( self::CONSENT_CATS as $c ) {
			if ( in_array( $c, $cats, true ) ) {
				$out['cats'][] = $c;
			}
		}
		return $out;
	}

	/**
	 * Accessibility repairs. The scope is a list of simple CSS selectors
	 * (letters, digits, # . - _ space > and attribute brackets), unique, at
	 * most MAX_A11Y_SCOPE; it is printed as JSON for querySelectorAll, which
	 * only reads it. A missing list (older data) keeps its default.
	 */
	public static function sanitize_a11y( array $raw ): array {
		$def = self::a11y_defaults();
		$out = array(
			'on'       => ! empty( $raw['on'] ),
			'labels'   => array_key_exists( 'labels', $raw ) ? ! empty( $raw['labels'] ) : $def['labels'],
			'qty'      => array_key_exists( 'qty', $raw ) ? ! empty( $raw['qty'] ) : $def['qty'],
			'contrast' => array_key_exists( 'contrast', $raw ) ? ! empty( $raw['contrast'] ) : $def['contrast'],
			'scope'    => array(),
		);
		$scope = isset( $raw['scope'] ) && is_array( $raw['scope'] ) ? $raw['scope'] : $def['scope'];
		foreach ( $scope as $sel ) {
			$sel = is_string( $sel ) ? trim( preg_replace( '/\s+/', ' ', $sel ) ) : '';
			if ( 1 === preg_match( '/^[A-Za-z0-9#.\-_ >\[\]=*^$|~"]{1,120}$/', $sel ) && ! in_array( $sel, $out['scope'], true ) ) {
				$out['scope'][] = $sel;
			}
			if ( count( $out['scope'] ) >= self::MAX_A11Y_SCOPE ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Sale badge. Texts are plain text templates (same limits as the price
	 * labels); the placeholders are filled on output. An empty main or
	 * "up to" text falls back to the default, so the badge never goes blank
	 * by mistake; an empty fallback or product page text is a choice.
	 */
	public static function sanitize_sale( array $raw ): array {
		$def = self::sale_defaults();
		$out = $def;

		$out['on']    = ! empty( $raw['on'] );
		$out['round'] = isset( $raw['round'] ) && 'round' === $raw['round'] ? 'round' : 'floor';
		$out['min']   = isset( $raw['min'] ) && is_numeric( $raw['min'] ) ? max( 0, min( 99, (int) $raw['min'] ) ) : 0;

		foreach ( array( 'text', 'upto', 'fallback', 'single' ) as $key ) {
			// A missing text (older data, partial import) keeps its default; a posted empty one is a choice.
			$pair = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : $def[ $key ];
			$el   = self::valid_label( isset( $pair['el'] ) ? $pair['el'] : '' );
			$en   = self::valid_label( isset( $pair['en'] ) ? $pair['en'] : '' );
			if ( ( 'text' === $key || 'upto' === $key ) && '' === $el ) {
				$el = '' !== $en ? $en : $def[ $key ]['el'];
			}
			if ( '' === $el && '' !== $en ) {
				$el = $en;
			}
			$out[ $key ] = array(
				'el' => $el,
				'en' => $en,
			);
		}
		return $out;
	}

	/**
	 * Product badges. A missing badge text (older data, partial import)
	 * keeps its default; an empty Greek text falls back to the English one
	 * and then to the default, so a badge that is on never shows empty.
	 * Rules without a term or a text are dropped; one rule per term.
	 */
	public static function sanitize_badges( array $raw ): array {
		$def = self::badges_defaults();
		$out = $def;

		$out['on']  = ! empty( $raw['on'] );
		$out['max'] = isset( $raw['max'] ) && is_numeric( $raw['max'] ) ? max( 1, min( 4, (int) $raw['max'] ) ) : $def['max'];
		$out['pos'] = isset( $raw['pos'] ) && in_array( $raw['pos'], self::BADGE_POS, true ) ? $raw['pos'] : $def['pos'];

		foreach ( array( 'new', 'low', 'out', 'own' ) as $key ) {
			$in = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
			// A missing switch (older data) keeps the default; a posted form always sends it.
			$out[ $key ]['on']    = array_key_exists( 'on', $in ) ? ! empty( $in['on'] ) : $def[ $key ]['on'];
			$out[ $key ]['color'] = self::valid_color( isset( $in['color'] ) ? $in['color'] : '', $def[ $key ]['color'] );
			if ( isset( $def[ $key ]['text'] ) ) {
				$pair = isset( $in['text'] ) && is_array( $in['text'] ) ? $in['text'] : $def[ $key ]['text'];
				$el   = self::valid_label( isset( $pair['el'] ) ? $pair['el'] : '' );
				$en   = self::valid_label( isset( $pair['en'] ) ? $pair['en'] : '' );
				if ( '' === $el ) {
					$el = '' !== $en ? $en : $def[ $key ]['text']['el'];
				}
				$out[ $key ]['text'] = array(
					'el' => $el,
					'en' => $en,
				);
			}
		}
		$out['new']['days'] = isset( $raw['new']['days'] ) && is_numeric( $raw['new']['days'] ) ? max( 1, min( 365, (int) $raw['new']['days'] ) ) : $def['new']['days'];
		$out['low']['qty']  = isset( $raw['low']['qty'] ) && is_numeric( $raw['low']['qty'] ) ? max( 0, min( 9999, (int) $raw['low']['qty'] ) ) : $def['low']['qty'];

		$out['rules'] = array();
		$seen         = array();
		if ( isset( $raw['rules'] ) && is_array( $raw['rules'] ) ) {
			foreach ( $raw['rules'] as $r ) {
				if ( ! is_array( $r ) || count( $out['rules'] ) >= self::MAX_BADGE_RULES ) {
					continue;
				}
				$tax  = isset( $r['tax'] ) && in_array( $r['tax'], self::BADGE_TAX, true ) ? $r['tax'] : '';
				$term = isset( $r['term'] ) && is_numeric( $r['term'] ) ? (int) $r['term'] : 0;
				$el   = self::valid_label( isset( $r['el'] ) ? $r['el'] : '' );
				$en   = self::valid_label( isset( $r['en'] ) ? $r['en'] : '' );
				if ( '' === $tax || $term <= 0 || ( '' === $el && '' === $en ) || isset( $seen[ $tax . ':' . $term ] ) ) {
					continue;
				}
				$seen[ $tax . ':' . $term ] = true;
				$out['rules'][]             = array(
					'tax'  => $tax,
					'term' => $term,
					'el'   => '' !== $el ? $el : $en,
					'en'   => $en,
				);
			}
		}
		$out['rule_color'] = self::valid_color( isset( $raw['rule_color'] ) ? $raw['rule_color'] : '', $def['rule_color'] );
		$out['fg']         = self::valid_color( isset( $raw['fg'] ) ? $raw['fg'] : '', $def['fg'] );
		return $out;
	}

	/** "#rrggbb" (lower case), else the fallback. */
	public static function valid_color( $color, string $fallback ): string {
		$color = is_string( $color ) ? strtolower( trim( $color ) ) : '';
		return 1 === preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : $fallback;
	}

	/** Label text: plain text, one line, at most MAX_LABEL_LEN characters. */
	public static function valid_label( $text ): string {
		if ( ! is_scalar( $text ) ) {
			return '';
		}
		$text = sanitize_text_field( (string) $text );
		return mb_strlen( $text ) > self::MAX_LABEL_LEN ? mb_substr( $text, 0, self::MAX_LABEL_LEN ) : $text;
	}

	/** Area ids: built-in ids or "file:<theme-relative .php path>". */
	public static function valid_area_id( string $id ): string {
		if ( isset( TP_Areas::builtin()[ $id ] ) ) {
			return $id;
		}
		if ( 0 === strpos( $id, TP_Areas::FILE_PREFIX ) ) {
			$path = self::valid_rel_path( substr( $id, strlen( TP_Areas::FILE_PREFIX ) ) );
			return '' === $path ? '' : TP_Areas::FILE_PREFIX . $path;
		}
		return '';
	}

	/**
	 * Theme-relative PHP path: letters, digits, "_", "-", ".", "/"; no
	 * leading slash, no "..", must end in ".php". Existence is checked by
	 * the admin UI when an area is added (the setting itself may outlive a
	 * theme file, e.g. after an update — the detector reports it).
	 */
	public static function valid_rel_path( string $path ): string {
		$path = str_replace( '\\', '/', trim( $path ) );
		if ( '' === $path || strlen( $path ) > 200 ) {
			return '';
		}
		if ( 1 !== preg_match( '#^[A-Za-z0-9_\-][A-Za-z0-9_\-./]*\.php$#', $path ) ) {
			return '';
		}
		if ( false !== strpos( $path, '..' ) || false !== strpos( $path, '//' ) ) {
			return '';
		}
		return $path;
	}

	/** Image size name (existence is checked at run time). */
	public static function valid_size( string $size ): string {
		$size = trim( $size );
		return 1 === preg_match( '/^[A-Za-z0-9_-]{1,60}$/', $size ) ? $size : '';
	}

	/** Registered image size (core sizes included). */
	public static function size_exists( string $size ): bool {
		return '' !== $size && in_array( $size, get_intermediate_image_sizes(), true );
	}

	public static function sanitize_area( array $raw, string $id ): array {
		$out   = self::area_defaults();
		$modes = TP_Areas::modes_for( $id );

		$mode        = isset( $raw['mode'] ) ? (string) $raw['mode'] : 'off';
		$out['mode'] = in_array( $mode, $modes, true ) ? $mode : 'off';

		if ( isset( $raw['parts'] ) && is_array( $raw['parts'] ) ) {
			$parts = array();
			foreach ( self::PARTS as $p ) { // Keep canonical order.
				if ( in_array( $p, $raw['parts'], true ) ) {
					$parts[] = $p;
				}
			}
			$out['parts'] = $parts;
		}

		$out['hooks'] = ! empty( $raw['hooks'] );

		$anchor        = isset( $raw['anchor'] ) ? (string) $raw['anchor'] : 'title';
		$out['anchor'] = in_array( $anchor, self::ANCHORS, true ) ? $anchor : 'title';

		$tag        = isset( $raw['tag'] ) ? strtolower( (string) $raw['tag'] ) : 'h3';
		$out['tag'] = in_array( $tag, self::TAGS, true ) ? $tag : 'h3';

		$out['card']       = self::valid_selector( isset( $raw['card'] ) ? (string) $raw['card'] : '' );
		$out['badge_hide'] = self::valid_selector( isset( $raw['badge_hide'] ) ? (string) $raw['badge_hide'] : '' );
		$out['thumb']      = self::valid_size( isset( $raw['thumb'] ) ? (string) $raw['thumb'] : '' );

		$title               = isset( $raw['title'] ) && is_array( $raw['title'] ) ? $raw['title'] : array();
		$out['title']['sel'] = self::valid_selector( isset( $title['sel'] ) ? (string) $title['sel'] : '' );
		$lines               = isset( $title['lines'] ) ? trim( (string) $title['lines'] ) : '';
		$out['title']['lines'] = ( 1 === preg_match( '/^[1-5]$/', $lines ) ) ? $lines : '';
		$size                = isset( $title['size'] ) ? trim( (string) $title['size'] ) : '';
		$out['title']['size'] = ( 1 === preg_match( '/^\d{1,2}$/', $size ) && (int) $size >= 8 ) ? $size : '';

		$style = isset( $raw['style'] ) && is_array( $raw['style'] ) ? $raw['style'] : array();
		foreach ( self::STYLE_COLORS as $k ) {
			$c                  = isset( $style[ $k ] ) ? sanitize_hex_color( (string) $style[ $k ] ) : '';
			$out['style'][ $k ] = is_string( $c ) ? $c : '';
		}
		$align                 = isset( $style['align'] ) ? (string) $style['align'] : '';
		$out['style']['align'] = in_array( $align, self::ALIGNS, true ) ? $align : '';
		$gap                   = isset( $style['gap'] ) ? trim( (string) $style['gap'] ) : '';
		$out['style']['gap']   = ( '' !== $gap && 1 === preg_match( '/^\d{1,3}$/', $gap ) ) ? $gap : '';

		$css        = isset( $raw['css'] ) ? (string) $raw['css'] : '';
		$out['css'] = self::valid_css( $css );

		return $out;
	}

	public static function sanitize_page( array $raw ): array {
		$out                 = self::page_defaults();
		$out['same_tab']     = ! empty( $raw['same_tab'] );
		$out['img_alt']      = ! empty( $raw['img_alt'] );
		$out['aria']         = ! empty( $raw['aria'] );
		$out['cat_img_size'] = self::valid_size( isset( $raw['cat_img_size'] ) ? (string) $raw['cat_img_size'] : '' );
		$out['css']          = self::valid_css( isset( $raw['css'] ) ? (string) $raw['css'] : '' );
		foreach ( ( isset( $raw['remove'] ) && is_array( $raw['remove'] ) ) ? $raw['remove'] : array() as $sel ) {
			$sel = self::valid_simple_selector( (string) $sel );
			if ( '' !== $sel && ! in_array( $sel, $out['remove'], true ) && count( $out['remove'] ) < self::MAX_REMOVE ) {
				$out['remove'][] = $sel;
			}
		}
		return $out;
	}

	/**
	 * "tag.class", ".class", "tag#id" or "#id", optionally followed by
	 * ":empty" (removed only when it holds no text and no image / icon) —
	 * elements removed from the page HTML.
	 */
	public static function valid_simple_selector( string $sel ): string {
		$sel = trim( $sel );
		return 1 === preg_match( '/^([a-z][a-z0-9]{0,9})?[.#][A-Za-z_][A-Za-z0-9_-]{0,60}(:empty)?$/', $sel ) ? $sel : '';
	}

	/**
	 * Theme setting overrides: name => value. Values are plain text
	 * (numbers become integers) — the theme escapes them where it prints.
	 */
	public static function sanitize_mods( array $raw ): array {
		$out = array();
		foreach ( $raw as $name => $value ) {
			$name = (string) $name;
			if ( 1 !== preg_match( '/^[A-Za-z0-9_\-]{1,100}$/', $name ) || count( $out ) >= self::MAX_MODS || ! is_scalar( $value ) ) {
				continue;
			}
			$value = sanitize_text_field( (string) $value );
			if ( mb_strlen( $value ) > self::MAX_MOD_LEN ) {
				continue;
			}
			$out[ $name ] = 1 === preg_match( '/^-?\d{1,9}$/', $value ) ? (int) $value : $value;
		}
		return $out;
	}

	public static function sanitize_cats( array $raw ): array {
		$out = array(
			'fallback' => ! empty( $raw['fallback'] ),
			'source'   => isset( $raw['source'] ) && in_array( $raw['source'], self::SOURCES, true ) ? $raw['source'] : 'recent',
			'lists'    => array(),
		);
		$lists = isset( $raw['lists'] ) && is_array( $raw['lists'] ) ? $raw['lists'] : array();
		foreach ( $lists as $l ) {
			if ( ! is_array( $l ) || count( $out['lists'] ) >= self::MAX_CAT_LISTS ) {
				continue;
			}
			$file = self::valid_rel_path( isset( $l['file'] ) ? (string) $l['file'] : '' );
			if ( '' === $file ) {
				continue;
			}
			$ids = array();
			foreach ( ( isset( $l['include'] ) && is_array( $l['include'] ) ) ? $l['include'] : array() as $tid ) {
				$tid = (int) $tid;
				if ( $tid > 0 && ! in_array( $tid, $ids, true ) && count( $ids ) < self::MAX_CAT_IDS ) {
					$ids[] = $tid;
				}
			}
			$out['lists'][] = array(
				'file'       => $file,
				'include'    => $ids,
				'hide_empty' => ! empty( $l['hide_empty'] ),
			);
		}
		return $out;
	}

	/**
	 * Plain CSS selector (card, title, theme badge). No braces,
	 * semicolons, angle brackets, quotes, backslashes or at-rules.
	 */
	public static function valid_selector( string $sel ): string {
		$sel = trim( $sel );
		if ( '' === $sel || strlen( $sel ) > 120 ) {
			return '';
		}
		return 1 === preg_match( '/^[A-Za-z0-9_\-.#\s,:()\[\]=*>+~]+$/', $sel ) && false === strpos( $sel, '@' ) ? $sel : '';
	}

	/** Custom CSS: tags stripped, no "<" at all, length cap. */
	public static function valid_css( string $css ): string {
		$css = wp_strip_all_tags( $css );
		$css = str_replace( '<', '', $css );
		$css = trim( $css );
		if ( strlen( $css ) > self::MAX_CSS_LEN ) {
			$css = substr( $css, 0, self::MAX_CSS_LEN );
		}
		return $css;
	}

	/**
	 * Text table row. "find" is kept raw (it is only searched for); the
	 * custom replacement may hold simple HTML (links, emphasis) and goes
	 * through wp_kses_post(). An empty custom text removes the found text.
	 * "raw" rows are searched in the whole HTML; text-only rows (saved
	 * without unfiltered_html) change visible text only. Rows stored
	 * before 1.6.2 carry no flag and stay raw.
	 */
	public static function sanitize_text( array $raw ): ?array {
		// 1.9.4: line breaks as LF and no NUL bytes, so a row reads the same
		// after a round trip through the browser (CRLF) and its signature holds.
		$norm = static function ( string $s ): string {
			return str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), $s );
		};
		$find = isset( $raw['find'] ) ? trim( $norm( (string) $raw['find'] ) ) : '';
		if ( '' === $find || mb_strlen( $find ) > self::MAX_FIND_LEN ) {
			return null;
		}
		$replace = isset( $raw['replace'] ) && 'wc_title' === $raw['replace'] ? 'wc_title' : 'custom';
		$custom  = isset( $raw['custom'] ) ? trim( wp_kses_post( $norm( (string) $raw['custom'] ) ) ) : '';
		if ( mb_strlen( $custom ) > self::MAX_CUSTOM_LEN ) {
			$custom = '';
		}
		$scope = isset( $raw['scope'] ) && in_array( $raw['scope'], self::SCOPES, true ) ? $raw['scope'] : 'all';
		return array(
			'find'    => $find,
			'replace' => $replace,
			'custom'  => $custom,
			'scope'   => $scope,
			'raw'     => array_key_exists( 'raw', $raw ) ? ! empty( $raw['raw'] ) : true,
		);
	}
}
