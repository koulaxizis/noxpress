<?php
/**
 * Δίγλωσσο UI (Ελληνικά / English) — ανά χρήστη.
 *
 * Μηχανισμός: το WordPress «gettext» filter. Τα ελληνικά strings είναι
 * το msgid σε όλο το plugin (μοναδική πηγή αλήθειας). Όταν ο τρέχων χρήστης
 * έχει επιλέξει «en» στα ρυθμίσεις του plugin, το φίλτρο αντικαθιστά το
 * κείμενο με την αγγλική του εκδοχή. Χωρίς αλλαγές στα υπόλοιπα classes.
 *
 * Επιλογή γλώσσας: user meta 'rs_lang' ('el' | 'en') — αποθηκεύεται
 * από τη σελίδα Ρυθμίσεων του plugin (RS_Admin_UI::render_settings).
 *
 * v1.3.0 FIX (#3): Συμπλήρωμα λεξικού με ΟΛΑ τα strings της v1.2.0/v1.3.0.
 * v1.3.0: Πρόσθετα strings για — hashed portal keys (UI μηνύματα),
 * mini chart, lifetime balance, ΦΠΑ ανά συντελεστή, backup/import,
 * λογιστική δικαιούχων. Καθαρίστηκαν οι διπλές εγγραφές του λεξικού.
 * v1.3.1: Συμπλήρωμα με τα strings του ΝΕΟΥ portal (shortcode
 * [author_portal], login όνομα+κλειδί, rate-limiting, key rotation
 * μέσω transient, μερίδια ανά προϊόν) και του νέου widget/dashboard.
 * v1.3.1 (2nd re-audit #1/#2): Πρόσθετες entries — ledger delete
 * notices, metabox validation suffix, HTML export «Δικαιούχοι» heading,
 * notice prefix «Revenue Splitter:».
 *
 * v1.3.2 CLEANUP (#7): Αφαίρεση ΟΡΦΑΝΩΝ λεξικογραφικών εγγραφών —
 * strings που ΚΑΝΕΝΑ v1.3.x markup δεν παράγει:
 *  - 'Αναζήτηση σε τίτλους…', 'Όλα τα προϊόντα', 'Όλοι οι δικαιούχοι'
 *    (νεκρά search/filter controls — αφαιρεμένα από το markup),
 *  - 'Εξαγωγή CSV', 'Top δικαιούχοι', 'Άνοιγμα Dashboard',
 *    'Καμία πώληση τον τρέχοντα μήνα.', 'Καθαρά κέρδη: %s'
 *    (νεκρό widget/quick-glance legacy markup),
 *  - ολόκληρο το LEGACY portal block (Access Key, [rs_portal] κ.λπ. —
 *    σημειωμένο ήδη από το v1.3.1 ως safe-to-delete· το νέο portal
 *    δεν παράγει ΚΑΝΕΝΑ από αυτά τα strings).
 *
 * v1.3.2 ADD (#3): Νέο entry για το partial-import notice του
 * import_state() — με errors το success notice αντικαθίσταται από
 * ρητό «Η εισαγωγή ολοκληρώθηκε ΜΕΡΙΚΩΣ…».
 *
 * Διατηρήθηκαν τα strings των admin hashed-key μηνυμάτων (v1.3.0):
 * δεν επιβεβαιώθηκε ότι είναι νεκρά σε ΟΛΑ τα paths — αφήνονται
 * έως τον επόμενο πλήρη coverage audit.
 */

defined( 'ABSPATH' ) || exit;

class RS_Lang {

	const USER_META = 'rs_lang';

	/** Cache ανά request — αποφεύγει επαναλαμβανόμενα get_user_meta(). */
	private static $current = null;

	public static function init(): void {
		add_filter( 'gettext', array( __CLASS__, 'filter_gettext' ), 10, 3 );
	}

	/** Η ρητή επιλογή του χρήστη: 'el' | 'en' | 'auto' (default). */
	public static function get_choice( ?int $user_id = null ): string {

		$uid  = $user_id ?? get_current_user_id();
		$lang = $uid ? (string) get_user_meta( $uid, self::USER_META, true ) : '';

		return in_array( $lang, array( 'el', 'en' ), true ) ? $lang : 'auto';
	}

	/**
	 * Η ΕΝΕΡΓΗ γλώσσα ('el' | 'en') — για rendering.
	 *
	 * v1.3.6 (#5): 'auto' (μηδενική επιλογή) ακολουθεί πλέον το
	 * WordPress locale (get_user_locale / get_locale) αντί για
	 * hardcoded 'el': el* → Ελληνικά, οτιδήποτε άλλο → English.
	 */
	public static function get_lang( ?int $user_id = null ): string {

		if ( null !== self::$current && null === $user_id ) {
			return self::$current;
		}

		$lang = self::get_choice( $user_id );

		if ( 'auto' === $lang ) {
			$locale = function_exists( 'get_user_locale' )
				? get_user_locale( $user_id ?? get_current_user_id() )
				: get_locale();

			$lang = ( 0 === strpos( strtolower( (string) $locale ), 'el' ) ) ? 'el' : 'en';
		}

		if ( null === $user_id ) {
			self::$current = $lang;
		}

		return $lang;
	}

	/**
	 * Θέτει τη γλώσσα: 'el' | 'en' | 'auto'.
	 * v1.3.6 (#5): 'auto' = σβήνει το user meta → Follow-WP mode.
	 */
	public static function set_lang( int $user_id, string $lang ): bool {

		// Reset request-cache ώστε η αλλαγή να ισχύσει άμεσα.
		self::$current = null;

		if ( 'auto' === $lang ) {
			return (bool) delete_user_meta( $user_id, self::USER_META );
		}

		$lang = in_array( $lang, array( 'el', 'en' ), true ) ? $lang : 'el';

		return (bool) update_user_meta( $user_id, self::USER_META, $lang );
	}

	/**
	 * Το ίδιο το «μετάφρασμα»: όταν ο χρήστης είναι σε EN mode,
	 * αντικαθιστά τα ελληνικά msgids του domain μας με αγγλικά.
	 */
	public static function filter_gettext( $translation, $text, $domain ) {

		if ( 'revenue-splitter' !== $domain ) {
			return $translation;
		}
		if ( 'en' !== self::get_lang() ) {
			return $translation;
		}
		if ( isset( self::$dict[ $text ] ) ) {
			return self::$dict[ $text ];
		}
		return $translation;
	}

	/**
	 * v1.3.8 (#5): Ημερομηνία σε εμφανιζόμενη μορφή.
	 *
	 * 'el' → ηη/μμ/εεεε, κάθε άλλη γλώσσα → ανέπαφο 'Y-m-d'.
	 * DISPLAY-ONLY: οι εσωτερικές τιμές (GET params, SQL, options,
	 * filenames) παραμένουν ΠΑΝΤΑ 'Y-m-d' — καμία μετάλλαξη δεδομένων.
	 */
	public static function fmt_date( ?string $ymd ): string {

		if ( null === $ymd || '' === $ymd ) {
			return (string) $ymd;
		}

		if ( 'el' !== self::get_lang() ) {
			return $ymd;
		}

		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd );

		return ( $d instanceof DateTimeImmutable ) ? $d->format( 'd/m/Y' ) : $ymd;
	}


	/**
	 * Λεξικό Ελληνικά → English — ΟΛΑ τα εμφανιζόμενα strings του
	 * domain 'revenue-splitter' (v1.7.0: επαληθευμένο με εξαγωγή όλων των
	 * __()/esc_html__()/… κλήσεων — κάθε ελληνικό msgid έχει byte-identical
	 * κλειδί εδώ, χωρίς διπλότυπα).
	 */
	private static $dict = array(

		// --- v1.3.6: Υπερ-πλήρες backup/import ---
		'Μη έγκυρο τμήμα post meta στο backup.'               => 'Invalid post meta section in the backup.',
		'Προϊοντικά overrides: εφαρμόστηκαν %d εγγραφές.'     => 'Product overrides: %d entries applied.',
		'ΔΕΝ βρέθηκαν τα προϊόντα με IDs %s — τα overrides τους παραλείφθηκαν (τα product IDs του backup δεν ταιριάζουν με τα τρέχοντα).' => 'Products with IDs %s were NOT found — their overrides were skipped (the backup product IDs do not match the current ones).',
		'Αιτιολογίες δωρεάν αντιτύπων (HPOS): εφαρμόστηκαν %d εγγραφές.' => 'Free-copy reasons (HPOS): %d entries applied.',
		'Γλώσσα οθόνης: εφαρμόστηκε σε %d χρήστες.'          => 'Display language: applied to %d users.',

		// --- Menus / σελίδες ---
		'Revenue Splitter'                                       => 'Revenue Splitter',
		'Revenue Splitter — Dashboard'                           => 'Revenue Splitter — Dashboard',
		'Revenue Splitter — Ρυθμίσεις'                           => 'Revenue Splitter — Settings',
		'Revenue Splitter — Γρήγορη ματιά'                       => 'Revenue Splitter — Quick glance',
		'Revenue Splitter — Δικαιούχοι'                          => 'Revenue Splitter — Beneficiaries',
		'Revenue Splitter — Portal'                              => 'Revenue Splitter — Portal',
		'Revenue Splitter:'                                      => 'Revenue Splitter:',
		'RS Ρυθμίσεις'                                           => 'RS Settings',
		'RS Portal'                                              => 'RS Portal',
		'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.'       => 'You do not have permission to access this page.',

		// --- Φόρμα περιόδου / φίλτρα ---
		// v1.3.2 (#7): αφαίρεσαν τα νεκρά 'Αναζήτηση σε τίτλους…',
		// 'Όλα τα προϊόντα', 'Όλοι οι δικαιούχοι' — κανένα markup δεν
		// τα παράγει πλέον.
		'Τελευταίες 7 ημέρες'                                    => 'Last 7 days',
		'Τελευταίες 30 ημέρες'                                   => 'Last 30 days',
		'Τρέχων μήνας'                                           => 'Current month',
		'Προηγούμενος μήνας'                                     => 'Previous month',
		'Τρέχον έτος'                                            => 'Current year',
		'Προηγούμενο έτος'                                       => 'Previous year',
		'Προσαρμοσμένο'                                          => 'Custom',
		'Εφαρμογή'                                               => 'Apply',
		'Εξαγωγή'                                                => 'Export',
		'Προϊόν'                                                 => 'Product',
		'Περίοδος'                                               => 'Period',
		// v1.3.4: επαναφορά φίλτρου προϊόντος στο dashboard.

		// --- KPIs ---
		'Παραγγελίες'                                            => 'Orders',
		'Παραγγελίες (περιόδου)'                                 => 'Orders (period)',
		'Μικτό (με ΦΠΑ)'                                         => 'Gross (incl. VAT)',
		'ΦΠΑ'                                                    => 'VAT',
		'Καθαρό (πριν καταμερισμό)'                              => 'Net (before split)',

		// --- Πίνακες ---
		'Ανά προϊόν'                                             => 'Per product',
		'Καμία πωλημένη γραμμή στην περίοδο.'                    => 'No sold line items in this period.',
		'Τεμ.'                                                   => 'Qty',
		'Μικτό'                                                  => 'Gross',
		'Καθαρό'                                                 => 'Net',
		'Καταμερισμός'                                           => 'Split',
		'Δεν υπάρχουν δεδομένα δικαιούχων στην περίοδο.'         => 'No beneficiary data in this period.',
		'Ποσό'                                                   => 'Amount',
		'Προϊόν #%d'                                             => 'Product #%d',
		'ΣΥΝΟΛΑ'                                                 => 'TOTALS',

		// --- Widget / dashboard ---
		'global defaults'                                        => 'global defaults',

		// --- Ρυθμίσεις ---
		'Default ΦΠΑ (%)'                                        => 'Default VAT (%)',
		'Ισχύει για προϊόντα χωρίς δικό τους ΦΠΑ στο General tab.' => 'Applies to products without their own VAT in the General tab.',
		'Global Δικαιούχοι'                                      => 'Global Beneficiaries',
		'Ο προεπιλεγμένος καταμερισμός για κάθε προϊόν χωρίς δικό του override.' => 'The default split for any product without its own override.',
		'Μη έγκυρο global default ΦΠΑ (0–100).'                  => 'Invalid global default VAT (0–100).',
		'Οι ρυθμίσεις αποθηκεύτηκαν.'                            => 'Settings saved.',
		'Αποθήκευση ρυθμίσεων'                                   => 'Save settings',
		'Γλώσσα οθόνης'                                          => 'Display language',

		// --- Metabox ---
		'Χρησιμοποιεί τα global defaults (δικαιούχοι)'           => 'Uses global defaults (beneficiaries)',
		'Δικαιούχος'                                             => 'Beneficiary',
		'Ποσοστό (%)'                                            => 'Percentage (%)',
		'Αφαίρεση γραμμής'                                       => 'Remove row',
		'Προσθήκη δικαιούχου'                                    => 'Add beneficiary',
		'Σύνολο:'                                                => 'Total:',
		'ΦΠΑ (%)'                                                => 'VAT (%)',
		'Κενό = global default (%s%%).'                          => 'Empty = global default (%s%%).',
		'Δεν έχουν ρυθμιστεί global defaults. Πήγαινε στο WP-admin → Revenue Splitter → Ρυθμίσεις.' => 'No global defaults configured. Go to WP-admin → Revenue Splitter → Settings.',
		'Προϊόν — πλήρης δικαιούχος'                             => 'Product — sole beneficiary',
		'Μη έγκυρη λίστα δικαιούχων.'                            => 'Invalid beneficiaries list.',
		'Το όνομα δικαιούχου δεν επιτρέπεται να περιέχει τον χαρακτήρα «|».' => 'A beneficiary name cannot contain the "|" character.',
		'Κάθε γραμμή χρειάζεται όνομα δικαιούχου.'              => 'Every row needs a beneficiary name.',
		'Τα ποσοστά δικαιούχων πρέπει να είναι μεταξύ 0 και 100 (εκτός 0).' => 'Beneficiary percentages must be between 0 and 100 (excluding 0).',
		'Τα ποσοστά δικαιούχων αθροίζουν %s%% — πρέπει να αθροίζουν 100%%.' => 'Beneficiary percentages add up to %s%% — they must sum to 100%%.',
		'Το Revenue Splitter απαιτεί WooCommerce για να λειτουργήσει.' => 'Revenue Splitter requires WooCommerce to function.',
		'Ο καταμερισμός του προϊόντος ΔΕΝ αποθηκεύτηκε — χρησιμοποιείται η προηγούμενη/κενή τιμή.' => 'The product split was NOT saved — the previous/empty value is in effect.',

		// --- Portal (admin): διαχείριση κλειδιών ---
		'Δεν υπάρχουν δικαιούχοι ακόμη.'                        => 'No beneficiaries yet.',
		'Κατάσταση κλειδιού'                                      => 'Key status',
		'χωρίς κλειδί'                                            => 'no key',
		'Ανανέωση'                                                => 'Rotate',
		'Δημιουργία'                                              => 'Create',
		'Νέο κλειδί για'                                           => 'New key for',
		'Αντιγράψε το ΤΩΡΑ — δεν θα εμφανιστεί ξανά (αποθηκεύεται μόνο sha256).' => 'Copy it NOW — it will not be shown again (only the sha256 is stored).',

		// --- Portal (admin): hashed keys (v1.3.0) — διατηρούνται,
		//     δεν επιβεβαιώθηκε ότι είναι πλήρως νεκρές. ---

		// --- Portal (frontend): login ---
		'Κλειδί'                                                  => 'Key',
		'Είσοδος'                                                => 'Sign in',
		'Πολλές αποτυχημένες προσπάθειες — δοκίμασε ξανά σε 15 λεπτά.' => 'Too many failed attempts — try again in 15 minutes.',
		'Αποσύνδεση'                                             => 'Log out',

		// --- Portal (frontend): dashboard δικαιούχου ---
		'Αυτόν τον μήνα'                                          => 'This month',
		'Αποπληρωτέο υπόλοιπο'                                    => 'Outstanding balance',
		'Με ΦΠΑ'                                                 => 'With VAT',
		'Χωρίς ΦΠΑ'                                               => 'Without VAT',
		'Στοκ'                                                    => 'Stock',
		'Το μερίδιό μου'                                          => 'My share',
		'Το «αποπληρωτέο υπόλοιπο» = all-time μερίδια από πωλήσεις + έσοδα εκτός πωλήσεων − κρατήσεις (π.χ. συμμετοχή σε παραγωγή) − πληρωμές που έχεις λάβει.' => 'The «payable balance» = all-time sales shares + non-sales income − deductions (e.g. a share in a production) − payments you have received.',
		'Ποσοστό'                                                => 'Percent',
		'Μερίδιο'                                                 => 'Share',
		'Καμία πώληση σε αυτή την περίοδο.'                      => 'No sales in this period.',

		// --- Portal: διαφάνεια πωλήσεων (v1.2.0) ---
		'Δωρεάν'                                                 => 'Free',
		'Πλήρης'                                                 => 'Full',
		'Έκπτωση'                                                => 'Discount',

		// --- Dashboard: λογοδοσία περιόδου + λογιστική ---
		'Μερίδιο (χωρίς ΦΠΑ)'                                     => 'Share (excl. VAT)',
		'Υπόλοιπο (περιόδου)'                                    => 'Remaining (period)',
		'Υπόλοιπο'                                               => 'Remaining',
		'Συνολικό υπόλοιπο'                                      => 'Lifetime balance',
		'Έσοδα εκτός πωλήσεων'                                   => 'Non-sales income',
		'Πληρωμές'                                               => 'Payments',
		'Λογιστική δικαιούχων'                                   => 'Beneficiary accounting',

		// --- Dashboard: ΦΠΑ ανά συντελεστή ---
		'ΦΠΑ ανά συντελεστή'                                     => 'VAT by rate',
		'Συντελεστής'                                            => 'Rate',

		// --- Ledger / checkout / stock ---
		'Έσοδα εκτός πωλήσεων & Πληρωμές'                        => 'Non-sales income & Payments',
		'Έσοδα εκτός πωλήσεων, Κρατήσεις & Πληρωμές'            => 'Non-sales income, Deductions & Payments',
		// 1.17.0: «Κράτηση» (deduction).
		'Κράτηση'                                               => 'Deduction',
		'Κρατήσεις'                                             => 'Deductions',
		'Κράτηση (−)'                                           => 'Deduction (−)',
		'— χωρίς προϊόν —'                                       => '— no product —',
		'Προϊόν (προαιρετικό)'                                  => 'Product (optional)',
		'Η κράτηση πρέπει να είναι θετικό ποσό (αφαιρείται από το υπόλοιπο).' => 'A deduction must be a positive amount (it is subtracted from the balance).',
		'Το προϊόν της κράτησης δεν βρέθηκε.'                    => 'The product of the deduction was not found.',
		/* translators: 1: beneficiary, 2: balance */
		'Το υπόλοιπο του/της %1$s είναι τώρα %2$s: θα καλυφθεί από τις επόμενες πωλήσεις.' => 'The balance of %1$s is now %2$s: the next sales will cover it.',
		'Η κράτηση είναι μεγαλύτερη από το υπόλοιπο (%s). Το υπόλοιπο θα γίνει αρνητικό και θα καλυφθεί από τις επόμενες πωλήσεις. Συνέχεια;' => 'The deduction is larger than the balance (%s). The balance will go below zero and the next sales will cover it. Continue?',
		'Πληρωμή'                                                => 'Payment',
		'Έσοδο'                                                  => 'Income',
		'Έσοδο (+/−)'                                            => 'Income (+/−)',
		'Καμία εγγραφή.'                                         => 'No entries.',
		'Καταχώριση'                                             => 'Add entry',
		'Η εγγραφή καταχωρήθηκε.'                                => 'Entry added.',
		'Η εγγραφή καταχωρήθηκε: %s.'                            => 'Entry added: %s.',
		'Η εγγραφή διαγράφηκε.'                                  => 'Entry deleted.',
		'Διαγραφή εγγραφής'                                      => 'Delete entry',
		'Ημερομηνία'                                             => 'Date',
		'Τύπος'                                                  => 'Type',
		'Αιτιολογία'                                             => 'Reason',
		'Αιτιολογία (υποχρεωτική)…'                              => 'Reason (required)…',
		'Ποσό (π.χ. 150 ή -40)'                                  => 'Amount (e.g. 150 or -40)',
		'Ποσό (π.χ. 150, 12,50 ή -40)'                           => 'Amount (e.g. 150, 12.50 or -40)',
		'Άκυρος τύπος εγγραφής.'                                 => 'Invalid entry type.',
		'Μη έγκυρη ημερομηνία.'                                  => 'Invalid date.',
		'Επίλεξε δικαιούχο.'                                     => 'Select a beneficiary.',
		'Μη έγκυρο ποσό.'                                        => 'Invalid amount.',
		'Το ποσό «%s» είναι αμφίσημο: χιλιάδες ή δεκαδικά; Γράψε τις χιλιάδες χωρίς τελεία ή κόμμα (π.χ. 1234 ή 1234,50) και τα δεκαδικά με ένα ή δύο ψηφία (π.χ. 1,23).' => 'The amount «%s» is ambiguous: thousands or decimals? Write thousands without a dot or comma (e.g. 1234 or 1234.50) and decimals with one or two digits (e.g. 1.23).',
		'Το ποσό δεν μπορεί να είναι μηδέν.'                     => 'Amount cannot be zero.',
		'Η αιτιολογία είναι υποχρεωτική.'                         => 'A reason is required.',
		'Άκυρο ID εγγραφής.'                                     => 'Invalid entry ID.',
		'Η εγγραφή δεν βρέθηκε — ίσως έχει ήδη διαγραφεί.'       => 'Entry not found — it may have already been deleted.',
		'Δεν υπάρχουν δικαιούχοι ακόμη — δεν μπορεί να διατηρηθεί ledger.' => 'No beneficiaries yet — the ledger cannot be maintained.',
		'Κουπόνια δωρεάν αντιτύπων'                               => 'Free-copy coupons',
		'Αιτιολογία δωρεάν αντιτύπου'                             => 'Free copy reason',
		'π.χ. δώρο, διαγωνισμός, κριτική βιβλίου…'               => 'e.g. gift, giveaway, book review…',
		'Παρακαλώ συμπλήρωσε την αιτιολογία δωρεάν αντιτύπου.'    => 'Please provide the reason for your free copy.',
		'Προσαρμογές εκτός WooCommerce: bonus, υποτροφίες, διορθώσεις («Έσοδο», + ή −), ποσά που κρατάμε από όσα δικαιούται ο δικαιούχος, π.χ. για συμμετοχή σε παραγωγή («Κράτηση», πάντα θετική, αφαιρείται από το υπόλοιπο) και αποπληρωμές («Πληρωμή», πάντα θετικές). Κάθε εγγραφή χρειάζεται αιτιολογία.' => 'Adjustments outside WooCommerce: bonuses, grants, corrections («Income», + or −), money kept from what the beneficiary is owed, e.g. for a share in a production («Deduction», always positive, subtracted from the balance) and payouts («Payment», always positive). Every entry needs a reason.',
		'Η πληρωμή πρέπει να είναι θετικό ποσό (για ποσά που κρατάμε από τον δικαιούχο διάλεξε «Κράτηση»).' => 'A payment must be a positive amount (for money kept from the beneficiary choose «Deduction»).',
		'Άγνωστος δικαιούχος — αποθηκεύεις πρώτα τους δικαιούχους στις Ρυθμίσεις;' => 'Unknown beneficiary — did you save the beneficiaries in Settings first?',

		// --- Portal CSV headers ---
		'Μέση έκπτωση (%)'                                       => 'Average discount (%)',

		// --- Backup / Import ---
		'Backup & Επαναφορά'                                     => 'Backup & Restore',
		'Εισαγωγή state (JSON)'                                  => 'Import state (JSON)',
		'Εξαγωγή state (JSON)'                                   => 'Export state (JSON)',
		'Μη έγκυρο αρχείο backup (λείπουν τα options).'           => 'Invalid backup file (missing options).',
		'Μη έγκυρο blob κλειδιών portal.'                        => 'Invalid portal keys blob.',
		'Μη έγκυρο blob ledger (JSON).'                          => 'Invalid ledger blob (JSON).',
		'Ledger: εισήχθησαν %d εγγραφές (με πλήρη validation).'  => 'Ledger: %d entries imported (fully validated).',
		'Η εισαγωγή ολοκληρώθηκε.'                               => 'Import completed.',
		// v1.3.2 (#3): τελικό notice όταν η εισαγωγή είχε ΚΑΠΟΙΑ error.
		'Η εισαγωγή ολοκληρώθηκε ΜΕΡΙΚΩΣ — τα άκυρα τμήματα ΔΕΝ αντικαταστάθηκαν (δες τα παραπάνω σφάλματα).' => 'Import completed PARTIALLY — the invalid sections were NOT replaced (see the errors above).',
		'Δεν επιλέχθηκε αρχείο JSON.'                            => 'No JSON file selected.',
		'Το αρχείο δεν είναι έγκυρο JSON.'                       => 'The file is not valid JSON.',
		'Όνομα|Ποσοστό (μία γραμμή ανά δικαιούχο)'               => 'Name|Percentage (one beneficiary per line)',

		// --- RS_Portal v1.3.5 ---
		'Λάθος κλειδί.'                                          => 'Wrong key.',
		'Μερίδιό σου (περιόδου)'                                 => 'Your share (period)',
		'Κουπόνια'                                               => 'Coupons',
		'Με κουπόνι'                                             => 'With a coupon',
		'Τελευταίοι μήνες'                                        => 'Recent months',

		// --- v1.3.6 (#2): Εξόφληση όλων (περιόδου) ---
		'Εξόφληση όλων (περιόδου)'                              => 'Settle all (period)',
		'Από'                                                    => 'From',
		'Έως'                                                    => 'To',
		'Εξόφληση όλων'                                          => 'Settle all',
		'Άκυρο διάστημα εξόφλησης (η ημερομηνία Από πρέπει να προηγείται της Έως).' => 'Invalid settlement range (the From date must precede the To date).',
		'Εξοφλήθηκαν %1$d δικαιούχοι — σύνολο %2$s.'            => 'Settled %1$d beneficiaries — total %2$s.',
		'Καμία εξόφληση — κανείς δεν έχει υπόλοιπο στο διάστημα.' => 'Nothing settled — nobody has a balance in this range.',
		'Δεν καταχωρήθηκε η πληρωμή για %s.'                    => 'The payment for %s was not recorded.',

		// --- v1.3.6 (#9): Έναρξη καταγραφής πωλήσεων ---
		'Έναρξη καταγραφής πωλήσεων'                             => 'Sales recording start date',
		'Το plugin μετράει πωλήσεις ΚΑΙ ποσοστά ΜΟΝΟ από αυτή την ημερομηνία και μετά. Κενό = χωρίς όριο (καταγράφεται όλο το ιστορικό). Χρήσιμο για καθαρή εκκίνηση χωρίς να διαγραφούν παλιές παραγγελίες.' => 'The plugin counts sales and shares ONLY from this date onwards. Empty = no limit (the whole history is recorded). Useful for a clean start without deleting past orders.',
		'Μη έγκυρη ημερομηνία έναρξης καταγραφής (απαιτείται Y-m-d ή κενό).' => 'Invalid sales-recording start date (Y-m-d or empty required).',

		// --- v1.3.6 (#5): γλώσσα — 'auto' option ---
		'Αυτόματη (WordPress)'                                   => 'Automatic (WordPress)',
		'Ισχύει ανά χρήστη (μόνο για εσένα). Εάν δεν έχεις διαλέξει, ακολουθείται η γλώσσα του WordPress.' => 'Per user (only affects you). If you have not picked one, the WordPress language is followed.',

		// --- v1.3.6: diversified strings (backup desc, footer, export header) ---
		'More plugins at'                                        => 'More plugins at',
		'Revenue Splitter — %1$s έως %2$s'                       => 'Revenue Splitter — %1$s to %2$s',

		// --- v1.3.6-fix (#5): λείποντα strings EN mode ---
		'Ιστορικό συναλλαγών'                                    => 'Transaction history',
		'6 μήνες'                                                => '6 months',
		'12 μήνες'                                               => '12 months',
		'Κανείς δεν έχει μερίδιο στην περίοδο.' => 'Nobody has a share in this period.',

		// --- v1.3.8: multi-select προϊόντων, φίλτρο δικαιούχου, χρώματα ---
		'Αναζήτηση προϊόντος…' => 'Search products…',
		'Ctrl/Cmd + click για πολλαπλή επιλογή. Καμία επιλογή = όλα.' => 'Ctrl/Cmd + click to select multiple. No selection = all.',
		'Όλοι οι δικαιούχοι' => 'All beneficiaries',
		'Χρώματα δικαιούχων' => 'Beneficiary colors',
		'Προσαρμοσμένο χρώμα ανά δικαιούχο — εμφανίζεται στα chips του καταμερισμού και στα ονόματα των πινάκων. Default: μωβ #6d4aff.' => 'Custom color per beneficiary — shown in the split chips and table names. Default: purple #6d4aff.',

		// --- v1.3.8 (#7): κανάλια πώλησης ---
		'Κανάλια πώλησης' => 'Sales channels',
		'Προεπιλεγμένη λίστα καναλιών για το checkout (όταν εφαρμόζεται κουπόνι δωρεάν αντιτύπου) και για τη χειροκίνητη εισαγωγή εσόδων στο ledger. Μία γραμμή ανά κανάλι.' => 'Default channel list for checkout (when a free-copy coupon is applied) and for manual ledger income entries. One channel per line.',
		'Κανάλι πώλησης'                                           => 'Sales channel',
		'— Επιλογή καναλιού —'                                     => '— Select channel —',
		'Παρακαλώ επίλεξε κανάλι πώλησης.'                         => 'Please select a sales channel.',
		'Μη έγκυρο κανάλι πώλησης.'                                => 'Invalid sales channel.',
		'Κανάλι πώλησης:'                                          => 'Sales channel:',
		'Αιτιολογία δωρεάν αντιτύπου:'                             => 'Free copy reason:',
		'Κανάλι'                                                   => 'Channel',
		'— χωρίς κανάλι —'                                        => '— no channel —',
		'Μη έγκυρο κανάλι πώλησης (δεν είναι στη λίστα των Ρυθμίσεων).' => 'Invalid sales channel (not in the Settings list).',

		// --- v1.3.8 (#7 στάδιο 3): αναφορά ανά κανάλι ---
		'Ανά κανάλι'                                               => 'By channel',
		'Καμία κίνηση ανά κανάλι στην περίοδο.'                    => 'No channel activity in this period.',
		'Default κανάλι (παραγγελίες χωρίς μαρκάρισμα)'             => 'Default channel (unmarked orders)',
		'Σε αυτό το κανάλι καταμετρώνται όλες οι κανονικές παραγγελίες του καταστήματος που δεν έχουν μαρκαριστεί με κανάλι (π.χ. από κουπόνι στο checkout). Κενό = «Κατάστημα/Online».' => 'All regular store orders without a channel mark (e.g. via a checkout coupon) are counted here. Empty = “Store/Online”.',
		'Μη έγκυρο default κανάλι.'                               => 'Invalid default channel.',

		// --- v1.4.0 audit: λείποντα strings (χρώματα/κανάλια + audit patches) ---
		'Μη έγκυρο χρώμα δικαιούχου (απαιτείται #RRGGBB).'                  => 'Invalid beneficiary color (#RRGGBB required).',
		'Μη έγκυρο blob χρωμάτων δικαιούχων (απαιτούνται #RRGGBB τιμές).'  => 'Invalid beneficiary colors blob (#RRGGBB values required).',
		'Μη έγκυρο blob καναλιών πώλησης.'                                  => 'Invalid sales channels blob.',
		'Το αρχείο υπερβαίνει το όριο μεταφόρτωσης του server — δες το upload_max_filesize της PHP.' => 'The file exceeds the server upload limit — see the PHP upload_max_filesize.',
		'Σφάλμα κατά τη μεταφόρτωση του αρχείου — δοκίμασε ξανά.'           => 'Error while uploading the file — please try again.',
		'Μη αποδεκτό μέγεθος αρχείου (όριο 64 MB).'                         => 'Unacceptable file size (64 MB limit).',
		'Μη έγκυρη λίστα δικαιούχων (εσωτερικό σφάλμα μορφοποίησης).'      => 'Invalid beneficiaries list (internal formatting error).',

		// --- Πρόταση 1: mini chart τάσης ---
		'Τάση (μήνα με μήνα)'                => 'Trend (month by month)',
		'Μερίδιο δικαιούχου'                 => 'Beneficiary share',
		'Σύνολο μεριδίων'                    => 'Total shares',

		// --- Audit: strings των audit patches (ledger atomic import,
		//     nonce-fail, block checkout warning, sale estimate label) ---
		'Η φόρμα έληξε (nonce) — δοκίμασε ξανά.'                 => 'The form expired (nonce) — please try again.',
		'Ledger: η εγγραφή στη θέση %d δεν είναι έγκυρη.'        => 'Ledger: the entry at position %d is invalid.',
		'Ledger: η εγγραφή στη θέση %1$d απέτυχε — %2$s'         => 'Ledger: the entry at position %1$d failed — %2$s',
		'Ledger: ΚΑΜΙΑ αλλαγή δεν έγινε — το υπάρχον ledger παρέμεινε άθικτο.' => 'Ledger: NO changes were made — the existing ledger remained intact.',
		'εκτίμηση έκπτωσης (τιμοκατάλογος)'                       => 'discount estimate (current price list)',

		// --- v1.4.1 (#2): Backup χωρίς ledger section ----
		'Το backup δεν περιέχει ledger — το υπάρχον ledger παρέμεινε άθικτο.' => 'The backup does not contain a ledger — the existing ledger was left unchanged.',

		// --- v1.5.0 polish (#1): bilingual placeholder καναλιών (Ρυθμίσεις) ---
		"Βιβλιοπωλείο\nΕκδηλώσεις\nOnline\nΧονδρική" => "Bookstore\nEvents\nOnline\nWholesale",

		// --- v1.7.0: συμπλήρωση λεξικού (emails, portal reset, Noxpress home, notices) ---
		'Συμπεριλαμβάνονται: ΦΠΑ default, global δικαιούχοι, χρώματα δικαιούχων, emails δικαιούχων, opt-in μηνιαίας αναφοράς, κανάλια πώλησης, κλειδιά portal (hashed), ledger (πληρωμές & έξτρα έσοδα), κουπόνια, ημερομηνία έναρξης, καταμερισμός/ΦΠΑ ανά προϊόν, αιτιολογίες δωρεάν αντιτύπων και γλώσσες χρηστών. Η εισαγωγή ΑΝΤΙΚΑΘΙΣΤΑ τα αντίστοιχα δεδομένα.' => 'Includes: default VAT, global beneficiaries, beneficiary colors, beneficiary emails, monthly report opt-ins, sales channels, portal keys (hashed), ledger (payments & extra income), coupons, start date, per-product splits/VAT, free-copy reasons and user languages. Importing REPLACES the corresponding data.',
		'Ο δικαιούχος μπαίνει στη σελίδα του portal ([rs_portal]) ΜΟΝΟ με το κλειδί του — το κλειδί ταυτοποιεί μοναδικά τον κάτοχό του.' => 'The beneficiary signs in on the portal page ([rs_portal]) ONLY with their personal key — the key uniquely identifies its holder.',
		'Όταν στο checkout εφαρμόζεται οποιοδήποτε από αυτά τα κουπόνια, ο πελάτης υποχρεούται να επιλέξει κανάλι πώλησης από τη λίστα των καναλιών. Διαχωρισμός με κόμμα.' => 'When any of these coupons is applied at checkout, the customer must pick a sales channel from the channel list. Comma-separated.',
		'Η σελίδα checkout χρησιμοποιεί το Checkout block του WooCommerce. Το πεδίο «Κανάλι πώλησης» / «Αιτιολογία δωρεάν αντιτύπου» εμφανίζεται ΜΟΝΟ στο classic checkout (shortcode [woocommerce_checkout]) — με το block τα κουπόνια δωρεάν αντιτύπων ΔΕΝ ζητούν κανάλι/αιτιολογία. %1$sΔιάβασε το επίσημο άρθρο%2$s ή επέστρεψε στο classic checkout.' => 'The checkout page uses the WooCommerce Checkout block. The "Sales channel" / "Free copy reason" field appears ONLY in the classic checkout (shortcode [woocommerce_checkout]) — with the block, free-copy coupons do NOT ask for a channel/reason. %1$sRead the official article%2$s or switch back to the classic checkout.',
		'Τα παρακάτω emails ΔΕΝ αποθηκεύτηκαν (μη έγκυρη διεύθυνση): %s.' => 'The following emails were NOT saved (invalid address): %s.',
		'Τα παρακάτω emails ΔΕΝ αποθηκεύτηκαν (μη έγκυρη διεύθυνση): %s. Ο καταμερισμός αποθηκεύτηκε κανονικά.' => 'The following emails were NOT saved (invalid address): %s. The split was saved normally.',

		'Emails δικαιούχων & μηνιαία αναφορά' => 'Beneficiary emails & monthly report',
		'Το email χρησιμοποιείται για την αποστολή νέου κλειδιού portal (ροή «Ξέχασα το κλειδί») και για τη μηνιαία αναφορά πωλήσεων (στέλνεται τις πρώτες μέρες κάθε μήνα για τον προηγούμενο). Ο συγγραφέας μπορεί να ενεργοποιήσει/απενεργοποιήσει την αναφορά και μόνος του από το portal του.' => 'The email is used to send a new portal key ("Forgot my key" flow) and for the monthly sales report (sent in the first days of each month for the previous one). The author can also enable/disable the report from their own portal.',
		'Μηνιαία αναφορά' => 'Monthly report',
		'Μη έγκυρο email δικαιούχου (τα υπόλοιπα αποθηκεύτηκαν κανονικά).' => 'Invalid beneficiary email (the rest were saved normally).',
		'Μη έγκυρο blob emails δικαιούχων.' => 'Invalid beneficiary emails blob.',
		'Μη έγκυρο blob opt-in μηνιαίας αναφοράς.' => 'Invalid monthly report opt-in blob.',
		'Δοκιμή αποστολής email' => 'Email delivery test',
		'Αποστολή δοκιμαστικού email' => 'Send test email',
		'Στέλνει ένα απλό δοκιμαστικό email για να επιβεβαιώσεις ότι η αποστολή (και άρα η μηνιαία αναφορά) φτάνει σε παραλήπτη.' => 'Sends a simple test email so you can confirm that delivery (and therefore the monthly report) reaches a recipient.',
		'Μη έγκυρη διεύθυνση παραλήπτη για το δοκιμαστικό email.' => 'Invalid recipient address for the test email.',
		'Το δοκιμαστικό email στάλθηκε στο %s.' => 'The test email was sent to %s.',
		'Η αποστολή απέτυχε — έλεγξε τις ρυθμίσεις email του WordPress (π.χ. SMTP plugin ή PHP mail).' => 'Sending failed — check the WordPress email settings (e.g. SMTP plugin or PHP mail).',

		'Αν το email υπάρχει στα αρχεία μας, θα λάβεις νέο κλειδί σε λίγα λεπτά.' => 'If the email is in our records, you will receive a new key in a few minutes.',
		'Αν το email υπάρχει στα αρχεία μας, θα λάβεις σε λίγα λεπτά ένα link για νέο κλειδί.' => 'If the email is in our records, you will receive a link for a new key in a few minutes.',
		'Πάτησε για να πάρεις νέο κλειδί. Το παλιό κλειδί θα ακυρωθεί και θα σου σταλεί το νέο με email.' => 'Press to get a new key. Your old key stops working and the new one is sent to you by email.',
		'Ζητήθηκε νέο κλειδί για το Author Portal. Άνοιξε το link μέσα σε μία ώρα και πάτησε «Νέο κλειδί»:' => 'A new Author Portal key was requested. Open the link within one hour and press “New key”:',
		'Αν δεν το ζήτησες εσύ, αγνόησε αυτό το email: το κλειδί σου δεν άλλαξε.' => 'If you did not ask for this, ignore this email: your key has not changed.',
		// 1.30.0: send to beneficiaries and the portal guide.
		'Στείλε μου τον οδηγό' => 'Send me the guide',
		'Γράψε το email που έχεις δώσει στον εκδότη και θα λάβεις τον οδηγό χρήσης του portal σε PDF.' => 'Enter the email you gave the publisher and you will receive the portal guide as a PDF.',
		'Οδηγός χρήσης (PDF)' => 'User guide (PDF)',
		'Αν το email υπάρχει στα αρχεία μας, θα λάβεις σε λίγα λεπτά τον οδηγό χρήσης του portal.' => 'If the email is in our records, you will receive the portal guide in a few minutes.',
		'Ο οδηγός του Author Portal' => 'The Author Portal guide',
		'Ο οδηγός του Author Portal — %s' => 'The Author Portal guide — %s',
		'Ζήτησες τον οδηγό χρήσης του Author Portal. Τον βρίσκεις συνημμένο σε αυτό το email.' => 'You asked for the Author Portal guide. You will find it attached to this email.',
		'Η πιο πρόσφατη έκδοσή του είναι πάντα εδώ:' => 'Its latest version is always here:',
		'Αν δεν το ζήτησες εσύ, αγνόησε αυτό το email.' => 'If you did not ask for this, ignore this email.',
		'Revenue Splitter — Αποστολή σε δικαιούχους' => 'Revenue Splitter — Send to beneficiaries',
		'RS Αποστολή' => 'RS Send',
		'Αποστολή σε δικαιούχους' => 'Send to beneficiaries',
		'Ένα email ανά δικαιούχο με email στα αρχεία, μέσω της αλληλογραφίας του site. Κάθε email έχει έναν μόνο παραλήπτη. Στέλνεται μία φορά ανά άτομο.' => 'One email per beneficiary with an address on file, through the site\'s own mail. Each email has a single recipient. Each person gets it once.',
		'Προγραμματισμένη' => 'Scheduled',
		'Στέλνεται' => 'Sending',
		'Σε παύση' => 'Paused',
		'Ακυρώθηκε' => 'Cancelled',
		'Εκκρεμεί' => 'Pending',
		'Άγνωστο' => 'Unknown',
		'Έναρξη: %s' => 'Start: %s',
		'Στάλθηκαν %1$d από %2$d' => 'Sent %1$d of %2$d',
		'Παύση' => 'Pause',
		'Συνέχεια' => 'Resume',
		'Ακύρωση αποστολής' => 'Cancel the send',
		'Αρχείο αποστολής' => 'Send log',
		'Σύνταξη' => 'Compose',
		'Θέμα' => 'Subject',
		'Κείμενο' => 'Text',
		'Συνημμένο PDF' => 'PDF attachment',
		'Απαντήσεις στο' => 'Replies to',
		'Εμφάνιση' => 'Look',
		'Ρυθμός' => 'Pace',
		'emails το λεπτό' => 'emails a minute',
		'Εξαίρεση' => 'Leave out',
		'Αποθήκευση πρόχειρου' => 'Save draft',
		'Δοκιμή χωρίς αποστολή' => 'Dry run',
		'%1$d παραλήπτες, περίπου %2$d λεπτά.' => '%1$d recipients, about %2$d minutes.',
		'Λίστα παραληπτών' => 'Recipient list',
		'Δοκιμαστική αποστολή' => 'Test send',
		'Στείλε δοκιμή' => 'Send a test',
		'Προγραμματισμός' => 'Schedule',
		'Τώρα' => 'Now',
		'Προγραμματισμός αποστολής' => 'Schedule the send',
		'Οδηγός portal (PDF)' => 'Portal guide (PDF)',
		'Αποθήκευση οδηγού' => 'Save guide',
		'Έγινε.' => 'Done.',
		// 1.29.0: sign-in link and first key.
		'Δημιουργία ή επαναφορά κλειδιού' => 'Create or reset your key',
		'Στείλε μου κλειδί' => 'Send me a key',
		'Πρώτη φορά εδώ ή έχασες το κλειδί σου; Γράψε το email που έχεις δώσει στον εκδότη και θα λάβεις ένα link για να πάρεις το κλειδί σου.' => 'First time here, or lost your key? Enter the email you gave the publisher and you will receive a link to get your key.',
		'Σύνδεση με link στο email' => 'Sign in with an email link',
		'Στείλε μου link σύνδεσης' => 'Send me a sign-in link',
		'Χωρίς κλειδί: γράψε το email που έχεις δώσει στον εκδότη και θα λάβεις ένα link που σε συνδέει με ένα κλικ.' => 'No key needed: enter the email you gave the publisher and you will receive a link that signs you in with one click.',
		'Αν το email υπάρχει στα αρχεία μας, θα λάβεις σε λίγα λεπτά ένα link σύνδεσης. Ισχύει μία ώρα και μία φορά.' => 'If the email is in our records, you will receive a sign-in link in a few minutes. It works once, for one hour.',
		'Το κλειδί σου στάλθηκε στο email σου.' => 'Your key has been sent to your email.',
		'Το link σύνδεσης έληξε ή χρησιμοποιήθηκε ήδη. Μπες με το κλειδί σου ή ζήτησε νέο link παρακάτω.' => 'The sign-in link has expired or was already used. Sign in with your key or ask for a new link below.',
		'Το link έληξε ή χρησιμοποιήθηκε ήδη. Ζήτησε νέο από το «Δημιουργία ή επαναφορά κλειδιού».' => 'This link has expired or was already used. Ask for a new one under “Create or reset your key”.',
		'Πάτησε για να δημιουργηθεί το κλειδί σου. Θα σου σταλεί με email.' => 'Press to create your key. It will be sent to you by email.',
		'Το κλειδί σου για το portal' => 'Your portal key',
		'Το κλειδί σου για το portal — %s' => 'Your portal key — %s',
		'Δημιουργήθηκε το κλειδί σου για το Author Portal. Το κλειδί σου είναι:' => 'Your Author Portal key has been created. Your key is:',
		'Κράτησέ το κάπου ασφαλές, π.χ. σε έναν password manager. Αν το χάσεις, ζητάς νέο από το «Δημιουργία ή επαναφορά κλειδιού» ή μπαίνεις με link από το «Σύνδεση με link στο email».' => 'Keep it somewhere safe, such as a password manager. If you lose it, ask for a new one under “Create or reset your key”, or sign in with a link under “Sign in with an email link”.',
		'Αν ΔΕΝ το ζήτησες εσύ, ενημέρωσε τον εκδότη.' => 'If you did NOT ask for this, tell the publisher.',
		'Ζητήθηκε κλειδί για το Author Portal. Άνοιξε το link μέσα σε μία ώρα και πάτησε «Δημιουργία κλειδιού»:' => 'An Author Portal key was requested. Open the link within one hour and press “Create key”:',
		'Αν δεν το ζήτησες εσύ, αγνόησε αυτό το email: δεν δημιουργείται κλειδί.' => 'If you did not ask for this, ignore this email: no key is created.',
		'Σύνδεση στο Author Portal' => 'Sign in to the Author Portal',
		'Σύνδεση στο Author Portal — %s' => 'Sign in to the Author Portal — %s',
		'Ζήτησες link σύνδεσης για το Author Portal. Άνοιξέ το μέσα σε μία ώρα και πάτησε «Σύνδεση». Ισχύει μία φορά.' => 'You asked for an Author Portal sign-in link. Open it within one hour and press “Sign in”. It works once.',
		'Άνοιγμα του portal' => 'Open the portal',
		'Αν δεν το ζήτησες εσύ, αγνόησε αυτό το email. Το κλειδί σου δεν άλλαξε.' => 'If you did not ask for this, ignore this email. Your key has not changed.',
		'Μηνιαία αναφορά email' => 'Monthly email report',
		'Δεν έχει οριστεί email για το όνομά σου — ενημέρωσε τον εκδότη για να μπορείς να ενεργοποιήσεις τη μηνιαία αναφορά.' => 'No email is set for your name — ask the publisher so you can enable the monthly report.',
		'Η αναφορά θα στέλνεται στο %s.' => 'The report will be sent to %s.',
		'Απενεργοποίηση αναφοράς' => 'Disable report',
		'Ενεργοποίηση αναφοράς' => 'Enable report',
		'Η αναφορά είναι ενεργή — στέλνεται τις πρώτες μέρες κάθε μήνα και καλύπτει τον προηγούμενο.' => 'The report is active — it is sent in the first days of each month and covers the previous one.',
		'♡ Στήριξε το Noxpress' => '♡ Support Noxpress',
		'♡ Στήριξε' => '♡ Support',

		'Μηνιαία αναφορά πωλήσεων — %s' => 'Monthly sales report — %s',
		'Μηνιαία αναφορά πωλήσεων' => 'Monthly sales report',
		'Γεια σου' => 'Hello',
		'Το μερίδιό σου τον μήνα' => 'Your share this month',
		'Τα προϊόντα σου' => 'Your products',
		'Καμία πώληση αυτόν τον μήνα.' => 'No sales this month.',
		'Η αναφορά στέλνεται επειδή έχεις ενεργοποιήσει τη μηνιαία αναφορά στο portal σου. Μπορείς να την απενεργοποιήσεις εκεί ανά πάσα στιγμή.' => 'You receive this report because you enabled the monthly report in your portal. You can disable it there at any time.',
		'Νέο κλειδί portal' => 'New portal key',
		'Ζητήθηκε επαναφορά του κλειδιού σου για το Author Portal. Το νέο σου κλειδί είναι:' => 'A reset of your Author Portal key was requested. Your new key is:',
		'Το παλιό σου κλειδί ακυρώθηκε. Αν ΔΕΝ ζήτησες εσύ την επαναφορά, ενημέρωσε τον εκδότη.' => 'Your old key has been revoked. If you did NOT request this reset, notify the publisher.',
		'Νέο κλειδί portal — %s' => 'New portal key — %s',
		'Ζητήθηκε επαναφορά κλειδιού portal μέσω του frontend (forgot-key flow).' => 'A portal key reset was requested via the frontend (forgot-key flow).',
		'Δικαιούχος: %s' => 'Beneficiary: %s',
		'[Revenue Splitter] Επαναφορά κλειδιού portal — %s' => '[Revenue Splitter] Portal key reset — %s',
		'Αυτό είναι ένα δοκιμαστικό email από το plugin Revenue Splitter.' => 'This is a test email from the Revenue Splitter plugin.',
		'Αν το διαβάζεις, η αποστολή email λειτουργεί σωστά — η μηνιαία αναφορά θα φτάνει κανονικά.' => 'If you are reading this, email delivery works — the monthly report will arrive normally.',
		'Στάλθηκε: %s' => 'Sent: %s',
		'[Revenue Splitter] Δοκιμαστικό email — %s' => '[Revenue Splitter] Test email — %s',

		// --- 1.14.0: Συμφωνητικά (portal + admin) ---
		'Ανανεώθηκε στις %1$s (έληγε %2$s, τώρα λήγει %3$s)' => 'Renewed on %1$s (was ending %2$s, now ends %3$s)',
		'Ένα κλειδί που ανοίγει μόνο τα συμφωνητικά: το orOS το στέλνει ως «Authorization: Bearer …». Δεν δίνει πρόσβαση σε παραγγελίες, προϊόντα ή ρυθμίσεις, και το κλειδί WooCommerce του orOS μένει «Ανάγνωση».' => 'A key that opens the contracts only: orOS sends it as "Authorization: Bearer …". It gives no access to orders, products or settings, and orOS\'s WooCommerce key stays "Read".',
		'Ανάκληση' => 'Revoke',
		'Ανάκληση του κλειδιού; Το orOS δεν θα μπορεί να στείλει μέχρι να φτιάξεις νέο.' => 'Revoke the key? orOS will not be able to send until you make a new one.',
		'Αντιγράψε το ΤΩΡΑ στο orOS — δεν θα εμφανιστεί ξανά (αποθηκεύεται μόνο sha256). Το παλιό κλειδί, αν υπήρχε, δεν ισχύει πια.' => 'Copy it into orOS NOW — it will not be shown again (only the sha256 is stored). The old key, if there was one, no longer works.',
		'Δεν υπάρχει κλειδί.' => 'There is no key.',
		'Δημιουργήθηκε: %1$s · Τελευταία χρήση: %2$s' => 'Created: %1$s · Last used: %2$s',
		'Δημιουργία κλειδιού' => 'Create key',
		'Κλειδί για το orOS' => 'Key for orOS',
		'Νέο κλειδί' => 'New key',
		'Νέο κλειδί συμφωνητικών:' => 'New contracts key:',
		'Νέο κλειδί; Το τρέχον σταματά να ισχύει αμέσως.' => 'New key? The current one stops working at once.',
		'Το κλειδί ανακλήθηκε. Το orOS δεν μπορεί πια να στείλει συμφωνητικά.' => 'The key was revoked. orOS can no longer send contracts.',
		'%d ημέρες' => '%d days',
		'(όχι πια δικαιούχος)' => '(no longer a beneficiary)',
		'1 ημέρα' => '1 day',
		'RS Συμφωνητικά' => 'RS Contracts',
		'Revenue Splitter — Συμφωνητικά' => 'Revenue Splitter — Contracts',
		'Έληξε' => 'Ended',
		'Έληξε πριν από %d ημέρες' => 'Ended %d days ago',
		'Έληξε χθες' => 'Ended yesterday',
		'Έντυπο' => 'Print',
		'Ήρθε' => 'Received',
		'Όλα τα συμφωνητικά' => 'All contracts',
		'Αιτήματα από το portal' => 'Requests from the portal',
		'Ανανεώθηκε: %s' => 'Renewed: %s',
		'Ανανεώσεις' => 'Renewals',
		'Αορίστου' => 'Open-ended',
		'Αποθηκεύτηκαν' => 'Saved',
		'Απομένουν' => 'Left',
		'Αποστολή αιτήματος' => 'Send request',
		'Δεν έχει έρθει ακόμη λίστα. Στείλ’ την από το orOS CRM, στην προβολή «Συμφωνητικά».' => 'No list has arrived yet. Send it from the orOS CRM, in the "Contracts" view.',
		'Διευθύνσεις για το orOS' => 'Addresses for orOS',
		'Διόρθωσέ τα στο orOS και στείλε ξανά. «unknown_beneficiary» σημαίνει ότι το όνομα δεν ταιριάζει ακριβώς με δικαιούχο του Revenue Splitter.' => 'Fix them in orOS and send again. "unknown_beneficiary" means the name does not exactly match a Revenue Splitter beneficiary.',
		'Επανήλθε η προηγούμενη λίστα.' => 'The previous list was restored.',
		'Επαναφορά' => 'Restored',
		'Επαναφορά προηγούμενης λίστας' => 'Restore the previous list',
		'Η λίστα έρχεται από το orOS CRM (πηγή αλήθειας) και αντικαθίσταται ολόκληρη σε κάθε αποστολή. Εδώ μόνο φαίνεται· οι αλλαγές γίνονται στο orOS. Κάθε δικαιούχος βλέπει στο Author Portal μόνο τα δικά του.' => 'The list comes from the orOS CRM (the source of truth) and is replaced as a whole on every send. It is only shown here; changes are made in orOS. Each beneficiary sees only their own in the Author Portal.',
		'Η προηγούμενη λίστα έχει %d συμφωνητικά.' => 'The previous list has %d contracts.',
		'Ημερομηνία αποστολής (orOS)' => 'Send date (orOS)',
		'Θέλω να το συζητήσουμε / ανανέωση' => 'I\'d like to discuss it / renew',
		'Κανένα ανοιχτό αίτημα.' => 'No open requests.',
		'Κανένα συμφωνητικό σε ισχύ.' => 'No contracts in force.',
		'Κανένα συμφωνητικό.' => 'No contracts.',
		'Κατάσταση' => 'Status',
		'Κλείσιμο' => 'Close',
		'Λήγει σήμερα' => 'Ends today',
		'Λήγει σύντομα' => 'Ending soon',
		'Λήξη' => 'Ends',
		'Ληγμένα και λυμένα (%d)' => 'Ended and terminated (%d)',
		'Λόγος' => 'Reason',
		'Λύθηκε' => 'Terminated',
		'Μορφή' => 'Format',
		'Νέο' => 'New',
		'Να επανέλθει η προηγούμενη λίστα; Η τρέχουσα κρατιέται ως «προηγούμενη».' => 'Restore the previous list? The current one is kept as the "previous" one.',
		'Παραλείφθηκαν' => 'Skipped',
		'Παραλείφθηκαν στην τελευταία αποστολή' => 'Skipped in the last send',
		'Πολλά αιτήματα σε λίγο χρόνο — δοκίμασε ξανά αργότερα.' => 'Too many requests in a short time — try again later.',
		'Σε ισχύ' => 'In force',
		'Σημείωμα' => 'Note',
		'Σημείωμα (προαιρετικό)' => 'Note (optional)',
		'Στο orOS' => 'In orOS',
		'Συμφωνητικό' => 'Contract',
		'Τίτλος' => 'Title',
		'Τα συμφωνητικά σου' => 'Your contracts',
		'Τελευταία ενημέρωση από τον εκδότη: %s' => 'Last updated by the publisher: %s',
		'Τελευταία λίστα από το orOS' => 'Last list from orOS',
		'Το αίτημά σου στάλθηκε στις %s.' => 'Your request was sent on %s.',
		'Το αίτημά σου στάλθηκε στον εκδότη.' => 'Your request was sent to the publisher.',
		'Το αίτημα έκλεισε.' => 'The request was closed.',
		'Το αίτημα δεν μπορεί να σταλεί για αυτό το συμφωνητικό.' => 'A request cannot be sent for this contract.',
		'Υπάρχει ήδη ανοιχτό αίτημα για αυτό το συμφωνητικό.' => 'There is already an open request for this contract.',
		'Υπογραφή' => 'Signed',
		'Χωρίς κλειδί portal (δεν βλέπουν ακόμη τα συμφωνητικά τους): %s' => 'Without a portal key (they do not see their contracts yet): %s',
		'Ψηφιακό' => 'Digital',

		// --- 1.15.0: «RS Καταστάσεις» ---
		'Πολλά τεμάχια' => 'Many copies',
		'Αρνητικό υπόλοιπο' => 'Negative balance',
		'Χωρίς email' => 'No email',
		'Στάλθηκε' => 'Sent',
		'Παραλείφθηκε' => 'Skipped',
		'Απέτυχε' => 'Failed',
		'Πρόχειρο' => 'Draft',
		'Κρατήθηκε' => 'Held',
		'Revenue Splitter — Καταστάσεις' => 'Revenue Splitter — Statements',
		'RS Καταστάσεις' => 'RS Statements',
		'Η κατάσταση δεν βρέθηκε.' => 'The statement was not found.',
		'Η κατάσταση έχει ήδη σταλεί.' => 'The statement has already been sent.',
		'Ο δικαιούχος δεν έχει email.' => 'The beneficiary has no email.',
		'Λείπει η γραμματοσειρά του PDF (assets/fonts/rs-sans.ttf).' => 'The PDF font is missing (assets/fonts/rs-sans.ttf).',
		'Δεν γράφτηκε το προσωρινό αρχείο του PDF.' => 'The temporary PDF file could not be written.',
		'Το WordPress δεν δέχτηκε το email. Δοκίμασε το δοκιμαστικό email στις Ρυθμίσεις.' => 'WordPress did not accept the email. Try the test email in Settings.',
		'Η πληρωμή σημειώνεται μόνο στην κατάσταση Δεκεμβρίου.' => 'A payment can be marked only on the December statement.',
		'Η πληρωμή έχει ήδη σημειωθεί.' => 'The payment has already been marked.',
		'Δεν υπάρχει ποσό προς πληρωμή.' => 'There is no amount to pay.',
		'Το Καθολικό δεν δέχτηκε την πληρωμή (έλεγξε την ημερομηνία).' => 'The Ledger did not accept the payment (check the date).',
		'Φτιάχτηκαν %1$d καταστάσεις. Έμειναν ως είχαν %2$d (σταλμένες ή παραλειμμένες).' => '%1$d statements made. %2$d kept as they were (sent or skipped).',
		'Στάλθηκαν %1$d. Δεν στάλθηκαν %2$d.' => '%1$d sent. %2$d not sent.',
		'Η κατάσταση παραλείφθηκε.' => 'The statement was skipped.',
		'Η κατάσταση έγινε ξανά πρόχειρο.' => 'The statement is a draft again.',
		'Η πληρωμή γράφτηκε στο Καθολικό.' => 'The payment was written to the Ledger.',
		'Μηνιαία κατάσταση αμοιβών για κάθε δικαιούχο: υπόλοιπο έναρξης, μερίδια ανά τίτλο, άλλα έσοδα και πληρωμές του Καθολικού, υπόλοιπο λήξης. Φεύγει ως email με συνημμένο PDF. Η κατάσταση Δεκεμβρίου είναι η εκκαθάριση του έτους.' => 'A monthly statement for each beneficiary: opening balance, shares per title, the Ledger\'s other income and payments, closing balance. It goes out as an email with a PDF attached. The December statement is the year-end settlement.',
		'Μήνας' => 'Month',
		'Προβολή' => 'Show',
		'Φτιάξε ή ανανέωσε τις καταστάσεις του μήνα' => 'Make or refresh the month\'s statements',
		'Φτιάξε πρόχειρα' => 'Make drafts',
		'Δεν στέλνεται τίποτα. Οι σταλμένες καταστάσεις μένουν ως έχουν.' => 'Nothing is sent. Statements already sent stay as they are.',
		'Καταστάσεις %s' => 'Statements %s',
		'Δεν υπάρχουν καταστάσεις για αυτόν τον μήνα.' => 'There are no statements for this month.',
		'Υπόλοιπο έναρξης' => 'Opening balance',
		'Καθολικό' => 'Ledger',
		'Υπόλοιπο λήξης' => 'Closing balance',
		'Έλεγχοι' => 'Checks',
		'Ενέργειες' => 'Actions',
		'Εκκαθάριση' => 'Settlement',
		'Πληρώθηκε (Καθολικό #%d)' => 'Paid (Ledger #%d)',
		'Να σταλεί η κατάσταση στον δικαιούχο; Δεν παίρνεται πίσω.' => 'Send the statement to the beneficiary? This cannot be undone.',
		'Η κατάσταση έχει ελέγχους που δεν πέρασαν. Να σταλεί παρ’ όλα αυτά; Δεν παίρνεται πίσω.' => 'The statement has checks that did not pass. Send it anyway? This cannot be undone.',
		'Αποστολή' => 'Send',
		'Παράλειψη' => 'Skip',
		'Επαναφορά σε πρόχειρο' => 'Back to draft',
		'Να γραφτεί πληρωμή %s στο Καθολικό;' => 'Write a payment of %s to the Ledger?',
		'Πληρώθηκε' => 'Paid',
		'Να σταλούν οι επιλεγμένες καταστάσεις; Δεν παίρνονται πίσω.' => 'Send the selected statements? This cannot be undone.',
		'Αποστολή επιλεγμένων' => 'Send selected',
		'Όσες έχουν έλεγχο που δεν πέρασε στέλνονται μόνο μία μία.' => 'Statements with a check that did not pass are sent only one at a time.',
		'Ρυθμίσεις καταστάσεων' => 'Statement settings',
		'Μηνιαίες καταστάσεις' => 'Monthly statements',
		'Φτιάχνονται αυτόματα κάθε 1η του μήνα για τον προηγούμενο μήνα' => 'Made automatically on the 1st of each month for the previous month',
		'Όταν το ενεργοποιείς, ο πρώτος αυτόματος μήνας είναι ο τρέχων. Παλαιότερους μήνες τους φτιάχνεις με το χέρι πιο πάνω.' => 'When you turn it on, the first automatic month is the current one. Make older months by hand above.',
		'Έλεγχος από μένα: κάθε κατάσταση περιμένει να πατήσω Αποστολή' => 'Review by me: every statement waits until I press Send',
		'Αυτόματη αποστολή: φεύγουν μόλις φτιαχτούν' => 'Automatic: they go out as soon as they are made',
		'Και στην αυτόματη αποστολή περιμένουν πάντα: οι καταστάσεις με έλεγχο που δεν πέρασε, όσοι δικαιούχοι δεν έχουν email και η εκκαθάριση του Δεκεμβρίου.' => 'Even in automatic mode these always wait: statements with a check that did not pass, beneficiaries without an email and the December settlement.',
		'Εκδότης' => 'Publisher',
		'Το όνομα στην κεφαλίδα του PDF και στο θέμα του email.' => 'The name in the PDF header and in the email subject.',
		'Όριο τεμαχίων' => 'Copies limit',
		'Πάνω από τόσα τεμάχια ενός τίτλου σε έναν μήνα, η κατάσταση κρατιέται για έλεγχο.' => 'Above this many copies of one title in a month, the statement is held for review.',
		'Χωρίς κατάσταση' => 'No statement',
		'Δικαιούχοι που δεν παίρνουν κατάσταση (π.χ. ο ίδιος ο εκδότης).' => 'Beneficiaries who get no statement (e.g. the publisher itself).',
		'Αποθήκευση' => 'Save',
		// 1.16.0: RS_Profile (titles, page, requests, «RS Δημιουργοί»).
		'αλλαγή στη σελίδα δημιουργού' => 'a change to the creator page',
		'%1$d αντίτυπα του «%2$s»' => '%1$d copies of “%2$s”',
		'[%1$s] Νέο αίτημα από %2$s' => '[%1$s] New request from %2$s',
		'Ο δημιουργός %1$s ζήτησε από το Author Portal: %2$s.' => 'The creator %1$s asked from the Author Portal: %2$s.',
		'Η φωτογραφία δεν βρέθηκε.' => 'The photo was not found.',
		'Η σελίδα σου' => 'Your page',
		'Δες τη σελίδα σου' => 'See your page',
		'Η σελίδα σου ετοιμάζεται.' => 'Your page is being prepared.',
		'Δεν έχεις ακόμη σελίδα δημιουργού. Στείλε μας το βιογραφικό σου και θα τη φτιάξουμε.' => 'You do not have a creator page yet. Send us your bio and we will make it.',
		'Δεν άλλαξε τίποτα: γράψε το νέο κείμενο, έναν σύνδεσμο, ένα σημείωμα ή πρόσθεσε φωτογραφία.' => 'Nothing changed: write the new text, a link or a note, or add a photo.',
		'Η φωτογραφία είναι μεγαλύτερη από 5 MB.' => 'The photo is larger than 5 MB.',
		'Η φωτογραφία πρέπει να είναι JPG, PNG ή WebP (έως 8000 pixel ανά πλευρά).' => 'The photo must be a JPG, PNG or WebP (up to 8000 pixels per side).',
		'Το αίτημά σου στάλθηκε στις %s και περιμένει τον εκδότη.' => 'Your request was sent on %s and is waiting for the publisher.',
		'Η σελίδα σου ενημερώθηκε στις %s.' => 'Your page was updated on %s.',
		'Το αίτημά σου της %s δεν έγινε.' => 'Your request of %s was not carried out.',
		'Αλλαγή του αιτήματος (το νέο αντικαθιστά το προηγούμενο)' => 'Change the request (the new one replaces the previous one)',
		'Ζήτησε αλλαγή ή συμπλήρωση' => 'Ask for a change or an addition',
		'Δεν αλλάζει τίποτα αμέσως: το αίτημα έρχεται σε εμάς, το ελέγχουμε και το περνάμε στη σελίδα σου.' => 'Nothing changes right away: the request comes to us, we check it and put it on your page.',
		'Βιογραφικό' => 'Bio',
		'Σύνδεσμοι (site, Instagram, Facebook κ.λπ.)' => 'Links (website, Instagram, Facebook etc.)',
		'Σύνδεσμος %d' => 'Link %d',
		'Νέα φωτογραφία (προαιρετικά, JPG, PNG ή WebP έως 5 MB)' => 'New photo (optional, JPG, PNG or WebP up to 5 MB)',
		'Σημείωμα προς τον εκδότη (προαιρετικό)' => 'Note to the publisher (optional)',
		'Οι τίτλοι σου' => 'Your titles',
		'Λήψεις ψηφιακών αρχείων' => 'Downloads of digital files',
		'Λήψεις (περίοδος)' => 'Downloads (period)',
		'Λήψεις (συνολικά)' => 'Downloads (all time)',
		'Το απέκτησαν (περίοδος)' => 'Got it (period)',
		'Το απέκτησαν (συνολικά)' => 'Got it (all time)',
		'Τελευταία λήψη' => 'Last download',
		'Σύνολο' => 'Total',
		'Λήψεις ανά μήνα' => 'Downloads per month',
		'Μετρώνται οι λήψεις από το κατάστημα. «Το απέκτησαν» = πόσες παραγγελίες (δωρεάν ή επί πληρωμή) έδωσαν το αρχείο. Αρχεία που μοιράστηκαν αλλού (π.χ. email, άλλες πλατφόρμες) δεν φαίνονται εδώ. Οι λήψεις του εκδότη δεν μετρώνται.' => 'Downloads from the shop are counted. “Got it” = how many orders (free or paid) gave the file. Files shared elsewhere (e.g. email, other platforms) do not show here. The publisher\'s own downloads do not count.',
		'Ενδιαφέρον και κριτικές' => 'Interest and reviews',
		'Προβολές σελίδας' => 'Page views',
		'Ανοίγματα δείγματος' => 'Sample opens',
		'Σε λίστες επιθυμιών' => 'On wish lists',
		'Βαθμολογία' => 'Rating',
		'Προπαραγγελίες' => 'Pre-orders',
		'%1$s παραγγελίες · κυκλοφορία %2$s' => '%1$s orders · release %2$s',
		'σύντομα' => 'soon',
		'Οι προβολές και τα ανοίγματα δείγματος αφορούν την περίοδο που διάλεξες.' => 'Page views and sample opens are for the period you chose.',
		'Τα ανοίγματα δείγματος αφορούν την περίοδο που διάλεξες.' => 'Sample opens are for the period you chose.',
		'Οι λίστες επιθυμιών και η βαθμολογία είναι σημερινές.' => 'Wish lists and ratings are as of today.',
		'Οι τελευταίες κριτικές' => 'Latest reviews',
		'%d από 5' => '%d out of 5',
		'Υλικό προώθησης' => 'Promotion kit',
		'Μοιράσου τα βιβλία σου: το εξώφυλλο, ο σύνδεσμος και ένα έτοιμο κείμενο για social. Το κείμενο μπορείς να το αλλάξεις όπως θέλεις.' => 'Share your books: the cover, the link and a ready text for social media. Change the text as you like.',
		'Σύνδεσμος βιβλίου' => 'Book link',
		'Αντιγραφή συνδέσμου' => 'Copy link',
		'Κείμενο για social' => 'Text for social media',
		'Αντιγραφή κειμένου' => 'Copy text',
		'Εξώφυλλο σε μεγάλη ανάλυση' => 'Cover in high resolution',
		'Αίτημα αντιτύπων συγγραφέα' => 'Request author copies',
		'Έχεις ήδη 3 ανοιχτά αιτήματα αντιτύπων.' => 'You already have 3 open copy requests.',
		'Διάλεξε έναν τίτλο σου και από 1 έως 500 αντίτυπα.' => 'Choose one of your titles and 1 to 500 copies.',
		'Το αίτημα έρχεται σε εμάς και επικοινωνούμε μαζί σου για τιμή και παράδοση. Δεν γίνεται παραγγελία ή πληρωμή από εδώ.' => 'The request comes to us and we contact you about price and delivery. No order or payment is made here.',
		'Αντίτυπα' => 'Copies',
		'%1$s · %2$d × %3$s' => '%1$s · %2$d × %3$s',
		'Οι καταστάσεις σου' => 'Your statements',
		'Ολοκληρώθηκε' => 'Done',
		'Δεν έγινε' => 'Not done',
		'Σε αναμονή' => 'Waiting',
		'Revenue Splitter — Δημιουργοί' => 'Revenue Splitter — Creators',
		'RS Δημιουργοί' => 'RS Creators',
		'Οι συνδέσεις αποθηκεύτηκαν.' => 'The links were saved.',
		'Οι ρόλοι αποθηκεύτηκαν.' => 'The roles were saved.',
		'Το αίτημα έκλεισε. Ο δημιουργός βλέπει την έκβαση στο portal.' => 'The request is closed. The creator sees the outcome in the portal.',
		'Τα αιτήματα των δημιουργών από το Author Portal και η σύνδεση κάθε δικαιούχου με τη σελίδα του. Οι δημιουργοί δεν αλλάζουν τίποτα μόνοι τους: εσύ περνάς την αλλαγή στη σελίδα και κλείνεις το αίτημα.' => 'Creators\' requests from the Author Portal, and each beneficiary\'s link to their page. Creators change nothing themselves: you put the change on the page and close the request.',
		'Ανοιχτά αιτήματα (%d)' => 'Open requests (%d)',
		'Αλλαγή στη σελίδα' => 'Change to the page',
		'Αντίτυπα συγγραφέα' => 'Author copies',
		'Σήμερα στη σελίδα' => 'On the page today',
		'Προτείνει' => 'Proposed',
		'Το κείμενο είναι ίδιο με τη σελίδα.' => 'The text is the same as the page.',
		'Όλο το προτεινόμενο κείμενο' => 'The whole proposed text',
		'Σύνδεσμοι:' => 'Links:',
		'Νέα φωτογραφία: άνοιξέ την, κατέβασέ την και ανέβασέ την στη σελίδα. Σβήνεται 30 ημέρες μετά το κλείσιμο του αιτήματος.' => 'New photo: open it, download it and upload it to the page. It is deleted 30 days after the request is closed.',
		'Άνοιγμα σελίδας για επεξεργασία' => 'Open the page for editing',
		'Ο δικαιούχος δεν είναι συνδεδεμένος με σελίδα δημιουργού (δες παρακάτω).' => 'The beneficiary is not linked to a creator page (see below).',
		'Σημείωμα:' => 'Note:',
		'Σχόλιο προς τον δημιουργό (προαιρετικό, το βλέπει στο portal)' => 'Comment to the creator (optional, shown in the portal)',
		'Απόρριψη' => 'Decline',
		'Σύνδεση δικαιούχων με σελίδες' => 'Beneficiaries and their pages',
		'Με τη σύνδεση, ο δημιουργός βλέπει στο portal τη σελίδα του και τις λήψεις των βιβλίων όπου είναι συγγραφέας, ακόμη κι αν το προϊόν δεν έχει δικό του split. Η «Πρόταση» είναι σελίδα με το ίδιο όνομα· αποθηκεύεται μόνο αν την επιλέξεις.' => 'With the link, the creator sees their page in the portal and the downloads of the books they wrote, even when the product has no split of its own. “Suggestion” is a page with the same name; it is saved only if you choose it.',
		'Χωρίς το Featured Creators, γράψε τη διεύθυνση της σελίδας βιογραφικού (του ίδιου site). Οι τίτλοι του δημιουργού είναι τα προϊόντα με δικό τους split που τον αναφέρει.' => 'Without Featured Creators, enter the address of the bio page (on this site). The creator\'s titles are the products whose own split names them.',
		'Σελίδα δημιουργού' => 'Creator page',
		'Πρόταση' => 'Suggestion',
		'Ή διεύθυνση σελίδας' => 'Or page address',
		'Τίτλοι' => 'Titles',
		'πρόχειρο' => 'draft',
		'Χρήση: %s' => 'Use: %s',
		'Αποθήκευση συνδέσεων' => 'Save links',
		'Ποιοι ρόλοι μετρούν ως «συγγραφέας»' => 'Which roles count as “author”',
		'Οι τίτλοι ενός δημιουργού είναι όσα προϊόντα τον έχουν σε αυτούς τους ρόλους. Προεπιλογή: οι ρόλοι του Featured Creators με schema «author».' => 'A creator\'s titles are the products that have them in these roles. Default: the Featured Creators roles with schema “author”.',
		'Αποθήκευση ρόλων' => 'Save roles',
		'Κλεισμένα αιτήματα' => 'Closed requests',
		'Αίτημα' => 'Request',
		'Σχόλιο' => 'Comment',
		// 1.18.0: RS_Production and the orOS route for creator requests.
		'Αξιολόγηση και συμφωνία' => 'Review and agreement',
		'Επιμέλεια' => 'Editing',
		'Εικονογράφηση και εξώφυλλο' => 'Illustration and cover',
		'Σελιδοποίηση' => 'Typesetting',
		'Διορθώσεις και τελικός έλεγχος' => 'Proofs and final check',
		'Παραγωγή και τύπωμα' => 'Production and printing',
		'Κυκλοφορία' => 'Release',
		'Διαβάζουμε το έργο και συμφωνούμε τους όρους της έκδοσης. Από σένα χρειάζεται το τελικό κείμενο και η υπογραφή του συμφωνητικού.' => 'We read the work and agree the terms of the edition. We need the final text and your signed agreement.',
		'Ο επιμελητής διαβάζει το κείμενο για ροή, συνέπεια και γλώσσα. Θα σου στείλουμε τις προτάσεις του για να τις δεις και να συμφωνήσουμε.' => 'The editor reads the text for flow, consistency and language. We will send you the suggestions to review and agree on.',
		'Ετοιμάζονται οι εικόνες και το εξώφυλλο. Θα δεις τα σχέδια πριν κλειδώσουν.' => 'The images and the cover are being made. You will see the drafts before they are final.',
		'Το κείμενο στήνεται στις σελίδες του βιβλίου: γραμματοσειρές, περιθώρια, κεφάλαια.' => 'The text is laid out on the book\'s pages: fonts, margins, chapters.',
		'Σου στέλνουμε τις τελικές σελίδες για έναν τελευταίο έλεγχο. Οι αλλαγές σε αυτή τη φάση είναι μόνο διορθώσεις.' => 'We send you the final pages for a last check. At this stage changes are corrections only.',
		'Το βιβλίο πηγαίνει στο τυπογραφείο ή ετοιμάζεται το ψηφιακό αρχείο. Παίρνει συνήθως λίγες εβδομάδες.' => 'The book goes to the printer, or the digital file is prepared. This usually takes a few weeks.',
		'Το βιβλίο κυκλοφορεί. Στο «Οι τίτλοι σου» θα βλέπεις από εδώ και πέρα λήψεις, ενδιαφέρον και κριτικές.' => 'The book is out. From now on «Your titles» shows its downloads, interest and reviews.',
		'Το έργο σου σε παραγωγή' => 'Your work in production',
		'νέο' => 'new',
		'Φάσεις παραγωγής' => 'Production phases',
		'Τώρα: %1$s, από %2$s.' => 'Now: %1$s, since %2$s.',
		'Αναμενόμενη κυκλοφορία: %s.' => 'Expected release: %s.',
		'Σημείωση από τον εκδότη' => 'Note from the publisher',
		'Revenue Splitter — Παραγωγή' => 'Revenue Splitter — Production',
		'RS Παραγωγή' => 'RS Production',
		'Τα κείμενα των φάσεων αποθηκεύτηκαν.' => 'The phase texts were saved.',
		'Η φάση κάθε έργου έρχεται από το orOS (πίνακας Kanban «Βιβλία»). Εδώ τη βλέπεις μόνο· την αλλάζεις στο orOS.' => 'Each work\'s phase comes from orOS (Kanban board «Βιβλία»). You only see it here; change it in orOS.',
		'Δεν έχει έρθει ακόμα λίστα από το orOS.' => 'No list has come from orOS yet.',
		'Τελευταία λίστα: %1$s · αποθηκεύτηκαν %2$d · παραλείφθηκαν %3$d' => 'Last list: %1$s · saved %2$d · skipped %3$d',
		'Φάση' => 'Phase',
		'Σημείωση' => 'Note',
		'Τι γίνεται σε κάθε φάση' => 'What happens in each phase',
		'Βήματα από το orOS' => 'Steps from orOS',
		'Οι στήλες που σημείωσες στο Kanban του orOS ως βήματα, με τη σειρά τους και την επεξήγηση που βλέπει ο δημιουργός. Τα αλλάζεις στο orOS.' => 'The columns you marked as steps in the orOS Kanban, in their order, with the explanation the creator sees. You change them in orOS.',
		'Στο κατάστημα: %s' => 'In the shop: %s',
		'Με μια ματιά' => 'At a glance',
		'Αντίτυπα που πουλήθηκαν (συνολικά)' => 'Copies sold (all time)',
		'Τρέχον απόθεμα' => 'Current stock',
		'Υπόλοιπο προς είσπραξη' => 'Balance to receive',
		'Ο δημιουργός βλέπει αυτό το κείμενο κάτω από τη φάση του έργου του. Κενό = το προεπιλεγμένο.' => 'The creator sees this text under their work\'s phase. Empty = the default.',
		'Αποθήκευση κειμένων' => 'Save texts',
		'Η ρύθμιση email αποθηκεύτηκε.' => 'The email setting was saved.',
		'Αιτήματα προς orOS' => 'Requests to orOS',
		'Το orOS παίρνει τα αιτήματα με το κλειδί του «RS Συμφωνητικά»:' => 'orOS fetches the requests with the key from «RS Contracts»:',
		'Μην στέλνεις email για νέα αιτήματα (τα παίρνει το orOS)' => 'Do not email new requests (orOS fetches them)',
		// 1.19.0: consignment in the portal, copies register.
		'Όλη η ιστορία, όχι μόνο η περίοδος του φίλτρου. Τα ποσά είναι με ΦΠΑ. Το βιβλιοπωλείο πληρώνει συνολικά ποσά. Κάθε είσπραξη μοιράζεται στα πουλημένα αντίτυπα ανάλογα με την αξία τους.' => 'All time, not only the filtered period. Amounts include VAT. The bookstore pays round sums. Each payment is shared among the sold copies in proportion to their value.',
		'Αναμενόμενο μερίδιο' => 'Expected share',
		'Δόθηκαν' => 'Given',
		'Εισπράχθηκαν' => 'Collected',
		'Επέστρεψαν' => 'Returned',
		'Οφειλόμενα' => 'Owed',
		'Πουλήθηκαν' => 'Sold',
		'Στο ράφι' => 'On the shelf',
		'Το «Αναμενόμενο μερίδιο» είναι το μερίδιό σου από τα οφειλόμενα, χωρίς ΦΠΑ. Δεν μπαίνει στο «Αποπληρωτέο υπόλοιπο»: μετράει μόνο όταν εισπραχθεί.' => 'The «Expected share» is your share of what is owed, without VAT. It is not part of the «Payable balance»: it counts only once collected.',
		'Το βιβλιοπωλείο πλήρωσε ποσό που καλύπτει μέρος αντιτύπου: το ποσό μετράει, το αντίτυπο θα μετρηθεί όταν πληρωθεί ολόκληρο.' => 'The bookstore paid an amount that covers part of a copy: the amount counts, the copy will count once it is paid in full.',
		'από %s' => 'since %s',
		'από τα οποία %1$s είσπραξη από %2$s' => 'of which %1$s received from %2$s',
		'εκκαθάριση έως %s' => 'settle by %s',
		'μέρος' => 'part',
		'RS Αντίτυπα' => 'RS Copies',
		'Revenue Splitter — Αντίτυπα' => 'Revenue Splitter — Copies',
		'Όλη η ιστορία. «Σε βιβλιοπωλεία» = αντίτυπα που δήλωσε πουλημένα το βιβλιοπωλείο, πληρωμένα ή όχι. Τα δωρεάν αντίτυπα και τα αντίτυπα του συγγραφέα δεν φέρνουν μερίδιο. Οι αγορές του συγγραφέα με συμψηφισμό φαίνονται ως «Κράτηση» στο ιστορικό συναλλαγών.' => 'All time. «Via bookstores» = copies the bookstore reported sold, paid or not. Free copies and the author\'s copies bring no share. Author purchases offset against the balance show as a «Deduction» in the transaction history.',
		'Αίτημα αντιτύπων του %s' => 'Copies request of %s',
		'Αγορά αντιτύπων: %1$d × %2$s (κίνηση αντιτύπων #%3$d)' => 'Copies bought: %1$d × %2$s (copies movement #%3$d)',
		'Αγορά από τον συγγραφέα' => 'Bought by the author',
		'Αναίρεση' => 'Undo',
		'Αναίρεση της κίνησης; Το απόθεμα και η κράτηση επανέρχονται.' => 'Undo this movement? The stock and the deduction are put back.',
		'Αντίτυπα συγγραφέα από συμβόλαιο (δωρεάν)' => 'Author copies per contract (free)',
		'Απόθεμα' => 'Stock',
		'Γράψε την τιμή ανά αντίτυπο της αγοράς.' => 'Enter the unit price of the purchase.',
		'Διάλεξε πώς πληρώνεται η αγορά: συμψηφισμός με το υπόλοιπο ή χωριστή πληρωμή.' => 'Choose how the purchase is paid: offset against the balance or paid separately.',
		'Διάλεξε τίτλο.' => 'Choose a title.',
		'Διάλεξε τον δικαιούχο (συγγραφέα).' => 'Choose the beneficiary (author).',
		'Διάλεξε τύπο κίνησης.' => 'Choose a movement type.',
		'Δικαιούχος (συγγραφέας)' => 'Beneficiary (author)',
		'Είδος παραλήπτη' => 'Recipient kind',
		'Επιστροφή' => 'Return',
		'Επιστροφή στην αποθήκη' => 'Return to the warehouse',
		'Η κίνηση #%d αναιρέθηκε.' => 'Movement #%d was undone.',
		'Η κίνηση #%d καταχωρήθηκε.' => 'Movement #%d was recorded.',
		'Η κίνηση έχει ήδη αναιρεθεί.' => 'The movement is already undone.',
		'Η κίνηση δεν βρέθηκε.' => 'Movement not found.',
		'Ιδιώτης (ο δημιουργός βλέπει «ιδιώτης»)' => 'Private person (the creator sees «private person»)',
		'Κάθε αντίτυπο που βγαίνει από την αποθήκη χωρίς να είναι πώληση του e-shop ή παρακαταθήκη. Δεν φτιάχνει παραγγελίες. Όταν ο τίτλος έχει ενεργό απόθεμα WooCommerce, η κίνηση το αλλάζει και η «Αναίρεση» το επαναφέρει.' => 'Every copy that leaves the warehouse without being an e-shop sale or a consignment. No orders are made. When the title manages WooCommerce stock, the movement changes it and «Undo» puts it back.',
		'Καμία κίνηση ακόμα.' => 'No movements yet.',
		'Κατάθεση' => 'Deposit',
		'Κινήσεις' => 'Movements',
		'Κινήσεις αντιτύπων εκτός πωλήσεων' => 'Copies movements outside sales',
		'Κριτική / Τύπος' => 'Review / press',
		'Μέσο / Τύπος (ο δημιουργός βλέπει το όνομα)' => 'Media / press (the creator sees the name)',
		'Μόνο για «Αγορά από τον συγγραφέα». Αν η αγορά έγινε από το e-shop, μην την καταχωρήσεις εδώ.' => 'Only for «Bought by the author». If the purchase was made in the e-shop, do not record it here.',
		'Μόνο για αντίτυπα και αγορά του συγγραφέα.' => 'Only for the author\'s copies and purchases.',
		'Νέα κίνηση' => 'New movement',
		'Νόμιμη κατάθεση' => 'Legal deposit',
		'Παραλήπτης' => 'Recipient',
		'Παραλήπτης (προαιρετικό)' => 'Recipient (optional)',
		'Πληρώθηκε χωριστά (χωρίς αλλαγή στο υπόλοιπο)' => 'Paid separately (no balance change)',
		'Πορεία αντιτύπων' => 'Where the copies went',
		'Στον συγγραφέα' => 'To the author',
		'Σε φορείς (νόμιμη κατάθεση)' => 'To bodies (legal deposit)',
		'Προώθηση / Τύπος' => 'Promotion / press',
		'Σύνολο εκτός ποσοστών' => 'Total outside the percentages',
		'φορέας' => 'body',
		'Φορέας, π.χ. Εθνική Βιβλιοθήκη (ο δημιουργός βλέπει το όνομα)' => 'Body, e.g. National Library (the creator sees the name)',
		'Από την αρχή μέτρησης των πωλήσεων. «Σε βιβλιοπωλεία» = αντίτυπα που δήλωσε πουλημένα το βιβλιοπωλείο, πληρωμένα ή όχι. Τα αντίτυπα στον συγγραφέα, σε φορείς (π.χ. νόμιμη κατάθεση στην Εθνική Βιβλιοθήκη) και για προώθηση / Τύπο δεν μετράνε στα ποσοστά και αφαιρούνται από το στοκ. Οι αγορές του συγγραφέα με συμψηφισμό φαίνονται ως «Κράτηση» στο ιστορικό συναλλαγών.' => 'Since sales are counted. «Via bookstores» = copies the bookstore reported sold, paid or not. Copies to the author, to bodies (e.g. legal deposit at the National Library) and for promotion / press do not count in the percentages and leave the stock. Author purchases offset against the balance show as a «Deduction» in the transaction history.',
		'Πουλήθηκαν σε βιβλιοπωλεία' => 'Sold via bookstores',
		'Πουλήθηκαν στο e-shop' => 'Sold in the e-shop',
		'Προσοχή: ο δικαιούχος έχει παραγγελία του ίδιου τίτλου στο e-shop τις τελευταίες %2$d ημέρες (%1$s). Αν είναι η ίδια αγορά, μην την καταχωρήσεις εδώ, για να μη μετρηθεί δύο φορές.' => 'Warning: the beneficiary has an e-shop order of the same title in the last %2$d days (%1$s). If it is the same purchase, do not record it here, so it is not counted twice.',
		'Προσοχή: το απόθεμα θα γίνει αρνητικό.' => 'Warning: the stock will go below zero.',
		'Προώθηση' => 'Promotion',
		'Προώθηση / δώρο' => 'Promotion / gift',
		'Σε παρακαταθήκη' => 'On consignment',
		'Συμψηφισμός με το υπόλοιπο (Κράτηση στο μητρώο)' => 'Offset against the balance (a Ledger deduction)',
		'Τα αντίτυπα πρέπει να είναι από 1 έως 9999.' => 'Copies must be from 1 to 9999.',
		'Τιμή ανά αντίτυπο' => 'Unit price',
		'Το αίτημα αντιτύπων σημειώθηκε ως ολοκληρωμένο. Έλεγξε την κίνηση παρακάτω και πάτησε «Καταχώριση» αν τα αντίτυπα δόθηκαν.' => 'The copies request was marked done. Check the movement below and press «Record» if the copies were given.',
		'Το μητρώο έχει φτάσει το όριο των 5.000 κινήσεων.' => 'The register has reached its limit of 5,000 movements.',
		'Του συγγραφέα' => 'The author\'s',
		'Φθαρμένα' => 'Damaged',
		'Φθαρμένα / καταστροφή' => 'Damaged / destroyed',
		'αγορά' => 'bought',
		'αναιρέθηκε' => 'undone',
		'δωρεάν' => 'free',
		'ιδιώτης' => 'private person',
		'μέσο' => 'media',
		'συγγραφέας' => 'author',
		'συμψηφισμός' => 'offset',
		'χωρίς αλλαγή' => 'no change',
		'χωριστά' => 'separately',
		'— Διάλεξε —' => '— Choose —',
		'— Πληρωμή —' => '— Payment —',
		'Είσπραξη από %s. Το μερίδιό σου περιλαμβάνεται ήδη στα μερίδια από πωλήσεις.' => 'Received from %s. Your share is already included in the sales shares.',
		'Είσπραξη παρακαταθήκης' => 'Consignment receipt',
		'Βιβλιοπωλείο' => 'Bookstore',
		// 1.22.0 privacy.
		'Revenue Splitter: δικαιούχοι' => 'Revenue Splitter: beneficiaries',
		'Revenue Splitter: τα συμβόλαια, οι εγγραφές καθολικού, οι μηνιαίες καταστάσεις, τα έγγραφα (τίτλοι κτήσης, αποδείξεις) και το email του δικαιούχου κρατήθηκαν ως συμβατικά και λογιστικά αρχεία (ΓΚΠΔ άρθρο 17 παρ. 3 β και ε, φορολογική διατήρηση). Τα κλειστά αιτήματα προφίλ και ανανέωσης σβήστηκαν· τα ανοιχτά μένουν μέχρι να κλείσουν.' => 'Revenue Splitter: the beneficiary\'s contracts, ledger entries, monthly statements, documents (τίτλοι κτήσης, receipts) and e-mail were kept as contract and accounting records (GDPR art. 17(3)(b) and (e), tax retention). Closed profile and renewal requests were deleted; open ones stay until they are closed.',
		'Όνομα' => 'Name',
		'Όχι' => 'No',
		'Ναι' => 'Yes',
		'Αιτήματα ανανέωσης' => 'Renewal requests',
		'Αιτήματα προφίλ' => 'Profile requests',
		'Απάντηση' => 'Reply',
		'Από τους πελάτες το plugin δεν κρατά δικά του δεδομένα· διαβάζει μόνο τις παραγγελίες του WooCommerce για να βγάλει τα σύνολα πωλήσεων.' => 'The plugin keeps no customer data of its own; it only reads WooCommerce\'s orders to work out sales totals.',
		'Για τους δικαιούχους (συγγραφείς, μεταφραστές, συνεργάτες) κρατάμε το όνομα, το email, τα συμβόλαια, τις εγγραφές καθολικού και τις μηνιαίες καταστάσεις, για να υπολογίζουμε και να πληρώνουμε το μερίδιό τους από τις πωλήσεις. Αυτά είναι συμβατικά και λογιστικά αρχεία και κρατιούνται όσο ορίζει η φορολογική νομοθεσία.' => 'For beneficiaries (authors, translators, partners) we keep the name, e-mail, contracts, ledger entries and monthly statements, to work out and pay their share of sales. These are contract and accounting records and are kept as long as tax law requires.',
		'Κλειδί Author Portal' => 'Author Portal key',
		'Προς' => 'To',
		'Στο Author Portal το κλειδί πρόσβασης κρατιέται μόνο ως κρυπτογραφημένο αποτύπωμα. Τα αιτήματα αλλαγής προφίλ (βιογραφικό, σύνδεσμοι, φωτογραφία) σβήνονται 12 μήνες αφού κλείσουν και η φωτογραφία 30 ημέρες αφού κλείσει το αίτημα. Τα κλειστά αιτήματα ανανέωσης συμβολαίου σβήνονται όταν ο δικαιούχος ζητήσει διαγραφή των δεδομένων του. Για τα όρια αιτημάτων η διεύθυνση IP κρατιέται για λίγο μόνο ως κρυπτογραφημένο αποτύπωμα.' => 'In the Author Portal the access key is kept only as a hash. Profile change requests (bio, links, photo) are deleted 12 months after they close, and the photo 30 days after the request closes. Closed contract renewal requests are deleted when the beneficiary asks for their data to be erased. For request limits the IP address is kept briefly, only as a hash.',
		'Συμβόλαια' => 'Contracts',
		'Σύνδεσμοι' => 'Links',
		// 1.23.0 «Εκτός ποσοστών».
		'Αγορά αντιτύπων από τον συγγραφέα' => 'Author buying copies',
		'Εσωτερική πώληση / προσωπικό' => 'Internal / staff sale',
		'Δώρο που αποστέλλεται' => 'Gift that is shipped',
		'Άλλο' => 'Other',
		'Η παραγγελία δεν βρέθηκε.' => 'Order not found.',
		'Η παραγγελία δεν έχει γραμμές προϊόντων.' => 'The order has no product lines.',
		'Η γραμμή %d δεν είναι γραμμή προϊόντος αυτής της παραγγελίας.' => 'Line %d is not a product line of this order.',
		'Διάλεξε ολόκληρη την παραγγελία ή τις γραμμές που μένουν εκτός ποσοστών.' => 'Choose the whole order or the lines left out of the split.',
		'Διάλεξε αιτία: αγορά από τον συγγραφέα, εσωτερική πώληση, δώρο ή άλλο.' => 'Choose a reason: author buying copies, internal sale, gift or other.',
		'Ο δικαιούχος δεν υπάρχει στο Revenue Splitter.' => 'This beneficiary does not exist in Revenue Splitter.',
		'Revenue Splitter: η παραγγελία μετράει ξανά κανονικά στα ποσοστά.' => 'Revenue Splitter: the order counts in the split again.',
		'Revenue Splitter: εκτός ποσοστών (%1$s): %2$s%3$s.' => 'Revenue Splitter: out of the split (%1$s): %2$s%3$s.',
		'Παραγγελία #%s' => 'Order #%s',
		'Revenue Splitter: η κίνηση αντιτύπων δεν καταχωρήθηκε: ' => 'Revenue Splitter: the copies movement was not recorded: ',
		'Revenue Splitter: κίνηση αντιτύπων #%1$d (αγορά από τον συγγραφέα, %2$d αντίτυπα). Το απόθεμα το κινεί η παραγγελία.' => 'Revenue Splitter: copies movement #%1$d (author purchase, %2$d copies). The order moves the stock.',
		'Revenue Splitter: η κίνηση αντιτύπων #%1$d (%2$d αντίτυπα) αναιρέθηκε.' => 'Revenue Splitter: copies movement #%1$d (%2$d copies) was undone.',
		'Εκτός ποσοστών' => 'Out of the split',
		'κίνηση αντιτύπων #%d' => 'copies movement #%d',
		'Revenue Splitter: εκτός ποσοστών' => 'Revenue Splitter: out of the split',
		'Γραμμές εκτός ποσοστών δεν πιστώνονται σε κανέναν δικαιούχο. Το απόθεμα κινείται κανονικά από την παραγγελία.' => 'Lines out of the split are credited to no beneficiary. The order moves the stock as usual.',
		'Κανονικά στα ποσοστά' => 'Counts in the split',
		'Ολόκληρη η παραγγελία εκτός ποσοστών' => 'Whole order out of the split',
		'Μόνο οι γραμμές:' => 'Only these lines:',
		'Αιτία' => 'Reason',
		'Δικαιούχος (αγορά από τον συγγραφέα)' => 'Beneficiary (author purchase)',
		'Όταν η παραγγελία πληρωθεί, καταχωρείται αυτόματα κίνηση «Αγορά από τον συγγραφέα» στο μητρώο αντιτύπων, χωρίς δεύτερη αλλαγή αποθέματος.' => 'When the order is paid, an «Author purchase» movement is recorded in the copies register by itself, with no second stock change.',
		'Ιστορικό' => 'History',
		'Η κίνηση ανήκει στην παραγγελία #%d: άλλαξε το «Εκτός ποσοστών» ή την κατάσταση της παραγγελίας.' => 'The movement belongs to order #%d: change «Out of the split» or the order\'s status instead.',
		'από την παραγγελία' => 'by the order',
		'παραγγελία #%d' => 'order #%d',
		'Πωλήσεις που δεν πιστώνονται σε κανέναν δικαιούχο (π.χ. αγορά αντιτύπων από τον συγγραφέα). Δεν μπαίνουν στα σύνολα και στα μερίδια παραπάνω· μαζί με αυτά συμφωνούν με τις πωλήσεις του WooCommerce.' => 'Sales credited to no beneficiary (e.g. an author buying copies). They are not in the totals and shares above; together with them they match WooCommerce\'s sales.',
		'Παραγγελία' => 'Order',

		// --- 1.24.0: «Γρήγορες ερωτήσεις» (RS_Quick_Answers) + order channel box ---
		'Revenue Splitter: κανάλι πώλησης' => 'Revenue Splitter: sales channel',
		'Για παραγγελίες που περνάς με το χέρι, π.χ. πωλήσεις σε έκθεση. Μετράει στο «Ανά κανάλι» και στις «Γρήγορες ερωτήσεις» του Author Portal. Δεν αλλάζει ποσά ή απόθεμα.' => 'For orders you enter by hand, e.g. sales at a book fair. It counts in «By channel» and in the Author Portal\'s «Quick questions». It changes no amounts or stock.',
		'Προεπιλογή (%s)' => 'Default (%s)',
		'Revenue Splitter: κανάλι πώλησης %1$s → %2$s.' => 'Revenue Splitter: sales channel %1$s → %2$s.',
		'Πακέτο #%d' => 'Bundle #%d',
		'Πόσα μου οφείλονται αυτή τη στιγμή;' => 'How much am I owed right now?',
		'Τι δικαιούμαι από κάθε τίτλο μου;' => 'What do I get from each of my titles?',
		'Πόσα έβγαλα αυτόν τον μήνα;' => 'How much did I earn this month?',
		'Πόσα έσοδα έχω εκτός τίτλων;' => 'How much income do I have outside my titles?',
		'Πότε πληρώθηκα τελευταία;' => 'When was I last paid?',
		'Τι κρατήσεις έχουν γίνει;' => 'What deductions have been made?',
		'Πόσα αντίτυπα πουλήθηκαν;' => 'How many copies were sold?',
		'Πόσα πουλήθηκαν σε βιβλιοπωλεία;' => 'How many were sold through bookstores?',
		'Πόσα πουλήθηκαν σε εκθέσεις;' => 'How many were sold at book fairs?',
		'Πόσα δόθηκαν με εκπτωτικό κουπόνι;' => 'How many went out with a discount coupon?',
		'Πόσα δόθηκαν μέσα σε πακέτο (bundle);' => 'How many went out in a bundle?',
		'Πόσο στοκ έχει μείνει;' => 'How much stock is left?',
		'Πήγαν αντίτυπα στην Εθνική Βιβλιοθήκη (νόμιμη κατάθεση);' => 'Did copies go to the National Library (legal deposit)?',
		'Πόσα αντίτυπα πήρα εγώ;' => 'How many copies did I get?',
		'Πόσα δόθηκαν δωρεάν για προώθηση ή στον Τύπο;' => 'How many were given free for promotion or to the press?',
		'Σε ποιο στάδιο είναι το βιβλίο μου;' => 'What stage is my book at?',
		'Πότε λήγει το συμφωνητικό μου;' => 'When does my contract end?',
		'Χρήματα' => 'Money',
		'Πωλήσεις' => 'Sales',
		'Αντίτυπα και στοκ' => 'Copies and stock',
		'Το βιβλίο σου' => 'Your book',
		'Γρήγορες ερωτήσεις (Author Portal)' => 'Quick questions (Author Portal)',
		'Έτοιμες ερωτήσεις με απάντηση μιας γραμμής από τα δεδομένα του δικαιούχου, πάνω στο portal. Οι απαντήσεις βγαίνουν μέσα στο site, χωρίς AI και χωρίς αποστολή δεδομένων. Μια ερώτηση χωρίς δεδομένα (π.χ. χωρίς Trade Accounts ή χωρίς κανάλι έκθεσης) δεν εμφανίζεται.' => 'Ready questions with a one-line answer from the beneficiary\'s own data, at the top of the portal. The answers are worked out on the site, with no AI and nothing sent anywhere. A question without data (e.g. without Trade Accounts or without a fair channel) is not shown.',
		'Κανάλια που μετράνε ως εκθέσεις' => 'Channels that count as book fairs',
		'Πρόσθεσε πρώτα ένα κανάλι, π.χ. «Έκθεση βιβλίου», στα «Κανάλια πώλησης» και διάλεξέ το στις παραγγελίες της έκθεσης (πλαίσιο «Revenue Splitter: κανάλι πώλησης» στην παραγγελία).' => 'First add a channel, e.g. «Book fair», to «Sales channels» and pick it on the fair\'s orders (box «Revenue Splitter: sales channel» in the order).',
		'«%1$s»: %2$s' => '«%1$s»: %2$s',
		'1 αντίτυπο' => '1 copy',
		'%s αντίτυπα' => '%s copies',
		'Το υπόλοιπο προς είσπραξη είναι %s.' => 'Your balance to receive is %s.',
		'Μερίδια από πωλήσεις %1$s + έσοδα εκτός πωλήσεων %2$s − κρατήσεις %3$s − πληρωμές που έλαβες %4$s.' => 'Shares from sales %1$s + other income %2$s − deductions %3$s − payments you received %4$s.',
		'%1$s (%2$s, ποσοστό %3$s%%).' => '%1$s (%2$s, share %3$s%%).',
		'καμία πώληση ακόμη (ποσοστό %s%%).' => 'no sales yet (share %s%%).',
		'%1$s από πωλήσεις: %2$s.' => '%1$s from sales: %2$s.',
		'%1$s (%2$s).' => '%1$s (%2$s).',
		'Αυτόν τον μήνα το μερίδιό σου από πωλήσεις είναι %s.' => 'This month your share from sales is %s.',
		'Δεν έχει καταγραφεί κανένα έσοδο εκτός πωλήσεων.' => 'No income outside sales has been recorded.',
		'Συνολικά %1$s (εγγραφές: %2$s). Οι πιο πρόσφατες:' => 'In total %1$s (entries: %2$s). The latest:',
		'Δεν έχει καταγραφεί ακόμη πληρωμή προς εσένα.' => 'No payment to you has been recorded yet.',
		'Η τελευταία πληρωμή ήταν στις %1$s, %2$s.' => 'The last payment was on %1$s, %2$s.',
		'Συνολικά έχεις λάβει %1$s (πληρωμές: %2$s).' => 'In total you have received %1$s (payments: %2$s).',
		'Κανένα αντίτυπο μέχρι σήμερα.' => 'No copies so far.',
		'Δεν έχει γίνει καμία κράτηση.' => 'No deduction has been made.',
		'%1$s από παρακαταθήκη και %2$s χονδρικά.' => '%1$s from consignment and %2$s wholesale.',
		'Τώρα σε παρακαταθήκη: %s.' => 'Now on consignment: %s.',
		'%1$s με έκπτωση κουπονιού, %2$s δωρεάν με κουπόνι.' => '%1$s with a coupon discount, %2$s free with a coupon.',
		'διαθέσιμο (χωρίς μέτρηση αποθέματος).' => 'available (stock not tracked).',
		'εξαντλημένο.' => 'out of stock.',
		'στις %s' => 'on %s',
		'δεν έχει καταγραφεί νόμιμη κατάθεση ακόμη.' => 'no legal deposit recorded yet.',
		'ναι, %s.' => 'yes, %s.',
		'%1$s δωρεάν από το συμβόλαιο, %2$s αγορά.' => '%1$s free under the contract, %2$s bought.',
		'%1$s για προώθηση, %2$s στον Τύπο, %3$s δωρεάν από το e-shop.' => '%1$s for promotion, %2$s to the press, %3$s free from the e-shop.',
		'%1$s, από %2$s.' => '%1$s, since %2$s.',
		'σε ισχύ, αορίστου χρόνου.' => 'in force, open-ended.',
		'έληξε στις %s.' => 'ended on %s.',
		'λήγει στις %1$s (σε %2$s ημέρες).' => 'ends on %1$s (in %2$s days).',
		'Γρήγορες ερωτήσεις' => 'Quick questions',
		'Τι θέλεις να μάθεις;' => 'What do you want to know?',
		'Τι θέλεις να μάθεις; π.χ. στοκ, Εθνική Βιβλιοθήκη' => 'What do you want to know? e.g. stock, National Library',
		'Όλοι οι τίτλοι' => 'All titles',
		'Καμία ερώτηση δεν ταιριάζει. Δοκίμασε άλλη λέξη ή δες τους πίνακες πιο κάτω.' => 'No question matches. Try another word or see the tables below.',
		'Λεπτομέρειες πιο κάτω' => 'Details below',
		'Οι απαντήσεις μετρούν από %s, την αρχή καταγραφής των πωλήσεων, και βγαίνουν από τα ίδια στοιχεία με τους πίνακες της σελίδας.' => 'The answers count from %s, when sales recording started, and come from the same data as the tables on this page.',
		'Οι απαντήσεις μετρούν από την αρχή καταγραφής των πωλήσεων και βγαίνουν από τα ίδια στοιχεία με τους πίνακες της σελίδας.' => 'The answers count from when sales recording started and come from the same data as the tables on this page.',
		// 1.27.0: «Υπολογισμός με άλλο συντελεστή %».
		'Κράτηση εκδότριας για τη φορολογική της επιβάρυνση, επειδή για την αμοιβή δεν εκδίδεται παραστατικό' => 'Kept by the publisher for its own tax cost, because no invoice or receipt is issued for the fee',
		'Κράτηση εκδότριας (συντελεστής %s)' => 'Publisher\'s withholding (rate %s)',
		'Υπολογισμός με άλλο συντελεστή %' => 'Calculation with another rate %',
		'Για δικαιούχο που πληρώνεται χωρίς παραστατικό: το μερίδιό του υπολογίζεται όπως πάντα, και η διαφορά από τον υπολογισμό με τον συντελεστή που γράφεις εδώ κρατιέται ως ξεχωριστή γραμμή «Κράτηση εκδότριας», με την αιτιολογία που βλέπει ο δημιουργός. Ισχύει για πωλήσεις από την ημερομηνία έναρξης και μόνο όταν ο συντελεστής είναι μεγαλύτερος από τον ΦΠΑ του προϊόντος. Ο ΦΠΑ των προϊόντων, οι παραγγελίες και οι άλλοι δικαιούχοι δεν αλλάζουν. Κενό = όπως πριν.' => 'For a beneficiary paid without an invoice or receipt: the share is computed as always, and the difference to the same share computed with the rate written here is kept as its own line «Publisher\'s withholding», with the reason the creator sees. It applies to sales from the start date, and only when the rate is higher than the product\'s VAT. Product VAT, orders and other beneficiaries do not change. Empty = as before.',
		'Συντελεστής %' => 'Rate %',
		'Ισχύει από' => 'Applies from',
		'Αιτιολογία (τη βλέπει ο δημιουργός)' => 'Reason (the creator sees it)',
		'Υπολογισμός με άλλο συντελεστή: χρειάζεται συντελεστής 0–100 και ημερομηνία έναρξης (%s). Η προηγούμενη ρύθμιση έμεινε.' => 'Calculation with another rate: a rate of 0–100 and a start date are needed (%s). The previous setting was kept.',
		'Μη έγκυρο blob «Υπολογισμός με άλλο συντελεστή %».' => 'Invalid «Calculation with another rate %» blob.',
		'%1$s: −%2$s. %3$s.' => '%1$s: −%2$s. %3$s.',
		// 1.28.0: documents («RS Έγγραφα», «Τα έγγραφά σου»).
		'Revenue Splitter — Έγγραφα' => 'Revenue Splitter — Documents',
		'RS Έγγραφα' => 'RS Documents',
		'Τα έγγραφά σου' => 'Your documents',
		'Τα έγγραφά σου (%d)' => 'Your documents (%d)',
		'Απόδειξη' => 'Receipt',
		'Τίτλοι κτήσης, αποδείξεις πληρωμών και άλλα έγγραφα του εκδότη για εσένα. Ανοίγουν μόνο από εδώ.' => 'Acquisition titles, payment receipts and other documents from the publisher for you. They open only from here.',
		'Τίτλος κτήσης' => 'Acquisition title (τίτλος κτήσης)',
		'Απόδειξη πληρωμής' => 'Payment receipt',
		'Έγγραφο' => 'Document',
		'Έγγραφα' => 'Documents',
		'Προστέθηκε' => 'Added',
		'Άγνωστος δικαιούχος: το όνομα πρέπει να είναι ακριβώς όπως στους καταμερισμούς.' => 'Unknown beneficiary: the name must be exactly as in the splits.',
		'Ο τύπος είναι titlos, apodeixi ή other.' => 'The type is titlos, apodeixi or other.',
		'Η ημερομηνία είναι YYYY-MM-DD.' => 'The date is YYYY-MM-DD.',
		'Το αρχείο λείπει ή είναι πάνω από 10 MB.' => 'The file is missing or larger than 10 MB.',
		'Δεκτά μόνο PDF, JPG και PNG.' => 'Only PDF, JPG and PNG are accepted.',
		'Δεκτά μόνο PDF, JPG και PNG, έως 10 MB.' => 'Only PDF, JPG and PNG, up to 10 MB.',
		'Το ίδιο αρχείο υπάρχει ήδη για αυτόν τον δικαιούχο.' => 'The same file already exists for this beneficiary.',
		'Δεν φτιάχτηκε ο ιδιωτικός φάκελος των εγγράφων.' => 'The private documents folder could not be made.',
		'Το αρχείο δεν γράφτηκε.' => 'The file was not written.',
		'Το έγγραφο δεν βρέθηκε.' => 'The document was not found.',
		'Ο server δεν έχει ZipArchive: ανέβασε τα έγγραφα ένα ένα ή με το ability.' => 'The server has no ZipArchive: upload the documents one by one or with the ability.',
		'Το ZIP δεν ανοίγει.' => 'The ZIP does not open.',
		'Το ZIP έχει πάνω από 300 αρχεία.' => 'The ZIP has more than 300 files.',
		'Το ZIP είναι πάνω από 200 MB όταν ανοίξει.' => 'The ZIP is larger than 200 MB when opened.',
		'Λείπει το manifest.csv από το ZIP.' => 'manifest.csv is missing from the ZIP.',
		'Το manifest.csv δεν έχει στήλη %s.' => 'manifest.csv has no %s column.',
		'Γραμμή %1$d: δεν βρέθηκε το αρχείο %2$s.' => 'Line %1$d: file %2$s not found.',
		'Γραμμή %1$d: %2$s' => 'Line %1$d: %2$s',
		'Δεν ανέβηκε αρχείο (ή είναι μεγαλύτερο από όσο δέχεται ο server).' => 'No file was uploaded (or it is larger than the server accepts).',
		'Δεν ανέβηκε αρχείο.' => 'No file was uploaded.',
		'Το αρχείο αντικαταστάθηκε. Δεν στάλθηκε email.' => 'The file was replaced. No e-mail was sent.',
		'Έλεγχος: %1$d από %2$d γραμμές είναι εντάξει. Δεν γράφτηκε τίποτα.' => 'Check: %1$d of %2$d lines are fine. Nothing was written.',
		'Μπήκαν %1$d από %2$d έγγραφα, χωρίς email.' => '%1$d of %2$d documents were added, without e-mails.',
		'Το έγγραφο σβήστηκε.' => 'The document was deleted.',
		'Η λειτουργία δοκιμής είναι ανοιχτή: κλείσ\' την πρώτα.' => 'Test mode is on: turn it off first.',
		'Συγκεντρωτικά email: %d.' => 'Summary e-mails: %d.',
		'Το έγγραφο μπήκε στο portal, χωρίς email.' => 'The document is in the portal, without an e-mail.',
		'Το έγγραφο μπήκε στο portal και στάλθηκε email στον δικαιούχο.' => 'The document is in the portal and the beneficiary was e-mailed.',
		'Το έγγραφο μπήκε στο portal. Λειτουργία δοκιμής: το email πήγε μόνο στη διεύθυνση δοκιμής και του δικαιούχου μένει εκκρεμές.' => 'The document is in the portal. Test mode: the e-mail went only to the test address and the beneficiary\'s stays pending.',
		'Το έγγραφο μπήκε στο portal, αλλά ο δικαιούχος δεν έχει email.' => 'The document is in the portal, but the beneficiary has no e-mail.',
		'Το έγγραφο μπήκε στο portal, αλλά το WordPress δεν δέχτηκε το email.' => 'The document is in the portal, but WordPress did not accept the e-mail.',
		'Το έγγραφο μπήκε στο portal, αλλά δεν υπάρχει διεύθυνση δοκιμής.' => 'The document is in the portal, but there is no test address.',
		'Στάλθηκε.' => 'Sent.',
		'Στάλθηκε στη διεύθυνση δοκιμής.' => 'Sent to the test address.',
		'Έχει ήδη σταλεί: δεν ξαναστέλνεται.' => 'Already sent: it is not sent again.',
		'Δεν υπάρχουν έγγραφα.' => 'There are no documents.',
		'Δεν υπάρχει διεύθυνση δοκιμής.' => 'There is no test address.',
		'Το WordPress δεν δέχτηκε το email.' => 'WordPress did not accept the e-mail.',
		'Τίτλοι κτήσης, αποδείξεις πληρωμών και άλλα έγγραφα για κάθε δικαιούχο. Ο δικαιούχος τα βλέπει στο portal, στην ενότητα «Τα έγγραφά σου», και μόνο τα δικά του. Τα αρχεία μένουν σε ιδιωτικό φάκελο και δεν ανοίγουν από δημόσιο link.' => 'Acquisition titles, payment receipts and other documents for each beneficiary. The beneficiary sees them in the portal, under «Your documents», and only their own. The files stay in a private folder and never open from a public link.',
		'Λειτουργία δοκιμής: όλα τα email πηγαίνουν μόνο στο %s. Οι δικαιούχοι δεν λαμβάνουν τίποτα.' => 'Test mode: every e-mail goes only to %s. Beneficiaries receive nothing.',
		'Ο φάκελος των εγγράφων ανοίγει από τον browser (ο server αγνοεί το .htaccess, π.χ. nginx). Τα ονόματα των αρχείων δεν μαντεύονται, αλλά ζήτα από τον host να κλείσει τον φάκελο uploads/noxpress-rs-docs-*.' => 'The documents folder opens from the browser (the server ignores .htaccess, e.g. nginx). File names cannot be guessed, but ask the host to close the folder uploads/noxpress-rs-docs-*.',
		'Δεν βρέθηκε σελίδα με το [author_portal]: τα email δεν έχουν σωστό link. Διάλεξε τη σελίδα στις ρυθμίσεις.' => 'No page with [author_portal] was found: the e-mails have no correct link. Choose the page in the settings.',
		'Αντικατάσταση αρχείου' => 'Replace file',
		'Νέο έγγραφο' => 'New document',
		'χωρίς email' => 'no e-mail',
		'Ποσό (προαιρετικό)' => 'Amount (optional)',
		'Τίτλος (προαιρετικός)' => 'Title (optional)',
		'π.χ. Τίτλος κτήσης 2025' => 'e.g. Τίτλος κτήσης 2025',
		'Στείλε email στον δικαιούχο (μία φορά, με link σύνδεσης 72 ωρών)' => 'E-mail the beneficiary (once, with a 72-hour login link)',
		'PDF, JPG ή PNG, έως 10 MB.' => 'PDF, JPG or PNG, up to 10 MB.',
		'Αντικατάσταση' => 'Replace',
		'Ανέβασμα' => 'Upload',
		'Μαζική εισαγωγή (παλιά έγγραφα)' => 'Bulk import (past documents)',
		'Ένα ZIP με τα αρχεία και ένα manifest.csv με στήλες beneficiary,type,date,amount,label,file (type: titlos, apodeixi ή other· date: YYYY-MM-DD). Δεν στέλνεται κανένα email· μετά στέλνεις ένα συγκεντρωτικό ανά δικαιούχο.' => 'A ZIP with the files and a manifest.csv with the columns beneficiary,type,date,amount,label,file (type: titlos, apodeixi or other; date: YYYY-MM-DD). No e-mail is sent; afterwards you send one summary per beneficiary.',
		'Μόνο έλεγχος' => 'Check only',
		'Εισαγωγή' => 'Import',
		'%d έγγραφα περιμένουν το email τους.' => '%d documents wait for their e-mail.',
		'Στείλε τα εκκρεμή' => 'Send the pending ones',
		'Συγκεντρωτικό email ανά δικαιούχο' => 'Summary e-mail per beneficiary',
		'Συγκεντρωτικό' => 'Summary',
		'Δεν υπάρχουν έγγραφα ακόμη.' => 'No documents yet.',
		'Στείλε συγκεντρωτικό' => 'Send summary',
		'Συγκεντρωτικό σε όλους όσους δεν το πήραν' => 'Summary to everyone who has not had it',
		'Ένα email ανά δικαιούχο, μία φορά. Μετά από αυτό, τα έγγραφα που υπάρχουν ήδη δεν ξαναστέλνονται.' => 'One e-mail per beneficiary, once. After it, the documents already there are never sent again.',
		'Όλα τα έγγραφα' => 'All documents',
		'με το συγκεντρωτικό' => 'with the summary',
		'στάλθηκε' => 'sent',
		'εκκρεμεί' => 'pending',
		'Στείλε email' => 'Send e-mail',
		'Να σβηστεί το έγγραφο;' => 'Delete the document?',
		'Λειτουργία δοκιμής (όλα τα email μόνο στη διεύθυνση δοκιμής)' => 'Test mode (every e-mail only to the test address)',
		'Διεύθυνση δοκιμής (κενό = το email διαχειριστή του site)' => 'Test address (empty = the site\'s admin e-mail)',
		'Σελίδα του portal (για τα links των email)' => 'Portal page (for the links in e-mails)',
		'Αυτόματα (η σελίδα με το [author_portal])' => 'Automatic (the page with [author_portal])',
		'Ιστορικό email' => 'E-mail log',
		'Πότε' => 'When',
		'Είδος' => 'Kind',
		'Αποτέλεσμα' => 'Result',
		'Δεν έχει σταλεί email ακόμη.' => 'No e-mail has been sent yet.',
		'συγκεντρωτικό' => 'summary',
		'νέο έγγραφο' => 'new document',
		'Πάτησε για να μπεις στο portal σου. Το link ισχύει μία φορά.' => 'Press to enter your portal. The link works once.',
		'Σύνδεση' => 'Sign in',
		'Διαγραφή' => 'Delete',
		'Ρυθμίσεις' => 'Settings',
		// 1.28.2: documents whose file is missing.
		'Λείπει το αρχείο του εγγράφου: δεν στάλθηκε email.' => 'The document\'s file is missing: no e-mail was sent.',
		'Το αρχείο δεν είναι διαθέσιμο αυτή τη στιγμή. Ο εκδότης ενημερώθηκε.' => 'The file is not available right now. The publisher has been told.',
		'Λείπει το αρχείο σε %d έγγραφα (σημειώνονται παρακάτω): σβήστηκε ή άλλαξε στον server. Ανέβασέ τα ξανά με «Αντικατάσταση». Ο δικαιούχος βλέπει «δεν είναι διαθέσιμο» και δεν φεύγει email γι\' αυτά.' => 'The file is missing for %d documents (marked below): it was deleted or changed on the server. Upload them again with «Replace». The beneficiary sees «not available» and no e-mail goes out for them.',
		'λείπει το αρχείο' => 'file missing',
		'αρχεία που λείπουν' => 'missing files',
	);
}
