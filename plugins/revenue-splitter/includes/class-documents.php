<?php
/**
 * RS_Documents — a creator's documents in the Author Portal (1.28.0).
 *
 * Asked by Christos 2026-12-25; design and his answers (cards):
 * notes/rs-acquisition-docs/01-sxediasmos.md. The publisher uploads the
 * documents it issues to a creator (τίτλοι κτήσης, payment receipts, other
 * documents); the creator sees them in «Τα έγγραφά σου» and gets an e-mail
 * when a new one is there.
 *
 * Files:
 *  - uploads/noxpress-rs-docs-<12 hex>/ (Bible §12 «Ιδιωτικά αρχεία»):
 *    empty index.php, .htaccess and web.config with deny, and file names
 *    made from an HMAC of the plugin's own secret, so they cannot be guessed
 *    even on a server that ignores .htaccess (nginx). 1.28.1: each file is
 *    stored as "<name>.<ext>.php" behind a PHP line that stops at once
 *    (RS_Vault), so no server sends its bytes. The admin screen warns when
 *    a stored test file can still be read from the browser.
 *  - PDF, JPG or PNG, recognised by their first bytes, at most 10 MB.
 *  - Served only by PHP: to the signed-in beneficiary who owns the document
 *    (portal session + nonce), or to shop managers (admin-post, nonce +
 *    capability). Never a media URL. no-store, nosniff, sandbox CSP.
 *
 * E-mails (fixed rules, Chris 2026-12-25):
 *  - A document added with «notify» sends one e-mail: «a new document is in
 *    your portal», with a one-time login link (RS_Portal::login_link, 72
 *    hours, confirm button). The document itself is never attached.
 *  - Never twice: a document that was e-mailed (or covered by a summary)
 *    is never e-mailed again, and the same file for the same person is
 *    refused as a duplicate (sha256).
 *  - Past documents go in without e-mails; afterwards one summary e-mail per
 *    creator, once, started by the publisher's button.
 *  - Test mode (on until the publisher turns it off): every e-mail goes to
 *    the test address only (default: the site's admin address), marked
 *    «[ΔΟΚΙΜΗ]», and the real e-mail stays pending. Turning test mode off
 *    sends nothing by itself: «Στείλε τα εκκρεμή» does.
 *  - Every attempt is logged (rs_docs_log, last 500), with the address
 *    masked.
 *
 * Options (autoload off): rs_docs (id → document), rs_docs_settings,
 * rs_docs_log, rs_docs_summary (beneficiary → ISO time of the summary),
 * rs_docs_dir (folder suffix), rs_docs_secret (HMAC secret of file names).
 * rs_docs_vault (1.28.1: files of 1.28.0 wrapped, RS_Vault), rs_docs_alerted
 * (1.28.2: id → time the admin was told the file is missing; daily check
 * on RS_Emails::CRON_HOOK, one e-mail per check).
 * Transients: rs_docs_msg_* (PRG notices), rs_docs_probe2 (folder check).
 *
 * Deviation from the Bible (§9), as in RS_Statements: the e-mails the
 * creators read are fixed Greek, so an English admin never sends a creator
 * an English e-mail by accident.
 */

defined( 'ABSPATH' ) || exit;

final class RS_Documents {

	const SLUG       = 'revenue-splitter-documents';
	const OPT_DOCS   = 'rs_docs';
	const OPT_SET    = 'rs_docs_settings';
	const OPT_LOG    = 'rs_docs_log';
	const OPT_SUM    = 'rs_docs_summary';
	const OPT_VAULT  = 'rs_docs_vault';
	const OPT_ALERT  = 'rs_docs_alerted';
	const OPT_DIR    = 'rs_docs_dir';
	const OPT_SECRET = 'rs_docs_secret';
	const NONCE      = 'rs_docs_admin';
	const DL_NONCE   = 'rs_doc_dl';

	const MAX_BYTES = 10485760; // 10 MB.
	const B64_BYTES = 2097152;  // 2 MB through content_base64.
	const ZIP_FILES = 300;
	const ZIP_BYTES = 209715200; // 200 MB uncompressed in one ZIP.
	const LOG_MAX   = 500;
	const LABEL_MAX = 200;

	/** Document types and the label the creator reads. */
	const TYPES = array(
		'titlos'   => 'Τίτλος κτήσης',
		'apodeixi' => 'Απόδειξη πληρωμής',
		'other'    => 'Έγγραφο',
	);

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'migrate' ), 5 );
		add_action( RS_Emails::CRON_HOOK, array( __CLASS__, 'daily_check' ), 40 );
		add_action( 'init', array( __CLASS__, 'route_portal' ), 11 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 9 );
		add_action( 'admin_init', array( __CLASS__, 'route_admin' ) );
		add_action( 'admin_post_rs_doc_admin', array( __CLASS__, 'stream_admin' ) );
	}

	/* =====================================================================
	 * Storage
	 * =================================================================== */

	private static function read_json( string $opt ): array {
		$raw = get_option( $opt, '' );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		$d = '' !== (string) $raw ? json_decode( (string) $raw, true ) : null;
		return is_array( $d ) ? $d : array();
	}

	private static function write_json( string $opt, array $value ): void {
		update_option( $opt, wp_json_encode( $value, JSON_UNESCAPED_UNICODE ), false );
	}

	/** @return array<string,array> id → document. */
	public static function all(): array {
		$out = array();
		foreach ( self::read_json( self::OPT_DOCS ) as $id => $d ) {
			if ( is_array( $d ) && preg_match( '/^[0-9a-f]{12}$/', (string) $id ) ) {
				$out[ (string) $id ] = $d;
			}
		}
		return $out;
	}

	private static function save_all( array $docs ): void {
		self::write_json( self::OPT_DOCS, $docs );
	}

	public static function get( string $id ): ?array {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/** A beneficiary's documents, newest date first. */
	public static function of( string $ben ): array {
		$rows = array();
		foreach ( self::all() as $d ) {
			if ( (string) ( $d['ben'] ?? '' ) === $ben ) {
				$rows[] = $d;
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( (string) $b['date'] . (string) $b['added'], (string) $a['date'] . (string) $a['added'] );
			}
		);
		return $rows;
	}

	/** @return array{test:bool,test_to:string,page:int} */
	public static function settings(): array {
		$raw = self::read_json( self::OPT_SET );
		$to  = isset( $raw['test_to'] ) && is_string( $raw['test_to'] ) && is_email( $raw['test_to'] ) ? strtolower( $raw['test_to'] ) : '';
		return array(
			// Test mode is on until the publisher turns it off.
			'test'    => ! isset( $raw['test'] ) || ! empty( $raw['test'] ),
			'test_to' => $to,
			'page'    => isset( $raw['page'] ) ? absint( $raw['page'] ) : 0,
		);
	}

	private static function save_settings( array $s ): void {
		self::write_json(
			self::OPT_SET,
			array(
				'test'    => ! empty( $s['test'] ),
				'test_to' => (string) ( $s['test_to'] ?? '' ),
				'page'    => absint( $s['page'] ?? 0 ),
			)
		);
	}

	/** Where test e-mails go: the test address, else the site's admin address. */
	public static function test_address(): string {
		$s = self::settings();
		if ( '' !== $s['test_to'] ) {
			return $s['test_to'];
		}
		$a = (string) get_option( 'admin_email', '' );
		return is_email( $a ) ? $a : '';
	}

	private static function secret(): string {
		$s = (string) get_option( self::OPT_SECRET, '' );
		if ( strlen( $s ) < 32 ) {
			$s = wp_generate_password( 64, false, false );
			update_option( self::OPT_SECRET, $s, false );
		}
		return $s;
	}

	/** The private folder (made on first use), or '' when it cannot be made. */
	public static function dir(): string {
		$suffix = (string) get_option( self::OPT_DIR, '' );
		if ( ! preg_match( '/^[0-9a-f]{12}$/', $suffix ) ) {
			$suffix = bin2hex( random_bytes( 6 ) );
			update_option( self::OPT_DIR, $suffix, false );
		}
		$up  = wp_get_upload_dir();
		$dir = rtrim( (string) $up['basedir'], '/\\' ) . '/noxpress-rs-docs-' . $suffix;
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $f => $body ) {
			if ( ! file_exists( $dir . '/' . $f ) ) {
				file_put_contents( $dir . '/' . $f, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return $dir;
	}

	/** Public URL of the folder (only for the browser check). */
	private static function dir_url(): string {
		$up = wp_get_upload_dir();
		return rtrim( (string) $up['baseurl'], '/' ) . '/noxpress-rs-docs-' . (string) get_option( self::OPT_DIR, '' );
	}

	private static function file_name( string $id, string $ext ): string {
		return substr( hash_hmac( 'sha256', $id, self::secret() ), 0, 32 ) . '.' . $ext . '.php';
	}

	/**
	 * 1.28.1: wraps the files stored by 1.28.0 (RS_Vault), once. Runs on
	 * init, not only in admin, so a server that ignores .htaccess stops
	 * serving them as soon as the update is in.
	 */
	public static function migrate(): void {
		if ( '1' === (string) get_option( self::OPT_VAULT, '' ) ) {
			return;
		}
		$all     = self::all();
		$ok      = true;
		$changed = false;
		foreach ( $all as $id => $d ) {
			$name = (string) ( $d['file'] ?? '' );
			if ( '' === $name || RS_Vault::wrapped( $name ) ) {
				continue;
			}
			$f = self::path( $d );
			if ( '' === $f ) {
				continue;
			}
			if ( '' === RS_Vault::wrap_existing( $f ) ) {
				$ok = false;
				continue;
			}
			$all[ $id ]['file'] = $name . '.php';
			$changed            = true;
		}
		if ( $changed ) {
			self::save_all( $all );
		}
		if ( $ok ) {
			update_option( self::OPT_VAULT, '1', false );
		}
	}

	/** Full path of a document's file, or '' when it is missing. */
	public static function path( array $d ): string {
		$name = (string) ( $d['file'] ?? '' );
		if ( ! preg_match( '/^[0-9a-f]{32}\.(pdf|jpg|png)(\.php)?$/', $name ) ) {
			return '';
		}
		$dir = self::dir();
		$f   = '' !== $dir ? $dir . '/' . $name : '';
		return '' !== $f && is_file( $f ) ? $f : '';
	}

	/** Kind of file from its first bytes: pdf | jpg | png | ''. */
	public static function sniff( string $bytes ): string {
		if ( 0 === strncmp( $bytes, '%PDF-', 5 ) ) {
			return 'pdf';
		}
		if ( 0 === strncmp( $bytes, "\xFF\xD8\xFF", 3 ) ) {
			return 'jpg';
		}
		if ( 0 === strncmp( $bytes, "\x89PNG\r\n\x1a\n", 8 ) ) {
			return 'png';
		}
		return '';
	}

	const MIME = array(
		'pdf' => 'application/pdf',
		'jpg' => 'image/jpeg',
		'png' => 'image/png',
	);

	/* =====================================================================
	 * Adding, replacing, deleting
	 * =================================================================== */

	/**
	 * Checks a new document and, unless $dry, stores it and (with notify)
	 * sends its e-mail.
	 *
	 * @param array  $in    beneficiary, type, date, amount, label, notify.
	 * @param string $bytes The file.
	 * @param bool   $dry   Only check.
	 * @param string $by    Who adds it (user id or «ability»), for the record.
	 * @return array|WP_Error The document (without its file name), plus «email».
	 */
	public static function add( array $in, string $bytes, bool $dry, string $by = '' ) {
		$ben = trim( (string) ( $in['beneficiary'] ?? '' ) );
		if ( '' === $ben || ! in_array( $ben, RS_Beneficiaries::collect_names(), true ) ) {
			return new WP_Error( 'rs_doc_ben', __( 'Άγνωστος δικαιούχος: το όνομα πρέπει να είναι ακριβώς όπως στους καταμερισμούς.', 'revenue-splitter' ) );
		}
		$type = (string) ( $in['type'] ?? '' );
		if ( ! isset( self::TYPES[ $type ] ) ) {
			return new WP_Error( 'rs_doc_type', __( 'Ο τύπος είναι titlos, apodeixi ή other.', 'revenue-splitter' ) );
		}
		$date = (string) ( $in['date'] ?? '' );
		$dt   = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $date ) {
			return new WP_Error( 'rs_doc_date', __( 'Η ημερομηνία είναι YYYY-MM-DD.', 'revenue-splitter' ) );
		}
		$amount = null;
		if ( isset( $in['amount'] ) && '' !== $in['amount'] ) {
			$p = RS_Ledger::parse_amount( $in['amount'] );
			if ( empty( $p['ok'] ) || (float) $p['amount'] < 0 ) {
				return new WP_Error( 'rs_doc_amount', __( 'Μη έγκυρο ποσό.', 'revenue-splitter' ) );
			}
			$amount = round( (float) $p['amount'], 2 );
		}
		$label = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) ( $in['label'] ?? '' ) ) ) );
		if ( function_exists( 'mb_substr' ) ) {
			$label = mb_substr( $label, 0, self::LABEL_MAX );
		}
		$size = strlen( $bytes );
		if ( $size < 1 || $size > self::MAX_BYTES ) {
			return new WP_Error( 'rs_doc_size', __( 'Το αρχείο λείπει ή είναι πάνω από 10 MB.', 'revenue-splitter' ) );
		}
		$ext = self::sniff( $bytes );
		if ( '' === $ext ) {
			return new WP_Error( 'rs_doc_kind', __( 'Δεκτά μόνο PDF, JPG και PNG.', 'revenue-splitter' ) );
		}
		$sha = hash( 'sha256', $bytes );
		$all = self::all();
		foreach ( $all as $d ) {
			if ( (string) $d['ben'] === $ben && hash_equals( (string) $d['sha'], $sha ) ) {
				return new WP_Error( 'rs_doc_dup', __( 'Το ίδιο αρχείο υπάρχει ήδη για αυτόν τον δικαιούχο.', 'revenue-splitter' ), array( 'id' => (string) $d['id'] ) );
			}
		}
		$doc = array(
			'id'     => bin2hex( random_bytes( 6 ) ),
			'ben'    => $ben,
			'type'   => $type,
			'date'   => $date,
			'amount' => $amount,
			'label'  => $label,
			'ext'    => $ext,
			'size'   => $size,
			'sha'    => $sha,
			'file'   => '',
			'added'  => gmdate( 'c' ),
			'by'     => $by,
			'notify' => ! empty( $in['notify'] ),
			'mailed' => '',
			'via'    => '',
		);
		$email = RS_Emails::get_email( $ben );
		if ( $dry ) {
			$out             = self::public_row( $doc );
			$out['dry_run']  = true;
			$out['email']    = ! $doc['notify'] ? 'none' : ( '' === $email ? 'no_email' : ( self::settings()['test'] ? 'test' : 'would_send' ) );
			return $out;
		}
		$dir = self::dir();
		if ( '' === $dir ) {
			return new WP_Error( 'rs_doc_dir', __( 'Δεν φτιάχτηκε ο ιδιωτικός φάκελος των εγγράφων.', 'revenue-splitter' ) );
		}
		$doc['file'] = self::file_name( $doc['id'], $ext );
		if ( ! RS_Vault::write( $dir . '/' . $doc['file'], $bytes ) ) {
			return new WP_Error( 'rs_doc_write', __( 'Το αρχείο δεν γράφτηκε.', 'revenue-splitter' ) );
		}
		$all              = self::all();
		$all[ $doc['id'] ] = $doc;
		self::save_all( $all );

		$out          = self::public_row( $doc );
		$out['email'] = $doc['notify'] ? self::notify( $doc['id'] ) : 'none';
		return $out;
	}

	/** Replaces a document's file (same person). No e-mail. */
	public static function replace( string $id, string $bytes ) {
		$d = self::get( $id );
		if ( null === $d ) {
			return new WP_Error( 'rs_doc_missing', __( 'Το έγγραφο δεν βρέθηκε.', 'revenue-splitter' ) );
		}
		$size = strlen( $bytes );
		$ext  = self::sniff( $bytes );
		if ( $size < 1 || $size > self::MAX_BYTES || '' === $ext ) {
			return new WP_Error( 'rs_doc_kind', __( 'Δεκτά μόνο PDF, JPG και PNG, έως 10 MB.', 'revenue-splitter' ) );
		}
		$dir = self::dir();
		$old = self::path( $d );
		$new = self::file_name( $id . '-' . bin2hex( random_bytes( 4 ) ), $ext );
		if ( '' === $dir || ! RS_Vault::write( $dir . '/' . $new, $bytes ) ) {
			return new WP_Error( 'rs_doc_write', __( 'Το αρχείο δεν γράφτηκε.', 'revenue-splitter' ) );
		}
		$all             = self::all();
		$all[ $id ]['file'] = $new;
		$all[ $id ]['ext']  = $ext;
		$all[ $id ]['size'] = $size;
		$all[ $id ]['sha']  = hash( 'sha256', $bytes );
		$all[ $id ]['replaced'] = gmdate( 'c' );
		self::save_all( $all );
		if ( '' !== $old ) {
			wp_delete_file( $old );
		}
		return self::public_row( $all[ $id ] );
	}

	public static function delete( string $id ): bool {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		$f = self::path( $all[ $id ] );
		if ( '' !== $f ) {
			wp_delete_file( $f );
		}
		unset( $all[ $id ] );
		self::save_all( $all );
		return true;
	}

	/** A document as the abilities and the export give it (no file name). */
	public static function public_row( array $d ): array {
		return array(
			'id'          => (string) $d['id'],
			'beneficiary' => (string) $d['ben'],
			'type'        => (string) $d['type'],
			'date'        => (string) $d['date'],
			'amount'      => null === $d['amount'] ? null : (float) $d['amount'],
			'label'       => (string) $d['label'],
			'kind'        => (string) $d['ext'],
			'size'        => (int) $d['size'],
			'sha256'      => (string) $d['sha'],
			'added'       => (string) $d['added'],
			'notify'      => ! empty( $d['notify'] ),
			'mailed'      => (string) ( $d['mailed'] ?? '' ),
			'mailed_via'  => (string) ( $d['via'] ?? '' ),
			'missing'     => self::missing( $d ),
		);
	}

	/**
	 * 1.28.2: true when a stored document has lost its file (deleted on the
	 * server, e.g. by a host's virus scanner). A dry-run row has no file yet.
	 */
	public static function missing( array $d ): bool {
		return '' !== (string) ( $d['file'] ?? '' ) && '' === self::path( $d );
	}

	/** Ids of the documents whose file is missing. */
	public static function missing_ids(): array {
		$out = array();
		foreach ( self::all() as $id => $d ) {
			if ( self::missing( $d ) ) {
				$out[] = (string) $id;
			}
		}
		return $out;
	}

	/** Daily hook (RS_Emails::CRON_HOOK). */
	public static function daily_check(): void {
		self::check_files();
	}

	/**
	 * 1.28.2, daily (RS_Emails::CRON_HOOK): every file must exist and still
	 * have its sha256. One e-mail lists the documents that went wrong since
	 * the last check; a document is listed again only after it was fixed and
	 * went wrong again.
	 *
	 * @return string[] Ids found missing or damaged.
	 */
	public static function check_files(): array {
		$bad = array();
		foreach ( self::all() as $id => $d ) {
			if ( '' === (string) ( $d['file'] ?? '' ) ) {
				continue;
			}
			$f     = self::path( $d );
			$bytes = '' === $f ? null : RS_Vault::read( $f );
			if ( null === $bytes || hash( 'sha256', $bytes ) !== (string) $d['sha'] ) {
				$bad[] = (string) $id;
			}
		}
		self::alert_missing( $bad, true );
		return $bad;
	}

	/**
	 * E-mails the admin (in test mode the test address) about documents
	 * whose file is missing, once per document. With $full the list is the
	 * whole set: documents no longer on it are forgotten (fixed).
	 *
	 * @param string[] $ids
	 */
	public static function alert_missing( array $ids, bool $full = false ): void {
		$done = self::read_json( self::OPT_ALERT );
		if ( $full ) {
			$done = array_intersect_key( $done, array_flip( $ids ) );
		}
		$new = array();
		foreach ( $ids as $id ) {
			if ( empty( $done[ $id ] ) ) {
				$new[] = $id;
			}
		}
		if ( empty( $new ) ) {
			if ( $full ) {
				self::write_json( self::OPT_ALERT, $done );
			}
			return;
		}
		$test = self::settings()['test'];
		$to   = $test ? self::test_address() : (string) get_option( 'admin_email', '' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$items = '';
		foreach ( $new as $id ) {
			$d = self::get( $id );
			if ( null !== $d ) {
				$items .= '<li>' . esc_html( (string) $d['ben'] . ': ' . self::title( $d ) . ' (' . self::dmy( (string) $d['date'] ) . ')' ) . '</li>';
			}
		}
		$inner = '<h2 style="margin:0 0 14px;color:#f6f4ff;">Λείπουν αρχεία εγγράφων</h2>'
			. '<p style="margin:0 0 6px;">Στο Revenue Splitter → «RS Έγγραφα» τα παρακάτω έγγραφα δεν έχουν πια το αρχείο τους (σβήστηκε ή άλλαξε στον server, π.χ. από antivirus του host). Ο δικαιούχος βλέπει «δεν είναι διαθέσιμο» και δεν φεύγει email γι\' αυτά:</p>'
			. '<ul style="margin:0 0 10px;padding-left:20px;">' . $items . '</ul>'
			. '<p style="margin:0 0 10px;">Ανέβασέ τα ξανά με «Αντικατάσταση» από το αρχικό σου αντίγραφο.</p>'
			. '<p style="margin:0;"><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '" style="color:#b9a6ff;">Άνοιγμα του «RS Έγγραφα»</a></p>';
		$subj = sprintf( 'Revenue Splitter: λείπουν %d αρχεία εγγράφων', count( $new ) );
		if ( $test ) {
			$subj = '[ΔΟΚΙΜΗ] ' . $subj;
		}
		$ok = wp_mail( $to, $subj, RS_Emails::wrap( $inner ), array( 'Content-Type: text/html; charset=UTF-8' ) );
		self::log(
			array(
				'kind'   => 'missing',
				'ben'    => '',
				'docs'   => $new,
				'to'     => self::mask( $to ),
				'test'   => $test,
				'result' => $ok ? 'sent' : 'failed',
			)
		);
		if ( $ok ) {
			foreach ( $new as $id ) {
				$done[ $id ] = gmdate( 'c' );
			}
		}
		self::write_json( self::OPT_ALERT, $done );
	}

	/** The type's name on screen (translated in the admin). */
	public static function type_label( string $type ): string {
		if ( 'titlos' === $type ) {
			return __( 'Τίτλος κτήσης', 'revenue-splitter' );
		}
		if ( 'apodeixi' === $type ) {
			return __( 'Απόδειξη πληρωμής', 'revenue-splitter' );
		}
		return __( 'Έγγραφο', 'revenue-splitter' );
	}

	/** The type's label, or the document's own label when it has one. */
	public static function title( array $d ): string {
		$t = self::TYPES[ (string) $d['type'] ] ?? self::TYPES['other'];
		return '' !== (string) $d['label'] ? (string) $d['label'] : $t;
	}

	/* =====================================================================
	 * E-mails
	 * =================================================================== */

	/** «a***@example.com» for the log. */
	public static function mask( string $email ): string {
		$at = strpos( $email, '@' );
		return false === $at ? '' : substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}

	private static function log( array $row ): void {
		$log   = self::read_json( self::OPT_LOG );
		$log[] = $row + array( 'at' => gmdate( 'c' ) );
		if ( count( $log ) > self::LOG_MAX ) {
			$log = array_slice( $log, -self::LOG_MAX );
		}
		self::write_json( self::OPT_LOG, $log );
	}

	public static function log_rows(): array {
		return array_reverse( self::read_json( self::OPT_LOG ) );
	}

	/**
	 * Sends a document's e-mail, at most once for real.
	 *
	 * @return string sent | test | already | no_email | no_test_address | failed | missing | missing_file
	 */
	public static function notify( string $id ): string {
		$d = self::get( $id );
		if ( null === $d ) {
			return 'missing';
		}
		if ( '' !== (string) ( $d['mailed'] ?? '' ) ) {
			return 'already';
		}
		$ben  = (string) $d['ben'];
		if ( self::missing( $d ) ) {
			self::log( array( 'kind' => 'doc', 'ben' => $ben, 'docs' => array( $id ), 'to' => '', 'test' => false, 'result' => 'missing_file' ) );
			return 'missing_file';
		}
		$real = RS_Emails::get_email( $ben );
		if ( '' === $real ) {
			self::log( array( 'kind' => 'doc', 'ben' => $ben, 'docs' => array( $id ), 'to' => '', 'test' => false, 'result' => 'no_email' ) );
			return 'no_email';
		}
		$test = self::settings()['test'];
		$to   = $test ? self::test_address() : $real;
		if ( '' === $to ) {
			return 'no_test_address';
		}
		$type  = self::TYPES[ (string) $d['type'] ] ?? self::TYPES['other'];
		$what  = 'titlos' === $d['type'] ? 'Νέος τίτλος κτήσης στο portal σου' : ( 'apodeixi' === $d['type'] ? 'Νέα απόδειξη πληρωμής στο portal σου' : 'Νέο έγγραφο στο portal σου' );
		$link  = RS_Portal::login_link( $ben, $real );
		$inner = '<h2 style="margin:0 0 14px;color:#f6f4ff;">' . esc_html( $what ) . '</h2>'
			. '<p style="margin:0 0 10px;">Γεια σου <strong>' . esc_html( $ben ) . '</strong>,</p>'
			. '<p style="margin:0 0 10px;">Στο Author Portal σου υπάρχει πλέον: <strong>' . esc_html( self::title( $d ) ) . '</strong> (' . esc_html( $type ) . ', ' . esc_html( self::dmy( (string) $d['date'] ) ) . ').</p>'
			. self::link_block( $link )
			. '<p style="margin:0;color:#b7b2d6;font-size:12px;">Για την ασφάλειά σου, το έγγραφο δεν επισυνάπτεται: το βλέπεις μόνο μέσα στο portal.</p>';
		$subj  = $what;
		$ok    = self::mail( $to, $subj, $inner, $test, $ben );
		self::log(
			array(
				'kind'   => 'doc',
				'ben'    => $ben,
				'docs'   => array( $id ),
				'to'     => self::mask( $to ),
				'test'   => $test,
				'result' => $ok ? ( $test ? 'test' : 'sent' ) : 'failed',
			)
		);
		if ( ! $ok ) {
			return 'failed';
		}
		if ( ! $test ) {
			$all = self::all();
			if ( isset( $all[ $id ] ) ) {
				$all[ $id ]['mailed'] = gmdate( 'c' );
				$all[ $id ]['via']    = 'doc';
				self::save_all( $all );
			}
			return 'sent';
		}
		return 'test';
	}

	/** Documents that wait for their real e-mail (notify on, not mailed). */
	public static function pending(): array {
		$ids = array();
		foreach ( self::all() as $id => $d ) {
			if ( ! empty( $d['notify'] ) && '' === (string) ( $d['mailed'] ?? '' ) && '' !== RS_Emails::get_email( (string) $d['ben'] ) ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}

	/**
	 * One summary e-mail for a beneficiary: what is in their portal. For real
	 * only once per person; afterwards every document then in the portal
	 * counts as e-mailed.
	 *
	 * @return string sent | test | already | none | no_email | no_test_address | failed
	 */
	public static function send_summary( string $ben ): string {
		$test = self::settings()['test'];
		$sum  = self::read_json( self::OPT_SUM );
		if ( ! $test && ! empty( $sum[ $ben ] ) ) {
			return 'already';
		}
		$docs = self::of( $ben );
		if ( empty( $docs ) ) {
			return 'none';
		}
		// 1.28.2: a document without its file is left out (and not marked).
		$docs = array_values(
			array_filter(
				$docs,
				function ( $d ) {
					return ! self::missing( $d );
				}
			)
		);
		if ( empty( $docs ) ) {
			return 'missing_file';
		}
		$real = RS_Emails::get_email( $ben );
		if ( '' === $real ) {
			return 'no_email';
		}
		$to = $test ? self::test_address() : $real;
		if ( '' === $to ) {
			return 'no_test_address';
		}
		$count = array();
		$years = array();
		foreach ( $docs as $d ) {
			$t           = (string) $d['type'];
			$count[ $t ] = ( $count[ $t ] ?? 0 ) + 1;
			$years[]     = substr( (string) $d['date'], 0, 4 );
		}
		$years = array_unique( $years );
		sort( $years );
		$names = array(
			'titlos'   => array( 'τίτλος κτήσης', 'τίτλοι κτήσης' ),
			'apodeixi' => array( 'απόδειξη πληρωμής', 'αποδείξεις πληρωμών' ),
			'other'    => array( 'άλλο έγγραφο', 'άλλα έγγραφα' ),
		);
		$items = '';
		foreach ( $names as $t => $n ) {
			if ( ! empty( $count[ $t ] ) ) {
				$items .= '<li>' . esc_html( $count[ $t ] . ' ' . ( 1 === $count[ $t ] ? $n[0] : $n[1] ) ) . '</li>';
			}
		}
		$span  = count( $years ) > 1 ? reset( $years ) . '–' . end( $years ) : (string) reset( $years );
		$inner = '<h2 style="margin:0 0 14px;color:#f6f4ff;">Τα έγγραφά σου είναι στο portal</h2>'
			. '<p style="margin:0 0 10px;">Γεια σου <strong>' . esc_html( $ben ) . '</strong>,</p>'
			. '<p style="margin:0 0 6px;">Στο Author Portal σου, στην ενότητα «Τα έγγραφά σου», υπάρχουν πλέον τα έγγραφα των ετών ' . esc_html( $span ) . ':</p>'
			. '<ul style="margin:0 0 10px;padding-left:20px;">' . $items . '</ul>'
			. '<p style="margin:0 0 10px;">Από εδώ και πέρα, κάθε νέο έγγραφο θα σου έρχεται με email μόλις ανέβει.</p>'
			. self::link_block( RS_Portal::login_link( $ben, $real ) )
			. '<p style="margin:0;color:#b7b2d6;font-size:12px;">Για την ασφάλειά σου, τα έγγραφα δεν επισυνάπτονται: τα βλέπεις μόνο μέσα στο portal.</p>';
		$ok    = self::mail( $to, 'Τα έγγραφά σου είναι στο portal', $inner, $test, $ben );
		self::log(
			array(
				'kind'   => 'summary',
				'ben'    => $ben,
				'docs'   => array_column( $docs, 'id' ),
				'to'     => self::mask( $to ),
				'test'   => $test,
				'result' => $ok ? ( $test ? 'test' : 'sent' ) : 'failed',
			)
		);
		if ( ! $ok ) {
			return 'failed';
		}
		if ( $test ) {
			return 'test';
		}
		$sum[ $ben ] = gmdate( 'c' );
		self::write_json( self::OPT_SUM, $sum );
		$all = self::all();
		foreach ( $docs as $d ) {
			if ( isset( $all[ $d['id'] ] ) && '' === (string) ( $all[ $d['id'] ]['mailed'] ?? '' ) ) {
				$all[ $d['id'] ]['mailed'] = gmdate( 'c' );
				$all[ $d['id'] ]['via']    = 'summary';
			}
		}
		self::save_all( $all );
		return 'sent';
	}

	public static function summary_sent( string $ben ): string {
		$sum = self::read_json( self::OPT_SUM );
		return isset( $sum[ $ben ] ) ? (string) $sum[ $ben ] : '';
	}

	private static function link_block( string $link ): string {
		return '<p style="margin:0 0 10px;">Μπες με ένα κλικ (το link ισχύει 72 ώρες και μία φορά· μετά μπαίνεις κανονικά με το κλειδί σου):</p>'
			. '<p style="margin:0 0 14px;"><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#6d4aff;color:#ffffff;padding:10px 18px;border-radius:4px;text-decoration:none;font-weight:600;">Άνοιγμα του portal</a></p>'
			. '<p style="margin:0 0 10px;font-size:12px;color:#b7b2d6;word-break:break-all;">' . esc_html( $link ) . '</p>';
	}

	private static function mail( string $to, string $subject, string $inner, bool $test, string $ben ): bool {
		if ( $test ) {
			$subject = '[ΔΟΚΙΜΗ για ' . $ben . '] ' . $subject;
			$inner   = '<p style="margin:0 0 12px;padding:8px 10px;background:#3a2a00;color:#ffd27a;border-radius:4px;">Λειτουργία δοκιμής: αυτό το email θα πήγαινε στον δικαιούχο ' . esc_html( $ben ) . '. Ο δικαιούχος δεν το έλαβε.</p>' . $inner;
		}
		return wp_mail( $to, $subject, RS_Emails::wrap( $inner ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	private static function dmy( string $ymd ): string {
		$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd );
		return $dt ? $dt->format( 'd/m/Y' ) : $ymd;
	}

	/* =====================================================================
	 * Serving files
	 * =================================================================== */

	private static function send_file( array $d ): void {
		$f = self::path( $d );
		if ( '' === $f ) {
			wp_die( esc_html__( 'Το έγγραφο δεν βρέθηκε.', 'revenue-splitter' ), '', array( 'response' => 404 ) );
		}
		$ext = (string) $d['ext'];
		nocache_headers();
		header( 'Cache-Control: no-store, private' );
		header( 'Content-Type: ' . ( self::MIME[ $ext ] ?? 'application/octet-stream' ) );
		// ASCII only: a Greek name in this header breaks some servers.
		header( 'Content-Disposition: inline; filename="' . preg_replace( '/[^a-z]/', '', (string) $d['type'] ) . '-' . preg_replace( '/[^0-9-]/', '', (string) $d['date'] ) . '.' . $ext . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox" );
		header( 'Referrer-Policy: no-referrer' );
		RS_Vault::output( $f );
		exit;
	}

	/** The signed-in beneficiary's own document (portal). */
	public static function route_portal(): void {
		if ( is_admin() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce checked right below.
		if ( ! isset( $_GET['rs_doc'] ) ) {
			return;
		}
		$id = sanitize_key( wp_unslash( $_GET['rs_doc'] ) );
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), self::DL_NONCE ) ) {
			return;
		}
		// phpcs:enable
		$who = RS_Portal::current();
		$d   = preg_match( '/^[0-9a-f]{12}$/', $id ) ? self::get( $id ) : null;
		// Only the owner: the id comes from the request, the owner from the session.
		if ( null === $who || null === $d || (string) $d['ben'] !== $who ) {
			return;
		}
		Noxpress_Core::no_page_cache();
		self::send_file( $d );
	}

	/** Shop managers (admin-post, nonce + capability). */
	public static function stream_admin(): void {
		$id = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
		if ( ! current_user_can( RS_Admin_UI::CAP ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'rs_doc_admin_' . $id ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'revenue-splitter' ) );
		}
		$d = self::get( $id );
		if ( null === $d ) {
			wp_die( esc_html__( 'Το έγγραφο δεν βρέθηκε.', 'revenue-splitter' ) );
		}
		self::send_file( $d );
	}

	/* =====================================================================
	 * Portal: «Τα έγγραφά σου»
	 * =================================================================== */

	/**
	 * 1.28.3: the button at the top of the portal that jumps to «Τα έγγραφά
	 * σου», with the count. Nothing when the creator has no documents.
	 */
	public static function render_jump( string $who ): void {
		$n = count( self::of( $who ) );
		if ( 0 === $n ) {
			return;
		}
		/* translators: %d: number of documents */
		$txt = sprintf( __( 'Τα έγγραφά σου (%d)', 'revenue-splitter' ), $n );
		echo '<p class="rs-docs-jump"><a class="rs-docs-jump-btn" href="#rs-docs">' . esc_html( $txt ) . '</a></p>';
	}

	/**
	 * Codes such as «ΤΚΤ0057» or «INV-12» in a label, normalised (upper case,
	 * no dash, no leading zeros), so «ΤΚΤ57» and «ΤΚΤ0057» match. A word
	 * and a number with a space between («κτήσης 2021») is not a code.
	 *
	 * @return string[]
	 */
	public static function codes( string $label ): array {
		$out = array();
		if ( preg_match_all( '/(?<![\p{L}\d])(\p{L}{1,6})-?(\d{2,})(?!\d)/u', $label, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				$num   = ltrim( $x[2], '0' );
				$out[] = mb_strtoupper( $x[1], 'UTF-8' ) . ( '' === $num ? '0' : $num );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The portal list: each receipt goes under the title it pays, so a
	 * January receipt is not split from last year's title. A receipt
	 * belongs to the latest title that shares a code with its label
	 * (one receipt can name two titles); failing that, to the nearest
	 * earlier title of the same amount that has no receipt yet. The rest
	 * stand on their own. Grouped by the year of the item's own date
	 * (for a title: the title's date), newest first.
	 *
	 * @param array[] $docs One beneficiary's documents, newest first.
	 * @return array<string,array[]> year → list of {doc, subs}.
	 */
	public static function portal_groups( array $docs ): array {
		$titles = array();
		foreach ( $docs as $d ) {
			if ( 'titlos' === (string) $d['type'] ) {
				$titles[ (string) $d['id'] ] = array(
					'doc'   => $d,
					'subs'  => array(),
					'codes' => self::codes( (string) $d['label'] ),
				);
			}
		}
		$alone = array();
		foreach ( $docs as $d ) {
			if ( 'apodeixi' !== (string) $d['type'] ) {
				if ( 'titlos' !== (string) $d['type'] ) {
					$alone[] = array( 'doc' => $d, 'subs' => array() );
				}
				continue;
			}
			$to    = '';
			$codes = self::codes( (string) $d['label'] );
			if ( ! empty( $codes ) ) {
				foreach ( $titles as $tid => $t ) { // Newest first: the first hit is the latest title.
					if ( array_intersect( $codes, $t['codes'] ) ) {
						$to = $tid;
						break;
					}
				}
			}
			if ( '' === $to && null !== $d['amount'] ) {
				foreach ( $titles as $tid => $t ) {
					$td = $t['doc'];
					if ( empty( $t['subs'] ) && null !== $td['amount']
						&& (int) round( (float) $td['amount'] * 100 ) === (int) round( (float) $d['amount'] * 100 )
						&& strcmp( (string) $td['date'], (string) $d['date'] ) <= 0 ) {
						$to = $tid;
						break;
					}
				}
			}
			if ( '' !== $to ) {
				$titles[ $to ]['subs'][] = $d;
			} else {
				$alone[] = array( 'doc' => $d, 'subs' => array() );
			}
		}
		$items = $alone;
		foreach ( $titles as $t ) {
			$items[] = array( 'doc' => $t['doc'], 'subs' => array_reverse( $t['subs'] ) );
		}
		usort(
			$items,
			static function ( $a, $b ) {
				return strcmp( (string) $b['doc']['date'] . (string) $b['doc']['added'], (string) $a['doc']['date'] . (string) $a['doc']['added'] );
			}
		);
		$by_year = array();
		foreach ( $items as $it ) {
			$by_year[ substr( (string) $it['doc']['date'], 0, 4 ) ][] = $it;
		}
		krsort( $by_year );
		return $by_year;
	}

	/** One portal row: tag, link (or «not available»), date and amount. */
	private static function portal_row( array $d, array &$lost ): void {
		$gone = self::missing( $d );
		if ( $gone ) {
			$lost[] = (string) $d['id'];
		}
		$cur  = RS_Portal::currency_fmt();
		$type = isset( self::TYPES[ (string) $d['type'] ] ) ? (string) $d['type'] : 'other';
		$tags = array(
			'titlos'   => __( 'Τίτλος', 'revenue-splitter' ),
			'apodeixi' => __( 'Απόδειξη', 'revenue-splitter' ),
			'other'    => __( 'Έγγραφο', 'revenue-splitter' ),
		);
		$meta = self::dmy( (string) $d['date'] );
		if ( null !== $d['amount'] ) {
			$meta .= ' · ' . $cur( (float) $d['amount'] );
		}
		$url = wp_nonce_url( add_query_arg( 'rs_doc', rawurlencode( (string) $d['id'] ), RS_Portal::page_url() ), self::DL_NONCE );
		?>
		<span class="rs-docs-tag rs-docs-tag-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $tags[ $type ] ); ?></span>
		<?php if ( $gone ) : ?>
			<span><?php echo esc_html( self::title( $d ) ); ?></span>
			<small class="rs-pt-muted"><?php echo esc_html( $meta ); ?> · <?php esc_html_e( 'Το αρχείο δεν είναι διαθέσιμο αυτή τη στιγμή. Ο εκδότης ενημερώθηκε.', 'revenue-splitter' ); ?></small>
		<?php else : ?>
			<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( self::title( $d ) ); ?></a>
			<small class="rs-pt-muted"><?php echo esc_html( $meta ); ?></small>
		<?php endif; ?>
		<?php
	}

	public static function render_portal( string $who ): void {
		$docs = self::of( $who );
		if ( empty( $docs ) ) {
			return;
		}
		$lost = array();
		?>
		<h3 id="rs-docs"><?php esc_html_e( 'Τα έγγραφά σου', 'revenue-splitter' ); ?></h3>
		<p class="rs-pt-note"><?php esc_html_e( 'Τίτλοι κτήσης, αποδείξεις πληρωμών και άλλα έγγραφα του εκδότη για εσένα. Ανοίγουν μόνο από εδώ.', 'revenue-splitter' ); ?></p>
		<?php foreach ( self::portal_groups( $docs ) as $year => $rows ) : ?>
			<h4 class="rs-docs-year"><?php echo esc_html( (string) $year ); ?></h4>
			<ul class="rs-docs">
			<?php foreach ( $rows as $it ) : ?>
				<li>
					<?php self::portal_row( $it['doc'], $lost ); ?>
					<?php if ( ! empty( $it['subs'] ) ) : ?>
					<ul class="rs-docs-sub">
						<?php foreach ( $it['subs'] as $sub ) : ?>
						<li><?php self::portal_row( $sub, $lost ); ?></li>
						<?php endforeach; ?>
					</ul>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
			</ul>
		<?php endforeach; ?>
		<?php
		if ( ! empty( $lost ) ) {
			self::alert_missing( $lost );
		}
	}

	/* =====================================================================
	 * Fetching a file for the ability
	 * =================================================================== */

	/**
	 * The bytes of an ability call: content_base64 (at most 2 MB) or url
	 * (HTTPS, public address only, at most 10 MB).
	 *
	 * @return string|WP_Error
	 */
	public static function bytes_from( array $in ) {
		$b64 = isset( $in['content_base64'] ) ? (string) $in['content_base64'] : '';
		$url = isset( $in['url'] ) ? trim( (string) $in['url'] ) : '';
		if ( ( '' === $b64 ) === ( '' === $url ) ) {
			return new WP_Error( 'rs_doc_src', 'Give exactly one of url or content_base64.' );
		}
		if ( '' !== $b64 ) {
			if ( strlen( $b64 ) > (int) ceil( self::B64_BYTES / 3 ) * 4 + 4 ) {
				return new WP_Error( 'rs_doc_size', 'content_base64 is for files up to 2 MB; use url for larger files.' );
			}
			$bytes = base64_decode( preg_replace( '/\s+/', '', $b64 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- file upload.
			return false === $bytes ? new WP_Error( 'rs_doc_b64', 'content_base64 is not valid base64.' ) : $bytes;
		}
		if ( 0 !== strpos( strtolower( $url ), 'https://' ) || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'rs_doc_url', 'url must be an https:// address.' );
		}
		if ( ! class_exists( 'Noxpress_Safe' ) ) {
			return new WP_Error( 'rs_doc_url', 'Noxpress Core is missing: url cannot be fetched.' );
		}
		$r = Noxpress_Safe::public_get(
			$url,
			array(
				'timeout'             => 30,
				'redirection'         => 3,
				'limit_response_size' => self::MAX_BYTES + 1,
				'user-agent'          => 'Revenue Splitter',
			)
		);
		if ( is_wp_error( $r ) ) {
			return new WP_Error( 'rs_doc_url', 'The file could not be fetched: ' . $r->get_error_message() );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return new WP_Error( 'rs_doc_url', 'The file could not be fetched: HTTP ' . (int) wp_remote_retrieve_response_code( $r ) . '.' );
		}
		$bytes = (string) wp_remote_retrieve_body( $r );
		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			return new WP_Error( 'rs_doc_size', 'The file is larger than 10 MB.' );
		}
		return $bytes;
	}

	/* =====================================================================
	 * ZIP import (admin)
	 * =================================================================== */

	/**
	 * A ZIP with manifest.csv (beneficiary,type,date,amount,label,file) and
	 * the files. Never e-mails. With $dry only checks.
	 *
	 * @return array{ok:int,errors:string[],rows:int}|WP_Error
	 */
	public static function import_zip( string $zip_path, bool $dry, string $by ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'rs_doc_zip', __( 'Ο server δεν έχει ZipArchive: ανέβασε τα έγγραφα ένα ένα ή με το ability.', 'revenue-splitter' ) );
		}
		$z = new ZipArchive();
		if ( true !== $z->open( $zip_path ) ) {
			return new WP_Error( 'rs_doc_zip', __( 'Το ZIP δεν ανοίγει.', 'revenue-splitter' ) );
		}
		if ( $z->numFiles > self::ZIP_FILES + 1 ) {
			$z->close();
			return new WP_Error( 'rs_doc_zip', __( 'Το ZIP έχει πάνω από 300 αρχεία.', 'revenue-splitter' ) );
		}
		$total = 0;
		$index = array();
		for ( $i = 0; $i < $z->numFiles; $i++ ) {
			$st = $z->statIndex( $i );
			if ( ! is_array( $st ) ) {
				continue;
			}
			$total += (int) $st['size'];
			// Only the base name counts: folders inside the ZIP are ignored.
			$index[ strtolower( basename( (string) $st['name'] ) ) ] = $i;
		}
		if ( $total > self::ZIP_BYTES ) {
			$z->close();
			return new WP_Error( 'rs_doc_zip', __( 'Το ZIP είναι πάνω από 200 MB όταν ανοίξει.', 'revenue-splitter' ) );
		}
		if ( ! isset( $index['manifest.csv'] ) ) {
			$z->close();
			return new WP_Error( 'rs_doc_zip', __( 'Λείπει το manifest.csv από το ZIP.', 'revenue-splitter' ) );
		}
		$csv = (string) $z->getFromIndex( $index['manifest.csv'] );
		$csv = preg_replace( '/^\xEF\xBB\xBF/', '', $csv );
		$lines = preg_split( '/\r\n|\r|\n/', (string) $csv );
		$head  = array();
		$ok    = 0;
		$rows  = 0;
		$errs  = array();
		foreach ( (array) $lines as $n => $line ) {
			if ( '' === trim( (string) $line ) ) {
				continue;
			}
			$sep   = substr_count( (string) $line, ';' ) > substr_count( (string) $line, ',' ) ? ';' : ',';
			$cells = array_map( 'trim', str_getcsv( (string) $line, $sep, '"', '' ) );
			if ( empty( $head ) ) {
				$head = array_map( 'strtolower', $cells );
				foreach ( array( 'beneficiary', 'type', 'date', 'file' ) as $need ) {
					if ( ! in_array( $need, $head, true ) ) {
						$z->close();
						/* translators: %s: column name */
						return new WP_Error( 'rs_doc_zip', sprintf( __( 'Το manifest.csv δεν έχει στήλη %s.', 'revenue-splitter' ), $need ) );
					}
				}
				continue;
			}
			++$rows;
			$row  = array_combine( $head, array_pad( array_slice( $cells, 0, count( $head ) ), count( $head ), '' ) );
			$file = strtolower( basename( (string) ( $row['file'] ?? '' ) ) );
			$line_no = (int) $n + 1;
			if ( '' === $file || ! isset( $index[ $file ] ) ) {
				/* translators: 1: line number, 2: file name */
				$errs[] = sprintf( __( 'Γραμμή %1$d: δεν βρέθηκε το αρχείο %2$s.', 'revenue-splitter' ), $line_no, (string) ( $row['file'] ?? '' ) );
				continue;
			}
			$bytes = (string) $z->getFromIndex( $index[ $file ] );
			$r     = self::add(
				array(
					'beneficiary' => (string) ( $row['beneficiary'] ?? '' ),
					'type'        => (string) ( $row['type'] ?? '' ),
					'date'        => (string) ( $row['date'] ?? '' ),
					'amount'      => (string) ( $row['amount'] ?? '' ),
					'label'       => (string) ( $row['label'] ?? '' ),
					'notify'      => false,
				),
				$bytes,
				$dry,
				$by
			);
			unset( $bytes );
			if ( is_wp_error( $r ) ) {
				/* translators: 1: line number, 2: error */
				$errs[] = sprintf( __( 'Γραμμή %1$d: %2$s', 'revenue-splitter' ), $line_no, $r->get_error_message() );
				continue;
			}
			++$ok;
		}
		$z->close();
		return array(
			'ok'     => $ok,
			'rows'   => $rows,
			'errors' => $errs,
		);
	}

	/* =====================================================================
	 * Folder check (nginx ignores .htaccess)
	 * =================================================================== */

	/** true when a test file of the folder opens from the browser. */
	public static function folder_open(): bool {
		$cached = get_transient( 'rs_docs_probe2' );
		if ( false !== $cached ) {
			return '1' === $cached;
		}
		$dir = self::dir();
		$open = false;
		if ( '' !== $dir ) {
			// 1.28.1: the probe is stored like the documents (RS_Vault), so the
			// check says whether a stored file can be read from the browser.
			$name = 'probe-' . bin2hex( random_bytes( 4 ) ) . '.txt.php';
			RS_Vault::write( $dir . '/' . $name, 'rs-docs-probe' );
			$r    = wp_remote_get( self::dir_url() . '/' . $name, array( 'timeout' => 5, 'redirection' => 0 ) );
			$open = ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) && false !== strpos( (string) wp_remote_retrieve_body( $r ), 'rs-docs-probe' );
			wp_delete_file( $dir . '/' . $name );
		}
		set_transient( 'rs_docs_probe2', $open ? '1' : '0', DAY_IN_SECONDS );
		return $open;
	}

	/* =====================================================================
	 * Admin: Noxpress → RS Έγγραφα
	 * =================================================================== */

	public static function admin_menu(): void {
		add_submenu_page(
			RS_Admin_UI::SLUG_MENU,
			__( 'Revenue Splitter — Έγγραφα', 'revenue-splitter' ),
			__( 'RS Έγγραφα', 'revenue-splitter' ),
			RS_Admin_UI::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	private static function back( array $msgs ): void {
		set_transient( 'rs_docs_msg_' . get_current_user_id(), $msgs, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/** The uploaded file's bytes, or a WP_Error. */
	private static function uploaded( string $field ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- checked here; nonce checked by the caller.
		$f = isset( $_FILES[ $field ] ) && is_array( $_FILES[ $field ] ) ? $_FILES[ $field ] : null;
		if ( null === $f || UPLOAD_ERR_OK !== (int) ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return new WP_Error( 'rs_doc_upload', __( 'Δεν ανέβηκε αρχείο (ή είναι μεγαλύτερο από όσο δέχεται ο server).', 'revenue-splitter' ) );
		}
		$tmp = (string) ( $f['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'rs_doc_upload', __( 'Δεν ανέβηκε αρχείο.', 'revenue-splitter' ) );
		}
		return $tmp;
	}

	public static function route_admin(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked right below.
		if ( ! isset( $_POST['rs_docs_act'] ) ) {
			return;
		}
		if ( ! isset( $_POST['rs_docs_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rs_docs_nonce'] ) ), self::NONCE ) || ! current_user_can( RS_Admin_UI::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'revenue-splitter' ) );
		}
		$act = sanitize_key( wp_unslash( $_POST['rs_docs_act'] ) );
		$by  = (string) get_current_user_id();

		if ( 'settings' === $act ) {
			$to = isset( $_POST['rs_docs_test_to'] ) ? sanitize_email( wp_unslash( $_POST['rs_docs_test_to'] ) ) : '';
			self::save_settings(
				array(
					'test'    => ! empty( $_POST['rs_docs_test'] ),
					'test_to' => is_email( $to ) ? strtolower( $to ) : '',
					'page'    => isset( $_POST['rs_docs_page'] ) ? absint( wp_unslash( $_POST['rs_docs_page'] ) ) : 0,
				)
			);
			self::back( array( array( true, __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'revenue-splitter' ) ) ) );
		}

		if ( 'add' === $act ) {
			$tmp = self::uploaded( 'rs_docs_file' );
			if ( is_wp_error( $tmp ) ) {
				self::back( array( array( false, $tmp->get_error_message() ) ) );
			}
			$bytes = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$rep   = isset( $_POST['rs_docs_replace'] ) ? sanitize_key( wp_unslash( $_POST['rs_docs_replace'] ) ) : '';
			if ( '' !== $rep ) {
				$r = self::replace( $rep, $bytes );
				self::back( array( is_wp_error( $r ) ? array( false, $r->get_error_message() ) : array( true, __( 'Το αρχείο αντικαταστάθηκε. Δεν στάλθηκε email.', 'revenue-splitter' ) ) ) );
			}
			$r = self::add(
				array(
					'beneficiary' => isset( $_POST['rs_docs_ben'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_docs_ben'] ) ) : '',
					'type'        => isset( $_POST['rs_docs_type'] ) ? sanitize_key( wp_unslash( $_POST['rs_docs_type'] ) ) : '',
					'date'        => isset( $_POST['rs_docs_date'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_docs_date'] ) ) : '',
					'amount'      => isset( $_POST['rs_docs_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_docs_amount'] ) ) : '',
					'label'       => isset( $_POST['rs_docs_label'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_docs_label'] ) ) : '',
					'notify'      => ! empty( $_POST['rs_docs_notify'] ),
				),
				$bytes,
				false,
				$by
			);
			if ( is_wp_error( $r ) ) {
				self::back( array( array( false, $r->get_error_message() ) ) );
			}
			self::back( array( array( in_array( $r['email'], array( 'sent', 'test', 'none' ), true ), self::added_text( (string) $r['email'] ) ) ) );
		}

		if ( 'zip' === $act ) {
			$tmp = self::uploaded( 'rs_docs_zip' );
			if ( is_wp_error( $tmp ) ) {
				self::back( array( array( false, $tmp->get_error_message() ) ) );
			}
			$dry = ! empty( $_POST['rs_docs_dry'] );
			$r   = self::import_zip( $tmp, $dry, $by );
			if ( is_wp_error( $r ) ) {
				self::back( array( array( false, $r->get_error_message() ) ) );
			}
			$msgs = array(
				array(
					empty( $r['errors'] ),
					$dry
						/* translators: 1: rows that pass, 2: rows */
						? sprintf( __( 'Έλεγχος: %1$d από %2$d γραμμές είναι εντάξει. Δεν γράφτηκε τίποτα.', 'revenue-splitter' ), $r['ok'], $r['rows'] )
						/* translators: 1: rows imported, 2: rows */
						: sprintf( __( 'Μπήκαν %1$d από %2$d έγγραφα, χωρίς email.', 'revenue-splitter' ), $r['ok'], $r['rows'] ),
				),
			);
			foreach ( array_slice( $r['errors'], 0, 30 ) as $e ) {
				$msgs[] = array( false, $e );
			}
			self::back( $msgs );
		}

		$id = isset( $_POST['rs_docs_id'] ) ? sanitize_key( wp_unslash( $_POST['rs_docs_id'] ) ) : '';
		if ( 'delete' === $act ) {
			self::back( array( self::delete( $id ) ? array( true, __( 'Το έγγραφο σβήστηκε.', 'revenue-splitter' ) ) : array( false, __( 'Το έγγραφο δεν βρέθηκε.', 'revenue-splitter' ) ) ) );
		}
		if ( 'notify' === $act ) {
			$res = self::notify( $id );
			self::back( array( array( in_array( $res, array( 'sent', 'test' ), true ), self::result_text( $res ) ) ) );
		}
		if ( 'pending' === $act ) {
			if ( self::settings()['test'] ) {
				self::back( array( array( false, __( 'Η λειτουργία δοκιμής είναι ανοιχτή: κλείσ\' την πρώτα.', 'revenue-splitter' ) ) ) );
			}
			$sent = 0;
			$bad  = 0;
			foreach ( self::pending() as $pid ) {
				'sent' === self::notify( $pid ) ? ++$sent : ++$bad;
			}
			/* translators: 1: sent, 2: not sent */
			self::back( array( array( 0 === $bad, sprintf( __( 'Στάλθηκαν %1$d. Δεν στάλθηκαν %2$d.', 'revenue-splitter' ), $sent, $bad ) ) ) );
		}
		if ( 'summary' === $act || 'summary_all' === $act ) {
			$bens = 'summary' === $act
				? array( isset( $_POST['rs_docs_ben'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_docs_ben'] ) ) : '' )
				: array_unique( array_column( self::all(), 'ben' ) );
			$sent = 0;
			$bad  = array();
			foreach ( $bens as $b ) {
				$res = self::send_summary( (string) $b );
				if ( in_array( $res, array( 'sent', 'test' ), true ) ) {
					++$sent;
				} elseif ( 'already' !== $res ) {
					$bad[] = $b . ': ' . self::result_text( $res );
				}
			}
			/* translators: %d: e-mails sent */
			$msgs = array( array( empty( $bad ), sprintf( __( 'Συγκεντρωτικά email: %d.', 'revenue-splitter' ), $sent ) ) );
			foreach ( $bad as $b ) {
				$msgs[] = array( false, $b );
			}
			self::back( $msgs );
		}
		// phpcs:enable
	}

	private static function added_text( string $email ): string {
		$t = array(
			'none'            => __( 'Το έγγραφο μπήκε στο portal, χωρίς email.', 'revenue-splitter' ),
			'sent'            => __( 'Το έγγραφο μπήκε στο portal και στάλθηκε email στον δικαιούχο.', 'revenue-splitter' ),
			'test'            => __( 'Το έγγραφο μπήκε στο portal. Λειτουργία δοκιμής: το email πήγε μόνο στη διεύθυνση δοκιμής και του δικαιούχου μένει εκκρεμές.', 'revenue-splitter' ),
			'no_email'        => __( 'Το έγγραφο μπήκε στο portal, αλλά ο δικαιούχος δεν έχει email.', 'revenue-splitter' ),
			'failed'          => __( 'Το έγγραφο μπήκε στο portal, αλλά το WordPress δεν δέχτηκε το email.', 'revenue-splitter' ),
			'no_test_address' => __( 'Το έγγραφο μπήκε στο portal, αλλά δεν υπάρχει διεύθυνση δοκιμής.', 'revenue-splitter' ),
		);
		return $t[ $email ] ?? $t['none'];
	}

	public static function result_text( string $res ): string {
		$t = array(
			'sent'            => __( 'Στάλθηκε.', 'revenue-splitter' ),
			'test'            => __( 'Στάλθηκε στη διεύθυνση δοκιμής.', 'revenue-splitter' ),
			'already'         => __( 'Έχει ήδη σταλεί: δεν ξαναστέλνεται.', 'revenue-splitter' ),
			'none'            => __( 'Δεν υπάρχουν έγγραφα.', 'revenue-splitter' ),
			'no_email'        => __( 'Ο δικαιούχος δεν έχει email.', 'revenue-splitter' ),
			'no_test_address' => __( 'Δεν υπάρχει διεύθυνση δοκιμής.', 'revenue-splitter' ),
			'failed'          => __( 'Το WordPress δεν δέχτηκε το email.', 'revenue-splitter' ),
			'missing'         => __( 'Το έγγραφο δεν βρέθηκε.', 'revenue-splitter' ),
			'missing_file'    => __( 'Λείπει το αρχείο του εγγράφου: δεν στάλθηκε email.', 'revenue-splitter' ),
		);
		return $t[ $res ] ?? $res;
	}

	private static function notices(): void {
		$k   = 'rs_docs_msg_' . get_current_user_id();
		$msg = get_transient( $k );
		if ( ! is_array( $msg ) ) {
			return;
		}
		delete_transient( $k );
		foreach ( $msg as $m ) {
			if ( is_array( $m ) && 2 === count( $m ) ) {
				echo '<div class="notice notice-' . ( $m[0] ? 'success' : 'error' ) . '"><p>' . esc_html( (string) $m[1] ) . '</p></div>';
			}
		}
	}

	public static function render(): void {
		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'revenue-splitter' ) );
		}
		$set   = self::settings();
		$names = RS_Beneficiaries::collect_names();
		$docs  = self::all();
		$pend  = self::pending();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only prefill.
		$rep   = isset( $_GET['replace'] ) ? sanitize_key( wp_unslash( $_GET['replace'] ) ) : '';
		$rep_d = '' !== $rep ? self::get( $rep ) : null;
		$hid   = static function ( string $act, string $id = '' ) {
			wp_nonce_field( self::NONCE, 'rs_docs_nonce', false );
			echo '<input type="hidden" name="rs_docs_act" value="' . esc_attr( $act ) . '" />';
			if ( '' !== $id ) {
				echo '<input type="hidden" name="rs_docs_id" value="' . esc_attr( $id ) . '" />';
			}
		};
		uasort(
			$docs,
			static function ( $a, $b ) {
				return strcmp( (string) $b['added'], (string) $a['added'] );
			}
		);
		?>
		<div class="wrap rs-wrap">
			<h1><?php esc_html_e( 'Revenue Splitter — Έγγραφα', 'revenue-splitter' ); ?></h1>
			<?php self::notices(); ?>
			<p class="description"><?php esc_html_e( 'Τίτλοι κτήσης, αποδείξεις πληρωμών και άλλα έγγραφα για κάθε δικαιούχο. Ο δικαιούχος τα βλέπει στο portal, στην ενότητα «Τα έγγραφά σου», και μόνο τα δικά του. Τα αρχεία μένουν σε ιδιωτικό φάκελο και δεν ανοίγουν από δημόσιο link.', 'revenue-splitter' ); ?></p>

			<?php if ( $set['test'] ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php
					/* translators: %s: test address */
					echo esc_html( sprintf( __( 'Λειτουργία δοκιμής: όλα τα email πηγαίνουν μόνο στο %s. Οι δικαιούχοι δεν λαμβάνουν τίποτα.', 'revenue-splitter' ), self::test_address() ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( self::folder_open() ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'Ο φάκελος των εγγράφων ανοίγει από τον browser (ο server αγνοεί το .htaccess, π.χ. nginx). Τα ονόματα των αρχείων δεν μαντεύονται, αλλά ζήτα από τον host να κλείσει τον φάκελο uploads/noxpress-rs-docs-*.', 'revenue-splitter' ); ?></p></div>
			<?php endif; ?>
			<?php $rs_lost = count( self::missing_ids() ); ?>
			<?php if ( $rs_lost > 0 ) : ?>
				<div class="notice notice-error inline"><p>
					<?php
					/* translators: %d: number of documents */
					echo esc_html( sprintf( __( 'Λείπει το αρχείο σε %d έγγραφα (σημειώνονται παρακάτω): σβήστηκε ή άλλαξε στον server. Ανέβασέ τα ξανά με «Αντικατάσταση». Ο δικαιούχος βλέπει «δεν είναι διαθέσιμο» και δεν φεύγει email γι\' αυτά.', 'revenue-splitter' ), $rs_lost ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( '' === RS_Portal::page_url( false ) ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'Δεν βρέθηκε σελίδα με το [author_portal]: τα email δεν έχουν σωστό link. Διάλεξε τη σελίδα στις ρυθμίσεις.', 'revenue-splitter' ); ?></p></div>
			<?php endif; ?>

			<h2 class="rs-h2"><?php echo esc_html( null !== $rep_d ? __( 'Αντικατάσταση αρχείου', 'revenue-splitter' ) : __( 'Νέο έγγραφο', 'revenue-splitter' ) ); ?></h2>
			<form method="post" enctype="multipart/form-data" class="rs-docs-form">
				<?php $hid( 'add' ); ?>
				<?php if ( null !== $rep_d ) : ?>
					<input type="hidden" name="rs_docs_replace" value="<?php echo esc_attr( (string) $rep_d['id'] ); ?>" />
					<p><?php echo esc_html( $rep_d['ben'] . ' · ' . self::title( $rep_d ) . ' · ' . self::dmy( (string) $rep_d['date'] ) ); ?></p>
				<?php else : ?>
					<p>
						<label><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?><br />
							<select name="rs_docs_ben" required>
								<option value=""></option>
								<?php foreach ( $names as $n ) : ?>
									<option value="<?php echo esc_attr( $n ); ?>"><?php echo esc_html( $n . ( '' === RS_Emails::get_email( $n ) ? ' (' . __( 'χωρίς email', 'revenue-splitter' ) . ')' : '' ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'Τύπος', 'revenue-splitter' ); ?><br />
							<select name="rs_docs_type">
								<?php foreach ( array_keys( self::TYPES ) as $k ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( self::type_label( $k ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'Ημερομηνία', 'revenue-splitter' ); ?><br />
							<input type="date" name="rs_docs_date" required value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" />
						</label>
						<label><?php esc_html_e( 'Ποσό (προαιρετικό)', 'revenue-splitter' ); ?><br />
							<input type="text" name="rs_docs_amount" inputmode="decimal" size="10" />
						</label>
						<label><?php esc_html_e( 'Τίτλος (προαιρετικός)', 'revenue-splitter' ); ?><br />
							<input type="text" name="rs_docs_label" maxlength="200" size="30" placeholder="<?php esc_attr_e( 'π.χ. Τίτλος κτήσης 2025', 'revenue-splitter' ); ?>" />
						</label>
					</p>
					<p><label class="rs-docs-check"><input type="checkbox" name="rs_docs_notify" value="1" checked /> <?php esc_html_e( 'Στείλε email στον δικαιούχο (μία φορά, με link σύνδεσης 72 ωρών)', 'revenue-splitter' ); ?></label></p>
				<?php endif; ?>
				<p>
					<input type="file" name="rs_docs_file" accept="application/pdf,image/jpeg,image/png" required />
					<span class="rs-muted"><?php esc_html_e( 'PDF, JPG ή PNG, έως 10 MB.', 'revenue-splitter' ); ?></span>
				</p>
				<p><button type="submit" class="button button-primary"><?php echo esc_html( null !== $rep_d ? __( 'Αντικατάσταση', 'revenue-splitter' ) : __( 'Ανέβασμα', 'revenue-splitter' ) ); ?></button></p>
			</form>

			<h2 class="rs-h2"><?php esc_html_e( 'Μαζική εισαγωγή (παλιά έγγραφα)', 'revenue-splitter' ); ?></h2>
			<form method="post" enctype="multipart/form-data" class="rs-docs-form">
				<?php $hid( 'zip' ); ?>
				<p class="description"><?php esc_html_e( 'Ένα ZIP με τα αρχεία και ένα manifest.csv με στήλες beneficiary,type,date,amount,label,file (type: titlos, apodeixi ή other· date: YYYY-MM-DD). Δεν στέλνεται κανένα email· μετά στέλνεις ένα συγκεντρωτικό ανά δικαιούχο.', 'revenue-splitter' ); ?></p>
				<p>
					<input type="file" name="rs_docs_zip" accept=".zip,application/zip" required />
					<label class="rs-docs-check"><input type="checkbox" name="rs_docs_dry" value="1" checked /> <?php esc_html_e( 'Μόνο έλεγχος', 'revenue-splitter' ); ?></label>
					<button type="submit" class="button"><?php esc_html_e( 'Εισαγωγή', 'revenue-splitter' ); ?></button>
				</p>
			</form>

			<?php if ( ! empty( $pend ) && ! $set['test'] ) : ?>
				<form method="post" class="rs-docs-form">
					<?php $hid( 'pending' ); ?>
					<p>
						<?php
						/* translators: %d: documents */
						echo esc_html( sprintf( __( '%d έγγραφα περιμένουν το email τους.', 'revenue-splitter' ), count( $pend ) ) );
						?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Στείλε τα εκκρεμή', 'revenue-splitter' ); ?></button>
					</p>
				</form>
			<?php endif; ?>

			<h2 class="rs-h2"><?php esc_html_e( 'Συγκεντρωτικό email ανά δικαιούχο', 'revenue-splitter' ); ?></h2>
			<table class="widefat striped rs-table">
				<thead><tr>
					<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Έγγραφα', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Email', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Συγκεντρωτικό', 'revenue-splitter' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php
				$bens = array_unique( array_column( $docs, 'ben' ) );
				sort( $bens );
				?>
				<?php if ( empty( $bens ) ) : ?>
					<tr><td colspan="5" class="rs-empty"><?php esc_html_e( 'Δεν υπάρχουν έγγραφα ακόμη.', 'revenue-splitter' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bens as $b ) : ?>
					<?php $sent = self::summary_sent( (string) $b ); ?>
					<tr>
						<td><strong><?php echo esc_html( (string) $b ); ?></strong></td>
						<td><?php echo esc_html( (string) count( self::of( (string) $b ) ) ); ?></td>
						<td><?php echo esc_html( '' === RS_Emails::get_email( (string) $b ) ? __( 'χωρίς email', 'revenue-splitter' ) : self::mask( RS_Emails::get_email( (string) $b ) ) ); ?></td>
						<td><?php echo esc_html( '' === $sent ? '—' : wp_date( 'd/m/Y H:i', strtotime( $sent ) ) ); ?></td>
						<td>
							<?php if ( '' === $sent || $set['test'] ) : ?>
								<form method="post" class="rs-inline">
									<?php $hid( 'summary' ); ?>
									<input type="hidden" name="rs_docs_ben" value="<?php echo esc_attr( (string) $b ); ?>" />
									<button type="submit" class="button button-small"><?php esc_html_e( 'Στείλε συγκεντρωτικό', 'revenue-splitter' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( ! empty( $bens ) ) : ?>
				<form method="post" class="rs-docs-form">
					<?php $hid( 'summary_all' ); ?>
					<p><button type="submit" class="button"><?php esc_html_e( 'Συγκεντρωτικό σε όλους όσους δεν το πήραν', 'revenue-splitter' ); ?></button>
					<span class="rs-muted"><?php esc_html_e( 'Ένα email ανά δικαιούχο, μία φορά. Μετά από αυτό, τα έγγραφα που υπάρχουν ήδη δεν ξαναστέλνονται.', 'revenue-splitter' ); ?></span></p>
				</form>
			<?php endif; ?>

			<h2 class="rs-h2"><?php esc_html_e( 'Όλα τα έγγραφα', 'revenue-splitter' ); ?></h2>
			<table class="widefat striped rs-table">
				<thead><tr>
					<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Έγγραφο', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Ημερομηνία', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Ποσό', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Email', 'revenue-splitter' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php if ( empty( $docs ) ) : ?>
					<tr><td colspan="6" class="rs-empty"><?php esc_html_e( 'Δεν υπάρχουν έγγραφα ακόμη.', 'revenue-splitter' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $docs as $id => $d ) : ?>
					<?php
					$view = wp_nonce_url( admin_url( 'admin-post.php?action=rs_doc_admin&id=' . rawurlencode( (string) $id ) ), 'rs_doc_admin_' . $id );
					if ( '' !== (string) $d['mailed'] ) {
						$st = ( 'summary' === $d['via'] ? __( 'με το συγκεντρωτικό', 'revenue-splitter' ) : __( 'στάλθηκε', 'revenue-splitter' ) ) . ' ' . wp_date( 'd/m/Y', strtotime( (string) $d['mailed'] ) );
					} elseif ( empty( $d['notify'] ) || '' === RS_Emails::get_email( (string) $d['ben'] ) ) {
						$st = __( 'χωρίς email', 'revenue-splitter' );
					} else {
						$st = __( 'εκκρεμεί', 'revenue-splitter' );
					}
					?>
					<tr>
						<td><?php echo esc_html( (string) $d['ben'] ); ?></td>
						<td><a href="<?php echo esc_url( $view ); ?>" target="_blank" rel="noopener"><?php echo esc_html( self::title( $d ) ); ?></a> <span class="rs-muted"><?php echo esc_html( strtoupper( (string) $d['ext'] ) ); ?></span><?php if ( self::missing( $d ) ) : ?> <strong class="rs-docs-lost"><?php esc_html_e( 'λείπει το αρχείο', 'revenue-splitter' ); ?></strong><?php endif; ?></td>
						<td><?php echo esc_html( self::dmy( (string) $d['date'] ) ); ?></td>
						<td><?php echo esc_html( null === $d['amount'] ? '—' : RS_Statements::money( (float) $d['amount'] ) ); ?></td>
						<td><?php echo esc_html( $st ); ?></td>
						<td>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&replace=' . rawurlencode( (string) $id ) ) ); ?>"><?php esc_html_e( 'Αντικατάσταση', 'revenue-splitter' ); ?></a>
							<?php if ( '' === (string) $d['mailed'] && '' !== RS_Emails::get_email( (string) $d['ben'] ) && ! self::missing( $d ) ) : ?>
								<form method="post" class="rs-inline">
									<?php $hid( 'notify', (string) $id ); ?>
									<button type="submit" class="button button-small"><?php esc_html_e( 'Στείλε email', 'revenue-splitter' ); ?></button>
								</form>
							<?php endif; ?>
							<form method="post" class="rs-inline" onsubmit="return confirm(this.dataset.q);" data-q="<?php esc_attr_e( 'Να σβηστεί το έγγραφο;', 'revenue-splitter' ); ?>">
								<?php $hid( 'delete', (string) $id ); ?>
								<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Διαγραφή', 'revenue-splitter' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2 class="rs-h2"><?php esc_html_e( 'Ρυθμίσεις', 'revenue-splitter' ); ?></h2>
			<form method="post" class="rs-docs-form">
				<?php $hid( 'settings' ); ?>
				<p><label class="rs-docs-check"><input type="checkbox" name="rs_docs_test" value="1" <?php checked( $set['test'] ); ?> /> <?php esc_html_e( 'Λειτουργία δοκιμής (όλα τα email μόνο στη διεύθυνση δοκιμής)', 'revenue-splitter' ); ?></label></p>
				<p><label><?php esc_html_e( 'Διεύθυνση δοκιμής (κενό = το email διαχειριστή του site)', 'revenue-splitter' ); ?><br />
					<input type="email" name="rs_docs_test_to" value="<?php echo esc_attr( $set['test_to'] ); ?>" size="32" /></label></p>
				<p><label><?php esc_html_e( 'Σελίδα του portal (για τα links των email)', 'revenue-splitter' ); ?><br />
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'rs_docs_page',
							'selected'          => (int) $set['page'],
							'show_option_none'  => esc_html__( 'Αυτόματα (η σελίδα με το [author_portal])', 'revenue-splitter' ),
							'option_none_value' => '0',
						)
					);
					?>
				</label></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση', 'revenue-splitter' ); ?></button></p>
			</form>

			<h2 class="rs-h2"><?php esc_html_e( 'Ιστορικό email', 'revenue-splitter' ); ?></h2>
			<table class="widefat striped rs-table">
				<thead><tr>
					<th><?php esc_html_e( 'Πότε', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Είδος', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Προς', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Αποτέλεσμα', 'revenue-splitter' ); ?></th>
				</tr></thead>
				<tbody>
				<?php $log = array_slice( self::log_rows(), 0, 50 ); ?>
				<?php if ( empty( $log ) ) : ?>
					<tr><td colspan="5" class="rs-empty"><?php esc_html_e( 'Δεν έχει σταλεί email ακόμη.', 'revenue-splitter' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $log as $l ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( (string) ( $l['at'] ?? '' ) ) ) ); ?></td>
						<td><?php echo esc_html( (string) ( $l['ben'] ?? '' ) ); ?></td>
						<td><?php echo esc_html( 'summary' === ( $l['kind'] ?? '' ) ? __( 'συγκεντρωτικό', 'revenue-splitter' ) : ( 'missing' === ( $l['kind'] ?? '' ) ? __( 'αρχεία που λείπουν', 'revenue-splitter' ) : __( 'νέο έγγραφο', 'revenue-splitter' ) ) ); ?></td>
						<td><?php echo esc_html( (string) ( $l['to'] ?? '' ) ); ?></td>
						<td><?php echo esc_html( self::result_text( (string) ( $l['result'] ?? '' ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php RS_Admin_UI::footer(); ?>
		</div>
		<?php
	}
}
