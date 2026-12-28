<?php
/**
 * RS_Guide — the Author Portal guide PDF (1.30.0).
 *
 * One PDF of the Media Library for every beneficiary, chosen in
 * «RS Αποστολή» (or with the guide-set ability):
 *  - a fixed address, the portal page with ?rs_guide=pdf, that serves
 *    whichever file is chosen today, so links in e-mails and in the guide
 *    itself keep working when the file is replaced;
 *  - «Οδηγός χρήσης (PDF)» below the sign-in form (when public) and in
 *    the portal (always, for a signed-in beneficiary);
 *  - «Στείλε μου τον οδηγό»: the guide as an attachment, only to an
 *    address on file, in the background, with the per-IP limit of the
 *    other sign-in e-mails and its own limit per beneficiary (3 an hour).
 *    The answer is always the same, so it shows no address.
 */

defined( 'ABSPATH' ) || exit;

final class RS_Guide {

	const OPT  = 'rs_portal_guide';
	const HOOK = 'rs_portal_guide_send';
	const QV   = 'rs_guide';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'route' ), 11 );
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
	}

	/** @return array{id:int,public:bool} */
	public static function settings(): array {
		$s = get_option( self::OPT, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'id'     => isset( $s['id'] ) ? (int) $s['id'] : 0,
			'public' => ! isset( $s['public'] ) || (bool) $s['public'],
		);
	}

	/** @return array|WP_Error */
	public static function save( int $id, bool $public ) {
		if ( $id > 0 ) {
			$a = RS_Mailout::attachment_info( $id );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
		}
		update_option(
			self::OPT,
			array(
				'id'     => max( 0, $id ),
				'public' => $public,
			),
			false
		);
		return self::settings();
	}

	/** The guide file, or null when none is set or it is missing. */
	public static function file(): ?array {
		$s = self::settings();
		if ( $s['id'] <= 0 ) {
			return null;
		}
		$a = RS_Mailout::attachment_info( $s['id'] );
		return is_wp_error( $a ) ? null : $a;
	}

	/** The fixed address of the guide: the portal page (else the home page) with ?rs_guide=pdf. */
	public static function url(): string {
		return add_query_arg( self::QV, 'pdf', RS_Portal::page_url() );
	}

	public static function info(): array {
		$s = self::settings();
		$f = self::file();
		return array(
			'attachment_id' => $s['id'],
			'public'        => $s['public'],
			'set'           => null !== $f,
			'name'          => $f ? $f['name'] : '',
			'bytes'         => $f ? $f['bytes'] : 0,
			'url'           => $f ? self::url() : '',
		);
	}

	/* =====================================================================
	 * Front end
	 * =================================================================== */

	public static function route(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public download, nothing changes.
		if ( isset( $_GET[ self::QV ] ) && 'pdf' === $_GET[ self::QV ] ) {
			self::serve();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked right below.
		if ( ! isset( $_POST['rs_portal_guide'] ) ) {
			return;
		}
		if ( ! isset( $_POST['rs_portal_guide_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rs_portal_guide_nonce'] ) ), 'rs_portal_guide' )
			|| ! RS_Portal::same_origin_post() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked with is_email() and compared only.
		$email = isset( $_POST['rs_guide_email'] ) ? trim( (string) wp_unslash( $_POST['rs_guide_email'] ) ) : '';
		$back  = RS_Portal::portal_url();

		// Same per-IP limit as the key and link e-mails; every request
		// counts, known address or not.
		if ( RS_Portal::too_many_attempts( 'reset' ) ) {
			wp_safe_redirect( add_query_arg( 'rs_pt_msg', 'rl', $back ) );
			exit;
		}
		RS_Portal::record_attempt( 'reset' );

		if ( is_email( $email ) && null !== self::file() ) {
			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::HOOK, array( $email ), 'revenue-splitter' );
			} else {
				wp_schedule_single_event( time(), self::HOOK, array( $email ) );
			}
		}
		wp_safe_redirect( add_query_arg( 'rs_pt_msg', 'gq', $back ) );
		exit;
	}

	/** Streams the current guide (public, or to a signed-in beneficiary). */
	private static function serve(): void {
		$s = self::settings();
		$f = self::file();
		if ( null === $f ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		if ( ! $s['public'] && null === RS_Portal::current() ) {
			wp_safe_redirect( RS_Portal::page_url() );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Length: ' . (string) $f['bytes'] );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $f['name'] ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$fh = fopen( $f['path'], 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false !== $fh ) {
			RS_Vault::stream( $fh, (int) $f['bytes'] );
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		exit;
	}

	/** Background half of «Στείλε μου τον οδηγό». */
	public static function send( $email ): void {
		$email = is_string( $email ) ? trim( $email ) : '';
		$who   = '' !== $email ? RS_Emails::name_for_email( $email ) : '';
		$f     = self::file();
		if ( '' === $who || null === $f || ! self::allowed( $who ) ) {
			return;
		}
		$to = RS_Emails::get_email( $who );
		if ( '' === $to ) {
			return;
		}
		RS_Emails::send_guide( $who, $to, $f['path'], self::url() );
	}

	private static function allowed( string $who ): bool {
		$k = 'rs_rl_g_' . md5( $who );
		$n = (int) get_transient( $k );
		if ( $n >= RS_Portal::RESET_MAX ) {
			return false;
		}
		set_transient( $k, $n + 1, RS_Portal::RESET_WIN );
		return true;
	}

	/** The link and the form below the sign-in form. */
	public static function render_login(): void {
		if ( null === self::file() ) {
			return;
		}
		$s = self::settings();
		?>
		<details class="rs-pt-forgot">
			<summary><?php esc_html_e( 'Στείλε μου τον οδηγό', 'revenue-splitter' ); ?></summary>
			<form method="post" class="rs-pt-reset">
				<?php wp_nonce_field( 'rs_portal_guide', 'rs_portal_guide_nonce' ); ?>
				<p><?php esc_html_e( 'Γράψε το email που έχεις δώσει στον εκδότη και θα λάβεις τον οδηγό χρήσης του portal σε PDF.', 'revenue-splitter' ); ?></p>
				<label for="rs-guide-email"><?php esc_html_e( 'Email', 'revenue-splitter' ); ?></label>
				<input type="email" id="rs-guide-email" name="rs_guide_email" required autocomplete="email" />
				<button type="submit" name="rs_portal_guide" value="1"><?php esc_html_e( 'Στείλε μου τον οδηγό', 'revenue-splitter' ); ?></button>
			</form>
		</details>
		<?php if ( $s['public'] ) : ?>
			<p class="rs-pt-guide"><a href="<?php echo esc_url( self::url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Οδηγός χρήσης (PDF)', 'revenue-splitter' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	/** The link inside the portal. */
	public static function render_dashboard(): void {
		if ( null === self::file() ) {
			return;
		}
		?>
		<p class="rs-pt-guide"><a href="<?php echo esc_url( self::url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Οδηγός χρήσης (PDF)', 'revenue-splitter' ); ?></a></p>
		<?php
	}
}
