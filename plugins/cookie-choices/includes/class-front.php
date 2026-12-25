<?php
/**
 * CKC_Front — what the visitor sees, and the signals to other code.
 *
 *  head()     wp_head priority 1, before any other script: Google Consent
 *             Mode v2 defaults («denied», wait_for_update 500, security
 *             storage granted), the stored choice read from ckc_consent into
 *             window.ckcConsent (and a Consent Mode «update» right away),
 *             window.wp_consent_type = 'optin', window.fpgConsent for Fast
 *             Pages, and the banner CSS.
 *  code()     wp_head priority 2: the code an administrator pasted per
 *             category, inert until that category is allowed.
 *  footer()   wp_footer: the banner (three buttons of the same size, colour
 *             and weight), the settings dialog with every category, its
 *             cookies and services, the floating icon, the config and the
 *             script (assets/front.js, inline).
 *  [ckc_settings label="…"]  a «Cookie settings» link that opens the dialog.
 *  [ckc_cookie_list]         the cookie table of the policy page.
 *
 * The HTML is the same for every visitor: the browser decides whether the
 * banner shows and what is released (Bible §24), so a page cache is fine.
 * Visitor texts follow the page language (el* locale = Greek, otherwise
 * English, Visitor Language /en/ included), not the admin's rs_lang.
 *
 * Bible §14: test mode = only manage_options users; CKC_DISABLE in
 * wp-config.php stops everything; never on admin, AJAX, REST, feeds,
 * embeds, cron, CLI or XML-RPC; every callback in try/catch.
 */

defined( 'ABSPATH' ) || exit;

final class CKC_Front {

	/** Consent lifetime, for accept and reject alike: 183 days (6 months). */
	const AGE = 15811200;

	/** «Load only this» without the banner (embeds for everyone in test mode). */
	const EMBEDS_JS = '(function(d){d.addEventListener("click",function(e){var t=e.target&&e.target.closest?e.target.closest(".ckc-ph-load"):null;if(!t){return;}var b=t.closest(".ckc-embed"),f=b&&b.firstElementChild;if(!f||"IFRAME"!==f.tagName||!f.hasAttribute("data-ckc-src")||!t.parentNode||t.parentNode.parentNode!==b){return;}e.preventDefault();var s=f.getAttribute("data-ckc-src").replace("://www.youtube.com/embed","://www.youtube-nocookie.com/embed").replace("://youtube.com/embed","://www.youtube-nocookie.com/embed");if(/youtube-nocookie\\.com\\/embed|player\\.vimeo\\.com/.test(s)){s+=(s.indexOf("?")<0?"?":"&")+"autoplay=1";}f.removeAttribute("data-ckc-src");f.src=s;b.className+=" ckc-on";});}(document));';

	private static $active = null;
	private static $failed = false;

	public static function init(): void {
		if ( defined( 'CKC_DISABLE' ) && CKC_DISABLE ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'code' ), 2 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 50 );
		add_shortcode( 'ckc_settings', array( __CLASS__, 'sc_settings' ) );
		add_shortcode( 'ckc_cookie_list', array( __CLASS__, 'sc_list' ) );
		add_filter( 'wp_get_consent_type', array( __CLASS__, 'consent_type' ), 20 );
	}

	/* =====================================================================
	 * When
	 * =================================================================== */

	/** A front-end page request (never admin, AJAX, REST, feeds …). */
	public static function page_request(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		if ( function_exists( 'is_feed' ) && ( is_feed() || is_embed() || is_robots() || is_trackback() ) ) {
			return false;
		}
		return ! self::$failed;
	}

	/** True when the banner and the blocking apply to this request. */
	public static function active(): bool {
		if ( null !== self::$active ) {
			return self::$active;
		}
		if ( ! did_action( 'init' ) || ( defined( 'CKC_DISABLE' ) && CKC_DISABLE ) ) {
			return false;
		}
		$on = false;
		try {
			if ( self::page_request() ) {
				$mode = CKC_Settings::get()['mode'];
				$on   = 'live' === $mode || ( 'test' === $mode && current_user_can( Cookie_Choices::CAP ) );
			}
			/**
			 * Filters whether Cookie Choices runs on this request.
			 *
			 * @param bool $on
			 */
			$on = (bool) apply_filters( 'ckc_active', $on );
		} catch ( \Throwable $e ) {
			$on = false;
		}
		self::$active = $on;
		return $on;
	}

	/**
	 * «Embeds for everyone» in test mode: the video and map placeholders for
	 * every visitor, without the banner (before the switch from another one).
	 */
	public static function embeds_only(): bool {
		if ( self::active() || ! did_action( 'init' ) || ( defined( 'CKC_DISABLE' ) && CKC_DISABLE ) ) {
			return false;
		}
		$s = CKC_Settings::get();
		return 'test' === $s['mode'] && $s['embeds'] && $s['embeds_all'] && self::page_request();
	}

	/** Forgets the per-request decision (tests, previews). */
	public static function reset(): void {
		self::$active = null;
	}

	/** WP Consent API: our banner asks before anything (opt-in). */
	public static function consent_type( $type ) {
		return self::active() ? 'optin' : $type;
	}

	/* =====================================================================
	 * Texts
	 * =================================================================== */

	/** 'el' | 'en' for the page (not the admin's rs_lang). */
	public static function lang(): string {
		// The site locale of this page (Visitor Language switches it on /en/),
		// never the logged-in user's admin language.
		$locale = get_locale();
		return 0 === strpos( strtolower( (string) $locale ), 'el' ) ? 'el' : 'en';
	}

	/** Every visitor text of one language, with the administrator's banner texts. */
	public static function texts( string $lang = '' ): array {
		$lang = '' !== $lang ? $lang : self::lang();
		$el   = array(
			'title'      => 'Cookies σε αυτό το site',
			'text'       => 'Χρησιμοποιούμε απαραίτητα cookies για να λειτουργεί το site (καλάθι, σύνδεση, αυτή η επιλογή). Με τη συγκατάθεσή σου χρησιμοποιούμε και cookies προτιμήσεων, στατιστικών και marketing, και φορτώνουμε περιεχόμενο τρίτων, όπως βίντεο. Μπορείς να αλλάξεις γνώμη όποτε θέλεις από τις «Ρυθμίσεις cookies».',
			'all'        => 'Αποδοχή όλων',
			'none'       => 'Απόρριψη όλων',
			'set'        => 'Ρυθμίσεις',
			'save'       => 'Αποθήκευση επιλογών',
			'close'      => 'Κλείσιμο',
			'policy'     => 'Πολιτική cookies',
			'dialog'     => 'Ρυθμίσεις cookies',
			'settings'   => 'Ρυθμίσεις cookies',
			'always'     => 'Πάντα ενεργά',
			'cookies'    => 'Cookies και αποθήκευση (%d)',
			'services'   => 'Υπηρεσίες',
			'privacy'    => 'Πολιτική απορρήτου',
			'country'    => 'Εκτός ΕΕ: %s',
			'name'       => 'Όνομα',
			'provider'   => 'Πάροχος',
			'purpose'    => 'Σκοπός',
			'duration'   => 'Διάρκεια',
			'recipients' => 'Αποδέκτες',
			'category'   => 'Κατηγορία',
			'id'         => 'Κωδικός της συγκατάθεσής σου:',
			'id_none'    => 'καμία επιλογή ακόμα',
			'embed'      => '%1$s: φορτώνει από το %2$s, που μπορεί να βάλει cookies.',
			'load_one'   => 'Φόρτωση μόνο αυτού',
			'saved'      => 'Η επιλογή σου αποθηκεύτηκε.',
			'info'       => 'Χωρίς πρόσβαση στη συσκευή σου',
			'empty'      => 'Κανένα cookie σε αυτή την κατηγορία.',
			'cat'        => array(
				'necessary'   => array( 'Απαραίτητα', 'Χωρίς αυτά δεν λειτουργεί το site: καλάθι, ταμείο, σύνδεση, ασφάλεια και η αποθήκευση αυτής της επιλογής. Είναι πάντα ενεργά.' ),
				'preferences' => array( 'Προτιμήσεις', 'Θυμούνται επιλογές σου και ενεργοποιούν λειτουργίες όπως η συνομιλία υποστήριξης.' ),
				'statistics'  => array( 'Στατιστικά', 'Μετρούν πώς χρησιμοποιείται το site, ώστε να το βελτιώνουμε.' ),
				'marketing'   => array( 'Marketing', 'Περιεχόμενο και εργαλεία τρίτων (βίντεο, μουσική, newsletter, διαφημίσεις) που μπορεί να σε αναγνωρίζουν και σε άλλα sites.' ),
			),
		);
		$en   = array(
			'title'      => 'Cookies on this site',
			'text'       => 'We use necessary cookies to run the site (cart, login, this choice). With your consent we also use preference, statistics and marketing cookies, and load third-party content such as videos. You can change your mind at any time from «Cookie settings».',
			'all'        => 'Accept all',
			'none'       => 'Reject all',
			'set'        => 'Settings',
			'save'       => 'Save choices',
			'close'      => 'Close',
			'policy'     => 'Cookie policy',
			'dialog'     => 'Cookie settings',
			'settings'   => 'Cookie settings',
			'always'     => 'Always on',
			'cookies'    => 'Cookies and storage (%d)',
			'services'   => 'Services',
			'privacy'    => 'Privacy policy',
			'country'    => 'Outside the EU: %s',
			'name'       => 'Name',
			'provider'   => 'Provider',
			'purpose'    => 'Purpose',
			'duration'   => 'Duration',
			'recipients' => 'Recipients',
			'category'   => 'Category',
			'id'         => 'Your consent code:',
			'id_none'    => 'no choice yet',
			'embed'      => '%1$s: loads from %2$s, which may set cookies.',
			'load_one'   => 'Load only this',
			'saved'      => 'Your choice was saved.',
			'info'       => 'Without access to your device',
			'empty'      => 'No cookie in this category.',
			'cat'        => array(
				'necessary'   => array( 'Necessary', 'The site does not work without them: cart, checkout, login, security and storing this choice. Always on.' ),
				'preferences' => array( 'Preferences', 'Remember your choices and turn on features such as the support chat.' ),
				'statistics'  => array( 'Statistics', 'Count how the site is used, so we can improve it.' ),
				'marketing'   => array( 'Marketing', 'Third-party content and tools (videos, music, newsletter, ads) that may recognise you on other sites too.' ),
			),
		);
		$t = 'el' === $lang ? $el : $en;
		$s = CKC_Settings::get();
		if ( '' !== $s[ 'title_' . $lang ] ) {
			$t['title'] = $s[ 'title_' . $lang ];
		}
		if ( '' !== $s[ 'text_' . $lang ] ) {
			$t['text'] = $s[ 'text_' . $lang ];
		}
		/**
		 * Filters the visitor texts of Cookie Choices.
		 *
		 * @param array  $t
		 * @param string $lang 'el' | 'en'
		 */
		$f = (array) apply_filters( 'ckc_texts', $t, $lang );
		return array_merge( $t, $f );
	}

	/** Short hash of what the banner says (stored with each consent). */
	public static function text_hash( array $t ): string {
		return substr( hash( 'sha256', $t['title'] . "\n" . $t['text'] . "\n" . $t['all'] . '|' . $t['none'] . '|' . $t['set'] ), 0, 16 );
	}

	/** A field of a cookie or service row in the page language. */
	private static function f( array $row, string $key, string $lang ): string {
		$v = isset( $row[ $key . '_' . $lang ] ) ? (string) $row[ $key . '_' . $lang ] : '';
		if ( '' === $v ) {
			$other = 'el' === $lang ? 'en' : 'el';
			$v     = isset( $row[ $key . '_' . $other ] ) ? (string) $row[ $key . '_' . $other ] : '';
		}
		return $v;
	}

	/* =====================================================================
	 * Output
	 * =================================================================== */

	/** assets/front.* without comments and indentation. */
	public static function asset( string $file ): string {
		static $cache = array();
		if ( isset( $cache[ $file ] ) ) {
			return $cache[ $file ];
		}
		$raw = (string) file_get_contents( CKC_PATH . 'assets/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- own file.
		$raw = (string) preg_replace( '#/\*.*?\*/#s', '', $raw );
		$raw = (string) preg_replace( '#^\s+#m', '', $raw );
		$raw = str_replace( array( "\r", "\n" ), array( '', "\n" ), trim( $raw ) );
		return $cache[ $file ] = $raw;
	}

	public static function head(): void {
		if ( ! self::active() ) {
			if ( self::embeds_only() ) {
				// No banner and no dialog here: only «Load only this».
				echo '<style id="ckc-css">' . self::asset( 'front.css' ) . ".ckc-ph-set{display:none!important}</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- own static CSS.
			}
			return;
		}
		try {
			$s   = CKC_Settings::get();
			$cfg = wp_json_encode(
				array(
					'v'   => $s['policy'],
					'gcm' => $s['gcm'],
					'age' => self::AGE,
				)
			);
			$js  = '(function(w,d){var c=' . $cfg . ',m=d.cookie.match(/(?:^|;\s*)ckc_consent=([^;]+)/),s=null,p;'
				. 'w.dataLayer=w.dataLayer||[];w.gtag=w.gtag||function(){w.dataLayer.push(arguments);};'
				. 'if(m){p=decodeURIComponent(m[1]).split(".");if(4===p.length&&String(c.v)===p[0]&&/^[0-9a-f]{16}$/.test(p[3])&&(+p[2])<=Date.now()/1e3+86400&&(Date.now()/1e3-(+p[2]))<c.age){s={preferences:p[1].indexOf("p")>=0,statistics:p[1].indexOf("s")>=0,marketing:p[1].indexOf("m")>=0,id:p[3]};}}'
				. 'w.ckcConsent=s;w.wp_consent_type="optin";w.fpgConsent=function(k){return !!(w.ckcConsent&&w.ckcConsent[k]);};'
				. 'if("off"!==c.gcm){w.gtag("consent","default",{ad_storage:"denied",ad_user_data:"denied",ad_personalization:"denied",analytics_storage:"denied",functionality_storage:"denied",personalization_storage:"denied",security_storage:"granted",wait_for_update:500});w.gtag("set","ads_data_redaction",true);'
				. 'if(s){w.gtag("consent","update",{ad_storage:s.marketing?"granted":"denied",ad_user_data:s.marketing?"granted":"denied",ad_personalization:s.marketing?"granted":"denied",analytics_storage:s.statistics?"granted":"denied",functionality_storage:s.preferences?"granted":"denied",personalization_storage:s.preferences?"granted":"denied"});}}'
				. '}(window,document));';
			echo '<script id="ckc-head">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- static script, JSON from validated settings.
			echo '<style id="ckc-css">' . self::asset( 'front.css' ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- own static CSS.
		} catch ( \Throwable $e ) {
			self::$failed = true;
		}
	}

	/** The administrator's code per category, printed inert. */
	public static function code(): void {
		if ( ! self::active() ) {
			return;
		}
		try {
			foreach ( CKC_Settings::get()['code'] as $cat => $html ) {
				if ( '' !== $html ) {
					// Every <script> of it waits for its category; iframes become placeholders.
					$out = CKC_Block::inert_scripts( $html, $cat, true );
					$out = CKC_Block::frames( $out, array( '//' => array( $cat, CKC_Front::texts()['cat'][ $cat ][0] ) ) );
					echo $out . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- saved only by users with unfiltered_html, printed inert.
				}
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public static function footer(): void {
		if ( ! self::active() ) {
			if ( self::embeds_only() ) {
				echo '<script id="ckc-embeds">' . self::EMBEDS_JS . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- static script.
			}
			return;
		}
		try {
			echo self::markup(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in markup().
		} catch ( \Throwable $e ) {
			self::$failed = true;
		}
	}

	/** Banner, dialog, icon, config and script. */
	public static function markup(): string {
		$s    = CKC_Settings::get();
		$lang = self::lang();
		$t    = self::texts( $lang );
		$url  = CKC_Settings::policy_url();
		$text = $t['text'];
		if ( '' !== $url ) {
			$text .= ' <a href="' . esc_url( $url ) . '">' . esc_html( $t['policy'] ) . '</a>';
		}
		$btns = static function ( bool $dialog ) use ( $t ): string {
			$b  = '<div class="ckc-btns">';
			$b .= '<button type="button" class="ckc-btn" data-ckc-act="all">' . esc_html( $t['all'] ) . '</button>';
			$b .= '<button type="button" class="ckc-btn" data-ckc-act="none">' . esc_html( $t['none'] ) . '</button>';
			$b .= $dialog
				? '<button type="button" class="ckc-btn" data-ckc-act="save">' . esc_html( $t['save'] ) . '</button>'
				: '<button type="button" class="ckc-btn" data-ckc-act="set">' . esc_html( $t['set'] ) . '</button>';
			return $b . '</div>';
		};

		$h  = '<div class="ckc-root" data-ckc-root>';
		$h .= '<div id="ckc-banner" class="ckc-banner" role="dialog" aria-modal="false" aria-labelledby="ckc-t" aria-describedby="ckc-d" lang="' . esc_attr( $lang ) . '" hidden>';
		$h .= '<p id="ckc-t" class="ckc-title">' . esc_html( $t['title'] ) . '</p>';
		$h .= '<div id="ckc-d" class="ckc-text">' . wp_kses( $text, array( 'a' => array( 'href' => true ) ), array( 'http', 'https' ) ) . '</div>';
		$h .= $btns( false ) . '</div>';

		$h .= '<div id="ckc-dialog" class="ckc-dialog" role="dialog" aria-modal="false" aria-labelledby="ckc-dt" lang="' . esc_attr( $lang ) . '" hidden>';
		$h .= '<button type="button" class="ckc-x" data-ckc-act="close" aria-label="' . esc_attr( $t['close'] ) . '">&times;</button>';
		$h .= '<p id="ckc-dt" class="ckc-title">' . esc_html( $t['dialog'] ) . '</p>';
		$h .= '<p class="ckc-small">' . wp_kses( $text, array( 'a' => array( 'href' => true ) ), array( 'http', 'https' ) ) . '</p>';
		$by  = CKC_List::by_category();
		$svc = CKC_List::services();
		foreach ( CKC_List::CATEGORIES as $cat ) {
			$h .= '<div class="ckc-cat">';
			if ( 'necessary' === $cat ) {
				$h .= '<label>' . esc_html( $t['cat'][ $cat ][0] ) . ' <span class="ckc-small">' . esc_html( $t['always'] ) . '</span></label>';
			} else {
				$h .= '<label for="ckc-c-' . esc_attr( $cat ) . '">' . esc_html( $t['cat'][ $cat ][0] ) . '<input type="checkbox" role="switch" id="ckc-c-' . esc_attr( $cat ) . '" data-ckc-cat="' . esc_attr( $cat ) . '" /></label>';
			}
			$h .= '<p class="ckc-small">' . esc_html( $t['cat'][ $cat ][1] ) . '</p>';
			$mine = array_values(
				array_filter(
					$svc,
					static function ( $x ) use ( $cat ) {
						return $x['category'] === $cat;
					}
				)
			);
			if ( $mine ) {
				$h .= '<p class="ckc-small ckc-svc-h"><strong>' . esc_html( $t['services'] ) . ':</strong></p>';
				$parts = array();
				foreach ( $mine as $x ) {
					$p = esc_html( '' !== $x['name'] ? $x['name'] : $x['id'] );
					if ( '' !== $x['privacy_url'] ) {
						$p .= ' (<a href="' . esc_url( $x['privacy_url'] ) . '" rel="noopener nofollow" target="_blank">' . esc_html( $t['privacy'] ) . '</a>)';
					}
					if ( '' !== $x['third_country'] ) {
						$p .= ' · ' . esc_html( sprintf( $t['country'], $x['third_country'] ) );
					}
					$note = self::f( $x, 'note', $lang );
					if ( '' !== $note ) {
						$p .= ' · ' . esc_html( $note );
					}
					$parts[] = $p;
				}
				// 1.0.2: one service per line (a note ending in «.» read «.;»).
				$h .= '<ul class="ckc-small ckc-svcs"><li>' . implode( '</li><li>', $parts ) . '</li></ul>';
			}
			if ( $by[ $cat ] ) {
				$h .= '<details><summary>' . esc_html( sprintf( $t['cookies'], count( $by[ $cat ] ) ) ) . '</summary>' . self::table( $by[ $cat ], $t, $lang, false ) . '</details>';
			}
			$h .= '</div>';
		}
		$info = CKC_List::info();
		if ( $info ) {
			$h .= '<div class="ckc-cat"><p class="ckc-small ckc-svc-h"><strong>' . esc_html( $t['info'] ) . ':</strong></p>';
			$parts = array();
			foreach ( $info as $x ) {
				$note    = self::f( $x, 'note', $lang );
				$parts[] = esc_html( $x['name'] . ( '' !== $note ? ': ' . $note : '' ) );
			}
			$h .= '<ul class="ckc-small ckc-svcs"><li>' . implode( '</li><li>', $parts ) . '</li></ul></div>';
		}
		$h .= '<p class="ckc-small">' . esc_html( $t['id'] ) . ' <code id="ckc-cid">' . esc_html( $t['id_none'] ) . '</code></p>';
		$h .= $btns( true ) . '</div>';
		$h .= '<p id="ckc-live" class="ckc-sr" aria-live="polite"></p>';

		if ( $s['icon'] ) {
			$h .= '<button type="button" id="ckc-icon" class="ckc-icon' . ( 'right' === $s['icon_side'] ? ' ckc-icon-r' : '' ) . '" data-ckc-open aria-label="' . esc_attr( $t['settings'] ) . '" title="' . esc_attr( $t['settings'] ) . '" hidden>'
				. '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5zm-4 9a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm3 5a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm5-1a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zM9 6a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3z"/></svg></button>';
		}

		// What to forget on revocation: name, e(xact)|p(refix), c(ookie)|l(ocal)|s(ession).
		$del = array();
		foreach ( $by as $cat => $list ) {
			if ( 'necessary' === $cat ) {
				continue;
			}
			foreach ( $list as $c ) {
				$del[ $cat ][] = array( $c['name'], 'prefix' === $c['match'] ? 'p' : 'e', 'cookie' === $c['storage'] ? 'c' : ( 'localStorage' === $c['storage'] ? 'l' : 's' ) );
			}
		}
		$cfg = array(
			'v'     => $s['policy'],
			'age'   => self::AGE,
			'gcm'   => $s['gcm'],
			'lang'  => $lang,
			'hash'  => self::text_hash( $t ),
			'rest'  => $s['log'] ? esc_url_raw( rest_url( CKC_Log::ROUTE_NS . CKC_Log::ROUTE ) ) : '',
			'del'   => (object) $del,
			'none'  => $t['id_none'],
			'saved' => $t['saved'],
		);
		// The config goes into the script itself: a <script type="application/json">
		// found by id could be shadowed by an element with that id in the content.
		$json = (string) wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$h   .= '<script id="ckc-js">' . str_replace( '__CKC_CFG__', $json, self::asset( 'front.js' ) ) . '</script>';
		return $h . "</div>\n";
	}

	/** A cookie table (dialog and [ckc_cookie_list]). */
	public static function table( array $rows, array $t, string $lang, bool $with_cat ): string {
		$h = '<table class="ckc-table"><thead><tr><th scope="col">' . esc_html( $t['name'] ) . '</th><th scope="col">' . esc_html( $t['provider'] ) . '</th>';
		if ( $with_cat ) {
			$h .= '<th scope="col">' . esc_html( $t['category'] ) . '</th>';
		}
		$h .= '<th scope="col">' . esc_html( $t['purpose'] ) . '</th><th scope="col">' . esc_html( $t['duration'] ) . '</th><th scope="col">' . esc_html( $t['recipients'] ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $c ) {
			$name = $c['name'] . ( 'prefix' === $c['match'] ? '*' : '' );
			$h   .= '<tr><td><code>' . esc_html( $name ) . '</code></td><td>' . esc_html( $c['provider'] ) . '</td>';
			if ( $with_cat ) {
				$h .= '<td>' . esc_html( $t['cat'][ $c['category'] ][0] ) . '</td>';
			}
			$h .= '<td>' . esc_html( self::f( $c, 'purpose', $lang ) ) . '</td><td>' . esc_html( self::f( $c, 'duration', $lang ) ) . '</td><td>' . esc_html( self::f( $c, 'recipients', $lang ) ) . '</td></tr>';
		}
		return $h . '</tbody></table>';
	}

	/* =====================================================================
	 * Shortcodes
	 * =================================================================== */

	public static function sc_settings( $atts ): string {
		try {
			if ( ! self::active() ) {
				return '';
			}
			$atts  = shortcode_atts( array( 'label' => '' ), is_array( $atts ) ? $atts : array(), 'ckc_settings' );
			$label = '' !== $atts['label'] ? sanitize_text_field( (string) $atts['label'] ) : self::texts()['settings'];
			return '<button type="button" class="ckc-link" data-ckc-open>' . esc_html( $label ) . '</button>';
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	public static function sc_list( $atts ): string {
		try {
			$lang = self::lang();
			$t    = self::texts( $lang );
			$h    = '';
			foreach ( CKC_List::by_category() as $cat => $rows ) {
				$h .= '<h3>' . esc_html( $t['cat'][ $cat ][0] ) . '</h3><p>' . esc_html( $t['cat'][ $cat ][1] ) . '</p>';
				$h .= $rows ? self::table( $rows, $t, $lang, false ) : '<p>' . esc_html( $t['empty'] ) . '</p>';
			}
			$svc = CKC_List::services();
			if ( $svc ) {
				$h .= '<h3>' . esc_html( $t['services'] ) . '</h3><ul>';
				foreach ( $svc as $x ) {
					$h .= '<li>' . esc_html( ( '' !== $x['name'] ? $x['name'] : $x['id'] ) . ' (' . $t['cat'][ $x['category'] ][0] . ')' );
					if ( '' !== $x['privacy_url'] ) {
						$h .= ' · <a href="' . esc_url( $x['privacy_url'] ) . '" rel="noopener nofollow">' . esc_html( $t['privacy'] ) . '</a>';
					}
					if ( '' !== $x['third_country'] ) {
						$h .= ' · ' . esc_html( sprintf( $t['country'], $x['third_country'] ) );
					}
					$h .= '</li>';
				}
				$h .= '</ul>';
			}
			$info = CKC_List::info();
			if ( $info ) {
				$h .= '<h3>' . esc_html( $t['info'] ) . '</h3><ul>';
				foreach ( $info as $x ) {
					$note = self::f( $x, 'note', $lang );
					$h   .= '<li>' . esc_html( $x['name'] . ( '' !== $note ? ': ' . $note : '' ) ) . '</li>';
				}
				$h .= '</ul>';
			}
			return '<div class="ckc-list">' . $h . '</div>';
		} catch ( \Throwable $e ) {
			return '';
		}
	}
}
