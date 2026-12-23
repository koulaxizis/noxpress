<?php
/**
 * RS_Quick_Answers — «Γρήγορες ερωτήσεις» in the Author Portal (1.24.0).
 *
 * Predefined questions with a one-line answer from the signed-in
 * beneficiary's own data, for creators who do not want to read the whole
 * dashboard (approved design 2026-12-13, notes/rs-portal-qa):
 *
 *  - Deterministic: every number comes from the same functions as the
 *    dashboard (RS_Reports, RS_Ledger, RS_Copies, RS_Consignment,
 *    RS_Contracts, RS_Production), so an answer never differs from the
 *    table it summarises. No AI, no data leaves the site.
 *  - No new endpoint: the answers are rendered with the page, for the
 *    beneficiary of the portal session only, as <details> rows that work
 *    without JavaScript. A search box and a title picker filter the rows
 *    in the browser; nothing is sent anywhere.
 *  - Counts from the sales start date (rs_sales_since), stated under the
 *    answers; money questions also have «this month».
 *  - The publisher hides questions and picks which sales channels are
 *    book fairs in RS Settings (option rs_quick_answers). A question whose
 *    source is missing (no Trade Accounts, no fair channel, no contracts,
 *    nothing in production) is not shown.
 */

defined( 'ABSPATH' ) || exit;

final class RS_Quick_Answers {

	/** Option (JSON): {off: [question ids], fair: [channel names]|null}. */
	const OPT = 'rs_quick_answers';

	/** Latest entries listed under a ledger answer. */
	const LIST_MAX = 5;

	/**
	 * The questions: id => [group, question]. Order = display order.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function questions(): array {
		return array(
			'm_owed'     => array( 'money', __( 'Πόσα μου οφείλονται αυτή τη στιγμή;', 'revenue-splitter' ) ),
			'm_title'    => array( 'money', __( 'Τι δικαιούμαι από κάθε τίτλο μου;', 'revenue-splitter' ) ),
			'm_month'    => array( 'money', __( 'Πόσα έβγαλα αυτόν τον μήνα;', 'revenue-splitter' ) ),
			'm_other'    => array( 'money', __( 'Πόσα έσοδα έχω εκτός τίτλων;', 'revenue-splitter' ) ),
			'm_paid'     => array( 'money', __( 'Πότε πληρώθηκα τελευταία;', 'revenue-splitter' ) ),
			'm_ded'      => array( 'money', __( 'Τι κρατήσεις έχουν γίνει;', 'revenue-splitter' ) ),
			's_total'    => array( 'sales', __( 'Πόσα αντίτυπα πουλήθηκαν;', 'revenue-splitter' ) ),
			's_stores'   => array( 'sales', __( 'Πόσα πουλήθηκαν σε βιβλιοπωλεία;', 'revenue-splitter' ) ),
			's_fairs'    => array( 'sales', __( 'Πόσα πουλήθηκαν σε εκθέσεις;', 'revenue-splitter' ) ),
			's_coupon'   => array( 'sales', __( 'Πόσα δόθηκαν με εκπτωτικό κουπόνι;', 'revenue-splitter' ) ),
			's_bundle'   => array( 'sales', __( 'Πόσα δόθηκαν μέσα σε πακέτο (bundle);', 'revenue-splitter' ) ),
			'c_stock'    => array( 'copies', __( 'Πόσο στοκ έχει μείνει;', 'revenue-splitter' ) ),
			'c_legal'    => array( 'copies', __( 'Πήγαν αντίτυπα στην Εθνική Βιβλιοθήκη (νόμιμη κατάθεση);', 'revenue-splitter' ) ),
			'c_author'   => array( 'copies', __( 'Πόσα αντίτυπα πήρα εγώ;', 'revenue-splitter' ) ),
			'c_promo'    => array( 'copies', __( 'Πόσα δόθηκαν δωρεάν για προώθηση ή στον Τύπο;', 'revenue-splitter' ) ),
			'b_stage'    => array( 'book', __( 'Σε ποιο στάδιο είναι το βιβλίο μου;', 'revenue-splitter' ) ),
			'b_contract' => array( 'book', __( 'Πότε λήγει το συμφωνητικό μου;', 'revenue-splitter' ) ),
		);
	}

	/** @return array<string,string> group id => heading. */
	public static function groups(): array {
		return array(
			'money'  => __( 'Χρήματα', 'revenue-splitter' ),
			'sales'  => __( 'Πωλήσεις', 'revenue-splitter' ),
			'copies' => __( 'Αντίτυπα και στοκ', 'revenue-splitter' ),
			'book'   => __( 'Το βιβλίο σου', 'revenue-splitter' ),
		);
	}

	/**
	 * Extra search words per question (no accents, lower case): Greek
	 * synonyms and the Greeklish a creator may type. The browser also
	 * matches the question text itself, in Greek and in Greeklish.
	 *
	 * @return array<string,string>
	 */
	private static function keywords(): array {
		return array(
			'm_owed'     => 'χρωστατε χρωστανε οφειλη υπολοιπο εισπραξη λεφτα χρηματα πληρωμη owed balance owe money',
			'm_title'    => 'δικαιουμαι μεριδιο ποσοστο τιτλος βιβλιο κερδη αμοιβη share royalties earnings title',
			'm_month'    => 'μηνας φετος τωρα κερδη month earnings',
			'm_other'    => 'εσοδα εκτος τιτλων εργασιες παρουσιαση εκδηλωση αλλα income other work',
			'm_paid'     => 'πληρωμη πληρωθηκα πληρωσατε εμβασμα κατατεθηκε paid payment',
			'm_ded'      => 'κρατηση κρατησεις αφαιρεση συμψηφισμος deduction',
			's_total'    => 'πουληθηκαν πωλησεις αντιτυπα ποσα sold sales copies',
			's_stores'   => 'βιβλιοπωλειο βιβλιοπωλεια παρακαταθηκη χονδρικη μαγαζι bookstore bookshop consignment wholesale',
			's_fairs'    => 'εκθεση εκθεσεις φεστιβαλ παζαρι fair fairs festival',
			's_coupon'   => 'κουπονι κουπονια εκπτωση κωδικος coupon discount code',
			's_bundle'   => 'πακετο πακετα bundle σετ συλλογη set',
			'c_stock'    => 'στοκ αποθεμα απομεινει αποθηκη διαθεσιμα stock inventory left',
			'c_legal'    => 'εθνικη βιβλιοθηκη νομιμη καταθεση φορεας national library legal deposit',
			'c_author'   => 'δικα μου αντιτυπα συγγραφεα δωρεαν αγορασα author copies mine',
			'c_promo'    => 'δωρεαν προωθηση τυπος κριτικη δημοσιογραφοι δωρο free promo press review gift',
			'b_stage'    => 'σταδιο παραγωγη επιμελεια σελιδοποιηση τυπωμα κυκλοφορια ποτε βγαινει stage production release',
			'b_contract' => 'συμφωνητικο συμβολαιο ληξη λιγει ανανεωση contract expiry renewal',
		);
	}

	/* =====================================================================
	 * Settings (option rs_quick_answers)
	 * =================================================================== */

	/** @return array{off:string[],fair:?array} */
	public static function settings(): array {
		$raw = get_option( self::OPT, '' );
		$d   = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		$d   = is_array( $d ) ? $d : array();
		$ids = array_keys( self::questions() );
		$off = array();
		foreach ( (array) ( $d['off'] ?? array() ) as $q ) {
			if ( is_string( $q ) && in_array( $q, $ids, true ) ) {
				$off[] = $q;
			}
		}
		$fair = null;
		if ( isset( $d['fair'] ) && is_array( $d['fair'] ) ) {
			$fair = array();
			foreach ( $d['fair'] as $c ) {
				if ( is_string( $c ) && '' !== trim( $c ) ) {
					$fair[] = trim( $c );
				}
			}
		}
		return array(
			'off'  => array_values( array_unique( $off ) ),
			'fair' => $fair,
		);
	}

	/**
	 * The sales channels that count as book fairs: the publisher's choice,
	 * or (never saved) every channel of the list whose name says fair.
	 *
	 * @return string[]
	 */
	public static function fair_channels(): array {
		$s = self::settings();
		if ( is_array( $s['fair'] ) ) {
			return array_values( array_intersect( $s['fair'], RS_Admin_UI::get_channels() ) );
		}
		$out = array();
		foreach ( RS_Admin_UI::get_channels() as $c ) {
			if ( preg_match( '/έκθεσ|εκθεσ|fair|expo/iu', $c ) ) {
				$out[] = $c;
			}
		}
		return $out;
	}

	/** Settings rows, printed inside the RS Settings form (RS_Admin_UI). */
	public static function render_settings(): void {
		$s        = self::settings();
		$channels = RS_Admin_UI::get_channels();
		$fair     = self::fair_channels();
		?>
		<h2 class="rs-h2"><?php esc_html_e( 'Γρήγορες ερωτήσεις (Author Portal)', 'revenue-splitter' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Έτοιμες ερωτήσεις με απάντηση μιας γραμμής από τα δεδομένα του δικαιούχου, πάνω στο portal. Οι απαντήσεις βγαίνουν μέσα στο site, χωρίς AI και χωρίς αποστολή δεδομένων. Μια ερώτηση χωρίς δεδομένα (π.χ. χωρίς Trade Accounts ή χωρίς κανάλι έκθεσης) δεν εμφανίζεται.', 'revenue-splitter' ); ?></p>
		<input type="hidden" name="rs_qa_form" value="1" />
		<p>
			<?php foreach ( self::questions() as $id => $q ) : ?>
				<label style="display:inline-block;min-width:330px;margin:2px 0;"><input type="checkbox" name="rs_qa_on[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( ! in_array( $id, $s['off'], true ) ); ?> /> <?php echo esc_html( $q[1] ); ?></label>
			<?php endforeach; ?>
		</p>
		<p><strong><?php esc_html_e( 'Κανάλια που μετράνε ως εκθέσεις', 'revenue-splitter' ); ?></strong></p>
		<?php if ( empty( $channels ) ) : ?>
			<p class="description"><?php esc_html_e( 'Πρόσθεσε πρώτα ένα κανάλι, π.χ. «Έκθεση βιβλίου», στα «Κανάλια πώλησης» και διάλεξέ το στις παραγγελίες της έκθεσης (πλαίσιο «Revenue Splitter: κανάλι πώλησης» στην παραγγελία).', 'revenue-splitter' ); ?></p>
		<?php else : ?>
			<p>
				<input type="hidden" name="rs_qa_fair_form" value="1" />
				<?php foreach ( $channels as $c ) : ?>
					<label style="margin-right:14px;"><input type="checkbox" name="rs_qa_fair[]" value="<?php echo esc_attr( $c ); ?>" <?php checked( in_array( $c, $fair, true ) ); ?> /> <?php echo esc_html( $c ); ?></label>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<?php
	}

	/** Saves the settings rows; called from RS_Admin_UI::save_settings() (nonce and capability checked there). */
	public static function save_settings(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
		if ( empty( $_POST['rs_qa_form'] ) ) {
			return;
		}
		$ids = array_keys( self::questions() );
		$on  = isset( $_POST['rs_qa_on'] ) && is_array( $_POST['rs_qa_on'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['rs_qa_on'] ) ) : array();
		$off = array_values( array_diff( $ids, $on ) );
		$old = self::settings();
		$fair = $old['fair'];
		if ( ! empty( $_POST['rs_qa_fair_form'] ) ) {
			$given = isset( $_POST['rs_qa_fair'] ) && is_array( $_POST['rs_qa_fair'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['rs_qa_fair'] ) ) : array();
			$fair  = array_values( array_intersect( array_map( 'trim', $given ), RS_Admin_UI::get_channels() ) );
		}
		// phpcs:enable
		$val = array( 'off' => $off );
		if ( is_array( $fair ) ) {
			$val['fair'] = $fair;
		}
		update_option( self::OPT, wp_json_encode( $val, JSON_UNESCAPED_UNICODE ), false );
	}

	/* =====================================================================
	 * Answers
	 * =================================================================== */

	/** The signed-in beneficiary's titles: products where they hold a share. */
	private static function titles( string $who, array $rep, array $cons, array $copies ): array {
		$cand = array_merge(
			class_exists( 'RS_Profile' ) ? RS_Profile::titles( $who ) : array(),
			array_keys( $rep ),
			array_map( 'intval', array_keys( $cons ) ),
			array_map( 'intval', array_keys( $copies ) )
		);
		$out = array();
		foreach ( array_unique( array_map( 'intval', $cand ) ) as $pid ) {
			if ( $pid > 0 && 'product' === get_post_type( $pid ) && null !== RS_Consignment::percent_of( $pid, $who ) ) {
				$out[ $pid ] = wp_strip_all_tags( (string) get_the_title( $pid ) );
			}
		}
		asort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return $out;
	}

	/** The beneficiary's amount in a report product row. */
	private static function share_in( array $p, string $who ): float {
		foreach ( (array) ( $p['splits'] ?? array() ) as $s ) {
			if ( (string) ( $s['name'] ?? '' ) === $who ) {
				return (float) $s['amount'];
			}
		}
		return 0.0;
	}

	/** «Title»: text. */
	private static function line( string $title, string $text ): string {
		/* translators: 1: title, 2: answer for that title */
		return sprintf( __( '«%1$s»: %2$s', 'revenue-splitter' ), $title, $text );
	}

	/** "N copies" with the right number. */
	private static function copies( int $n ): string {
		if ( 1 === $n ) {
			return __( '1 αντίτυπο', 'revenue-splitter' );
		}
		/* translators: %s: number of copies */
		return sprintf( __( '%s αντίτυπα', 'revenue-splitter' ), number_format_i18n( $n ) );
	}

	/**
	 * All answers of a beneficiary: {answers: id => {q, group, items:
	 * [{pid, text}], more: anchor id}, titles: pid => title}. Item pid: a
	 * title's line, 0 = a general line, -1 = a total (hidden while one
	 * title is picked). Questions without a source are left out.
	 *
	 * @return array
	 */
	public static function answers( string $who, float $remain, string $today ): array {
		$cur    = RS_Portal::currency_fmt();
		$life   = RS_Reports::run( array( 'date_start' => '2000-01-01', 'date_end' => $today ) );
		$month  = RS_Reports::run( array( 'date_start' => substr( $today, 0, 8 ) . '01', 'date_end' => $today ) );
		$rep    = array();
		$rep_m  = array();
		foreach ( (array) $life['products'] as $p ) {
			$rep[ (int) $p['product_id'] ] = $p;
		}
		foreach ( (array) $month['products'] as $p ) {
			$rep_m[ (int) $p['product_id'] ] = $p;
		}
		$has_tra = RS_Consignment::available();
		$cons    = $has_tra ? (array) tra_consignment_summary() : array();
		$cp      = RS_Copies::totals();
		$titles  = self::titles( $who, $rep, $cons, $cp );
		$off     = self::settings()['off'];
		$out     = array();
		$all     = __( 'Σύνολο', 'revenue-splitter' );

		$add = static function ( string $id, array $items, string $more = '' ) use ( &$out, $off ) {
			if ( in_array( $id, $off, true ) || empty( $items ) ) {
				return;
			}
			$q          = self::questions()[ $id ];
			$out[ $id ] = array(
				'q'     => $q[1],
				'group' => $q[0],
				'items' => $items,
				'more'  => $more,
			);
		};

		// ---------- Money ----------
		$sales_l = (float) ( RS_Reports::lifetime_beneficiaries()[ $who ] ?? 0.0 );
		$income  = RS_Ledger::sum( $who, '2000-01-01', $today, 'income', true );
		$wh_all  = RS_Rate_Override::withheld( $who, '2000-01-01', $today ); // 1.27.0.
		$expense = round( RS_Ledger::sum( $who, '2000-01-01', $today, 'expense' ) + $wh_all, 2 );
		$paid    = RS_Ledger::sum( $who, '2000-01-01', $today, 'payment' );
		$add(
			'm_owed',
			array(
				/* translators: %s: amount */
				array( 'pid' => 0, 'text' => sprintf( __( 'Το υπόλοιπο προς είσπραξη είναι %s.', 'revenue-splitter' ), $cur( $remain ) ) ),
				/* translators: 1: sales shares, 2: other income, 3: deductions, 4: payments received */
				array( 'pid' => 0, 'text' => sprintf( __( 'Μερίδια από πωλήσεις %1$s + έσοδα εκτός πωλήσεων %2$s − κρατήσεις %3$s − πληρωμές που έλαβες %4$s.', 'revenue-splitter' ), $cur( $sales_l ), $cur( $income ), $cur( $expense ), $cur( $paid ) ) ),
			),
			'rs-history'
		);

		$items = array();
		$sum   = 0.0;
		foreach ( $titles as $pid => $t ) {
			$pct = (float) RS_Consignment::percent_of( $pid, $who );
			if ( isset( $rep[ $pid ] ) ) {
				$amt  = self::share_in( $rep[ $pid ], $who );
				$sum += $amt;
				/* translators: 1: amount, 2: copies, 3: percent */
				$items[] = array( 'pid' => $pid, 'text' => self::line( $t, sprintf( __( '%1$s (%2$s, ποσοστό %3$s%%).', 'revenue-splitter' ), $cur( $amt ), self::copies( (int) $rep[ $pid ]['qty'] ), number_format_i18n( $pct, 2 ) ) ) );
			} else {
				/* translators: %s: percent */
				$items[] = array( 'pid' => $pid, 'text' => self::line( $t, sprintf( __( 'καμία πώληση ακόμη (ποσοστό %s%%).', 'revenue-splitter' ), number_format_i18n( $pct, 2 ) ) ) );
			}
		}
		if ( count( $items ) > 1 ) {
			/* translators: 1: "Σύνολο", 2: amount */
			$items[] = array( 'pid' => -1, 'text' => sprintf( __( '%1$s από πωλήσεις: %2$s.', 'revenue-splitter' ), $all, $cur( $sum ) ) );
		}
		$add( 'm_title', $items, 'rs-copies-path' );

		$items = array();
		$sum   = 0.0;
		foreach ( $titles as $pid => $t ) {
			if ( isset( $rep_m[ $pid ] ) ) {
				$amt     = self::share_in( $rep_m[ $pid ], $who );
				$sum    += $amt;
				/* translators: 1: amount, 2: copies */
				$items[] = array( 'pid' => $pid, 'text' => self::line( $t, sprintf( __( '%1$s (%2$s).', 'revenue-splitter' ), $cur( $amt ), self::copies( (int) $rep_m[ $pid ]['qty'] ) ) ) );
			}
		}
		/* translators: %s: amount */
		array_unshift( $items, array( 'pid' => 0, 'text' => sprintf( __( 'Αυτόν τον μήνα το μερίδιό σου από πωλήσεις είναι %s.', 'revenue-splitter' ), $cur( $sum ) ) ) );
		$add( 'm_month', $items );

		$ledger = RS_Ledger::for_beneficiary( $who );
		usort(
			$ledger,
			static function ( $a, $b ) {
				return strcmp( (string) $b['date'], (string) $a['date'] ) ?: (int) ( $b['id'] ?? 0 ) <=> (int) ( $a['id'] ?? 0 );
			}
		);
		$by_type = array( 'income' => array(), 'payment' => array(), 'expense' => array() );
		foreach ( $ledger as $e ) {
			if ( isset( $by_type[ (string) $e['type'] ] ) ) {
				$by_type[ (string) $e['type'] ][] = $e;
			}
		}
		$entry = static function ( array $e ) use ( $cur ): array {
			$note = trim( (string) ( $e['note'] ?? '' ) );
			return array(
				'pid'  => 0,
				'text' => RS_Contracts::dmy( (string) $e['date'] ) . ': ' . $cur( (float) $e['amount'] ) . ( '' !== $note ? ' (' . $note . ')' : '' ),
			);
		};

		if ( empty( $by_type['income'] ) ) {
			$items = array( array( 'pid' => 0, 'text' => __( 'Δεν έχει καταγραφεί κανένα έσοδο εκτός πωλήσεων.', 'revenue-splitter' ) ) );
		} else {
			/* translators: 1: amount, 2: number of entries */
			$items = array( array( 'pid' => 0, 'text' => sprintf( __( 'Συνολικά %1$s (εγγραφές: %2$s). Οι πιο πρόσφατες:', 'revenue-splitter' ), $cur( $income ), number_format_i18n( count( $by_type['income'] ) ) ) ) );
			foreach ( array_slice( $by_type['income'], 0, self::LIST_MAX ) as $e ) {
				$items[] = $entry( $e );
			}
		}
		$add( 'm_other', $items, 'rs-history' );

		if ( empty( $by_type['payment'] ) ) {
			$items = array( array( 'pid' => 0, 'text' => __( 'Δεν έχει καταγραφεί ακόμη πληρωμή προς εσένα.', 'revenue-splitter' ) ) );
		} else {
			$last  = $by_type['payment'][0];
			$items = array(
				/* translators: 1: date, 2: amount */
				array( 'pid' => 0, 'text' => sprintf( __( 'Η τελευταία πληρωμή ήταν στις %1$s, %2$s.', 'revenue-splitter' ), RS_Contracts::dmy( (string) $last['date'] ), $cur( (float) $last['amount'] ) ) ),
				/* translators: 1: amount, 2: number of payments */
				array( 'pid' => 0, 'text' => sprintf( __( 'Συνολικά έχεις λάβει %1$s (πληρωμές: %2$s).', 'revenue-splitter' ), $cur( $paid ), number_format_i18n( count( $by_type['payment'] ) ) ) ),
			);
		}
		$add( 'm_paid', $items, 'rs-history' );

		if ( empty( $by_type['expense'] ) && $wh_all < 0.005 ) {
			$items = array( array( 'pid' => 0, 'text' => __( 'Δεν έχει γίνει καμία κράτηση.', 'revenue-splitter' ) ) );
		} elseif ( empty( $by_type['expense'] ) ) {
			$items = array();
		} else {
			/* translators: 1: amount, 2: number of entries */
			$items = array( array( 'pid' => 0, 'text' => sprintf( __( 'Συνολικά %1$s (εγγραφές: %2$s). Οι πιο πρόσφατες:', 'revenue-splitter' ), $cur( $expense ), number_format_i18n( count( $by_type['expense'] ) ) ) ) );
			foreach ( array_slice( $by_type['expense'], 0, self::LIST_MAX ) as $e ) {
				$items[] = $entry( $e );
			}
		}
		// 1.27.0: the rate override's withholding, all time, with its reason.
		if ( $wh_all >= 0.005 ) {
			array_unshift( $items, array( 'pid' => 0, 'text' => RS_Rate_Override::label( $who ) . ': ' . $cur( $wh_all ) . ' (' . RS_Rate_Override::reason( $who ) . ')' ) );
		}
		$add( 'm_ded', $items, 'rs-history' );

		// ---------- Sales ----------
		// One line per title; with $skip_zero titles with nothing to count
		// are left out, and "none yet" stands alone when every title is 0.
		$per_title = static function ( callable $one, callable $total_text, bool $skip_zero = false ) use ( $titles ): array {
			$items = array();
			$sum   = 0;
			foreach ( $titles as $pid => $t ) {
				$r = $one( $pid );
				if ( null === $r ) {
					continue;
				}
				if ( $skip_zero ? 0 === (int) $r[0] : false ) {
					continue;
				}
				$sum    += (int) $r[0];
				$items[] = array( 'pid' => $pid, 'text' => self::line( $t, (string) $r[1] ) );
			}
			if ( $skip_zero ? empty( $items ) : false ) {
				return array( array( 'pid' => 0, 'text' => __( 'Κανένα αντίτυπο μέχρι σήμερα.', 'revenue-splitter' ) ) );
			}
			if ( count( $items ) > 1 ) {
				$items[] = array( 'pid' => -1, 'text' => (string) $total_text( $sum ) );
			}
			return $items;
		};
		$total_copies = static function ( int $n ) use ( $all ): string {
			return $all . ': ' . self::copies( $n ) . '.';
		};

		$add(
			's_total',
			$per_title(
				static function ( int $pid ) use ( $rep ) {
					$q = (int) ( $rep[ $pid ]['qty'] ?? 0 );
					return array( $q, self::copies( $q ) . '.' );
				},
				$total_copies
			),
			'rs-copies-path'
		);

		$whs_all = 0;
		foreach ( $titles as $pid => $t ) {
			$whs_all += (int) ( $rep[ $pid ]['qa']['wholesale'] ?? 0 );
		}
		$shelf_any = false; // «Σε παρακαταθήκη» is printed only with rows of this beneficiary.
		foreach ( $titles as $pid => $t ) {
			$shelf_any = $shelf_any || ! empty( $cons[ $pid ] );
		}
		if ( $has_tra || $whs_all > 0 ) {
			$add(
				's_stores',
				$per_title(
					static function ( int $pid ) use ( $rep, $cons, $has_tra ) {
						$sold  = 0;
						$shelf = 0;
						foreach ( (array) ( $cons[ $pid ] ?? array() ) as $r ) {
							$sold  += (int) ( $r['sold'] ?? 0 );
							$shelf += (int) ( $r['open'] ?? 0 );
						}
						if ( ! $has_tra ) {
							$sold = (int) ( $rep[ $pid ]['consign']['qty'] ?? 0 );
						}
						$whs = (int) ( $rep[ $pid ]['qa']['wholesale'] ?? 0 );
						/* translators: 1: copies sold from consignment, 2: copies sold wholesale */
						$txt = sprintf( __( '%1$s από παρακαταθήκη και %2$s χονδρικά.', 'revenue-splitter' ), self::copies( $sold ), self::copies( $whs ) );
						if ( $shelf > 0 ) {
							/* translators: %s: copies */
							$txt .= ' ' . sprintf( __( 'Τώρα σε παρακαταθήκη: %s.', 'revenue-splitter' ), self::copies( $shelf ) );
						}
						return array( $sold + $whs, $txt );
					},
					$total_copies,
					true
				),
				$shelf_any ? 'rs-consign' : 'rs-copies-path'
			);
		}

		$fairs = self::fair_channels();
		if ( ! empty( $fairs ) ) {
			$items = $per_title(
				static function ( int $pid ) use ( $rep, $fairs ) {
					$n = 0;
					foreach ( $fairs as $c ) {
						$n += (int) ( $rep[ $pid ]['qa']['channels'][ $c ] ?? 0 );
					}
					return array( $n, self::copies( $n ) . '.' );
				},
				$total_copies,
					true
			);
			$add( 's_fairs', $items );
		}

		$add(
			's_coupon',
			$per_title(
				static function ( int $pid ) use ( $rep ) {
					$c  = (int) ( $rep[ $pid ]['qa']['coupon'] ?? 0 );
					$c0 = (int) ( $rep[ $pid ]['qa']['coupon_free'] ?? 0 );
					/* translators: 1: copies with a coupon discount, 2: free copies with a coupon */
					return array( $c + $c0, sprintf( __( '%1$s με έκπτωση κουπονιού, %2$s δωρεάν με κουπόνι.', 'revenue-splitter' ), self::copies( $c ), self::copies( $c0 ) ) );
				},
				$total_copies,
					true
			),
			'rs-copies-path'
		);

		$bnd_all = 0;
		foreach ( $titles as $pid => $t ) {
			$bnd_all += (int) ( $rep[ $pid ]['qa']['bundle'] ?? 0 );
		}
		if ( function_exists( 'pbn_get_item_bundle' ) || $bnd_all > 0 ) {
			$add(
				's_bundle',
				$per_title(
					static function ( int $pid ) use ( $rep ) {
						$n   = (int) ( $rep[ $pid ]['qa']['bundle'] ?? 0 );
						$txt = self::copies( $n );
						$by  = array();
						foreach ( (array) ( $rep[ $pid ]['qa']['bundles'] ?? array() ) as $name => $q ) {
							$by[] = $name . ': ' . number_format_i18n( (int) $q );
						}
						return array( $n, $txt . ( $by ? ' (' . implode( ', ', $by ) . ')' : '' ) . '.' );
					},
					$total_copies,
					true
				)
			);
		}

		// ---------- Copies and stock ----------
		$items = array();
		$stock = 0;
		$known = 0;
		foreach ( $titles as $pid => $t ) {
			$product = wc_get_product( $pid );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			if ( $product->get_manage_stock() ) {
				$n       = max( 0, (int) $product->get_stock_quantity() );
				$stock  += $n;
				++$known;
				$items[] = array( 'pid' => $pid, 'text' => self::line( $t, self::copies( $n ) . '.' ) );
			} else {
				$txt     = $product->is_in_stock() ? __( 'διαθέσιμο (χωρίς μέτρηση αποθέματος).', 'revenue-splitter' ) : __( 'εξαντλημένο.', 'revenue-splitter' );
				$items[] = array( 'pid' => $pid, 'text' => self::line( $t, $txt ) );
			}
		}
		if ( $known > 1 ) {
			$items[] = array( 'pid' => -1, 'text' => $total_copies( $stock ) );
		}
		$add( 'c_stock', $items, 'rs-copies-path' );

		$moves = array();
		foreach ( RS_Copies::all() as $m ) {
			if ( empty( $m['undone'] ) ) {
				$moves[ (int) $m['pid'] ][] = $m;
			}
		}
		$items = array();
		foreach ( $titles as $pid => $t ) {
			$legal = array();
			foreach ( (array) ( $moves[ $pid ] ?? array() ) as $m ) {
				if ( 'legal' !== (string) $m['type'] ) {
					continue;
				}
				$to      = RS_Copies::recipient_shown( $m );
				$legal[] = self::copies( (int) $m['qty'] ) . ' ' . sprintf( /* translators: %s: date */ __( 'στις %s', 'revenue-splitter' ), RS_Contracts::dmy( (string) $m['date'] ) ) . ( '' !== $to ? ' (' . $to . ')' : '' );
			}
			if ( empty( $legal ) ) {
				$items[] = array( 'pid' => $pid, 'text' => self::line( $t, __( 'δεν έχει καταγραφεί νόμιμη κατάθεση ακόμη.', 'revenue-splitter' ) ) );
			} else {
				/* translators: %s: list of deposits */
				$items[] = array( 'pid' => $pid, 'text' => self::line( $t, sprintf( __( 'ναι, %s.', 'revenue-splitter' ), implode( '· ', $legal ) ) ) );
			}
		}
		$add( 'c_legal', $items, 'rs-copies-path' );

		$add(
			'c_author',
			$per_title(
				static function ( int $pid ) use ( $cp ) {
					$f = (int) ( $cp[ $pid ]['author_free'] ?? 0 );
					$b = (int) ( $cp[ $pid ]['author_buy'] ?? 0 );
					/* translators: 1: free copies from the contract, 2: copies bought */
					return array( $f + $b, sprintf( __( '%1$s δωρεάν από το συμβόλαιο, %2$s αγορά.', 'revenue-splitter' ), self::copies( $f ), self::copies( $b ) ) );
				},
				$total_copies,
					true
			),
			'rs-copies-path'
		);

		$add(
			'c_promo',
			$per_title(
				static function ( int $pid ) use ( $cp, $rep ) {
					$pr = (int) ( $cp[ $pid ]['promo'] ?? 0 );
					$rv = (int) ( $cp[ $pid ]['review'] ?? 0 );
					$es = (int) ( $rep[ $pid ]['qty_free'] ?? 0 );
					/* translators: 1: promotion copies, 2: press copies, 3: free e-shop copies */
					return array( $pr + $rv + $es, sprintf( __( '%1$s για προώθηση, %2$s στον Τύπο, %3$s δωρεάν από το e-shop.', 'revenue-splitter' ), self::copies( $pr ), self::copies( $rv ), self::copies( $es ) ) );
				},
				$total_copies,
					true
			),
			'rs-copies-path'
		);

		// ---------- The book ----------
		$items = array();
		foreach ( RS_Production::stages( $who ) as $w ) {
			/* translators: 1: stage, 2: date */
			$txt = sprintf( __( '%1$s, από %2$s.', 'revenue-splitter' ), $w['stage'], RS_Contracts::dmy( $w['since'] ) );
			if ( '' !== $w['release'] ) {
				/* translators: %s: date */
				$txt .= ' ' . sprintf( __( 'Αναμενόμενη κυκλοφορία: %s.', 'revenue-splitter' ), RS_Contracts::dmy( $w['release'] ) );
			}
			$items[] = array( 'pid' => 0, 'text' => self::line( (string) $w['title'], $txt ) );
		}
		$add( 'b_stage', $items, 'rs-production' );

		$items = array();
		foreach ( RS_Contracts::sorted( RS_Contracts::for_ben( $who ), $today ) as $c ) {
			$st   = RS_Contracts::status( $c, $today );
			$name = (string) ( $c['title'] ?? '' );
			$fmt  = (string) ( $c['fmt'] ?? '' );
			if ( '' !== $fmt ) {
				$name .= ' (' . RS_Contracts::fmt_label( $fmt ) . ')';
			}
			$to = (string) ( $c['to'] ?? '' );
			if ( 'ended_by_agreement' === $st ) {
				$txt = RS_Contracts::status_label( $st ) . '.';
			} elseif ( '' === $to ) {
				$txt = __( 'σε ισχύ, αορίστου χρόνου.', 'revenue-splitter' );
			} elseif ( 'ended' === $st ) {
				/* translators: %s: date */
				$txt = sprintf( __( 'έληξε στις %s.', 'revenue-splitter' ), RS_Contracts::dmy( $to ) );
			} else {
				/* translators: 1: date, 2: days left */
				$txt = sprintf( __( 'λήγει στις %1$s (σε %2$s ημέρες).', 'revenue-splitter' ), RS_Contracts::dmy( $to ), number_format_i18n( (int) RS_Contracts::days_left( $c, $today ) ) );
			}
			$items[] = array( 'pid' => 0, 'text' => self::line( $name, $txt ) );
		}
		$add( 'b_contract', $items, 'rs-contracts' );

		return array( 'answers' => $out, 'titles' => $titles );
	}

	/* =====================================================================
	 * Portal
	 * =================================================================== */

	/** Lower case, no accents: the search form of a text (mirrors the JS). */
	private static function fold( string $s ): string {
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		return strtr(
			$s,
			array(
				'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο',
				'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ',
			)
		);
	}

	/** Greeklish of a folded text, so «stok» or «ethniki» find the question. */
	private static function greeklish( string $s ): string {
		return strtr(
			$s,
			array(
				'ου' => 'ou', 'αι' => 'ai', 'ει' => 'ei', 'οι' => 'oi', 'μπ' => 'mp', 'ντ' => 'nt',
				'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i',
				'θ' => 'th', 'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x',
				'ο' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'τ' => 't', 'υ' => 'y', 'φ' => 'f',
				'χ' => 'ch', 'ψ' => 'ps', 'ω' => 'o',
			)
		);
	}

	/** «Γρήγορες ερωτήσεις», under «Με μια ματιά». */
	public static function render_portal( string $who, float $remain, string $today ): void {
		$res = self::answers( $who, $remain, $today );
		$ans = $res['answers'];
		if ( empty( $ans ) ) {
			return;
		}
		$titles = $res['titles'];
		$kw     = self::keywords();
		$since  = RS_Reports::sales_since();
		self::print_assets();
		?>
		<section class="rs-qa" aria-labelledby="rs-qa-h">
			<h3 id="rs-qa-h"><?php esc_html_e( 'Γρήγορες ερωτήσεις', 'revenue-splitter' ); ?></h3>
			<div class="rs-qa-tools">
				<label class="rs-qa-sr" for="rs-qa-search"><?php esc_html_e( 'Τι θέλεις να μάθεις;', 'revenue-splitter' ); ?></label>
				<input type="search" id="rs-qa-search" class="rs-qa-search" placeholder="<?php esc_attr_e( 'Τι θέλεις να μάθεις; π.χ. στοκ, Εθνική Βιβλιοθήκη', 'revenue-splitter' ); ?>" autocomplete="off" hidden />
				<?php if ( count( $titles ) > 1 ) : ?>
					<label class="rs-qa-sr" for="rs-qa-title"><?php esc_html_e( 'Τίτλος', 'revenue-splitter' ); ?></label>
					<select id="rs-qa-title" class="rs-qa-title" hidden>
						<option value="0"><?php esc_html_e( 'Όλοι οι τίτλοι', 'revenue-splitter' ); ?></option>
						<?php foreach ( $titles as $pid => $t ) : ?>
							<option value="<?php echo esc_attr( (string) $pid ); ?>"><?php echo esc_html( $t ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
			</div>
			<p class="rs-qa-none" hidden><?php esc_html_e( 'Καμία ερώτηση δεν ταιριάζει. Δοκίμασε άλλη λέξη ή δες τους πίνακες πιο κάτω.', 'revenue-splitter' ); ?></p>
			<?php foreach ( self::groups() as $g => $gname ) : ?>
				<?php
				$in = array_filter(
					$ans,
					static function ( $a ) use ( $g ) {
						return $a['group'] === $g;
					}
				);
				if ( empty( $in ) ) {
					continue;
				}
				?>
				<div class="rs-qa-group">
					<h4><?php echo esc_html( $gname ); ?></h4>
					<?php foreach ( $in as $id => $a ) : ?>
						<?php
						$hay = self::fold( $a['q'] . ' ' . ( $kw[ $id ] ?? '' ) );
						$hay = $hay . ' ' . self::greeklish( $hay );
						?>
						<details class="rs-qa-item" data-k="<?php echo esc_attr( $hay ); ?>">
							<summary><?php echo esc_html( $a['q'] ); ?></summary>
							<ul>
								<?php foreach ( $a['items'] as $it ) : ?>
									<li data-pid="<?php echo esc_attr( (string) (int) $it['pid'] ); ?>"><?php echo esc_html( (string) $it['text'] ); ?></li>
								<?php endforeach; ?>
							</ul>
							<?php if ( '' !== $a['more'] ) : ?>
								<p class="rs-qa-more"><a href="#<?php echo esc_attr( $a['more'] ); ?>"><?php esc_html_e( 'Λεπτομέρειες πιο κάτω', 'revenue-splitter' ); ?></a></p>
							<?php endif; ?>
						</details>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<p class="rs-pt-note">
				<?php
				if ( '' !== $since ) {
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'Οι απαντήσεις μετρούν από %s, την αρχή καταγραφής των πωλήσεων, και βγαίνουν από τα ίδια στοιχεία με τους πίνακες της σελίδας.', 'revenue-splitter' ), RS_Contracts::dmy( $since ) ) );
				} else {
					esc_html_e( 'Οι απαντήσεις μετρούν από την αρχή καταγραφής των πωλήσεων και βγαίνουν από τα ίδια στοιχεία με τους πίνακες της σελίδας.', 'revenue-splitter' );
				}
				?>
			</p>
		</section>
		<?php
	}

	/**
	 * Styles and the filter script. No logical AND operator in the script:
	 * block themes escape ampersands printed inside post content (1.14.0).
	 * Nothing is sent: the script only hides rows.
	 */
	private static function print_assets(): void {
		?>
<style>
.rs-portal .rs-qa { margin: 0 0 1.6em; }
.rs-portal .rs-qa h3 { margin: 0.2em 0 0.5em; }
.rs-portal .rs-qa h4 { margin: 0.9em 0 0.3em; font-size: 0.85em; text-transform: uppercase; letter-spacing: 0.04em; color: #b7b2d6; }
.rs-portal .rs-qa-tools { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 0.6em; }
.rs-portal .rs-qa-search { flex: 1 1 260px; padding: 9px 11px; border: 1px solid #3a3f52; border-radius: 3px; background: #1a1d26; color: #f0eefc; min-height: 38px; }
.rs-portal .rs-qa-title { flex: 0 1 260px; padding: 6px 8px; border: 1px solid #3a3f52; border-radius: 3px; background: #1a1d26; color: #f0eefc; min-height: 38px; }
.rs-portal .rs-qa-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
.rs-portal .rs-qa-item { border: 1px solid #2e3240; border-radius: 6px; margin: 0 0 6px; background: #14161d; }
.rs-portal .rs-qa-item summary { cursor: pointer; padding: 9px 12px; font-weight: 500; color: #f0eefc; min-height: 40px; }
.rs-portal .rs-qa-item summary:focus-visible { outline: 2px solid #beb1ff; outline-offset: 2px; }
.rs-portal .rs-qa-item[open] summary { border-bottom: 1px solid #2e3240; }
.rs-portal .rs-qa-item ul { margin: 0; padding: 8px 12px 4px 30px; }
.rs-portal .rs-qa-item li { margin: 0 0 4px; color: #eae8fa; font-variant-numeric: tabular-nums; }
.rs-portal .rs-qa-more { margin: 0; padding: 0 12px 8px; font-size: 0.9em; }
.rs-portal .rs-qa-none { color: #b7b2d6; }
</style>
<script>
(function () {
	function fold(s) {
		return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ς/g, 'σ');
	}
	function run() {
		var box = document.querySelector('.rs-qa');
		if (!box) { return; }
		var q = document.getElementById('rs-qa-search');
		var t = document.getElementById('rs-qa-title');
		var none = box.querySelector('.rs-qa-none');
		q.hidden = false;
		if (t) { t.hidden = false; }
		function apply() {
			var words = fold(q.value).split(/\s+/).filter(Boolean);
			var pid = t ? t.value : '0';
			var shown = 0;
			box.querySelectorAll('.rs-qa-item').forEach(function (d) {
				var hay = d.getAttribute('data-k') || '';
				var ok = words.every(function (w) { return hay.indexOf(w) !== -1; });
				d.hidden = !ok;
				if (ok) { shown++; }
				if (words.length) { d.open = ok; }
				d.querySelectorAll('li[data-pid]').forEach(function (li) {
					var p = li.getAttribute('data-pid');
					li.hidden = pid === '0' ? false : (p === '-1' ? true : (p === '0' ? false : p !== pid));
				});
			});
			box.querySelectorAll('.rs-qa-group').forEach(function (g) {
				g.hidden = !g.querySelector('.rs-qa-item:not([hidden])');
			});
			none.hidden = shown > 0;
		}
		q.addEventListener('input', apply);
		if (t) { t.addEventListener('change', apply); }
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
})();
</script>
		<?php
	}
}
