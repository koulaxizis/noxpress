<?php
/**
 * RS_Rate_Override — «Υπολογισμός με άλλο συντελεστή %» per beneficiary
 * (1.27.0).
 *
 * Some publishers pay a creator without an invoice or receipt from the
 * creator, and carry a tax cost of their own for it. With this setting a
 * beneficiary's share is still computed as before (net of the product's
 * VAT rate), and the difference to the same share computed with a higher
 * rate (e.g. 24 % instead of 6 %) is kept by the shop as its own line,
 * «Κράτηση εκδότριας (συντελεστής X%)», with a reason the creator sees.
 * The product's VAT, the orders and the other beneficiaries are never
 * touched. Off by default (no setting = no change anywhere).
 *
 * Per sale line from the start date on (order date, site time), only when
 * the setting's rate is higher than the product's VAT rate:
 *   withholding = share( gross / (1 + product VAT) ) − share( gross / (1 + rate) )
 * summed per product row and rounded to the cent there, like the splits.
 * payable = share − withholding. RS_Ledger::net() subtracts it, so every
 * balance (admin, portal, emails, statements, CLI, REST, abilities, Store
 * Pulse) stays right; the places that list deductions show it as its own
 * line.
 *
 * Wording: this is the publisher's own cost recovery, never «παρακράτηση
 * φόρου» or tax paid on the creator's behalf.
 *
 * Option rs_rate_overrides (JSON): name => {rate: float, from: Y-m-d,
 * reason: string}. Written only from the Settings page (manage_woocommerce,
 * settings nonce), the state import, or (1.27.1) the abilities
 * revenue-splitter/rate-overrides and rate-override-set through set_one(),
 * with the same checks as the Settings form.
 *
 * Design: notes/revenue-splitter/rate-override-design-2026-12-23.md
 * (approved by Chris 2026-12-23).
 */

defined( 'ABSPATH' ) || exit;

final class RS_Rate_Override {

	const OPT        = 'rs_rate_overrides';
	const REASON_MAX = 300;

	/** @var array|null Per-request cache of the option. */
	private static $cache = null;

	public static function init(): void {
		add_action( 'rs_invalidate_cache', array( __CLASS__, 'clear_cache' ) );
	}

	public static function clear_cache(): void {
		self::$cache = null;
	}

	const DEFAULT_REASON_EL = 'Κράτηση εκδότριας για τη φορολογική της επιβάρυνση, επειδή για την αμοιβή δεν εκδίδεται παραστατικό';

	/**
	 * The default reason, shown to the creator when none is written.
	 * $el: always in Greek (the monthly statements are Greek only).
	 */
	public static function default_reason( bool $el = false ): string {
		return $el ? self::DEFAULT_REASON_EL : __( 'Κράτηση εκδότριας για τη φορολογική της επιβάρυνση, επειδή για την αμοιβή δεν εκδίδεται παραστατικό', 'revenue-splitter' );
	}

	/**
	 * All valid settings.
	 *
	 * @return array<string,array{rate:float,from:string,reason:string}>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$raw = get_option( self::OPT, '' );
		$dec = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : array() );
		self::$cache = self::clean( is_array( $dec ) ? $dec : array() );
		return self::$cache;
	}

	/**
	 * Keeps only well-formed entries (also used for the state import).
	 *
	 * @param array $in name => {rate, from, reason}.
	 * @return array<string,array{rate:float,from:string,reason:string}>
	 */
	public static function clean( array $in ): array {
		$out = array();
		foreach ( $in as $name => $s ) {
			$name = sanitize_text_field( (string) $name );
			if ( '' === $name || ! is_array( $s ) ) {
				continue;
			}
			$rate = RS_Beneficiaries::parse_percent( $s['rate'] ?? null );
			$from = (string) ( $s['from'] ?? '' );
			if ( null === $rate || $rate <= 0 || $rate > 100 || ! self::is_date( $from ) ) {
				continue;
			}
			$reason = self::cut( sanitize_textarea_field( (string) ( $s['reason'] ?? '' ) ) );
			$out[ $name ] = array(
				'rate'   => round( $rate, 2 ),
				'from'   => $from,
				'reason' => $reason,
			);
		}
		ksort( $out );
		return $out;
	}

	/** A beneficiary's setting, or null when it has none. */
	public static function get( string $name ): ?array {
		$all = self::all();
		return $all[ $name ] ?? null;
	}

	public static function has_any(): bool {
		return ! empty( self::all() );
	}

	/** The reason shown to the creator (the default one when empty). */
	public static function reason( string $name, bool $el = false ): string {
		$s = self::get( $name );
		if ( null === $s ) {
			return '';
		}
		return '' !== $s['reason'] ? $s['reason'] : self::default_reason( $el );
	}

	/** «Κράτηση εκδότριας (συντελεστής 24%)», plain text; $el: always Greek. */
	public static function label( string $name, bool $el = false ): string {
		$s    = self::get( $name );
		$rate = null === $s ? '' : self::pct( (float) $s['rate'] );
		/* translators: %s: rate, e.g. 24% */
		$fmt = $el ? 'Κράτηση εκδότριας (συντελεστής %s)' : __( 'Κράτηση εκδότριας (συντελεστής %s)', 'revenue-splitter' );
		return sprintf( $fmt, $rate );
	}

	/** 24 → «24%», 6.5 → «6,5%». */
	public static function pct( float $rate ): string {
		$s = rtrim( rtrim( number_format( $rate, 2, ',', '' ), '0' ), ',' );
		return $s . '%';
	}

	/**
	 * Unrounded withholding of one sale line for one beneficiary.
	 *
	 * @param string $name      Beneficiary.
	 * @param float  $percent   The beneficiary's percent of the product.
	 * @param float  $net_gross Line gross after refunds, VAT included.
	 * @param float  $vat_rate  The product's VAT rate (RS_VAT).
	 * @param string $day       Order date, Y-m-d site time.
	 */
	public static function line( string $name, float $percent, float $net_gross, float $vat_rate, string $day ): float {
		$s = self::get( $name );
		if ( null === $s || $net_gross <= 0.0 || $day < $s['from'] ) {
			return 0.0;
		}
		$rate = (float) $s['rate'];
		if ( $rate <= $vat_rate + 0.0001 ) {
			return 0.0; // Never adds money.
		}
		$share_vat  = $net_gross / ( 1.0 + $vat_rate / 100.0 );
		$share_rate = $net_gross / ( 1.0 + $rate / 100.0 );
		return max( 0.0, ( $share_vat - $share_rate ) * ( $percent / 100.0 ) );
	}

	/**
	 * A beneficiary's withholding in [start, end] (sales of that period),
	 * from the same cached report as everything else. 0 without a setting.
	 */
	public static function withheld( string $name, string $start, string $end ): float {
		if ( null === self::get( $name ) || ! class_exists( 'RS_Reports' ) ) {
			return 0.0;
		}
		$r = RS_Reports::run(
			array(
				'date_start' => $start,
				'date_end'   => $end,
			)
		);
		foreach ( $r['beneficiaries'] as $b ) {
			if ( (string) $b['name'] === $name ) {
				return round( (float) ( $b['withholding'] ?? 0.0 ), 2 );
			}
		}
		return 0.0;
	}

	/* ---------------------------------------------------------------------
	 * Settings page
	 * ------------------------------------------------------------------- */

	/**
	 * The Settings section. $people: the beneficiary names of the page.
	 *
	 * @param string[] $people Names.
	 */
	public static function render_settings( array $people ): void {
		foreach ( array_keys( self::all() ) as $n ) {
			if ( ! in_array( $n, $people, true ) ) {
				$people[] = $n;
			}
		}
		?>
		<h2 class="rs-h2"><?php esc_html_e( 'Υπολογισμός με άλλο συντελεστή %', 'revenue-splitter' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Για δικαιούχο που πληρώνεται χωρίς παραστατικό: το μερίδιό του υπολογίζεται όπως πάντα, και η διαφορά από τον υπολογισμό με τον συντελεστή που γράφεις εδώ κρατιέται ως ξεχωριστή γραμμή «Κράτηση εκδότριας», με την αιτιολογία που βλέπει ο δημιουργός. Ισχύει για πωλήσεις από την ημερομηνία έναρξης και μόνο όταν ο συντελεστής είναι μεγαλύτερος από τον ΦΠΑ του προϊόντος. Ο ΦΠΑ των προϊόντων, οι παραγγελίες και οι άλλοι δικαιούχοι δεν αλλάζουν. Κενό = όπως πριν.', 'revenue-splitter' ); ?></p>
		<table class="rs-color-table rs-rate-table">
			<tbody>
				<?php if ( empty( $people ) ) : ?>
					<tr><td class="rs-empty"><?php esc_html_e( 'Κανείς δεν έχει μερίδιο στην περίοδο.', 'revenue-splitter' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $people as $p ) : ?>
						<?php
						$h = md5( (string) $p );
						$s = self::get( (string) $p );
						?>
					<tr>
						<td><strong><?php echo esc_html( (string) $p ); ?></strong></td>
						<td>
							<label><?php esc_html_e( 'Συντελεστής %', 'revenue-splitter' ); ?><br />
								<input type="text" inputmode="decimal" size="6" name="rs_ro_rate[<?php echo esc_attr( $h ); ?>]"
									value="<?php echo esc_attr( null === $s ? '' : str_replace( '.', ',', (string) $s['rate'] ) ); ?>" placeholder="24" />
							</label>
						</td>
						<td>
							<label><?php esc_html_e( 'Ισχύει από', 'revenue-splitter' ); ?><br />
								<input type="date" name="rs_ro_from[<?php echo esc_attr( $h ); ?>]" value="<?php echo esc_attr( null === $s ? '' : $s['from'] ); ?>" />
							</label>
						</td>
						<td>
							<label><?php esc_html_e( 'Αιτιολογία (τη βλέπει ο δημιουργός)', 'revenue-splitter' ); ?><br />
								<input type="text" class="regular-text" maxlength="<?php echo (int) self::REASON_MAX; ?>" name="rs_ro_reason[<?php echo esc_attr( $h ); ?>]"
									value="<?php echo esc_attr( null === $s ? '' : $s['reason'] ); ?>" placeholder="<?php echo esc_attr( self::default_reason() ); ?>" />
							</label>
						</td>
					</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php foreach ( $people as $p ) : ?>
			<input type="hidden" name="rs_ro_name[<?php echo esc_attr( md5( (string) $p ) ); ?>]" value="<?php echo esc_attr( (string) $p ); ?>" />
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Saves the section. The caller has checked the settings nonce and
	 * manage_woocommerce. Names come only from the hidden mirror; names not
	 * on the page keep their setting.
	 *
	 * @return array[] Notices.
	 */
	public static function save_from_post(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce and capability checked by RS_Admin_UI; values validated below.
		if ( ! isset( $_POST['rs_ro_name'] ) || ! is_array( $_POST['rs_ro_name'] ) ) {
			return array();
		}
		$names  = wp_unslash( $_POST['rs_ro_name'] );
		$rates  = isset( $_POST['rs_ro_rate'] ) && is_array( $_POST['rs_ro_rate'] ) ? wp_unslash( $_POST['rs_ro_rate'] ) : array();
		$froms  = isset( $_POST['rs_ro_from'] ) && is_array( $_POST['rs_ro_from'] ) ? wp_unslash( $_POST['rs_ro_from'] ) : array();
		$reason = isset( $_POST['rs_ro_reason'] ) && is_array( $_POST['rs_ro_reason'] ) ? wp_unslash( $_POST['rs_ro_reason'] ) : array();
		// phpcs:enable

		$all = self::all();
		$bad = array();

		foreach ( $names as $hash => $name ) {
			$name = sanitize_text_field( (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$r_raw = trim( (string) ( $rates[ $hash ] ?? '' ) );
			if ( '' === $r_raw ) {
				unset( $all[ $name ] );
				continue;
			}
			$rate = RS_Beneficiaries::parse_percent( $r_raw );
			$from = trim( sanitize_text_field( (string) ( $froms[ $hash ] ?? '' ) ) );
			if ( null === $rate || $rate <= 0 || $rate > 100 || ! self::is_date( $from ) ) {
				$bad[] = $name;
				continue; // The old setting stays.
			}
			$all[ $name ] = array(
				'rate'   => round( $rate, 2 ),
				'from'   => $from,
				'reason' => self::cut( sanitize_textarea_field( (string) ( $reason[ $hash ] ?? '' ) ) ),
			);
		}

		self::write( $all );

		if ( empty( $bad ) ) {
			return array();
		}
		return array(
			array(
				'type' => 'error',
				/* translators: %s: beneficiary names */
				'text' => sprintf( __( 'Υπολογισμός με άλλο συντελεστή: χρειάζεται συντελεστής 0–100 και ημερομηνία έναρξης (%s). Η προηγούμενη ρύθμιση έμεινε.', 'revenue-splitter' ), implode( ', ', $bad ) ),
			),
		);
	}

	/**
	 * 1.27.1: sets or removes one beneficiary's setting, with the same
	 * checks as the Settings form, for the rate-override-set ability.
	 * $rate null removes the setting. $from empty keeps the current start
	 * date, or is required for a new setting. $reason null keeps the current
	 * reason ('' = the default one).
	 *
	 * @return array{before:?array,after:?array,changed:bool}|WP_Error
	 */
	public static function set_one( string $name, ?float $rate, string $from = '', ?string $reason = null, bool $dry_run = false ) {
		$name = sanitize_text_field( $name );
		if ( '' === $name ) {
			return new WP_Error( 'rs_rate_override', 'A beneficiary name is needed.' );
		}
		$all    = self::all();
		$before = $all[ $name ] ?? null;
		if ( null === $rate ) {
			unset( $all[ $name ] );
		} else {
			if ( $rate <= 0 || $rate > 100 ) {
				return new WP_Error( 'rs_rate_override', 'The rate is a percent above 0 and at most 100.' );
			}
			$from = trim( $from );
			if ( '' === $from && null !== $before ) {
				$from = $before['from'];
			}
			if ( ! self::is_date( $from ) ) {
				return new WP_Error( 'rs_rate_override', 'from is the start date, YYYY-MM-DD (by the order date, site time).' );
			}
			if ( null === $reason ) {
				$reason = null !== $before ? $before['reason'] : '';
			}
			$all[ $name ] = array(
				'rate'   => round( $rate, 2 ),
				'from'   => $from,
				'reason' => self::cut( sanitize_textarea_field( $reason ) ),
			);
		}
		$after = self::clean( $all )[ $name ] ?? null;
		$out   = array(
			'before'  => $before,
			'after'   => $after,
			'changed' => $after !== $before,
		);
		if ( ! $dry_run && $out['changed'] ) {
			self::write( $all );
		}
		return $out;
	}

	/** Writes the option (clean entries only) and refreshes the reports. */
	public static function write( array $all ): void {
		$all = self::clean( $all );
		if ( empty( $all ) ) {
			delete_option( self::OPT );
		} else {
			update_option( self::OPT, wp_json_encode( $all, JSON_UNESCAPED_UNICODE ), false );
		}
		self::$cache = null;
		do_action( 'rs_invalidate_cache' );
	}

	private static function is_date( string $d ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	private static function cut( string $v ): string {
		$v = trim( $v );
		return mb_strlen( $v ) > self::REASON_MAX ? mb_substr( $v, 0, self::REASON_MAX ) : $v;
	}
}
