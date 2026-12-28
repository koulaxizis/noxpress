<?php
/**
 * RS_Feedback — «Βαθμολόγησε το portal» (1.32.0).
 *
 * Beneficiaries rate the Author Portal: 1–5 stars overall, three optional
 * sub-ratings (labels set in «RS Αποστολή», by default Ταχύτητα,
 * Χρησιμότητα, Ευκολία) and an optional comment.
 *
 * Two ways in:
 *  - {αστέρια} in the «RS Αποστολή» e-mail: five star links with a
 *    personal token, made when that e-mail leaves. The token is kept only
 *    as an HMAC (like the login links of 1.28.0), lives 30 days, can be
 *    used again to change the answer and stops working when the
 *    beneficiary's e-mail changes or the name is no longer a beneficiary.
 *    It opens no portal session and shows no data: it only lets that
 *    beneficiary's answer be written.
 *  - «Βαθμολόγησε το portal» in the portal, for a signed-in beneficiary.
 *
 * A click on a star (GET) only opens the form with that star chosen;
 * nothing is stored before «Αποστολή» (POST with a nonce and a same-origin
 * check). Mail scanners and link previews open every link of an e-mail,
 * so a vote on the click alone would count them (Chris 2026-12-28).
 *
 * One answer per beneficiary, the last one counts. Answers that come from
 * a test e-mail («[ΔΟΚΙΜΗ]») are kept apart: listed, marked «Δοκιμή»,
 * outside every average, deleted with one button.
 *
 * Nothing is shown in public. The admin sees the summary, the answers with
 * names and dates and a CSV in «RS Αποστολή», and the read ability
 * revenue-splitter/feedback-list gives the same.
 */

defined( 'ABSPATH' ) || exit;

final class RS_Feedback {

	const OPT         = 'rs_feedback';
	const OPT_SET     = 'rs_feedback_settings';
	const PH          = '{αστέρια}';
	const QV          = 'rs_fb';
	const STAR        = 'rs_fs';
	const MSG         = 'rs_fb_msg';
	const TTL         = 30 * DAY_IN_SECONDS;
	const MAX_COMMENT = 1000;
	const MAX_LABEL   = 40;
	const RL_MAX      = 20;
	const RL_WIN      = HOUR_IN_SECONDS;
	const CSV_ACTION  = 'rs_feedback_csv';
	const SUBS        = array( 'speed', 'useful', 'ease' );

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'route' ), 11 );
		add_action( 'admin_post_' . self::CSV_ACTION, array( __CLASS__, 'csv' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/* =====================================================================
	 * Settings
	 * =================================================================== */

	/** @return array<string,string> The default sub-rating labels. */
	public static function default_labels(): array {
		return array(
			'speed'  => __( 'Ταχύτητα', 'revenue-splitter' ),
			'useful' => __( 'Χρησιμότητα', 'revenue-splitter' ),
			'ease'   => __( 'Ευκολία', 'revenue-splitter' ),
		);
	}

	/** @return array{notify:bool,labels:array<string,string>} */
	public static function settings(): array {
		$s      = get_option( self::OPT_SET, array() );
		$s      = is_array( $s ) ? $s : array();
		$def    = self::default_labels();
		$labels = array();
		foreach ( self::SUBS as $k ) {
			$v            = isset( $s['labels'][ $k ] ) ? trim( (string) $s['labels'][ $k ] ) : '';
			$labels[ $k ] = '' !== $v ? $v : $def[ $k ];
		}
		return array(
			'notify' => ! isset( $s['notify'] ) || (bool) $s['notify'],
			'labels' => $labels,
		);
	}

	public static function save_settings( bool $notify, array $labels ): array {
		$out = array();
		foreach ( self::SUBS as $k ) {
			$v         = isset( $labels[ $k ] ) ? sanitize_text_field( (string) $labels[ $k ] ) : '';
			$out[ $k ] = mb_substr( $v, 0, self::MAX_LABEL );
		}
		update_option(
			self::OPT_SET,
			array(
				'notify' => $notify,
				'labels' => $out,
			),
			false
		);
		return self::settings();
	}

	/* =====================================================================
	 * Tokens
	 * =================================================================== */

	/**
	 * A personal rating token for one e-mail. $test marks the answers it
	 * brings as test answers. '' when the beneficiary has no e-mail on file.
	 */
	public static function token( string $who, bool $test = false ): string {
		$email = class_exists( 'RS_Emails' ) ? RS_Emails::get_email( $who ) : '';
		if ( '' === $who || '' === $email ) {
			return '';
		}
		$tok = wp_generate_password( 40, false, false );
		set_transient(
			self::slot( $tok ),
			array(
				'who'   => $who,
				'email' => $email,
				'test'  => $test,
			),
			self::TTL
		);
		return $tok;
	}

	private static function slot( string $tok ): string {
		return 'rs_fb_' . substr( hash_hmac( 'sha256', 'fb|' . $tok, wp_salt( 'auth' ) ), 0, 40 );
	}

	/** The token of this request (GET link or the form's hidden field), or ''. */
	private static function request_token(): string {
		// phpcs:ignore WordPress.Security.NonceVerification -- the token itself is the proof; checked against the stored HMAC.
		$raw = isset( $_REQUEST[ self::QV ] ) ? (string) wp_unslash( $_REQUEST[ self::QV ] ) : '';
		return preg_match( '/^[A-Za-z0-9]{40}$/', $raw ) ? $raw : '';
	}

	/** @return array{who:string,email:string,test:bool}|null */
	public static function token_request( string $tok ): ?array {
		if ( '' === $tok ) {
			return null;
		}
		$r = get_transient( self::slot( $tok ) );
		if ( ! is_array( $r ) || empty( $r['who'] ) || ! isset( $r['email'] ) ) {
			return null;
		}
		$who = (string) $r['who'];
		if ( ! class_exists( 'RS_Beneficiaries' ) || ! in_array( $who, RS_Beneficiaries::collect_names(), true )
			|| ! hash_equals( RS_Emails::get_email( $who ), (string) $r['email'] ) ) {
			return null;
		}
		return array(
			'who'   => $who,
			'email' => (string) $r['email'],
			'test'  => ! empty( $r['test'] ),
		);
	}

	/* =====================================================================
	 * The stars of the e-mail
	 * =================================================================== */

	/**
	 * The five star links for the e-mail, as e-mail-safe HTML (a table,
	 * inline styles, text stars that show without images). With $tok '',
	 * links to «#» (the preview). '' when the site has no portal page.
	 */
	public static function stars_html( string $tok ): string {
		$page = class_exists( 'RS_Portal' ) ? RS_Portal::page_url( false ) : '';
		if ( '' === $page ) {
			return '';
		}
		$cells = '';
		for ( $n = 1; $n <= 5; $n++ ) {
			$href   = '' === $tok ? '#' : add_query_arg(
				array(
					self::QV   => $tok,
					self::STAR => $n,
				),
				$page
			);
			/* translators: %d: 1 to 5 */
			$label  = sprintf( __( '%d από 5', 'revenue-splitter' ), $n );
			$cells .= '<td style="padding:0 2px;"><a href="' . esc_url( $href ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '" style="display:inline-block;width:44px;height:44px;font-size:34px;line-height:44px;text-align:center;color:#f5b301;text-decoration:none;font-family:Arial,sans-serif;">&#9733;</a></td>';
		}
		$note = __( 'Πάτησε ένα αστέρι: 1 = καθόλου καλό, 5 = πολύ καλό.', 'revenue-splitter' );
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:10px 0 14px;border-collapse:collapse;"><tr>' . $cells . '</tr><tr><td colspan="5" style="padding:4px 2px 0;font-size:12px;line-height:1.4;color:#8a8799;">' . esc_html( $note ) . '</td></tr></table>';
	}

	/** Puts the stars into a body that went through wpautop. */
	public static function fill( string $html, string $stars ): string {
		if ( false === strpos( $html, self::PH ) ) {
			return $html;
		}
		$html = str_replace( '<p>' . self::PH . '</p>', $stars, $html );
		return str_replace( self::PH, $stars, $html );
	}

	/* =====================================================================
	 * Answers
	 * =================================================================== */

	/** @return array{answers:array<string,array>,tests:array<string,array>} */
	private static function data(): array {
		$d = get_option( self::OPT, array() );
		$d = is_array( $d ) ? $d : array();
		return array(
			'answers' => isset( $d['answers'] ) && is_array( $d['answers'] ) ? $d['answers'] : array(),
			'tests'   => isset( $d['tests'] ) && is_array( $d['tests'] ) ? $d['tests'] : array(),
		);
	}

	private static function put( array $d ): void {
		update_option( self::OPT, $d, false );
	}

	/** One beneficiary's answer (or test answer), or null. */
	public static function answer( string $who, bool $test = false ): ?array {
		$d   = self::data();
		$set = $test ? $d['tests'] : $d['answers'];
		return isset( $set[ $who ] ) && is_array( $set[ $who ] ) ? self::clean( $set[ $who ] ) : null;
	}

	private static function clean( array $r ): array {
		$out = array(
			's'       => max( 0, min( 5, (int) ( $r['s'] ?? 0 ) ) ),
			'comment' => (string) ( $r['comment'] ?? '' ),
			'source'  => 'portal' === ( $r['source'] ?? '' ) ? 'portal' : 'email',
			'at'      => (string) ( $r['at'] ?? '' ),
			'first'   => (string) ( $r['first'] ?? ( $r['at'] ?? '' ) ),
		);
		foreach ( self::SUBS as $k ) {
			$out[ $k ] = max( 0, min( 5, (int) ( $r[ $k ] ?? 0 ) ) );
		}
		return $out;
	}

	/**
	 * Stores one answer: overall 1–5 (required), sub-ratings 0–5 (0 = not
	 * given), the comment as plain text (at most MAX_COMMENT). The last
	 * answer of a beneficiary replaces the earlier one.
	 *
	 * @return array|WP_Error The stored answer, with 'comment_changed'.
	 */
	public static function save( string $who, array $in, string $source, bool $test = false ) {
		if ( '' === $who || ! class_exists( 'RS_Beneficiaries' ) || ! in_array( $who, RS_Beneficiaries::collect_names(), true ) ) {
			return new WP_Error( 'rs_fb_who', __( 'Άγνωστος δικαιούχος.', 'revenue-splitter' ) );
		}
		$s = isset( $in['s'] ) ? (int) $in['s'] : 0;
		if ( $s < 1 || $s > 5 ) {
			return new WP_Error( 'rs_fb_stars', __( 'Διάλεξε από 1 έως 5 αστέρια.', 'revenue-splitter' ) );
		}
		$comment = isset( $in['comment'] ) ? sanitize_textarea_field( (string) $in['comment'] ) : '';
		$comment = trim( mb_substr( $comment, 0, self::MAX_COMMENT ) );
		$key     = $test ? 'tests' : 'answers';
		$d       = self::data();
		$old     = isset( $d[ $key ][ $who ] ) && is_array( $d[ $key ][ $who ] ) ? self::clean( $d[ $key ][ $who ] ) : null;
		$now     = current_time( 'mysql' );
		$rec     = array(
			's'       => $s,
			'comment' => $comment,
			'source'  => 'portal' === $source ? 'portal' : 'email',
			'at'      => $now,
			'first'   => $old ? $old['first'] : $now,
		);
		foreach ( self::SUBS as $k ) {
			$v         = isset( $in[ $k ] ) ? (int) $in[ $k ] : 0;
			$rec[ $k ] = ( $v >= 1 && $v <= 5 ) ? $v : 0;
		}
		$d[ $key ][ $who ] = $rec;
		self::put( $d );
		$rec['comment_changed'] = '' !== $comment && ( null === $old || $old['comment'] !== $comment );
		return $rec;
	}

	/** Deletes every test answer; returns how many. */
	public static function clear_tests(): int {
		$d = self::data();
		$n = count( $d['tests'] );
		if ( $n ) {
			$d['tests'] = array();
			self::put( $d );
		}
		return $n;
	}

	/** Privacy eraser: deletes a beneficiary's answers; returns how many. */
	public static function erase_for( string $who ): int {
		$d = self::data();
		$n = 0;
		foreach ( array( 'answers', 'tests' ) as $k ) {
			if ( isset( $d[ $k ][ $who ] ) ) {
				unset( $d[ $k ][ $who ] );
				++$n;
			}
		}
		if ( $n ) {
			self::put( $d );
		}
		return $n;
	}

	/** Privacy exporter rows (label => value) of a beneficiary's answer. */
	public static function export_rows( string $who ): array {
		$a = self::answer( $who );
		if ( null === $a ) {
			return array();
		}
		$l    = self::settings()['labels'];
		$rows = array( __( 'Συνολικά (1–5)', 'revenue-splitter' ) => (string) $a['s'] );
		foreach ( self::SUBS as $k ) {
			if ( $a[ $k ] ) {
				$rows[ $l[ $k ] ] = (string) $a[ $k ];
			}
		}
		$rows[ __( 'Σχόλιο', 'revenue-splitter' ) ]     = $a['comment'];
		$rows[ __( 'Ημερομηνία', 'revenue-splitter' ) ] = $a['at'];
		return $rows;
	}

	/**
	 * The overall picture. Averages count only real answers; sub-rating
	 * averages count only answers that gave that sub-rating.
	 *
	 * @return array
	 */
	public static function summary( bool $with_tests = true ): array {
		$d     = self::data();
		$l     = self::settings()['labels'];
		$dist  = array_fill( 1, 5, 0 );
		$sum   = 0;
		$subs  = array();
		$list  = array();
		foreach ( self::SUBS as $k ) {
			$subs[ $k ] = array(
				'label'   => $l[ $k ],
				'sum'     => 0,
				'count'   => 0,
				'average' => null,
			);
		}
		foreach ( $d['answers'] as $who => $r ) {
			$r = self::clean( (array) $r );
			if ( $r['s'] < 1 ) {
				continue;
			}
			++$dist[ $r['s'] ];
			$sum += $r['s'];
			foreach ( self::SUBS as $k ) {
				if ( $r[ $k ] ) {
					$subs[ $k ]['sum'] += $r[ $k ];
					++$subs[ $k ]['count'];
				}
			}
			$list[] = array( 'name' => (string) $who, 'test' => false ) + $r;
		}
		if ( $with_tests ) {
			foreach ( $d['tests'] as $who => $r ) {
				$list[] = array( 'name' => (string) $who, 'test' => true ) + self::clean( (array) $r );
			}
		}
		foreach ( $subs as $k => $v ) {
			$subs[ $k ]['average'] = $v['count'] ? round( $v['sum'] / $v['count'], 2 ) : null;
			unset( $subs[ $k ]['sum'] );
		}
		usort(
			$list,
			static function ( $a, $b ) {
				return strcmp( (string) $b['at'], (string) $a['at'] );
			}
		);
		$count = array_sum( $dist );
		$names = class_exists( 'RS_Beneficiaries' ) ? RS_Beneficiaries::collect_names() : array();
		return array(
			'count'         => $count,
			'beneficiaries' => count( $names ),
			'average'       => $count ? round( $sum / $count, 2 ) : null,
			'distribution'  => $dist,
			'subs'          => $subs,
			'comments'      => count(
				array_filter(
					$list,
					static function ( $r ) {
						return '' !== $r['comment'] && empty( $r['test'] );
					}
				)
			),
			'tests'         => count( $d['tests'] ),
			'answers'       => $list,
		);
	}

	/* =====================================================================
	 * Front end
	 * =================================================================== */

	/** True when this request is a rating link (the portal then shows the form). */
	public static function wants_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		return isset( $_GET[ self::QV ] );
	}

	private static function rl_key(): string {
		return 'rs_rl_f_' . substr( hash( 'sha256', wp_salt( 'nonce' ) . '|' . RS_Portal::client_ip() ), 0, 40 );
	}

	private static function rl_hit(): bool {
		$k = self::rl_key();
		$n = (int) get_transient( $k );
		if ( $n >= self::RL_MAX ) {
			return false;
		}
		set_transient( $k, $n + 1, self::RL_WIN );
		return true;
	}

	public static function route(): void {
		// The token is in the address: no Referer with it to other sites.
		if ( self::wants_page() && ! headers_sent() ) {
			header( 'Referrer-Policy: same-origin' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked right below.
		if ( ! isset( $_POST['rs_fb_submit'] ) ) {
			return;
		}
		if ( ! isset( $_POST['rs_fb_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rs_fb_nonce'] ) ), 'rs_fb' )
			|| ! RS_Portal::same_origin_post() ) {
			return;
		}

		$tok = self::request_token();
		if ( '' !== $tok ) {
			$back = add_query_arg( self::QV, $tok, RS_Portal::page_url() );
		} else {
			$back = RS_Portal::portal_url();
		}

		if ( ! self::rl_hit() ) {
			wp_safe_redirect( add_query_arg( self::MSG, 'rl', $back ) . '#rs-feedback' );
			exit;
		}

		if ( '' !== $tok ) {
			$req = self::token_request( $tok );
			if ( null === $req ) {
				wp_safe_redirect( add_query_arg( self::MSG, 'x', $back ) . '#rs-feedback' );
				exit;
			}
			$who    = $req['who'];
			$test   = $req['test'];
			$source = 'email';
		} else {
			$who = RS_Portal::current();
			if ( null === $who ) {
				wp_safe_redirect( $back );
				exit;
			}
			$test   = false;
			$source = 'portal';
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$in = array(
			's'       => isset( $_POST['rs_fb_s'] ) ? absint( $_POST['rs_fb_s'] ) : 0,
			'comment' => isset( $_POST['rs_fb_comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rs_fb_comment'] ) ) : '',
		);
		foreach ( self::SUBS as $k ) {
			$in[ $k ] = isset( $_POST[ 'rs_fb_' . $k ] ) ? absint( $_POST[ 'rs_fb_' . $k ] ) : 0;
		}
		// phpcs:enable

		$r = self::save( $who, $in, $source, $test );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( add_query_arg( self::MSG, 'need', $back ) . '#rs-feedback' );
			exit;
		}
		if ( ! empty( $r['comment_changed'] ) ) {
			self::notify( $who, $r, $test );
		}
		wp_safe_redirect( add_query_arg( self::MSG, 'ok', $back ) . '#rs-feedback' );
		exit;
	}

	/** E-mail to the site's admin address about a new or changed comment. */
	private static function notify( string $who, array $r, bool $test ): void {
		$set = self::settings();
		if ( ! $set['notify'] ) {
			return;
		}
		$to = (string) get_option( 'admin_email', '' );
		if ( false === is_email( $to ) ) {
			return;
		}
		$subject = __( 'Νέο σχόλιο για το Author Portal', 'revenue-splitter' ) . ': ' . $who;
		if ( $test ) {
			$subject = __( '[ΔΟΚΙΜΗ]', 'revenue-splitter' ) . ' ' . $subject;
		}
		$inner  = '<h2 style="margin:0 0 14px;color:#f6f4ff;">' . esc_html__( 'Νέο σχόλιο για το Author Portal', 'revenue-splitter' ) . '</h2>';
		$inner .= '<p><strong>' . esc_html( $who ) . '</strong> · ' . esc_html( self::stars_text( (int) $r['s'] ) ) . '</p>';
		foreach ( self::SUBS as $k ) {
			if ( $r[ $k ] ) {
				$inner .= '<p style="margin:2px 0;">' . esc_html( $set['labels'][ $k ] . ': ' . self::stars_text( (int) $r[ $k ] ) ) . '</p>';
			}
		}
		$inner .= '<blockquote style="margin:14px 0;padding:10px 14px;border-left:3px solid #6d4aff;color:#eae8fa;">' . nl2br( esc_html( (string) $r['comment'] ) ) . '</blockquote>';
		$inner .= '<p><a style="color:#b3a3ff;" href="' . esc_url( admin_url( 'admin.php?page=' . RS_Mailout::SLUG . '#rs-feedback' ) ) . '">' . esc_html__( 'Όλες οι αξιολογήσεις', 'revenue-splitter' ) . '</a></p>';
		wp_mail( $to, $subject, RS_Emails::wrap( $inner ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/** «★★★☆☆ (3/5)». */
	public static function stars_text( int $n ): string {
		$n = max( 0, min( 5, $n ) );
		return str_repeat( '★', $n ) . str_repeat( '☆', 5 - $n ) . ' (' . $n . '/5)';
	}

	/** One star picker (radios, 5 → 1 in the markup so CSS can light the lower ones). */
	private static function picker( string $name, string $legend, int $value, bool $required ): void {
		?>
		<fieldset class="rs-fb-field">
			<legend><?php echo esc_html( $legend ); ?></legend>
			<span class="rs-fb-stars">
				<?php for ( $n = 5; $n >= 1; $n-- ) : ?>
					<?php $id = 'rs-fb-' . $name . '-' . $n; ?>
					<input type="radio" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( 'rs_fb_' . $name ); ?>" value="<?php echo esc_attr( (string) $n ); ?>" <?php checked( $value, $n ); ?> <?php echo ( $required && 5 === $n ) ? 'required' : ''; ?> />
					<?php /* translators: %d: 1 to 5 */ ?>
					<label for="<?php echo esc_attr( $id ); ?>" title="<?php echo esc_attr( sprintf( __( '%d από 5', 'revenue-splitter' ), $n ) ); ?>"><span aria-hidden="true">★</span><span class="rs-fb-sr"><?php echo esc_html( sprintf( __( '%d από 5', 'revenue-splitter' ), $n ) ); ?></span></label>
				<?php endfor; ?>
			</span>
		</fieldset>
		<?php
	}

	private static function css(): void {
		?>
<style>
.rs-portal .rs-fb { max-width: 560px; }
.rs-portal .rs-fb-title { color: #f6f4ff; margin: 0 0 0.6em; }
.rs-portal fieldset.rs-fb-field { border: 0; margin: 0 0 14px; padding: 0; background: none; min-width: 0; }
.rs-portal fieldset.rs-fb-field legend { float: none; display: block; font-weight: 600; margin: 0 0 4px; padding: 0; background: none; color: #eae8fa; font-size: 1em; }
.rs-portal .rs-fb-stars { display: inline-flex; flex-direction: row-reverse; gap: 2px; }
.rs-portal .rs-fb-stars input { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; }
.rs-portal .rs-fb-stars label { display: inline-block; width: 44px; height: 44px; font-size: 34px; line-height: 44px; text-align: center; color: #4a4f60; cursor: pointer; border-radius: 6px; }
.rs-portal .rs-fb-stars input:checked ~ label,
.rs-portal .rs-fb-stars label:hover,
.rs-portal .rs-fb-stars label:hover ~ label { color: #f5b301; }
.rs-portal .rs-fb-stars input:focus-visible + label { outline: 2px solid #8263ff; outline-offset: 1px; }
.rs-portal .rs-fb-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
.rs-portal .rs-fb textarea { width: 100%; min-height: 110px; padding: 8px; background: #181b23; color: #eae8fa; border: 1px solid #3a3f52; border-radius: 4px; font: inherit; }
.rs-portal .rs-fb-send { margin-top: 12px; padding: 10px 22px; border: 0; border-radius: 4px; background: #6d4aff; color: #fff; font-weight: 600; font-size: 1.05em; cursor: pointer; }
.rs-portal .rs-fb-send:hover { background: #8263ff; }
@media (prefers-reduced-motion: no-preference) { .rs-portal .rs-fb-stars label { transition: color .12s; } }
</style>
		<?php
	}

	/** The form; $tok '' = inside the portal session. */
	private static function render_form( string $tok, ?array $old, int $star ): void {
		$labels = self::settings()['labels'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag.
		$msg = isset( $_GET[ self::MSG ] ) ? sanitize_key( wp_unslash( $_GET[ self::MSG ] ) ) : '';
		$s   = $star >= 1 && $star <= 5 ? $star : ( $old ? (int) $old['s'] : 0 );
		?>
		<form method="post" class="rs-fb" action="<?php echo esc_url( '' !== $tok ? add_query_arg( self::QV, $tok, RS_Portal::page_url() ) : RS_Portal::portal_url() ); ?>">
			<?php wp_nonce_field( 'rs_fb', 'rs_fb_nonce' ); ?>
			<?php if ( '' !== $tok ) : ?>
				<input type="hidden" name="<?php echo esc_attr( self::QV ); ?>" value="<?php echo esc_attr( $tok ); ?>" />
			<?php endif; ?>
			<?php if ( 'ok' === $msg ) : ?>
				<p class="rs-pt-msg-ok" role="status"><?php esc_html_e( 'Ευχαριστούμε! Η αξιολόγησή σου καταχωρίστηκε. Μπορείς να την αλλάξεις όποτε θέλεις.', 'revenue-splitter' ); ?></p>
			<?php elseif ( 'need' === $msg ) : ?>
				<p class="rs-pt-error" role="alert"><?php esc_html_e( 'Διάλεξε από 1 έως 5 αστέρια στο «Συνολικά».', 'revenue-splitter' ); ?></p>
			<?php elseif ( 'rl' === $msg ) : ?>
				<p class="rs-pt-error" role="alert"><?php esc_html_e( 'Πολλές αποστολές σε λίγη ώρα. Δοκίμασε ξανά αργότερα.', 'revenue-splitter' ); ?></p>
			<?php endif; ?>
			<?php if ( null === $old && $s ) : ?>
				<p><?php esc_html_e( 'Πάτησε «Αποστολή» για να καταχωριστεί η βαθμολογία σου. Αν θέλεις, πες μας και λίγα περισσότερα.', 'revenue-splitter' ); ?></p>
			<?php endif; ?>
			<?php self::picker( 's', __( 'Συνολικά', 'revenue-splitter' ), $s, true ); ?>
			<?php foreach ( self::SUBS as $k ) : ?>
				<?php self::picker( $k, $labels[ $k ] . ' ' . __( '(προαιρετικό)', 'revenue-splitter' ), $old ? (int) $old[ $k ] : 0, false ); ?>
			<?php endforeach; ?>
			<p>
				<label for="rs-fb-comment"><strong><?php esc_html_e( 'Τι σου λείπει ή τι θα ήθελες διαφορετικά; (προαιρετικό)', 'revenue-splitter' ); ?></strong></label><br />
				<textarea id="rs-fb-comment" name="rs_fb_comment" maxlength="<?php echo esc_attr( (string) self::MAX_COMMENT ); ?>"><?php echo esc_textarea( $old ? (string) $old['comment'] : '' ); ?></textarea>
			</p>
			<p class="rs-pt-note"><?php esc_html_e( 'Η απάντησή σου φαίνεται μόνο στον εκδότη, με το όνομά σου. Μετράει η τελευταία που θα στείλεις.', 'revenue-splitter' ); ?></p>
			<button type="submit" name="rs_fb_submit" value="1" class="rs-fb-send"><?php esc_html_e( 'Αποστολή', 'revenue-splitter' ); ?></button>
		</form>
		<?php
	}

	/** The page a star link opens (inside the portal shortcode). */
	public static function render_page(): void {
		RS_Portal::print_css();
		self::css();
		$tok = self::request_token();
		$req = self::token_request( $tok );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$star = isset( $_GET[ self::STAR ] ) ? absint( $_GET[ self::STAR ] ) : 0;
		?>
		<div class="rs-portal" id="rs-feedback">
			<h2 class="rs-fb-title"><?php esc_html_e( 'Βαθμολόγησε το Author Portal', 'revenue-splitter' ); ?></h2>
			<?php if ( null === $req ) : ?>
				<p class="rs-pt-error"><?php esc_html_e( 'Το link της αξιολόγησης έληξε ή δεν ισχύει πια. Μπες στο portal και πάτησε «Βαθμολόγησε το portal».', 'revenue-splitter' ); ?></p>
				<p><a class="rs-pt-btn" href="<?php echo esc_url( RS_Portal::page_url() ); ?>"><?php esc_html_e( 'Σύνδεση στο portal', 'revenue-splitter' ); ?></a></p>
			<?php else : ?>
				<?php self::render_form( $tok, self::answer( $req['who'], $req['test'] ), $star ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/** «Βαθμολόγησε το portal» inside the portal. */
	public static function render_dashboard( string $who ): void {
		self::css();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag.
		$open = isset( $_GET[ self::MSG ] );
		?>
		<details class="rs-pt-forgot" id="rs-feedback" <?php echo $open ? 'open' : ''; ?>>
			<summary><?php esc_html_e( 'Βαθμολόγησε το portal', 'revenue-splitter' ); ?></summary>
			<?php self::render_form( '', self::answer( $who ), 0 ); ?>
		</details>
		<?php
	}

	/* =====================================================================
	 * Admin («RS Αποστολή» section, CSV)
	 * =================================================================== */

	public static function handle_admin( string $do ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- RS_Mailout::handle_post checked the nonce and capability.
		if ( 'feedback' === $do ) {
			$labels = array();
			foreach ( self::SUBS as $k ) {
				$labels[ $k ] = isset( $_POST[ 'rs_fb_label_' . $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'rs_fb_label_' . $k ] ) ) : '';
			}
			return self::save_settings( ! empty( $_POST['rs_fb_notify'] ), $labels );
		}
		// phpcs:enable
		if ( 'feedback_clear' === $do ) {
			return array( 'removed' => self::clear_tests() );
		}
		return null;
	}

	/** A CSV cell safe from spreadsheet formulas. */
	private static function cell( string $v ): string {
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$v = "'" . $v;
		}
		return $v;
	}

	public static function csv(): void {
		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'revenue-splitter' ) );
		}
		check_admin_referer( self::CSV_ACTION );
		$sum = self::summary( true );
		$l   = self::settings()['labels'];
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="portal-feedback-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, array( __( 'Δικαιούχος', 'revenue-splitter' ), __( 'Συνολικά', 'revenue-splitter' ), $l['speed'], $l['useful'], $l['ease'], __( 'Σχόλιο', 'revenue-splitter' ), __( 'Από', 'revenue-splitter' ), __( 'Ημερομηνία', 'revenue-splitter' ), __( 'Δοκιμή', 'revenue-splitter' ) ) );
		foreach ( $sum['answers'] as $r ) {
			fputcsv(
				$out,
				array(
					self::cell( (string) $r['name'] ),
					(string) $r['s'],
					$r['speed'] ? (string) $r['speed'] : '',
					$r['useful'] ? (string) $r['useful'] : '',
					$r['ease'] ? (string) $r['ease'] : '',
					self::cell( (string) $r['comment'] ),
					'portal' === $r['source'] ? 'portal' : 'email',
					(string) $r['at'],
					$r['test'] ? __( 'Ναι', 'revenue-splitter' ) : '',
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	private static function avg_text( $v ): string {
		return null === $v ? '—' : number_format_i18n( (float) $v, 2 );
	}

	public static function render_admin(): void {
		$sum = self::summary( true );
		$set = self::settings();
		$max = max( 1, max( $sum['distribution'] ) );
		?>
		<h2 id="rs-feedback"><?php esc_html_e( 'Αξιολογήσεις portal', 'revenue-splitter' ); ?></h2>
		<p><?php esc_html_e( 'Από τα αστέρια {αστέρια} του email και το «Βαθμολόγησε το portal» μέσα στο portal. Μία απάντηση ανά δικαιούχο, μετράει η τελευταία. Οι απαντήσεις από δοκιμαστικά emails μένουν έξω από τους μέσους όρους.', 'revenue-splitter' ); ?></p>
		<p>
			<strong><?php echo esc_html( sprintf( /* translators: 1: answers, 2: beneficiaries */ __( '%1$d απαντήσεις από %2$d δικαιούχους', 'revenue-splitter' ), $sum['count'], $sum['beneficiaries'] ) ); ?></strong>
			· <?php echo esc_html( sprintf( /* translators: %s: average */ __( 'Μέσος όρος: %s / 5', 'revenue-splitter' ), self::avg_text( $sum['average'] ) ) ); ?>
			<?php foreach ( $sum['subs'] as $sub ) : ?>
				· <?php echo esc_html( sprintf( '%1$s: %2$s (%3$d)', $sub['label'], self::avg_text( $sub['average'] ), $sub['count'] ) ); ?>
			<?php endforeach; ?>
		</p>
		<table class="widefat" style="max-width:420px;">
			<tbody>
			<?php for ( $n = 5; $n >= 1; $n-- ) : ?>
				<tr>
					<td style="width:90px;"><?php echo esc_html( str_repeat( '★', $n ) ); ?></td>
					<td><span style="display:inline-block;height:12px;background:#6d4aff;border-radius:2px;width:<?php echo esc_attr( (string) (int) round( 200 * $sum['distribution'][ $n ] / $max ) ); ?>px;"></span> <?php echo esc_html( (string) $sum['distribution'][ $n ] ); ?></td>
				</tr>
			<?php endfor; ?>
			</tbody>
		</table>
		<?php if ( $sum['answers'] ) : ?>
			<table class="widefat striped" style="margin-top:12px;">
				<thead><tr>
					<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Συνολικά', 'revenue-splitter' ); ?></th>
					<?php foreach ( self::SUBS as $k ) : ?>
						<th><?php echo esc_html( $set['labels'][ $k ] ); ?></th>
					<?php endforeach; ?>
					<th><?php esc_html_e( 'Σχόλιο', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Από', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Ημερομηνία', 'revenue-splitter' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $sum['answers'] as $r ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $r['name'] ); ?><?php if ( $r['test'] ) : ?> <em>(<?php esc_html_e( 'Δοκιμή', 'revenue-splitter' ); ?>)</em><?php endif; ?></td>
						<td><?php echo esc_html( str_repeat( '★', (int) $r['s'] ) ); ?></td>
						<?php foreach ( self::SUBS as $k ) : ?>
							<td><?php echo $r[ $k ] ? esc_html( (string) $r[ $k ] ) : '—'; ?></td>
						<?php endforeach; ?>
						<td style="white-space:pre-wrap;"><?php echo esc_html( (string) $r['comment'] ); ?></td>
						<td><?php echo esc_html( 'portal' === $r['source'] ? 'portal' : 'email' ); ?></td>
						<td><?php echo esc_html( (string) $r['at'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CSV_ACTION ), self::CSV_ACTION ) ); ?>"><?php esc_html_e( 'Εξαγωγή CSV', 'revenue-splitter' ); ?></a>
		</p>
		<?php if ( $sum['tests'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:8px 0;">
				<?php wp_nonce_field( 'rs_mailout' ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( RS_Mailout::ACTION ); ?>" />
				<input type="hidden" name="rs_do" value="feedback_clear" />
				<button type="submit" class="button"><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Σβήσε τις %d απαντήσεις δοκιμής', 'revenue-splitter' ), $sum['tests'] ) ); ?></button>
			</form>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'rs_mailout' ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( RS_Mailout::ACTION ); ?>" />
			<input type="hidden" name="rs_do" value="feedback" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Υπο-βαθμολογίες', 'revenue-splitter' ); ?></th>
					<td>
						<?php foreach ( self::SUBS as $k ) : ?>
							<input type="text" name="<?php echo esc_attr( 'rs_fb_label_' . $k ); ?>" value="<?php echo esc_attr( $set['labels'][ $k ] ); ?>" maxlength="<?php echo esc_attr( (string) self::MAX_LABEL ); ?>" class="regular-text" style="max-width:180px;" aria-label="<?php esc_attr_e( 'Ετικέτα', 'revenue-splitter' ); ?>" />
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Κενό = η προεπιλογή (Ταχύτητα, Χρησιμότητα, Ευκολία).', 'revenue-splitter' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Ειδοποίηση', 'revenue-splitter' ); ?></th>
					<td><label><input type="checkbox" name="rs_fb_notify" value="1" <?php checked( $set['notify'] ); ?> /> <?php esc_html_e( 'Email στον διαχειριστή του site για κάθε νέο ή αλλαγμένο σχόλιο', 'revenue-splitter' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button( __( 'Αποθήκευση', 'revenue-splitter' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/* =====================================================================
	 * Ability (WordPress 6.9+)
	 * =================================================================== */

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			'revenue-splitter/feedback-list',
			array(
				'label'               => 'Revenue Splitter: Author Portal ratings',
				'description'         => 'The ratings of the Author Portal (1.32.0): count of answers and of beneficiaries, average 1–5, distribution, the three sub-ratings (label, average, count; only answers that gave them), number of comments, number of test answers, and every answer (name, test, s = overall, speed, useful, ease (0 = not given), comment, source email|portal, at = last change in site time, first). Answers from test e-mails are listed with test = true and never counted in averages; tests = false leaves them out. Changes nothing.',
				'category'            => RS_Abilities::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'tests' => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'execute_callback'    => array( __CLASS__, 'ab_list' ),
				'permission_callback' => array( 'RS_Abilities', 'allowed' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => false,
				),
			)
		);
	}

	public static function ab_list( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		return self::summary( ! isset( $in['tests'] ) || (bool) $in['tests'] );
	}
}
