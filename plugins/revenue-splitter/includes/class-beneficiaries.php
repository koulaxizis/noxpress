<?php
/**
 * Δικαιούχοι: global defaults + override ανά προϊόν.
 *
 * Πηγές αλήθειας:
 *  - Option 'rs_beneficiaries'  → global defaults (JSON array)
 *  - Post meta '_rs_split'      → override ανά προϊόν (ίδιο σχήμα)
 *  - Post meta '_rs_vat_rate'   → ΦΠΑ ανά προϊόν (πεδίο στο metabox, δες RS_VAT)
 *
 * Ένας (1) δικός χωρίς override = 100% φυσιολογικά.
 * Empty/default meta → πέφτουν τα global defaults (warning στο dashboard).
 *
 * ΔΙΟΡΘΩΣΗ v1.0.2 (self-healing): Ονόματα που αποθηκεύτηκαν κατεστραμμένα
 * ως sequences «uXXXX» (Unicode escapes χωρίς backslashes — παρενέργεια
 * του παλιού διπλού wp_unslash) επισκευάζονται αυτόματα:
 *  - στο ΔΙΑΒΑΣΜΑ (get_map → sanitize_list) → σωστή εμφάνιση παντού,
 *  - στην ΑΠΟΘΗΚΕΥΣΗ → μόνιμη επισκευή του meta.
 *
 * v1.1.3 (#6): Νέο κεντρικό helper collect_names() — το ΜΟΝΑΔΙΚΟ σημείο
 * που συγκεντρώνει όλα τα ονόματα δικαιούχων (globals + per-product
 * overrides). Το Admin UI dropdown και το Portal το καλούν από εδώ —
 * τέλος στη διπλο-υλοποίηση.
 *
 * v1.3.1 FIX (#2): Το validation notice του metabox (rs_split_error_*)
 * ΔΙΑΒΑΖΕΤΑΙ πλέον και εμφανίζεται ως admin notice μετά το redirect
 * στην επεξεργασία προϊόντος — τέλος στη σιωπηλή απώλεια του override.
 *
 * v1.3.1 FIX (#3): rs_invalidate_cache στο save_meta — τα cached reports
 * παύουν να σερβίρουν stale καταμερισμό μετά από αλλαγή override σε
 * προϊόν.
 *
 * v1.3.1 FIX (#10): Το wp_unslash() εφαρμόζεται ΜΟΝΟ στα raw $_POST
 * inputs (μέσα στο save_meta) και ΟΧΙ μέσα στο sanitize_list(). Έτσι
 * decoded JSON δεδομένα (get_map, import, set_defaults) ΔΕΝ ξανα-unslash-
 * άρονται — η ιστορική ρίζα του bug «u03a3u03c4». Το sanitize_list()
 * δέχεται πλέον ΚΑΘΑΡΑ (ήδη-unslashed) δεδομένα και από όλες τις
 * εισόδους.
 *
 * v1.3.1 FIX (#4 re-audit): ΑΠΑΓΟΡΕΥΣΗ του χαρακτήρα '|' στα ονόματα
 * δικαιούχων (sanitize_list → null). Το '|' είναι DELIMITER σε ΤΡΕΙΣ
 * κρίσιμα σημεία του οικοσυστήματος:
 *  - transient rs_newkey_<uid> (rotated key: 'Όνομα|plaintext'),
 *  - textarea global defaults ('Όνομα|Ποσοστό'),
 *  - CSV/clipboard conventions.
 * Ένα όνομα με '|' έσπαγε το explode('|', ..., 2) του portal key render
 * (εμφανιζόταν ΛΑΘΟΣ plaintext split) και απορρίπτονταν μόνο αργά, στο
 * settings textarea. Τώρα: rejected στο μόνο κεντρικό σημείο ελέγχου —
 * πριν αποθηκευτεί ΠΟΤΕ.
 *
 * v1.3.1 FIX (#7 re-audit): error_message_for() formatάρει το άθροισμα
 * με number_format_i18n(…, 2) — τέλος στα πιθανά «95.0000000001».
 *
 * v1.3.2 CLEANUP (#8): Αφαίρεση του ορφανού hidden input .rs-template-row
 * από το render_metabox() — το admin.js (addRow) κλωνοποιεί πάντα την
 * πρώτη γραμμή του tbody και δεν διαβάζει ΠΟΤΕ το template. Νεκρό markup,
 * καθαρή αφαίρεση, μηδέν λειτουργική επίδραση.
 */

defined( 'ABSPATH' ) || exit;

class RS_Beneficiaries {

	const META_KEY   = '_rs_split';
	const OPTION_KEY = 'rs_beneficiaries';

	/**
	 * Cache του collect_names() — καλείται 4–6 φορές ανά render.
	 * Καθαρίζεται κεντρικά μέσω rs_invalidate_cache
	 * (clear_names_cache), ώστε CLI/import/long-running paths
	 * να μη σερβίρουν stale ονόματα.
	 *
	 * @var string[]|null
	 */
	private static $names_cache = null;

	public static function init(): void {

		// Metabox στη σελίδα προϊόντος.
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_metabox' ) );

		// Οποιαδήποτε mutation των δεδομένων καθαρίζει το static cache
		// του collect_names() (v1.3.1 FIX #3 chain).
		add_action( 'rs_invalidate_cache', array( __CLASS__, 'clear_names_cache' ) );
		add_action( 'save_post_product', array( __CLASS__, 'save_meta' ), 10, 1 );

		// v1.3.1 FIX (#2): Εμφάνιση του validation notice του metabox.
		// Το save_meta() τρέχει ΚΑΤΑ τη διάρκεια του redirect POST →
		// το notice ταξιδεύει σε transient (60") και τυπώνεται στο
		// επόμενο page load της οθόνης επεξεργασίας προϊόντος.
		add_action( 'admin_notices', array( __CLASS__, 'show_split_error' ) );
	}

	/* ---------------------------------------------------------------------
	 * v1.3.1 FIX (#2): Reader + printer του validation notice.
	 * ------------------------------------------------------------------- */

	/** Διαβάζει (και αδειάζει) το pending notice του τρέχοντος χρήστη. */
	public static function take_split_error(): ?string {
		$msg = get_transient( 'rs_split_error_' . get_current_user_id() );
		if ( is_string( $msg ) && '' !== $msg ) {
			delete_transient( 'rs_split_error_' . get_current_user_id() );
			return $msg;
		}
		return null;
	}

	/** Τυπώνει το notice σαν admin banner (μόνο για admins). */
	public static function show_split_error(): void {

		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		// v1.7.0: προειδοποίηση emails (ο καταμερισμός ΜΠΟΡΕΙ να έχει
		// αποθηκευτεί) — ξεχωριστό transient από το σφάλμα καταμερισμού,
		// ώστε να μην εμφανίζονται ποτέ αντιφατικά μηνύματα.
		$warn = get_transient( 'rs_split_warn_' . get_current_user_id() );
		if ( is_string( $warn ) && '' !== $warn ) {
			delete_transient( 'rs_split_warn_' . get_current_user_id() );
			echo '<div class="notice notice-warning is-dismissible"><p><strong>'
				. esc_html__( 'Revenue Splitter:', 'revenue-splitter' )
				. '</strong> '
				. esc_html( $warn )
				. '</p></div>';
		}

		$msg = self::take_split_error();
		if ( null === $msg ) {
			return;
		}

		echo '<div class="notice notice-error is-dismissible"><p><strong>'
			. esc_html__( 'Revenue Splitter:', 'revenue-splitter' )
			. '</strong> '
			. esc_html( $msg )
			. ' <em>'
			. esc_html__( 'Ο καταμερισμός του προϊόντος ΔΕΝ αποθηκεύτηκε — χρησιμοποιείται η προηγούμενη/κενή τιμή.', 'revenue-splitter' )
			. '</em></p></div>';
	}

	/* ---------------------------------------------------------------------
	 * Global defaults
	 * ------------------------------------------------------------------- */

	/**
	 * @return array[]|false False αν δεν έχουν ρυθμιστεί ποτέ
	 *                      (ξεχωρίζει το «κενό» από το «σκόπιμα παντού 100% σε έναν»).
	 */
	public static function get_defaults() {
		$raw = get_option( self::OPTION_KEY, '' );
		if ( '' === $raw || null === $raw ) {
			return false;
		}
		$decoded = json_decode( (string) $raw, true );
		return is_array( $decoded ) ? $decoded : false;
	}

	public static function set_defaults( array $beneficiaries ): bool {
		$clean = self::sanitize_list( $beneficiaries );
		if ( null === $clean ) {
			return false;
		}
		$updated = update_option( self::OPTION_KEY, wp_json_encode( $clean ) );

		// Consistency: ΚΑΘΕ mutation πυροδοτεί rs_invalidate_cache —
		// όπως το save_meta() (v1.3.1 FIX #3). Καθαρίζει το static
		// $names_cache και τα cached reports μέσα στην ίδια request.
		// Idempotent/αβλαβές ακόμα κι αν το πυροδοτεί κι ο caller.
		if ( $updated ) {
			do_action( 'rs_invalidate_cache' );
		}

		return $updated;
	}

	/* ---------------------------------------------------------------------
	 * Ανά προϊόν
	 * ------------------------------------------------------------------- */

	/** Raw meta (κενό string αν δεν υπάρχει). */
	public static function raw( int $product_id ): string {
		$v = get_post_meta( $product_id, self::META_KEY, true );
		return is_scalar( $v ) ? (string) $v : '';
	}

	/**
	 * Ο ισχύων καταμερισμός: override, αλλιώς global defaults,
	 * αλλιώς trivial [[εσύ, 100]].
	 *
	 * @return array[] Array of ['name' => string, 'percent' => float]
	 */
	public static function get_map( int $product_id ): array {

		$raw = self::raw( $product_id );

		if ( '' !== trim( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$clean   = is_array( $decoded ) ? self::sanitize_list( $decoded ) : null;
			if ( null !== $clean ) {
				return $clean;
			}
		}

		$defaults = self::get_defaults();
		if ( is_array( $defaults ) && ! empty( $defaults ) ) {
			$clean = self::sanitize_list( $defaults );
			if ( null !== $clean ) {
				return $clean;
			}
		}

		return array(
			array(
				'name'    => __( 'Προϊόν — πλήρης δικαιούχος', 'revenue-splitter' ),
				'percent' => 100.0,
			),
		);
	}

	/**
	 * 1.26.0: the one write path of a product's own split (product box and
	 * the ability revenue-splitter/split-set). An empty list removes the
	 * override, so the product follows the default split again.
	 *
	 * @param int   $product_id Product (not a variation).
	 * @param array $list       Rows ['name' => string, 'percent' => number], clean (unslashed).
	 * @return array[]|null The stored split ([] when removed), or null when the list is invalid.
	 */
	public static function set_override( int $product_id, array $list ): ?array {
		if ( empty( $list ) ) {
			if ( delete_post_meta( $product_id, self::META_KEY ) ) {
				do_action( 'rs_invalidate_cache' );
			}
			return array();
		}
		$clean = self::sanitize_list( $list );
		if ( null === $clean ) {
			return null;
		}
		// v1.9.3 FIX: update_post_meta() unslashes its value, which stripped the
		// backslashes of the \uXXXX escapes and stored names as "u0393u039b...".
		// Store real UTF-8 and slash the JSON so quotes inside names survive.
		update_post_meta( $product_id, self::META_KEY, wp_slash( wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) ) );

		// v1.3.1 FIX (#3): a new or changed split → cached reports
		// (dashboard, portal, CLI) must be worked out again.
		do_action( 'rs_invalidate_cache' );
		return $clean;
	}

	/** Έχει σκόπιμο override στο προϊόν; (για warnings στο dashboard) */
	public static function has_override( int $product_id ): bool {
		return '' !== trim( self::raw( $product_id ) );
	}

	/* ---------------------------------------------------------------------
	 * v1.1.3 (#6): Κεντρικό σημείο αλήθειας για ΟΛΑ τα ονόματα.
	 * ------------------------------------------------------------------- */

	/**
	 * Όλα τα ονόματα δικαιούχων που υπάρχουν στο σύστημα:
	 * global defaults + όλα τα per-product overrides (αποθηκευμένα).
	 *
	 * Χρησιμοποιείται από: Admin UI (dropdown φίλτρου dashboard) και
	 * Portal (lazy-key generation). Μία υλοποίηση, μηδέν drift.
	 *
	 * v1.1.3 (#3-fix): εφαρμόζεται και εδώ το repair_unicode_escapes()
	 * ώστε παλιά κατεστραμμένα «uXXXX» ονόματα να εμφανίζονται διορθωμένα
	 * στο dropdown και στα Portal keys — σύμφωνα με το report (get_map).
	 *
	 * @return string[] Ταξινομημένα ονόματα (unique).
	 */
	public static function collect_names(): array {

		// Audit (#2): per-request cache — οι 4–6 κλήσεις ανά render
		// δεν ξανατρέχουν το meta-query σε όλα τα προϊόντα.
		// v1.4.0: ανέβηκε σε class property ώστε να καθαρίζεται
		// κεντρικά από το rs_invalidate_cache (clear_names_cache).
		if ( null !== self::$names_cache ) {
			return self::$names_cache;
		}

		$names = array();

		// 1) Global defaults.
		$defaults = self::get_defaults();
		if ( is_array( $defaults ) ) {
			foreach ( $defaults as $d ) {
				if ( is_array( $d ) && ! empty( $d['name'] ) ) {
					$name = self::repair_unicode_escapes(
						sanitize_text_field( (string) $d['name'] )
					);
					if ( '' !== $name ) {
						$names[ $name ] = true;
					}
				}
			}
		}

		// 2) Per-product overrides (raw meta — δεν κάνουμε fallback ώστε
		//    να μη διπλο-μετράμε τα global defaults).
		$product_ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'none',
				'no_found_rows'  => true,
			)
		);

		foreach ( $product_ids as $pid ) {
			$decoded = json_decode( self::raw( (int) $pid ), true );
			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $row ) {
					if ( is_array( $row ) && ! empty( $row['name'] ) ) {
						$name = self::repair_unicode_escapes(
							sanitize_text_field( (string) $row['name'] )
						);
						if ( '' !== $name ) {
							$names[ $name ] = true;
						}
					}
				}
			}
		}

		$flat = array_keys( $names );
		sort( $flat );

		self::$names_cache = $flat;

		return $flat;
	}

	/** Καθαρισμός του static cache του collect_names() (rs_invalidate_cache). */
	public static function clear_names_cache(): void {
		self::$names_cache = null;
	}

	/* ---------------------------------------------------------------------
	 * Sanitization / Validation / Repair
	 * ------------------------------------------------------------------- */

	/**
	 * Επισκευή ονομάτων που αποθηκεύτηκαν ως «u03a3u03c4...»
	 * (JSON \uXXXX escapes χωρίς τα backslashes).
	 *
	 * Ενεργοποιείται ΜΟΝΟ όταν ολόκληρο το string αποτελείται από
	 * tokens «u» + 4 hex digits (με κενά μεταξύ λέξεων), ώστε να μην
	 * αγγίζει ποτέ φυσιολογικό κείμενο.
	 */
	private static function repair_unicode_escapes( string $name ): string {

		if ( '' === $name ) {
			return $name;
		}

		// Fast-path: το regex απαιτεί το string να ΞΕΚΙΝΑ με 'u' — κάθε
		// φυσιολογικό όνομα που δεν ξεκινά με 'u' επιστρέφεται αυτούσιο,
		// χωρίς κανένα preg_match.
		if ( 'u' !== $name[0] ) {
			return $name;
		}

		// Ολόκληρο το string: sequences uXXXX (κενά επιτρέπονται μόνο μεταξύ ομάδων).
		if ( ! preg_match( '/^(?:u[0-9a-fA-F]{4})+(?:\s+(?:u[0-9a-fA-F]{4})+)*$/u', $name ) ) {
			return $name;
		}

		return preg_replace_callback(
			'/u([0-9a-fA-F]{4})/u',
			static function ( $m ) {
				$cp = (int) hexdec( $m[1] );

				// Έλεγχος έγκυρου Unicode code point.
				// Surrogates (0xD800–0xDFFF) αποκλείονται: το mb_chr() πάνω
				// σε surrogate half επιστρέφει false → ο χαρακτήρας χάνεται
				// (κενό όνομα → reject της λίστας). Εδώ κρατάμε το raw token,
				// όπως για κάθε άλλο άκυρο code point.
				if ( $cp < 0x20 || $cp > 0x10FFFF || ( $cp >= 0xD800 && $cp <= 0xDFFF ) ) {
					return $m[0];
				}

				if ( function_exists( 'mb_chr' ) ) {
					return mb_chr( $cp, 'UTF-8' );
				}

				// Fallback χωρίς mbstring.
				return iconv( 'UCS-4BE', 'UTF-8', pack( 'N', $cp ) );
			},
			$name
		);
	}

	/**
	 * Καθαρίζει μία λίστα δικαιούχων.
	 *
	 * v1.3.1 FIX (#10): ΚΑΝΕΝΑ wp_unslash() εδώ — η είσοδος θεωρείται
	 * ήδη-καθαρή (unslashed από τον caller αν προήλθε από $_POST, ή
	 * json_decoded αν προήλθε από βάση/import). Δεύτερο unslash πάνω
	 * σε decoded data ήταν η ρίζα του bug «uXXXX» (v1.0.2).
	 *
	 * v1.3.1 FIX (#4 re-audit): Ονόματα που περιέχουν '|' απορρίπτονται
	 * (ολόκληρη η λίστα → null). Το '|' είναι delimiter στο key-rotation
	 * transient ('Όνομα|plaintext') και στο textarea notation — ένα
	 * τέτοιο όνομα έσπαγε το explode του portal και μπερδευόταν μόνο
	 * στο settings textarea. Reject εδώ = κεντρικός, έγκαιρος έλεγχος.
	 *
	 * @param  mixed $list Σχέδιο input (array[]), ΚΑΘΑΡΟ (unslashed) από κάθε πηγή· ελέγχεται εδώ.
	 * @return array[]|null null όταν η λίστα είναι άκυρη (Σ ≠ 100, κενά ονόματα, αρνητικά ποσοστά, '|' σε όνομα).
	 */
	public static function sanitize_list( $list ): ?array {

		if ( ! is_array( $list ) || empty( $list ) ) {
			return null;
		}

		$clean = array();

		foreach ( $list as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			// Χωρίς wp_unslash — βλ. docblock (#10).
			// Δευτερεύουσες άμυνες nested-array inputs (crafted POST / malformed import):
			// το (string) array δίνει "Array" + warning — καθαριζόμαστε εδώ κεντρικά.
			// 1.26.3: the percent is read by parse_percent() (dot or comma),
			// not wc_format_decimal(), which turned «33,33» into 3333 on a
			// store whose decimal mark is the dot.
			$name = ( isset( $row['name'] ) && is_scalar( $row['name'] ) )
				? sanitize_text_field( (string) $row['name'] )
				: '';
			$pct  = isset( $row['percent'] ) ? self::parse_percent( $row['percent'] ) : null;

			// Self-healing: κατεστραμμένα «uXXXX» ονόματα επισκευάζονται εδώ,
			// τόσο σε νέα όσο και σε αποθηκευμένα δεδομένα (μέσω get_map).
			$name = self::repair_unicode_escapes( $name );

			// v1.3.1 FIX (#4 re-audit): '|' = delimiter του οικοσυστήματος —
			// απαγορεύεται εντός ονόματος (rip-through, όχι αγνόηση: το μήνυμα
			// λάθους του caller εξηγεί το πρόβλημα, το όνομα ΔΕΝ σώζεται silent).
			if ( false !== strpos( $name, '|' ) ) {
				return null;
			}

			if ( '' === $name || null === $pct ) {
				return null;
			}

			$pct_f = $pct;
			if ( $pct_f <= 0 || $pct_f > 100 ) {
				return null;
			}

			$clean[] = array(
				'name'    => $name,
				'percent' => round( $pct_f, 2 ),
			);
		}

		if ( empty( $clean ) ) {
			return null;
		}

		// Σ πρέπει να είναι 100% (tolerance 0.05 για roundings).
		$total = 0.0;
		foreach ( $clean as $c ) {
			$total += $c['percent'];
		}
		if ( abs( $total - 100 ) > 0.05 ) {
			return null;
		}

		return $clean;
	}

	/**
	 * 1.26.3: reads a percentage (a beneficiary's share or a VAT rate)
	 * typed with a dot or a comma as the decimal mark, whatever the
	 * store's separators. A percentage never needs a thousands separator,
	 * so one mark at most, and it is always the decimal mark («33,33»,
	 * «33.333», «6,5»). Spaces and «%» are ignored. Numbers (JSON) are
	 * taken as they are; booleans, arrays and anything else give null.
	 * Range checks stay with the callers.
	 *
	 * @param mixed $raw Typed or stored percentage.
	 * @return float|null
	 */
	public static function parse_percent( $raw ): ?float {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			$f = (float) $raw;
			return is_finite( $f ) ? $f : null;
		}
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$s = preg_replace( '/[\s\x{00A0}\x{2009}\x{202F}%]+/u', '', $raw );
		if ( ! is_string( $s ) ) {
			return null;
		}
		$s = str_replace( "\u{2212}", '-', $s ); // minus sign.
		if ( ! preg_match( '/^[+-]?(?:[0-9]+(?:[.,][0-9]+)?|[.,][0-9]+)$/', $s ) ) {
			return null;
		}
		$f = (float) str_replace( ',', '.', $s );
		return is_finite( $f ) ? $f : null;
	}

	/** Μήνυμα λάθους για το nonce-fail/validation fail. */
	public static function error_message_for( $list ): string {
		if ( ! is_array( $list ) || empty( $list ) ) {
			return __( 'Μη έγκυρη λίστα δικαιούχων.', 'revenue-splitter' );
		}

		// Ειδικές αιτίες πριν το generic μήνυμα αθροίσματος.
		foreach ( $list as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['name'] ) || ! is_scalar( $row['name'] ) ) {
				return __( 'Μη έγκυρη λίστα δικαιούχων.', 'revenue-splitter' );
			}
			$row_name = trim( (string) $row['name'] );
			if ( false !== strpos( $row_name, '|' ) ) {
				return __( 'Το όνομα δικαιούχου δεν επιτρέπεται να περιέχει τον χαρακτήρα «|».', 'revenue-splitter' );
			}
			if ( '' === $row_name ) {
				return __( 'Κάθε γραμμή χρειάζεται όνομα δικαιούχου.', 'revenue-splitter' );
			}
			$pct_f = isset( $row['percent'] ) ? self::parse_percent( $row['percent'] ) : null;
			if ( null === $pct_f ) {
				return __( 'Μη έγκυρη λίστα δικαιούχων.', 'revenue-splitter' );
			}
			if ( $pct_f <= 0 || $pct_f > 100 ) {
				return __( 'Τα ποσοστά δικαιούχων πρέπει να είναι μεταξύ 0 και 100 (εκτός 0).', 'revenue-splitter' );
			}
		}

		$total = 0.0;
		foreach ( $list as $row ) {
			// Every row is an array with a valid percent here (loop above).
			$p = isset( $row['percent'] ) ? self::parse_percent( $row['percent'] ) : null;
			if ( null !== $p ) {
				$total += $p;
			}
		}
		// v1.3.1 FIX (#7 re-audit): number_format_i18n αντί raw float —
		// τέλος στα πιθανά «95.0000000001» στο notice.
		// translators: %s: the actual sum the user submitted.
		return sprintf( __( 'Τα ποσοστά δικαιούχων αθροίζουν %s%% — πρέπει να αθροίζουν 100%%.', 'revenue-splitter' ), number_format_i18n( $total, 2 ) );
	}

	/* ---------------------------------------------------------------------
	 * Metabox στο product
	 * ------------------------------------------------------------------- */

	public static function register_metabox(): void {
		add_meta_box(
			'rs_split_metabox',
			__( 'Revenue Splitter — Δικαιούχοι', 'revenue-splitter' ),
			array( __CLASS__, 'render_metabox' ),
			'product',
			'normal',
			'high'
		);
	}

	public static function render_metabox( WP_Post $post ): void {

		wp_nonce_field( 'rs_save_split', 'rs_split_nonce' );

		$product_id  = (int) $post->ID;
		$has_overr   = self::has_override( $product_id );
		$map         = self::get_map( $product_id );
		$fallback    = ! $has_overr;
		$defaults_ex = is_array( self::get_defaults() );

		// ΦΠΑ: εμφανίζουμε ΜΟΝΟ την explicit τιμή αν υπάρχει.
		$vat_explicit = trim( RS_VAT::raw_rate( $product_id ) );
		$vat_default  = RS_VAT::default_rate();
		?>
		<div class="rs-split-wrap" data-product-id="<?php echo esc_attr( $product_id ); ?>">

			<p>
				<label class="rs-fallback-toggle">
					<input type="checkbox" name="rs_use_fallback" value="1" <?php checked( $fallback ); ?> />
					<?php esc_html_e( 'Χρησιμοποιεί τα global defaults (δικαιούχοι)', 'revenue-splitter' ); ?>
				</label>
			</p>

			<div class="rs-rows<?php echo $fallback ? ' rs-hidden' : ''; ?>">
				<table class="widefat striped rs-split-table">
					<thead>
						<tr>
							<th class="rs-col-name"><?php esc_html_e( 'Δικαιούχος', 'revenue-splitter' ); ?></th>
							<th class="rs-col-email"><?php esc_html_e( 'Email', 'revenue-splitter' ); ?></th>
							<th class="rs-col-pct"><?php esc_html_e( 'Ποσοστό (%)', 'revenue-splitter' ); ?></th>
							<th class="rs-col-del"></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $map as $row ) : ?>
						<tr class="rs-row">
							<td><input type="text" name="rs_ben_name[]" value="<?php echo esc_attr( $row['name'] ); ?>" class="rs-ben-name" /></td>
							<td><input type="email" name="rs_ben_email[]" value="<?php echo esc_attr( RS_Emails::get_email( $row['name'] ) ); ?>" class="rs-ben-email" placeholder="<?php esc_attr_e( 'Email', 'revenue-splitter' ); ?>" /></td>
							<td><input type="number" step="0.01" min="0" max="100" name="rs_ben_pct[]" value="<?php echo esc_attr( $row['percent'] ); ?>" class="rs-ben-pct" /></td>
							<td><button type="button" class="button-link rs-remove-row" aria-label="<?php esc_attr_e( 'Αφαίρεση γραμμής', 'revenue-splitter' ); ?>">×</button></td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<button type="button" class="button rs-add-row">
					+ <?php esc_html_e( 'Προσθήκη δικαιούχου', 'revenue-splitter' ); ?>
				</button>

				<p class="rs-total-line">
					<?php esc_html_e( 'Σύνολο:', 'revenue-splitter' ); ?>
					<strong class="rs-total">100</strong>%
				</p>
			</div>

			<hr />

			<p>
				<label for="rs-vat-rate">
					<strong><?php esc_html_e( 'ΦΠΑ (%)', 'revenue-splitter' ); ?></strong>
				</label><br />
				<input type="number" step="0.01" min="0" max="100" id="rs-vat-rate"
					name="<?php echo esc_attr( RS_VAT::META_KEY ); ?>"
					value="<?php echo esc_attr( $vat_explicit ); ?>"
					placeholder="<?php echo esc_attr( $vat_default ); ?>"
					class="small-text rs-vat-input" />
				<span class="description">
					<?php
					printf(
						/* translators: %s: global default rate */
						esc_html__( 'Κενό = global default (%s%%).', 'revenue-splitter' ),
						esc_html( $vat_default )
					);
					?>
				</span>
			</p>

			<?php if ( ! $defaults_ex ) : ?>
				<p class="rs-note warning">
					<?php esc_html_e( 'Δεν έχουν ρυθμιστεί global defaults. Πήγαινε στο WP-admin → Revenue Splitter → Ρυθμίσεις.', 'revenue-splitter' ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save_meta( int $post_id ): void {

		// Autosave / revision guard.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce ελέγχεται διπλάνω.
		if ( ! isset( $_POST['rs_split_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( $_POST['rs_split_nonce'] ), 'rs_save_split' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$use_fallback = isset( $_POST['rs_use_fallback'] ); // checkbox ticked = όχι override.

		if ( $use_fallback ) {
			// v1.3.1 FIX (#3): invalidate όταν το override πραγματικά αφαιρέθηκε (μέσα στο set_override).
			self::set_override( $post_id, array() );
			return;
		}

		/*
		 * v1.3.1 FIX (#10): το wp_unslash γίνεται ΕΔΩ, στα raw $_POST,
		 * ΜΙΑ φορά — το sanitize_list() δέχεται πλέον καθαρή είσοδο.
		 */
		$rows            = array();
		$bad_email_names = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- πολυδιάστατο input, unslash παρακάτω.
		if ( isset( $_POST['rs_ben_name'], $_POST['rs_ben_pct'] )
			&& is_array( $_POST['rs_ben_name'] )
			&& is_array( $_POST['rs_ben_pct'] ) ) {

			$names = array_values( (array) wp_unslash( $_POST['rs_ben_name'] ) );
			$percs = array_values( (array) wp_unslash( $_POST['rs_ben_pct'] ) );
			$emails_raw = isset( $_POST['rs_ben_email'] ) ? array_values( (array) wp_unslash( $_POST['rs_ben_email'] ) ) : array_fill( 0, count( $names ), '' );

			// Guard: διαφορετικό μήκος = άκυρο POST (UI bug ή crafted request).
			if ( count( $names ) !== count( $percs ) || empty( $names ) ) {
				set_transient( 'rs_split_error_' . get_current_user_id(), __( 'Μη έγκυρη λίστα δικαιούχων (εσωτερικό σφάλμα μορφοποίησης).', 'revenue-splitter' ), 60 );
				return;
			}

			// Συλλογή emails (name => email) — MERGE semantics: το save
			// του προϊόντος ΔΕΝ σβήνει emails δικαιούχων που δεν υπά-
			// γονται σε αυτό (ρυθμίσεις / άλλα προϊόντα).
			$emails_map = array();
			foreach ( $names as $i => $n ) {
				$email = trim( (string) ( $emails_raw[ $i ] ?? '' ) );

				if ( '' === $email ) {
					$emails_map[ $n ] = ''; // Κενό πεδίο = σκόπιμη διαγραφή.
				} elseif ( false !== is_email( $email ) ) {
					$emails_map[ $n ] = strtolower( $email );
				} else {
					// Άκυρο email: δεν μπαίνει στο map, θα αναφερθεί
					// στο notice παρακάτω.
					$bad = trim( (string) $n );
					if ( '' !== $bad ) {
						$emails_map[ $bad ] = '§INVALID§';
					}
				}
			}

			$invalid_names = RS_Emails::merge_email_map(
				array_filter(
					$emails_map,
					static function ( $v ) {
						return '§INVALID§' !== $v;
					}
				)
			);

			// Notice για ό,τι δεν μπήκε — ΧΩΡΙΣ να μπλοκάρει το save
			// του καταμερισμού. Το κείμενο οριστικοποιείται ΜΕΤΑ το
			// validation του καταμερισμού (v1.7.0: όχι αντιφατικά notices).
			if ( ! empty( $invalid_names ) || in_array( '§INVALID§', $emails_map, true ) ) {
				$bad_email_names = array_unique(
					array_merge(
						$invalid_names,
						array_keys(
							array_filter(
								$emails_map,
								static function ( $v ) {
									return '§INVALID§' === $v;
								}
							)
						)
					)
				);
			}

			foreach ( $names as $i => $n ) {
				$rows[] = array(
					'name'    => $names[ $i ],
					'percent' => $percs[ $i ] ?? '',
				);
			}
		} elseif ( ! empty( $_POST['rs_ben_name'] ) || ! empty( $_POST['rs_ben_pct'] ) ) {
			// Υπάρχουν μερικά πεδία αλλά όχι όλα — partial submission.
			set_transient( 'rs_split_error_' . get_current_user_id(), __( 'Μη έγκυρη λίστα δικαιούχων (εσωτερικό σφάλμα μορφοποίησης).', 'revenue-splitter' ), 60 );
			return;
		}

		$clean = self::sanitize_list( $rows );

		if ( ! empty( $bad_email_names ) ) {
			set_transient(
				'rs_split_warn_' . get_current_user_id(),
				null === $clean
					? sprintf(
						/* translators: %s: λίστα ονομάτων δικαιούχων */
						__( 'Τα παρακάτω emails ΔΕΝ αποθηκεύτηκαν (μη έγκυρη διεύθυνση): %s.', 'revenue-splitter' ),
						implode( ', ', $bad_email_names )
					)
					: sprintf(
						/* translators: %s: λίστα ονομάτων δικαιούχων */
						__( 'Τα παρακάτω emails ΔΕΝ αποθηκεύτηκαν (μη έγκυρη διεύθυνση): %s. Ο καταμερισμός αποθηκεύτηκε κανονικά.', 'revenue-splitter' ),
						implode( ', ', $bad_email_names )
					),
				60
			);
		}

		if ( null === $clean ) {
			// Μη περνάμε λάθος δεδομένα. Notice (v1.3.1: πλέον ΚΑΙ εμφανίζεται
			// — δες show_split_error) + δεν γράφουμε override
			// (το προϊόν συνεχίζει να χρησιμοποιεί defaults/προηγούμενη τιμή).
			set_transient( 'rs_split_error_' . get_current_user_id(), self::error_message_for( $rows ), 60 );
			return;
		}

		// 1.26.0: one write path with the ability (set_override slashes the JSON, v1.9.3, and invalidates, v1.3.1 #3).
		self::set_override( $post_id, $clean );

		/*
		 * Το ΦΠΑ (_rs_vat_rate) σώζεται στο RS_VAT::save_field()
		 * (woocommerce_admin_process_product_object).
		 */
	}
}