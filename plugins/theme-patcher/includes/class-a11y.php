<?php
/**
 * TP_A11y — accessibility repairs for what a classic theme and its
 * plugins print (1.10.0). Three repairs, each with its own switch:
 *
 *  - labels    An aria-label that does not contain the visible text of
 *              its link or button (WCAG 2.5.3 "Label in Name"). On the
 *              server, WooCommerce's category tiles lose the label it
 *              adds («Visit product category …»), so their name is the
 *              visible title. In the browser, any other link or button
 *              with visible text whose aria-label does not contain that
 *              text loses the aria-label.
 *  - qty       The quantity − / + of the theme (Astra prints them as
 *              <a href="javascript:void(0)">) become buttons for
 *              assistive technology and the keyboard: no href, role
 *              "button", tabindex 0, a name in the site's language (the
 *              theme's screen-reader text beside them is hidden, so it is
 *              not read twice), Enter and Space press them. The
 *              element, its classes and its click handler stay, so the
 *              look and the behaviour do not change.
 *  - contrast  Text inside the chosen areas (CSS selectors) that is below
 *              the WCAG AA contrast (4.5:1, 3:1 for large text) gets an
 *              inline colour with the same hue moved towards white (dark
 *              background) or black (light background) until it passes;
 *              a parent with opacity below 1 is set to 1 first. White or
 *              black text on its own coloured background (a button)
 *              keeps its colour and the background moves instead.
 *
 * Client side on purpose: it reads the colours the browser computes
 * (theme, Customizer, plugins), and it works the same on pages served
 * from a page cache (Fast Pages). It runs once after load and again
 * when the theme redraws the quantity buttons.
 *
 * Rules (Bible §14): off by default; follows the master switch and test
 * mode of tp_settings; TP_DISABLE stops it (not even initialised); only
 * front-end page requests; never writes to the database; every callback
 * is wrapped in try/catch, and the script stops quietly on any error.
 */

defined( 'ABSPATH' ) || exit;

final class TP_A11y {

	/** Gate result for this request (null = not decided yet). */
	private static $gate = null;

	/** Set after any Throwable: no further work this request. */
	private static $failed = false;

	public static function init(): void {
		add_action( 'wp', array( __CLASS__, 'boot' ), 30 );
		add_action( 'wp_footer', array( __CLASS__, 'script' ), 998 );
	}

	/** True when the repairs apply to this request and visitor. */
	public static function on(): bool {
		if ( self::$failed ) {
			return false;
		}
		if ( null !== self::$gate ) {
			return self::$gate;
		}
		if ( defined( 'TP_DISABLE' ) && TP_DISABLE ) {
			return false;
		}
		$s  = TP_Settings::get();
		$a  = $s['a11y'];
		$on = ! empty( $s['enabled'] )
			&& ! empty( $a['on'] )
			&& ( $a['labels'] || $a['qty'] || ( $a['contrast'] && $a['scope'] ) )
			&& ( empty( $s['test_mode'] ) || current_user_can( 'manage_woocommerce' ) )
			&& ! wp_doing_ajax()
			&& TP_Prices::request_ok();
		if ( did_action( 'wp' ) ) {
			self::$gate = $on;
		}
		return $on;
	}

	/** Server side: WooCommerce's category tile link without its aria-label. */
	public static function boot(): void {
		try {
			if ( ! self::on() || ! TP_Settings::a11y()['labels'] ) {
				return;
			}
			$hook = 'woocommerce_before_subcategory';
			$fn   = 'woocommerce_template_loop_category_link_open';
			if ( function_exists( $fn ) && 10 === has_action( $hook, $fn ) ) {
				remove_action( $hook, $fn, 10 );
				add_action( $hook, array( __CLASS__, 'category_link_open' ), 10 );
			}
		} catch ( \Throwable $e ) {
			self::$failed = true;
		}
	}

	/**
	 * Same link as WooCommerce prints, without the aria-label: the tile's
	 * visible title (and image alt) name it.
	 *
	 * @param mixed $category The category term.
	 */
	public static function category_link_open( $category ): void {
		try {
			$link = is_object( $category ) ? get_term_link( $category, 'product_cat' ) : '';
			if ( ! is_string( $link ) || '' === $link ) {
				woocommerce_template_loop_category_link_open( $category );
				return;
			}
			echo '<a href="' . esc_url( $link ) . '">';
		} catch ( \Throwable $e ) {
			self::$failed = true;
			woocommerce_template_loop_category_link_open( $category );
		}
	}

	/** Footer: the script with its settings, on pages where the repairs apply. */
	public static function script(): void {
		try {
			if ( ! self::on() ) {
				return;
			}
			$a   = TP_Settings::a11y();
			// Visitor text in the site's language (cached pages are shared, Bible §14.17).
			$el  = 0 === strpos( strtolower( (string) get_locale() ), 'el' );
			$cfg = array(
				'labels'   => (bool) $a['labels'],
				'qty'      => (bool) $a['qty'],
				'contrast' => (bool) $a['contrast'],
				'scope'    => array_values( $a['scope'] ),
				'minus'    => $el ? 'Μείωση ποσότητας' : 'Decrease quantity',
				'plus'     => $el ? 'Αύξηση ποσότητας' : 'Increase quantity',
			);
			$json = wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE );
			if ( ! is_string( $json ) ) {
				return;
			}
			echo "<script id=\"tp-a11y-js\">\nvar tpA11y=" . $json . ";\n" . self::js() . "\n</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with HEX flags and a static script.
		} catch ( \Throwable $e ) {
			self::$failed = true;
		}
	}

	/** The repairs (ES5, no dependencies). */
	public static function js(): string {
		return <<<'JS'
(function () {
	var c = window.tpA11y, d = document, junk;
	if ( ! c || ! d.querySelectorAll ) {
		return;
	}
	try {
		junk = new RegExp( '[^\\p{L}\\p{N}]+', 'gu' );
	} catch ( e ) {
		junk = /[\s.,;:!?()\[\]{}"'«»…·\-–—\/\\|*+=<>#@&%$€^~`_]+/g;
	}
	function norm( s ) {
		return String( s || '' ).toLowerCase().replace( junk, ' ' ).replace( /^\s+|\s+$/g, '' );
	}

	/*
	 * Label in Name: an aria-label that hides the visible text. With real
	 * words visible (3+ letters) the aria-label goes; with only a number
	 * or a sign (a cart count) the visible text is put in front of it.
	 */
	function labels() {
		var list = d.querySelectorAll( 'a[aria-label], button[aria-label]' );
		for ( var i = 0; i < list.length; i++ ) {
			var el = list[ i ], raw = ( el.innerText || el.textContent || '' ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' ), vis = norm( raw ), label = el.getAttribute( 'aria-label' );
			if ( ! vis || -1 !== norm( label ).indexOf( vis ) ) {
				continue;
			}
			if ( vis.replace( /[\s0-9]/g, '' ).length >= 3 ) {
				el.removeAttribute( 'aria-label' );
			} else {
				el.setAttribute( 'aria-label', raw + ' ' + label );
			}
		}
	}

	/*
	 * 1.11.0: the title of a cookie banner (CookieYes h5) comes after the
	 * page's own headings and skips levels (heading order): it is given
	 * level 2, a new section of the page, as screen readers then read it.
	 */
	function heads() {
		var list = d.querySelectorAll( '#cookie-law-info-bar h3, #cookie-law-info-bar h4, #cookie-law-info-bar h5, #cookie-law-info-bar h6, .cky-consent-container h3, .cky-consent-container h4, .cky-consent-container h5, .cky-consent-container h6' );
		for ( var i = 0; i < list.length; i++ ) {
			if ( ! list[ i ].hasAttribute( 'aria-level' ) ) {
				list[ i ].setAttribute( 'aria-level', '2' );
			}
		}
	}

	/* Quantity − / +: keyboard buttons with a name. */
	function press( ev ) {
		var k = ev.key || ev.keyCode;
		if ( 'Enter' === k || ' ' === k || 'Spacebar' === k || 13 === k || 32 === k ) {
			ev.preventDefault();
			this.click();
		}
	}
	function qty() {
		var list = d.querySelectorAll( '.quantity a.minus, .quantity a.plus' );
		for ( var i = 0; i < list.length; i++ ) {
			var el = list[ i ];
			if ( el.getAttribute( 'data-tp-a11y' ) ) {
				continue;
			}
			// The name in the site's language; the theme's own screen-reader
			// text next to it (often untranslated) is hidden, so it is read once.
			var sr = el.previousElementSibling, name = /(^|\s)minus(\s|$)/.test( el.className ) ? c.minus : c.plus;
			if ( sr && /(^|\s)screen-reader-text(\s|$)/.test( sr.className ) ) {
				sr.setAttribute( 'aria-hidden', 'true' );
			}
			el.removeAttribute( 'href' );
			el.setAttribute( 'role', 'button' );
			el.setAttribute( 'tabindex', '0' );
			el.setAttribute( 'aria-label', name );
			el.setAttribute( 'data-tp-a11y', '1' );
			el.addEventListener( 'keydown', press );
		}
	}

	/* Contrast (WCAG 2 relative luminance). */
	function rgba( s ) {
		var m = String( s ).match( /rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,\/]+([\d.]+%?))?/ );
		if ( ! m ) {
			return null;
		}
		var a = undefined === m[4] ? 1 : ( /%$/.test( m[4] ) ? parseFloat( m[4] ) / 100 : parseFloat( m[4] ) );
		return [ +m[1], +m[2], +m[3], a ];
	}
	function lum( p ) {
		var v = [];
		for ( var i = 0; i < 3; i++ ) {
			var x = p[ i ] / 255;
			v[ i ] = x <= 0.03928 ? x / 12.92 : Math.pow( ( x + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
	}
	function ratio( a, b ) {
		var x = lum( a ), y = lum( b );
		return ( Math.max( x, y ) + 0.05 ) / ( Math.min( x, y ) + 0.05 );
	}
	function mix( a, b, t ) {
		return [ a[0] + ( b[0] - a[0] ) * t, a[1] + ( b[1] - a[1] ) * t, a[2] + ( b[2] - a[2] ) * t, 1 ];
	}
	function css( p ) {
		return 'rgb(' + Math.round( p[0] ) + ',' + Math.round( p[1] ) + ',' + Math.round( p[2] ) + ')';
	}
	/* The solid colour behind an element and the element that paints it. */
	function behind( el ) {
		for ( var n = el; n && 1 === n.nodeType; n = n.parentElement ) {
			var s = getComputedStyle( n );
			if ( s.backgroundImage && 'none' !== s.backgroundImage ) {
				return null; // A picture or gradient: cannot judge.
			}
			var b = rgba( s.backgroundColor );
			if ( b && b[3] >= 0.99 ) {
				return { c: b, el: n };
			}
		}
		return { c: [ 255, 255, 255, 1 ], el: null };
	}
	function ownText( el ) {
		for ( var n = el.firstChild; n; n = n.nextSibling ) {
			if ( 3 === n.nodeType && /\S/.test( n.nodeValue ) ) {
				return true;
			}
		}
		return false;
	}
	function needed( s ) {
		var size = parseFloat( s.fontSize ) || 16, bold = parseInt( s.fontWeight, 10 ) >= 700;
		return ( size >= 24 || ( bold && size >= 18.66 ) ) ? 3 : 4.5;
	}
	function fix( el, root ) {
		var s = getComputedStyle( el ), need = needed( s ), fg = rgba( s.color ), bg = behind( el );
		if ( ! fg || ! bg || fg[3] < 0.1 ) {
			return;
		}
		// Opacity of the element and its parents up to the area: set to 1.
		for ( var n = el; n && n !== root.parentElement; n = n.parentElement ) {
			if ( parseFloat( getComputedStyle( n ).opacity ) < 1 ) {
				n.style.setProperty( 'opacity', '1', 'important' );
			}
		}
		fg = mix( bg.c, fg, fg[3] );
		if ( ratio( fg, bg.c ) >= need ) {
			return;
		}
		var t, l = lum( fg );
		// White or black text on its own coloured background (a button):
		// the background moves, so the text keeps its colour.
		if ( bg.el === el && ( l > 0.8 || l < 0.02 ) ) {
			var away = l > 0.5 ? [ 0, 0, 0, 1 ] : [ 255, 255, 255, 1 ], q = bg.c;
			for ( t = 0.05; t <= 1.0001 && ratio( fg, q ) < need; t += 0.05 ) {
				q = mix( bg.c, away, t );
			}
			if ( ratio( fg, q ) >= need ) {
				el.style.setProperty( 'background-color', css( q ), 'important' );
				return;
			}
		}
		var to = lum( bg.c ) < 0.18 ? [ 255, 255, 255, 1 ] : [ 0, 0, 0, 1 ], p = fg;
		for ( t = 0.05; t <= 1.0001 && ratio( p, bg.c ) < need; t += 0.05 ) {
			p = mix( fg, to, t );
		}
		if ( ratio( p, bg.c ) >= need ) {
			el.style.setProperty( 'color', css( p ), 'important' );
		}
	}
	function contrast() {
		for ( var i = 0; i < c.scope.length; i++ ) {
			var roots;
			try {
				roots = d.querySelectorAll( c.scope[ i ] );
			} catch ( e ) {
				continue;
			}
			for ( var r = 0; r < roots.length; r++ ) {
				var all = [ roots[ r ] ].concat( Array.prototype.slice.call( roots[ r ].querySelectorAll( '*' ) ) );
				for ( var j = 0; j < all.length && j < 800; j++ ) {
					if ( ownText( all[ j ] ) ) {
						try {
							fix( all[ j ], roots[ r ] );
						} catch ( e ) {}
					}
				}
			}
		}
	}

	function run() {
		try {
			if ( c.labels ) {
				labels();
				heads();
			}
			if ( c.qty ) {
				qty();
			}
			if ( c.contrast && c.scope.length ) {
				( window.requestIdleCallback || function ( f ) { return setTimeout( f, 1 ); } )( contrast );
			}
		} catch ( e ) {}
	}
	if ( 'complete' === d.readyState ) {
		run();
	} else {
		window.addEventListener( 'load', run );
	}
	// The theme redraws the quantity buttons (mini cart, AJAX fragments).
	if ( c.qty && window.MutationObserver ) {
		var timer = 0;
		new MutationObserver( function () {
			clearTimeout( timer );
			timer = setTimeout( function () {
				try {
					qty();
				} catch ( e ) {}
			}, 150 );
		} ).observe( d.documentElement, { childList: true, subtree: true } );
	}
}());
JS;
	}
}
