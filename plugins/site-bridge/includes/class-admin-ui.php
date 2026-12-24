<?php
/**
 * SBR_Admin_UI — menu, pages and the consent screen (Bible §3–§8, §11).
 *
 * Submenu «Site Bridge» of the shared "Noxpress" menu (admin_menu
 * priority 170), slug sbr-settings, capability manage_options. Tabs:
 *  - overview     roles (Hub, Site), MCP address, how to connect Claude,
 *                 diagnostics
 *  - access       Site role: level, write window, run-as user, masks,
 *                 IP list, allowed zip hosts, pairing with a Hub
 *  - sites        Hub role: paired sites, add / remove, status, window
 *  - connections  Hub role: OAuth connections, revoke, kill switch,
 *                 allowed clients, DCR, limits, Hub IP list
 *  - app          Hub role: the Android app (switch, e-mail, pairing QR,
 *                 devices and revoke)
 *  - log          audit log with filters and CSV export
 *
 * admin.php?page=sbr-authorize&req=… is the OAuth consent screen: a
 * hidden page (parent options.php) drawn on admin_init (after WordPress'
 * own login and page checks) and ended with exit.
 *
 * Every state change: POST on admin_init (slug + nonce + capability, PRG,
 * message in the transient sbr_aui_msg_{uid}). CSV: privileged GET.
 */

defined( 'ABSPATH' ) || exit;

final class SBR_Admin_UI {

	const CAP         = 'manage_options';
	const SLUG_MENU   = 'noxpress';
	const SLUG        = 'sbr-settings';
	const NONCE       = 'sbr_admin';
	const NONCE_FIELD = 'sbr_nonce';
	const NONCE_CSV   = 'sbr_csv';
	const PER_PAGE    = 50;

	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 170 );
		add_action( 'admin_init', array( __CLASS__, 'consent' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'route' ) );
		add_action( 'admin_init', array( __CLASS__, 'route_csv' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'key_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SBR_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Tab slug => label. */
	private static function tabs(): array {
		$t = array(
			'overview' => __( 'Επισκόπηση', 'site-bridge' ),
			'access'   => __( 'Πρόσβαση', 'site-bridge' ),
		);
		if ( SBR_Settings::v( 'hub' ) ) {
			$t['sites']       = __( 'Sites', 'site-bridge' );
			$t['connections'] = __( 'Συνδέσεις', 'site-bridge' );
			$t['app']         = __( 'Εφαρμογή', 'site-bridge' );
		}
		$t['log'] = __( 'Ιστορικό', 'site-bridge' );
		return $t;
	}

	/* =====================================================================
	 * Menu + assets
	 * =================================================================== */

	public static function admin_menu(): void {
		// The shared top-level "Noxpress" is created by Noxpress Core
		// (priority 5, Bible §16): a submenu only here.
		add_submenu_page(
			self::SLUG_MENU,
			__( 'Site Bridge', 'site-bridge' ),
			__( 'Site Bridge', 'site-bridge' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
		// The consent screen: a page WordPress lets administrators open
		// (admin.php refuses unknown pages before admin_init), hidden
		// from the menu. consent() draws it on admin_init and exits.
		add_submenu_page(
			'options.php',
			__( 'Site Bridge: έγκριση σύνδεσης', 'site-bridge' ),
			'',
			self::CAP,
			'sbr-authorize',
			'__return_null'
		);
	}

	public static function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Ρυθμίσεις', 'site-bridge' ) . '</a>'
		);
		return $links;
	}

	private static function current_page(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
	}

	private static function q( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : '';
	}

	private static function current_tab(): string {
		$tab = sanitize_key( self::q( 'tab' ) );
		return isset( self::tabs()[ $tab ] ) ? $tab : 'overview';
	}

	public static function assets(): void {
		if ( self::SLUG !== self::current_page() ) {
			return;
		}
		wp_enqueue_style( 'sbr-admin', SBR_URL . 'assets/admin.css', array(), SBR_VERSION );
		wp_enqueue_script( 'sbr-admin', SBR_URL . 'assets/admin.js', array(), SBR_VERSION, true );
		if ( 'app' === self::current_tab() ) {
			wp_enqueue_script( 'sbr-qr', SBR_URL . 'assets/qr.js', array(), SBR_VERSION, true );
		}
		wp_localize_script(
			'sbr-admin',
			'sbrAdmin',
			array(
				'copied' => __( 'Αντιγράφηκε', 'site-bridge' ),
			)
		);
	}

	/** After the salts changed, the key pair was replaced: pairings are gone. */
	public static function key_notice(): void {
		if ( self::SLUG === self::current_page() && current_user_can( self::CAP ) && ! Noxpress_Safe::has_salts() ) {
			// 1.16.1: without real salts the signing key is sealed with
			// WordPress' own random salts, kept in the database.
			echo '<div class="notice notice-warning"><p>'
				. esc_html__( 'Το wp-config.php δεν έχει δικά του AUTH_KEY / AUTH_SALT (λείπουν ή έχουν το κείμενο του δείγματος). Το κλειδί υπογραφής του Site Bridge προστατεύεται τότε μόνο όσο και η βάση: πρόσθεσε νέα salts από το api.wordpress.org/secret-key/1.1/salt/ και κάνε ξανά σύζευξη.', 'site-bridge' )
				. '</p></div>';
		}
		$t = (int) get_option( 'sbr_key_reset', 0 );
		if ( ! $t || self::SLUG !== self::current_page() || ! current_user_can( self::CAP ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>'
			. esc_html__( 'Τα κλειδιά του Site Bridge δεν διαβάζονταν πια (άλλαξαν τα salts του wp-config.php;) και φτιάχτηκαν νέα. Κάνε ξανά σύζευξη των sites με το Hub.', 'site-bridge' )
			. '</p></div>';
	}

	/* =====================================================================
	 * Page
	 * =================================================================== */

	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'site-bridge' ) );
		}
		$tab = self::current_tab();
		?>
		<div class="wrap sbr-wrap">
			<h1><?php esc_html_e( 'Site Bridge', 'site-bridge' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Το Claude διαχειρίζεται τα sites σου μέσω MCP, από τους δικούς σου servers. Κάθε site αποφασίζει μόνο του τι επιτρέπεται.', 'site-bridge' ); ?></p>

			<?php
			if ( Site_Bridge::killed() ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Το SBR_DISABLE είναι ενεργό στο wp-config.php: όλα τα endpoints είναι κλειστά.', 'site-bridge' ) . '</p></div>';
			}
			self::print_notices( self::take_msgs() );
			?>

			<nav class="nav-tab-wrapper sbr-tabs">
				<?php
				foreach ( self::tabs() as $slug => $label ) {
					printf(
						'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
						esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $slug ) ),
						$slug === $tab ? ' nav-tab-active' : '',
						esc_html( $label )
					);
				}
				?>
			</nav>

			<?php
			switch ( $tab ) {
				case 'access':
					self::render_access();
					break;
				case 'sites':
					self::render_sites();
					break;
				case 'connections':
					self::render_connections();
					break;
				case 'app':
					self::render_app();
					break;
				case 'log':
					self::render_log();
					break;
				default:
					self::render_overview();
			}
			self::footer();
			?>
		</div>
		<?php
	}

	private static function form_open( string $action, string $class = '' ): void {
		echo '<form method="post" action="" class="' . esc_attr( $class ) . '">';
		wp_nonce_field( self::NONCE, self::NONCE_FIELD );
		echo '<input type="hidden" name="sbr_action" value="' . esc_attr( $action ) . '">';
	}

	private static function when( int $ts ): string {
		return $ts > 0 ? wp_date( 'Y-m-d H:i', $ts ) : '—';
	}

	/* ----- Overview ----- */

	private static function render_overview(): void {
		$s = SBR_Settings::get();
		?>
		<p class="description sbr-warn"><?php esc_html_e( 'Το Site Bridge δίνει στο Claude απομακρυσμένη πρόσβαση διαχειριστή στα sites που επιτρέπεις. Άνοιξε μόνο ό,τι χρειάζεσαι και κράτα τα sites σε Ανάγνωση.', 'site-bridge' ); ?></p>
		<p class="description"><?php esc_html_e( 'Δουλεύει με το Claude. Δεν είναι προϊόν της Anthropic και δεν σχετίζεται με αυτήν.', 'site-bridge' ); ?></p>
		<h2 class="sbr-h2"><?php esc_html_e( 'Ρόλοι', 'site-bridge' ); ?></h2>
		<div class="sbr-zone">
			<?php self::form_open( 'save_roles' ); ?>
				<label class="sbr-check"><input type="checkbox" name="sbr_site" value="1" <?php checked( $s['site'] ); ?>>
					<strong><?php esc_html_e( 'Site', 'site-bridge' ); ?></strong> — <?php esc_html_e( 'το Claude μπορεί να δουλέψει σε αυτό το site, μέσα από ένα Hub, με όσα επιτρέπει η καρτέλα Πρόσβαση.', 'site-bridge' ); ?></label>
				<label class="sbr-check"><input type="checkbox" name="sbr_hub" value="1" <?php checked( $s['hub'] ); ?>>
					<strong><?php esc_html_e( 'Hub', 'site-bridge' ); ?></strong> — <?php esc_html_e( 'εδώ συνδέεται το Claude (OAuth) και από εδώ φτάνει σε όλα τα sites. Ένα Hub αρκεί για όλα.', 'site-bridge' ); ?></label>
				<p class="sbr-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση', 'site-bridge' ); ?></button></p>
			</form>
		</div>

		<?php if ( $s['hub'] ) : ?>
			<h2 class="sbr-h2"><?php esc_html_e( 'Σύνδεση του Claude', 'site-bridge' ); ?></h2>
			<div class="sbr-zone">
				<div class="sbr-copyrow"><span><?php esc_html_e( 'Διεύθυνση MCP:', 'site-bridge' ); ?></span> <code id="sbr-mcp-url"><?php echo esc_html( SBR_OAuth::resource() ); ?></code>
					<button type="button" class="button" data-sbr-copy="sbr-mcp-url"><?php esc_html_e( 'Αντιγραφή', 'site-bridge' ); ?></button></div>
				<ol class="sbr-steps">
					<li><?php esc_html_e( 'Στο Claude: Settings → Connectors → Add custom connector. Όνομα «Site Bridge», URL η διεύθυνση πιο πάνω. Άφησε κενά τα πεδία OAuth client.', 'site-bridge' ); ?></li>
					<li><?php esc_html_e( 'Πάτα Connect: ανοίγει αυτό το site, μπαίνεις με τον λογαριασμό σου και εγκρίνεις τα scopes και τα sites.', 'site-bridge' ); ?></li>
					<li><?php esc_html_e( 'Οι συνδέσεις φαίνονται και ανακαλούνται στην καρτέλα Συνδέσεις.', 'site-bridge' ); ?></li>
				</ol>
				<p class="description"><?php
					/* translators: %s: key id */
					printf( esc_html__( 'Κλειδί του Hub: %s', 'site-bridge' ), '<code>' . esc_html( SBR_Hub::hub_id() ) . '</code>' );
				?></p>
			</div>
		<?php endif; ?>

		<h2 class="sbr-h2"><?php esc_html_e( 'Διάγνωση', 'site-bridge' ); ?></h2>
		<div class="sbr-zone">
			<?php
			$checks = get_transient( 'sbr_diag_' . get_current_user_id() );
			if ( is_array( $checks ) ) {
				echo '<ul class="sbr-checks">';
				foreach ( $checks as $c ) {
					$mark = 'ok' === $c[0] ? '✓' : ( 'warn' === $c[0] ? '!' : '✗' );
					echo '<li class="' . esc_attr( $c[0] ) . '">' . esc_html( $mark . ' ' . $c[1] ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo '<p class="description">' . esc_html__( 'Ελέγχει HTTPS, permalinks, το header Authorization, τα metadata του OAuth, τα κλειδιά και αν μπορούν να αλλάζουν plugins από μακριά.', 'site-bridge' ) . '</p>';
			}
			self::form_open( 'diag' );
			?>
				<p class="sbr-mt-8"><button type="submit" class="button"><?php esc_html_e( 'Έλεγχος τώρα', 'site-bridge' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/** Diagnostics: array of array( ok|warn|bad, text ). */
	private static function diagnose(): array {
		$out   = array();
		$https = 0 === strpos( home_url( '/' ), 'https://' );
		$out[] = $https ? array( 'ok', __( 'Το site έχει HTTPS.', 'site-bridge' ) ) : array( 'bad', __( 'Το site δεν έχει HTTPS: το Claude και τα sites δεν θα συνδεθούν.', 'site-bridge' ) );
		$out[] = '' !== (string) get_option( 'permalink_structure' ) ? array( 'ok', __( 'Τα permalinks είναι «όμορφα» (χρειάζονται για τις διευθύνσεις του OAuth).', 'site-bridge' ) ) : array( 'bad', __( 'Τα permalinks είναι «Απλά»: διάλεξε άλλη δομή στις Ρυθμίσεις → Μόνιμοι σύνδεσμοι.', 'site-bridge' ) );
		$out[] = function_exists( 'sodium_crypto_sign_detached' ) ? array( 'ok', __( 'Υπογραφές Ed25519 διαθέσιμες.', 'site-bridge' ) ) : array( 'bad', __( 'Λείπουν οι συναρτήσεις sodium.', 'site-bridge' ) );

		$res = wp_remote_get(
			Site_Bridge::rest( 'diag' ),
			array(
				'timeout'   => 10,
				'headers'   => array( 'Authorization' => 'Bearer sbr-diag' ),
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter for loopbacks.
			)
		);
		if ( is_wp_error( $res ) ) {
			/* translators: %s: error message */
			$out[] = array( 'warn', sprintf( __( 'Το site δεν απάντησε σε αίτημα προς τον εαυτό του (%s), οπότε το header Authorization δεν ελέγχθηκε.', 'site-bridge' ), $res->get_error_message() ) );
		} else {
			$d     = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$out[] = is_array( $d ) && ! empty( $d['authorization_header'] )
				? array( 'ok', __( 'Το header Authorization φτάνει στο WordPress.', 'site-bridge' ) )
				: array( 'bad', __( 'Ο server κόβει το header Authorization: το OAuth δεν θα δουλέψει. Ζήτησε από τον host να το περνά στην PHP (π.χ. CGIPassAuth On).', 'site-bridge' ) );
		}

		if ( SBR_Settings::v( 'hub' ) ) {
			$wk = wp_remote_get(
				home_url( '/.well-known/oauth-authorization-server' ),
				array(
					'timeout'   => 10,
					'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter for loopbacks.
				)
			);
			$d     = is_wp_error( $wk ) ? null : json_decode( (string) wp_remote_retrieve_body( $wk ), true );
			$out[] = is_array( $d ) && ( $d['issuer'] ?? '' ) === SBR_OAuth::issuer()
				? array( 'ok', __( 'Τα metadata του OAuth απαντούν στο /.well-known/.', 'site-bridge' ) )
				: array( 'warn', __( 'Το /.well-known/oauth-authorization-server δεν απαντά (ο server το κρατά για τον εαυτό του;). Το Claude θα βρει τα metadata από το 401 του endpoint, αλλά αν η σύνδεση αποτύχει, αυτό είναι το πρώτο που ελέγχεις.', 'site-bridge' ) );
			$out[] = $https || 'local' === wp_get_environment_type() ? array( 'ok', __( 'Το Hub δέχεται συνδέσεις.', 'site-bridge' ) ) : array( 'bad', __( 'Το Hub χρειάζεται HTTPS.', 'site-bridge' ) );
		}

		if ( SBR_Settings::v( 'site' ) ) {
			$out[] = SBR_Settings::run_as_user() ? array( 'ok', __( 'Ο χρήστης εκτέλεσης είναι διαχειριστής.', 'site-bridge' ) ) : array( 'bad', __( 'Δεν έχει οριστεί διαχειριστής για την εκτέλεση των εργαλείων (Πρόσβαση).', 'site-bridge' ) );
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$mods  = wp_is_file_mod_allowed( 'site_bridge' ) && 'direct' === get_filesystem_method();
			$out[] = $mods ? array( 'ok', __( 'Τα plugins και τα θέματα μπορούν να εγκατασταθούν και να ενημερωθούν από μακριά.', 'site-bridge' ) ) : array( 'warn', __( 'Τα plugins και τα θέματα δεν μπορούν να αλλάξουν από μακριά (DISALLOW_FILE_MODS ή ο server θέλει FTP).', 'site-bridge' ) );
			$out[] = SBR_Site::trust() || SBR_Settings::v( 'hub' ) ? array( 'ok', __( 'Το site έχει Hub.', 'site-bridge' ) ) : array( 'warn', __( 'Το site δεν έχει γίνει ακόμα σύζευξη με Hub (Πρόσβαση → Σύζευξη).', 'site-bridge' ) );
		}
		if ( get_option( 'sbr_key_reset' ) ) {
			$out[] = array( 'warn', __( 'Τα κλειδιά ξαναφτιάχτηκαν μετά από αλλαγή των salts: κάνε ξανά τις συζεύξεις.', 'site-bridge' ) );
		}
		return $out;
	}

	/** A write window length for buttons and lists: "30 λεπτά", "3 ώρες". */
	private static function window_length( int $m ): string {
		if ( $m > 60 ) {
			/* translators: %d: hours */
			return sprintf( __( '%d ώρες', 'site-bridge' ), intdiv( $m, 60 ) );
		}
		/* translators: %d: minutes */
		return sprintf( __( '%d λεπτά', 'site-bridge' ), $m );
	}

	/* ----- Write-window schedule (1.12.0) ----- */

	private static function render_schedule(): void {
		$sc    = SBR_Schedule::get();
		$names = SBR_Schedule::day_names();
		?>
		<h2 class="sbr-h2"><?php esc_html_e( 'Ωράριο παραθύρου', 'site-bridge' ); ?></h2>
		<?php self::form_open( 'save_schedule' ); ?>
		<div class="sbr-zone">
			<label class="sbr-check"><input type="checkbox" name="sbr_sched_on" value="1" <?php checked( $sc['on'] ); ?>>
				<strong><?php esc_html_e( 'Αυτόματο ωράριο', 'site-bridge' ); ?></strong></label>
			<p class="description"><?php esc_html_e( 'Το παράθυρο εγγραφής ανοίγει και κλείνει μόνο του τις μέρες και ώρες πιο κάτω. Κάθε συνεχόμενο άνοιγμα κρατά έως 12 ώρες. Όσο είναι ανοιχτό, το site δέχεται αλλαγές και όταν δεν κοιτάς: βάλε μόνο τις ώρες που δουλεύεις. Κλειστό για sites πελατών.', 'site-bridge' ); ?></p>
			<?php if ( ! in_array( SBR_Settings::v( 'level' ), array( 'write', 'admin' ), true ) ) : ?>
				<p class="description sbr-warn"><?php esc_html_e( 'Το επίπεδο του site δεν είναι «Εγγραφή» ή «Διαχείριση»: το ωράριο δεν έχει αποτέλεσμα.', 'site-bridge' ); ?></p>
			<?php endif; ?>
			<table class="widefat sbr-table sbr-sched">
				<thead><tr>
					<th><?php esc_html_e( 'Μέρα', 'site-bridge' ); ?></th>
					<?php for ( $i = 1; $i <= SBR_Schedule::RANGES; $i++ ) : ?>
						<?php /* translators: %d: 1, 2, 3 */ ?>
						<th><?php echo esc_html( sprintf( __( 'Διάστημα %d', 'site-bridge' ), $i ) ); ?></th>
					<?php endfor; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $names as $d => $label ) : ?>
					<tr data-sbr-day="<?php echo esc_attr( $d ); ?>">
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<?php for ( $i = 0; $i < SBR_Schedule::RANGES; $i++ ) : ?>
							<?php $r = $sc['days'][ $d ][ $i ] ?? array( '', '' ); ?>
							<td>
								<input type="time" name="sbr_sched[<?php echo esc_attr( $d ); ?>][<?php echo (int) $i; ?>][0]" value="<?php echo esc_attr( $r[0] ); ?>" aria-label="<?php echo esc_attr( $label . ' ' . __( 'από', 'site-bridge' ) ); ?>">
								–
								<input type="time" name="sbr_sched[<?php echo esc_attr( $d ); ?>][<?php echo (int) $i; ?>][1]" value="<?php echo esc_attr( '24:00' === $r[1] ? '00:00' : $r[1] ); ?>" aria-label="<?php echo esc_attr( $label . ' ' . __( 'έως', 'site-bridge' ) ); ?>">
								<?php self::scope_select( 'sbr_sched[' . $d . '][' . $i . '][2]', (string) ( $r[2] ?? '' ), $label ); ?>
							</td>
						<?php endfor; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="button" class="button" data-sbr-copy-weekdays><?php esc_html_e( 'Αντιγραφή της Δευτέρας σε όλες τις καθημερινές', 'site-bridge' ); ?></button></p>
			<span class="sbr-hint">
				<?php
				/* translators: %s: time zone, e.g. Europe/Athens */
				echo esc_html( sprintf( __( 'Ζώνη ώρας του site: %s. Ένα διάστημα που τελειώνει πριν αρχίσει (22:00–02:00) περνά τα μεσάνυχτα.', 'site-bridge' ), wp_timezone_string() ) );
				?>
			</span>

			<label class="sbr-label" for="sbr_sched_closed"><?php esc_html_e( 'Κλειστές ημερομηνίες (έως 30, μία ανά γραμμή, 25/12/2026 ή 2026-12-25)', 'site-bridge' ); ?></label>
			<textarea id="sbr_sched_closed" name="sbr_sched_closed" class="sbr-lines"><?php echo esc_textarea( implode( "\n", $sc['closed'] ) ); ?></textarea>
			<span class="sbr-hint"><?php esc_html_e( 'Αυτές τις μέρες το ωράριο δεν ανοίγει. Οι περασμένες σβήνονται μόνες τους.', 'site-bridge' ); ?></span>
		</div>
		<p class="sbr-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση ωραρίου', 'site-bridge' ); ?></button></p>
		</form>
		<?php
		self::render_scopes();
	}

	/* ----- Scopes of the write window (1.17.0) ----- */

	/** The «Εύρος» drop-down of one range of the schedule. */
	private static function scope_select( string $name, string $cur, string $day ): void {
		$all = SBR_Scope::all();
		echo '<br><select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $day . ' ' . __( 'εύρος', 'site-bridge' ) ) . '">';
		echo '<option value="">' . esc_html__( 'Πλήρες', 'site-bridge' ) . '</option>';
		foreach ( $all as $id => $sc ) {
			$label = $sc['name'] . ( SBR_Scope::approved( $sc ) ? '' : ' (' . __( 'περιμένει έγκριση', 'site-bridge' ) . ')' );
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $cur, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		if ( '' !== $cur && ! isset( $all[ $cur ] ) ) {
			echo '<option value="" selected>' . esc_html__( 'Πλήρες (το εύρος σβήστηκε)', 'site-bridge' ) . '</option>';
		}
		echo '</select>';
	}

	/** Which ranges of the schedule use a scope: «Δευ 10:30–11:30». */
	private static function scope_ranges( string $id ): string {
		$names = SBR_Schedule::day_names();
		$out   = array();
		foreach ( SBR_Schedule::get()['days'] as $d => $ranges ) {
			foreach ( $ranges as $r ) {
				if ( $id === ( $r[2] ?? '' ) ) {
					$out[] = $names[ $d ] . ' ' . $r[0] . '–' . ( '24:00' === $r[1] ? '00:00' : $r[1] );
				}
			}
		}
		return $out ? implode( ', ', $out ) : '—';
	}

	/** «Προϊόντα, Πολυμέσα · ability book-feed/import · χωρίς διαγραφές · έως 300 εγγραφές». */
	private static function scope_line( array $sc ): string {
		$perm  = array(
			'products' => __( 'Προϊόντα', 'site-bridge' ),
			'orders'   => __( 'Παραγγελίες', 'site-bridge' ),
			'coupons'  => __( 'Κουπόνια', 'site-bridge' ),
			'content'  => __( 'Περιεχόμενο', 'site-bridge' ),
			'media'    => __( 'Πολυμέσα', 'site-bridge' ),
			'cache'    => __( 'Καθαρισμός cache', 'site-bridge' ),
		);
		$parts = array();
		$names = array();
		foreach ( $sc['perms'] as $p ) {
			$names[] = $perm[ $p ] ?? $p;
		}
		if ( $names ) {
			$parts[] = implode( ', ', $names );
		}
		foreach ( $sc['abilities'] as $a ) {
			$parts[] = 'ability ' . $a;
		}
		foreach ( $sc['options'] as $o ) {
			$parts[] = 'option ' . $o;
		}
		$parts[] = $sc['delete'] ? __( 'με διαγραφές', 'site-bridge' ) : __( 'χωρίς διαγραφές', 'site-bridge' );
		/* translators: %d: number of writes */
		$parts[] = sprintf( __( 'έως %d εγγραφές σε κάθε άνοιγμα', 'site-bridge' ), $sc['max'] );
		return implode( ' · ', $parts );
	}

	/** The description of each ability, so the owner sees what it does before approving. */
	private static function scope_abilities( array $sc ): void {
		if ( ! $sc['abilities'] ) {
			return;
		}
		echo '<ul class="sbr-hint">';
		foreach ( $sc['abilities'] as $a ) {
			$ab   = function_exists( 'wp_has_ability' ) && wp_has_ability( $a ) ? wp_get_ability( $a ) : null;
			$desc = $ab && method_exists( $ab, 'get_description' ) ? (string) $ab->get_description() : __( 'Δεν υπάρχει σε αυτό το site.', 'site-bridge' );
			echo '<li><code>' . esc_html( $a ) . '</code>: ' . esc_html( $desc ) . '</li>';
		}
		echo '</ul>';
	}

	private static function render_scopes(): void {
		$all     = SBR_Scope::all();
		$cur     = SBR_Scope::current();
		$edit_id = self::q( 'scope' );
		$edit    = SBR_Scope::valid_id( $edit_id ) && isset( $all[ $edit_id ] ) ? $all[ $edit_id ] : null;
		$names   = SBR_Schedule::day_names();
		?>
		<h2 class="sbr-h2" id="sbr-scopes"><?php esc_html_e( 'Εύρη παραθύρου', 'site-bridge' ); ?></h2>
		<div class="sbr-zone">
			<p class="description"><?php esc_html_e( 'Ένα εύρος περιορίζει τι αλλάζει σε ένα διάστημα του ωραρίου, π.χ. «μόνο προϊόντα» για μια εβδομαδιαία ρουτίνα. Μέσα στο διάστημα κάθε εγγραφή, από όποιον κι αν έρχεται, πρέπει να ανήκει στο εύρος· τα εργαλεία διαχείρισης δεν τρέχουν ποτέ. Τρεις αρνήσεις στο ίδιο άνοιγμα κλείνουν το διάστημα νωρίτερα και σου στέλνουν email. Το χειροκίνητο παράθυρο μένει πάντα πλήρες.', 'site-bridge' ); ?></p>
			<p class="description"><?php esc_html_e( 'Ένα εύρος ισχύει μόνο αφού το εγκρίνεις. Κάθε αλλαγή του τι επιτρέπει θέλει νέα έγκριση· ως τότε το διάστημα ανοίγει πλήρες, όπως πριν. Αν γυρίσεις το Site Bridge σε έκδοση πριν την 1.17.0, τα εύρη αγνοούνται και τα διαστήματα γίνονται πάλι πλήρη.', 'site-bridge' ); ?></p>
			<?php if ( $cur ) : ?>
				<p><span class="sbr-badge sbr-badge--warn">
					<?php
					/* translators: 1: scope name, 2: time */
					echo esc_html( sprintf( __( 'Τώρα ισχύει: %1$s, ως %2$s', 'site-bridge' ), $cur['name'], wp_date( 'H:i', $cur['end'] ) ) );
					?>
				</span>
				<?php
				/* translators: %d: writes left */
				echo ' <span class="sbr-hint">' . esc_html( sprintf( __( 'Απομένουν %d εγγραφές σε αυτό το άνοιγμα.', 'site-bridge' ), SBR_Scope::writes_left( $cur ) ) ) . '</span>';
				?>
				</p>
			<?php elseif ( SBR_Scope::current_pending() ) : ?>
				<p class="description sbr-warn">
					<?php
					/* translators: %s: scope name */
					echo esc_html( sprintf( __( 'Το τρέχον διάστημα έχει το εύρος «%s», που περιμένει έγκριση: ως τότε το παράθυρο είναι πλήρες.', 'site-bridge' ), SBR_Scope::current_pending()['name'] ) );
					?>
				</p>
			<?php endif; ?>

			<?php if ( $all ) : ?>
			<table class="widefat sbr-table">
				<thead><tr>
					<th><?php esc_html_e( 'Εύρος', 'site-bridge' ); ?></th>
					<th><?php esc_html_e( 'Επιτρέπει', 'site-bridge' ); ?></th>
					<th><?php esc_html_e( 'Διαστήματα', 'site-bridge' ); ?></th>
					<th><?php esc_html_e( 'Κατάσταση', 'site-bridge' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $all as $id => $sc ) : ?>
					<?php $ok = SBR_Scope::approved( $sc ); ?>
					<tr>
						<td><strong><?php echo esc_html( $sc['name'] ); ?></strong>
							<?php if ( 'claude' === $sc['source'] ) : ?>
								<br><span class="sbr-hint"><?php esc_html_e( 'Πρόταση του Claude', 'site-bridge' ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $sc['note'] ) : ?>
								<br><span class="sbr-hint"><?php echo esc_html( $sc['note'] ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( self::scope_line( $sc ) ); ?><?php self::scope_abilities( $sc ); ?></td>
						<td><?php echo esc_html( self::scope_ranges( $id ) ); ?>
							<?php if ( $sc['range'] ) : ?>
								<br><span class="sbr-hint">
								<?php
								$days = implode( ', ', array_map( static function ( $d ) use ( $names ) { return $names[ (string) $d ]; }, $sc['range']['days'] ) );
								/* translators: 1: days, 2: from, 3: to */
								echo esc_html( sprintf( __( 'Προτεινόμενο: %1$s %2$s–%3$s', 'site-bridge' ), $days, $sc['range']['from'], $sc['range']['to'] ) );
								?>
								</span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $ok ) : ?>
								<span class="sbr-badge sbr-badge--ok"><?php esc_html_e( 'Εγκεκριμένο', 'site-bridge' ); ?></span>
								<br><span class="sbr-hint"><?php echo esc_html( $sc['approved_by'] . ' · ' . self::when( $sc['approved_at'] ) ); ?></span>
							<?php else : ?>
								<span class="sbr-badge sbr-badge--warn"><?php esc_html_e( 'Περιμένει έγκριση', 'site-bridge' ); ?></span>
								<?php if ( $sc['expires'] ) : ?>
									<?php /* translators: %s: date */ ?>
									<br><span class="sbr-hint"><?php echo esc_html( sprintf( __( 'Λήγει %s', 'site-bridge' ), self::when( $sc['expires'] ) ) ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( ! $ok ) : ?>
								<?php self::form_open( 'scope_approve' ); ?>
									<input type="hidden" name="sbr_scope" value="<?php echo esc_attr( $id ); ?>">
									<?php if ( $sc['range'] ) : ?>
										<label class="sbr-check"><input type="checkbox" name="sbr_scope_add" value="1" checked> <?php esc_html_e( 'Πρόσθεσε και το διάστημα στο ωράριο', 'site-bridge' ); ?></label>
									<?php endif; ?>
									<button type="submit" class="button button-primary"><?php esc_html_e( 'Έγκριση', 'site-bridge' ); ?></button>
								</form>
							<?php endif; ?>
							<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'access', 'scope' => $id ), admin_url( 'admin.php' ) ) . '#sbr-scope-form' ); ?>"><?php esc_html_e( 'Επεξεργασία', 'site-bridge' ); ?></a>
							<?php self::form_open( 'scope_delete' ); ?>
								<input type="hidden" name="sbr_scope" value="<?php echo esc_attr( $id ); ?>">
								<button type="submit" class="button"><?php echo esc_html( $ok ? __( 'Διαγραφή', 'site-bridge' ) : __( 'Απόρριψη', 'site-bridge' ) ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php else : ?>
				<p><?php esc_html_e( 'Δεν υπάρχουν εύρη ακόμα. Όλα τα διαστήματα είναι πλήρη.', 'site-bridge' ); ?></p>
			<?php endif; ?>
		</div>

		<?php self::form_open( 'scope_save' ); ?>
		<h3 class="sbr-h2" id="sbr-scope-form"><?php echo esc_html( $edit ? __( 'Επεξεργασία εύρους', 'site-bridge' ) : __( 'Νέο εύρος', 'site-bridge' ) ); ?></h3>
		<div class="sbr-zone">
			<input type="hidden" name="sbr_scope" value="<?php echo esc_attr( $edit ? $edit_id : '' ); ?>">
			<label class="sbr-label" for="sbr_scope_name"><?php esc_html_e( 'Όνομα', 'site-bridge' ); ?></label>
			<input type="text" id="sbr_scope_name" name="sbr_scope_name" maxlength="60" class="regular-text" value="<?php echo esc_attr( $edit ? $edit['name'] : '' ); ?>">
			<fieldset>
				<legend class="sbr-label"><?php esc_html_e( 'Τι επιτρέπει', 'site-bridge' ); ?></legend>
				<?php
				$perm_help = array(
					'products' => __( 'Προϊόντα: προϊόντα, παραλλαγές, κατηγορίες και ετικέτες προϊόντων', 'site-bridge' ),
					'orders'   => __( 'Παραγγελίες: παραγγελίες, σημειώσεις, επιστροφές χρημάτων', 'site-bridge' ),
					'coupons'  => __( 'Κουπόνια', 'site-bridge' ),
					'content'  => __( 'Περιεχόμενο: άρθρα, σελίδες, όροι, σχόλια, μενού', 'site-bridge' ),
					'media'    => __( 'Πολυμέσα: ανέβασμα αρχείων και βιβλιοθήκη πολυμέσων', 'site-bridge' ),
					'cache'    => __( 'Καθαρισμός cache', 'site-bridge' ),
				);
				foreach ( SBR_Scope::PERMS as $p ) :
					?>
					<label class="sbr-check"><input type="checkbox" name="sbr_scope_perms[]" value="<?php echo esc_attr( $p ); ?>" <?php checked( $edit && in_array( $p, $edit['perms'], true ) ); ?>> <?php echo esc_html( $perm_help[ $p ] ); ?></label><br>
				<?php endforeach; ?>
				<label class="sbr-check"><input type="checkbox" name="sbr_scope_delete" value="1" <?php checked( $edit && $edit['delete'] ); ?>> <?php esc_html_e( 'Επιτρέπονται διαγραφές (DELETE και force)', 'site-bridge' ); ?></label>
			</fieldset>
			<label class="sbr-label" for="sbr_scope_abilities"><?php esc_html_e( 'Abilities (ακριβές όνομα, ένα ανά γραμμή, έως 20)', 'site-bridge' ); ?></label>
			<textarea id="sbr_scope_abilities" name="sbr_scope_abilities" class="sbr-lines"><?php echo esc_textarea( $edit ? implode( "\n", $edit['abilities'] ) : '' ); ?></textarea>
			<label class="sbr-label" for="sbr_scope_options"><?php esc_html_e( 'Options για option_set (ακριβές όνομα, ένα ανά γραμμή, έως 20)', 'site-bridge' ); ?></label>
			<textarea id="sbr_scope_options" name="sbr_scope_options" class="sbr-lines"><?php echo esc_textarea( $edit ? implode( "\n", $edit['options'] ) : '' ); ?></textarea>
			<label class="sbr-label" for="sbr_scope_max"><?php esc_html_e( 'Έως πόσες εγγραφές σε κάθε άνοιγμα (1–2000)', 'site-bridge' ); ?></label>
			<input type="number" id="sbr_scope_max" name="sbr_scope_max" min="1" max="<?php echo (int) SBR_Scope::MAX_WRITES; ?>" value="<?php echo (int) ( $edit ? $edit['max'] : SBR_Scope::DEF_WRITES ); ?>">
			<span class="sbr-hint"><?php esc_html_e( 'Μετά, οι εγγραφές απορρίπτονται ως το επόμενο άνοιγμα. Διάλεξε το εύρος σε ένα διάστημα του ωραρίου πιο πάνω.', 'site-bridge' ); ?></span>
		</div>
		<p class="sbr-submit">
			<button type="submit" name="sbr_scope_approve" value="1" class="button button-primary"><?php esc_html_e( 'Αποθήκευση και έγκριση', 'site-bridge' ); ?></button>
			<button type="submit" class="button"><?php esc_html_e( 'Αποθήκευση χωρίς έγκριση', 'site-bridge' ); ?></button>
			<?php if ( $edit ) : ?>
				<a class="button-link" href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'access' ), admin_url( 'admin.php' ) ) . '#sbr-scopes' ); ?>"><?php esc_html_e( 'Νέο εύρος', 'site-bridge' ); ?></a>
			<?php endif; ?>
		</p>
		</form>
		<?php
	}

	/* ----- Access (Site role) ----- */

	private static function render_access(): void {
		$s = SBR_Settings::get();
		if ( ! $s['site'] ) {
			echo '<div class="sbr-zone"><p>' . esc_html__( 'Ο ρόλος Site είναι κλειστός. Άνοιξέ τον στην Επισκόπηση για να μπορεί το Claude να δουλέψει σε αυτό το site.', 'site-bridge' ) . '</p></div>';
		}
		$until = SBR_Settings::window_until();
		?>
		<h2 class="sbr-h2"><?php esc_html_e( 'Παράθυρο εγγραφής', 'site-bridge' ); ?></h2>
		<div class="sbr-zone">
			<p>
				<?php
				if ( $until ) {
					/* translators: %s: time */
					echo '<span class="sbr-badge sbr-badge--warn">' . esc_html( sprintf( __( 'Ανοιχτό ως %s', 'site-bridge' ), wp_date( 'H:i', $until ) ) ) . '</span>';
					if ( 'schedule' === SBR_Settings::window_source() ) {
						echo ' <span class="sbr-badge sbr-badge--muted">' . esc_html__( 'ωράριο', 'site-bridge' ) . '</span>';
					}
				} else {
					echo '<span class="sbr-badge sbr-badge--ok">' . esc_html__( 'Κλειστό', 'site-bridge' ) . '</span>';
				}
				if ( SBR_Schedule::paused_until() ) {
					/* translators: %s: time */
					echo ' <span class="sbr-hint">' . esc_html( sprintf( __( 'Το ωράριο είναι σε παύση ως %s.', 'site-bridge' ), wp_date( 'H:i', SBR_Schedule::paused_until() ) ) ) . '</span>';
				}
				if ( SBR_Schedule::next_open() ) {
					/* translators: %s: day and time, e.g. Τρι 09:00 */
					echo ' <span class="sbr-hint">' . esc_html( sprintf( __( 'Επόμενο άνοιγμα από το ωράριο: %s', 'site-bridge' ), SBR_Schedule::label( SBR_Schedule::next_open() ) ) ) . '</span>';
				}
				?>
			</p>
			<p class="description"><?php esc_html_e( 'Τα εργαλεία εγγραφής και διαχείρισης δουλεύουν μόνο όσο είναι ανοιχτό, και μόνο αν το επιτρέπει το επίπεδο πιο κάτω. Κλείνει μόνο του.', 'site-bridge' ); ?></p>
			<?php if ( SBR_Schedule::open_until() ) : ?>
				<p class="description"><?php esc_html_e( 'Το «Κλείσιμο τώρα» μέσα στο ωράριο κλείνει μόνο το τρέχον διάστημα· το επόμενο ανοίγει κανονικά.', 'site-bridge' ); ?></p>
			<?php endif; ?>
			<div class="sbr-window">
				<?php foreach ( SBR_Settings::WINDOW_MINUTES as $m ) : ?>
					<?php self::form_open( 'window_open' ); ?>
						<input type="hidden" name="sbr_minutes" value="<?php echo (int) $m; ?>">
						<button type="submit" class="button"><?php
							/* translators: %s: length, e.g. "30 minutes" */
							echo esc_html( sprintf( __( 'Άνοιγμα για %s', 'site-bridge' ), self::window_length( $m ) ) );
						?></button>
					</form>
				<?php endforeach; ?>
				<?php if ( $until ) : ?>
					<?php self::form_open( 'window_close' ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Κλείσιμο τώρα', 'site-bridge' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div>

		<?php self::render_schedule(); ?>

		<?php self::form_open( 'save_access' ); ?>
		<h2 class="sbr-h2"><?php esc_html_e( 'Επίπεδο', 'site-bridge' ); ?></h2>
		<div class="sbr-zone sbr-levels">
			<?php
			$levels = array(
				'off'   => array( __( 'Κλειστό', 'site-bridge' ), __( 'Κανένα εργαλείο δεν δουλεύει.', 'site-bridge' ) ),
				'read'  => array( __( 'Ανάγνωση', 'site-bridge' ), __( 'Μόνο ανάγνωση: ρυθμίσεις, βάση (SELECT), REST GET, σελίδες, αρχεία κώδικα, logs. Η σωστή επιλογή για sites πελατών.', 'site-bridge' ) ),
				'write' => array( __( 'Εγγραφή', 'site-bridge' ), __( 'Και αλλαγές περιεχομένου: REST εγγραφές (προϊόντα, σελίδες…), options, πολυμέσα, caches. Μόνο με ανοιχτό παράθυρο.', 'site-bridge' ) ),
				'admin' => array( __( 'Διαχείριση', 'site-bridge' ), __( 'Και plugins / θέματα: εγκατάσταση, ενεργοποίηση, ενημέρωση, κανάλι Noxpress. Μόνο με ανοιχτό παράθυρο.', 'site-bridge' ) ),
			);
			foreach ( $levels as $k => $l ) {
				echo '<label><input type="radio" name="sbr_level" value="' . esc_attr( $k ) . '" ' . checked( $s['level'], $k, false ) . '> <strong>' . esc_html( $l[0] ) . '</strong><span class="sbr-hint">' . esc_html( $l[1] ) . '</span></label>';
			}
			?>
			<label class="sbr-check sbr-mt-8"><input type="checkbox" name="sbr_remote_window" value="1" <?php checked( $s['remote_window'] ); ?>>
				<?php esc_html_e( 'Το Hub μπορεί να ανοίξει το παράθυρο εγγραφής αυτού του site (κλειστό για sites πελατών)', 'site-bridge' ); ?></label>
			<label class="sbr-check sbr-mt-8"><input type="checkbox" name="sbr_nowin" value="1" <?php checked( $s['nowin'] ); ?>>
				<?php esc_html_e( 'Χωρίς παράθυρο για abilities που μόνο προσθέτουν κάτι σε αναμονή', 'site-bridge' ); ?></label>
			<span class="sbr-hint">
				<?php
				/* translators: %s: list of ability names */
				echo esc_html( sprintf( __( 'Με επίπεδο «Εγγραφή» ή πάνω, αυτές τρέχουν και με κλειστό παράθυρο, για μια καθημερινή ρουτίνα: %s. Ό,τι προσθέτουν περιμένει εσένα στο site (π.χ. το «Δημοσιεύτηκε» του Broadcast). Κλειστό για sites πελατών.', 'site-bridge' ), implode( ', ', SBR_Site::NO_WINDOW ) ) );
				?>
			</span>
			<label class="sbr-check sbr-mt-8"><input type="checkbox" name="sbr_widgets" value="1" <?php checked( $s['widgets'] ); ?>>
				<?php esc_html_e( 'Widgets: το rest_write αλλάζει widgets και sidebars', 'site-bridge' ); ?></label>
			<span class="sbr-hint"><?php esc_html_e( 'Με επίπεδο «Εγγραφή» ή πάνω και ανοιχτό παράθυρο: ένα widget ή ένα sidebar ανά κλήση, χωρίς κρυμμένες τιμές (***) και με το φίλτρο HTML ενός συντάκτη. Η προηγούμενη κατάσταση μένει στο ιστορικό. Η διάταξη του θέματος (Customizer) δεν αλλάζει. Κλειστό για sites πελατών.', 'site-bridge' ); ?></span>
		</div>

		<h2 class="sbr-h2"><?php esc_html_e( 'Εκτέλεση και προστασία', 'site-bridge' ); ?></h2>
		<div class="sbr-zone">
			<label class="sbr-label" for="sbr_run_as"><?php esc_html_e( 'Χρήστης εκτέλεσης', 'site-bridge' ); ?></label>
			<select id="sbr_run_as" name="sbr_run_as">
				<option value="0">—</option>
				<?php
				foreach ( get_users( array( 'role' => 'administrator', 'number' => 100, 'orderby' => 'login' ) ) as $u ) {
					echo '<option value="' . (int) $u->ID . '" ' . selected( $s['run_as'], $u->ID, false ) . '>' . esc_html( $u->user_login . ' (' . $u->display_name . ')' ) . '</option>';
				}
				?>
			</select>
			<span class="sbr-hint"><?php esc_html_e( 'Τα εργαλεία τρέχουν ως αυτός ο διαχειριστής: τα δικαιώματά του ισχύουν και το όνομά του φαίνεται στις αλλαγές.', 'site-bridge' ); ?></span>

			<label class="sbr-check sbr-mt-8"><input type="checkbox" name="sbr_pii_mask" value="1" <?php checked( $s['pii_mask'] ); ?>>
				<?php esc_html_e( 'Μάσκα σε προσωπικά δεδομένα (email, τηλέφωνο, διεύθυνση, ΤΚ, IP) σε κάθε αποτέλεσμα', 'site-bridge' ); ?></label>
			<label class="sbr-check"><input type="checkbox" name="sbr_email_admin" value="1" <?php checked( $s['email_admin'] ); ?>>
				<?php esc_html_e( 'Email στη διεύθυνση διαχειριστή μετά από κάθε εργαλείο διαχείρισης (plugins, θέματα, κανάλι)', 'site-bridge' ); ?></label>
			<label class="sbr-check"><input type="checkbox" name="sbr_window_email" value="1" <?php checked( $s['window_email'] ); ?>>
				<?php esc_html_e( 'Email στη διεύθυνση διαχειριστή για κάθε αλλαγή του παραθύρου εγγραφής (άνοιγμα, κλείσιμο, παύση, ωράριο)', 'site-bridge' ); ?></label>

			<label class="sbr-label" for="sbr_site_ips"><?php esc_html_e( 'IP που δέχεται το site (μία ανά γραμμή, CIDR)', 'site-bridge' ); ?></label>
			<textarea id="sbr_site_ips" name="sbr_site_ips" class="sbr-lines"><?php echo esc_textarea( $s['site_ips'] ); ?></textarea>
			<span class="sbr-hint"><?php esc_html_e( 'Κενό = κάθε IP (οι υπογραφές μένουν υποχρεωτικές). Βάλε μόνο την IP του Hub αν τη γνωρίζεις· μια λάθος IP κλειδώνει έξω το Hub.', 'site-bridge' ); ?></span>

			<label class="sbr-label" for="sbr_zip_hosts"><?php esc_html_e( 'Από πού επιτρέπεται εγκατάσταση plugin με zip (προθέματα URL)', 'site-bridge' ); ?></label>
			<textarea id="sbr_zip_hosts" name="sbr_zip_hosts" class="sbr-lines"><?php echo esc_textarea( $s['zip_hosts'] ); ?></textarea>
		</div>
		<p class="sbr-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση', 'site-bridge' ); ?></button></p>
		</form>

		<h2 class="sbr-h2"><?php esc_html_e( 'Σύζευξη με Hub', 'site-bridge' ); ?></h2>
		<div class="sbr-zone">
			<?php
			$trust = SBR_Site::trust();
			if ( $trust ) {
				/* translators: 1: hub URL, 2: key id, 3: site id, 4: date */
				echo '<p>' . esc_html( sprintf( __( 'Συνδεδεμένο με το Hub %1$s (κλειδί %2$s) ως «%3$s» από %4$s.', 'site-bridge' ), $trust['hub_url'], $trust['hub_id'], $trust['site_id'], self::when( (int) $trust['paired'] ) ) ) . '</p>';
				$seen = (int) get_option( 'sbr_hub_seen', 0 );
				/* translators: %s: date */
				echo '<p class="description">' . esc_html( sprintf( __( 'Τελευταίο αίτημα από το Hub: %s', 'site-bridge' ), self::when( $seen ) ) ) . '</p>';
				self::form_open( 'forget_hub' );
				echo '<p><button type="submit" class="button" data-sbr-confirm="' . esc_attr__( 'Να ξεχάσει το site αυτό το Hub; Το Claude δεν θα φτάνει πια εδώ μέχρι νέα σύζευξη.', 'site-bridge' ) . '">' . esc_html__( 'Αποσύνδεση από το Hub', 'site-bridge' ) . '</button></p></form>';
			} elseif ( SBR_Settings::v( 'hub' ) ) {
				echo '<p class="description">' . esc_html__( 'Αυτό το site είναι και Hub: φαίνεται αυτόματα στη λίστα των sites του, χωρίς σύζευξη.', 'site-bridge' ) . '</p>';
			} else {
				echo '<p class="description">' . esc_html__( 'Το site δεν έχει Hub ακόμα.', 'site-bridge' ) . '</p>';
			}
			$code = self::show_get( 'sbr_pair_show_' );
			if ( is_string( $code ) && '' !== $code ) {
				echo '<p>' . esc_html__( 'Αντέγραψε τον κωδικό στο Hub (Sites → Προσθήκη site). Ισχύει 15 λεπτά και μία φορά:', 'site-bridge' ) . '</p>';
				echo '<textarea id="sbr-pair-code" class="sbr-code" readonly>' . esc_textarea( $code ) . '</textarea>';
				echo '<p><button type="button" class="button" data-sbr-copy="sbr-pair-code">' . esc_html__( 'Αντιγραφή', 'site-bridge' ) . '</button></p>';
			}
			if ( $s['site'] ) {
				self::form_open( 'pair_code' );
				echo '<p><button type="submit" class="button">' . esc_html__( 'Νέος κωδικός σύζευξης', 'site-bridge' ) . '</button></p></form>';
			}
			?>
		</div>
		<?php
	}

	/* ----- Sites (Hub role) ----- */

	private static function render_sites(): void {
		$sites = SBR_Hub::sites();
		?>
		<h2 class="sbr-h2"><?php esc_html_e( 'Sites', 'site-bridge' ); ?></h2>
		<table class="widefat sbr-table">
			<thead><tr>
				<th><?php esc_html_e( 'Id', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Site', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Επίπεδο', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Παράθυρο', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Τελευταία επαφή', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Ενέργειες', 'site-bridge' ); ?></th>
			</tr></thead>
			<tbody>
			<?php
			if ( ! $sites ) {
				echo '<tr><td colspan="6" class="sbr-empty">' . esc_html__( 'Κανένα site ακόμα. Πρόσθεσε ένα με κωδικό σύζευξης, ή άνοιξε τον ρόλο Site σε αυτό το site.', 'site-bridge' ) . '</td></tr>';
			}
			foreach ( $sites as $id => $site ) {
				$st = ! empty( $site['self'] ) ? SBR_Site::status() : (array) ( $site['status'] ?? array() );
				$w  = (int) ( $st['window_until'] ?? 0 );
				echo '<tr><td><code>' . esc_html( $id ) . '</code></td>';
				echo '<td>' . esc_html( (string) $site['label'] ) . '<br><span class="sbr-hint">' . esc_html( preg_replace( '#/wp-json/site-bridge/v1/?$#', '/', (string) $site['url'] ) ) . '</span>';
				if ( ! empty( $site['self'] ) ) {
					echo ' <span class="sbr-badge sbr-badge--muted">' . esc_html__( 'αυτό το site', 'site-bridge' ) . '</span>';
				}
				echo '</td><td>' . esc_html( (string) ( $st['level'] ?? '—' ) ) . '</td>';
				/* translators: %s: time */
				echo '<td>' . ( $w > time() ? esc_html( sprintf( __( 'ανοιχτό ως %s', 'site-bridge' ), wp_date( 'H:i', $w ) ) ) : esc_html__( 'κλειστό', 'site-bridge' ) );
				if ( $w > time() && 'schedule' === ( $st['window_source'] ?? '' ) ) {
					echo ' <span class="sbr-badge sbr-badge--muted">' . esc_html__( 'ωράριο', 'site-bridge' ) . '</span>';
				}
				// 1.17.0: the scope in force and the proposals waiting.
				if ( $w > time() && ! empty( $st['scope']['name'] ) ) {
					/* translators: %s: scope name */
					echo '<br><span class="sbr-hint">' . esc_html( sprintf( __( 'Εύρος: %s', 'site-bridge' ), (string) $st['scope']['name'] ) ) . '</span>';
				}
				if ( ! empty( $st['scope_requests'] ) && is_array( $st['scope_requests'] ) ) {
					/* translators: %d: number of proposals */
					echo '<br><span class="sbr-hint sbr-warn">' . esc_html( sprintf( __( 'Προτάσεις εύρους σε αναμονή: %d (εγκρίνονται στο site ή στην εφαρμογή)', 'site-bridge' ), count( $st['scope_requests'] ) ) ) . '</span>';
				}
				if ( ! empty( $st['schedule_on'] ) && ! empty( $st['next_open'] ) && (int) $st['next_open'] > time() ) {
					/* translators: %s: day and time, e.g. Τρι 09:00 */
					echo '<br><span class="sbr-hint">' . esc_html( sprintf( __( 'Επόμενο: %s', 'site-bridge' ), SBR_Schedule::label( (int) $st['next_open'] ) ) ) . '</span>';
				}
				echo '</td>';
				echo '<td>' . esc_html( ! empty( $site['self'] ) ? '—' : self::when( (int) ( $site['last_seen'] ?? 0 ) ) ) . '</td><td>';
				if ( empty( $site['self'] ) ) {
					self::form_open( 'site_refresh', 'sbr-inline-form' );
					echo '<input type="hidden" name="sbr_site_id" value="' . esc_attr( $id ) . '"><button type="submit" class="button">' . esc_html__( 'Έλεγχος', 'site-bridge' ) . '</button></form>';
				}
				if ( ! empty( $site['self'] ) || ! empty( $st['remote_window'] ) ) {
					self::form_open( $w > time() ? 'site_window_close' : 'site_window_open', 'sbr-inline-form' );
					echo '<input type="hidden" name="sbr_site_id" value="' . esc_attr( $id ) . '">';
					if ( $w > time() ) {
						echo '<button type="submit" class="button">' . esc_html__( 'Κλείσιμο παραθύρου', 'site-bridge' ) . '</button></form>';
					} else {
						echo '<select name="sbr_minutes" aria-label="' . esc_attr__( 'Διάρκεια παραθύρου', 'site-bridge' ) . '">';
						foreach ( SBR_Settings::WINDOW_MINUTES as $m ) {
							echo '<option value="' . (int) $m . '"' . selected( 30, $m, false ) . '>' . esc_html( self::window_length( $m ) ) . '</option>';
						}
						echo '</select> <button type="submit" class="button">' . esc_html__( 'Άνοιγμα παραθύρου', 'site-bridge' ) . '</button></form>';
					}
				}
				if ( empty( $site['self'] ) ) {
					self::form_open( 'site_remove', 'sbr-inline-form' );
					echo '<input type="hidden" name="sbr_site_id" value="' . esc_attr( $id ) . '"><button type="submit" class="button" data-sbr-confirm="' . esc_attr__( 'Να αφαιρεθεί το site; Θα χρειαστεί νέα σύζευξη για να επιστρέψει.', 'site-bridge' ) . '">' . esc_html__( 'Αφαίρεση', 'site-bridge' ) . '</button></form>';
				}
				echo '</td></tr>';
			}
			?>
			</tbody>
		</table>

		<h2 class="sbr-h2"><?php esc_html_e( 'Προσθήκη site', 'site-bridge' ); ?></h2>
		<div class="sbr-zone">
			<p class="description"><?php esc_html_e( 'Στο άλλο site: εγκατάσταση του Site Bridge, ρόλος Site, επίπεδο στην Πρόσβαση, και «Νέος κωδικός σύζευξης». Επικόλλησε τον κωδικό εδώ.', 'site-bridge' ); ?></p>
			<?php self::form_open( 'site_add' ); ?>
				<label class="sbr-label" for="sbr_code"><?php esc_html_e( 'Κωδικός σύζευξης', 'site-bridge' ); ?></label>
				<textarea id="sbr_code" name="sbr_code" class="sbr-code" required></textarea>
				<label class="sbr-label" for="sbr_label"><?php esc_html_e( 'Όνομα (προαιρετικό, γίνεται και το id)', 'site-bridge' ); ?></label>
				<input type="text" id="sbr_label" name="sbr_label" class="sbr-wide" maxlength="60">
				<p class="sbr-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Σύζευξη', 'site-bridge' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/* ----- Connections (Hub role) ----- */

	private static function render_connections(): void {
		$s      = SBR_Settings::get();
		$grants = SBR_OAuth::grants();
		$now    = time();
		?>
		<h2 class="sbr-h2"><?php esc_html_e( 'Συνδέσεις', 'site-bridge' ); ?></h2>
		<table class="widefat sbr-table">
			<thead><tr>
				<th>#</th>
				<th><?php esc_html_e( 'Client', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Scopes', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Sites', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Εγκρίθηκε', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Λήγει', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Τελευταία χρήση', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Κλήσεις', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Κατάσταση', 'site-bridge' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php
			if ( ! $grants ) {
				echo '<tr><td colspan="10" class="sbr-empty">' . esc_html__( 'Καμία σύνδεση ακόμα.', 'site-bridge' ) . '</td></tr>';
			}
			foreach ( $grants as $g ) {
				$active = ! (int) $g['revoked'] && (int) $g['consent_exp'] > $now && (int) $g['refresh_exp'] > $now;
				$sites  = json_decode( (string) $g['sites'], true );
				$sites  = is_array( $sites ) ? $sites : array();
				echo '<tr><td>' . (int) $g['id'] . '</td>';
				echo '<td>' . esc_html( (string) $g['client_name'] ) . '<br><span class="sbr-hint">' . esc_html( (string) $g['client_id'] ) . '</span></td>';
				echo '<td>' . esc_html( (string) $g['scope'] ) . '</td>';
				echo '<td>' . esc_html( in_array( '*', $sites, true ) ? __( 'όλα, και όσα προστεθούν', 'site-bridge' ) : implode( ', ', $sites ) ) . '</td>';
				echo '<td>' . esc_html( self::when( (int) $g['created'] ) ) . '</td>';
				echo '<td>' . esc_html( self::when( (int) $g['consent_exp'] ) ) . '</td>';
				echo '<td>' . esc_html( self::when( (int) $g['last_used'] ) ) . '</td>';
				echo '<td>' . (int) $g['uses'] . '</td>';
				echo '<td>' . ( $active ? '<span class="sbr-badge sbr-badge--ok">' . esc_html__( 'ενεργή', 'site-bridge' ) . '</span>' : '<span class="sbr-badge sbr-badge--muted">' . esc_html__( 'έληξε / ανακλήθηκε', 'site-bridge' ) . '</span>' ) . '</td><td>';
				if ( $active ) {
					self::form_open( 'revoke', 'sbr-inline-form' );
					echo '<input type="hidden" name="sbr_grant" value="' . (int) $g['id'] . '"><button type="submit" class="button" data-sbr-confirm="' . esc_attr__( 'Να ανακληθεί η σύνδεση; Το Claude θα πρέπει να συνδεθεί ξανά.', 'site-bridge' ) . '">' . esc_html__( 'Ανάκληση', 'site-bridge' ) . '</button></form>';
				}
				echo '</td></tr>';
			}
			?>
			</tbody>
		</table>

		<h2 class="sbr-h2"><?php esc_html_e( 'Kill switch', 'site-bridge' ); ?></h2>
		<div class="sbr-zone sbr-danger-zone">
			<p class="description"><?php esc_html_e( 'Τερματίζει αμέσως κάθε σύνδεση. Για να κλείσει και το endpoint, σβήσε τον ρόλο Hub ή βάλε define( \'SBR_DISABLE\', true ); στο wp-config.php.', 'site-bridge' ); ?></p>
			<?php self::form_open( 'revoke_all' ); ?>
				<button type="submit" class="button" data-sbr-confirm="<?php esc_attr_e( 'Να τερματιστούν ΟΛΕΣ οι συνδέσεις;', 'site-bridge' ); ?>"><?php esc_html_e( 'Ανάκληση όλων', 'site-bridge' ); ?></button>
			</form>
		</div>

		<?php self::form_open( 'save_conn' ); ?>
		<h2 class="sbr-h2"><?php esc_html_e( 'Ρυθμίσεις του Hub', 'site-bridge' ); ?></h2>
		<div class="sbr-zone">
			<label class="sbr-label" for="sbr_clients"><?php esc_html_e( 'Clients που επιτρέπονται (προθέματα του client_id)', 'site-bridge' ); ?></label>
			<textarea id="sbr_clients" name="sbr_clients" class="sbr-lines"><?php echo esc_textarea( $s['clients'] ); ?></textarea>
			<span class="sbr-hint"><?php esc_html_e( 'Το Claude ταυτοποιείται με έγγραφο στο claude.ai (CIMD). Οι διευθύνσεις επιστροφής πρέπει να είναι σε αυτά τα hosts ή τοπικές (Claude Code).', 'site-bridge' ); ?></span>

			<label class="sbr-check sbr-mt-8"><input type="checkbox" name="sbr_dcr" value="1" <?php checked( $s['dcr'] ); ?>>
				<?php esc_html_e( 'Δυναμική εγγραφή clients (DCR). Κλειστή, εκτός αν ένας client δεν υποστηρίζει CIMD.', 'site-bridge' ); ?></label>

			<div class="sbr-grid sbr-mt-8">
				<div><label class="sbr-label" for="sbr_rate_min"><?php esc_html_e( 'Κλήσεις ανά λεπτό ανά σύνδεση', 'site-bridge' ); ?></label>
					<input type="number" id="sbr_rate_min" name="sbr_rate_min" min="1" max="2000" value="<?php echo (int) $s['rate_min']; ?>"></div>
				<div><label class="sbr-label" for="sbr_rate_day"><?php esc_html_e( 'Κλήσεις ανά ημέρα ανά σύνδεση', 'site-bridge' ); ?></label>
					<input type="number" id="sbr_rate_day" name="sbr_rate_day" min="1" max="1000000" value="<?php echo (int) $s['rate_day']; ?>"></div>
				<div><label class="sbr-label" for="sbr_log_days"><?php esc_html_e( 'Ημέρες ιστορικού', 'site-bridge' ); ?></label>
					<input type="number" id="sbr_log_days" name="sbr_log_days" min="1" max="3650" value="<?php echo (int) $s['log_days']; ?>"></div>
			</div>

			<label class="sbr-label" for="sbr_hub_ips"><?php esc_html_e( 'IP που δέχεται το endpoint MCP (μία ανά γραμμή, CIDR)', 'site-bridge' ); ?></label>
			<textarea id="sbr_hub_ips" name="sbr_hub_ips" class="sbr-lines"><?php echo esc_textarea( $s['hub_ips'] ); ?></textarea>
			<span class="sbr-hint"><?php esc_html_e( 'Κενό = κάθε IP. Το Claude καλεί από 160.79.104.0/21· το Claude Code από τη δική σου IP.', 'site-bridge' ); ?></span>
		</div>
		<p class="sbr-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση', 'site-bridge' ); ?></button></p>
		</form>
		<?php
	}

	/* ----- App (Hub role) ----- */

	private static function render_app(): void {
		$s       = SBR_Settings::get();
		$devices = SBR_App::devices();
		$code    = self::show_get( 'sbr_app_code_' );
		?>
		<h2 class="sbr-h2"><?php esc_html_e( 'Εφαρμογή Android', 'site-bridge' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Η εφαρμογή Site Bridge ανοίγει και κλείνει το παράθυρο εγγραφής των sites αυτού του Hub από το κινητό, και δείχνει το ιστορικό. Τίποτα άλλο. Βλέπει μόνο sites με επίπεδο Εγγραφή ή Διαχείριση, και ανοίγει παράθυρο μόνο όπου το site το επιτρέπει στο Hub.', 'site-bridge' ); ?></p>
		<p class="description"><?php esc_html_e( 'Κάθε κινητό έχει δικά του κλειδιά, που δεν φεύγουν ποτέ από αυτό. Το άνοιγμα θέλει δαχτυλικό αποτύπωμα (ή το PIN του κινητού) κάθε φορά.', 'site-bridge' ); ?></p>
		<?php if ( ! SBR_App::supported() ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'Η PHP αυτού του server δεν έχει το openssl με καμπύλες EC: η εφαρμογή δεν μπορεί να συνδεθεί εδώ.', 'site-bridge' ); ?></p></div>
		<?php endif; ?>
		<div class="sbr-zone">
			<?php self::form_open( 'save_app' ); ?>
				<label class="sbr-check"><input type="checkbox" name="sbr_app" value="1" <?php checked( $s['app'] ); ?>>
					<strong><?php esc_html_e( 'Η εφαρμογή μπορεί να συνδεθεί σε αυτό το Hub', 'site-bridge' ); ?></strong></label>
				<label class="sbr-check"><input type="checkbox" name="sbr_app_email" value="1" <?php checked( $s['app_email'] ); ?>>
					<?php esc_html_e( 'Email στον διαχειριστή σε κάθε άνοιγμα παραθύρου από την εφαρμογή', 'site-bridge' ); ?></label>
				<p class="sbr-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση', 'site-bridge' ); ?></button></p>
			</form>
		</div>

		<?php if ( $s['app'] ) : ?>
			<h2 class="sbr-h2"><?php esc_html_e( 'Σύνδεση κινητού', 'site-bridge' ); ?></h2>
			<div class="sbr-zone">
				<ol class="sbr-steps">
					<li><?php
						/* translators: %s: link to the releases */
						printf( esc_html__( 'Εγκατάστησε την εφαρμογή από τα %s (αρχείο site-bridge.apk).', 'site-bridge' ), '<a href="https://github.com/koulaxizis/noxpress/releases?q=nox-sba" target="_blank" rel="noopener noreferrer">' . esc_html__( 'releases του Noxpress', 'site-bridge' ) . '</a>' );
					?></li>
					<li><?php esc_html_e( 'Πάτα «Νέος κωδικός για κινητό» και σάρωσε το QR με την εφαρμογή (ή επικόλλησε τον κωδικό). Ισχύει 15 λεπτά και μία φορά.', 'site-bridge' ); ?></li>
				</ol>
				<?php if ( is_string( $code ) && '' !== $code ) : ?>
					<p><canvas class="sbr-qr" data-sbr-qr="<?php echo esc_attr( $code ); ?>" role="img" aria-label="<?php esc_attr_e( 'QR κωδικός σύνδεσης', 'site-bridge' ); ?>"></canvas></p>
					<textarea id="sbr-app-code" class="sbr-code" readonly><?php echo esc_textarea( $code ); ?></textarea>
					<p><button type="button" class="button" data-sbr-copy="sbr-app-code"><?php esc_html_e( 'Αντιγραφή', 'site-bridge' ); ?></button></p>
				<?php endif; ?>
				<?php self::form_open( 'app_code' ); ?>
					<p><button type="submit" class="button"><?php esc_html_e( 'Νέος κωδικός για κινητό', 'site-bridge' ); ?></button></p>
				</form>
			</div>
		<?php endif; ?>

		<h2 class="sbr-h2"><?php esc_html_e( 'Συσκευές', 'site-bridge' ); ?></h2>
		<table class="widefat sbr-table">
			<thead><tr>
				<th><?php esc_html_e( 'Συσκευή', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Συνδέθηκε', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Τελευταία χρήση', 'site-bridge' ); ?></th>
				<th>IP</th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php
			if ( ! $devices ) {
				echo '<tr><td colspan="5" class="sbr-empty">' . esc_html__( 'Καμία συσκευή ακόμα.', 'site-bridge' ) . '</td></tr>';
			}
			foreach ( $devices as $d ) {
				echo '<tr><td>' . esc_html( (string) $d['name'] ) . '<br><span class="sbr-hint">' . esc_html( (string) $d['id'] ) . '</span></td>';
				echo '<td>' . esc_html( self::when( (int) $d['created'] ) ) . '</td>';
				echo '<td>' . esc_html( self::when( (int) $d['last_used'] ) ) . '</td>';
				echo '<td>' . esc_html( (string) $d['ip'] ) . '</td><td>';
				self::form_open( 'app_revoke', 'sbr-inline-form' );
				echo '<input type="hidden" name="sbr_device" value="' . esc_attr( (string) $d['id'] ) . '"><button type="submit" class="button" data-sbr-confirm="' . esc_attr__( 'Να ανακληθεί η συσκευή; Θα χρειαστεί νέα σύνδεση με QR.', 'site-bridge' ) . '">' . esc_html__( 'Ανάκληση', 'site-bridge' ) . '</button></form>';
				echo '</td></tr>';
			}
			?>
			</tbody>
		</table>
		<?php
	}

	/* ----- Log ----- */

	private static function log_filters(): array {
		$f = array();
		foreach ( array( 'side', 'site', 'tool', 'status', 'from', 'to' ) as $k ) {
			$v = self::q( 'f_' . $k );
			if ( '' !== $v ) {
				$f[ $k ] = $v;
			}
		}
		if ( isset( $f['side'] ) && ! in_array( $f['side'], array( 'hub', 'site' ), true ) ) {
			unset( $f['side'] );
		}
		if ( isset( $f['status'] ) && ! in_array( $f['status'], array( 'ok', 'denied', 'error' ), true ) ) {
			unset( $f['status'] );
		}
		return $f;
	}

	private static function render_log(): void {
		$f     = self::log_filters();
		$page  = max( 1, (int) self::q( 'paged' ) );
		$total = SBR_Store::log_count( $f );
		$rows  = SBR_Store::log_rows( $f, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		?>
		<h2 class="sbr-h2"><?php esc_html_e( 'Ιστορικό', 'site-bridge' ); ?></h2>
		<form method="get" action="" class="sbr-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<input type="hidden" name="tab" value="log">
			<select name="f_side">
				<option value=""><?php esc_html_e( 'Hub και site', 'site-bridge' ); ?></option>
				<option value="hub" <?php selected( $f['side'] ?? '', 'hub' ); ?>>hub</option>
				<option value="site" <?php selected( $f['side'] ?? '', 'site' ); ?>>site</option>
			</select>
			<select name="f_site">
				<option value=""><?php esc_html_e( 'Όλα τα sites', 'site-bridge' ); ?></option>
				<?php foreach ( SBR_Store::log_distinct( 'site' ) as $v ) : ?>
					<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $f['site'] ?? '', $v ); ?>><?php echo esc_html( $v ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="f_tool">
				<option value=""><?php esc_html_e( 'Όλα τα εργαλεία', 'site-bridge' ); ?></option>
				<?php foreach ( SBR_Store::log_distinct( 'tool' ) as $v ) : ?>
					<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $f['tool'] ?? '', $v ); ?>><?php echo esc_html( $v ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="f_status">
				<option value=""><?php esc_html_e( 'Κάθε αποτέλεσμα', 'site-bridge' ); ?></option>
				<?php foreach ( array( 'ok', 'denied', 'error' ) as $v ) : ?>
					<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $f['status'] ?? '', $v ); ?>><?php echo esc_html( $v ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="date" name="f_from" value="<?php echo esc_attr( $f['from'] ?? '' ); ?>">
			<input type="date" name="f_to" value="<?php echo esc_attr( $f['to'] ?? '' ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Φίλτρο', 'site-bridge' ); ?></button>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( array( 'page' => self::SLUG, 'sbr_csv' => 1 ), self::prefixed( $f ) ), admin_url( 'admin.php' ) ), self::NONCE_CSV ) ); ?>"><?php esc_html_e( 'Εξαγωγή CSV', 'site-bridge' ); ?></a>
		</form>
		<p class="description"><?php esc_html_e( 'Ώρες σε UTC. Τα μυστικά δεν γράφονται ποτέ στο ιστορικό.', 'site-bridge' ); ?></p>
		<table class="widefat sbr-table">
			<thead><tr>
				<th><?php esc_html_e( 'Ώρα', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Πλευρά', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Site', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Εργαλείο', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Ορίσματα', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Αποτέλεσμα', 'site-bridge' ); ?></th>
				<th><?php esc_html_e( 'Σύνδεση', 'site-bridge' ); ?></th>
				<th>ms</th>
			</tr></thead>
			<tbody>
			<?php
			if ( ! $rows ) {
				echo '<tr><td colspan="8" class="sbr-empty">' . esc_html__( 'Τίποτα ακόμα.', 'site-bridge' ) . '</td></tr>';
			}
			foreach ( $rows as $r ) {
				$badge = 'ok' === $r['status'] ? 'ok' : ( 'denied' === $r['status'] ? 'warn' : 'danger' );
				echo '<tr><td>' . esc_html( (string) $r['ts'] ) . '</td><td>' . esc_html( (string) $r['side'] ) . '</td><td>' . esc_html( (string) $r['site'] ) . '</td>';
				echo '<td><code>' . esc_html( (string) $r['tool'] ) . '</code> <span class="sbr-hint">' . esc_html( (string) $r['class'] ) . '</span></td>';
				echo '<td class="sbr-args"><code>' . esc_html( (string) $r['args'] ) . '</code></td>';
				echo '<td><span class="sbr-badge sbr-badge--' . esc_attr( $badge ) . '">' . esc_html( (string) $r['status'] ) . '</span> ' . esc_html( (string) $r['message'] ) . '</td>';
				echo '<td>' . esc_html( (string) $r['client'] ) . ( (int) $r['grant_id'] ? ' #' . (int) $r['grant_id'] : '' ) . '</td><td>' . (int) $r['ms'] . '</td></tr>';
			}
			?>
			</tbody>
		</table>
		<?php
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages > 1 ) {
			$base = array_merge( array( 'page' => self::SLUG, 'tab' => 'log' ), self::prefixed( $f ) );
			echo '<div class="sbr-pager">';
			if ( $page > 1 ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( $base + array( 'paged' => $page - 1 ), admin_url( 'admin.php' ) ) ) . '">‹</a>';
			}
			/* translators: 1: page, 2: pages, 3: rows */
			echo '<span>' . esc_html( sprintf( __( 'Σελίδα %1$d από %2$d (%3$d εγγραφές)', 'site-bridge' ), $page, $pages, $total ) ) . '</span>';
			if ( $page < $pages ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( $base + array( 'paged' => $page + 1 ), admin_url( 'admin.php' ) ) ) . '">›</a>';
			}
			echo '</div>';
		}
	}

	private static function prefixed( array $f ): array {
		$out = array();
		foreach ( $f as $k => $v ) {
			$out[ 'f_' . $k ] = $v;
		}
		return $out;
	}

	/* =====================================================================
	 * POST routing (PRG)
	 * =================================================================== */

	public static function route(): void {
		if ( self::SLUG !== self::current_page() || ! isset( $_POST[ self::NONCE_FIELD ], $_POST['sbr_action'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE ) || ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'site-bridge' ) );
		}
		$saved = array( self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'site-bridge' ) ) );
		$s     = SBR_Settings::get();
		switch ( sanitize_key( wp_unslash( $_POST['sbr_action'] ) ) ) {
			case 'save_roles':
				$s['hub']  = '1' === self::post( 'sbr_hub' );
				$s['site'] = '1' === self::post( 'sbr_site' );
				if ( $s['site'] && ! SBR_Settings::run_as_user() ) {
					$s['run_as'] = get_current_user_id();
				}
				SBR_Settings::save( $s );
				self::audit( 'roles', array( 'hub' => $s['hub'], 'site' => $s['site'] ) );
				self::redirect( 'overview', $saved );
				break;
			case 'diag':
				set_transient( 'sbr_diag_' . get_current_user_id(), self::diagnose(), 10 * MINUTE_IN_SECONDS );
				self::redirect( 'overview', array() );
				break;
			case 'save_access':
				$old              = $s['level'];
				$s['level']       = self::post( 'sbr_level' );
				$s['remote_window'] = '1' === self::post( 'sbr_remote_window' );
				$s['nowin']         = '1' === self::post( 'sbr_nowin' );
				$s['widgets']       = '1' === self::post( 'sbr_widgets' );
				$s['run_as']      = (int) self::post( 'sbr_run_as' );
				$s['pii_mask']    = '1' === self::post( 'sbr_pii_mask' );
				$s['email_admin'] = '1' === self::post( 'sbr_email_admin' );
				$s['window_email'] = '1' === self::post( 'sbr_window_email' );
				$s['site_ips']    = self::post( 'sbr_site_ips' );
				$s['zip_hosts']   = self::post( 'sbr_zip_hosts' );
				// 1.13.2: on multisite a site administrator is not a network
				// administrator. Only a super admin turns on the admin level,
				// changes the zip sources or runs the tools as a super admin.
				$net_lock = is_multisite() && ! is_super_admin();
				$net_msgs = array();
				if ( $net_lock ) {
					$prev = SBR_Settings::get();
					if ( 'admin' === $s['level'] && 'admin' !== $old ) {
						$s['level'] = 'write';
						$net_msgs[] = self::msg( 'error', __( 'Σε multisite μόνο ο διαχειριστής του δικτύου ανοίγει το επίπεδο admin.', 'site-bridge' ) );
					}
					$s['zip_hosts'] = $prev['zip_hosts'];
				}
				if ( is_multisite() && (int) $s['run_as'] > 0 && is_super_admin( (int) $s['run_as'] ) ) {
					$net_msgs[] = self::msg( 'error', __( 'Σε multisite ο χρήστης εκτέλεσης είναι διαχειριστής αυτού του site, όχι του δικτύου.', 'site-bridge' ) );
				}
				SBR_Settings::save( $s );
				$s = SBR_Settings::get();
				self::audit( 'access', array( 'level' => $old . ' → ' . $s['level'], 'pii_mask' => $s['pii_mask'], 'remote_window' => $s['remote_window'], 'nowin' => $s['nowin'], 'widgets' => $s['widgets'] ) );
				$msgs = array_merge( $saved, $net_lock ? array() : self::dropped( array( 'sbr_site_ips' => 'site_ips', 'sbr_zip_hosts' => 'zip_hosts' ) ), $net_msgs );
				if ( (int) self::post( 'sbr_run_as' ) && ! SBR_Settings::run_as_user() ) {
					$msgs[] = self::msg( 'error', __( 'Ο χρήστης εκτέλεσης πρέπει να είναι διαχειριστής.', 'site-bridge' ) );
				}
				self::redirect( 'access', $msgs );
				break;
			case 'window_open':
				$until = SBR_Settings::open_window( (int) self::post( 'sbr_minutes' ), 'admin', wp_get_current_user()->user_login );
				self::audit( 'window_open', array( 'until' => gmdate( 'c', $until ) ) );
				/* translators: %s: time */
				self::redirect( 'access', array( self::msg( 'warning', sprintf( __( 'Το παράθυρο εγγραφής είναι ανοιχτό ως %s.', 'site-bridge' ), wp_date( 'H:i', $until ) ) ) ) );
				break;
			case 'scope_save':
				$who = wp_get_current_user()->user_login;
				$res = SBR_Scope::save(
					SBR_Scope::valid_id( self::post( 'sbr_scope' ) ) ? self::post( 'sbr_scope' ) : '',
					array(
						'name'      => self::post( 'sbr_scope_name' ),
						'perms'     => self::post_list( 'sbr_scope_perms' ),
						'abilities' => self::post( 'sbr_scope_abilities' ),
						'options'   => self::post( 'sbr_scope_options' ),
						'delete'    => '1' === self::post( 'sbr_scope_delete' ),
						'max'       => (int) self::post( 'sbr_scope_max' ),
					),
					'1' === self::post( 'sbr_scope_approve' ),
					$who
				);
				if ( is_wp_error( $res ) ) {
					self::redirect( 'access', array( self::msg( 'error', __( 'Το εύρος δεν αποθηκεύτηκε (έως 20 εύρη).', 'site-bridge' ) ) ) );
				}
				$sc = SBR_Scope::get( (string) $res );
				self::redirect(
					'access',
					array(
						$sc && SBR_Scope::approved( $sc )
							? self::msg( 'success', __( 'Το εύρος αποθηκεύτηκε και εγκρίθηκε.', 'site-bridge' ) )
							: self::msg( 'warning', __( 'Το εύρος αποθηκεύτηκε και περιμένει έγκριση: ως τότε τα διαστήματά του είναι πλήρη.', 'site-bridge' ) ),
					)
				);
				break;
			case 'scope_approve':
				$res = SBR_Scope::approve( self::post( 'sbr_scope' ), 'admin', wp_get_current_user()->user_login, '1' === self::post( 'sbr_scope_add' ) );
				if ( is_wp_error( $res ) ) {
					self::redirect( 'access', array( self::msg( 'error', __( 'Άγνωστο εύρος.', 'site-bridge' ) ) ) );
				}
				$msgs  = array( self::msg( 'success', __( 'Το εύρος εγκρίθηκε.', 'site-bridge' ) ) );
				$range = array(
					'added'    => array( 'success', __( 'Το προτεινόμενο διάστημα μπήκε στο ωράριο.', 'site-bridge' ) ),
					'attached' => array( 'success', __( 'Το διάστημα του ωραρίου που ταιριάζει χρησιμοποιεί τώρα αυτό το εύρος.', 'site-bridge' ) ),
					'dropped'  => array( 'warning', __( 'Το προτεινόμενο διάστημα δεν χωρά στο ωράριο (επικάλυψη ή πάνω από 12 ώρες) και δεν μπήκε.', 'site-bridge' ) ),
					'missing'  => array( 'warning', __( 'Το προτεινόμενο διάστημα δεν είναι στο ωράριο: διάλεξε το εύρος σε ένα διάστημα πιο πάνω.', 'site-bridge' ) ),
				);
				if ( isset( $range[ $res['range'] ] ) ) {
					$msgs[] = self::msg( $range[ $res['range'] ][0], $range[ $res['range'] ][1] );
				}
				self::redirect( 'access', $msgs );
				break;
			case 'scope_delete':
				$res = SBR_Scope::remove( self::post( 'sbr_scope' ), 'admin', wp_get_current_user()->user_login );
				self::redirect( 'access', array( is_wp_error( $res ) ? self::msg( 'error', __( 'Άγνωστο εύρος.', 'site-bridge' ) ) : self::msg( 'success', __( 'Το εύρος σβήστηκε· τα διαστήματά του είναι πάλι πλήρη.', 'site-bridge' ) ) ) );
				break;
			case 'save_schedule':
				$old  = SBR_Schedule::get();
				$days = array();
				$raw  = isset( $_POST['sbr_sched'] ) && is_array( $_POST['sbr_sched'] ) ? wp_unslash( $_POST['sbr_sched'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- SBR_Schedule::sanitize() keeps only HH:MM.
				for ( $d = 1; $d <= 7; $d++ ) {
					$days[ (string) $d ] = isset( $raw[ $d ] ) && is_array( $raw[ $d ] ) ? array_values( $raw[ $d ] ) : array();
				}
				$dropped = SBR_Schedule::save(
					array(
						'on'     => '1' === self::post( 'sbr_sched_on' ),
						'days'   => $days,
						'closed' => self::post( 'sbr_sched_closed' ),
					)
				);
				$new = SBR_Schedule::get();
				if ( $new !== $old ) {
					SBR_Notify::change(
						'schedule_saved',
						'admin',
						array(
							'who'  => wp_get_current_user()->user_login,
							'old'  => SBR_Schedule::summary( $old ),
							'new'  => SBR_Schedule::summary( $new ),
							'next' => SBR_Schedule::next_open(),
						)
					);
				}
				$msgs = $saved;
				if ( $dropped ) {
					/* translators: %d: number of ranges and dates */
					$msgs[] = self::msg( 'warning', sprintf( __( 'Αγνοήθηκαν %d διαστήματα ή ημερομηνίες: λάθος μορφή, πάνω από 3 τη μέρα, συνεχόμενο άνοιγμα πάνω από 12 ώρες, ή επικάλυψη διαστημάτων με διαφορετικό εύρος.', 'site-bridge' ), $dropped ) );
				}
				self::redirect( 'access', $msgs );
				break;
			case 'window_close':
				SBR_Settings::close_window( 'admin', wp_get_current_user()->user_login );
				self::audit( 'window_close', array() );
				self::redirect( 'access', array( self::msg( 'success', __( 'Το παράθυρο εγγραφής έκλεισε.', 'site-bridge' ) ) ) );
				break;
			case 'pair_code':
				self::show_put( 'sbr_pair_show_', SBR_Site::new_code(), 15 * MINUTE_IN_SECONDS );
				self::redirect( 'access', array() );
				break;
			case 'forget_hub':
				delete_option( SBR_Site::TRUST );
				self::audit( 'unpair', array() );
				self::redirect( 'access', array( self::msg( 'success', __( 'Το site ξέχασε το Hub.', 'site-bridge' ) ) ) );
				break;
			case 'site_add':
				$r = SBR_Hub::add_site( self::post( 'sbr_code' ), self::post( 'sbr_label' ) );
				/* translators: %s: site id */
				self::redirect( 'sites', array( is_wp_error( $r ) ? self::msg( 'error', $r->get_error_message() ) : self::msg( 'success', sprintf( __( 'Το site προστέθηκε ως «%s».', 'site-bridge' ), $r ) ) ) );
				break;
			case 'site_remove':
				$r = SBR_Hub::remove_site( sanitize_key( self::post( 'sbr_site_id' ) ) );
				// 1.16.1: say so when the site could not be told to forget this Hub.
				self::redirect( 'sites', array( is_wp_error( $r ) ? self::msg( 'warning', $r->get_error_message() ) : self::msg( 'success', __( 'Το site αφαιρέθηκε.', 'site-bridge' ) ) ) );
				break;
			case 'site_refresh':
			case 'site_window_open':
			case 'site_window_close':
				$sites = SBR_Hub::sites();
				$id    = sanitize_key( self::post( 'sbr_site_id' ) );
				if ( ! isset( $sites[ $id ] ) ) {
					self::redirect( 'sites', array( self::msg( 'error', __( 'Άγνωστο site.', 'site-bridge' ) ) ) );
				}
				$act = sanitize_key( wp_unslash( $_POST['sbr_action'] ) );
				if ( 'site_refresh' === $act ) {
					$r = SBR_Hub::status( $sites[ $id ] );
				} else {
					$min = (int) self::post( 'sbr_minutes' );
					$min = in_array( $min, SBR_Settings::WINDOW_MINUTES, true ) ? $min : 30;
					$r   = SBR_Hub::window( $sites[ $id ], 'site_window_open' === $act ? $min : 0, 'hub', wp_get_current_user()->user_login );
					self::audit( $act, 'site_window_open' === $act ? array( 'site' => $id, 'minutes' => $min ) : array( 'site' => $id ) );
				}
				self::redirect( 'sites', array( is_wp_error( $r ) ? self::msg( 'error', $r->get_error_message() ) : self::msg( 'success', __( 'Έγινε.', 'site-bridge' ) ) ) );
				break;
			case 'revoke':
				SBR_OAuth::revoke( (int) self::post( 'sbr_grant' ) );
				self::redirect( 'connections', array( self::msg( 'success', __( 'Η σύνδεση ανακλήθηκε.', 'site-bridge' ) ) ) );
				break;
			case 'revoke_all':
				$n = SBR_OAuth::revoke_all();
				/* translators: %d: number of connections */
				self::redirect( 'connections', array( self::msg( 'warning', ( 1 === $n ? __( 'Ανακλήθηκε 1 σύνδεση.', 'site-bridge' ) : sprintf( __( 'Ανακλήθηκαν %d συνδέσεις.', 'site-bridge' ), $n ) ) ) ) );
				break;
			case 'save_conn':
				$s['clients']  = self::post( 'sbr_clients' );
				$s['dcr']      = '1' === self::post( 'sbr_dcr' );
				$s['rate_min'] = (int) self::post( 'sbr_rate_min' );
				$s['rate_day'] = (int) self::post( 'sbr_rate_day' );
				$s['log_days'] = (int) self::post( 'sbr_log_days' );
				$s['hub_ips']  = self::post( 'sbr_hub_ips' );
				SBR_Settings::save( $s );
				self::audit( 'hub_settings', array( 'dcr' => $s['dcr'] ) );
				self::redirect( 'connections', array_merge( $saved, self::dropped( array( 'sbr_clients' => 'clients', 'sbr_hub_ips' => 'hub_ips' ) ) ) );
				break;
			case 'save_app':
				$s['app']       = '1' === self::post( 'sbr_app' );
				$s['app_email'] = '1' === self::post( 'sbr_app_email' );
				SBR_Settings::save( $s );
				self::audit( 'app_settings', array( 'app' => $s['app'], 'app_email' => $s['app_email'] ) );
				self::redirect( 'app', $saved );
				break;
			case 'app_code':
				self::show_put( 'sbr_app_code_', SBR_App::new_code(), SBR_App::CODE_TTL );
				self::redirect( 'app', array() );
				break;
			case 'app_revoke':
				$dev = sanitize_key( self::post( 'sbr_device' ) );
				$ok  = SBR_App::revoke( $dev );
				self::audit( 'app_revoke', array( 'device' => $dev ) );
				self::redirect( 'app', array( $ok ? self::msg( 'success', __( 'Η συσκευή ανακλήθηκε.', 'site-bridge' ) ) : self::msg( 'error', __( 'Άγνωστη συσκευή.', 'site-bridge' ) ) ) );
				break;
			default:
				self::redirect( 'overview', array( self::msg( 'error', __( 'Άγνωστη ενέργεια.', 'site-bridge' ) ) ) );
		}
	}

	/** Key that seals a pairing code kept for display (1.13.2): from the site's salts, never stored. */
	private static function show_key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . '|sbr_show_code', true );
	}

	/**
	 * Keeps a fresh pairing code for the page after the redirect (1.13.2):
	 * sealed with a key from the salts, so the raw token is never at rest
	 * in the options table, where SBR_App and SBR_Site keep only its hash.
	 */
	private static function show_put( string $prefix, string $code, int $ttl ): void {
		$name = $prefix . get_current_user_id();
		if ( '' === $code || ! function_exists( 'sodium_crypto_secretbox' ) ) {
			delete_transient( $name );
			return;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		set_transient( $name, base64_encode( $nonce . sodium_crypto_secretbox( $code, $nonce, self::show_key() ) ), $ttl ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- sealed bytes.
	}

	/** The pairing code sealed by show_put(), or ''. */
	private static function show_get( string $prefix ): string {
		$raw = get_transient( $prefix . get_current_user_id() );
		if ( ! is_string( $raw ) || '' === $raw || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}
		$bin = base64_decode( $raw, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- sealed bytes.
		if ( false === $bin || strlen( $bin ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $bin, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bin, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::show_key() );
		return is_string( $plain ) ? $plain : '';
	}

	/** A warning when lines of a list field were not valid and were left out. */
	private static function dropped( array $fields ): array {
		$n = 0;
		foreach ( $fields as $field => $key ) {
			$typed = array_unique( array_filter( array_map( 'trim', (array) preg_split( '/[\r\n,]+/', self::post( $field ) ) ) ) );
			$n    += max( 0, count( $typed ) - count( SBR_Settings::lines( $key ) ) );
		}
		if ( ! $n ) {
			return array();
		}
		return array(
			self::msg(
				'warning',
				1 === $n
					? __( 'Μία γραμμή δεν ήταν έγκυρη και αφαιρέθηκε (IP / CIDR, ή διεύθυνση https που τελειώνει σε /).', 'site-bridge' )
					/* translators: %d: number of lines left out */
					: sprintf( __( '%d γραμμές δεν ήταν έγκυρες και αφαιρέθηκαν (IP / CIDR, ή διευθύνσεις https που τελειώνουν σε /).', 'site-bridge' ), $n )
			),
		);
	}

	/** Admin changes go to the audit log too. */
	private static function audit( string $what, array $args ): void {
		$u = wp_get_current_user();
		SBR_Store::log(
			array(
				'side'    => 'site',
				'client'  => 'admin: ' . $u->user_login,
				'tool'    => $what,
				'class'   => 'admin',
				'args'    => $args,
				'status'  => 'ok',
				'message' => 'WP admin',
			)
		);
	}

	public static function route_csv(): void {
		if ( self::SLUG !== self::current_page() || '1' !== self::q( 'sbr_csv' ) ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE_CSV ) || ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'site-bridge' ) );
		}
		$rows = SBR_Store::log_rows( self::log_filters(), 50000, 0 );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="site-bridge-log-' . gmdate( 'Ymd-His' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for spreadsheets.
		Noxpress_Safe::csv_row( $out, array( 'id', 'ts_utc', 'side', 'grant_id', 'client', 'site', 'tool', 'class', 'args', 'status', 'message', 'bytes', 'ms', 'ip' ), ',' );
		foreach ( $rows as $r ) {
			$line = array();
			foreach ( $r as $v ) {
				$v      = (string) $v;
				$line[] = preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
			}
			Noxpress_Safe::csv_row( $out, $line, ',' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	private static function msg( string $type, string $text ): array {
		return array(
			'type' => $type,
			'text' => $text,
		);
	}

	private static function redirect( string $tab, array $msgs ): void {
		set_transient( 'sbr_aui_msg_' . get_current_user_id(), $msgs, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $tab ) );
		exit;
	}

	/** A posted scalar, unslashed (callers sanitize). */
	private static function post( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in route() / consent().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? trim( (string) wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/** A posted list of keys. */
	private static function post_list( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in consent().
		$v = isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array();
		$out = array();
		foreach ( $v as $x ) {
			if ( is_scalar( $x ) ) {
				$x     = (string) $x;
				$out[] = '*' === $x ? '*' : sanitize_key( $x );
			}
		}
		return $out;
	}

	private static function take_msgs(): array {
		$raw = get_transient( 'sbr_aui_msg_' . get_current_user_id() );
		if ( is_array( $raw ) && ! empty( $raw ) ) {
			delete_transient( 'sbr_aui_msg_' . get_current_user_id() );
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
	 * OAuth consent screen
	 * =================================================================== */

	public static function consent(): void {
		if ( 'sbr-authorize' !== self::current_page() ) {
			return;
		}
		if ( ! SBR_Hub::enabled() ) {
			wp_die( esc_html__( 'Ο ρόλος Hub είναι κλειστός σε αυτό το site.', 'site-bridge' ) );
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Μόνο διαχειριστές εγκρίνουν συνδέσεις.', 'site-bridge' ) );
		}
		$rid = self::q( 'req' );
		$r   = SBR_OAuth::request( $rid );
		if ( ! $r ) {
			wp_die( esc_html__( 'Το αίτημα σύνδεσης έληξε ή δεν υπάρχει. Ξεκίνα ξανά από το Claude.', 'site-bridge' ) );
		}
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			if ( ! isset( $_POST['sbr_consent_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['sbr_consent_nonce'] ) ), 'sbr_consent_' . $rid ) ) {
				wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'site-bridge' ) );
			}
			if ( '1' === self::post( 'sbr_approve' ) ) {
				$sites = self::post_list( 'sbr_sites' );
				if ( '1' === self::post( 'sbr_all_sites' ) ) {
					$sites[] = '*';
				}
				// 1.16.1: against double-click tricks (a window swapped under
				// the second click of a double click): approval needs the
				// owner to pick the sites, and comes at least 2 seconds after
				// the page was shown.
				$shown = (int) get_transient( 'sbr_ars_' . SBR_Crypto::hash( $rid ) );
				if ( ! $sites || ! $shown || time() - $shown < 2 ) {
					wp_safe_redirect( admin_url( 'admin.php?page=sbr-authorize&req=' . rawurlencode( $rid ) . '&again=1' ) );
					exit;
				}
				$url = SBR_OAuth::approve( $rid, array_map( 'sanitize_key', self::post_list( 'sbr_scopes' ) ), $sites, get_current_user_id() );
			} else {
				$url = SBR_OAuth::deny( $rid );
			}
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the client's registered redirect URI, validated in SBR_OAuth::authorize().
			exit;
		}
		set_transient( 'sbr_ars_' . SBR_Crypto::hash( $rid ), time(), SBR_OAuth::REQ_TTL );
		self::consent_page( $rid, $r );
		exit;
	}

	private static function consent_page( string $rid, array $r ): void {
		$host   = (string) wp_parse_url( $r['redirect_uri'], PHP_URL_HOST );
		$labels = array(
			'read'  => __( 'Ανάγνωση: ρυθμίσεις, βάση, REST GET, σελίδες, αρχεία, logs', 'site-bridge' ),
			'write' => __( 'Εγγραφή: περιεχόμενο, options, πολυμέσα, caches (όπου το site το επιτρέπει, με ανοιχτό παράθυρο)', 'site-bridge' ),
			'admin' => __( 'Διαχείριση: plugins, θέματα, κανάλι ενημερώσεων (όπου το site το επιτρέπει, με ανοιχτό παράθυρο)', 'site-bridge' ),
		);
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( 'el' === SBR_Lang::lang() ? 'el' : 'en' ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php esc_html_e( 'Site Bridge: έγκριση σύνδεσης', 'site-bridge' ); ?></title>
<style>
body{margin:0;background:#101218;color:#eae8fa;font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
.box{max-width:620px;margin:40px auto;padding:28px 32px;background:#14161d;border:1px solid #2e3240;border-radius:8px}
h1{font-size:20px;margin:0 0 6px;color:#f6f4ff}h2{font-size:13px;text-transform:uppercase;letter-spacing:.03em;color:#b7b2d6;margin:22px 0 8px;border-bottom:1px solid #2e3240;padding-bottom:6px}
.who{background:#1d2029;border:1px solid #2e3240;border-radius:6px;padding:12px 14px}.host{font-size:18px;color:#f5c97e;font-weight:600}
label{display:block;margin:0 0 8px;cursor:pointer}input{accent-color:#6d4aff}.muted{color:#b7b2d6;font-size:13px}
.btns{display:flex;gap:12px;margin-top:24px}button{font:inherit;padding:9px 20px;border-radius:5px;border:1px solid #4a4f66;background:#1e2130;color:#eeeafc;cursor:pointer}
button.ok{background:#6d4aff;border-color:#6d4aff;color:#fff}button:disabled{cursor:not-allowed;background:#2a2d3a;border-color:#3a3f52;color:#9a96b8}code{color:#beb1ff;word-break:break-all}
.warn{background:#3a2a12;border:1px solid #f5c97e;border-radius:6px;padding:10px 12px;color:#f5e3bf}
</style>
</head>
<body>
<div class="box">
	<h1><?php esc_html_e( 'Έγκριση σύνδεσης στο Site Bridge', 'site-bridge' ); ?></h1>
	<p class="muted"><?php
		/* translators: %s: user login */
		echo esc_html( sprintf( __( 'Συνδεδεμένος ως %s.', 'site-bridge' ), wp_get_current_user()->user_login ) );
	?></p>
	<div class="who">
		<div><?php echo esc_html( (string) $r['client_name'] ); ?></div>
		<div class="muted"><code><?php echo esc_html( (string) $r['client_id'] ); ?></code></div>
		<div class="muted"><?php esc_html_e( 'Μετά την έγκριση η σύνδεση επιστρέφει στο:', 'site-bridge' ); ?></div>
		<div class="host"><?php echo esc_html( $host ); ?></div>
		<?php if ( in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) : ?>
			<p class="muted"><?php esc_html_e( 'Τοπική διεύθυνση (Claude Code): έγκρινε μόνο αν μόλις ξεκίνησες εσύ τη σύνδεση από τον υπολογιστή σου.', 'site-bridge' ); ?></p>
		<?php else : ?>
			<p class="muted"><?php esc_html_e( 'Έγκρινε μόνο αν μόλις πάτησες εσύ Connect στο Claude. Ένας σύνδεσμος έγκρισης που σου έστειλε κάποιος άλλος συνδέει τον δικό του λογαριασμό με τα sites σου.', 'site-bridge' ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( '1' === self::q( 'again' ) ) : ?>
		<p class="warn"><?php esc_html_e( 'Διάλεξε τουλάχιστον ένα site και πάτησε ξανά Έγκριση.', 'site-bridge' ); ?></p>
	<?php endif; ?>
	<form method="post" action="" id="sbr-consent">
		<?php wp_nonce_field( 'sbr_consent_' . $rid, 'sbr_consent_nonce' ); ?>
		<h2><?php esc_html_e( 'Scopes', 'site-bridge' ); ?></h2>
		<?php
		// 1.16.1: only read starts ticked; write and admin are ticked by the
		// owner, whatever the request asked for.
		$asked = array_values( array_intersect( array( 'write', 'admin' ), (array) $r['scopes'] ) );
		?>
		<?php foreach ( $labels as $k => $l ) : ?>
			<label><input type="checkbox" name="sbr_scopes[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( 'read' === $k ); ?> <?php disabled( 'read' === $k ); ?>> <?php echo esc_html( $l ); ?></label>
		<?php endforeach; ?>
		<?php if ( $asked ) : ?>
			<p class="muted"><?php
				/* translators: %s: requested scopes */
				echo esc_html( sprintf( __( 'Ο client ζήτησε επίσης: %s. Τίκαρέ τα μόνο αν τα χρειάζεσαι.', 'site-bridge' ), implode( ', ', $asked ) ) );
			?></p>
		<?php endif; ?>
		<input type="hidden" name="sbr_scopes[]" value="read">
		<p class="muted"><?php esc_html_e( 'Κάθε site εφαρμόζει επιπλέον το δικό του επίπεδο και το παράθυρο εγγραφής.', 'site-bridge' ); ?></p>
		<h2><?php esc_html_e( 'Sites', 'site-bridge' ); ?></h2>
		<?php foreach ( SBR_Hub::sites() as $id => $s ) : ?>
			<label><input type="checkbox" class="sbr-site" name="sbr_sites[]" value="<?php echo esc_attr( $id ); ?>"> <?php echo esc_html( $s['label'] ); ?> <span class="muted">(<?php echo esc_html( $id ); ?>)</span></label>
		<?php endforeach; ?>
		<label><input type="checkbox" class="sbr-site" name="sbr_all_sites" value="1"> <?php esc_html_e( 'Και όσα sites προστεθούν αργότερα', 'site-bridge' ); ?></label>
		<p class="muted"><?php esc_html_e( 'Η έγκριση ισχύει 90 ημέρες. Ανακαλείται όποτε θέλεις από Noxpress → Site Bridge → Συνδέσεις.', 'site-bridge' ); ?></p>
		<div class="btns">
			<button type="submit" name="sbr_approve" value="1" class="ok" id="sbr-approve" disabled><?php esc_html_e( 'Έγκριση', 'site-bridge' ); ?></button>
			<button type="submit" name="sbr_approve" value="0"><?php esc_html_e( 'Άρνηση', 'site-bridge' ); ?></button>
		</div>
	</form>
</div>
<script>
( function () {
	// 1.16.1: Approve opens only after the owner has picked a site, moved or
	// typed on this page, and a second has passed with the page in view.
	var ok = document.getElementById( 'sbr-approve' ), moved = false, since = Date.now();
	function check() {
		var any = Array.prototype.some.call( document.querySelectorAll( '.sbr-site' ), function ( c ) { return c.checked; } );
		ok.disabled = ! ( any && moved && ! document.hidden && Date.now() - since >= 1000 );
	}
	document.addEventListener( 'pointermove', function () { moved = true; check(); } );
	document.addEventListener( 'keydown', function () { moved = true; check(); } );
	document.addEventListener( 'change', check );
	document.addEventListener( 'visibilitychange', function () { since = Date.now(); ok.disabled = true; setTimeout( check, 1100 ); } );
	window.addEventListener( 'focus', function () { since = Date.now(); ok.disabled = true; setTimeout( check, 1100 ); } );
	setInterval( check, 500 );
}() );
</script>
</body>
</html>
		<?php
	}

	/* =====================================================================
	 * Footer (Bible §7 — identical pattern)
	 * =================================================================== */

	private static function footer(): void {
		?>
		<p class="sbr-footer">
			<?php
			printf(
				/* translators: %s: author name */
				esc_html__( 'Made with ❤ by %s', 'site-bridge' ),
				'<a href="https://koulaxizis.gr" target="_blank" rel="noopener noreferrer">Christos Koulaxizis</a>'
			);
			?>
			<span class="sbr-muted"> · </span>
			<a href="https://glarolykoi.net" target="_blank" rel="noopener noreferrer">glarolykoi.net</a>
			<span class="sbr-muted"> · </span>
			<?php esc_html_e( 'More plugins at', 'site-bridge' ); ?>
			<a href="https://noxpress.tech" target="_blank" rel="noopener noreferrer">noxpress.tech</a>
		</p>
		<p class="sbr-footer-cta">
			<a class="sbr-kofi" href="https://noxpress.tech/support/" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( '♡ Στήριξε το Noxpress', 'site-bridge' ); ?>
			</a>
			<a class="sbr-footer-dash" href="<?php echo esc_url( admin_url( 'admin.php?page=noxpress' ) ); ?>">
				<?php esc_html_e( 'Noxpress Dashboard', 'site-bridge' ); ?>
			</a>
		</p>
		<?php
	}

	/** Suggested text for the privacy policy (Settings → Privacy), Bible §12. */
	public static function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'Το κατάστημα χρησιμοποιεί το Site Bridge για να διαχειρίζεται το site με τη βοήθεια του Claude (Anthropic). Όταν ο διαχειριστής το ζητήσει, το Claude μπορεί να διαβάσει δεδομένα του καταστήματος, όπως παραγγελίες. Με την απόκρυψη προσωπικών δεδομένων ανοιχτή (η προεπιλογή), τα email, τα τηλέφωνα, οι διευθύνσεις και οι διευθύνσεις IP φτάνουν κρυμμένα.', 'site-bridge' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Κάθε κλήση καταγράφεται στο αρχείο ελέγχου του site (εργαλείο, ώρα, διεύθυνση IP του αιτήματος) και σβήνεται μετά από τις ημέρες που ορίζει το κατάστημα (προεπιλογή 90). Από τους επισκέπτες το plugin δεν κρατά τίποτα.', 'site-bridge' ) . '</p>';
		wp_add_privacy_policy_content( 'Site Bridge', wp_kses_post( $text ) );
	}
}
