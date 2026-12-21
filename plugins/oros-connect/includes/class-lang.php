<?php
/**
 * ORC_Lang — domain dictionary + gettext filter (pattern RS_Lang, compact).
 *
 * rs_lang (user meta) is READ only (Bible §9): 'el' | 'en' | ''/'auto'.
 * Only Revenue Splitter writes it. Without an explicit choice (or without
 * RS) the user's locale decides: el* → Greek (msgids pass through as they
 * are), anything else → English. Visitor texts are settings, not msgids
 * (Bible §14.17, ORC_Settings::text()).
 *
 * Dictionary keys are byte-identical to the msgids in the code (checked
 * with a script on every release — no Latin letters inside Greek words,
 * no duplicates, no missing keys).
 */

defined( 'ABSPATH' ) || exit;

final class ORC_Lang {

	/** Per-request cache: 'el' | 'en'. */
	private static $lang = null;

	private static $dict = array(
		'Modules' => 'Modules',
		'Newsletter' => 'Newsletter',
		'Εργαλεία' => 'Tools',
		'orOS Connect' => 'orOS Connect',
		'Ρυθμίσεις' => 'Settings',
		'Όταν γράφεσαι στο newsletter μας (φόρμα εγγραφής ή κουτάκι στο ταμείο), το email σου, το όνομά σου αν το δώσεις και η γλώσσα σου στέλνονται στη λίστα μας στο orOS Newsletter μέσω του relay του orOS (Cloudflare Workers). Εκεί κρατιούνται κρυπτογραφημένα μέχρι να τα παραλάβουμε, και μετά διαγράφονται από το relay. Θα λάβεις email επιβεβαίωσης, και κάθε email μας έχει σύνδεσμο διαγραφής.' => 'When you subscribe to our newsletter (sign-up form or checkbox at checkout), your email, your name if you give it and your language are sent to our list in orOS Newsletter through the orOS relay (Cloudflare Workers). They are kept there encrypted until we collect them, and then deleted from the relay. You will get a confirmation email, and every email we send has an unsubscribe link.',
		'Στις παραγγελίες κρατάμε πότε δόθηκε η συναίνεση στο ταμείο και το κείμενό της, ως απόδειξη της συναίνεσης.' => 'In orders we keep when the consent was given at checkout and its text, as proof of the consent.',
		'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.' => 'You do not have access to this page.',
		'Σύνδεση του site με το orOS. Κάθε module ενεργοποιείται χωριστά· όσα είναι κλειστά δεν φορτώνουν τίποτα.' => 'Connects the site to orOS. Each module is switched on separately; the ones that are off load nothing.',
		'Το ORC_DISABLE είναι ενεργό στο wp-config.php: καμία φόρμα, κανένα κουτάκι στο ταμείο και καμία αποστολή.' => 'ORC_DISABLE is on in wp-config.php: no form, no checkbox at checkout and no sends.',
		'Ενεργό' => 'On',
		'Κλειστό' => 'Off',
		'Φόρμα εγγραφής (μπλοκ, shortcode, widget) και κουτάκι στο ταμείο, που στέλνουν νέους συνδρομητές στη λίστα σου στο orOS Newsletter.' => 'Sign-up form (block, shortcode, widget) and a checkbox at checkout that send new subscribers to your list in orOS Newsletter.',
		'Ενεργοποίηση' => 'Switch on',
		'Stock ledger' => 'Stock ledger',
		'Κάθε αλλαγή αποθέματος του καταστήματος στο orOS Stock, και αλλαγές από το orOS κατά διαφορά, χωρίς χαμένες πωλήσεις.' => 'Every stock change of the shop in orOS Stock, and changes from orOS as differences, with no lost sales.',
		'Receipt link' => 'Receipt link',
		'Ο ΜΑΡΚ και το PDF της απόδειξης από το orOS Invoices στον λογαριασμό του πελάτη και στο email.' => 'The ΜΑΡΚ and the receipt PDF from orOS Invoices in the customer\'s account and email.',
		'Inbox' => 'Inbox',
		'Νέες παραγγελίες, υπαναχωρήσεις και χαμηλό απόθεμα στο Today του orOS.' => 'New orders, withdrawals and low stock in orOS Today.',
		'Σύντομα' => 'Coming soon',
		'Λειτουργία' => 'Mode',
		'Δοκιμή: μόνο οι διαχειριστές βλέπουν τη φόρμα και το κουτάκι στο ταμείο' => 'Test: only managers see the form and the checkbox at checkout',
		'Ενεργό για όλους' => 'Live for everyone',
		'Ανενεργό: τίποτα στο site (οι συναινέσεις που δόθηκαν ήδη στέλνονται κανονικά)' => 'Off: nothing on the site (consents already given are still sent)',
		'Γλώσσα των κειμένων για τους επισκέπτες' => 'Language of the visitor texts',
		'Αυτόματα, από τη γλώσσα του site' => 'Automatic, from the site language',
		'Ελληνικά' => 'Greek',
		'English' => 'English',
		'Αποθήκευση ρυθμίσεων' => 'Save settings',
		'English (κενό = το ελληνικό)' => 'English (empty = the Greek one)',
		'Το module Newsletter είναι κλειστό. Οι ρυθμίσεις αποθηκεύονται, αλλά τίποτα δεν φαίνεται στο site μέχρι να το ενεργοποιήσεις στα Modules.' => 'The Newsletter module is off. Settings are saved, but nothing shows on the site until you switch it on in Modules.',
		'Σύνδεση με το orOS' => 'Connection to orOS',
		'Στο orOS: Newsletter → η λίστα σου → Subscribe link → ενεργοποίησε τη φόρμα εγγραφής.' => 'In orOS: Newsletter → your list → Subscribe link → turn the sign-up form on.',
		'Αντέγραψε το «HTML για το site σου» (ή μόνο τη διεύθυνση https://…/nl/s/…).' => 'Copy the «HTML for your site» (or only the address https://…/nl/s/…).',
		'Επικόλλησέ το εδώ. Κρατάμε μόνο τη διεύθυνση εγγραφής.' => 'Paste it here. Only the sign-up address is kept.',
		'Διεύθυνση εγγραφής' => 'Sign-up address',
		'Έλεγχος σύνδεσης' => 'Check connection',
		'Μετά την εγγραφή ο επισκέπτης βλέπει τη σελίδα ευχαριστίας που όρισες στο orOS (Subscribe link → σελίδα ευχαριστίας), αλλιώς ένα απλό μήνυμα του orOS. Το orOS στέλνει το email επιβεβαίωσης.' => 'After signing up the visitor sees the thank-you page you set in orOS (Subscribe link → thank-you page), otherwise a plain orOS message. orOS sends the confirmation email.',
		'Φόρμα εγγραφής' => 'Sign-up form',
		'Πεδίο για όνομα (προαιρετικό για τον επισκέπτη)' => 'Name field (optional for the visitor)',
		'Αναδυόμενο παράθυρο (popup)' => 'Popup',
		'Η φόρμα και σε αναδυόμενο παράθυρο, σε όλες τις σελίδες του site' => 'The form in a popup too, on every page of the site',
		'Ανοίγει μετά από (δευτερόλεπτα, 5–300)' => 'Opens after (seconds, 5–300)',
		'ή όταν διαβαστεί το (% της σελίδας, 0 = μόνο ο χρόνος)' => 'or once the visitor has read (% of the page, 0 = time only)',
		'Το πολύ μία φορά κάθε (ημέρες, 1–365)' => 'At most once every (days, 1–365)',
		'Τίτλος του popup (κενό = ο τίτλος της φόρμας)' => 'Popup title (empty = the form\'s title)',
		'Κείμενο του popup (κενό = το κείμενο της φόρμας)' => 'Popup text (empty = the form\'s text)',
		'Κουμπί κλεισίματος (για αναγνώστες οθόνης)' => 'Close button (for screen readers)',
		'Δεν ανοίγει στο καλάθι, στο ταμείο, στον λογαριασμό του πελάτη ούτε σε σελίδα που έχει ήδη τη φόρμα. Ο browser του επισκέπτη θυμάται πότε το είδε (localStorage, χωρίς cookie και χωρίς τίποτα στον server)· μετά την εγγραφή δεν ξαναφαίνεται. Για δοκιμή: πρόσθεσε ?orc_popup=1 στη διεύθυνση μιας σελίδας.' => 'It never opens on the cart, the checkout, the customer\'s account or a page that already has the form. The visitor\'s browser remembers when it showed (localStorage, no cookie and nothing on the server); after a sign-up it does not show again. To test it: add ?orc_popup=1 to the address of a page.',
		'Δίνεις κουπόνι καλωσορίσματος; Γράψ\' το στο κείμενο του popup και βάλε το κουπόνι στο email καλωσορίσματος της λίστας στο orOS Newsletter.' => 'Giving a welcome coupon? Say so in the popup text and put the coupon in the list\'s welcome email in orOS Newsletter.',
		'Το popup δεν φαίνεται μέχρι να μπει η διεύθυνση εγγραφής του orOS.' => 'The popup does not show until the orOS sign-up address is set.',
		'Αν το site δείχνει τη φόρμα σε αναδυόμενο παράθυρο, ο browser σου κρατά τοπικά (localStorage) πότε το είδες, για να μην ξαναφανεί για λίγο καιρό. Δεν είναι cookie και δεν στέλνεται πουθενά.' => 'If the site shows the form in a popup, your browser keeps locally (localStorage) when you saw it, so that it does not show again for a while. It is not a cookie and it is not sent anywhere.',
		'Τίτλος' => 'Title',
		'Κείμενο πάνω από τη φόρμα' => 'Text above the form',
		'Πεδίο email' => 'Email field',
		'Πεδίο ονόματος' => 'Name field',
		'Κουμπί' => 'Button',
		'Σημείωση κάτω από τη φόρμα' => 'Note under the form',
		'Πού μπαίνει: το μπλοκ «Newsletter (orOS)», το shortcode [oros_newsletter] (title="no" χωρίς τίτλο, name="yes|no") ή το widget «Newsletter (orOS)».' => 'Where it goes: the «Newsletter (orOS)» block, the [oros_newsletter] shortcode (title="no" without the title, name="yes|no") or the «Newsletter (orOS)» widget.',
		'Ταμείο' => 'Checkout',
		'Κουτάκι newsletter στο ταμείο (ατσέκαρτο), στο κλασικό ταμείο και στο μπλοκ Checkout' => 'Newsletter checkbox at checkout (unticked), in the classic checkout and the Checkout block',
		'Κείμενο του κουτιού' => 'Checkbox text',
		'Ο πελάτης στέλνεται στο orOS όταν πληρωθεί η παραγγελία (σε επεξεργασία ή ολοκληρωμένη), με το email και το όνομα χρέωσης. Η συναίνεση μένει στην παραγγελία.' => 'The customer is sent to orOS when the order is paid (processing or completed), with the billing email and name. The consent stays in the order.',
		'Επιβεβαίωση' => 'Confirmation',
		'Email επιβεβαίωσης και για όσους γράφονται από το ταμείο (double opt-in)' => 'Confirmation email for checkout sign-ups too (double opt-in)',
		'Κλειστό: η συναίνεση στο ταμείο αρκεί και ο πελάτης γράφεται κατευθείαν. Για να το δεχτεί το orOS, η εγγραφή υπογράφεται με το κλειδί καταστήματος, που μπαίνει και στη λίστα στο orOS· χωρίς κλειδί, στέλνεται email επιβεβαίωσης σε όλους.' => 'Off: the consent at checkout is enough and the customer is subscribed directly. For orOS to accept that, the sign-up is signed with the shop key, which also goes into the list in orOS; without a key, everyone gets a confirmation email.',
		'Κλειδί καταστήματος' => 'Shop key',
		'32 γράμματα και αριθμοί' => '32 letters and digits',
		'Νέο κλειδί' => 'New key',
		'Το ίδιο κλειδί μπαίνει και στο orOS, στη λίστα (Subscribe link). Κράτα το μυστικό: όποιος το έχει μπορεί να γράφει emails στη λίστα χωρίς επιβεβαίωση.' => 'The same key goes into orOS, in the list (Subscribe link). Keep it secret: whoever has it can add emails to the list without confirmation.',
		'Τελευταίες αποστολές από το ταμείο' => 'Latest sends from checkout',
		'Πότε' => 'When',
		'Παραγγελία' => 'Order',
		'Αποτέλεσμα' => 'Result',
		'Προσπάθεια' => 'Try',
		'Καμία αποστολή ακόμα.' => 'No sends yet.',
		'Backup ρυθμίσεων' => 'Settings backup',
		'Εισαγωγή ρυθμίσεων (JSON)' => 'Import settings (JSON)',
		'Εξαγωγή ρυθμίσεων (JSON)' => 'Export settings (JSON)',
		'Χωρίς το κλειδί καταστήματος: μετά την εισαγωγή το υπάρχον κλειδί μένει όπως είναι.' => 'Without the shop key: after an import the current key stays as it is.',
		'Ιστορικό αποστολών' => 'Send log',
		'Κρατά τις τελευταίες 50 προσπάθειες, χωρίς emails.' => 'Keeps the last 50 attempts, without emails.',
		'Καθαρισμός ιστορικού' => 'Clear the log',
		'Για developers' => 'For developers',
		'Η φόρμα εγγραφής.' => 'The sign-up form.',
		'(φίλτρο)' => '(filter)',
		'Αλλάζει ένα κείμενο του επισκέπτη: ( $text, $key, $lang ).' => 'Changes a visitor text: ( $text, $key, $lang ).',
		'(action)' => '(action)',
		'Μετά από κάθε αποστολή από το ταμείο: ( $order_id, $result ).' => 'After each send from checkout: ( $order_id, $result ).',
		'Στο wp-config.php: σταματά τις φόρμες, το κουτάκι στο ταμείο, τις αποστολές, τις Προσφορές και τα Δεδομένα για orOS.' => 'In wp-config.php: stops the forms, the checkbox at checkout, the sends, Offers and Data for orOS.',
		'Οι ρυθμίσεις αποθηκεύτηκαν.' => 'Settings saved.',
		'Νέο κλειδί καταστήματος: βάλε το ίδιο και στο orOS. Το παλιό δεν ισχύει πια.' => 'New shop key: put the same one in orOS. The old one no longer works.',
		'Το ιστορικό καθαρίστηκε.' => 'The log was cleared.',
		'Άγνωστη ενέργεια.' => 'Unknown action.',
		'Δεν βρέθηκε διεύθυνση εγγραφής του orOS (https://…/nl/s/ και 16 γράμματα ή αριθμοί). Η διεύθυνση άδειασε.' => 'No orOS sign-up address was found (https://…/nl/s/ and 16 letters or digits). The address was cleared.',
		'Το κλειδί καταστήματος θέλει ακριβώς 32 λατινικά γράμματα ή αριθμούς. Δεν κρατήθηκε.' => 'The shop key needs exactly 32 Latin letters or digits. It was not kept.',
		'Το κουτάκι στο ταμείο δεν φαίνεται μέχρι να μπει η διεύθυνση εγγραφής του orOS.' => 'The checkbox at checkout does not show until the orOS sign-up address is set.',
		'Δεν υπάρχει διεύθυνση εγγραφής για έλεγχο.' => 'There is no sign-up address to check.',
		'✓ Το orOS απάντησε: η λίστα υπάρχει και δέχεται εγγραφές.' => '✓ orOS answered: the list exists and accepts sign-ups.',
		'✗ Ο έλεγχος απέτυχε: %1$s (HTTP %2$d).' => '✗ The check failed: %1$s (HTTP %2$d).',
		'Το αρχείο είναι πολύ μεγάλο.' => 'The file is too large.',
		'Δεν επιλέχθηκε αρχείο JSON.' => 'No JSON file was chosen.',
		'Το αρχείο δεν είναι έγκυρο JSON.' => 'The file is not valid JSON.',
		'Μη έγκυρο αρχείο backup (λείπουν οι ρυθμίσεις του orOS Connect).' => 'Invalid backup file (the orOS Connect settings are missing).',
		'Η εισαγωγή ολοκληρώθηκε.' => 'Import completed.',
		'Made with ❤ by %s' => 'Made with ❤ by %s',
		'More plugins at' => 'More plugins at',
		'♡ Στήριξε το Noxpress' => '♡ Support Noxpress',
		'Noxpress Dashboard' => 'Noxpress Dashboard',
		'Λειτουργία δοκιμής: μόνο οι διαχειριστές βλέπουν τη φόρμα.' => 'Test mode: only managers see the form.',
		'orOS Connect: η φόρμα newsletter δεν έχει ακόμα τη διεύθυνση εγγραφής του orOS (Noxpress → orOS Connect → Newsletter).' => 'orOS Connect: the newsletter form does not have the orOS sign-up address yet (Noxpress → orOS Connect → Newsletter).',
		'orOS Connect: η φόρμα newsletter είναι κλειστή (λειτουργία «Ανενεργό»).' => 'orOS Connect: the newsletter form is off («Off» mode).',
		'Newsletter: ο πελάτης στάλθηκε στη λίστα του orOS.' => 'Newsletter: the customer was sent to the orOS list.',
		'Newsletter: η αποστολή στο orOS απέτυχε (%s).' => 'Newsletter: sending to orOS failed (%s).',
		'στάλθηκε στο orOS' => 'sent to orOS',
		'απέτυχε' => 'failed',
		'σε αναμονή' => 'queued',
		'θα σταλεί όταν πληρωθεί η παραγγελία' => 'will be sent when the order is paid',
		'Newsletter:' => 'Newsletter:',
		'συναίνεση στο ταμείο, %s' => 'consent at checkout, %s',
		'εντάξει' => 'OK',
		'άκυρο email' => 'invalid email',
		'η διεύθυνση εγγραφής δεν ισχύει ή η φόρμα έκλεισε στο orOS' => 'the sign-up address is not valid or the form was turned off in orOS',
		'πολλά αιτήματα, νέα προσπάθεια αργότερα' => 'too many requests, will try again later',
		'οι εγγραφές δεν είναι διαθέσιμες στο relay του orOS' => 'sign-ups are not available on the orOS relay',
		'σφάλμα του relay' => 'relay error',
		'δεν υπήρξε σύνδεση' => 'no connection',
		'το module ή η διεύθυνση λείπει' => 'the module or the address is missing',
		'Newsletter (orOS)' => 'Newsletter (orOS)',
		'Φόρμα εγγραφής στη λίστα σου στο orOS Newsletter.' => 'Sign-up form for your list in orOS Newsletter.',
		'Τίτλος (κενό = ο τίτλος των ρυθμίσεων):' => 'Title (empty = the title in the settings):',
		'Τα κείμενα και η διεύθυνση του orOS ρυθμίζονται στο Noxpress → orOS Connect.' => 'The texts and the orOS address are set in Noxpress → orOS Connect.',
		// Offers (1.1.0).
		'Προσφορές' => 'Offers',
		'Τα αιτήματα «Ενδιαφέρομαι» του Publishing Quote γίνονται πρόχειρες προσφορές στο orOS. Το orOS τα παίρνει όταν είναι ανοιχτό, και η προσφορά φεύγει μόνο όταν τη στείλεις εσύ.' => 'Publishing Quote «I\'m interested» requests become draft offers in orOS. orOS collects them while it is open, and an offer goes out only when you send it.',
		'Το module Προσφορές είναι κλειστό: το orOS δεν μπορεί να πάρει τίποτα μέχρι να το ενεργοποιήσεις στα Modules.' => 'The Offers module is off: orOS cannot collect anything until you switch it on in Modules.',
		'Το Publishing Quote δεν είναι ενεργό. Οι Προσφορές παίρνουν τα αιτήματα «Ενδιαφέρομαι» από αυτό.' => 'Publishing Quote is not active. Offers take the «I\'m interested» requests from it.',
		'Πώς δουλεύει' => 'How it works',
		'Ο επισκέπτης πατά «Ενδιαφέρομαι» στο Publishing Quote. Το αίτημα μένει στο site και σου έρχεται email.' => 'The visitor presses «I\'m interested» in Publishing Quote. The request stays on the site and you get an email.',
		'Όταν ανοίγεις το orOS, παίρνει τα νέα αιτήματα, φτιάχνει από το καθένα πρόχειρη προσφορά και επαφή, και τα μαρκάρει «Στο orOS».' => 'When you open orOS, it collects the new requests, makes a draft offer and a contact from each, and marks them «In orOS».',
		'Ελέγχεις την προσφορά στο orOS και τη στέλνεις εσύ. Η ανάλυση μπαίνει ως εσωτερική σημείωση και δεν φεύγει ποτέ προς τον πελάτη.' => 'You check the offer in orOS and send it yourself. The breakdown goes in as an internal note and never goes to the customer.',
		'Διεύθυνση του site' => 'Site address',
		'Το orOS χρησιμοποιεί τα κλειδιά WooCommerce REST που ήδη έχει για το κατάστημα (Stock → WooCommerce). Με κλειδί «Ανάγνωση» μόνο διαβάζει· για να μαρκάρει τα αιτήματα «Στο orOS» χρειάζεται «Ανάγνωση/Εγγραφή».' => 'orOS uses the WooCommerce REST keys it already has for the shop (Stock → WooCommerce). With a «Read» key it only reads; to mark requests «In orOS» it needs «Read/Write».',
		'Κλειδιά REST' => 'REST keys',
		'Χωρίς WooCommerce, το orOS συνδέεται με ένα Application Password ενός διαχειριστή (Χρήστες → Προφίλ → Application Passwords).' => 'Without WooCommerce, orOS connects with an Application Password of an administrator (Users → Profile → Application Passwords).',
		'Application Passwords' => 'Application Passwords',
		'Η εισαγωγή αιτημάτων ως προσφορές ετοιμάζεται στο orOS. Μέχρι τότε τα αιτήματα μένουν στο Publishing Quote → Αιτήματα και έρχονται με email.' => 'Importing requests as offers is being prepared in orOS. Until then the requests stay in Publishing Quote → Requests and arrive by email.',
		'Κατάσταση' => 'Status',
		'Νέα αιτήματα που περιμένουν το orOS: %d' => 'New requests waiting for orOS: %d',
		'Τελευταία φορά που τα πήρε το orOS: %s (1 αίτημα).' => 'Last collected by orOS: %s (1 request).',
		'Τελευταία φορά που τα πήρε το orOS: %1$s (%2$d αιτήματα).' => 'Last collected by orOS: %1$s (%2$d requests).',
		'Το orOS δεν έχει πάρει ακόμα αιτήματα.' => 'orOS has not collected any requests yet.',
		'Όλα τα αιτήματα' => 'All requests',
		'Τα αιτήματα του Publishing Quote για το orOS (state=new|contact|oros|closed|all, limit, page). Μόνο για διαχειριστές.' => 'The Publishing Quote requests for orOS (state=new|contact|oros|closed|all, limit, page). Managers only.',
		'Αλλάζει την κατάσταση ενός αιτήματος: { state, note }.' => 'Changes the state of a request: { state, note }.',
		'Δεδομένα για orOS' => 'Data for orOS',
		'Πωλήσεις, απόθεμα, μερίσματα, κόστη και παρακαταθήκες στο app «Κατάστημα» του orOS. Μόνο ανάγνωση, με το κλειδί WooCommerce που ήδη έχει το orOS, χωρίς στοιχεία πελατών.' => 'Sales, stock, creator shares, costs and consignments in the «Shop» app of orOS. Read only, with the WooCommerce key orOS already has, with no customer data.',
		'Το module Δεδομένα για orOS είναι κλειστό: το orOS δεν μπορεί να διαβάσει τίποτα μέχρι να το ενεργοποιήσεις στα Modules.' => 'The Data for orOS module is off: orOS cannot read anything until you switch it on in Modules.',
		'Αυτό το site δεν έχει Abilities API (WordPress 6.9+). Το module χρειάζεται τις ικανότητες ανάγνωσης των plugins.' => 'This site has no Abilities API (WordPress 6.9+). The module needs the plugins\' read abilities.',
		'Όταν ανοίγεις το orOS, και κάθε 15 λεπτά όσο είναι ανοιχτό, ζητά από το site τα σύνολα των περιοχών που επιτρέπεις εδώ.' => 'When you open orOS, and every 15 minutes while it is open, it asks the site for the totals of the areas you allow here.',
		'Το site απαντά με τις ικανότητες ανάγνωσης των ίδιων των plugins (Store Pulse, Revenue Splitter, Production Ledger, Trade Accounts, Events, Pre-Orders). Τίποτα δεν αλλάζει στο site.' => 'The site answers with the plugins\' own read abilities (Store Pulse, Revenue Splitter, Production Ledger, Trade Accounts, Events, Pre-Orders). Nothing changes on the site.',
		'Ονόματα, email, τηλέφωνα και διευθύνσεις πελατών δεν φεύγουν ποτέ από εδώ. Κάθε απάντηση φυλάγεται 5 λεπτά.' => 'Customers\' names, emails, phones and addresses never leave from here. Each answer is kept for 5 minutes.',
		'Τι μπορεί να διαβάσει το orOS' => 'What orOS may read',
		'το plugin που το δίνει δεν είναι ενεργό' => 'the plugin that provides it is not active',
		'Το orOS χρησιμοποιεί το κλειδί WooCommerce REST «Ανάγνωση» που ήδη έχει για το κατάστημα (Ρυθμίσεις › Συνδεδεμένες υπηρεσίες). Δεν χρειάζεται κλειδί με εγγραφή.' => 'orOS uses the WooCommerce REST «Read» key it already has for the shop (Settings › Connected services). No key with write access is needed.',
		'Τελευταία ανάγνωση από το orOS: %s' => 'Last read by orOS: %s',
		'Το orOS δεν έχει διαβάσει ακόμα.' => 'orOS has not read anything yet.',
		'Πωλήσεις (σήμερα, μήνας, χρονιά)' => 'Sales (today, month, year)',
		'Πωλήσεις ανά τίτλο' => 'Sales per title',
		'Απόθεμα' => 'Stock',
		'Μερίσματα δημιουργών' => 'Creator shares',
		'Κόστη και αποτέλεσμα' => 'Costs and result',
		'Βιβλιοπωλεία και παρακαταθήκες' => 'Bookstores and consignments',
		'Ημερομηνίες: εκδηλώσεις και κυκλοφορίες προπαραγγελιών' => 'Dates: events and pre-order releases',
		'Κουπόνια: χρήσεις και έκπτωση (μόνο αριθμοί)' => 'Coupons: uses and discount (numbers only)',
		'Εγκαταλελειμμένα καλάθια (μόνο αριθμοί)' => 'Abandoned carts (numbers only)',
		'Τα σύνολα του καταστήματος για το orOS (areas=sales,titles,stock,splits,costs,bookstores, fresh=1). Μόνο ανάγνωση, μόνο για διαχειριστές.' => 'The shop\'s totals for orOS (areas=sales,titles,stock,splits,costs,bookstores, fresh=1). Read only, managers only.',
		'Ποιες περιοχές είναι ανοιχτές και ποια plugins τις δίνουν.' => 'Which areas are on and which plugins provide them.',
		// 1.5.0: privacy.
		'orOS Connect: η διεύθυνση μπορεί να είναι εγγεγραμμένη στη λίστα του orOS Newsletter. Το site δεν έχει πρόσβαση εκεί: διάγραψέ την από τη λίστα στο orOS.' => 'orOS Connect: the address may be subscribed to the orOS Newsletter list. The site cannot reach it: remove the address from the list in orOS.',
		'orOS Connect: κρατήθηκε η συναίνεση για το newsletter σε %d παραγγελίες, ως απόδειξη της συναίνεσης (ΓΚΠΔ άρθρο 7 παρ. 1). Σβήνεται μαζί με την παραγγελία, ή αμέσως αν ενεργοποιήσεις τη διαγραφή προσωπικών δεδομένων από τις παραγγελίες στις ρυθμίσεις του WooCommerce.' => 'orOS Connect: the newsletter consent was kept on %d orders, as proof of consent (GDPR art. 7(1)). It goes with the order, or at once if you turn on removing personal data from orders in the WooCommerce settings.',
		'orOS Connect: συναίνεση newsletter' => 'orOS Connect: newsletter consent',
		'Γλώσσα' => 'Language',
		'Κείμενο συναίνεσης' => 'Consent text',
		'Στάλθηκε στο orOS Newsletter' => 'Sent to orOS Newsletter',
		'Συναίνεση' => 'Consent',
		// 1.7.0: orOS Πίνακας.
		'Πίνακας orOS: τι θέλει προσοχή' => 'orOS Πίνακας: what needs attention',
		'Κανόνες που φτιάχνουν τα σήματα «Προσοχή» για τον Πίνακα του orOS και για το widget feed. Ισχύουν όταν η περιοχή «Τι θέλει προσοχή» είναι ανοιχτή.' => 'Rules that make the «Attention» signals for the orOS Πίνακας and the widget feed. They apply when the area «What needs attention» is on.',
		'Widget feed (ανοιχτό πρότυπο του Πίνακα, ίδιο κλειδί)' => 'Widget feed (open Πίνακας standard, same key)',
		'Τι θέλει προσοχή (σήματα για τον Πίνακα του orOS)' => 'What needs attention (signals for the orOS Πίνακας)',
		'Widgets για τον Πίνακα του orOS' => 'Widgets for the orOS Πίνακας',
		'Παραγγελία σε επεξεργασία πάνω από' => 'Order processing for more than',
		'ημέρες' => 'days',
		'Παραγγελία σε αναμονή πληρωμής πάνω από' => 'Order pending payment for more than',
		'ώρες' => 'hours',
		'Παραγγελία σε αναμονή πάνω από' => 'Order on hold for more than',
		'Χωρίς τις παραγγελίες εκκαθάρισης παρακαταθηκών (Trade Accounts): μένουν σε αναμονή μέχρι να πληρώσει το βιβλιοπωλείο και τις δείχνουν οι κανόνες των παρακαταθηκών.' => 'Without the settlement orders of consignments (Trade Accounts): they stay on hold until the bookstore pays, and the consignment rules show them.',
		'Δικαιούχοι που είναι το ίδιο το κατάστημα (δεν μετρούν ως οφειλή, χωρισμένοι με κόμμα):' => 'Beneficiaries that are the shop itself (not counted as owed, comma-separated):',
		'Εξαντλημένα προϊόντα' => 'Products out of stock',
		'Χαμηλό απόθεμα (όριο του Store Pulse)' => 'Low stock (Store Pulse threshold)',
		'Οφειλές σε δημιουργούς (Revenue Splitter) από' => 'Owed to creators (Revenue Splitter) from',
		'σε νόμισμα του καταστήματος' => 'in the shop\'s currency',
		'Παρακαταθήκες που έληξαν (Trade Accounts)' => 'Consignments past their date (Trade Accounts)',
		'Ποσά προς είσπραξη από βιβλιοπωλεία' => 'Amounts to collect from bookstores',
		'Ενημερώσεις WordPress, plugins και θεμάτων' => 'WordPress, plugin and theme updates',
		'Λήξη υποστήριξης της PHP σε λιγότερο από' => 'PHP support ending in less than',
		'Χωρίς cache σελίδων' => 'No page cache',
		'Preload του Fast Pages που τρέχει πάνω από' => 'Fast Pages preload running for more than',
		'Καθυστερημένες εργασίες WP-Cron πάνω από' => 'WP-Cron tasks late by more than',
		'Τελευταίο backup (Data Migrator) παλαιότερο από' => 'Last backup (Data Migrator) older than',
		'Λήξη του πιστοποιητικού SSL σε λιγότερο από' => 'SSL certificate expires in less than',
		'Σοβαρά σφάλματα PHP / WooCommerce τις τελευταίες 24 ώρες' => 'Fatal PHP / WooCommerce errors in the last 24 hours',
		'Κρίσιμα θέματα στην Υγεία ιστότοπου' => 'Critical issues in Site Health',
	);

	public static function init(): void {
		add_filter( 'gettext_oros-connect', array( __CLASS__, 'filter' ), 10, 3 );
	}

	/** 'el' | 'en' for a locale string. */
	public static function from_locale( string $locale ): string {
		return ( 0 === strpos( strtolower( $locale ), 'el' ) ) ? 'el' : 'en';
	}

	/** 'el' | 'en' for the current user (admin screens, manager notes). */
	public static function lang(): string {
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

	/** gettext_oros-connect filter. */
	public static function filter( $translation, $text, $domain ) {
		if ( 'oros-connect' === $domain && isset( self::$dict[ $text ] ) && 'en' === self::lang() ) {
			return self::$dict[ $text ];
		}
		return $translation;
	}
}
