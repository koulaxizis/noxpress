<?php
/**
 * RS_Mailout — «Αποστολή σε δικαιούχους» (1.30.0).
 *
 * One e-mail per beneficiary with an address on file: subject and HTML
 * body with {όνομα}, {portal} and (1.32.0) {αστέρια}, one optional PDF from the Media Library,
 * a dry run, a test send, a schedule or «now», a throttle, pause, cancel
 * and a log per recipient. Through the site's own wp_mail(), like every
 * other Revenue Splitter e-mail, so it leaves from whatever the site's
 * mail plugin is set to.
 *
 * Exactly once per person:
 *  - Scheduling freezes the list: one row per recipient in
 *    {prefix}rs_mailout, UNIQUE (campaign, email).
 *  - Before an e-mail goes, its row is claimed with one UPDATE … WHERE
 *    state = 'pending'. Two cron runs, or a double click, cannot both win.
 *  - A row left in 'sending' (the request died during wp_mail) is never
 *    sent again by itself: it shows as «άγνωστο» for a person to decide.
 *  - Only a clean false from wp_mail() is tried again, at most MAX_TRIES.
 *  - One tick at a time (an INSERT IGNORE lock row in the options table).
 *
 * Stopping: «Ακύρωση» before or during, «Παύση» during (it stops before
 * the next e-mail). Nothing resumes by itself. A schedule that is more
 * than LATE seconds late when the first tick runs pauses instead of
 * sending, so a dead WP-Cron never fires an old announcement days later.
 *
 * Nothing here returns an address unmasked, except to the admin screen.
 *
 * 1.32.0: {αστέρια} becomes five star links with a personal rating token
 * (RS_Feedback), made when each e-mail leaves; a test e-mail's token marks
 * its answers as test answers. The preview shows the stars with «#» links.
 * The «Αξιολογήσεις portal» section of this screen is RS_Feedback's.
 */

defined( 'ABSPATH' ) || exit;

final class RS_Mailout {

	const OPT        = 'rs_mailout';
	const OPT_DB     = 'rs_mailout_db';
	const DB_VER     = '1';
	const LOCK       = 'rs_mailout_lock';
	const HOOK       = 'rs_mailout_tick';
	const SLUG       = 'revenue-splitter-mailout';
	const ACTION     = 'rs_mailout';
	const MAX_RCPT   = 500;
	const MAX_BYTES  = 5 * MB_IN_BYTES;
	const MAX_TRIES  = 3;
	const STALE      = 600;
	const LATE       = 12 * HOUR_IN_SECONDS;
	const TEST_MAX   = 10;
	const KEEP_DAYS  = 90;
	const PH_NAME    = '{όνομα}';
	const PH_PORTAL  = '{portal}';

	/** @var string Last wp_mail_failed message of this request. */
	private static $last_error = '';

	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 9 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_post' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'mail_failed' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );

		// A scheduled or running send whose WP-Cron event was lost (e.g. the
		// plugin was deactivated) gets its run back. The LATE rule still
		// pauses one that is long overdue.
		// Only in wp-admin and WP-Cron runs: the draft is not autoloaded.
		if ( ! is_admin() && ! wp_doing_cron() ) {
			return;
		}
		$c = self::campaign();
		if ( in_array( $c['state'], array( 'scheduled', 'running' ), true ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( max( time(), (int) $c['start'] ), self::HOOK );
		}
	}

	/* =====================================================================
	 * Storage
	 * =================================================================== */

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rs_mailout';
	}

	/** Creates or updates the log table (dbDelta), once per DB_VER. */
	public static function install(): void {
		if ( self::DB_VER === (string) get_option( self::OPT_DB, '' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t   = self::table();
		$cs  = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign varchar(40) NOT NULL,
			who varchar(190) NOT NULL,
			email varchar(190) NOT NULL,
			state varchar(12) NOT NULL DEFAULT 'pending',
			tries tinyint(3) unsigned NOT NULL DEFAULT 0,
			updated datetime NOT NULL,
			note varchar(190) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY campaign_email (campaign,email),
			KEY campaign_state (campaign,state)
		) {$cs};";
		dbDelta( $sql );
		update_option( self::OPT_DB, self::DB_VER, false );
	}

	/** The current campaign, with defaults. */
	public static function campaign(): array {
		$c = get_option( self::OPT, array() );
		$c = is_array( $c ) ? $c : array();
		return array_merge(
			array(
				'id'         => '',
				'state'      => 'draft',
				'subject'    => '',
				'body'       => '',
				'attachment' => 0,
				'reply_to'   => '',
				'frame'      => 'none',
				'rate'       => 1,
				'exclude'    => array(),
				'start'      => 0,
				'count'      => 0,
				'note'       => '',
				'changed'    => 0,
			),
			$c
		);
	}

	private static function put( array $c ): void {
		$c['changed'] = time();
		update_option( self::OPT, $c, false );
		wp_cache_delete( self::OPT, 'options' );
	}

	/** A fresh read of the state, past the object cache (pause/cancel). */
	private static function live_state(): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a deliberate uncached read: pause and cancel must be seen before the next e-mail.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPT ) );
		$c   = is_string( $raw ) ? maybe_unserialize( $raw ) : array();
		return is_array( $c ) && isset( $c['state'] ) ? (string) $c['state'] : 'draft';
	}

	/** States in which subject, body and list can still change. */
	public static function editable( array $c ): bool {
		return in_array( $c['state'], array( 'draft', 'done', 'cancelled' ), true );
	}

	/* =====================================================================
	 * Draft
	 * =================================================================== */

	/**
	 * Saves the draft. Only while nothing is scheduled or sending; after a
	 * finished or cancelled send it starts a new draft from the same text.
	 *
	 * @param  array $in subject, body, attachment, reply_to, frame, rate, exclude.
	 * @return array|WP_Error The saved campaign.
	 */
	public static function save_draft( array $in ) {
		$c = self::campaign();
		if ( ! self::editable( $c ) ) {
			return new WP_Error( 'rs_mailout_busy', __( 'Υπάρχει προγραμματισμένη ή ενεργή αποστολή. Ακύρωσέ την πρώτα.', 'revenue-splitter' ) );
		}
		if ( 'draft' !== $c['state'] ) {
			$c['id']    = '';
			$c['state'] = 'draft';
			$c['start'] = 0;
			$c['count'] = 0;
			$c['note']  = '';
		}
		if ( array_key_exists( 'subject', $in ) ) {
			$c['subject'] = mb_substr( trim( sanitize_text_field( (string) $in['subject'] ) ), 0, 200 );
		}
		if ( array_key_exists( 'body', $in ) ) {
			$c['body'] = wp_kses_post( (string) $in['body'] );
		}
		if ( array_key_exists( 'attachment', $in ) ) {
			$id = (int) $in['attachment'];
			if ( $id > 0 ) {
				$ok = self::attachment_info( $id );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
			}
			$c['attachment'] = max( 0, $id );
		}
		if ( array_key_exists( 'reply_to', $in ) ) {
			$r = strtolower( trim( (string) $in['reply_to'] ) );
			if ( '' !== $r && false === is_email( $r ) ) {
				return new WP_Error( 'rs_mailout_reply', __( 'Η διεύθυνση απάντησης δεν είναι έγκυρο email.', 'revenue-splitter' ) );
			}
			$c['reply_to'] = $r;
		}
		if ( array_key_exists( 'frame', $in ) ) {
			$c['frame'] = 'rs' === $in['frame'] ? 'rs' : 'none';
		}
		if ( array_key_exists( 'rate', $in ) ) {
			$c['rate'] = min( 20, max( 1, (int) $in['rate'] ) );
		}
		if ( array_key_exists( 'exclude', $in ) ) {
			$names = class_exists( 'RS_Beneficiaries' ) ? RS_Beneficiaries::collect_names() : array();
			$ex    = array();
			foreach ( (array) $in['exclude'] as $n ) {
				$n = (string) $n;
				if ( in_array( $n, $names, true ) ) {
					$ex[] = $n;
				}
			}
			$c['exclude'] = array_values( array_unique( $ex ) );
		}
		self::put( $c );
		return $c;
	}

	/**
	 * A PDF of this site's Media Library, at most MAX_BYTES.
	 *
	 * @return array|WP_Error path, name, bytes.
	 */
	public static function attachment_info( int $id ) {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'attachment' !== $post->post_type || 'application/pdf' !== get_post_mime_type( $post ) ) {
			return new WP_Error( 'rs_mailout_pdf', __( 'Το συνημμένο πρέπει να είναι PDF της Βιβλιοθήκης πολυμέσων.', 'revenue-splitter' ) );
		}
		$path = (string) get_attached_file( $id );
		if ( '' === $path || ! is_readable( $path ) ) {
			return new WP_Error( 'rs_mailout_pdf', __( 'Το αρχείο PDF δεν βρέθηκε στον server.', 'revenue-splitter' ) );
		}
		$bytes = (int) filesize( $path );
		if ( $bytes <= 0 || $bytes > self::MAX_BYTES ) {
			return new WP_Error( 'rs_mailout_pdf', __( 'Το PDF πρέπει να είναι έως 5 MB.', 'revenue-splitter' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- four bytes of a local file.
		$fh   = fopen( $path, 'rb' );
		$head = $fh ? (string) fread( $fh, 4 ) : '';
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( '%PDF' !== $head ) {
			return new WP_Error( 'rs_mailout_pdf', __( 'Το αρχείο δεν είναι PDF.', 'revenue-splitter' ) );
		}
		return array(
			'path'  => $path,
			'name'  => wp_basename( $path ),
			'bytes' => $bytes,
		);
	}

	/* =====================================================================
	 * Recipients and messages
	 * =================================================================== */

	/**
	 * Who would get it: current beneficiaries with a valid address on
	 * file, one e-mail per address (a second name with the same address is
	 * listed as a duplicate), minus the excluded names.
	 *
	 * @return array{send:array<int,array{who:string,email:string}>,excluded:string[],no_email:string[],duplicate:string[]}
	 */
	public static function recipients( array $c ): array {
		$out   = array(
			'send'      => array(),
			'excluded'  => array(),
			'no_email'  => array(),
			'duplicate' => array(),
		);
		$names = class_exists( 'RS_Beneficiaries' ) ? RS_Beneficiaries::collect_names() : array();
		$seen  = array();
		foreach ( $names as $who ) {
			$who   = (string) $who;
			$email = RS_Emails::get_email( $who );
			if ( '' === $email ) {
				$out['no_email'][] = $who;
				continue;
			}
			if ( in_array( $who, (array) $c['exclude'], true ) ) {
				$out['excluded'][] = $who;
				continue;
			}
			if ( isset( $seen[ $email ] ) ) {
				$out['duplicate'][] = $who;
				continue;
			}
			$seen[ $email ]  = true;
			$out['send'][] = array(
				'who'   => $who,
				'email' => $email,
			);
		}
		return $out;
	}

	/**
	 * The subject and HTML of one recipient's e-mail.
	 *
	 * @return array{subject:string,html:string}
	 */
	public static function message( array $c, string $who, bool $test = false, string $stars = '' ): array {
		$portal  = class_exists( 'RS_Portal' ) ? RS_Portal::page_url() : home_url( '/' );
		$subject = str_replace( self::PH_NAME, $who, (string) $c['subject'] );
		$subject = wp_specialchars_decode( $subject, ENT_QUOTES );
		if ( $test ) {
			$subject = __( '[ΔΟΚΙΜΗ]', 'revenue-splitter' ) . ' ' . $subject;
		}
		$body = wp_kses_post( (string) $c['body'] );
		$body = str_replace(
			array( self::PH_NAME, self::PH_PORTAL ),
			array( esc_html( $who ), esc_url( $portal ) ),
			$body
		);
		$body = wpautop( $body );
		// 1.32.0: {αστέρια} after wpautop, so the star table stays whole.
		if ( class_exists( 'RS_Feedback' ) ) {
			$body = RS_Feedback::fill( $body, '' !== $stars ? $stars : RS_Feedback::stars_html( '' ) );
		}
		if ( 'rs' === $c['frame'] ) {
			$html = RS_Emails::wrap( $body );
		} else {
			$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:16px;">' . $body . '</body></html>';
		}
		return array(
			'subject' => $subject,
			'html'    => $html,
		);
	}

	/** Sends one e-mail. To: that one address only, never CC or BCC. */
	private static function deliver( array $c, string $who, string $to, bool $test = false ): bool {
		$stars = '';
		if ( class_exists( 'RS_Feedback' ) && false !== strpos( (string) $c['body'], RS_Feedback::PH ) ) {
			$tok = RS_Feedback::token( $who, $test );
			if ( '' === $tok ) {
				self::$last_error = __( 'Δεν έγινε το link αξιολόγησης (λείπει το email του δικαιούχου).', 'revenue-splitter' );
				return false;
			}
			$stars = RS_Feedback::stars_html( $tok );
		}
		$m       = self::message( $c, $who, $test, $stars );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( '' !== $c['reply_to'] && is_email( $c['reply_to'] ) ) {
			$headers[] = 'Reply-To: ' . $c['reply_to'];
		}
		$files = array();
		if ( (int) $c['attachment'] > 0 ) {
			$a = self::attachment_info( (int) $c['attachment'] );
			if ( is_wp_error( $a ) ) {
				self::$last_error = $a->get_error_message();
				return false;
			}
			$files[] = $a['path'];
		}
		self::$last_error = '';
		// 1.32.0: an e-mail with rating tokens is sensitive (Bible §12
		// «Email της σουίτας»): a mail log keeps no content of it.
		$sensitive = '' !== $stars;
		if ( $sensitive ) {
			add_filter( 'noxpress_mail_sensitive', '__return_true', 99 );
		}
		$ok = (bool) wp_mail( $to, $m['subject'], $m['html'], $headers, $files );
		if ( $sensitive ) {
			remove_filter( 'noxpress_mail_sensitive', '__return_true', 99 );
		}
		return $ok;
	}

	public static function mail_failed( $err ): void {
		if ( $err instanceof WP_Error ) {
			self::$last_error = self::scrub( $err->get_error_message() );
		}
	}

	/** An error line without addresses, at most 190 characters. */
	private static function scrub( string $s ): string {
		$s = (string) preg_replace( '/[^\s<>"\']+@[^\s<>"\']+/u', '***', $s );
		return mb_substr( trim( wp_strip_all_tags( $s ) ), 0, 190 );
	}

	/** a***@e***.com */
	public static function mask( string $email ): string {
		return class_exists( 'RS_Documents' ) ? RS_Documents::mask( $email ) : '***';
	}

	/** Checks that the draft can go out; null when it can. */
	public static function problem( array $c ): ?WP_Error {
		if ( '' === trim( (string) $c['subject'] ) ) {
			return new WP_Error( 'rs_mailout_subject', __( 'Λείπει το θέμα.', 'revenue-splitter' ) );
		}
		if ( '' === trim( wp_strip_all_tags( (string) $c['body'] ) ) ) {
			return new WP_Error( 'rs_mailout_body', __( 'Λείπει το κείμενο.', 'revenue-splitter' ) );
		}
		if ( (int) $c['attachment'] > 0 ) {
			$a = self::attachment_info( (int) $c['attachment'] );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
		}
		// 1.32.0: the star links need the portal page.
		if ( class_exists( 'RS_Feedback' ) && false !== strpos( (string) $c['body'], RS_Feedback::PH )
			&& '' === RS_Portal::page_url( false ) ) {
			return new WP_Error( 'rs_mailout_stars', __( 'Το {αστέρια} χρειάζεται τη σελίδα του Author Portal: δεν βρέθηκε δημοσιευμένη σελίδα με το shortcode.', 'revenue-splitter' ) );
		}
		return null;
	}

	/* =====================================================================
	 * Test, schedule, pause, cancel
	 * =================================================================== */

	/**
	 * A test e-mail with «[ΔΟΚΙΜΗ]» in the subject, to one beneficiary's
	 * address on file (as that beneficiary) or, with '', to the site's
	 * admin address. Not part of the send. At most TEST_MAX an hour.
	 *
	 * @return array|WP_Error sent_to (masked), accepted.
	 */
	public static function test( string $who = '' ) {
		$c   = self::campaign();
		$bad = self::problem( $c );
		if ( $bad ) {
			return $bad;
		}
		if ( '' !== $who ) {
			$names = class_exists( 'RS_Beneficiaries' ) ? RS_Beneficiaries::collect_names() : array();
			$to    = in_array( $who, $names, true ) ? RS_Emails::get_email( $who ) : '';
			if ( '' === $to ) {
				return new WP_Error( 'rs_mailout_who', __( 'Αυτός ο δικαιούχος δεν έχει email στα αρχεία.', 'revenue-splitter' ) );
			}
			$as = $who;
		} else {
			$to = (string) get_option( 'admin_email', '' );
			if ( false === is_email( $to ) ) {
				return new WP_Error( 'rs_mailout_who', __( 'Το site δεν έχει έγκυρο email διαχειριστή.', 'revenue-splitter' ) );
			}
			$names = self::recipients( $c )['send'];
			$as    = $names ? $names[0]['who'] : __( 'Δοκιμή', 'revenue-splitter' );
		}
		$n = (int) get_transient( 'rs_mailout_tests' );
		if ( $n >= self::TEST_MAX ) {
			return new WP_Error( 'rs_mailout_tests', __( 'Πολλές δοκιμές μέσα σε μία ώρα. Δοκίμασε ξανά αργότερα.', 'revenue-splitter' ) );
		}
		set_transient( 'rs_mailout_tests', $n + 1, HOUR_IN_SECONDS );
		$ok = self::deliver( $c, $as, $to, true );
		return array(
			'sent_to'  => self::mask( $to ),
			'as'       => $as,
			'accepted' => $ok,
			'error'    => $ok ? '' : self::$last_error,
		);
	}

	/**
	 * Freezes the list and schedules the send. $when is 'now' or a local
	 * time «YYYY-MM-DD HH:MM» in the site's time zone, at most 60 days
	 * ahead. $expect must equal the number of recipients of the dry run,
	 * so nobody schedules a list they did not look at.
	 *
	 * @return array|WP_Error The campaign.
	 */
	public static function schedule( string $when, int $expect ) {
		$c = self::campaign();
		if ( 'draft' !== $c['state'] ) {
			return new WP_Error( 'rs_mailout_busy', __( 'Υπάρχει ήδη προγραμματισμένη ή ενεργή αποστολή, ή η τελευταία δεν άνοιξε ξανά ως πρόχειρο.', 'revenue-splitter' ) );
		}
		$bad = self::problem( $c );
		if ( $bad ) {
			return $bad;
		}
		$list = self::recipients( $c )['send'];
		$n    = count( $list );
		if ( 0 === $n ) {
			return new WP_Error( 'rs_mailout_none', __( 'Κανένας παραλήπτης με email.', 'revenue-splitter' ) );
		}
		if ( $n > self::MAX_RCPT ) {
			return new WP_Error( 'rs_mailout_many', __( 'Πάνω από 500 παραλήπτες.', 'revenue-splitter' ) );
		}
		if ( $expect !== $n ) {
			return new WP_Error(
				'rs_mailout_count',
				/* translators: 1: recipients now, 2: number given */
				sprintf( __( 'Οι παραλήπτες είναι τώρα %1$d, όχι %2$d. Δες ξανά τη λίστα.', 'revenue-splitter' ), $n, $expect )
			);
		}
		if ( 'now' === $when ) {
			$ts = time();
		} else {
			$dt = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $when, wp_timezone() );
			if ( ! $dt || $dt->format( 'Y-m-d H:i' ) !== $when ) {
				return new WP_Error( 'rs_mailout_when', __( 'Η ώρα πρέπει να είναι «ΕΕΕΕ-ΜΜ-ΗΗ ΩΩ:ΛΛ» ή «now».', 'revenue-splitter' ) );
			}
			$ts = $dt->getTimestamp();
			if ( $ts < time() - 60 || $ts > time() + 60 * DAY_IN_SECONDS ) {
				return new WP_Error( 'rs_mailout_when', __( 'Η ώρα πρέπει να είναι στο μέλλον, έως 60 ημέρες.', 'revenue-splitter' ) );
			}
		}

		self::install();
		global $wpdb;
		$id  = gmdate( 'YmdHis' ) . '-' . strtolower( wp_generate_password( 6, false, false ) );
		$now = current_time( 'mysql', true );
		foreach ( $list as $r ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$wpdb->insert(
				self::table(),
				array(
					'campaign' => $id,
					'who'      => mb_substr( $r['who'], 0, 190 ),
					'email'    => $r['email'],
					'state'    => 'pending',
					'tries'    => 0,
					'updated'  => $now,
					'note'     => '',
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}
		$c['id']    = $id;
		$c['state'] = 'scheduled';
		$c['start'] = $ts;
		$c['count'] = $n;
		$c['note']  = '';
		self::put( $c );
		wp_schedule_single_event( max( time(), $ts ), self::HOOK );
		return $c;
	}

	/** pause | resume | cancel. */
	public static function control( string $what ) {
		$c = self::campaign();
		$s = $c['state'];
		if ( 'pause' === $what && in_array( $s, array( 'scheduled', 'running' ), true ) ) {
			$c['state'] = 'paused';
		} elseif ( 'resume' === $what && 'paused' === $s ) {
			$c['state'] = 'running';
			$c['note']  = '';
			if ( $c['start'] > time() ) {
				$c['state'] = 'scheduled';
			}
			wp_schedule_single_event( max( time(), (int) $c['start'] ), self::HOOK );
		} elseif ( 'cancel' === $what && in_array( $s, array( 'scheduled', 'running', 'paused' ), true ) ) {
			$c['state'] = 'cancelled';
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET state = 'cancelled', updated = %s WHERE campaign = %s AND state = 'pending'", current_time( 'mysql', true ), $c['id'] ) );
			wp_clear_scheduled_hook( self::HOOK );
		} else {
			return new WP_Error( 'rs_mailout_state', __( 'Αυτή η ενέργεια δεν ισχύει στην τωρινή κατάσταση.', 'revenue-splitter' ) );
		}
		self::put( $c );
		return $c;
	}

	/* =====================================================================
	 * Sending (WP-Cron)
	 * =================================================================== */

	private static function lock(): bool {
		global $wpdb;
		$now = time();
		for ( $i = 0; $i < 2; $i++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an atomic lock: INSERT IGNORE on the unique option_name.
			$got = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, (string) $now ) );
			if ( $got ) {
				return true;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$at = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
			if ( $at > 0 && $now - $at < 300 ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a lock older than 5 minutes belongs to a dead request.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, (string) $at ) );
		}
		return false;
	}

	private static function unlock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		wp_cache_delete( self::LOCK, 'options' );
	}

	/** One WP-Cron run: up to `rate` e-mails, then the next run in a minute. */
	public static function tick(): void {
		if ( ! self::lock() ) {
			return;
		}
		try {
			self::run_tick();
		} finally {
			self::unlock();
		}
	}

	private static function run_tick(): void {
		wp_cache_delete( self::OPT, 'options' );
		$c = self::campaign();
		if ( '' === $c['id'] || ! in_array( $c['state'], array( 'scheduled', 'running' ), true ) ) {
			return;
		}
		if ( 'scheduled' === $c['state'] ) {
			if ( time() < (int) $c['start'] ) {
				wp_schedule_single_event( (int) $c['start'], self::HOOK );
				return;
			}
			if ( time() - (int) $c['start'] > self::LATE ) {
				$c['state'] = 'paused';
				$c['note']  = 'late';
				self::put( $c );
				return;
			}
			$c['state'] = 'running';
			self::put( $c );
		}

		global $wpdb;
		$t    = self::table();
		$sent = 0;
		$rate = max( 1, (int) $c['rate'] );
		while ( $sent < $rate ) {
			if ( 'running' !== self::live_state() ) {
				return;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, who, email, tries FROM {$t} WHERE campaign = %s AND state = 'pending' ORDER BY id ASC LIMIT 1", $c['id'] ), ARRAY_A );
			if ( ! $row ) {
				break;
			}
			$now = current_time( 'mysql', true );
			// The claim: only one run can move this row from pending.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$won = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET state = 'sending', tries = tries + 1, updated = %s WHERE id = %d AND state = 'pending'", $now, (int) $row['id'] ) );
			if ( 1 !== (int) $won ) {
				continue;
			}
			// The address must still be this beneficiary's address on file.
			if ( ! hash_equals( RS_Emails::get_email( (string) $row['who'] ), (string) $row['email'] ) ) {
				self::mark( (int) $row['id'], 'skipped', __( 'Το email άλλαξε ή αφαιρέθηκε μετά τον προγραμματισμό.', 'revenue-splitter' ) );
				continue;
			}
			$ok = self::deliver( $c, (string) $row['who'], (string) $row['email'] );
			++$sent;
			if ( $ok ) {
				self::mark( (int) $row['id'], 'sent', '' );
			} elseif ( (int) $row['tries'] + 1 < self::MAX_TRIES ) {
				self::mark( (int) $row['id'], 'pending', self::$last_error );
			} else {
				self::mark( (int) $row['id'], 'failed', self::$last_error );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE campaign = %s AND state = 'pending'", $c['id'] ) );
		if ( $left > 0 ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
			return;
		}
		if ( 'running' === self::live_state() ) {
			$c          = self::campaign();
			$c['state'] = 'done';
			self::put( $c );
			self::prune();
		}
	}

	private static function mark( int $id, string $state, string $note ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$wpdb->update(
			self::table(),
			array(
				'state'   => $state,
				'updated' => current_time( 'mysql', true ),
				'note'    => mb_substr( $note, 0, 190 ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/** Log rows older than KEEP_DAYS go. */
	private static function prune(): void {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE updated < %s', $cut ) );
	}

	/* =====================================================================
	 * Status
	 * =================================================================== */

	/**
	 * The campaign and its log. With $emails, the rows carry the address
	 * (admin screen only); otherwise masked.
	 */
	public static function status( bool $emails = false ): array {
		$c    = self::campaign();
		$rows = array();
		$cnt  = array(
			'pending'   => 0,
			'sending'   => 0,
			'unknown'   => 0,
			'sent'      => 0,
			'failed'    => 0,
			'skipped'   => 0,
			'cancelled' => 0,
		);
		if ( '' !== $c['id'] && self::DB_VER === (string) get_option( self::OPT_DB, '' ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$res   = $wpdb->get_results( $wpdb->prepare( 'SELECT who, email, state, tries, updated, note FROM ' . self::table() . ' WHERE campaign = %s ORDER BY id ASC', $c['id'] ), ARRAY_A );
			$stale = gmdate( 'Y-m-d H:i:s', time() - self::STALE );
			foreach ( (array) $res as $r ) {
				$st = (string) $r['state'];
				if ( 'sending' === $st && $r['updated'] < $stale ) {
					$st = 'unknown';
				}
				if ( isset( $cnt[ $st ] ) ) {
					++$cnt[ $st ];
				}
				$rows[] = array(
					'name'    => (string) $r['who'],
					'email'   => $emails ? (string) $r['email'] : self::mask( (string) $r['email'] ),
					'state'   => $st,
					'tries'   => (int) $r['tries'],
					'updated' => get_date_from_gmt( (string) $r['updated'], 'Y-m-d H:i' ),
					'note'    => (string) $r['note'],
				);
			}
		}
		return array(
			'campaign' => $c['id'],
			'state'    => $c['state'],
			'note'     => $c['note'],
			'start'    => $c['start'] ? wp_date( 'Y-m-d H:i', (int) $c['start'] ) : '',
			'count'    => (int) $c['count'],
			'rate'     => (int) $c['rate'],
			'counts'   => $cnt,
			'rows'     => $rows,
		);
	}

	/** The dry run, as data (masked unless $emails). */
	public static function preview( bool $emails = false, string $sample = '' ): array {
		$c    = self::campaign();
		$r    = self::recipients( $c );
		$list = array();
		foreach ( $r['send'] as $x ) {
			$list[] = array(
				'name'  => $x['who'],
				'email' => $emails ? $x['email'] : self::mask( $x['email'] ),
			);
		}
		$att = null;
		if ( (int) $c['attachment'] > 0 ) {
			$a   = self::attachment_info( (int) $c['attachment'] );
			$att = is_wp_error( $a ) ? array( 'error' => $a->get_error_message() ) : array(
				'id'    => (int) $c['attachment'],
				'name'  => $a['name'],
				'bytes' => $a['bytes'],
			);
		}
		$who = '' !== $sample ? $sample : ( $r['send'] ? $r['send'][0]['who'] : '' );
		$bad = self::problem( $c );
		$m   = self::message( $c, '' !== $who ? $who : __( 'Δοκιμή', 'revenue-splitter' ) );
		return array(
			'state'      => $c['state'],
			'ready'      => null === $bad,
			'problem'    => $bad ? $bad->get_error_message() : '',
			'subject'    => $m['subject'],
			'sample_for' => $who,
			'html'       => $m['html'],
			'attachment' => $att,
			'reply_to'   => '' !== $c['reply_to'] ? self::mask( $c['reply_to'] ) : '',
			'rate'       => (int) $c['rate'],
			'minutes'    => (int) ceil( count( $list ) / max( 1, (int) $c['rate'] ) ),
			'count'      => count( $list ),
			'recipients' => $list,
			'excluded'   => $r['excluded'],
			'no_email'   => $r['no_email'],
			'duplicate'  => $r['duplicate'],
		);
	}

	/* =====================================================================
	 * Admin screen
	 * =================================================================== */

	public static function admin_menu(): void {
		add_submenu_page(
			RS_Admin_UI::SLUG_MENU,
			__( 'Revenue Splitter — Αποστολή σε δικαιούχους', 'revenue-splitter' ),
			__( 'RS Αποστολή', 'revenue-splitter' ),
			RS_Admin_UI::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	private static function back( string $msg, string $err = '' ): void {
		$url = add_query_arg(
			array(
				'page'  => self::SLUG,
				'rs_mo' => $msg,
			),
			admin_url( 'admin.php' )
		);
		if ( '' !== $err ) {
			set_transient( 'rs_mailout_err_' . get_current_user_id(), $err, 120 );
		}
		wp_safe_redirect( $url );
		exit;
	}

	public static function handle_post(): void {
		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'revenue-splitter' ) );
		}
		check_admin_referer( 'rs_mailout' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$do = isset( $_POST['rs_do'] ) ? sanitize_key( wp_unslash( $_POST['rs_do'] ) ) : '';
		$r  = null;
		switch ( $do ) {
			case 'save':
				$r = self::save_draft(
					array(
						'subject'    => isset( $_POST['rs_subject'] ) ? wp_unslash( $_POST['rs_subject'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized in save_draft.
						'body'       => isset( $_POST['rs_body'] ) ? wp_unslash( $_POST['rs_body'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- wp_kses_post in save_draft.
						'attachment' => isset( $_POST['rs_attachment'] ) ? absint( $_POST['rs_attachment'] ) : 0,
						'reply_to'   => isset( $_POST['rs_reply_to'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_reply_to'] ) ) : '',
						'frame'      => isset( $_POST['rs_frame'] ) ? sanitize_key( wp_unslash( $_POST['rs_frame'] ) ) : 'none',
						'rate'       => isset( $_POST['rs_rate'] ) ? absint( $_POST['rs_rate'] ) : 1,
						'exclude'    => isset( $_POST['rs_exclude'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['rs_exclude'] ) ) : array(),
					)
				);
				break;
			case 'test':
				$r = self::test( isset( $_POST['rs_test_who'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_test_who'] ) ) : '' );
				if ( is_array( $r ) && empty( $r['accepted'] ) ) {
					$r = new WP_Error( 'rs_mailout_test', __( 'Το WordPress δεν δέχτηκε το δοκιμαστικό email.', 'revenue-splitter' ) . ( '' !== $r['error'] ? ' ' . $r['error'] : '' ) );
				}
				break;
			case 'schedule':
				$when = ! empty( $_POST['rs_now'] ) ? 'now' : str_replace( 'T', ' ', isset( $_POST['rs_when'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_when'] ) ) : '' );
				if ( empty( $_POST['rs_confirm'] ) ) {
					$r = new WP_Error( 'rs_mailout_confirm', __( 'Τσέκαρε ότι έλεγξες τη λίστα και τη δοκιμή.', 'revenue-splitter' ) );
				} else {
					$r = self::schedule( $when, isset( $_POST['rs_expect'] ) ? absint( $_POST['rs_expect'] ) : -1 );
				}
				break;
			case 'pause':
			case 'resume':
			case 'cancel':
				$r = self::control( $do );
				break;
			case 'feedback':
			case 'feedback_clear':
				$r = RS_Feedback::handle_admin( $do );
				break;
			case 'guide':
				$r = RS_Guide::save(
					isset( $_POST['rs_guide'] ) ? absint( $_POST['rs_guide'] ) : 0,
					! empty( $_POST['rs_guide_public'] )
				);
				break;
		}
		// phpcs:enable
		if ( is_wp_error( $r ) ) {
			self::back( 'err', $r->get_error_message() );
		}
		self::back( $do );
	}

	/** Latest PDFs of the Media Library, for the two pickers. */
	public static function pdfs(): array {
		$q = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'application/pdf',
				'post_status'    => 'inherit',
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		$out = array();
		foreach ( $q as $id ) {
			$out[ (int) $id ] = get_the_title( (int) $id ) . ' (' . wp_basename( (string) get_attached_file( (int) $id ) ) . ')';
		}
		return $out;
	}

	private static function state_label( string $s ): string {
		$l = array(
			'draft'     => __( 'Πρόχειρο', 'revenue-splitter' ),
			'scheduled' => __( 'Προγραμματισμένη', 'revenue-splitter' ),
			'running'   => __( 'Στέλνεται', 'revenue-splitter' ),
			'paused'    => __( 'Σε παύση', 'revenue-splitter' ),
			'done'      => __( 'Ολοκληρώθηκε', 'revenue-splitter' ),
			'cancelled' => __( 'Ακυρώθηκε', 'revenue-splitter' ),
			'pending'   => __( 'Εκκρεμεί', 'revenue-splitter' ),
			'sending'   => __( 'Στέλνεται', 'revenue-splitter' ),
			'unknown'   => __( 'Άγνωστο', 'revenue-splitter' ),
			'sent'      => __( 'Στάλθηκε', 'revenue-splitter' ),
			'failed'    => __( 'Απέτυχε', 'revenue-splitter' ),
			'skipped'   => __( 'Παραλείφθηκε', 'revenue-splitter' ),
		);
		return $l[ $s ] ?? $s;
	}

	private static function button( string $do, string $label, string $cls = 'button' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:6px;">
			<?php wp_nonce_field( 'rs_mailout' ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<input type="hidden" name="rs_do" value="<?php echo esc_attr( $do ); ?>" />
			<button type="submit" class="<?php echo esc_attr( $cls ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	public static function render(): void {
		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			return;
		}
		$c    = self::campaign();
		$st   = self::status( true );
		$pv   = self::preview( true );
		$edit = self::editable( $c );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag.
		$msg = isset( $_GET['rs_mo'] ) ? sanitize_key( wp_unslash( $_GET['rs_mo'] ) ) : '';
		$err = (string) get_transient( 'rs_mailout_err_' . get_current_user_id() );
		if ( '' !== $err ) {
			delete_transient( 'rs_mailout_err_' . get_current_user_id() );
		}
		$names = class_exists( 'RS_Beneficiaries' ) ? RS_Beneficiaries::collect_names() : array();
		$pdfs  = self::pdfs();
		$guide = RS_Guide::settings();
		$fmt   = static function ( int $b ): string {
			return size_format( $b, 1 );
		};
		?>
		<div class="wrap rs-wrap">
			<h1><?php esc_html_e( 'Αποστολή σε δικαιούχους', 'revenue-splitter' ); ?></h1>
			<p><?php esc_html_e( 'Ένα email ανά δικαιούχο με email στα αρχεία, μέσω της αλληλογραφίας του site. Κάθε email έχει έναν μόνο παραλήπτη. Στέλνεται μία φορά ανά άτομο.', 'revenue-splitter' ); ?></p>

			<?php if ( 'err' === $msg && '' !== $err ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $err ); ?></p></div>
			<?php elseif ( '' !== $msg && 'err' !== $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Έγινε.', 'revenue-splitter' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Κατάσταση', 'revenue-splitter' ); ?></h2>
			<p>
				<strong><?php echo esc_html( self::state_label( $st['state'] ) ); ?></strong>
				<?php if ( '' !== $st['start'] ) : ?>
					· <?php echo esc_html( sprintf( /* translators: %s: date time */ __( 'Έναρξη: %s', 'revenue-splitter' ), $st['start'] ) ); ?>
				<?php endif; ?>
				<?php if ( $st['count'] ) : ?>
					· <?php echo esc_html( sprintf( /* translators: 1: sent, 2: total */ __( 'Στάλθηκαν %1$d από %2$d', 'revenue-splitter' ), $st['counts']['sent'], $st['count'] ) ); ?>
				<?php endif; ?>
			</p>
			<?php if ( 'late' === $st['note'] ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Η αποστολή μπήκε σε παύση γιατί το WP-Cron έτρεξε πάνω από 12 ώρες μετά την ώρα έναρξης. Πάτησε «Συνέχεια» μόνο αν θέλεις να φύγει τώρα.', 'revenue-splitter' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $st['counts']['unknown'] ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Κάποια emails είναι «Άγνωστο»: η αποστολή τους διακόπηκε και δεν ξέρουμε αν έφυγαν. Δεν ξαναστέλνονται αυτόματα. Δες τα στο Sent του γραμματοκιβωτίου.', 'revenue-splitter' ); ?></p></div>
			<?php endif; ?>
			<p>
				<?php
				if ( in_array( $st['state'], array( 'scheduled', 'running' ), true ) ) {
					self::button( 'pause', __( 'Παύση', 'revenue-splitter' ) );
				}
				if ( 'paused' === $st['state'] ) {
					self::button( 'resume', __( 'Συνέχεια', 'revenue-splitter' ), 'button button-primary' );
				}
				if ( in_array( $st['state'], array( 'scheduled', 'running', 'paused' ), true ) ) {
					self::button( 'cancel', __( 'Ακύρωση αποστολής', 'revenue-splitter' ) );
				}
				?>
			</p>

			<?php if ( $st['rows'] ) : ?>
				<h2><?php esc_html_e( 'Αρχείο αποστολής', 'revenue-splitter' ); ?></h2>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Email', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Κατάσταση', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Ώρα', 'revenue-splitter' ); ?></th>
						<th><?php esc_html_e( 'Σημείωση', 'revenue-splitter' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $st['rows'] as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row['name'] ); ?></td>
							<td><?php echo esc_html( $row['email'] ); ?></td>
							<td><?php echo esc_html( self::state_label( $row['state'] ) ); ?></td>
							<td><?php echo esc_html( $row['updated'] ); ?></td>
							<td><?php echo esc_html( $row['note'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php if ( $edit ) : ?>
				<h2><?php esc_html_e( 'Σύνταξη', 'revenue-splitter' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'rs_mailout' ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
					<input type="hidden" name="rs_do" value="save" />
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="rs-mo-subject"><?php esc_html_e( 'Θέμα', 'revenue-splitter' ); ?></label></th>
							<td><input type="text" class="large-text" id="rs-mo-subject" name="rs_subject" maxlength="200" value="<?php echo esc_attr( $c['subject'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Το {όνομα} γίνεται το όνομα του δικαιούχου.', 'revenue-splitter' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Κείμενο', 'revenue-splitter' ); ?></th>
							<td>
								<?php
								wp_editor(
									$c['body'],
									'rs_body',
									array(
										'textarea_name' => 'rs_body',
										'textarea_rows' => 14,
										'media_buttons' => true,
									)
								);
								?>
								<p class="description"><?php esc_html_e( 'Μεταβλητές: {όνομα} (όνομα δικαιούχου), {portal} (διεύθυνση του Author Portal, π.χ. ως link κουμπιού), {αστέρια} (5 αστέρια αξιολόγησης του portal, σε δική του γραμμή). Εικόνες από τη Βιβλιοθήκη πολυμέσων.', 'revenue-splitter' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="rs-mo-att"><?php esc_html_e( 'Συνημμένο PDF', 'revenue-splitter' ); ?></label></th>
							<td><select id="rs-mo-att" name="rs_attachment">
								<option value="0"><?php esc_html_e( '— Χωρίς συνημμένο —', 'revenue-splitter' ); ?></option>
								<?php if ( $guide['id'] ) : ?>
									<option value="<?php echo esc_attr( (string) $guide['id'] ); ?>" <?php selected( (int) $c['attachment'], $guide['id'] ); ?>><?php esc_html_e( 'Ο οδηγός portal (παρακάτω)', 'revenue-splitter' ); ?></option>
								<?php endif; ?>
								<?php foreach ( $pdfs as $id => $label ) : ?>
									<?php
									if ( $id === $guide['id'] ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( (int) $c['attachment'], $id ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'PDF της Βιβλιοθήκης πολυμέσων, έως 5 MB.', 'revenue-splitter' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="rs-mo-reply"><?php esc_html_e( 'Απαντήσεις στο', 'revenue-splitter' ); ?></label></th>
							<td><input type="email" class="regular-text" id="rs-mo-reply" name="rs_reply_to" value="<?php echo esc_attr( $c['reply_to'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Προαιρετικό Reply-To. Ο αποστολέας είναι πάντα αυτός της αλληλογραφίας του site.', 'revenue-splitter' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Εμφάνιση', 'revenue-splitter' ); ?></th>
							<td>
								<label><input type="radio" name="rs_frame" value="none" <?php checked( $c['frame'], 'none' ); ?> /> <?php esc_html_e( 'Το κείμενο όπως είναι', 'revenue-splitter' ); ?></label><br />
								<label><input type="radio" name="rs_frame" value="rs" <?php checked( $c['frame'], 'rs' ); ?> /> <?php esc_html_e( 'Μέσα στο πλαίσιο των emails του Revenue Splitter', 'revenue-splitter' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="rs-mo-rate"><?php esc_html_e( 'Ρυθμός', 'revenue-splitter' ); ?></label></th>
							<td><input type="number" min="1" max="20" id="rs-mo-rate" name="rs_rate" value="<?php echo esc_attr( (string) $c['rate'] ); ?>" class="small-text" /> <?php esc_html_e( 'emails το λεπτό', 'revenue-splitter' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Εξαίρεση', 'revenue-splitter' ); ?></th>
							<td>
								<?php foreach ( $names as $n ) : ?>
									<?php
									if ( '' === RS_Emails::get_email( (string) $n ) ) {
										continue;
									}
									?>
									<label style="display:inline-block;min-width:220px;"><input type="checkbox" name="rs_exclude[]" value="<?php echo esc_attr( (string) $n ); ?>" <?php checked( in_array( $n, (array) $c['exclude'], true ) ); ?> /> <?php echo esc_html( (string) $n ); ?></label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Τσεκαρισμένοι δικαιούχοι δεν λαμβάνουν την αποστολή (π.χ. αυτός της δοκιμής).', 'revenue-splitter' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Αποθήκευση πρόχειρου', 'revenue-splitter' ) ); ?>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Δοκιμή χωρίς αποστολή', 'revenue-splitter' ); ?></h2>
			<?php if ( ! $pv['ready'] ) : ?>
				<p><em><?php echo esc_html( $pv['problem'] ); ?></em></p>
			<?php endif; ?>
			<p>
				<?php echo esc_html( sprintf( /* translators: 1: count, 2: minutes */ __( '%1$d παραλήπτες, περίπου %2$d λεπτά.', 'revenue-splitter' ), $pv['count'], $pv['minutes'] ) ); ?>
				<?php if ( $pv['attachment'] && isset( $pv['attachment']['bytes'] ) ) : ?>
					· <?php echo esc_html( $pv['attachment']['name'] . ', ' . $fmt( (int) $pv['attachment']['bytes'] ) ); ?>
				<?php elseif ( $pv['attachment'] ) : ?>
					· <strong><?php echo esc_html( (string) $pv['attachment']['error'] ); ?></strong>
				<?php endif; ?>
			</p>
			<?php if ( $pv['no_email'] ) : ?>
				<p><?php echo esc_html( __( 'Χωρίς email, δεν στέλνεται:', 'revenue-splitter' ) . ' ' . implode( ', ', $pv['no_email'] ) ); ?></p>
			<?php endif; ?>
			<?php if ( $pv['excluded'] ) : ?>
				<p><?php echo esc_html( __( 'Εξαιρέθηκαν:', 'revenue-splitter' ) . ' ' . implode( ', ', $pv['excluded'] ) ); ?></p>
			<?php endif; ?>
			<?php if ( $pv['duplicate'] ) : ?>
				<p><?php echo esc_html( __( 'Ίδιο email με άλλον δικαιούχο, ένα email για όλους:', 'revenue-splitter' ) . ' ' . implode( ', ', $pv['duplicate'] ) ); ?></p>
			<?php endif; ?>
			<details>
				<summary><?php esc_html_e( 'Λίστα παραληπτών', 'revenue-splitter' ); ?></summary>
				<ol>
					<?php foreach ( $pv['recipients'] as $x ) : ?>
						<li><?php echo esc_html( $x['name'] . ' · ' . $x['email'] ); ?></li>
					<?php endforeach; ?>
				</ol>
			</details>
			<?php if ( $pv['ready'] ) : ?>
				<p><strong><?php esc_html_e( 'Θέμα:', 'revenue-splitter' ); ?></strong> <?php echo esc_html( $pv['subject'] ); ?></p>
				<iframe title="<?php esc_attr_e( 'Προεπισκόπηση', 'revenue-splitter' ); ?>" sandbox="" style="width:100%;max-width:720px;height:520px;border:1px solid #ccd0d4;background:#fff;" srcdoc="<?php echo esc_attr( $pv['html'] ); ?>"></iframe>

				<h2><?php esc_html_e( 'Δοκιμαστική αποστολή', 'revenue-splitter' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'rs_mailout' ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
					<input type="hidden" name="rs_do" value="test" />
					<select name="rs_test_who">
						<option value=""><?php esc_html_e( 'Στο email διαχειριστή του site', 'revenue-splitter' ); ?></option>
						<?php foreach ( $names as $n ) : ?>
							<?php
							if ( '' === RS_Emails::get_email( (string) $n ) ) {
								continue;
							}
							?>
							<option value="<?php echo esc_attr( (string) $n ); ?>"><?php echo esc_html( (string) $n ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="button"><?php esc_html_e( 'Στείλε δοκιμή', 'revenue-splitter' ); ?></button>
					<p class="description"><?php esc_html_e( 'Με «[ΔΟΚΙΜΗ]» στο θέμα. Δεν μετράει στην αποστολή.', 'revenue-splitter' ); ?></p>
				</form>

				<?php if ( 'draft' === $c['state'] ) : ?>
					<h2><?php esc_html_e( 'Προγραμματισμός', 'revenue-splitter' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'rs_mailout' ); ?>
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
						<input type="hidden" name="rs_do" value="schedule" />
						<input type="hidden" name="rs_expect" value="<?php echo esc_attr( (string) $pv['count'] ); ?>" />
						<p>
							<label><?php esc_html_e( 'Ώρα έναρξης (ώρα του site)', 'revenue-splitter' ); ?>
							<input type="datetime-local" name="rs_when" /></label>
							<label style="margin-left:12px;"><input type="checkbox" name="rs_now" value="1" /> <?php esc_html_e( 'Τώρα', 'revenue-splitter' ); ?></label>
						</p>
						<p><label><input type="checkbox" name="rs_confirm" value="1" required /> <?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Έλεγξα τη λίστα των %d παραληπτών και τη δοκιμή. Η λίστα παγώνει τώρα.', 'revenue-splitter' ), $pv['count'] ) ); ?></label></p>
						<?php submit_button( __( 'Προγραμματισμός αποστολής', 'revenue-splitter' ), 'primary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			<?php endif; ?>

			<?php
			// 1.32.0: the ratings of the portal.
			if ( class_exists( 'RS_Feedback' ) ) {
				RS_Feedback::render_admin();
			}
			?>

			<h2 id="rs-guide"><?php esc_html_e( 'Οδηγός portal (PDF)', 'revenue-splitter' ); ?></h2>
			<p><?php esc_html_e( 'Ένα PDF για όλους. Οι δικαιούχοι το ζητούν με email από τη σελίδα σύνδεσης του portal και το βρίσκουν μέσα στο portal. Αλλάζεις το αρχείο εδώ όποτε θέλεις.', 'revenue-splitter' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'rs_mailout' ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<input type="hidden" name="rs_do" value="guide" />
				<select name="rs_guide">
					<option value="0"><?php esc_html_e( '— Κανένας οδηγός —', 'revenue-splitter' ); ?></option>
					<?php foreach ( $pdfs as $id => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $guide['id'], $id ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label style="margin-left:12px;"><input type="checkbox" name="rs_guide_public" value="1" <?php checked( $guide['public'] ); ?> /> <?php esc_html_e( 'Δημόσιος σύνδεσμος και στη σελίδα σύνδεσης', 'revenue-splitter' ); ?></label>
				<?php submit_button( __( 'Αποθήκευση οδηγού', 'revenue-splitter' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/* =====================================================================
	 * Abilities (WordPress 6.9+)
	 * =================================================================== */

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$none = array(
			'type'                 => 'object',
			'properties'           => array(),
			'additionalProperties' => false,
			'default'              => array(),
		);
		$defs = array(
			'mailout-preview' => array(
				'label'       => 'Revenue Splitter: preview the send to beneficiaries',
				'description' => 'The dry run of «RS Αποστολή» (1.30.0): state, whether the draft is ready (else problem), the subject and HTML of one recipient\'s e-mail (sample = a beneficiary\'s name, default the first), the PDF (name, bytes), rate and minutes, the count and the recipients (names, masked addresses), the excluded names, those without an address and those sharing an address with another. Nothing is sent.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array( 'sample' => array( 'type' => 'string' ) ),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'ab_preview' ),
			),
			'mailout-status'  => array(
				'label'       => 'Revenue Splitter: status of the send to beneficiaries',
				'description' => 'The current send: state (draft, scheduled, running, paused, done, cancelled), note (late = paused because WP-Cron ran more than 12 hours after the start), start time (site time), count, rate, counts per state (pending, sending, unknown = interrupted while sending and never sent again by itself, sent, failed, skipped, cancelled) and one row per recipient (name, masked address, state, tries, time, error). Changes nothing.',
				'input'       => $none,
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'ab_status' ),
			),
			'mailout-draft'   => array(
				'label'       => 'Revenue Splitter: write the send to beneficiaries',
				'description' => 'Saves the draft of «RS Αποστολή», only while nothing is scheduled or sending (after a finished or cancelled send it starts a new draft). Any of: subject (at most 200, {όνομα} = the beneficiary\'s name), body_html (kept through wp_kses_post; {όνομα}, {portal} = the Author Portal address, {αστέρια} = five star links to rate the portal (1.32.0, best on a line of its own; answers in feedback-list); images by their Media Library URL), attachment_id (a PDF of the Media Library, at most 5 MB; 0 = none; the portal guide\'s id is in mailout-preview of guide-get), reply_to (an address or ""), frame (none | rs), rate (e-mails per minute, 1–20, default 1), exclude (names that do not get it). Sends nothing. Then check mailout-preview.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'subject'       => array(
							'type'      => 'string',
							'maxLength' => 200,
						),
						'body_html'     => array(
							'type'      => 'string',
							'maxLength' => 200000,
						),
						'attachment_id' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'reply_to'      => array( 'type' => 'string' ),
						'frame'         => array(
							'type' => 'string',
							'enum' => array( 'none', 'rs' ),
						),
						'rate'          => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
						),
						'exclude'       => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'string' ),
							'maxItems' => 500,
						),
					),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'ab_draft' ),
			),
			'mailout-test'    => array(
				'label'       => 'Revenue Splitter: test e-mail of the send to beneficiaries',
				'description' => 'Sends one test e-mail of the draft, with «[ΔΟΚΙΜΗ]» in the subject, to one beneficiary\'s address on file (name) or, without name, to the site\'s admin address. Not part of the send. At most 10 an hour. Reports the masked address and whether WordPress accepted it.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array( 'name' => array( 'type' => 'string' ) ),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ab_test' ),
			),
			'mailout-schedule' => array(
				'label'       => 'Revenue Splitter: schedule the send to beneficiaries',
				'description' => 'Freezes the list of the dry run and schedules the send: at = "now" or "YYYY-MM-DD HH:MM" in the site\'s time zone (at most 60 days ahead); expect_count must equal mailout-preview\'s count. One e-mail per recipient, once; e-mails cannot be taken back. Stop with mailout-control (pause or cancel).',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'at'           => array( 'type' => 'string' ),
						'expect_count' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'at', 'expect_count' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, true, false ),
				'run'         => array( __CLASS__, 'ab_schedule' ),
			),
			'mailout-control' => array(
				'label'       => 'Revenue Splitter: pause, resume or cancel the send to beneficiaries',
				'description' => 'action = pause (stops before the next e-mail), resume (only a paused send) or cancel (a scheduled, running or paused send; who has not got it yet will not). Returns the state.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'action' => array(
							'type' => 'string',
							'enum' => array( 'pause', 'resume', 'cancel' ),
						),
					),
					'required'             => array( 'action' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'ab_control' ),
			),
			'guide-get'       => array(
				'label'       => 'Revenue Splitter: the portal guide',
				'description' => 'The Author Portal guide PDF (1.30.0): its Media Library id, file name, size and public URL, and whether the link is public on the portal sign-in page. Changes nothing.',
				'input'       => $none,
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'ab_guide_get' ),
			),
			'guide-set'       => array(
				'label'       => 'Revenue Splitter: set the portal guide',
				'description' => 'Sets the Author Portal guide: attachment_id = a PDF of the Media Library (at most 5 MB), 0 = no guide; public = also link it on the portal sign-in page (default true). Beneficiaries ask for it by e-mail on the sign-in page and find it in the portal.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'attachment_id' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'public'        => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
					'required'             => array( 'attachment_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'ab_guide_set' ),
			),
		);
		foreach ( $defs as $id => $d ) {
			wp_register_ability(
				'revenue-splitter/' . $id,
				array(
					'label'               => $d['label'],
					'description'         => $d['description'],
					'category'            => RS_Abilities::CAT,
					'input_schema'        => $d['input'],
					'execute_callback'    => $d['run'],
					'permission_callback' => array( 'RS_Abilities', 'allowed' ),
					'meta'                => array(
						'annotations'  => array(
							'readonly'    => $d['ann'][0],
							'destructive' => $d['ann'][1],
							'idempotent'  => $d['ann'][2],
						),
						'show_in_rest' => false,
					),
				)
			);
		}
	}

	public static function ab_preview( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		return self::preview( false, isset( $in['sample'] ) ? (string) $in['sample'] : '' );
	}

	public static function ab_status( $in = null ) {
		return self::status( false );
	}

	public static function ab_draft( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$map = array(
			'subject'       => 'subject',
			'body_html'     => 'body',
			'attachment_id' => 'attachment',
			'reply_to'      => 'reply_to',
			'frame'         => 'frame',
			'rate'          => 'rate',
			'exclude'       => 'exclude',
		);
		$arg = array();
		foreach ( $map as $from => $to ) {
			if ( array_key_exists( $from, $in ) ) {
				$arg[ $to ] = $in[ $from ];
			}
		}
		$r = self::save_draft( $arg );
		return is_wp_error( $r ) ? $r : self::preview( false );
	}

	public static function ab_test( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		return self::test( isset( $in['name'] ) ? (string) $in['name'] : '' );
	}

	public static function ab_schedule( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		$r  = self::schedule( (string) ( $in['at'] ?? '' ), (int) ( $in['expect_count'] ?? -1 ) );
		return is_wp_error( $r ) ? $r : self::status( false );
	}

	public static function ab_control( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		$r  = self::control( (string) ( $in['action'] ?? '' ) );
		return is_wp_error( $r ) ? $r : self::status( false );
	}

	public static function ab_guide_get( $in = null ) {
		return RS_Guide::info();
	}

	public static function ab_guide_set( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		$r  = RS_Guide::save( (int) ( $in['attachment_id'] ?? 0 ), ! isset( $in['public'] ) || (bool) $in['public'] );
		return is_wp_error( $r ) ? $r : RS_Guide::info();
	}
}
