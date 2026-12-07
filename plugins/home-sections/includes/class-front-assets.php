<?php
/**
 * HMS_Front_Assets — the CSS and JS of one page (by default the site's
 * front page) kept out of its content (1.5.0).
 *
 * Why: a page that keeps <style> / <script> inline (in Custom HTML
 * blocks) can only be saved by a user with unfiltered_html. Every other
 * save (an editor, the REST API, a remote tool such as Site Bridge, which
 * never has unfiltered_html) runs kses, strips the tags and leaves their
 * text on the page. With the code here, the content is plain block HTML
 * that any save keeps.
 *
 * Option hms_front_assets (autoload off, read only on the target page):
 *  - mode     'off' | 'test' (only users with CAP see it) | 'live'
 *  - page     target page ID; 0 = the site's front page
 *  - css, js  the code, printed in <head> (CSS, after the theme's) and
 *             in the footer (JS), each as one inline tag
 *  - hashes   md5 of each inline block copied by the import. While the
 *             page still holds them, those exact blocks are left out of
 *             its output, so the code never runs twice (test mode shows
 *             the final page to managers only, visitors see the old one)
 *  - updated, user  when and by whom the code last changed
 *
 * Security (Bible §11 «Ωμό markup θέλει unfiltered_html»): css and js
 * change only in the settings page, by a user with unfiltered_html
 * (typed, or copied by the import from the page's own content, which only
 * such a user could save). The option has the hms_ prefix, so Site
 * Bridge's option_set refuses it; no ability or REST route writes code.
 * The abilities read the status and switch the mode only.
 *
 * The import leaves out a script that builds an iframe / script from a
 * data- attribute: once the page is editable by anyone, such a script
 * would load whatever URL an editor writes (javascript: included). Use
 * the plugin's click-to-load player instead (data-hs-embed, assets/
 * video.js, hosts in an allowlist).
 */

defined( 'ABSPATH' ) || exit;

final class HMS_Front_Assets {

	const OPT     = 'hms_front_assets';
	const CAP     = 'manage_woocommerce';
	const MAX_LEN = 300000;
	const MODES   = array( 'off', 'test', 'live' );

	/** @var array|null Per-request cache. */
	private static $cache = null;

	public static function init(): void {
		if ( Home_Sections::killed() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 999 );
		add_filter( 'the_content', array( __CLASS__, 'content' ), 99 );
	}

	/* =====================================================================
	 * Option
	 * =================================================================== */

	public static function defaults(): array {
		return array(
			'mode'    => 'off',
			'page'    => 0,
			'css'     => '',
			'js'      => '',
			'hashes'  => array(),
			'updated' => 0,
			'user'    => 0,
		);
	}

	public static function get(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$raw = get_option( self::OPT, array() );
		$raw = is_array( $raw ) ? $raw : array();
		$s   = self::defaults();

		$s['mode'] = isset( $raw['mode'] ) && in_array( $raw['mode'], self::MODES, true ) ? $raw['mode'] : 'off';
		$s['page'] = isset( $raw['page'] ) ? max( 0, (int) $raw['page'] ) : 0;
		foreach ( array( 'css', 'js' ) as $k ) {
			$s[ $k ] = isset( $raw[ $k ] ) && is_string( $raw[ $k ] ) ? $raw[ $k ] : '';
		}
		if ( isset( $raw['hashes'] ) && is_array( $raw['hashes'] ) ) {
			foreach ( $raw['hashes'] as $h ) {
				if ( is_string( $h ) && preg_match( '/^[a-f0-9]{32}$/', $h ) ) {
					$s['hashes'][] = $h;
				}
			}
		}
		$s['updated'] = isset( $raw['updated'] ) ? (int) $raw['updated'] : 0;
		$s['user']    = isset( $raw['user'] ) ? (int) $raw['user'] : 0;

		self::$cache = $s;
		return $s;
	}

	public static function save( array $s ): void {
		$clean = self::defaults();
		foreach ( $clean as $k => $v ) {
			if ( array_key_exists( $k, $s ) ) {
				$clean[ $k ] = $s[ $k ];
			}
		}
		update_option( self::OPT, $clean, false );
		self::$cache = null;
	}

	/**
	 * The code as it may be stored, or null when it is refused: too long,
	 * or it would close its own tag (a </style> in CSS, a </script> in JS).
	 */
	public static function clean_code( string $code, string $type ): ?string {
		$code = str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), $code );
		$code = trim( $code );
		if ( strlen( $code ) > self::MAX_LEN ) {
			return null;
		}
		$tag = 'css' === $type ? '</style' : '</script';
		if ( false !== stripos( $code, $tag ) ) {
			return null;
		}
		return $code;
	}

	/** ID of the page the code belongs to (0 when the front page shows posts). */
	public static function target_id(): int {
		$s = self::get();
		if ( $s['page'] > 0 ) {
			return $s['page'];
		}
		return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	}

	/* =====================================================================
	 * Front end
	 * =================================================================== */

	/** True when this request shows the target page to someone who gets the code. */
	public static function applies(): bool {
		$s = self::get();
		if ( 'off' === $s['mode'] || ( '' === $s['css'] && '' === $s['js'] ) ) {
			return false;
		}
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( 'test' === $s['mode'] && ! current_user_can( self::CAP ) ) {
			return false;
		}
		if ( $s['page'] > 0 ) {
			return is_page( $s['page'] );
		}
		return is_front_page();
	}

	public static function enqueue(): void {
		if ( ! self::applies() ) {
			return;
		}
		$s   = self::get();
		$ver = substr( md5( $s['css'] . "\n" . $s['js'] ), 0, 10 );
		if ( '' !== $s['css'] ) {
			wp_register_style( 'hms-front', false, array(), $ver );
			wp_enqueue_style( 'hms-front' );
			wp_add_inline_style( 'hms-front', $s['css'] );
		}
		if ( '' !== $s['js'] ) {
			wp_register_script( 'hms-front', false, array(), $ver, true );
			wp_enqueue_script( 'hms-front' );
			wp_add_inline_script( 'hms-front', $s['js'] );
		}
		HMS_Video::enqueue_script();
	}

	/**
	 * the_content (99, after blocks and shortcodes): on the target page,
	 * leaves out the inline blocks the import copied (so they never run
	 * twice), and loads the click-to-load player where data-hs-embed is
	 * used.
	 *
	 * @param mixed $content Post content.
	 * @return mixed
	 */
	public static function content( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		if ( false !== strpos( $content, 'data-hs-embed' ) ) {
			HMS_Video::enqueue_script();
		}
		$s = self::get();
		if ( ! $s['hashes'] || ( false === stripos( $content, '<style' ) && false === stripos( $content, '<script' ) ) ) {
			return $content;
		}
		$target = self::target_id();
		if ( ! $target || (int) get_the_ID() !== $target || ! self::applies() ) {
			return $content;
		}
		$hashes = array_flip( $s['hashes'] );
		$out    = preg_replace_callback(
			'#<(style|script)\b[^>]*>(.*?)</\1\s*>#is',
			static function ( array $m ) use ( $hashes ): string {
				return isset( $hashes[ md5( trim( $m[2] ) ) ] ) ? '' : $m[0];
			},
			$content
		);
		return is_string( $out ) ? $out : $content;
	}

	/* =====================================================================
	 * Import from the page
	 * =================================================================== */

	/**
	 * The inline <style> / <script> blocks of an HTML text.
	 *
	 * @return array<int,array{type:string,code:string,hash:string,skip:string}>
	 *         skip: '' (importable) | 'external' | 'type' | 'media' | 'risky' | 'empty'
	 */
	public static function blocks( string $html ): array {
		$out = array();
		if ( ! preg_match_all( '#<(style|script)\b([^>]*)>(.*?)</\1\s*>#is', $html, $all, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $all as $m ) {
			$type  = 'style' === strtolower( $m[1] ) ? 'css' : 'js';
			$attrs = (string) $m[2];
			$code  = trim( (string) $m[3] );
			$skip  = '';
			if ( '' === $code ) {
				$skip = 'empty';
			} elseif ( 'js' === $type ) {
				if ( preg_match( '/\ssrc\s*=/i', $attrs ) ) {
					$skip = 'external';
				} elseif ( preg_match( '/\stype\s*=\s*["\']?\s*([^"\'\s>]+)/i', $attrs, $t ) && ! in_array( strtolower( $t[1] ), array( 'text/javascript', 'application/javascript' ), true ) ) {
					$skip = 'type'; // JSON-LD, modules, templates stay in the page.
				} elseif ( self::risky( $code ) ) {
					$skip = 'risky';
				}
			} elseif ( preg_match( '/\smedia\s*=\s*["\']?\s*([^"\'>]+)/i', $attrs, $md ) && 'all' !== strtolower( trim( $md[1] ) ) ) {
				$skip = 'media';
			}
			$out[] = array(
				'type' => $type,
				'code' => $code,
				'hash' => md5( $code ),
				'skip' => $skip,
			);
		}
		return $out;
	}

	/**
	 * True for a script that builds an element which loads a URL (iframe,
	 * script, object, embed) and reads a data- attribute: once the page is
	 * editable without unfiltered_html, the attribute would decide what
	 * loads.
	 */
	public static function risky( string $js ): bool {
		return (bool) preg_match( '/createElement\s*\(\s*[\'"](?:iframe|script|object|embed|frame)[\'"]/i', $js )
			&& (bool) preg_match( '/getAttribute\s*\(\s*[\'"]data-|\.dataset\b/i', $js );
	}

	/** Number of inline event handlers (onclick=…) in an HTML text. */
	public static function handlers( string $html ): int {
		return (int) preg_match_all( '#<[a-z][^>]*?\son[a-z]+\s*=#i', $html );
	}

	/**
	 * Copies the importable blocks of the target page into the option
	 * (replacing the stored code) and turns test mode on when it was off.
	 * The page itself is not changed. Callers check unfiltered_html.
	 *
	 * @return array|WP_Error Report: css, js (blocks copied), skipped
	 *                        (reason => count), handlers, page.
	 */
	public static function import() {
		$id   = self::target_id();
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'hms_no_page', 'No target page.' );
		}
		$css     = array();
		$js      = array();
		$hashes  = array();
		$skipped = array();
		foreach ( self::blocks( (string) $post->post_content ) as $b ) {
			if ( '' !== $b['skip'] ) {
				$skipped[ $b['skip'] ] = ( $skipped[ $b['skip'] ] ?? 0 ) + 1;
				continue;
			}
			if ( null === self::clean_code( $b['code'], $b['type'] ) ) {
				$skipped['invalid'] = ( $skipped['invalid'] ?? 0 ) + 1;
				continue;
			}
			if ( 'css' === $b['type'] ) {
				$css[] = $b['code'];
			} else {
				$js[] = $b['code'];
			}
			$hashes[] = $b['hash'];
		}
		if ( ! $css && ! $js ) {
			return new WP_Error( 'hms_nothing', 'The page holds no inline CSS or JS that can be moved.' );
		}
		$css_all = self::clean_code( implode( "\n\n", $css ), 'css' );
		$js_all  = self::clean_code( implode( "\n;\n", $js ), 'js' );
		if ( null === $css_all || null === $js_all ) {
			return new WP_Error( 'hms_too_long', 'The code is too long.' );
		}
		$s            = self::get();
		$s['css']     = $css_all;
		$s['js']      = $js_all;
		$s['hashes']  = array_values( array_unique( $hashes ) );
		$s['mode']    = 'off' === $s['mode'] ? 'test' : $s['mode'];
		$s['updated'] = time();
		$s['user']    = get_current_user_id();
		self::save( $s );
		return array(
			'css'      => count( $css ),
			'js'       => count( $js ),
			'skipped'  => $skipped,
			'handlers' => self::handlers( (string) $post->post_content ),
			'page'     => $id,
		);
	}

	/* =====================================================================
	 * Status (settings page, ability)
	 * =================================================================== */

	public static function status(): array {
		$s      = self::get();
		$id     = self::target_id();
		$post   = $id ? get_post( $id ) : null;
		$left   = 0;
		$hand   = 0;
		$inline = 0;
		if ( $post instanceof WP_Post ) {
			$hashes = array_flip( $s['hashes'] );
			foreach ( self::blocks( (string) $post->post_content ) as $b ) {
				++$inline;
				if ( isset( $hashes[ $b['hash'] ] ) ) {
					++$left;
				}
			}
			$hand = self::handlers( (string) $post->post_content );
		}
		return array(
			'mode'            => $s['mode'],
			'page_id'         => $id,
			'page_url'        => $post instanceof WP_Post ? (string) get_permalink( $post ) : '',
			'css_bytes'       => strlen( $s['css'] ),
			'js_bytes'        => strlen( $s['js'] ),
			'imported_blocks' => count( $s['hashes'] ),
			'inline_blocks'   => $inline,
			'imported_left'   => $left,
			'inline_handlers' => $hand,
			'updated'         => $s['updated'] ? wp_date( 'c', $s['updated'] ) : '',
			'disabled'        => Home_Sections::killed(),
		);
	}

	/** Sets the mode only (settings page and ability), purging the page cache. */
	public static function set_mode( string $mode ): bool {
		if ( ! in_array( $mode, self::MODES, true ) ) {
			return false;
		}
		$s         = self::get();
		$s['mode'] = $mode;
		self::save( $s );
		Noxpress_Core::purge_page_cache();
		return true;
	}
}
