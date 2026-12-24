<?php
/**
 * SAL_Engine — runs the checks, keeps their state, sends the email.
 *
 * State (option sal_state, autoload off):
 *   run    time of the last run and who ran it (cron | admin | manual)
 *   checks id => { state, key, detail, since, sent, reminded }
 *   sends  times of alert emails tried in the last 24 hours (the cap)
 *   mail   { ok: last alert / test email accepted by wp_mail(),
 *            fail: last time ANY email of the site failed (wp_mail_failed),
 *            code: its error code (never its text, it can hold addresses) }
 *   draft  live off (test mode): the email that would have gone out
 *
 * No repeats (design proposal 4):
 *  - ok → alert, or an alert whose key changed: one email («new»).
 *  - The same alert stays silent. One reminder after remind_days days.
 *  - alert → ok after an email was sent: one email «back to normal».
 *  - Everything of one run goes in ONE email; at most max_day alert
 *    emails in 24 hours. An alert that could not be sent (cap, mail
 *    failure, test mode) is tried again on the next run.
 *  - «na» (cannot tell) never sends anything.
 *
 * When cron or mail stop, the site cannot say so by email. So the last
 * run and the mail results are in the ability site-alerts/status, which
 * an outside check (e.g. a Claude routine through Site Bridge) can read
 * (design proposal 6); and an administrator's visit runs the checks when
 * cron is late.
 */

defined( 'ABSPATH' ) || exit;

final class SAL_Engine {

	const STATE = 'sal_state';
	const LOCK  = 'sal_lock';

	/** The run counts as late after this long (cron is hourly). */
	const LATE = 2 * HOUR_IN_SECONDS;

	public static function state(): array {
		$s = get_option( self::STATE, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'run'    => isset( $s['run'] ) && is_array( $s['run'] ) ? array(
				't'  => (int) ( $s['run']['t'] ?? 0 ),
				'by' => in_array( $s['run']['by'] ?? '', array( 'cron', 'admin', 'manual' ), true ) ? (string) $s['run']['by'] : '',
			) : array(
				't'  => 0,
				'by' => '',
			),
			'checks' => isset( $s['checks'] ) && is_array( $s['checks'] ) ? $s['checks'] : array(),
			'sends'  => isset( $s['sends'] ) && is_array( $s['sends'] ) ? array_map( 'intval', $s['sends'] ) : array(),
			'mail'   => array(
				'ok'   => (int) ( $s['mail']['ok'] ?? 0 ),
				'fail' => (int) ( $s['mail']['fail'] ?? 0 ),
				'code' => (string) ( $s['mail']['code'] ?? '' ),
			),
			'draft'  => isset( $s['draft'] ) && is_array( $s['draft'] ) ? $s['draft'] : array(),
		);
	}

	private static function save( array $st ): void {
		update_option( self::STATE, $st, false );
	}

	/** Whether the last run is older than LATE (cron stopped or the plugin is new). */
	public static function late( ?array $st = null ): bool {
		$st = null === $st ? self::state() : $st;
		return $st['run']['t'] < time() - self::LATE;
	}

	/* =====================================================================
	 * Entry points
	 * =================================================================== */

	public static function cron(): void {
		try {
			self::run( 'cron' );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/** wp-admin visit of an administrator while the run is late (at most hourly). */
	public static function catch_up(): void {
		try {
			if ( wp_doing_ajax() || 'off' === SAL_Settings::get()['mode'] || ! current_user_can( Site_Alerts::CAP ) ) {
				return;
			}
			if ( ! self::late() || get_transient( 'sal_admin_try' ) ) {
				return;
			}
			set_transient( 'sal_admin_try', 1, HOUR_IN_SECONDS );
			self::run( 'admin' );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/** wp_mail_failed: any email of the site failed. Only time and code are kept. */
	public static function mail_failed( $error ): void {
		try {
			$st                 = self::state();
			$st['mail']['fail'] = time();
			$st['mail']['code'] = is_wp_error( $error ) ? substr( sanitize_key( (string) $error->get_error_code() ), 0, 40 ) : 'wp_mail_failed';
			self::save( $st );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/* =====================================================================
	 * The run
	 * =================================================================== */

	/**
	 * Runs every check, updates the state, sends what is due.
	 *
	 * @param string $by cron | admin | manual.
	 * @return array The new state.
	 */
	public static function run( string $by ): array {
		$s = SAL_Settings::get();
		if ( 'off' === $s['mode'] ) {
			return self::state();
		}
		if ( get_transient( self::LOCK ) ) {
			return self::state();
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );
		// Texts kept in the state and sent by email are in the site's language,
		// whoever runs the checks (cron has no user; an admin may read English).
		SAL_Lang::force( self::site_lang() );

		$now    = time();
		$st     = self::state();
		$prev   = $st['checks'];
		$next   = array();
		$events = array(
			'new'    => array(),
			'remind' => array(),
			'back'   => array(),
		);

		foreach ( SAL_Checks::all() as $id => $check ) {
			if ( ! SAL_Settings::check_on( $id ) ) {
				continue;
			}
			$r = SAL_Checks::run( $check );
			$p = isset( $prev[ $id ] ) && is_array( $prev[ $id ] ) ? $prev[ $id ] : array();
			$c = array(
				'label'    => (string) $check['label'],
				'state'    => $r['state'],
				'key'      => $r['key'],
				'detail'   => $r['detail'],
				'since'    => (int) ( $p['since'] ?? $now ),
				'sent'     => (int) ( $p['sent'] ?? 0 ),
				'reminded' => ! empty( $p['reminded'] ),
			);
			$was = (string) ( $p['state'] ?? 'na' );
			if ( $was !== $r['state'] ) {
				$c['since'] = $now;
			}

			if ( 'alert' === $r['state'] ) {
				if ( 'alert' !== $was || (string) ( $p['key'] ?? '' ) !== $r['key'] ) {
					$c['since']    = $now;
					$c['sent']     = 0;
					$c['reminded'] = false;
					$events['new'][] = $id;
				} elseif ( 0 === $c['sent'] ) {
					$events['new'][] = $id; // Not sent yet (cap, mail failure, test mode).
				} elseif ( ! $c['reminded'] && $now - $c['sent'] >= (int) $s['remind_days'] * DAY_IN_SECONDS ) {
					$events['remind'][] = $id;
				}
			} else {
				if ( 'alert' === $was && (int) ( $p['sent'] ?? 0 ) > 0 && 'ok' === $r['state'] ) {
					$events['back'][] = $id;
				}
				$c['sent']     = 0;
				$c['reminded'] = false;
			}
			$next[ $id ] = $c;
		}

		$st['checks'] = $next;
		$st['run']    = array(
			't'  => $now,
			'by' => $by,
		);
		$st['sends']  = array_values(
			array_filter(
				$st['sends'],
				static function ( $t ) use ( $now ) {
					return $t > $now - DAY_IN_SECONDS;
				}
			)
		);

		if ( $events['new'] || $events['remind'] || $events['back'] ) {
			$mail = self::compose( $next, $events );
			if ( 'live' !== $s['mode'] ) {
				$st['draft'] = array(
					't'       => $now,
					'subject' => $mail['subject'],
					'body'    => $mail['body'],
				);
			} elseif ( count( $st['sends'] ) < (int) $s['max_day'] ) {
				$st['sends'][] = $now;
				if ( self::send( $mail['subject'], $mail['body'] ) ) {
					$st['mail']['ok'] = $now;
					foreach ( $events['new'] as $id ) {
						$st['checks'][ $id ]['sent'] = $now;
					}
					foreach ( $events['remind'] as $id ) {
						$st['checks'][ $id ]['reminded'] = true;
					}
				} else {
					$st['mail']['fail'] = max( $st['mail']['fail'], $now );
				}
			}
		}

		// wp_mail_failed may have written the mail times meanwhile: keep the newest.
		$fresh              = self::state();
		$st['mail']['fail'] = max( $st['mail']['fail'], $fresh['mail']['fail'] );
		if ( $fresh['mail']['fail'] >= $st['mail']['fail'] && '' !== $fresh['mail']['code'] ) {
			$st['mail']['code'] = $fresh['mail']['code'];
		}

		self::save( $st );
		SAL_Lang::force( '' );
		delete_transient( self::LOCK );
		return $st;
	}

	/* =====================================================================
	 * Email
	 * =================================================================== */

	/** The language of the emails: the site's (Greek for el*, else English). */
	public static function site_lang(): string {
		return SAL_Lang::from_locale( (string) get_locale() );
	}

	/**
	 * Subject and plain-text body for the events of one run.
	 *
	 * @return array{subject: string, body: string}
	 */
	public static function compose( array $checks, array $events ): array {
		$was = SAL_Lang::forced();
		SAL_Lang::force( self::site_lang() );
		$site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();
		$names = array();

		$groups = array(
			'new'    => __( 'Νέοι συναγερμοί', 'site-alerts' ),
			'remind' => __( 'Υπενθύμιση: ακόμα ανοιχτοί', 'site-alerts' ),
			'back'   => __( 'Επανήλθαν', 'site-alerts' ),
		);
		foreach ( $groups as $g => $title ) {
			if ( empty( $events[ $g ] ) ) {
				continue;
			}
			$lines[] = $title . ':';
			foreach ( $events[ $g ] as $id ) {
				$c       = $checks[ $id ];
				$lines[] = '- ' . $c['label'] . ': ' . $c['detail'];
				if ( 'back' !== $g ) {
					$names[] = $c['label'];
				}
			}
			$lines[] = '';
		}

		if ( $names ) {
			/* translators: 1: site name, 2: check names */
			$subject = sprintf( __( '[%1$s] Συναγερμός: %2$s', 'site-alerts' ), $site, implode( ', ', array_unique( $names ) ) );
		} else {
			/* translators: %s: site name */
			$subject = sprintf( __( '[%s] Όλα επανήλθαν στο κανονικό', 'site-alerts' ), $site );
		}

		$lines[] = __( 'Κατάσταση και ρυθμίσεις:', 'site-alerts' ) . ' ' . admin_url( 'admin.php?page=sal-settings' );
		$lines[] = '';
		$lines[] = __( 'Το email το έστειλε το Site Alerts (Noxpress). Ένα email όταν κάτι αλλάζει, μία υπενθύμιση αν μείνει ανοιχτό, ένα όταν επανέλθει.', 'site-alerts' );
		SAL_Lang::force( $was );

		return array(
			'subject' => self::short_subject( $subject ),
			'body'    => implode( "\n", $lines ),
		);
	}

	private static function short_subject( string $s ): string {
		$s = str_replace( array( "\r", "\n" ), ' ', $s );
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, 180 ) : substr( $s, 0, 180 );
	}

	/** Sends to the recipients with wp_mail() (Bible §12: never another way). */
	public static function send( string $subject, string $body ): bool {
		$to = SAL_Settings::recipients();
		if ( ! $to ) {
			return false;
		}
		return (bool) wp_mail( $to, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ) );
	}

	/** The «test email» button: works in every mode, records the result. */
	public static function test_mail(): bool {
		SAL_Lang::force( self::site_lang() );
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Site Alerts: δοκιμαστικό email', 'site-alerts' ), $site );
		$body    = __( 'Αν το διαβάζεις, τα email συναγερμού του site φτάνουν σε σένα.', 'site-alerts' ) . "\n\n" . admin_url( 'admin.php?page=sal-settings' );
		SAL_Lang::force( '' );
		$ok = self::send( $subject, $body );
		$st = self::state();
		if ( $ok ) {
			$st['mail']['ok'] = time();
		} else {
			$st['mail']['fail'] = time();
		}
		self::save( $st );
		return $ok;
	}
}
