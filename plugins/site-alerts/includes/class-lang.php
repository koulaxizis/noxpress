<?php
/**
 * SAL_Lang — domain dictionary + gettext filter (pattern RS_Lang, compact).
 *
 * rs_lang (user meta) is READ (Bible §9): 'el' | 'en' | ''/'auto'. Only
 * Revenue Splitter writes it. Without an explicit choice the user's locale
 * decides: el* → Greek (msgids pass through as they are), anything else →
 * English. The alert emails use the site's language, not the reader's:
 * force() sets it while an email is written (and force('') ends it).
 *
 * Dictionary keys are byte-identical to the msgids in the code.
 */

defined( 'ABSPATH' ) || exit;

final class SAL_Lang {

	/** Per-request cache: 'el' | 'en'. */
	private static $lang = null;

	/** Language forced while an email is written: 'el' | 'en' | ''. */
	private static $forced = '';

	private static $dict = array(
		'%1$d αποτυχημένες εργασίες το τελευταίο 24ωρο (%2$s).' => '%1$d failed jobs in the last 24 hours (%2$s).',
		'%1$d επισκέπτες τις τελευταίες 7 ημέρες, %2$d%% μιας συνηθισμένης εβδομάδας (%3$d).' => '%1$d visitors in the last 7 days, %2$d%% of a usual week (%3$d).',
		'%1$d εργασίες του WP-Cron καθυστερούν πάνω από 3 ώρες (%2$s). Ίσως σταμάτησε το WP-Cron.' => '%1$d WP-Cron jobs are more than 3 hours late (%2$s). WP-Cron may have stopped.',
		'%1$d σφάλματα εργασίας το τελευταίο 24ωρο. Τελευταίο: %2$s' => '%1$d job errors in the last 24 hours. Latest: %2$s',
		'%1$s: %2$s, εντάξει.' => '%1$s: %2$s, fine.',
		'%1$s: απέτυχε στις %2$s.' => '%1$s: failed on %2$s.',
		'%1$s: τελευταίο αντίγραφο %2$s, παλιό.' => '%1$s: last backup %2$s, too old.',
		'%d εργασίες σε αναμονή καθυστερούν πάνω από 1 ώρα.' => '%d pending jobs are more than 1 hour late.',
		'Fatal σφάλμα PHP το τελευταίο 24ωρο σε: %s. Λεπτομέρειες στην «Κατάσταση σουίτας» του Noxpress.' => 'Fatal PHP error in the last 24 hours in: %s. Details in the Noxpress «Suite status».',
		'Live: οι συναγερμοί φεύγουν με email' => 'Live: alerts are emailed',
		'Test: οι έλεγχοι τρέχουν και φαίνονται εδώ, χωρίς email' => 'Test: the checks run and show here, without email',
		'UpdraftPlus: %s, εντάξει.' => 'UpdraftPlus: %s, fine.',
		'UpdraftPlus: τελευταίο αντίγραφο %s, παλιό ή ανεπιτυχές.' => 'UpdraftPlus: last backup %s, too old or unsuccessful.',
		'[%1$s] Συναγερμός: %2$s' => '[%1$s] Alert: %2$s',
		'[%s] Site Alerts: δοκιμαστικό email' => '[%s] Site Alerts: test email',
		'[%s] Όλα επανήλθαν στο κανονικό' => '[%s] Everything is back to normal',
		'Άγνωστη ενέργεια.' => 'Unknown action.',
		'Έλεγχοι' => 'Checks',
		'Έλεγχος' => 'Check',
		'Έλεγχος τώρα' => 'Check now',
		'Όρια' => 'Limits',
		'Αν το διαβάζεις, τα email συναγερμού του site φτάνουν σε σένα.' => 'If you are reading this, the site\'s alert emails reach you.',
		'Αντίγραφα ασφαλείας' => 'Backups',
		'Αντίγραφα του host (π.χ. του πάνελ ή του ManageWP) δεν αφήνουν ίχνος στο site και δεν ελέγχονται από εδώ.' => 'Host backups (e.g. from the hosting panel or ManageWP) leave no trace on the site and cannot be checked from here.',
		'Αποθήκευση' => 'Save',
		'Από' => 'Since',
		'Από τον έλεγχο της %s. Στο Live θα είχε σταλεί.' => 'From the check of %s. In Live it would have been sent.',
		'Βάση' => 'Database',
		'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.' => 'You do not have permission to access this page.',
		'Δεν βρέθηκαν προγραμματισμένα αντίγραφα που να γνωρίζει το site. Αντίγραφα του host δεν φαίνονται από εδώ.' => 'No scheduled backups known to the site were found. Host backups are not visible from here.',
		'Δεν βρέθηκε PHP error log που μπορεί να διαβαστεί.' => 'No readable PHP error log was found.',
		'Δεν ελέγχεται' => 'Not checked',
		'Διευθύνσεις email, με κόμμα (έως 5)' => 'Email addresses, comma-separated (up to 5)',
		'Δοκιμαστικό email' => 'Test email',
		'Εντάξει' => 'OK',
		'Επανήλθαν' => 'Back to normal',
		'Επισκέπτες (Koko Analytics)' => 'Visitors (Koko Analytics)',
		'Επισκέπτες κάτω από % της συνηθισμένης εβδομάδας' => 'Visitors below % of a usual week',
		'Ημέρες χωρίς παραγγελία' => 'Days without an order',
		'Ημέρες χωρίς συγχρονισμό Book Feed' => 'Days without a Book Feed sync',
		'Κάποιες διευθύνσεις δεν ήταν έγκυρες και αφαιρέθηκαν.' => 'Some addresses were not valid and were removed.',
		'Καθυστερεί' => 'Late',
		'Καμία αποτυχημένη εργασία το τελευταίο 24ωρο, καμία σε καθυστέρηση.' => 'No failed job in the last 24 hours, none late.',
		'Καμία εργασία του WP-Cron δεν καθυστερεί πάνω από 3 ώρες.' => 'No WP-Cron job is more than 3 hours late.',
		'Καμία πληρωμένη ή σε αναμονή παραγγελία τις τελευταίες %1$d ημέρες. Τελευταία: %2$s.' => 'No paid or on-hold order in the last %1$d days. Latest: %2$s.',
		'Κανένα fatal σφάλμα PHP σε plugin της σουίτας το τελευταίο 24ωρο.' => 'No fatal PHP error in a suite plugin in the last 24 hours.',
		'Κατάσταση' => 'Status',
		'Κατάσταση και ρυθμίσεις:' => 'Status and settings:',
		'Κενό = το email διαχείρισης του site (Ρυθμίσεις → Γενικά). Τα email φεύγουν με το wp_mail(), άρα από το plugin αποστολής του site.' => 'Empty = the site\'s administration email (Settings → General). The emails go out with wp_mail(), so through the site\'s mail plugin.',
		'Κλειστό' => 'Off',
		'Κλειστό: κανένας έλεγχος' => 'Off: no checks',
		'Λειτουργία' => 'Mode',
		'Λιγότερες από 5 εβδομάδες δεδομένων για σύγκριση.' => 'Less than 5 weeks of data to compare.',
		'Μετά από αυτή δεν έχει περάσει κανένα email: έλεγξε το plugin αποστολής (π.χ. Mail Relay ή FluentSMTP).' => 'No email has gone through since: check the mail plugin (e.g. Mail Relay or FluentSMTP).',
		'Νέο κατάστημα: καμία παραγγελία παλαιότερη από %d ημέρες για σύγκριση.' => 'New shop: no order older than %d days to compare.',
		'Νέοι συναγερμοί' => 'New alerts',
		'Ο έλεγχος δεν έδωσε απάντηση.' => 'The check gave no answer.',
		'Ο έλεγχος δεν μπόρεσε να τρέξει.' => 'The check could not run.',
		'Ο ημερήσιος συγχρονισμός του Book Feed είναι κλειστός.' => 'The daily Book Feed sync is off.',
		'Οι έλεγχοι έτρεξαν.' => 'The checks ran.',
		'Οι έλεγχοι δεν έχουν τρέξει ακόμα. Πάτα «Έλεγχος τώρα».' => 'The checks have not run yet. Press «Check now».',
		'Οι έλεγχοι δεν τρέχουν.' => 'The checks do not run.',
		'Οι έλεγχοι τρέχουν κάθε ώρα και οι συναγερμοί φεύγουν με email.' => 'The checks run every hour and alerts are emailed.',
		'Οι έλεγχοι τρέχουν κάθε ώρα, αλλά κανένα email συναγερμού δεν φεύγει. Πιο κάτω φαίνεται το email που θα έφευγε.' => 'The checks run every hour, but no alert email goes out. The email that would have been sent is shown below.',
		'Οι ρυθμίσεις αποθηκεύτηκαν.' => 'Settings saved.',
		'Παραγγελίες' => 'Orders',
		'Παραλήπτες' => 'Recipients',
		'Παραλήπτες: %s' => 'Recipients: %s',
		'Πλήρες' => 'Full',
		'Πολύ λίγοι επισκέπτες για σύγκριση.' => 'Too few visitors to compare.',
		'Προγραμματισμένες εργασίες (Action Scheduler)' => 'Scheduled jobs (Action Scheduler)',
		'Ρυθμίσεις' => 'Settings',
		'Συναγερμός' => 'Alert',
		'Σφάλματα PHP της σουίτας' => 'PHP errors of the suite',
		'Τελευταία αποτυχία αποστολής email του site: %s.' => 'Last time an email of the site failed: %s.',
		'Τελευταίο email που δέχτηκε το wp_mail(): %s' => 'Last email accepted by wp_mail(): %s',
		'Τελευταίος έλεγχος: %s' => 'Last check: %s',
		'Τελευταίος ολοκληρωμένος συγχρονισμός: %1$s (πάνω από %2$d ημέρες).' => 'Last finished sync: %1$s (more than %2$d days).',
		'Τελευταίος συγχρονισμός: %s, χωρίς σφάλματα εργασίας.' => 'Last sync: %s, no job errors.',
		'Τι βρέθηκε' => 'What was found',
		'Το Site Alerts στέλνει στον διαχειριστή του καταστήματος email με αριθμούς για τη λειτουργία του site (παραγγελίες, επισκέπτες, εργασίες, αντίγραφα). Δεν αποθηκεύει και δεν στέλνει προσωπικά δεδομένα πελατών ή επισκεπτών.' => 'Site Alerts emails the shop\'s administrator figures about how the site runs (orders, visitors, jobs, backups). It stores and sends no personal data of customers or visitors.',
		'Το WP-Cron ίσως δεν τρέχει. Όσο ανοίγεις το wp-admin, ο έλεγχος τρέχει από εδώ, το πολύ μία φορά την ώρα.' => 'WP-Cron may not be running. While you open wp-admin, the check runs from here, at most once an hour.',
		'Το email που θα έφευγε (test mode)' => 'The email that would have been sent (test mode)',
		'Το email το έστειλε το Site Alerts (Noxpress). Ένα email όταν κάτι αλλάζει, μία υπενθύμιση αν μείνει ανοιχτό, ένα όταν επανέλθει.' => 'This email was sent by Site Alerts (Noxpress). One email when something changes, one reminder if it stays open, one when it is back to normal.',
		'Το plugin είναι κλειστό. Διάλεξε Test ή Live.' => 'The plugin is off. Choose Test or Live.',
		'Το site ήταν κλειστό (Maintenance Mode).' => 'The site was closed (Maintenance Mode).',
		'Το ίδιο το site σού στέλνει email όταν κάτι δεν πάει καλά. Ένα email όταν ξεκινά ένα πρόβλημα, μία υπενθύμιση αν μείνει ανοιχτό, ένα όταν επανέλθει. Κάθε έλεγχος εμφανίζεται μόνο αν υπάρχει η πηγή του σε αυτό το site.' => 'The site itself emails you when something is wrong. One email when a problem starts, one reminder if it stays open, one when it is back to normal. Each check appears only when its source exists on this site.',
		'Το δοκιμαστικό email απέτυχε. Το site δεν μπορεί να στείλει email αυτή τη στιγμή.' => 'The test email failed. The site cannot send email right now.',
		'Το δοκιμαστικό email δόθηκε για αποστολή. Αν δεν φτάσει σε λίγα λεπτά, έλεγξε το plugin αποστολής και τα spam.' => 'The test email was handed over for sending. If it does not arrive in a few minutes, check the mail plugin and the spam folder.',
		'Το κατάστημα ήταν σε άδεια (Checkout Extras).' => 'The shop was on vacation (Checkout Extras).',
		'Το πολύ email συναγερμού ανά 24ωρο' => 'Most alert emails per 24 hours',
		'Υπάρχει παραγγελία την τελευταία %d ημέρα.' => 'There is an order in the last %d day.',
		'Υπάρχουν παραγγελίες τις τελευταίες %d ημέρες.' => 'There are orders in the last %d days.',
		'Υπενθύμιση μετά από ημέρες' => 'Reminder after days',
		'Υπενθύμιση: ακόμα ανοιχτοί' => 'Reminder: still open',
		'εβδομαδιαίο' => 'weekly',
		'ημερήσιο' => 'daily',
		'μηνιαίο' => 'monthly',
		'♡ Στήριξε το Noxpress' => '♡ Support Noxpress',
	);

	public static function init(): void {
		add_filter( 'gettext_site-alerts', array( __CLASS__, 'filter' ), 10, 3 );
		add_filter( 'ngettext_site-alerts', array( __CLASS__, 'filter_n' ), 10, 5 );
	}

	/** Revenue Splitter is active (then only RS shows the language switch). */
	public static function rs_active(): bool {
		return class_exists( 'RS_Lang' ) || defined( 'RS_VERSION' );
	}

	/** Forgets the cached choice (after the language is changed). */
	public static function reset(): void {
		self::$lang = null;
	}

	/** 'el' | 'en' for a locale string. */
	public static function from_locale( string $locale ): string {
		return ( 0 === strpos( strtolower( $locale ), 'el' ) ) ? 'el' : 'en';
	}

	/** Sets the language of the texts that follow ('' = back to the user's). */
	public static function force( string $lang ): void {
		self::$forced = in_array( $lang, array( 'el', 'en' ), true ) ? $lang : '';
	}

	/** The forced language, '' when none. */
	public static function forced(): string {
		return self::$forced;
	}

	/** 'el' | 'en' for the current admin user. */
	public static function lang(): string {
		if ( '' !== self::$forced ) {
			return self::$forced;
		}
		if ( null !== self::$lang ) {
			return self::$lang;
		}
		$uid    = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
		$choice = $uid ? (string) get_user_meta( $uid, 'rs_lang', true ) : '';
		if ( 'el' === $choice || 'en' === $choice ) {
			$lang = $choice;
		} else {
			$locale = $uid && function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
			$lang   = self::from_locale( (string) $locale );
		}
		// Cache only once the user is known (not before set_current_user).
		if ( did_action( 'set_current_user' ) ) {
			self::$lang = $lang;
		}
		return $lang;
	}

	/** gettext_site-alerts filter. */
	public static function filter( $translation, $text, $domain ) {
		if ( 'site-alerts' === $domain && isset( self::$dict[ $text ] ) && 'en' === self::lang() ) {
			return self::$dict[ $text ];
		}
		return $translation;
	}

	/** ngettext_site-alerts filter: English plural rule (1 = singular). */
	public static function filter_n( $translation, $single, $plural, $number, $domain ) {
		if ( 'site-alerts' !== $domain || 'en' !== self::lang() ) {
			return $translation;
		}
		$key = ( 1 === (int) $number ) ? $single : $plural;
		return isset( self::$dict[ $key ] ) ? self::$dict[ $key ] : $translation;
	}
}
