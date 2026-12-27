<?php
/**
 * RS_Ledger — Έσοδα εκτός πωλήσεων + Πληρωμές (v1.3.0 → v1.3.6).
 *
 * Ενιαίο ledger ανά δικαιούχο, τρεις τύποι εγγραφών:
 *  - 'income'  : custom έσοδα/προσαρμογές εκτός πωλήσεων. Επιτρέπονται
 *                ΑΡΝΗΤΙΚΕΣ εγγραφές (διορθώσεις/κρατήσεις) — όχι μηδέν.
 *  - 'payment' : αποπληρωμή προς τον δικαιούχο — ΠΑΝΤΑ θετικό ποσό.
 *  - 'expense' : (1.17.0) «Κράτηση», ποσό που κρατάμε από όσα δικαιούται
 *                ο δικαιούχος — ΠΑΝΤΑ θετικό, αφαιρείται από το υπόλοιπο.
 *
 * Κανόνες:
 *  - Κάθε εγγραφή έχει ΥΠΟΧΡΕΩΤΙΚΗ αιτιολογία (note).
 *  - Ο δικαιούχος πρέπει να είναι γνωστός (collect_names).
 *  - Delete μόνο από admin (nonce + capability).
 *
 * v1.3.1 FIX (#12): Static per-request cache στο all() — το dashboard
 * ζητά 4× sums ανά δικαιούχο (περίοδο + lifetime × income/payment),
 * δηλαδή δεκάδες πλήρεις json_decode + usort του option ανά render.
 * Τώρα: το option διαβάζεται/decode-τάρει ΜΙΑ φορά ανά request,
 * Οι mutations (add/delete/wipe) κρατούν το cache συγχρονισμένο.
 *
 * v1.3.1 (#12-b): Νέο public wipe() — μαζικός καθαρισμός για το
 * state import (πρώην: loop delete() ανά εγγραφή = O(n²) πλήρεις
 * rewrites του option).
 *
 * v1.3.1 FIX (#11): Η αποτυχημένη διαγραφή στο admin δεν είναι πλέον
 * σιωπηλή — επιστρέφει ρητό error notice (η εγγραφή δεν βρέθηκε /
 * άκυρο ID).
 *
 * 1.17.0: third type 'expense' («Κράτηση», EN "Deduction"): money kept
 * from what the beneficiary is owed, e.g. their share in a production
 * they co-fund. Always a positive amount, subtracted from the balance,
 * never a channel, optionally linked to one product (product_id). The
 * balance is computed in ONE place, net() = income − expense − payment.
 * For callers written before 1.17.0 (e.g. an older Store Pulse) the
 * plain sum( 'income' ) still returns income − expense, so their
 * "share + income − payment" stays right; sum( ..., 'income', true )
 * returns the other income alone.
 *
 * v1.3.6 (#2): «Εξόφληση όλων (περιόδου)» — mark-all-as-paid με
 * επιλογή διαστήματος [Από, Έως] + υποχρεωτική αιτιολογία. Για κάθε
 * δικαιούχο υπολογίζει: μερίδια πωλήσεων περιόδου (RS_Reports::run,
 * clamp-άρει αυτόματα στο rs_sales_since — v1.3.6 #9) + έσοδα εκτός
 * πωλήσεων περιόδου − πληρωμές περιόδου. Θετικό υπόλοιπο → Πληρωμή
 * ακριβώς αυτού (ημερομηνία = Έως). Ό,τι αφορά ΕΚΤΟΣ διαστήματος
 * μένει ανέπαφο — το υπόλοιπο εκτός διαστήματος ΔΕΝ εξοφλείται.
 * Ιδιότητες: nonce + capability + PRG (ενιαίο με add/delete), οι
 * εγγραφές περνούν από το ίδιο validated RS_Ledger::add() (ούτε μία
 * bypass του κεντρικού validation).
 */

defined( 'ABSPATH' ) || exit;

final class RS_Ledger {

	const OPT_LEDGER = 'rs_ledger';
	const NONCE_ACT  = 'rs_ledger_admin';

	/** 1.17.0: the entry types. */
	const TYPES = array( 'income', 'payment', 'expense' );

	/** @var array[]|null v1.3.1 (#12): per-request cache του decoded ledger. */
	private static $all_cache = null;

	public static function init(): void {
		// v1.3.0 FIX (#5): routing του POST στο admin_init (πριν από output).
		add_action( 'admin_init', array( __CLASS__, 'route' ) );
	}

	/* ---------------------------------------------------------------------
	 * Διαβάσματα
	 * ------------------------------------------------------------------- */

	/**
	 * Όλες οι έγκυρες εγγραφές, νεότερες πρώτα.
	 *
	 * v1.3.1 (#12): Το option διαβάζεται + json_decoded + ταξινομείται
	 * ΜΙΑ φορά ανά request — οι επόμενες κλήσεις σερβίρονται από το
	 * static cache. Οι mutations (add/delete/wipe) το συγχρονίζουν.
	 *
	 * Σχέδιο εγγραφής:
	 *   {id:int, date:'Y-m-d', type:'income'|'payment'|'expense',
	 *    beneficiary:string, amount:float, note:string, channel:string,
	 *    product_id:int (1.17.0, expense only, 0 = none)}
	 *
	 * @return array[]
	 */
	public static function all(): array {

		if ( null !== self::$all_cache ) {
			return self::$all_cache;
		}

		$raw     = get_option( self::OPT_LEDGER, '' );
		$decoded = ( '' !== $raw && is_string( $raw ) ) ? json_decode( $raw, true ) : null;

		$out = array();
		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $e ) {
				if ( ! is_array( $e )
					|| ! isset( $e['id'], $e['date'], $e['type'], $e['beneficiary'], $e['amount'], $e['note'] ) ) {
					continue;
				}
				if ( ! in_array( $e['type'], self::TYPES, true ) ) {
					continue;
				}
				$out[] = array(
					'id'          => (int) $e['id'],
					'date'        => (string) $e['date'],
					'type'        => (string) $e['type'],
					'beneficiary' => (string) $e['beneficiary'],
					'amount'      => (float) $e['amount'],
					'note'        => (string) $e['note'],
					// v1.3.8 (#7): προαιρετικό κανάλι πώλησης ('' = χωρίς).
					// Read-time: περνά ως έχει (sanitized string) — παλιές
					// εγγραφές χωρίς κανάλι ≠ error, απλώς κενό. Η λίστα
					// καναλιών μπορεί να έχει αλλάξει μετά την εγγραφή.
					'channel'     => isset( $e['channel'] ) && is_string( $e['channel'] ) ? sanitize_text_field( $e['channel'] ) : '',
					// 1.17.0: product a deduction is for (0 = none).
					'product_id'  => isset( $e['product_id'] ) ? absint( $e['product_id'] ) : 0,
				);
			}
		}

		usort(
			$out,
			static function ( $a, $b ) {
				$cmp = strcmp( $b['date'], $a['date'] );
				return 0 !== $cmp ? $cmp : ( $b['id'] <=> $a['id'] );
			}
		);

		self::$all_cache = $out;

		return $out;
	}

	/** Εγγραφές ΕΝΟΣ δικαιούχου, προαιρετικά φιλτραρισμένες σε τύπο. */
	public static function for_beneficiary( string $who, ?string $type = null ): array {

		$out = array();
		foreach ( self::all() as $e ) {
			if ( $e['beneficiary'] !== $who ) {
				continue;
			}
			if ( null !== $type && $e['type'] !== $type ) {
				continue;
			}
			$out[] = $e;
		}
		return $out;
	}

	/**
	 * Άθροισμα εγγραφών δικαιούχου σε περίοδο [start, end] (inclusive),
	 * προαιρετικά ανά τύπο. Θετικές/αρνητικές τιμές αθροίζονται ως έχουν.
	 *
	 * 1.17.0: type 'income' without $strict returns income − expense, so
	 * callers that only know income and payment (an older Store Pulse)
	 * still get the right balance. Pass $strict = true for the other
	 * income alone. For a balance use net().
	 */
	public static function sum( string $who, string $start, string $end, ?string $type = null, bool $strict = false ): float {

		$total = 0.0;
		$fold  = ( 'income' === $type && ! $strict );

		foreach ( self::for_beneficiary( $who, $fold ? null : $type ) as $e ) {
			if ( $e['date'] < $start || $e['date'] > $end ) {
				continue;
			}
			if ( $fold ) {
				if ( 'income' === $e['type'] ) {
					$total += (float) $e['amount'];
				} elseif ( 'expense' === $e['type'] ) {
					$total -= (float) $e['amount'];
				}
				continue;
			}
			$total += (float) $e['amount'];
		}

		return round( $total, 2 );
	}

	/**
	 * 1.17.0: what the ledger adds to a beneficiary's balance in
	 * [start, end]: other income − deductions − payments. The one place
	 * the balance formula lives (balance = sales share + net()).
	 * 1.27.0: also minus the withholding of a rate override on the sales
	 * of [start, end] (RS_Rate_Override, 0 without a setting).
	 */
	public static function net( string $who, string $start, string $end ): float {

		$total = class_exists( 'RS_Rate_Override' ) ? -1 * RS_Rate_Override::withheld( $who, $start, $end ) : 0.0;

		foreach ( self::for_beneficiary( $who ) as $e ) {
			if ( $e['date'] < $start || $e['date'] > $end ) {
				continue;
			}
			$total += ( 'income' === $e['type'] ) ? (float) $e['amount'] : -1 * (float) $e['amount'];
		}

		return round( $total, 2 );
	}

	/**
	 * 1.27.0: all deductions in [start, end]: the ledger's «Κράτηση»
	 * entries plus the withholding of a rate override on that period's
	 * sales. For the places that show one «Κρατήσεις» figure.
	 */
	public static function deductions( string $who, string $start, string $end ): float {
		$w = class_exists( 'RS_Rate_Override' ) ? RS_Rate_Override::withheld( $who, $start, $end ) : 0.0;
		return round( self::sum( $who, $start, $end, 'expense' ) + $w, 2 );
	}

	/**
	 * 1.17.0: the label of an entry type, in the admin's language.
	 * Public so the Portal, emails and statements use the same words.
	 */
	public static function type_label( string $type ): string {
		switch ( $type ) {
			case 'payment':
				return __( 'Πληρωμή', 'revenue-splitter' );
			case 'expense':
				return __( 'Κράτηση', 'revenue-splitter' );
			default:
				return __( 'Έσοδο', 'revenue-splitter' );
		}
	}

	/**
	 * 1.17.0: the entry's note, with the linked product's title after it
	 * for a deduction ("note · Title"). Plain text, escape on output.
	 */
	public static function describe( array $e ): string {
		$note = (string) ( $e['note'] ?? '' );
		$pid  = (int) ( $e['product_id'] ?? 0 );
		if ( $pid > 0 ) {
			$title = get_the_title( $pid );
			if ( '' !== $title ) {
				$note .= ' · ' . wp_strip_all_tags( $title );
			}
		}
		return $note;
	}

	/**
	 * 1.17.0: the signed amount of an entry as it moves the balance
	 * (income as is, payments and deductions negative).
	 */
	public static function signed( array $e ): float {
		return ( 'income' === ( $e['type'] ?? '' ) ) ? (float) $e['amount'] : -1 * (float) $e['amount'];
	}

	/**
	 * 1.17.0: a beneficiary's payable balance today, all time
	 * (lifetime sales share + net()), as the Portal shows it.
	 */
	public static function payable( string $who ): float {
		$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$life  = class_exists( 'RS_Reports' ) ? (float) ( RS_Reports::lifetime_beneficiaries()[ $who ] ?? 0.0 ) : 0.0;
		return round( $life + self::net( $who, '2000-01-01', $today ), 2 );
	}
	
	
	/**
	 * v1.3.8 (#7 στάδιο 3): Άθροισμα income/payment ανά κανάλι σε
	 * περίοδο. Εγγραφές χωρίς κανάλι ('') γυρίζουν υπό το κλειδί ''
	 * — ο CALLER αποφασίζει πώς θα τις εμφανίσει (ΔΕΝ μπαίνουν αυτόματα
	 * στο «Κατάστημα/Online»: ένα bonus εκτός καναλιού δεν είναι πώληση
	 * καταστήματος).
	 *
	 * @return array[] channel => {income: float, payment: float}
	 */
	public static function channel_sums( string $start, string $end ): array {

		$out = array();

		foreach ( self::all() as $e ) {
			if ( $e['date'] < $start || $e['date'] > $end ) {
				continue;
			}

			$ch = (string) ( $e['channel'] ?? '' );

			if ( ! isset( $out[ $ch ] ) ) {
				$out[ $ch ] = array( 'income' => 0.0, 'payment' => 0.0 );
			}

			if ( isset( $out[ $ch ][ $e['type'] ] ) ) {
				$out[ $ch ][ $e['type'] ] += (float) $e['amount'];
			}
		}

		foreach ( $out as $ch => $sums ) {
			foreach ( $sums as $k => $v ) {
				$out[ $ch ][ $k ] = round( (float) $v, 2 );
			}
		}

		return $out;
	}

	/* -----------------------------------------------------------------
	 * Mutations
	 * ----------------------------------------------------------------- */

	/**
	 * Κοινό validation + κανονικοποίηση εγγραφής (audit: κοινό για
	 * add() και import_bulk() — μία πηγή αλήθειας για τους κανόνες).
	 *
	 * @param array $entry {type, date, beneficiary, amount, note, channel?, product_id?}
	 * @return array ['ok'=>true,'entry'=>normalized] ή ['ok'=>false,'error'=>string]
	 */
	private static function validate_entry( array $entry ): array {

		$type = isset( $entry['type'] ) ? sanitize_key( (string) $entry['type'] ) : '';
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return array( 'ok' => false, 'error' => __( 'Άκυρος τύπος εγγραφής.', 'revenue-splitter' ) );
		}

		$date = isset( $entry['date'] ) ? trim( (string) $entry['date'] ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date )
			|| ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) {
			return array( 'ok' => false, 'error' => __( 'Μη έγκυρη ημερομηνία.', 'revenue-splitter' ) );
		}

		$who = sanitize_text_field( (string) ( $entry['beneficiary'] ?? '' ) );
		if ( '' === $who ) {
			return array( 'ok' => false, 'error' => __( 'Επίλεξε δικαιούχο.', 'revenue-splitter' ) );
		}

		if ( class_exists( 'RS_Beneficiaries' ) && ! in_array( $who, RS_Beneficiaries::collect_names(), true ) ) {
			return array( 'ok' => false, 'error' => __( 'Άγνωστος δικαιούχος — αποθηκεύεις πρώτα τους δικαιούχους στις Ρυθμίσεις;', 'revenue-splitter' ) );
		}

		// 1.26.2: read the amount ourselves, whichever decimal mark was typed
		// (wc_format_decimal() drops the mark the store does not use, so
		// «100,50» became 10050 and «1.500» became 1.50).
		$parsed = self::parse_amount( $entry['amount'] ?? '' );
		if ( ! $parsed['ok'] ) {
			return array( 'ok' => false, 'error' => $parsed['error'] );
		}
		$amount_f = round( $parsed['amount'], 2 );

		if ( 'payment' === $type && $amount_f <= 0 ) {
			return array( 'ok' => false, 'error' => __( 'Η πληρωμή πρέπει να είναι θετικό ποσό (για ποσά που κρατάμε από τον δικαιούχο διάλεξε «Κράτηση»).', 'revenue-splitter' ) );
		}
		if ( 'expense' === $type && $amount_f <= 0 ) {
			return array( 'ok' => false, 'error' => __( 'Η κράτηση πρέπει να είναι θετικό ποσό (αφαιρείται από το υπόλοιπο).', 'revenue-splitter' ) );
		}
		if ( 'income' === $type && 0.0 === $amount_f ) {
			return array( 'ok' => false, 'error' => __( 'Το ποσό δεν μπορεί να είναι μηδέν.', 'revenue-splitter' ) );
		}

		$note = trim( sanitize_text_field( (string) ( $entry['note'] ?? '' ) ) );
		if ( '' === $note ) {
			return array( 'ok' => false, 'error' => __( 'Η αιτιολογία είναι υποχρεωτική.', 'revenue-splitter' ) );
		}

		// v1.3.8 (#7): Κανάλι (προαιρετικό, whitelist από Ρυθμίσεις —
		// server-side, ώστε και το state import να περνά από το ίδιο φίλτρο).
		// 1.17.0: a deduction is not a sale, so it never has a channel.
		$channel = ( 'expense' === $type ) ? '' : trim( sanitize_text_field( (string) ( $entry['channel'] ?? '' ) ) );

		if ( '' !== $channel && ! in_array( $channel, RS_Admin_UI::get_channels(), true ) ) {
			return array( 'ok' => false, 'error' => __( 'Μη έγκυρο κανάλι πώλησης (δεν είναι στη λίστα των Ρυθμίσεων).', 'revenue-splitter' ) );
		}

		// 1.17.0: optional product of a deduction (other types: always 0).
		$raw_pid    = $entry['product_id'] ?? 0;
		$product_id = ( 'expense' === $type && is_scalar( $raw_pid ) ) ? absint( $raw_pid ) : 0;
		if ( $product_id > 0 && 'product' !== get_post_type( $product_id ) ) {
			return array( 'ok' => false, 'error' => __( 'Το προϊόν της κράτησης δεν βρέθηκε.', 'revenue-splitter' ) );
		}

		return array(
			'ok'    => true,
			'entry' => array(
				'type'        => $type,
				'date'        => $date,
				'beneficiary' => $who,
				'amount'      => $amount_f,
				'note'        => $note,
				'channel'     => $channel,
				'product_id'  => $product_id,
			),
		);
	}

	/**
	 * 1.26.2: reads an amount typed with a dot or a comma as the decimal
	 * mark, whatever the store's own separators are.
	 *
	 * - Numbers (int/float, e.g. from abilities or JSON) are taken as they are.
	 * - Both marks present: the last one is the decimal mark and the other
	 *   one must group thousands in threes («1.234,50», «1,234.50»).
	 * - One mark, more than once: thousands («1.234.567»).
	 * - One mark, once: decimal («100.50», «100,5»), except exactly three
	 *   digits after it with a non-zero whole part («1.234», «1,500»): that
	 *   could be thousands or decimals, so it is refused with a message that
	 *   says how to write it. Ledger amounts are in cents, so a real amount
	 *   never needs three decimals.
	 * - Spaces, non-breaking spaces and «€» are ignored; a leading + or −.
	 *
	 * @param mixed $raw Typed or given amount.
	 * @return array ['ok'=>true,'amount'=>float] or ['ok'=>false,'error'=>string]
	 */
	public static function parse_amount( $raw ): array {
		$bad = array( 'ok' => false, 'error' => __( 'Μη έγκυρο ποσό.', 'revenue-splitter' ) );

		if ( is_int( $raw ) || is_float( $raw ) ) {
			$f = (float) $raw;
			return is_finite( $f ) ? array( 'ok' => true, 'amount' => $f ) : $bad;
		}
		if ( ! is_string( $raw ) ) {
			return $bad;
		}

		$s = preg_replace( '/[\s\x{00A0}\x{2007}\x{2009}\x{202F}€]+/u', '', $raw );
		if ( ! is_string( $s ) ) {
			return $bad;
		}
		$s = str_replace( "\u{2212}", '-', $s ); // minus sign.
		if ( ! preg_match( '/^([+-]?)([0-9.,]*[0-9])$/', $s, $m ) || ! preg_match( '/[0-9]/', $m[2] ) ) {
			return $bad;
		}
		$sign   = '-' === $m[1] ? '-' : '';
		$body   = $m[2];
		$dots   = substr_count( $body, '.' );
		$commas = substr_count( $body, ',' );

		$grouped = static function ( string $int, string $sep ): bool {
			return 1 === preg_match( '/^[0-9]{1,3}(?:' . preg_quote( $sep, '/' ) . '[0-9]{3})+$/', $int );
		};

		if ( $dots > 0 && $commas > 0 ) {
			$dec  = strrpos( $body, '.' ) > strrpos( $body, ',' ) ? '.' : ',';
			$thou = '.' === $dec ? ',' : '.';
			if ( 1 !== substr_count( $body, $dec ) ) {
				return $bad;
			}
			list( $int, $frac ) = explode( $dec, $body, 2 );
			if ( '' === $frac || ! $grouped( $int, $thou ) ) {
				return $bad;
			}
			$num = str_replace( $thou, '', $int ) . '.' . $frac;
		} elseif ( $dots + $commas > 1 ) {
			$mark = $dots > 0 ? '.' : ',';
			if ( ! $grouped( $body, $mark ) ) {
				return $bad;
			}
			$num = str_replace( $mark, '', $body );
		} elseif ( $dots + $commas === 1 ) {
			$mark               = $dots > 0 ? '.' : ',';
			list( $int, $frac ) = explode( $mark, $body, 2 );
			if ( 3 === strlen( $frac ) && '' !== ltrim( $int, '0' ) ) {
				return array(
					'ok'    => false,
					'error' => sprintf(
						/* translators: %s: the amount as typed */
						__( 'Το ποσό «%s» είναι αμφίσημο: χιλιάδες ή δεκαδικά; Γράψε τις χιλιάδες χωρίς τελεία ή κόμμα (π.χ. 1234 ή 1234,50) και τα δεκαδικά με ένα ή δύο ψηφία (π.χ. 1,23).', 'revenue-splitter' ),
						trim( $raw )
					),
				);
			}
			$num = ( '' === $int ? '0' : $int ) . '.' . $frac;
		} else {
			$num = $body;
		}

		$f = (float) ( $sign . $num );
		return is_finite( $f ) ? array( 'ok' => true, 'amount' => $f ) : $bad;
	}

	/**
	 * Καταχώριση νέας εγγραφής (validation → validate_entry()).
	 *
	 * @param array $entry {type, date, beneficiary, amount, note, channel?}
	 * @return true|string true σε επιτυχία, αλλιώς μήνυμα λάθους.
	 */
	public static function add( array $entry ) {

		$v = self::validate_entry( $entry );
		if ( ! $v['ok'] ) {
			return $v['error'];
		}
		$clean = $v['entry'];

		// v1.3.1 (#12): $all έρχεται από το per-request cache —
		// γράφεται πίσω (option + cache συγχρονισμένα).
		$all    = self::all();
		$new_id = 0;
		foreach ( $all as $e ) {
			$new_id = max( $new_id, (int) $e['id'] );
		}
		$new_id++;

		$all[] = array( 'id' => $new_id ) + $clean;

		update_option( self::OPT_LEDGER, wp_json_encode( $all ) );
		self::$all_cache = $all;

		// v1.7.0: κάθε mutation του ledger ειδοποιεί το οικοσύστημα
		// (cached reports, Store Pulse κ.λπ.).
		do_action( 'rs_invalidate_cache' );

		return true;
	}

	/** Διαγραφή εγγραφής με id. */
	public static function delete( int $id ): bool {

		$keep = array();
		$gone = false;

		foreach ( self::all() as $e ) {
			if ( (int) $e['id'] === $id ) {
				$gone = true;
				continue;
			}
			$keep[] = $e;
		}

		if ( ! $gone ) {
			return false;
		}

		update_option( self::OPT_LEDGER, wp_json_encode( array_values( $keep ) ) );
		self::$all_cache = array_values( $keep );

		do_action( 'rs_invalidate_cache' );

		return true;
	}

	/**
	 * Μαζικός καθαρισμός ΟΛΟΥ του ledger (v1.3.1, #12-b).
	 *
	 * Χρησιμοποιείται από το state import (RS_Admin_UI::import_state)
	 * αντί για loop delete() ανά εγγραφή. Ένα option write, μηδέν O(n²).
	 */
	public static function wipe(): void {
		delete_option( self::OPT_LEDGER );
		self::$all_cache = array();

		do_action( 'rs_invalidate_cache' );
	}

	/**
	 * Atomic bulk import (audit finding #1): ΟΛΕΣ οι εγγραφές
	 * validated ΠΡΙΝ από οποιοδήποτε write. Αν έστω μία αποτύχει
	 * → ΚΑΜΙΑ αλλαγή στο υπάρχον ledger (all-or-nothing) — δεν
	 * υπάρχει πια σενάριο «σβήστηκαν 12, μπήκαν 3».
	 *
	 * Οι νέες εγγραφές αριθμούνται 1..n (ίδια συμπεριφορά με το
	 * παλιό wipe+add loop). Κανάλια/δικαιούχοι ελέγχονται απέναντι
	 * στα ΤΡΕΧΟΝΤΑ site data (states όπως beneficiaries/channels
	 * έχουν ήδη import-αριστεί πριν το ledger στο import_state()).
	 *
	 * @return true|string[] true σε επιτυχία, αλλιώς λίστα μηνυμάτων λάθους.
	 */
	public static function import_bulk( array $entries ) {

		$clean  = array();
		$errors = array();

		foreach ( $entries as $i => $e ) {

			if ( ! is_array( $e ) ) {
				$errors[] = sprintf(
					/* translators: %d: θέση εγγραφής στο backup */
					__( 'Ledger: η εγγραφή στη θέση %d δεν είναι έγκυρη.', 'revenue-splitter' ),
					$i + 1
				);
				continue;
			}

			$v = self::validate_entry( $e );
			if ( ! $v['ok'] ) {
				$errors[] = sprintf(
					/* translators: 1: θέση στο backup, 2: αιτία */
					__( 'Ledger: η εγγραφή στη θέση %1$d απέτυχε — %2$s', 'revenue-splitter' ),
					$i + 1,
					$v['error']
				);
				continue;
			}

			$clean[] = $v['entry'];
		}

		if ( ! empty( $errors ) ) {
			return $errors; // Καμία μετάλλαξη — το υπάρχον ledger μένει άθικτο.
		}

		$out = array();
		$id  = 0;
		foreach ( $clean as $c ) {
			$id++;
			$c['id'] = $id;
			$out[]   = $c;
		}

		if ( empty( $out ) ) {
			self::wipe(); // Κενό backup = σκόπιμο σβήσιμο (ίδια παλιά συμπεριφορά).
		} else {
			update_option( self::OPT_LEDGER, wp_json_encode( $out ) );
			self::$all_cache = $out;

			do_action( 'rs_invalidate_cache' );
		}

		return true;
	}

	/**
	 * Append several entries at once (1.13.0, for the ledger-add ability).
	 *
	 * Every entry goes through validate_entry(), the same rules as the
	 * admin form. All-or-nothing: if one entry fails, nothing is written.
	 * An entry equal to an existing one (same type, date, beneficiary,
	 * amount and note) is refused unless $allow_duplicates, so a repeated
	 * run cannot count a balance twice. With $dry_run nothing is written
	 * and the result shows what would be added.
	 *
	 * @param array[] $entries          {type, date, beneficiary, amount, note, channel?}
	 * @param bool    $dry_run          Validate only.
	 * @param bool    $allow_duplicates Accept entries equal to existing ones.
	 * @return array {ok: bool, errors: string[], entries: array[]} the new
	 *               entries with their ids (ids are 0 on a dry run).
	 */
	public static function add_many( array $entries, bool $dry_run = false, bool $allow_duplicates = false ): array {

		$all    = self::all();
		$seen   = array();
		$clean  = array();
		$errors = array();

		$key = static function ( array $e ): string {
			return implode( '|', array( $e['type'], $e['date'], $e['beneficiary'], number_format( (float) $e['amount'], 2, '.', '' ), $e['note'] ) );
		};

		foreach ( $all as $e ) {
			$seen[ $key( $e ) ] = true;
		}

		foreach ( array_values( $entries ) as $i => $e ) {
			if ( ! is_array( $e ) ) {
				$errors[] = sprintf( 'Entry %d: not an object.', $i + 1 );
				continue;
			}
			$v = self::validate_entry( $e );
			if ( ! $v['ok'] ) {
				$errors[] = sprintf( 'Entry %d: %s', $i + 1, $v['error'] );
				continue;
			}
			$k = $key( $v['entry'] );
			if ( ! $allow_duplicates && isset( $seen[ $k ] ) ) {
				$errors[] = sprintf( 'Entry %d: the same entry already exists (pass allow_duplicates to add it again).', $i + 1 );
				continue;
			}
			$seen[ $k ] = true;
			$clean[]    = $v['entry'];
		}

		if ( ! empty( $errors ) || empty( $clean ) ) {
			if ( empty( $errors ) ) {
				$errors[] = 'No entries given.';
			}
			return array(
				'ok'      => false,
				'errors'  => $errors,
				'entries' => array(),
			);
		}

		$next = 0;
		foreach ( $all as $e ) {
			$next = max( $next, (int) $e['id'] );
		}

		$out = array();
		foreach ( $clean as $c ) {
			$out[] = array( 'id' => $dry_run ? 0 : ++$next ) + $c;
		}

		if ( ! $dry_run ) {
			$all = array_merge( $all, $out );
			update_option( self::OPT_LEDGER, wp_json_encode( $all ), false );
			self::$all_cache = null; // Re-read and re-sort on the next all().

			do_action( 'rs_invalidate_cache' );
		}

		return array(
			'ok'      => true,
			'errors'  => array(),
			'entries' => $out,
		);
	}

	/* -----------------------------------------------------------------
	 * Routing (v1.3.0 FIX #5 + v1.3.1 FIX #11) — POST στο admin_init + PRG
	 * ----------------------------------------------------------------- */

	/** Transient key των notices του τρέχοντος χρήστη. */
	private static function msg_key(): string {
		return 'rs_ledger_msg_' . get_current_user_id();
	}

	/**
	 * Χειρισμός POST του ledger στο admin_init — ΠΡΙΝ από κάθε admin output.
	 *
	 * Διαδοχή PRG: POST → επεξεργασία → notice σε transient (60") →
	 * redirect στη σελίδα Ρυθμίσεων (GET). Το refresh/back του browser
	 * επαναλάβει το GET, όχι το POST — καμία διπλή καταχώριση.
	 */
	public static function route(): void {

		// Μόνο στη σελίδα Ρυθμίσεων του plugin.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- το nonce ελέγχεται παρακάτω.
		if ( ! isset( $_GET['page'] ) || RS_Admin_UI::SLUG_SET !== $_GET['page'] ) {
			return;
		}

		// Δεν είναι δική μας φόρμα (settings/backup POST) — αθόρυβο pass-through.
		if ( ! isset( $_POST['rs_ledger_nonce'] ) ) {
			return;
		}

		// Δική μας φόρμα με άκυρο/ληγμένο nonce → ΟΧΙ σιωπηλή απώλεια του POST
		// (ενιαίο με το v1.3.2 FIX #4 pattern του RS_Admin_UI).
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rs_ledger_nonce'] ) ), self::NONCE_ACT ) ) {
			wp_die( esc_html__( 'Η φόρμα έληξε (nonce) — δοκίμασε ξανά.', 'revenue-splitter' ) );
		}

		if ( ! current_user_can( RS_Admin_UI::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'revenue-splitter' ) );
		}

		$notices = array();

		// ---- Delete (button name: rs_ledger_del_submit) ----
		if ( isset( $_POST['rs_ledger_del_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_del = wp_unslash( $_POST['rs_ledger_del_id'] ?? 0 );
			$gid     = is_scalar( $raw_del ) ? absint( $raw_del ) : 0;

			// v1.3.1 FIX (#11): καμία σιωπηλή αποτυχία — ρητά μηνύματα.
			if ( $gid <= 0 ) {
				$notices[] = array(
					'type' => 'error',
					'text' => __( 'Άκυρο ID εγγραφής.', 'revenue-splitter' ),
				);
			} elseif ( self::delete( $gid ) ) {
				$notices[] = array(
					'type' => 'success',
					'text' => __( 'Η εγγραφή διαγράφηκε.', 'revenue-splitter' ),
				);
			} else {
				$notices[] = array(
					'type' => 'error',
					'text' => __( 'Η εγγραφή δεν βρέθηκε — ίσως έχει ήδη διαγραφεί.', 'revenue-splitter' ),
				);
			}

			self::finish_route( $notices );
		}

		// ---- Add (button name: rs_ledger_add) ----
		if ( isset( $_POST['rs_ledger_add'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing

			$entry = array(
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				'type'        => isset( $_POST['rs_ledger_type'] ) ? sanitize_key( wp_unslash( $_POST['rs_ledger_type'] ) ) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				'date'        => isset( $_POST['rs_ledger_date'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ledger_date'] ) ) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				'beneficiary' => isset( $_POST['rs_ledger_ben'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ledger_ben'] ) ) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				'amount'      => isset( $_POST['rs_ledger_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ledger_amount'] ) ) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				'note'        => isset( $_POST['rs_ledger_note'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ledger_note'] ) ) : '',
				// v1.3.8 (#7): κανάλι από το dropdown της φόρμας (whitelist
				// ελέγχεται μέσα στο add()).
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				'channel'     => isset( $_POST['rs_ledger_channel'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ledger_channel'] ) ) : '',
				// 1.17.0: product of a deduction (ignored for other types).
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				'product_id'  => isset( $_POST['rs_ledger_product'] ) ? absint( wp_unslash( $_POST['rs_ledger_product'] ) ) : 0,
			);

			$res = self::add( $entry );

			if ( true === $res ) {
				// 1.26.2: say the amount as it was read, so a wrong reading
				// shows at once.
				$read      = self::parse_amount( $entry['amount'] );
				$notices[] = array(
					'type' => 'success',
					'text' => sprintf(
						/* translators: %s: amount as saved */
						__( 'Η εγγραφή καταχωρήθηκε: %s.', 'revenue-splitter' ),
						number_format_i18n( round( (float) ( $read['amount'] ?? 0 ), 2 ), 2 )
					),
				);
				// 1.17.0 (Christos: a deduction larger than the balance is
				// allowed): say so, the next sales cover the minus.
				if ( 'expense' === $entry['type'] ) {
					$left = self::payable( $entry['beneficiary'] );
					if ( $left < -0.005 ) {
						$notices[] = array(
							'type' => 'warning',
							'text' => sprintf(
								/* translators: 1: beneficiary, 2: balance */
								__( 'Το υπόλοιπο του/της %1$s είναι τώρα %2$s: θα καλυφθεί από τις επόμενες πωλήσεις.', 'revenue-splitter' ),
								$entry['beneficiary'],
								number_format_i18n( $left, 2 )
							),
						);
					}
				}
			} else {
				$notices[] = array(
					'type' => 'error',
					'text' => (string) $res,
				);
			}

			self::finish_route( $notices );
		}

		// ---- v1.3.6 (#2): Mark all as paid (button name: rs_ledger_payall_submit) ----
		if ( isset( $_POST['rs_ledger_payall_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing

			$notices = array_merge( $notices, self::handle_pay_all() );
			self::finish_route( $notices );
		}
	}

	/**
	 * v1.3.6 (#2): «Εξόφληση όλων» — επεξεργασία του pay-all POST.
	 *
	 * Για κάθε δικαιούχο υπολογίζει, ΜΕΣΑ στο διάστημα [start, end]:
	 *   μερίδια πωλήσεων (report περιόδου) + έσοδα εκτός πωλήσεων − κρατήσεις − πληρωμές
	 * και αν το υπόλοιπο είναι θετικό (εύρος > 0.005), καταχωρεί Πληρωμή
	 * ακριβώς αυτού, με ημερομηνία = $end και την αιτιολογία του χρήστη.
	 *
	 * Το ΣΥΝΟΛΟ υπόλοιπο του δικαιούχου εκτός διαστήματος ΔΕΝ αγγίζεται.
	 *
	 * @return array[] Notices.
	 */
	private static function handle_pay_all(): array {

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$start = isset( $_POST['rs_ledger_payall_from'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ledger_payall_from'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$end   = isset( $_POST['rs_ledger_payall_to'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ledger_payall_to'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$note  = isset( $_POST['rs_ledger_payall_note'] ) ? sanitize_text_field( wp_unslash( $_POST['rs_ledger_payall_note'] ) ) : '';

		$valid = static function ( string $d ): bool {
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) ) {
				return false;
			}
			return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		};

		if ( ! $valid( $start ) || ! $valid( $end ) || $start > $end ) {
			return array(
				array(
					'type' => 'error',
					'text' => __( 'Άκυρο διάστημα εξόφλησης (η ημερομηνία Από πρέπει να προηγείται της Έως).', 'revenue-splitter' ),
				),
			);
		}

		if ( '' === $note ) {
			return array(
				array(
					'type' => 'error',
					'text' => __( 'Η αιτιολογία είναι υποχρεωτική.', 'revenue-splitter' ),
				),
			);
		}

		// Μερίδια πωλήσεων περιόδου (clamp-άρει αυτόματα στο rs_sales_since).
		$report  = RS_Reports::run(
			array(
				'date_start' => $start,
				'date_end'   => $end,
			)
		);
		$sales_of = array();
		foreach ( $report['beneficiaries'] as $b ) {
			$sales_of[ (string) $b['name'] ] = (float) $b['amount'];
		}

		// Όλοι οι πιθανοί δικαιούχοι: αυτοί με πωλήσεις ή με κινήσεις ledger
		// στο διάστημα (έστω μόνο πληρωμές παλιά → υπόλοιπο 0, safe skip).
		$candidates = array();
		foreach ( RS_Beneficiaries::collect_names() as $name ) {
			$has_sales  = isset( $sales_of[ $name ] );
			$has_motion = ! empty(
				array_filter(
					self::for_beneficiary( $name ),
					static function ( $e ) use ( $start, $end ) {
						return $e['date'] >= $start && $e['date'] <= $end;
					}
				)
			);
			if ( $has_sales || $has_motion ) {
				$candidates[] = $name;
			}
		}

		$paid_count  = 0;
		$paid_total = 0.0;
		$errors     = array();

		foreach ( $candidates as $name ) {

			// 1.17.0: deductions of the period are subtracted too (net()).
			$due = round( ( $sales_of[ $name ] ?? 0.0 ) + self::net( $name, $start, $end ), 2 );

			if ( $due <= 0.005 ) {
				continue; // Τίποτα προς εξόφληση στο διάστημα.
			}

			$res = self::add(
				array(
					'type'        => 'payment',
					'date'        => $end, // Τοποθετούμε στο τέλος του διαστήματος.
					'beneficiary' => $name,
					'amount'      => (string) $due,
					'note'        => $note,
				)
			);

			if ( true === $res ) {
				$paid_count++;
				$paid_total += $due;
			} else {
				// Δεν θα έπρεπε να συμβεί (όλα τα inputs validated) — αλλά
				// καμία σιωπηλή απώλεια: ρητό error.
				$errors[] = sprintf(
					/* translators: %s: όνομα δικαιούχου */
					__( 'Δεν καταχωρήθηκε η πληρωμή για %s.', 'revenue-splitter' ),
					$name
				) . ' ' . (string) $res;
			}
		}

		if ( ! empty( $errors ) ) {
			$err_notices = array_map(
				static function ( $e ) {
					return array(
						'type' => 'error',
						'text' => $e,
					);
				},
				$errors
			);

			if ( $paid_count > 0 ) {
				$err_notices[] = array(
					'type' => 'success',
					'text' => sprintf(
						/* translators: 1: πλήθος πληρωμών, 2: συνολικό ποσό */
						__( 'Εξοφλήθηκαν %1$d δικαιούχοι — σύνολο %2$s.', 'revenue-splitter' ),
						$paid_count,
						number_format_i18n( $paid_total, 2 )
					),
				);
			}

			return $err_notices;
		}

		if ( 0 === $paid_count ) {
			return array(
				array(
					'type' => 'info',
					'text' => __( 'Καμία εξόφληση — κανείς δεν έχει υπόλοιπο στο διάστημα.', 'revenue-splitter' ),
				),
			);
		}

		return array(
			array(
				'type' => 'success',
				'text' => sprintf(
					/* translators: 1: πλήθος πληρωμών, 2: συνολικό ποσό */
					__( 'Εξοφλήθηκαν %1$d δικαιούχοι — σύνολο %2$s.', 'revenue-splitter' ),
					$paid_count,
					number_format_i18n( $paid_total, 2 )
				),
			),
		);
	}

	/** Αποθήκευση notices + redirect + exit (κλείνει το PRG κύκλωμα). */
	private static function finish_route( array $notices ): void {

		if ( ! empty( $notices ) ) {
			set_transient( self::msg_key(), $notices, 60 );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . RS_Admin_UI::SLUG_SET ) );
		exit;
	}

	/* -----------------------------------------------------------------
	 * Admin UI — notices reader + rendering (καλείται από RS_Admin_UI)
	 * ----------------------------------------------------------------- */

	/**
	 * Διαβάζει (και αδειάζει) τα pending notices του redirect.
	 *
	 * Καλείται από το render_settings() — το υπάρχον call στο
	 * RS_Admin_UI ΔΕΝ χρειάζεται καμία αλλαγή.
	 *
	 * @return array[] Notices για το render.
	 */
	public static function handle_admin_post(): array {

		$raw = get_transient( self::msg_key() );

		if ( is_array( $raw ) && ! empty( $raw ) ) {
			delete_transient( self::msg_key() );
			return $raw;
		}

		return array();
	}

	/**
	 * 1.17.0: products a deduction can be linked to, id => "Title (#id)",
	 * by title. Drafts and private ones too: a production may not be on
	 * sale yet.
	 *
	 * @return array<int,string>
	 */
	private static function product_choices(): array {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 1000,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$out[ (int) $id ] = wp_strip_all_tags( get_the_title( $id ) ) . ' (#' . (int) $id . ')';
		}
		return $out;
	}

	/** Πίνακας ledger + φόρμα καταχώρισης (καλείται από render_settings). */
	public static function render_admin(): void {

		$entries = self::all();
		$names   = RS_Beneficiaries::collect_names();

		if ( empty( $names ) ) {
			echo '<hr /><p class="rs-empty">' . esc_html__( 'Δεν υπάρχουν δικαιούχοι ακόμη — δεν μπορεί να διατηρηθεί ledger.', 'revenue-splitter' ) . '</p>';
			return;
		}
		?>
		<hr />
		<h2><?php esc_html_e( 'Έσοδα εκτός πωλήσεων, Κρατήσεις & Πληρωμές', 'revenue-splitter' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Προσαρμογές εκτός WooCommerce: bonus, υποτροφίες, διορθώσεις («Έσοδο», + ή −), ποσά που κρατάμε από όσα δικαιούται ο δικαιούχος, π.χ. για συμμετοχή σε παραγωγή («Κράτηση», πάντα θετική, αφαιρείται από το υπόλοιπο) και αποπληρωμές («Πληρωμή», πάντα θετικές). Κάθε εγγραφή χρειάζεται αιτιολογία.', 'revenue-splitter' ); ?>
		</p>

		<table class="widefat striped rs-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Ημερομηνία', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Τύπος', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
					<th class="num"><?php esc_html_e( 'Ποσό', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Αιτιολογία', 'revenue-splitter' ); ?></th>
					<th><?php esc_html_e( 'Κανάλι', 'revenue-splitter' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $entries ) ) : ?>
				<tr><td colspan="7" class="rs-empty"><?php esc_html_e( 'Καμία εγγραφή.', 'revenue-splitter' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $entries as $e ) : ?>
				<tr>
					<td><?php echo esc_html( RS_Lang::fmt_date( $e['date'] ) ); ?></td>
					<td><?php echo esc_html( self::type_label( $e['type'] ) ); ?></td>
					<td><strong><?php echo esc_html( $e['beneficiary'] ); ?></strong></td>
					<td class="num"><strong><?php echo esc_html( ( self::signed( $e ) < 0 ? '−' : '+' ) . number_format_i18n( abs( (float) $e['amount'] ), 2 ) ); ?></strong></td>
					<td><?php echo esc_html( self::describe( $e ) ); ?></td>
					<td><?php echo esc_html( '' !== ( $e['channel'] ?? '' ) ? $e['channel'] : '—' ); ?></td>
					<td>
						<form method="post" style="display:inline; margin:0;">
							<?php wp_nonce_field( self::NONCE_ACT, 'rs_ledger_nonce' ); ?>
							<input type="hidden" name="rs_ledger_del_id" value="<?php echo esc_attr( (string) $e['id'] ); ?>" />
							<button type="submit" name="rs_ledger_del_submit" value="1"
								class="button-link rs-remove-row"
								aria-label="<?php esc_attr_e( 'Διαγραφή εγγραφής', 'revenue-splitter' ); ?>">×</button>
						</form>
					</td>
				</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>

		<form method="post" class="rs-period-form rs-ledger-add" style="margin-top:14px;"
			data-warn="<?php esc_attr_e( 'Η κράτηση είναι μεγαλύτερη από το υπόλοιπο (%s). Το υπόλοιπο θα γίνει αρνητικό και θα καλυφθεί από τις επόμενες πωλήσεις. Συνέχεια;', 'revenue-splitter' ); ?>">
			<?php wp_nonce_field( self::NONCE_ACT, 'rs_ledger_nonce' ); ?>

			<select name="rs_ledger_type" id="rs-ledger-type">
				<option value="income"><?php esc_html_e( 'Έσοδο (+/−)', 'revenue-splitter' ); ?></option>
				<option value="expense"><?php esc_html_e( 'Κράτηση (−)', 'revenue-splitter' ); ?></option>
				<option value="payment"><?php esc_html_e( 'Πληρωμή', 'revenue-splitter' ); ?></option>
			</select>

			<?php // 1.17.0: data-balance = payable balance today, for the deduction warning (admin.js). ?>
			<select name="rs_ledger_ben" id="rs-ledger-ben">
				<?php foreach ( $names as $name ) : ?>
					<option value="<?php echo esc_attr( $name ); ?>" data-balance="<?php echo esc_attr( number_format( self::payable( $name ), 2, '.', '' ) ); ?>" data-pay="<?php echo esc_attr( class_exists( 'RS_Details' ) ? RS_Details::pay_summary( $name ) : '' ); ?>"><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php // 1.31.0: the beneficiary's payment method, masked (RS_Details), shown for «Πληρωμή». ?>
			<span id="rs-ledger-pay" class="description" style="display:none"></span>
			<script>
			(function () {
				var t = document.getElementById('rs-ledger-type'), b = document.getElementById('rs-ledger-ben'), o = document.getElementById('rs-ledger-pay');
				if (!t || !b || !o) { return; }
				var show = function () {
					var p = b.options[b.selectedIndex] ? b.options[b.selectedIndex].getAttribute('data-pay') : '';
					if (t.value === 'payment' && p) { o.textContent = p; o.style.display = ''; } else { o.style.display = 'none'; }
				};
				t.addEventListener('change', show); b.addEventListener('change', show); show();
			}());
			</script>

			<?php // 1.17.0: product a deduction is for (shown only for «Κράτηση», admin.js). ?>
			<select name="rs_ledger_product" id="rs-ledger-product" class="rs-ledger-product" hidden
				aria-label="<?php esc_attr_e( 'Προϊόν (προαιρετικό)', 'revenue-splitter' ); ?>">
				<option value="0"><?php esc_html_e( '— χωρίς προϊόν —', 'revenue-splitter' ); ?></option>
				<?php foreach ( self::product_choices() as $cpid => $ctitle ) : ?>
					<option value="<?php echo esc_attr( (string) $cpid ); ?>"><?php echo esc_html( $ctitle ); ?></option>
				<?php endforeach; ?>
			</select>

			<?php // v1.3.8 (#7): dropdown καναλιού — ίδια λίστα με checkout. ?>
			<?php $ch_list = RS_Admin_UI::get_channels(); ?>
			<?php if ( ! empty( $ch_list ) ) : ?>
				<select name="rs_ledger_channel">
					<option value=""><?php esc_html_e( '— χωρίς κανάλι —', 'revenue-splitter' ); ?></option>
					<?php foreach ( $ch_list as $ch ) : ?>
						<option value="<?php echo esc_attr( $ch ); ?>"><?php echo esc_html( $ch ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>

			<input type="date" name="rs_ledger_date"
				value="<?php echo esc_attr( ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' ) ); ?>" />

			<input type="text" name="rs_ledger_amount" id="rs-ledger-amount" class="rs-search" style="min-width:110px;"
				inputmode="decimal" autocomplete="off"
				placeholder="<?php esc_attr_e( 'Ποσό (π.χ. 150, 12,50 ή -40)', 'revenue-splitter' ); ?>" required />

			<input type="text" name="rs_ledger_note" class="rs-search" style="min-width:280px;"
				placeholder="<?php esc_attr_e( 'Αιτιολογία (υποχρεωτική)…', 'revenue-splitter' ); ?>" required />

			<button type="submit" name="rs_ledger_add" value="1" class="button button-primary">
				<?php esc_html_e( 'Καταχώριση', 'revenue-splitter' ); ?>
			</button>
		</form>

		<!-- v1.3.6 (#2): Mark all as paid με διάστημα. -->
		<form method="post" class="rs-period-form" style="margin-top:12px;">
			<?php wp_nonce_field( self::NONCE_ACT, 'rs_ledger_nonce' ); ?>

			<label for="rs-ledger-payall-from" class="rs-kpi-label">
				<?php esc_html_e( 'Εξόφληση όλων (περιόδου)', 'revenue-splitter' ); ?>
			</label>

			<?php
			$payall_default = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-01' );
			?>

			<span class="rs-payall-pair">
				<label class="screen-reader-text" for="rs-ledger-payall-from"><?php esc_html_e( 'Από', 'revenue-splitter' ); ?></label>
				<input type="date" id="rs-ledger-payall-from" name="rs_ledger_payall_from"
					value="<?php echo esc_attr( $payall_default ); ?>" required />

				<label class="screen-reader-text" for="rs-ledger-payall-to"><?php esc_html_e( 'Έως', 'revenue-splitter' ); ?></label>
				<input type="date" id="rs-ledger-payall-to" name="rs_ledger_payall_to"
					value="<?php echo esc_attr( ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' ) ); ?>" required />
			</span>

			<input type="text" name="rs_ledger_payall_note" class="rs-search" style="min-width:280px;"
				placeholder="<?php esc_attr_e( 'Αιτιολογία (υποχρεωτική)…', 'revenue-splitter' ); ?>" required />

			<button type="submit" name="rs_ledger_payall_submit" value="1" class="button">
				<?php esc_html_e( 'Εξόφληση όλων', 'revenue-splitter' ); ?>
			</button>
		</form>
		<?php
	}
}