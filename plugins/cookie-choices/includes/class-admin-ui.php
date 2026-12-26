<?php
/**
 * CKC_Admin_UI — menu, page, forms (Bible §3–§8, §11).
 *
 * Submenu «Cookie Choices» of the shared "Noxpress" menu (admin_menu
 * priority 500), slug ckc-settings, capability manage_options. Tabs:
 *  - status    which banner visitors see, the switch from CookieYes, health,
 *              «ask everyone again»
 *  - settings  mode, texts, policy page, icon, Consent Mode, embeds, code
 *              per category (unfiltered_html only), log limits
 *  - list      services and cookies, import (JSON / CSV / CookieYes), export
 *  - check     the page check in this browser (assets/admin-check.js)
 *  - log       counts, search by consent code, CSV export
 *
 * Every state change: POST on admin_init (slug + nonce + capability, PRG,
 * message in the transient ckc_aui_msg_{uid}). Any change that visitors
 * see purges the page cache (Noxpress_Core::purge_page_cache()).
 */

defined( 'ABSPATH' ) || exit;

final class CKC_Admin_UI {

	const SLUG_MENU   = 'noxpress';
	const SLUG        = 'ckc-settings';
	const NONCE       = 'ckc_admin';
	const NONCE_FIELD = 'ckc_nonce';
	const PRIORITY    = 500;

	const TABS = array( 'status', 'settings', 'list', 'check', 'log' );

	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), self::PRIORITY );
		add_action( 'admin_init', array( __CLASS__, 'route' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'health_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CKC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function admin_menu(): void {
		// The shared top-level "Noxpress" is created by Noxpress Core
		// (priority 5, Bible §16): a submenu only here.
		add_submenu_page(
			self::SLUG_MENU,
			__( 'Cookie Choices', 'cookie-choices' ),
			__( 'Cookie Choices', 'cookie-choices' ),
			Cookie_Choices::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Ρυθμίσεις', 'cookie-choices' ) . '</a>'
		);
		return $links;
	}

	private static function current_page(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
	}

	private static function tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$t = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'status';
		return in_array( $t, self::TABS, true ) ? $t : 'status';
	}

	private static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function assets(): void {
		if ( self::SLUG !== self::current_page() ) {
			return;
		}
		wp_enqueue_style( 'ckc-admin', CKC_URL . 'assets/admin.css', array(), CKC_VERSION );
		if ( 'check' === self::tab() ) {
			wp_enqueue_script( 'ckc-check', CKC_URL . 'assets/admin-check.js', array(), CKC_VERSION, true );
		}
	}

	/** A notice on the Noxpress pages and the dashboard when no banner is shown. */
	public static function health_notice(): void {
		try {
			if ( ! current_user_can( Cookie_Choices::CAP ) || self::SLUG === self::current_page() ) {
				return;
			}
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ( 'dashboard' !== $screen->id && false === strpos( (string) $screen->id, 'noxpress' ) ) ) {
				return;
			}
			if ( 'none' === Cookie_Choices::banner_state() && Cookie_Choices::needs_banner() ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Cookie Choices: κανένα banner cookies δεν φαίνεται στους επισκέπτες, αλλά η λίστα έχει cookies που θέλουν συγκατάθεση.', 'cookie-choices' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Άνοιγμα', 'cookie-choices' ) . '</a></p></div>';
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/* =====================================================================
	 * Page
	 * =================================================================== */

	/** A field of a list row in the admin's language, else the other one. */
	private static function pick( array $row, string $key ): string {
		$first  = 'en' === CKC_Lang::lang() ? 'en' : 'el';
		$second = 'en' === $first ? 'el' : 'en';
		$v      = isset( $row[ $key . '_' . $first ] ) ? (string) $row[ $key . '_' . $first ] : '';
		return '' !== $v ? $v : ( isset( $row[ $key . '_' . $second ] ) ? (string) $row[ $key . '_' . $second ] : '' );
	}

	private static function badge( string $text, string $kind ): string {
		return '<span class="ckc-badge ckc-badge--' . esc_attr( $kind ) . '">' . esc_html( $text ) . '</span>';
	}

	private static function when( int $t ): string {
		return $t > 0 ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $t ) : '—';
	}

	private static function form_head( string $action ): void {
		wp_nonce_field( self::NONCE, self::NONCE_FIELD );
		echo '<input type="hidden" name="ckc_action" value="' . esc_attr( $action ) . '" />';
		echo '<input type="hidden" name="ckc_tab" value="' . esc_attr( self::tab() ) . '" />';
	}

	private static function button_form( string $action, string $label, string $class = 'button' ): void {
		echo '<form method="post" class="ckc-inline-form">';
		self::form_head( $action );
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function cat_label( string $cat ): string {
		$l = array(
			'necessary'   => __( 'Απαραίτητα', 'cookie-choices' ),
			'preferences' => __( 'Προτιμήσεις', 'cookie-choices' ),
			'statistics'  => __( 'Στατιστικά', 'cookie-choices' ),
			'marketing'   => __( 'Marketing', 'cookie-choices' ),
		);
		return $l[ $cat ] ?? $cat;
	}

	public static function render(): void {
		if ( ! current_user_can( Cookie_Choices::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'cookie-choices' ) );
		}
		$tab  = self::tab();
		$tabs = array(
			'status'   => __( 'Κατάσταση', 'cookie-choices' ),
			'settings' => __( 'Ρυθμίσεις', 'cookie-choices' ),
			'list'     => __( 'Λίστα cookies', 'cookie-choices' ),
			'check'    => __( 'Έλεγχος σελίδων', 'cookie-choices' ),
			'log'      => __( 'Αρχείο συγκατάθεσης', 'cookie-choices' ),
		);
		?>
		<div class="wrap ckc-wrap">
			<h1><?php esc_html_e( 'Cookie Choices', 'cookie-choices' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Banner συγκατάθεσης για cookies με τρία ίσα κουμπιά. Ό,τι στέλνει δεδομένα σε τρίτους περιμένει την επιλογή του επισκέπτη, και η επιλογή γίνεται στον browser, ώστε η page cache να μένει σωστή.', 'cookie-choices' ); ?></p>
			<nav class="nav-tab-wrapper ckc-tabs">
				<?php foreach ( $tabs as $k => $label ) : ?>
					<a class="nav-tab<?php echo $k === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( array( 'tab' => $k ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			self::print_notices( self::take_msgs() );
			switch ( $tab ) {
				case 'settings':
					self::render_settings();
					break;
				case 'list':
					self::render_list();
					break;
				case 'check':
					self::render_check();
					break;
				case 'log':
					self::render_log();
					break;
				default:
					self::render_status();
			}
			self::footer();
			?>
		</div>
		<?php
	}

	/* ----- Status ----- */

	private static function render_status(): void {
		$s     = CKC_Settings::get();
		$state = Cookie_Choices::banner_state();
		$other = Cookie_Choices::other_cmp();
		$modes = array(
			'off'  => self::badge( __( 'Κλειστό', 'cookie-choices' ), 'muted' ),
			'test' => self::badge( __( 'Test', 'cookie-choices' ), 'warn' ),
			'live' => self::badge( __( 'Live', 'cookie-choices' ), 'ok' ),
		);
		$rules = CKC_Block::rules();
		?>
		<h2 class="ckc-h2"><?php esc_html_e( 'Κατάσταση', 'cookie-choices' ); ?></h2>
		<div class="ckc-zone">
			<p class="ckc-state">
				<?php
				echo $modes[ $s['mode'] ] . ' '; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge().
				if ( 'off' === $s['mode'] ) {
					esc_html_e( 'Το Cookie Choices δεν δείχνει banner και δεν μπλοκάρει τίποτα.', 'cookie-choices' );
				} elseif ( 'test' === $s['mode'] ) {
					esc_html_e( 'Το banner και το μπλοκάρισμα φαίνονται μόνο σε διαχειριστές. Άνοιξε το site σε αυτόν τον browser για να τα δεις· οι επισκέπτες βλέπουν το site όπως πριν.', 'cookie-choices' );
				} else {
					esc_html_e( 'Όλοι οι επισκέπτες βλέπουν το banner, και ό,τι στέλνει δεδομένα σε τρίτους περιμένει την επιλογή τους.', 'cookie-choices' );
				}
				?>
			</p>
			<ul class="ckc-facts">
				<li>
					<?php
					if ( 'ours' === $state ) {
						$label = 'Cookie Choices';
					} elseif ( 'other' === $state ) {
						$label = $other;
					} else {
						$label = __( 'κανένα', 'cookie-choices' );
					}
					/* translators: %s: plugin name or «none» */
					echo esc_html( sprintf( __( 'Banner που βλέπουν οι επισκέπτες: %s', 'cookie-choices' ), $label ) );
					if ( 'none' === $state && Cookie_Choices::needs_banner() ) {
						echo ' ' . self::badge( __( 'Χρειάζεται banner', 'cookie-choices' ), 'danger' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge().
					}
					?>
				</li>
				<li>
					<?php
					/* translators: %d: version number */
					echo esc_html( sprintf( __( 'Έκδοση πολιτικής: %d', 'cookie-choices' ), $s['policy'] ) );
					?>
				</li>
				<li>
					<?php
					/* translators: 1: services, 2: cookies */
					echo esc_html( sprintf( __( 'Λίστα: %1$d υπηρεσίες, %2$d cookies και κλειδιά αποθήκευσης', 'cookie-choices' ), count( CKC_List::services() ), count( CKC_List::cookies() ) ) );
					?>
				</li>
				<li>
					<?php
					/* translators: 1: script patterns, 2: script handles, 3: iframe patterns */
					echo esc_html( sprintf( __( 'Μπλοκάρονται μέχρι τη συγκατάθεση: %1$d μοτίβα scripts, %2$d handles, %3$d μοτίβα iframes', 'cookie-choices' ), count( $rules['scripts'] ), count( $rules['handles'] ), count( $rules['frames'] ) ) );
					?>
				</li>
				<?php if ( '' === CKC_Settings::policy_url() ) : ?>
					<li><?php echo self::badge( __( 'Πολιτική', 'cookie-choices' ), 'warn' ) . ' ' . esc_html__( 'Δεν έχει οριστεί σελίδα πολιτικής: το banner δεν δείχνει σύνδεσμο. Όρισέ την στις Ρυθμίσεις ή στις Ρυθμίσεις → Απόρρητο του WordPress.', 'cookie-choices' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge(). ?></li>
				<?php endif; ?>
			</ul>
		</div>

		<?php if ( Cookie_Choices::cookieyes_active() ) : ?>
			<h2 class="ckc-h2"><?php esc_html_e( 'Αλλαγή από το CookieYes', 'cookie-choices' ); ?></h2>
			<div class="ckc-zone">
				<p><?php esc_html_e( 'Όσο το CookieYes είναι ενεργό, το Cookie Choices μένει σε Test. Δοκίμασε πρώτα το banner ως διαχειριστής (και «Έλεγχος σελίδων»). Η αλλαγή γίνεται σε ένα βήμα: ενεργοποιεί το Cookie Choices για όλους, απενεργοποιεί το CookieYes και καθαρίζει την page cache, ώστε να μη μείνει ούτε στιγμή χωρίς banner ή με δύο.', 'cookie-choices' ); ?></p>
				<p><?php esc_html_e( 'Οι επισκέπτες θα ερωτηθούν ξανά μία φορά, γιατί οι επιλογές τους στο CookieYes δεν είναι στο δικό μας αρχείο.', 'cookie-choices' ); ?></p>
				<?php if ( current_user_can( 'activate_plugins' ) ) : ?>
					<form method="post">
						<?php self::form_head( 'switch' ); ?>
						<label class="ckc-check"><input type="checkbox" name="ckc_confirm" value="1" required /> <?php esc_html_e( 'Δοκίμασα το banner και θέλω να αντικαταστήσει το CookieYes τώρα.', 'cookie-choices' ); ?></label>
						<p class="ckc-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αλλαγή τώρα', 'cookie-choices' ); ?></button></p>
					</form>
				<?php else : ?>
					<p class="ckc-muted"><?php esc_html_e( 'Η αλλαγή θέλει δικαίωμα ενεργοποίησης plugins.', 'cookie-choices' ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<h2 class="ckc-h2"><?php esc_html_e( 'Νέα ερώτηση σε όλους', 'cookie-choices' ); ?></h2>
		<div class="ckc-zone">
			<p><?php esc_html_e( 'Ανεβάζει την έκδοση της πολιτικής: κάθε επισκέπτης βλέπει ξανά το banner. Γίνεται μόνο του όταν μια εισαγωγή προσθέτει cookie ή υπηρεσία που θέλει συγκατάθεση.', 'cookie-choices' ); ?></p>
			<?php self::button_form( 'bump', __( 'Ζήτα ξανά συγκατάθεση', 'cookie-choices' ) ); ?>
		</div>
		<?php
	}

	/* ----- Settings ----- */

	private static function radio( string $name, string $value, string $current, string $label ): void {
		printf(
			'<label class="ckc-check"><input type="radio" name="%1$s" value="%2$s"%3$s /> %4$s</label>',
			esc_attr( $name ),
			esc_attr( $value ),
			checked( $value, $current, false ),
			esc_html( $label )
		);
	}

	private static function checkbox( string $name, bool $on, string $label ): void {
		printf(
			'<label class="ckc-check"><input type="checkbox" name="%1$s" value="1"%2$s /> %3$s</label>',
			esc_attr( $name ),
			checked( $on, true, false ),
			esc_html( $label )
		);
	}

	private static function number( string $key, string $label, int $value ): void {
		$l = CKC_Settings::LIMITS[ $key ];
		printf(
			'<label class="ckc-field"><span class="ckc-label">%1$s</span><input type="number" class="ckc-num" name="ckc_%2$s" min="%3$d" max="%4$d" value="%5$d" /></label>',
			esc_html( $label ),
			esc_attr( $key ),
			(int) $l[0],
			(int) $l[1],
			(int) $value
		);
	}

	private static function render_settings(): void {
		$s    = CKC_Settings::get();
		$code = current_user_can( 'unfiltered_html' );
		$el   = CKC_Front::texts( 'el' );
		$en   = CKC_Front::texts( 'en' );
		?>
		<form method="post">
			<?php self::form_head( 'save' ); ?>
			<h2 class="ckc-h2"><?php esc_html_e( 'Λειτουργία', 'cookie-choices' ); ?></h2>
			<div class="ckc-zone">
				<?php
				self::radio( 'ckc_mode', 'off', $s['mode'], __( 'Κλειστό: κανένα banner, κανένα μπλοκάρισμα', 'cookie-choices' ) );
				self::radio( 'ckc_mode', 'test', $s['mode'], __( 'Test: banner και μπλοκάρισμα μόνο για διαχειριστές', 'cookie-choices' ) );
				self::radio( 'ckc_mode', 'live', $s['mode'], __( 'Live: για όλους τους επισκέπτες', 'cookie-choices' ) );
				?>
				<?php if ( Cookie_Choices::cookieyes_active() ) : ?>
					<p class="description"><?php esc_html_e( 'Με ενεργό το CookieYes το Live γίνεται μόνο από την «Αλλαγή από το CookieYes» στην Κατάσταση.', 'cookie-choices' ); ?></p>
				<?php endif; ?>
			</div>

			<h2 class="ckc-h2"><?php esc_html_e( 'Banner', 'cookie-choices' ); ?></h2>
			<div class="ckc-zone">
				<label class="ckc-field ckc-wide"><span class="ckc-label"><?php esc_html_e( 'Σελίδα πολιτικής cookies', 'cookie-choices' ); ?></span>
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'ckc_policy_page',
							'selected'          => (int) $s['policy_page'],
							'show_option_none'  => __( '— Η σελίδα απορρήτου του WordPress —', 'cookie-choices' ),
							'option_none_value' => '0',
						)
					);
					?>
				</label>
				<p class="description"><?php esc_html_e( 'Βάλε στη σελίδα πολιτικής το [ckc_cookie_list] για τον πίνακα των cookies και το [ckc_settings] για σύνδεσμο «Ρυθμίσεις cookies».', 'cookie-choices' ); ?></p>
				<?php foreach ( array( 'el' => $el, 'en' => $en ) as $lang => $t ) : ?>
					<p><strong><?php echo esc_html( 'el' === $lang ? __( 'Ελληνικά', 'cookie-choices' ) : __( 'Αγγλικά', 'cookie-choices' ) ); ?></strong></p>
					<label class="ckc-field ckc-wide"><span class="ckc-label"><?php esc_html_e( 'Τίτλος', 'cookie-choices' ); ?></span>
						<input type="text" class="regular-text ckc-wide-input" name="ckc_title_<?php echo esc_attr( $lang ); ?>" value="<?php echo esc_attr( $s[ 'title_' . $lang ] ); ?>" placeholder="<?php echo esc_attr( $t['title'] ); ?>" /></label>
					<label class="ckc-field ckc-wide"><span class="ckc-label"><?php esc_html_e( 'Κείμενο (επιτρέπονται μόνο σύνδεσμοι)', 'cookie-choices' ); ?></span>
						<textarea class="large-text" rows="3" name="ckc_text_<?php echo esc_attr( $lang ); ?>" placeholder="<?php echo esc_attr( $t['text'] ); ?>"><?php echo esc_textarea( $s[ 'text_' . $lang ] ); ?></textarea></label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Κενό = το κείμενο του plugin. Τα τρία κουμπιά («Αποδοχή όλων», «Απόρριψη όλων», «Ρυθμίσεις») έχουν πάντα το ίδιο μέγεθος, χρώμα και βάρος (ΑΠΔΠΧ, Συστάσεις 1/2020). Ένα νέο κείμενο κρατιέται με κάθε νέα συγκατάθεση (hash).', 'cookie-choices' ); ?></p>
				<?php self::checkbox( 'ckc_icon', $s['icon'], __( 'Μικρό κουμπί «Ρυθμίσεις cookies» κάτω στη γωνία (αλλιώς μόνο το [ckc_settings])', 'cookie-choices' ) ); ?>
				<p class="ckc-check"><?php esc_html_e( 'Θέση του κουμπιού:', 'cookie-choices' ); ?>
				<?php
				self::radio( 'ckc_icon_side', 'left', $s['icon_side'], __( 'κάτω αριστερά', 'cookie-choices' ) );
				self::radio( 'ckc_icon_side', 'right', $s['icon_side'], __( 'κάτω δεξιά', 'cookie-choices' ) );
				?>
				</p>
			</div>

			<h2 class="ckc-h2"><?php esc_html_e( 'Google Consent Mode v2', 'cookie-choices' ); ?></h2>
			<div class="ckc-zone">
				<?php
				self::radio( 'ckc_gcm', 'basic', $s['gcm'], __( 'Basic (προτείνεται): τα tags της Google περιμένουν την επιλογή', 'cookie-choices' ) );
				self::radio( 'ckc_gcm', 'advanced', $s['gcm'], __( 'Advanced: τα tags της Google φορτώνουν πριν την επιλογή και στέλνουν σήματα χωρίς cookies', 'cookie-choices' ) );
				self::radio( 'ckc_gcm', 'off', $s['gcm'], __( 'Κλειστό: χωρίς σήματα Consent Mode (τα tags της Google περιμένουν την επιλογή)', 'cookie-choices' ) );
				?>
				<p class="description"><?php esc_html_e( 'Το Advanced στέλνει στη Google αιτήματα (με IP) πριν τη συγκατάθεση. Η ΑΠΔΠΧ θεωρεί ότι το Google Analytics θέλει συγκατάθεση· διάλεξέ το μόνο με τη γνώμη νομικού.', 'cookie-choices' ); ?></p>
			</div>

			<h2 class="ckc-h2"><?php esc_html_e( 'Βίντεο, μουσική και χάρτες', 'cookie-choices' ); ?></h2>
			<div class="ckc-zone">
				<?php
				self::checkbox( 'ckc_embeds', $s['embeds'], __( 'Iframes του YouTube, Vimeo, Spotify, SoundCloud, Google Maps κ.ά. γίνονται κουμπί «Φόρτωση μόνο αυτού» μέχρι τη συγκατάθεση για Marketing', 'cookie-choices' ) );
				self::checkbox( 'ckc_embeds_all', $s['embeds_all'], __( 'Σε Test: τα κουμπιά αυτά για όλους τους επισκέπτες, χωρίς banner (πριν από την αλλαγή από άλλο banner)', 'cookie-choices' ) );
				?>
				<p class="description"><?php esc_html_e( 'Το YouTube φορτώνει από το youtube-nocookie.com.', 'cookie-choices' ); ?></p>
			</div>

			<h2 class="ckc-h2"><?php esc_html_e( 'Κώδικας ανά κατηγορία', 'cookie-choices' ); ?></h2>
			<div class="ckc-zone">
				<p class="description"><?php esc_html_e( 'Κώδικας που μπαίνει στο <head> μόνο αφού ο επισκέπτης επιτρέψει την κατηγορία (π.χ. το snippet του Google Analytics ή του Meta Pixel). Κάθε <script> του τυπώνεται ανενεργό.', 'cookie-choices' ); ?></p>
				<?php foreach ( CKC_Settings::CATS as $cat ) : ?>
					<label class="ckc-field ckc-wide"><span class="ckc-label"><?php echo esc_html( self::cat_label( $cat ) ); ?></span>
						<textarea class="large-text code" rows="4" name="ckc_code[<?php echo esc_attr( $cat ); ?>]"<?php disabled( ! $code ); ?>><?php echo esc_textarea( $s['code'][ $cat ] ); ?></textarea></label>
				<?php endforeach; ?>
				<?php if ( ! $code ) : ?>
					<p class="ckc-muted"><?php esc_html_e( 'Μόνο χρήστες με δικαίωμα unfiltered_html αλλάζουν τον κώδικα.', 'cookie-choices' ); ?></p>
				<?php endif; ?>
			</div>

			<h2 class="ckc-h2"><?php esc_html_e( 'Αρχείο συγκατάθεσης', 'cookie-choices' ); ?></h2>
			<div class="ckc-zone">
				<?php self::checkbox( 'ckc_log', $s['log'], __( 'Κράτα κάθε επιλογή (τυχαίος κωδικός, ώρα, κατηγορίες, έκδοση πολιτικής, hash του κειμένου, γλώσσα), χωρίς IP, browser ή χρήστη', 'cookie-choices' ) ); ?>
				<div class="ckc-grid">
					<?php
					self::number( 'log_years', __( 'Διατήρηση (έτη)', 'cookie-choices' ), $s['log_years'] );
					self::number( 'log_rows', __( 'Το πολύ γραμμές', 'cookie-choices' ), $s['log_rows'] );
					self::number( 'log_per_min', __( 'Το πολύ εγγραφές ανά λεπτό', 'cookie-choices' ), $s['log_per_min'] );
					?>
				</div>
			</div>
			<p class="ckc-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση', 'cookie-choices' ); ?></button></p>
		</form>
		<?php
	}

	/* ----- List ----- */

	private static function render_list(): void {
		$list = CKC_List::get();
		$all  = CKC_List::cookies();
		$own  = array();
		foreach ( $list['cookies'] as $c ) {
			$own[ $c['storage'] . '|' . $c['name'] ] = true;
		}
		$suite = array();
		foreach ( CKC_List::suite_cookies() as $c ) {
			$suite[ $c['storage'] . '|' . $c['name'] ] = true;
		}
		?>
		<h2 class="ckc-h2"><?php esc_html_e( 'Εισαγωγή', 'cookie-choices' ); ?></h2>
		<div class="ckc-zone">
			<p><?php esc_html_e( 'Αρχείο JSON «cookie-choices/1» (υπηρεσίες και cookies) ή CSV (μόνο cookies, με τα ίδια ονόματα στηλών). Η εισαγωγή αντικαθιστά τη λίστα· με CSV οι υπηρεσίες μένουν.', 'cookie-choices' ); ?></p>
			<form method="post" enctype="multipart/form-data" class="ckc-inline-form">
				<?php self::form_head( 'import' ); ?>
				<input type="file" name="ckc_file" accept=".json,.csv,application/json,text/csv" required />
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Εισαγωγή αρχείου', 'cookie-choices' ); ?></button>
			</form>
			<div class="ckc-actions">
				<?php
				self::button_form( 'import_cky', __( 'Εισαγωγή από το CookieYes', 'cookie-choices' ) );
				self::button_form( 'export', __( 'Εξαγωγή JSON', 'cookie-choices' ) );
				?>
			</div>
			<?php if ( $list['imported'] ) : ?>
				<p class="ckc-muted">
					<?php
					/* translators: 1: date, 2: source */
					echo esc_html( sprintf( __( 'Τελευταία εισαγωγή: %1$s (%2$s)', 'cookie-choices' ), self::when( $list['imported'] ), $list['source'] ) );
					?>
				</p>
			<?php endif; ?>
		</div>

		<h2 class="ckc-h2"><?php esc_html_e( 'Υπηρεσίες που περιμένουν τη συγκατάθεση', 'cookie-choices' ); ?></h2>
		<div class="ckc-zone">
			<?php if ( $list['services'] ) : ?>
				<div class="ckc-table-wrap"><table class="widefat striped ckc-table">
					<thead><tr>
						<th><?php esc_html_e( 'Υπηρεσία', 'cookie-choices' ); ?></th>
						<th><?php esc_html_e( 'Κατηγορία', 'cookie-choices' ); ?></th>
						<th><?php esc_html_e( 'Handles', 'cookie-choices' ); ?></th>
						<th><?php esc_html_e( 'Μοτίβα URL', 'cookie-choices' ); ?></th>
						<th><?php esc_html_e( 'Iframes', 'cookie-choices' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $list['services'] as $x ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $x['name'] ); ?></strong><br /><code><?php echo esc_html( $x['id'] ); ?></code></td>
							<td><?php echo esc_html( self::cat_label( $x['category'] ) ); ?></td>
							<td><code><?php echo esc_html( implode( ', ', $x['handles'] ) ); ?></code></td>
							<td><code><?php echo esc_html( implode( ', ', $x['patterns'] ) ); ?></code></td>
							<td><?php echo $x['iframes'] ? esc_html__( 'κουμπί', 'cookie-choices' ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php else : ?>
				<p class="ckc-muted"><?php esc_html_e( 'Καμία υπηρεσία στη λίστα. Τα γνωστά trackers (Google Analytics, Meta Pixel, LinkedIn, TikTok …) και τα βίντεο μπλοκάρονται έτσι κι αλλιώς.', 'cookie-choices' ); ?></p>
			<?php endif; ?>
			<?php if ( $list['info'] ) : ?>
				<p>
					<strong><?php esc_html_e( 'Χωρίς πρόσβαση στη συσκευή (μόνο ενημέρωση):', 'cookie-choices' ); ?></strong>
					<?php echo esc_html( implode( ', ', wp_list_pluck( $list['info'], 'name' ) ) ); ?>
				</p>
			<?php endif; ?>
		</div>

		<h2 class="ckc-h2"><?php esc_html_e( 'Cookies και αποθήκευση', 'cookie-choices' ); ?></h2>
		<div class="ckc-zone">
			<div class="ckc-table-wrap"><table class="widefat striped ckc-table">
				<thead><tr>
					<th><?php esc_html_e( 'Όνομα', 'cookie-choices' ); ?></th>
					<th><?php esc_html_e( 'Κατηγορία', 'cookie-choices' ); ?></th>
					<th><?php esc_html_e( 'Πάροχος', 'cookie-choices' ); ?></th>
					<th><?php esc_html_e( 'Σκοπός', 'cookie-choices' ); ?></th>
					<th><?php esc_html_e( 'Διάρκεια', 'cookie-choices' ); ?></th>
					<th><?php esc_html_e( 'Από', 'cookie-choices' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $all as $c ) : ?>
					<?php
					$key = $c['storage'] . '|' . $c['name'];
					if ( 'ckc_consent' === $c['name'] ) {
						$from = __( 'Cookie Choices', 'cookie-choices' );
					} elseif ( isset( $own[ $key ] ) ) {
						$from = __( 'λίστα', 'cookie-choices' );
					} elseif ( isset( $suite[ $key ] ) ) {
						$from = __( 'σουίτα Noxpress', 'cookie-choices' );
					} else {
						$from = __( 'WP Consent API', 'cookie-choices' );
					}
					?>
					<tr>
						<td><code><?php echo esc_html( $c['name'] . ( 'prefix' === $c['match'] ? '*' : '' ) ); ?></code><?php echo 'cookie' !== $c['storage'] ? ' <span class="ckc-muted">' . esc_html( $c['storage'] ) . '</span>' : ''; ?></td>
						<td><?php echo esc_html( self::cat_label( $c['category'] ) ); ?></td>
						<td><?php echo esc_html( $c['provider'] ); ?></td>
						<td><?php echo esc_html( self::pick( $c, 'purpose' ) ); ?></td>
						<td><?php echo esc_html( self::pick( $c, 'duration' ) ); ?></td>
						<td class="ckc-muted"><?php echo esc_html( $from ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<?php
			$replaced = array_filter( $list['cookies'], static function ( $c ) {
				return $c['replaced'];
			} );
			if ( $replaced ) :
				?>
				<p class="ckc-muted">
					<?php
					/* translators: %s: cookie names */
					echo esc_html( sprintf( __( 'Cookies του παλιού banner που φεύγουν με την αλλαγή (δεν φαίνονται στους επισκέπτες): %s', 'cookie-choices' ), implode( ', ', wp_list_pluck( $replaced, 'name' ) ) ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( $list['services'] || $list['cookies'] ) : ?>
				<form method="post" class="ckc-inline-form">
					<?php self::form_head( 'clear' ); ?>
					<label class="ckc-check"><input type="checkbox" name="ckc_confirm" value="1" required /> <?php esc_html_e( 'Ναι, άδειασε τη λίστα', 'cookie-choices' ); ?></label>
					<button type="submit" class="button"><?php esc_html_e( 'Άδειασμα λίστας', 'cookie-choices' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ----- Page check ----- */

	private static function check_pages(): array {
		$urls = array( home_url( '/' ) );
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			foreach ( array( 'shop', 'cart', 'myaccount' ) as $p ) {
				$u = (string) wc_get_page_permalink( $p );
				if ( '' !== $u ) {
					$urls[] = $u;
				}
			}
			$prod = get_posts(
				array(
					'post_type'   => 'product',
					'numberposts' => 2,
					'post_status' => 'publish',
					'fields'      => 'ids',
				)
			);
			foreach ( $prod as $id ) {
				$urls[] = (string) get_permalink( $id );
			}
		}
		$posts = get_posts(
			array(
				'numberposts' => 2,
				'post_status' => 'publish',
				'fields'      => 'ids',
			)
		);
		foreach ( $posts as $id ) {
			$urls[] = (string) get_permalink( $id );
		}
		$policy = CKC_Settings::policy_url();
		if ( '' !== $policy ) {
			$urls[] = $policy;
		}
		return array_values( array_unique( array_filter( $urls ) ) );
	}

	private static function render_check(): void {
		$known = array();
		foreach ( CKC_List::cookies() as $c ) {
			$known[] = array( $c['name'], 'prefix' === $c['match'] ? 'p' : 'e', $c['storage'] );
		}
		$cfg = array(
			'pages' => self::check_pages(),
			'known' => $known,
			'host'  => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'wait'  => 5000,
			't'     => array(
				'run'      => __( 'Έλεγχος', 'cookie-choices' ),
				'page'     => __( 'Σελίδα', 'cookie-choices' ),
				'unknown'  => __( 'Εκτός λίστας', 'cookie-choices' ),
				'third'    => __( 'Τρίτοι πριν τη συγκατάθεση', 'cookie-choices' ),
				'ok'       => __( 'Τίποτα', 'cookie-choices' ),
				'running'  => __( 'Ελέγχεται…', 'cookie-choices' ),
				'done'     => __( 'Ο έλεγχος τελείωσε.', 'cookie-choices' ),
				'blocked'  => __( 'Η σελίδα δεν άνοιξε σε iframe (X-Frame-Options ή CSP).', 'cookie-choices' ),
				'restored' => __( 'Η δική σου επιλογή επανήλθε.', 'cookie-choices' ),
			),
		);
		?>
		<h2 class="ckc-h2"><?php esc_html_e( 'Έλεγχος σελίδων', 'cookie-choices' ); ?></h2>
		<div class="ckc-zone">
			<p><?php esc_html_e( 'Ανοίγει τις βασικές σελίδες σε κρυφό iframe, σε αυτόν τον browser, χωρίς συγκατάθεση, και γράφει ποια cookies και κλειδιά αποθήκευσης εμφανίστηκαν εκτός λίστας και από ποιους τρίτους φόρτωσε κάτι πριν τη συγκατάθεση. Κανένας εξωτερικός scanner, τίποτα δεν αποθηκεύεται.', 'cookie-choices' ); ?></p>
			<p class="ckc-muted"><?php esc_html_e( 'Βλέπει μόνο ό,τι φαίνεται στη JavaScript: cookies τρίτων και cookies HttpOnly δεν φαίνονται. Γράφει μόνο ό,τι εμφανίστηκε κατά τον έλεγχο· για καθαρό αποτέλεσμα τρέξε τον σε ιδιωτικό παράθυρο, αφού συνδεθείς εκεί. Σε Test το μπλοκάρισμα ισχύει για σένα, άρα δείχνει τι θα δουν οι επισκέπτες στο Live. Στο τέλος η δική σου επιλογή επανέρχεται.', 'cookie-choices' ); ?></p>
			<label class="ckc-field ckc-wide"><span class="ckc-label"><?php esc_html_e( 'Σελίδες (μία ανά γραμμή, μόνο αυτού του site)', 'cookie-choices' ); ?></span>
				<textarea id="ckc-check-pages" class="large-text code" rows="6"><?php echo esc_textarea( implode( "\n", $cfg['pages'] ) ); ?></textarea></label>
			<p class="ckc-submit"><button type="button" id="ckc-check-run" class="button button-primary"><?php esc_html_e( 'Έλεγχος', 'cookie-choices' ); ?></button> <span id="ckc-check-state" class="ckc-muted" aria-live="polite"></span></p>
			<div id="ckc-check-out" class="ckc-table-wrap"></div>
			<div id="ckc-check-frames" hidden></div>
			<script type="application/json" id="ckc-check-cfg"><?php echo wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?></script>
		</div>
		<?php
	}

	/* ----- Log ----- */

	private static function render_log(): void {
		$s = CKC_Settings::get();
		try {
			$c = CKC_Log::counts( 30 );
		} catch ( \Throwable $e ) {
			$c = array(
				'total'  => 0,
				'all'    => 0,
				'none'   => 0,
				'custom' => 0,
				'rows'   => 0,
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$q    = isset( $_GET['ckc_q'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_GET['ckc_q'] ) ) ) : '';
		$rows = '' !== $q ? CKC_Log::find( $q ) : array();
		$pct  = static function ( int $n ) use ( $c ): string {
			return $c['total'] > 0 ? (string) round( 100 * $n / $c['total'] ) . '%' : '—';
		};
		?>
		<h2 class="ckc-h2"><?php esc_html_e( 'Αρχείο συγκατάθεσης', 'cookie-choices' ); ?></h2>
		<div class="ckc-zone">
			<?php if ( ! $s['log'] ) : ?>
				<p><?php echo self::badge( __( 'Κλειστό', 'cookie-choices' ), 'muted' ) . ' ' . esc_html__( 'Το αρχείο είναι κλειστό στις Ρυθμίσεις.', 'cookie-choices' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge(). ?></p>
			<?php endif; ?>
			<ul class="ckc-facts">
				<li>
					<?php
					/* translators: %d: number */
					echo esc_html( sprintf( __( 'Επιλογές τις τελευταίες 30 ημέρες: %d', 'cookie-choices' ), $c['total'] ) );
					?>
				</li>
				<li>
					<?php
					/* translators: 1: accept all, 2: reject all, 3: custom */
					echo esc_html( sprintf( __( 'Αποδοχή όλων %1$s · Απόρριψη όλων %2$s · Δική τους επιλογή %3$s', 'cookie-choices' ), $pct( $c['all'] ), $pct( $c['none'] ), $pct( $c['custom'] ) ) );
					?>
				</li>
				<li>
					<?php
					/* translators: 1: rows, 2: years */
					echo esc_html( sprintf( __( 'Γραμμές στο αρχείο: %1$d (κρατιούνται %2$d έτη)', 'cookie-choices' ), $c['rows'], $s['log_years'] ) );
					?>
				</li>
				<?php $ckc_dropped = CKC_Log::dropped_today(); ?>
				<?php if ( $ckc_dropped > 0 ) : ?>
					<li>
						<?php
						echo self::badge( __( 'Προσοχή', 'cookie-choices' ), 'warn' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge().
						/* translators: %d: number */
						echo esc_html( sprintf( __( 'Σήμερα απορρίφθηκαν %d εγγραφές λόγω ορίου (ανά επισκέπτη ή ανά λεπτό). Πολλές απορρίψεις σημαίνουν συνήθως αυτόματα αιτήματα.', 'cookie-choices' ), $ckc_dropped ) );
						?>
					</li>
				<?php endif; ?>
			</ul>
			<p class="ckc-muted"><?php esc_html_e( 'Χωρίς IP, browser ή χρήστη. Ο επισκέπτης βλέπει τον κωδικό του στις «Ρυθμίσεις cookies» και μπορεί να σου τον δώσει για να βρεις την επιλογή του.', 'cookie-choices' ); ?></p>
			<form method="get" class="ckc-inline-form">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<input type="hidden" name="tab" value="log" />
				<input type="search" name="ckc_q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Κωδικός (16 χαρακτήρες)', 'cookie-choices' ); ?>" pattern="[0-9a-fA-F]{16}" />
				<button type="submit" class="button"><?php esc_html_e( 'Αναζήτηση', 'cookie-choices' ); ?></button>
			</form>
			<?php self::button_form( 'csv', __( 'Εξαγωγή CSV', 'cookie-choices' ) ); ?>
			<?php if ( '' !== $q ) : ?>
				<?php if ( $rows ) : ?>
					<div class="ckc-table-wrap"><table class="widefat striped ckc-table">
						<thead><tr>
							<th><?php esc_html_e( 'Ώρα', 'cookie-choices' ); ?></th>
							<th><?php esc_html_e( 'Κατηγορίες', 'cookie-choices' ); ?></th>
							<th><?php esc_html_e( 'Έκδοση πολιτικής', 'cookie-choices' ); ?></th>
							<th><?php esc_html_e( 'Hash κειμένου', 'cookie-choices' ); ?></th>
							<th><?php esc_html_e( 'Γλώσσα', 'cookie-choices' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $rows as $r ) : ?>
							<?php
							$cats = array( self::cat_label( 'necessary' ) );
							foreach ( array( 'p' => 'preferences', 's' => 'statistics', 'm' => 'marketing' ) as $l => $cat ) {
								if ( false !== strpos( (string) $r['cats'], $l ) ) {
									$cats[] = self::cat_label( $cat );
								}
							}
							?>
							<tr>
								<td><?php echo esc_html( self::when( (int) $r['t'] ) ); ?></td>
								<td><?php echo esc_html( implode( ', ', $cats ) ); ?></td>
								<td><?php echo esc_html( (string) $r['policy'] ); ?></td>
								<td><code><?php echo esc_html( (string) $r['hash'] ); ?></code></td>
								<td><?php echo esc_html( (string) $r['lang'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table></div>
				<?php else : ?>
					<p class="ckc-muted"><?php esc_html_e( 'Καμία εγγραφή με αυτόν τον κωδικό.', 'cookie-choices' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/* =====================================================================
	 * Actions
	 * =================================================================== */

	public static function route(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || self::SLUG !== self::current_page() ) {
			return;
		}
		$action = self::post( 'ckc_action' );
		if ( '' === $action ) {
			return;
		}
		if ( ! current_user_can( Cookie_Choices::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'cookie-choices' ) );
		}
		check_admin_referer( self::NONCE, self::NONCE_FIELD );
		$tab = sanitize_key( self::post( 'ckc_tab' ) );
		$tab = in_array( $tab, self::TABS, true ) ? $tab : 'status';

		switch ( $action ) {
			case 'save':
				self::do_save( $tab );
				break;
			case 'switch':
				self::do_switch();
				break;
			case 'bump':
				$v = CKC_Settings::bump_policy();
				self::purge();
				/* translators: %d: version */
				self::redirect( $tab, array( self::msg( 'success', sprintf( __( 'Νέα έκδοση πολιτικής: %d. Κάθε επισκέπτης θα ερωτηθεί ξανά.', 'cookie-choices' ), $v ) ) ) );
				break;
			case 'import':
				self::do_import( $tab );
				break;
			case 'import_cky':
				self::finish_import( $tab, CKC_List::from_cookieyes(), 'cookieyes' );
				break;
			case 'export':
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename=cookie-choices-' . gmdate( 'Y-m-d' ) . '.json' );
				echo wp_json_encode( CKC_List::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON download.
				exit;
			case 'clear':
				if ( '1' !== self::post( 'ckc_confirm' ) ) {
					self::redirect( $tab, array( self::msg( 'warning', __( 'Τσέκαρε την επιβεβαίωση.', 'cookie-choices' ) ) ) );
				}
				CKC_List::clear();
				self::purge();
				self::redirect( $tab, array( self::msg( 'success', __( 'Η λίστα άδειασε.', 'cookie-choices' ) ) ) );
				break;
			case 'csv':
				CKC_Log::csv();
				break;
			default:
				self::redirect( $tab, array( self::msg( 'error', __( 'Άγνωστη ενέργεια.', 'cookie-choices' ) ) ) );
		}
	}

	private static function do_save( string $tab ): void {
		$s    = CKC_Settings::get();
		$msgs = array();
		$mode = self::post( 'ckc_mode' );
		if ( 'live' === $mode && 'live' !== $s['mode'] && Cookie_Choices::cookieyes_active() ) {
			$mode   = $s['mode'];
			$msgs[] = self::msg( 'warning', __( 'Με ενεργό το CookieYes το Live γίνεται μόνο από την «Αλλαγή από το CookieYes», ώστε να μη φανούν δύο banner.', 'cookie-choices' ) );
		}
		$s['mode']        = $mode;
		$s['policy_page'] = self::post( 'ckc_policy_page' );
		foreach ( array( 'title_el', 'text_el', 'title_en', 'text_en' ) as $k ) {
			$s[ $k ] = self::post( 'ckc_' . $k );
		}
		$s['gcm']       = self::post( 'ckc_gcm' );
		$s['icon_side'] = self::post( 'ckc_icon_side' );
		foreach ( array( 'icon', 'embeds', 'embeds_all', 'log' ) as $k ) {
			$s[ $k ] = '1' === self::post( 'ckc_' . $k );
		}
		foreach ( array_keys( CKC_Settings::LIMITS ) as $k ) {
			$s[ $k ] = self::post( 'ckc_' . $k );
		}
		if ( current_user_can( 'unfiltered_html' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in route(); raw HTML by unfiltered_html users only, printed inert.
			$code = isset( $_POST['ckc_code'] ) && is_array( $_POST['ckc_code'] ) ? wp_unslash( $_POST['ckc_code'] ) : array();
			foreach ( CKC_Settings::CATS as $cat ) {
				$s['code'][ $cat ] = isset( $code[ $cat ] ) && is_string( $code[ $cat ] ) ? $code[ $cat ] : '';
			}
		}
		$old_text = CKC_Front::text_hash( CKC_Front::texts( 'el' ) ) . CKC_Front::text_hash( CKC_Front::texts( 'en' ) );
		CKC_Settings::save( $s );
		CKC_Block::reset();
		self::purge();
		array_unshift( $msgs, self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'cookie-choices' ) ) );
		if ( $old_text !== CKC_Front::text_hash( CKC_Front::texts( 'el' ) ) . CKC_Front::text_hash( CKC_Front::texts( 'en' ) ) ) {
			$msgs[] = self::msg( 'info', __( 'Το κείμενο του banner άλλαξε. Αν άλλαξε κάτι ουσιαστικό, πάτα «Ζήτα ξανά συγκατάθεση» στην Κατάσταση.', 'cookie-choices' ) );
		}
		self::redirect( $tab, $msgs );
	}

	/** One step: Cookie Choices live, CookieYes off, page cache purged. */
	private static function do_switch(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'cookie-choices' ) );
		}
		if ( '1' !== self::post( 'ckc_confirm' ) ) {
			self::redirect( 'status', array( self::msg( 'warning', __( 'Τσέκαρε την επιβεβαίωση.', 'cookie-choices' ) ) ) );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		// Multisite: a network-active CookieYes belongs to the network admin, never to one site.
		if ( is_multisite() ) {
			foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) as $p ) {
				if ( is_string( $p ) && 0 === strpos( $p, 'cookie-law-info/' ) ) {
					self::redirect( 'status', array( self::msg( 'error', __( 'Το CookieYes είναι ενεργό σε όλο το δίκτυο: μόνο ο διαχειριστής του δικτύου μπορεί να το απενεργοποιήσει. Τίποτα δεν άλλαξε.', 'cookie-choices' ) ) ) );
				}
			}
		}
		$files = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
			if ( is_string( $p ) && 0 === strpos( $p, 'cookie-law-info/' ) ) {
				$files[] = $p;
			}
		}
		$s         = CKC_Settings::get();
		$s['mode'] = 'live';
		CKC_Settings::save( $s );
		if ( $files ) {
			deactivate_plugins( $files, false, false ); // This site only, never network-wide.
		}
		self::purge();
		self::redirect( 'status', array( self::msg( 'success', __( 'Έγινε: το Cookie Choices δείχνει το banner σε όλους, το CookieYes απενεργοποιήθηκε και η page cache άδειασε. Αν ο host σου έχει δική του cache στον server (π.χ. nginx), άδειασέ την κι αυτή από τον πίνακά του. Άνοιξε το site σε ιδιωτικό παράθυρο για να το δεις.', 'cookie-choices' ) ) ) );
	}

	private static function do_import( string $tab ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in route().
		$f = isset( $_FILES['ckc_file'] ) && is_array( $_FILES['ckc_file'] ) ? $_FILES['ckc_file'] : null;
		if ( ! $f || ! isset( $f['tmp_name'], $f['error'], $f['size'] ) || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( (string) $f['tmp_name'] ) ) {
			self::redirect( $tab, array( self::msg( 'error', __( 'Το αρχείο δεν ανέβηκε.', 'cookie-choices' ) ) ) );
		}
		if ( (int) $f['size'] > CKC_List::MAX_BYTES ) {
			self::redirect( $tab, array( self::msg( 'error', __( 'Το αρχείο είναι μεγαλύτερο από 1 MB.', 'cookie-choices' ) ) ) );
		}
		$body = (string) file_get_contents( (string) $f['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded file, size checked.
		$name = isset( $f['name'] ) ? sanitize_file_name( (string) $f['name'] ) : '';
		self::finish_import( $tab, CKC_List::parse( $body, $name ), 'csv' === strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ) ? 'csv' : 'json' );
	}

	private static function finish_import( string $tab, array $r, string $source ): void {
		$msgs = array();
		if ( null === $r['list'] ) {
			foreach ( $r['errors'] as $e ) {
				$msgs[] = self::msg( 'error', $e );
			}
			self::redirect( $tab, $msgs ?: array( self::msg( 'error', __( 'Η εισαγωγή απέτυχε.', 'cookie-choices' ) ) ) );
		}
		$raised = CKC_List::save( $r['list'], $source );
		CKC_Block::reset();
		self::purge();
		$l      = CKC_List::get();
		/* translators: 1: services, 2: cookies */
		$msgs[] = self::msg( 'success', sprintf( __( 'Η λίστα αποθηκεύτηκε: %1$d υπηρεσίες, %2$d cookies.', 'cookie-choices' ), count( $l['services'] ), count( $l['cookies'] ) ) );
		if ( $raised ) {
			$msgs[] = self::msg( 'info', __( 'Μπήκαν νέα cookies ή υπηρεσίες που θέλουν συγκατάθεση: η έκδοση πολιτικής ανέβηκε και οι επισκέπτες θα ερωτηθούν ξανά.', 'cookie-choices' ) );
		}
		foreach ( array_slice( $r['errors'], 0, 10 ) as $e ) {
			$msgs[] = self::msg( 'warning', $e );
		}
		self::redirect( $tab, $msgs );
	}

	/** Purges the page cache after a change visitors see. */
	/**
	 * 1.0.4: every change here alters the markup of every page (banner,
	 * blocking, texts), so the copies are deleted, not refreshed: a soft
	 * refresh kept serving the old banner until the preload reached a page.
	 */
	private static function purge(): void {
		try {
			if ( class_exists( 'FPG_Purge', false ) && is_callable( array( 'FPG_Purge', 'all' ) ) ) {
				FPG_Purge::all();
			}
			if ( class_exists( 'Noxpress_Core' ) ) {
				Noxpress_Core::purge_page_cache();
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	private static function msg( string $type, string $text ): array {
		return array(
			'type' => $type,
			'text' => $text,
		);
	}

	private static function redirect( string $tab, array $msgs ): void {
		if ( $msgs ) {
			set_transient( 'ckc_aui_msg_' . get_current_user_id(), $msgs, 60 );
		}
		wp_safe_redirect( self::url( array( 'tab' => $tab ) ) );
		exit;
	}

	/** A posted scalar, unslashed (callers sanitize). */
	private static function post( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in route().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
	}

	private static function take_msgs(): array {
		$raw = get_transient( 'ckc_aui_msg_' . get_current_user_id() );
		if ( is_array( $raw ) && ! empty( $raw ) ) {
			delete_transient( 'ckc_aui_msg_' . get_current_user_id() );
			return $raw;
		}
		return array();
	}

	private static function print_notices( array $notices ): void {
		foreach ( $notices as $n ) {
			if ( ! is_array( $n ) || ! isset( $n['type'], $n['text'] ) ) {
				continue;
			}
			$type = in_array( $n['type'], array( 'success', 'warning', 'error', 'info' ), true ) ? $n['type'] : 'info';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible inline"><p>' . esc_html( (string) $n['text'] ) . '</p></div>';
		}
	}

	/* =====================================================================
	 * Footer (Bible §7 — identical pattern)
	 * =================================================================== */

	private static function footer(): void {
		?>
		<p class="ckc-footer">
			<?php
			printf(
				/* translators: %s: author name */
				esc_html__( 'Made with ❤ by %s', 'cookie-choices' ),
				'<a href="https://koulaxizis.gr" target="_blank" rel="noopener noreferrer">Christos Koulaxizis</a>'
			);
			?>
			<span class="ckc-muted"> · </span>
			<a href="https://glarolykoi.net" target="_blank" rel="noopener noreferrer">glarolykoi.net</a>
			<span class="ckc-muted"> · </span>
			<?php esc_html_e( 'More plugins at', 'cookie-choices' ); ?>
			<a href="https://noxpress.tech" target="_blank" rel="noopener noreferrer">noxpress.tech</a>
		</p>
		<p class="ckc-footer-cta">
			<a class="ckc-kofi" href="https://noxpress.tech/support/" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( '♡ Στήριξε το Noxpress', 'cookie-choices' ); ?>
			</a>
			<a class="ckc-footer-dash" href="<?php echo esc_url( admin_url( 'admin.php?page=noxpress' ) ); ?>">
				<?php esc_html_e( 'Noxpress Dashboard', 'cookie-choices' ); ?>
			</a>
		</p>
		<?php
	}

	/** Suggested text for the privacy policy (Settings → Privacy), Bible §12. */
	public static function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'Το site ζητά τη συγκατάθεσή σου πριν από cookies προτιμήσεων, στατιστικών και marketing, και πριν φορτώσει περιεχόμενο τρίτων (π.χ. βίντεο). Η επιλογή σου μένει στο cookie ckc_consent για 6 μήνες, μαζί με έναν τυχαίο κωδικό. Για απόδειξη της συγκατάθεσης κρατάμε τον κωδικό αυτό, την ώρα, τις κατηγορίες που επέτρεψες, την έκδοση της πολιτικής, ένα hash του κειμένου που είδες και τη γλώσσα, χωρίς διεύθυνση IP, browser ή λογαριασμό, για έως 3 χρόνια. Μπορείς να αλλάξεις ή να ανακαλέσεις την επιλογή σου όποτε θέλεις από τις «Ρυθμίσεις cookies».', 'cookie-choices' ) . '</p>';
		wp_add_privacy_policy_content( 'Cookie Choices', wp_kses_post( $text ) );
	}
}
