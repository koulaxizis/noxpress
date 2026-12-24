<?php
/**
 * SAL_Admin_UI — menu, page, forms (Bible §3–§8, §11).
 *
 * Submenu «Site Alerts» of the shared "Noxpress" menu (admin_menu priority
 * 490), slug sal-settings, capability manage_options. One page:
 *  - status    last run, mail, every check with its state
 *  - settings  mode, recipients, limits, checks on / off
 *  - draft     in test mode: the email that would have gone out
 *
 * Every state change: POST on admin_init (slug + nonce + capability, PRG,
 * message in the transient sal_aui_msg_{uid}).
 */

defined( 'ABSPATH' ) || exit;

final class SAL_Admin_UI {

	const SLUG_MENU   = 'noxpress';
	const SLUG        = 'sal-settings';
	const NONCE       = 'sal_admin';
	const NONCE_FIELD = 'sal_nonce';
	const PRIORITY    = 490;

	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), self::PRIORITY );
		add_action( 'admin_init', array( __CLASS__, 'route' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SAL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function admin_menu(): void {
		// The shared top-level "Noxpress" is created by Noxpress Core
		// (priority 5, Bible §16): a submenu only here.
		add_submenu_page(
			self::SLUG_MENU,
			__( 'Site Alerts', 'site-alerts' ),
			__( 'Site Alerts', 'site-alerts' ),
			Site_Alerts::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Ρυθμίσεις', 'site-alerts' ) . '</a>'
		);
		return $links;
	}

	private static function current_page(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
	}

	private static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function assets(): void {
		if ( self::SLUG !== self::current_page() ) {
			return;
		}
		wp_enqueue_style( 'sal-admin', SAL_URL . 'assets/admin.css', array(), SAL_VERSION );
	}

	/* =====================================================================
	 * Page
	 * =================================================================== */

	private static function badge( string $text, string $kind ): string {
		return '<span class="sal-badge sal-badge--' . esc_attr( $kind ) . '">' . esc_html( $text ) . '</span>';
	}

	private static function when( int $t ): string {
		return $t > 0 ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $t ) : '—';
	}

	private static function form_head( string $action ): void {
		wp_nonce_field( self::NONCE, self::NONCE_FIELD );
		echo '<input type="hidden" name="sal_action" value="' . esc_attr( $action ) . '" />';
	}

	private static function button_form( string $action, string $label, string $class = 'button' ): void {
		echo '<form method="post" class="sal-inline-form">';
		self::form_head( $action );
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function state_badge( string $state ): string {
		switch ( $state ) {
			case 'alert':
				return self::badge( __( 'Συναγερμός', 'site-alerts' ), 'danger' );
			case 'ok':
				return self::badge( __( 'Εντάξει', 'site-alerts' ), 'ok' );
			default:
				return self::badge( __( 'Δεν ελέγχεται', 'site-alerts' ), 'muted' );
		}
	}

	public static function render(): void {
		if ( ! current_user_can( Site_Alerts::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'site-alerts' ) );
		}
		$s  = SAL_Settings::get();
		$st = SAL_Engine::state();
		?>
		<div class="wrap sal-wrap">
			<h1><?php esc_html_e( 'Site Alerts', 'site-alerts' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Το ίδιο το site σού στέλνει email όταν κάτι δεν πάει καλά. Ένα email όταν ξεκινά ένα πρόβλημα, μία υπενθύμιση αν μείνει ανοιχτό, ένα όταν επανέλθει. Κάθε έλεγχος εμφανίζεται μόνο αν υπάρχει η πηγή του σε αυτό το site.', 'site-alerts' ); ?></p>
			<?php
			self::print_notices( self::take_msgs() );
			self::render_status( $s, $st );
			self::render_draft( $s, $st );
			self::render_settings( $s );
			self::footer();
			?>
		</div>
		<?php
	}

	private static function render_status( array $s, array $st ): void {
		$modes = array(
			'off'  => self::badge( __( 'Κλειστό', 'site-alerts' ), 'muted' ),
			'test' => self::badge( __( 'Test', 'site-alerts' ), 'warn' ),
			'live' => self::badge( __( 'Live', 'site-alerts' ), 'ok' ),
		);
		?>
		<h2 class="sal-h2"><?php esc_html_e( 'Κατάσταση', 'site-alerts' ); ?></h2>
		<div class="sal-zone">
			<p class="sal-state">
				<?php
				echo $modes[ $s['mode'] ] . ' '; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge().
				if ( 'off' === $s['mode'] ) {
					esc_html_e( 'Οι έλεγχοι δεν τρέχουν.', 'site-alerts' );
				} elseif ( 'test' === $s['mode'] ) {
					esc_html_e( 'Οι έλεγχοι τρέχουν κάθε ώρα, αλλά κανένα email συναγερμού δεν φεύγει. Πιο κάτω φαίνεται το email που θα έφευγε.', 'site-alerts' );
				} else {
					esc_html_e( 'Οι έλεγχοι τρέχουν κάθε ώρα και οι συναγερμοί φεύγουν με email.', 'site-alerts' );
				}
				?>
			</p>
			<ul class="sal-facts">
				<li>
					<?php
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Τελευταίος έλεγχος: %s', 'site-alerts' ), self::when( $st['run']['t'] ) ) );
					if ( 'off' !== $s['mode'] && SAL_Engine::late( $st ) ) {
						echo ' ' . self::badge( __( 'Καθυστερεί', 'site-alerts' ), 'warn' ) . ' ' . esc_html__( 'Το WP-Cron ίσως δεν τρέχει. Όσο ανοίγεις το wp-admin, ο έλεγχος τρέχει από εδώ, το πολύ μία φορά την ώρα.', 'site-alerts' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge().
					}
					?>
				</li>
				<li>
					<?php
					/* translators: %s: addresses */
					echo esc_html( sprintf( __( 'Παραλήπτες: %s', 'site-alerts' ), implode( ', ', SAL_Settings::recipients() ) ?: '—' ) );
					?>
				</li>
				<li>
					<?php
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Τελευταίο email που δέχτηκε το wp_mail(): %s', 'site-alerts' ), self::when( $st['mail']['ok'] ) ) );
					?>
				</li>
				<?php if ( $st['mail']['fail'] > 0 ) : ?>
					<li>
						<?php
						$recent = $st['mail']['fail'] > $st['mail']['ok'];
						echo self::badge( __( 'Email', 'site-alerts' ), $recent ? 'danger' : 'muted' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge().
						/* translators: %s: date and time */
						echo esc_html( sprintf( __( 'Τελευταία αποτυχία αποστολής email του site: %s.', 'site-alerts' ), self::when( $st['mail']['fail'] ) ) );
						if ( $recent ) {
							echo ' ' . esc_html__( 'Μετά από αυτή δεν έχει περάσει κανένα email: έλεγξε το plugin αποστολής (π.χ. Mail Relay ή FluentSMTP).', 'site-alerts' );
						}
						?>
					</li>
				<?php endif; ?>
			</ul>
			<div class="sal-actions">
				<?php
				self::button_form( 'run', __( 'Έλεγχος τώρα', 'site-alerts' ), 'button button-primary' );
				self::button_form( 'test_mail', __( 'Δοκιμαστικό email', 'site-alerts' ) );
				?>
			</div>

			<?php if ( $st['checks'] ) : ?>
				<div class="sal-table-wrap">
					<table class="widefat striped sal-table">
						<thead><tr>
							<th><?php esc_html_e( 'Έλεγχος', 'site-alerts' ); ?></th>
							<th><?php esc_html_e( 'Κατάσταση', 'site-alerts' ); ?></th>
							<th><?php esc_html_e( 'Τι βρέθηκε', 'site-alerts' ); ?></th>
							<th><?php esc_html_e( 'Από', 'site-alerts' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $st['checks'] as $c ) : ?>
							<?php
							if ( ! is_array( $c ) ) {
								continue;
							}
							?>
							<tr>
								<td><strong><?php echo esc_html( (string) ( $c['label'] ?? '' ) ); ?></strong></td>
								<td><?php echo self::state_badge( (string) ( $c['state'] ?? 'na' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge(). ?></td>
								<td><?php echo esc_html( (string) ( $c['detail'] ?? '' ) ); ?></td>
								<td class="sal-muted"><?php echo esc_html( self::when( (int) ( $c['since'] ?? 0 ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php elseif ( 'off' !== $s['mode'] ) : ?>
				<p class="sal-muted"><?php esc_html_e( 'Οι έλεγχοι δεν έχουν τρέξει ακόμα. Πάτα «Έλεγχος τώρα».', 'site-alerts' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_draft( array $s, array $st ): void {
		if ( 'test' !== $s['mode'] || empty( $st['draft']['subject'] ) ) {
			return;
		}
		?>
		<h2 class="sal-h2"><?php esc_html_e( 'Το email που θα έφευγε (test mode)', 'site-alerts' ); ?></h2>
		<div class="sal-zone">
			<p class="sal-muted">
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Από τον έλεγχο της %s. Στο Live θα είχε σταλεί.', 'site-alerts' ), self::when( (int) ( $st['draft']['t'] ?? 0 ) ) ) );
				?>
			</p>
			<p><strong><?php echo esc_html( (string) $st['draft']['subject'] ); ?></strong></p>
			<pre class="sal-mail"><?php echo esc_html( (string) ( $st['draft']['body'] ?? '' ) ); ?></pre>
		</div>
		<?php
	}

	private static function radio( string $name, string $value, string $current, string $label ): void {
		printf(
			'<label class="sal-check"><input type="radio" name="%1$s" value="%2$s"%3$s /> %4$s</label>',
			esc_attr( $name ),
			esc_attr( $value ),
			checked( $value, $current, false ),
			esc_html( $label )
		);
	}

	private static function number( string $key, string $label, int $value ): void {
		$l = SAL_Settings::LIMITS[ $key ];
		printf(
			'<label class="sal-field"><span class="sal-label">%1$s</span><input type="number" class="sal-num" name="sal_%2$s" min="%3$d" max="%4$d" value="%5$d" /></label>',
			esc_html( $label ),
			esc_attr( $key ),
			(int) $l[0],
			(int) $l[1],
			(int) $value
		);
	}

	private static function render_settings( array $s ): void {
		$checks = SAL_Checks::all();
		?>
		<form method="post">
			<?php self::form_head( 'save' ); ?>
			<h2 class="sal-h2"><?php esc_html_e( 'Λειτουργία', 'site-alerts' ); ?></h2>
			<div class="sal-zone">
				<?php
				self::radio( 'sal_mode', 'off', $s['mode'], __( 'Κλειστό: κανένας έλεγχος', 'site-alerts' ) );
				self::radio( 'sal_mode', 'test', $s['mode'], __( 'Test: οι έλεγχοι τρέχουν και φαίνονται εδώ, χωρίς email', 'site-alerts' ) );
				self::radio( 'sal_mode', 'live', $s['mode'], __( 'Live: οι συναγερμοί φεύγουν με email', 'site-alerts' ) );
				?>
			</div>

			<h2 class="sal-h2"><?php esc_html_e( 'Παραλήπτες', 'site-alerts' ); ?></h2>
			<div class="sal-zone">
				<label class="sal-field sal-wide"><span class="sal-label"><?php esc_html_e( 'Διευθύνσεις email, με κόμμα (έως 5)', 'site-alerts' ); ?></span>
					<input type="text" class="regular-text sal-wide-input" name="sal_to" value="<?php echo esc_attr( $s['to'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email', '' ) ); ?>" /></label>
				<p class="description"><?php esc_html_e( 'Κενό = το email διαχείρισης του site (Ρυθμίσεις → Γενικά). Τα email φεύγουν με το wp_mail(), άρα από το plugin αποστολής του site.', 'site-alerts' ); ?></p>
			</div>

			<h2 class="sal-h2"><?php esc_html_e( 'Έλεγχοι', 'site-alerts' ); ?></h2>
			<div class="sal-zone">
				<?php foreach ( $checks as $id => $c ) : ?>
					<label class="sal-check"><input type="checkbox" name="sal_checks[<?php echo esc_attr( (string) $id ); ?>]" value="1"<?php checked( SAL_Settings::check_on( (string) $id ) ); ?> /> <?php echo esc_html( $c['label'] ); ?></label>
				<?php endforeach; ?>
				<input type="hidden" name="sal_checks_list" value="<?php echo esc_attr( implode( ',', array_keys( $checks ) ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Αντίγραφα του host (π.χ. του πάνελ ή του ManageWP) δεν αφήνουν ίχνος στο site και δεν ελέγχονται από εδώ.', 'site-alerts' ); ?></p>
			</div>

			<h2 class="sal-h2"><?php esc_html_e( 'Όρια', 'site-alerts' ); ?></h2>
			<div class="sal-zone">
				<div class="sal-grid">
					<?php
					self::number( 'orders_days', __( 'Ημέρες χωρίς παραγγελία', 'site-alerts' ), $s['orders_days'] );
					self::number( 'visits_pct', __( 'Επισκέπτες κάτω από % της συνηθισμένης εβδομάδας', 'site-alerts' ), $s['visits_pct'] );
					self::number( 'feed_days', __( 'Ημέρες χωρίς συγχρονισμό Book Feed', 'site-alerts' ), $s['feed_days'] );
					self::number( 'remind_days', __( 'Υπενθύμιση μετά από ημέρες', 'site-alerts' ), $s['remind_days'] );
					self::number( 'max_day', __( 'Το πολύ email συναγερμού ανά 24ωρο', 'site-alerts' ), $s['max_day'] );
					?>
				</div>
			</div>
			<p class="sal-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση', 'site-alerts' ); ?></button></p>
		</form>
		<?php
	}

	/* =====================================================================
	 * Actions
	 * =================================================================== */

	public static function route(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || self::SLUG !== self::current_page() ) {
			return;
		}
		$action = self::post( 'sal_action' );
		if ( '' === $action ) {
			return;
		}
		if ( ! current_user_can( Site_Alerts::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'site-alerts' ) );
		}
		check_admin_referer( self::NONCE, self::NONCE_FIELD );

		switch ( $action ) {
			case 'save':
				self::do_save();
				break;
			case 'run':
				if ( 'off' === SAL_Settings::get()['mode'] ) {
					self::redirect( array( self::msg( 'warning', __( 'Το plugin είναι κλειστό. Διάλεξε Test ή Live.', 'site-alerts' ) ) ) );
				}
				delete_transient( SAL_Engine::LOCK );
				SAL_Engine::run( 'manual' );
				self::redirect( array( self::msg( 'success', __( 'Οι έλεγχοι έτρεξαν.', 'site-alerts' ) ) ) );
				break;
			case 'test_mail':
				$ok = SAL_Engine::test_mail();
				self::redirect(
					array(
						$ok
							? self::msg( 'success', __( 'Το δοκιμαστικό email δόθηκε για αποστολή. Αν δεν φτάσει σε λίγα λεπτά, έλεγξε το plugin αποστολής και τα spam.', 'site-alerts' ) )
							: self::msg( 'error', __( 'Το δοκιμαστικό email απέτυχε. Το site δεν μπορεί να στείλει email αυτή τη στιγμή.', 'site-alerts' ) ),
					)
				);
				break;
			default:
				self::redirect( array( self::msg( 'error', __( 'Άγνωστη ενέργεια.', 'site-alerts' ) ) ) );
		}
	}

	private static function do_save(): void {
		$s         = SAL_Settings::get();
		$s['mode'] = self::post( 'sal_mode' );
		$s['to']   = self::post( 'sal_to' );
		foreach ( array_keys( SAL_Settings::LIMITS ) as $k ) {
			$s[ $k ] = self::post( 'sal_' . $k );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in route().
		$on   = isset( $_POST['sal_checks'] ) && is_array( $_POST['sal_checks'] ) ? array_map( 'sanitize_key', array_keys( wp_unslash( $_POST['sal_checks'] ) ) ) : array();
		$list = array_filter( array_map( 'sanitize_key', explode( ',', self::post( 'sal_checks_list' ) ) ) );
		foreach ( $list as $id ) {
			$s['checks'][ $id ] = in_array( $id, $on, true );
		}
		$raw_to = trim( self::post( 'sal_to' ) );
		SAL_Settings::save( $s );
		Site_Alerts::schedule();

		$msgs = array( self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'site-alerts' ) ) );
		if ( '' !== $raw_to && SAL_Settings::get()['to'] !== $raw_to ) {
			$msgs[] = self::msg( 'warning', __( 'Κάποιες διευθύνσεις δεν ήταν έγκυρες και αφαιρέθηκαν.', 'site-alerts' ) );
		}
		self::redirect( $msgs );
	}

	private static function msg( string $type, string $text ): array {
		return array(
			'type' => $type,
			'text' => $text,
		);
	}

	private static function redirect( array $msgs ): void {
		if ( $msgs ) {
			set_transient( 'sal_aui_msg_' . get_current_user_id(), $msgs, 60 );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/** A posted scalar, unslashed (callers sanitize). */
	private static function post( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in route().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
	}

	private static function take_msgs(): array {
		$raw = get_transient( 'sal_aui_msg_' . get_current_user_id() );
		if ( is_array( $raw ) && ! empty( $raw ) ) {
			delete_transient( 'sal_aui_msg_' . get_current_user_id() );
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
		<p class="sal-footer">
			<?php
			printf(
				/* translators: %s: author name */
				esc_html__( 'Made with ❤ by %s', 'site-alerts' ),
				'<a href="https://koulaxizis.gr" target="_blank" rel="noopener noreferrer">Christos Koulaxizis</a>'
			);
			?>
			<span class="sal-muted"> · </span>
			<a href="https://glarolykoi.net" target="_blank" rel="noopener noreferrer">glarolykoi.net</a>
			<span class="sal-muted"> · </span>
			<?php esc_html_e( 'More plugins at', 'site-alerts' ); ?>
			<a href="https://noxpress.tech" target="_blank" rel="noopener noreferrer">noxpress.tech</a>
		</p>
		<p class="sal-footer-cta">
			<a class="sal-kofi" href="https://noxpress.tech/support/" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( '♡ Στήριξε το Noxpress', 'site-alerts' ); ?>
			</a>
			<a class="sal-footer-dash" href="<?php echo esc_url( admin_url( 'admin.php?page=noxpress' ) ); ?>">
				<?php esc_html_e( 'Noxpress Dashboard', 'site-alerts' ); ?>
			</a>
		</p>
		<?php
	}

	/** Suggested text for the privacy policy (Settings → Privacy), Bible §12. */
	public static function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'Το Site Alerts στέλνει στον διαχειριστή του καταστήματος email με αριθμούς για τη λειτουργία του site (παραγγελίες, επισκέπτες, εργασίες, αντίγραφα). Δεν αποθηκεύει και δεν στέλνει προσωπικά δεδομένα πελατών ή επισκεπτών.', 'site-alerts' ) . '</p>';
		wp_add_privacy_policy_content( 'Site Alerts', wp_kses_post( $text ) );
	}
}
