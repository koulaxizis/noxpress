<?php
/**
 * CKC_Block — holds back third-party scripts and iframes until consent.
 *
 * Everything is printed inert and the same for every visitor; the browser
 * turns it on after the choice (CKC_Front's script). So a page cache (Fast
 * Pages, WP Rocket, Cloudflare) keeps serving one correct page (Bible §24):
 *
 *   <script type="text/plain" data-ckc="statistics" data-ckc-src="…">
 *   <div class="ckc-embed" data-ckc="marketing"><iframe data-ckc-src="…">…
 *
 * Sources:
 *  - script handles of the services (script_loader_tag);
 *  - URL patterns of the services and the built-in trackers, in the final
 *    HTML: <script src>, inline scripts that load such a URL, <iframe src>;
 *  - iframes of known embed services (YouTube, Vimeo, Spotify, SoundCloud,
 *    Google Maps …) become click-to-load placeholders («Load only this»).
 *
 * The whole page passes through html() once: on WordPress 6.9+ through the
 * core template output buffer (priority 50, before Fast Pages stores the
 * page at PHP_INT_MAX), before 6.9 through our own wrapper template inside
 * Fast Pages' (template_include PHP_INT_MAX - 20). A regex failure leaves
 * that part of the page as it was; tags already held by handle stay held.
 * A tag already inert (type="text/plain", e.g. Theme Patcher's consent
 * gate) is never touched.
 */

defined( 'ABSPATH' ) || exit;

final class CKC_Block {

	/** Late, so other plugins have changed the tag first (Theme Patcher: 100). */
	const PRIORITY = 110;

	/** Built-in trackers: pattern => category (scripts). */
	const TRACKERS = array(
		'googletagmanager.com/gtag/js' => 'statistics',
		'googletagmanager.com/gtm.js'  => 'statistics',
		'google-analytics.com/'        => 'statistics',
		'static.hotjar.com'            => 'statistics',
		'clarity.ms/tag'               => 'statistics',
		'connect.facebook.net'         => 'marketing',
		'googleadservices.com'         => 'marketing',
		'doubleclick.net'              => 'marketing',
		'snap.licdn.com'               => 'marketing',
		'analytics.tiktok.com'         => 'marketing',
		'static.ads-twitter.com'       => 'marketing',
		's.pinimg.com/ct/'             => 'marketing',
		'platform.twitter.com/widgets' => 'marketing',
		'instagram.com/embed.js'       => 'marketing',
		'tiktok.com/embed.js'          => 'marketing',
	);

	/** Google tags, left to Consent Mode in «advanced». */
	const GOOGLE = array( 'googletagmanager.com/gtag/js', 'googletagmanager.com/gtm.js', 'google-analytics.com/' );

	/** Built-in embed services (iframes): pattern => label. */
	const EMBEDS = array(
		'youtube.com/embed'           => 'YouTube',
		'youtube-nocookie.com/embed'  => 'YouTube',
		'player.vimeo.com'            => 'Vimeo',
		'open.spotify.com/embed'      => 'Spotify',
		'w.soundcloud.com/player'     => 'SoundCloud',
		'google.com/maps/embed'       => 'Google Maps',
		'maps.google.'                => 'Google Maps',
		'instagram.com/p/'            => 'Instagram',
		'instagram.com/reel/'         => 'Instagram',
		'facebook.com/plugins'        => 'Facebook',
		'platform.twitter.com/embed'  => 'X (Twitter)',
		'tiktok.com/embed'            => 'TikTok',
		'dailymotion.com/embed'       => 'Dailymotion',
		'bandcamp.com/EmbeddedPlayer' => 'Bandcamp',
	);

	private static $template = '';
	private static $level    = 0;
	private static $rules    = null;

	public static function init(): void {
		add_filter( 'script_loader_tag', array( __CLASS__, 'tag' ), self::PRIORITY, 3 );
		add_filter( 'template_include', array( __CLASS__, 'wrap' ), PHP_INT_MAX - 20 );
	}

	/* =====================================================================
	 * Rules
	 * =================================================================== */

	/**
	 * What is held back on this site: handles => category, scripts
	 * (pattern => category), iframes (pattern => [category, label]).
	 */
	public static function rules(): array {
		if ( null !== self::$rules ) {
			return self::$rules;
		}
		$s       = CKC_Settings::get();
		$handles = array();
		$scripts = array();
		$inline  = array();
		$frames  = array();
		foreach ( self::TRACKERS as $p => $cat ) {
			if ( 'advanced' === $s['gcm'] && in_array( $p, self::GOOGLE, true ) ) {
				continue;
			}
			$scripts[ $p ] = $cat;
			$inline[ $p ]  = $cat;
		}
		if ( $s['embeds'] ) {
			foreach ( self::EMBEDS as $p => $label ) {
				$frames[ $p ] = array( 'marketing', $label );
			}
		}
		foreach ( CKC_List::services() as $svc ) {
			foreach ( $svc['handles'] as $h ) {
				$handles[ $h ] = $svc['category'];
			}
			foreach ( $svc['patterns'] as $p ) {
				$scripts[ $p ] = $svc['category'];
				if ( $svc['iframes'] ) {
					$frames[ $p ] = array( $svc['category'], '' !== $svc['name'] ? $svc['name'] : $svc['id'] );
				} else {
					// Inline code is matched only against script services: an
					// embed pattern (youtube.com/embed) also appears in the
					// inline code of click-to-load buttons, which must run.
					$inline[ $p ] = $svc['category'];
				}
			}
		}
		/**
		 * Filters what Cookie Choices holds back.
		 *
		 * @param array $rules handles => cat, scripts / inline => [pattern => cat], frames => [pattern => [cat, label]].
		 */
		$base  = array(
			'handles' => $handles,
			'scripts' => $scripts,
			'inline'  => $inline,
			'frames'  => $frames,
		);
		$rules = apply_filters( 'ckc_block_rules', $base );
		$out   = array();
		foreach ( $base as $k => $v ) {
			$out[ $k ] = is_array( $rules ) && isset( $rules[ $k ] ) && is_array( $rules[ $k ] ) ? $rules[ $k ] : $v;
		}
		self::$rules = $out;
		return self::$rules;
	}

	public static function reset(): void {
		self::$rules = null;
	}

	/** The category of a URL among patterns, '' when none matches. */
	public static function match( string $url, array $patterns ): string {
		$u = strtolower( html_entity_decode( $url, ENT_QUOTES ) );
		foreach ( $patterns as $p => $cat ) {
			if ( '' !== $p && false !== strpos( $u, strtolower( (string) $p ) ) ) {
				return is_array( $cat ) ? (string) $cat[0] : (string) $cat;
			}
		}
		return '';
	}

	/* =====================================================================
	 * Script handles
	 * =================================================================== */

	public static function tag( $tag, $handle, $src ) {
		try {
			if ( ! is_string( $tag ) || ! CKC_Front::active() ) {
				return $tag;
			}
			$r   = self::rules();
			$cat = isset( $r['handles'][ $handle ] ) ? (string) $r['handles'][ $handle ] : '';
			if ( '' === $cat && is_string( $src ) ) {
				$cat = self::match( $src, $r['scripts'] );
			}
			return '' === $cat ? $tag : self::retag_tp( self::inert_scripts( $tag, $cat, true ), $cat );
		} catch ( \Throwable $e ) {
			return $tag;
		}
	}

	/**
	 * 1.0.2: a handle that Cookie Choices knows follows its own category,
	 * also when Theme Patcher's consent gate (priority 100) has already
	 * printed it inert with its own categories (data-tp-consent). Handles
	 * that Cookie Choices does not know never reach here and stay as Theme
	 * Patcher left them.
	 */
	public static function retag_tp( string $html, string $cat ): string {
		if ( false === stripos( $html, 'data-tp-consent' ) ) {
			return $html;
		}
		$out = preg_replace_callback(
			'#<script\b([^>]*)>#i',
			static function ( $m ) use ( $cat ) {
				$attrs = $m[1];
				if ( ! preg_match( '#\sdata-tp-consent\s*=#i', $attrs ) || ! preg_match( '#\sdata-tp-src\s*=#i', $attrs ) || preg_match( '#\sdata-ckc\s*=#i', $attrs ) ) {
					return $m[0];
				}
				$attrs = preg_replace( '#\sdata-tp-consent\s*=\s*(["\'])[^"\']*\1#i', '', $attrs );
				$attrs = preg_replace( '#\sdata-tp-src(\s*=)#i', ' data-ckc-src$1', (string) $attrs );
				$attrs = preg_replace( '#\stype\s*=\s*(["\']?)[^"\'\s>]*\1#i', '', (string) $attrs );
				return '<script type="text/plain" data-ckc="' . esc_attr( $cat ) . '"' . $attrs . '>';
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}

	/**
	 * Turns every <script> opening tag in $html inert for $cat. With $all
	 * false only scripts that load a pattern URL (src or inline) are held.
	 */
	public static function inert_scripts( string $html, string $cat, bool $all, array $patterns = array(), array $inline = array() ): string {
		$out = preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			static function ( $m ) use ( $cat, $all, $patterns, $inline ) {
				$attrs = $m[1];
				if ( preg_match( '#\btype\s*=\s*["\']?([^"\'\s>]+)#i', $attrs, $t ) ) {
					$type = strtolower( $t[1] );
					if ( ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
						return $m[0]; // JSON, templates, already inert.
					}
				}
				if ( preg_match( '#\b(id|data-ckc)\s*=\s*["\']?ckc-#i', $attrs ) ) {
					return $m[0];
				}
				$src = '';
				if ( preg_match( '#\bsrc\s*=\s*(["\'])(.*?)\1#is', $attrs, $s ) ) {
					$src = $s[2];
				}
				$c = $cat;
				if ( ! $all ) {
					$c = '' !== $src ? self::match( $src, $patterns ) : '';
					if ( '' === $c && '' === $src && '' !== trim( $m[2] ) ) {
						$c = self::match( $m[2], $inline );
					}
					if ( '' === $c ) {
						return $m[0];
					}
				}
				$attrs = preg_replace( '#\s+type\s*=\s*(["\']?)[^"\'\s>]*\1#i', '', $attrs );
				$attrs = preg_replace( '#\s+src\s*=\s*(["\'])(.*?)\1#is', '', (string) $attrs );
				$open  = '<script type="text/plain" data-ckc="' . esc_attr( $c ) . '"';
				if ( '' !== $src ) {
					$open .= ' data-ckc-src="' . esc_attr( html_entity_decode( $src, ENT_QUOTES ) ) . '"';
				}
				return $open . $attrs . '>' . $m[2] . '</script>';
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}

	/* =====================================================================
	 * Iframes
	 * =================================================================== */

	/** Iframes of the embed patterns become click-to-load placeholders. */
	public static function frames( string $html, array $frames ): string {
		if ( ! $frames || false === stripos( $html, '<iframe' ) ) {
			return $html;
		}
		$t   = CKC_Front::texts();
		$out = preg_replace_callback(
			'#<iframe\b([^>]*)>(.*?)</iframe>#is',
			static function ( $m ) use ( $frames, $t ) {
				$attrs = $m[1];
				if ( ! preg_match( '#\bsrc\s*=\s*(["\'])(.*?)\1#is', $attrs, $s ) ) {
					return $m[0];
				}
				$src   = html_entity_decode( $s[2], ENT_QUOTES );
				$label = '';
				$cat   = '';
				foreach ( $frames as $p => $info ) {
					if ( false !== stripos( $src, (string) $p ) ) {
						$cat   = (string) $info[0];
						$label = (string) $info[1];
						break;
					}
				}
				if ( '' === $cat ) {
					return $m[0];
				}
				$host  = wp_parse_url( $src, PHP_URL_HOST );
				$host  = is_string( $host ) ? preg_replace( '/^www\./', '', $host ) : $label;
				$w     = self::px( $attrs, 'width' );
				$h     = self::px( $attrs, 'height' );
				$style = '';
				if ( $w > 0 && $h > 0 ) {
					$style = ' style="aspect-ratio:' . $w . '/' . $h . ';max-width:' . $w . 'px"';
				} elseif ( $h > 0 ) {
					// 1.0.1: width="100%" (Spotify, SoundCloud) keeps the full
					// width and the iframe's own height.
					$style = ' style="aspect-ratio:auto;height:' . $h . 'px"';
				}
				$attrs = preg_replace( '#\s+src\s*=\s*(["\'])(.*?)\1#is', '', $attrs );
				/* The visitor's text, printed in the page's language. */
				$note = sprintf( $t['embed'], $label, $host );
				return '<div class="ckc-embed" data-ckc="' . esc_attr( $cat ) . '"' . $style . '>'
					. '<iframe data-ckc-src="' . esc_attr( $src ) . '"' . $attrs . '>' . $m[2] . '</iframe>'
					. '<div class="ckc-ph"><p>' . esc_html( $note ) . '</p>'
					. '<button type="button" class="ckc-ph-load">' . esc_html( $t['load_one'] ) . '</button> '
					. '<button type="button" class="ckc-ph-set" data-ckc-open>' . esc_html( $t['settings'] ) . '</button></div></div>';
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}

	/**
	 * A width or height attribute in pixels, 0 when it is missing or not in
	 * pixels (width="100%" is not 100 px).
	 */
	private static function px( string $attrs, string $name ): int {
		if ( ! preg_match( '#\\b' . $name . '\\s*=\\s*(["\']?)\\s*(\\d+(?:\\.\\d+)?)\\s*(px)?\\s*(%)?#i', $attrs, $m ) || ! empty( $m[4] ) ) {
			return 0;
		}
		$v = (int) $m[2];
		return $v > 0 && $v <= 10000 ? $v : 0;
	}

	/* =====================================================================
	 * Whole page
	 * =================================================================== */

	public static function wrap( $template ) {
		try {
			if ( ! is_string( $template ) || '' === $template || ( ! CKC_Front::active() && ! CKC_Front::embeds_only() ) ) {
				return $template;
			}
			if ( function_exists( 'wp_finalize_template_enhancement_output_buffer' ) && apply_filters( 'wp_should_output_buffer_template_for_enhancement', true ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core filter.
				// Before Fast Pages (PHP_INT_MAX), so the cached page has it.
				add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'page' ), 50 );
				return $template;
			}
			self::$template = $template;
			return CKC_PATH . 'includes/template.php';
		} catch ( \Throwable $e ) {
			return $template;
		}
	}

	/** The theme's template, for includes/template.php. */
	public static function template(): string {
		return self::$template;
	}

	public static function begin(): void {
		ob_start();
		self::$level = ob_get_level();
	}

	public static function end(): void {
		// Close only our own buffer, and only when it is the top one (§14.7).
		if ( self::$level <= 0 || ob_get_level() !== self::$level ) {
			return;
		}
		$html = (string) ob_get_clean();
		echo self::page( $html ); // phpcs:ignore WordPress.Security.EscapeOutput -- the page's own HTML.
	}

	/** The whole page (pure string in, string out). */
	public static function page( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '</head>' ) ) {
			return $html;
		}
		try {
			return self::html( $html, CKC_Front::active() );
		} catch ( \Throwable $e ) {
			return $html;
		}
	}

	/**
	 * Holds back what the rules name. $scripts false = only the embed
	 * placeholders («embeds for everyone» in test mode).
	 */
	public static function html( string $html, bool $scripts = true ): string {
		$r = self::rules();
		if ( $scripts && $r['scripts'] && false !== stripos( $html, '<script' ) ) {
			$html = self::inert_scripts( $html, '', false, $r['scripts'], $r['inline'] );
		}
		return self::frames( $html, $r['frames'] );
	}
}
