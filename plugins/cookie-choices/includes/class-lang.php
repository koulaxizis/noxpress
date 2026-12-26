<?php
/**
 * CKC_Lang — admin dictionary + gettext filter (pattern RS_Lang, compact).
 *
 * rs_lang (user meta) is READ (Bible §9): 'el' | 'en' | ''/'auto'. Only
 * Revenue Splitter writes it. Without an explicit choice the user's locale
 * decides: el* → Greek (msgids pass through as they are), anything else →
 * English. Visitor texts (banner, dialog) do not go through here: they
 * follow the page language (CKC_Front::texts()).
 *
 * Dictionary keys are byte-identical to the msgids in the code.
 */

defined( 'ABSPATH' ) || exit;

final class CKC_Lang {

	/** Per-request cache: 'el' | 'en'. */
	private static $lang = null;

	private static $dict = array(
		'Advanced: τα tags της Google φορτώνουν πριν την επιλογή και στέλνουν σήματα χωρίς cookies' => 'Advanced: Google tags load before the choice and send cookieless pings',
		'Banner' => 'Banner',
		'Banner cookies' => 'Cookie banner',
		'Banner που βλέπουν οι επισκέπτες: %s' => 'Banner visitors see: %s',
		'Banner συγκατάθεσης για cookies με τρία ίσα κουμπιά. Ό,τι στέλνει δεδομένα σε τρίτους περιμένει την επιλογή του επισκέπτη, και η επιλογή γίνεται στον browser, ώστε η page cache να μένει σωστή.' => 'A cookie consent banner with three equal buttons. Whatever sends data to third parties waits for the visitor\'s choice, and the choice is made in the browser, so the page cache stays correct.',
		'Basic (προτείνεται): τα tags της Google περιμένουν την επιλογή' => 'Basic (recommended): Google tags wait for the choice',
		'Cookie %d: λείπει το όνομα.' => 'Cookie %d: the name is missing.',
		'Cookie Choices' => 'Cookie Choices',
		'Cookie Choices: κανένα banner cookies δεν φαίνεται στους επισκέπτες, αλλά η λίστα έχει cookies που θέλουν συγκατάθεση.' => 'Cookie Choices: visitors see no cookie banner, but the list has cookies that need consent.',
		'Cookies και αποθήκευση' => 'Cookies and storage',
		'Cookies του παλιού banner που φεύγουν με την αλλαγή (δεν φαίνονται στους επισκέπτες): %s' => 'Cookies of the old banner that go away with the switch (not shown to visitors): %s',
		'Google Consent Mode v2' => 'Google Consent Mode v2',
		'Handles' => 'Handles',
		'Hash κειμένου' => 'Text hash',
		'Iframes' => 'Iframes',
		'Iframes του YouTube, Vimeo, Spotify, SoundCloud, Google Maps κ.ά. γίνονται κουμπί «Φόρτωση μόνο αυτού» μέχρι τη συγκατάθεση για Marketing' => 'Iframes of YouTube, Vimeo, Spotify, SoundCloud, Google Maps and others become a «Load only this» button until Marketing consent',
		'Live' => 'Live',
		'Live: για όλους τους επισκέπτες' => 'Live: for every visitor',
		'Made with ❤ by %s' => 'Made with ❤ by %s',
		'Marketing' => 'Marketing',
		'More plugins at' => 'More plugins at',
		'Noxpress Dashboard' => 'Noxpress Dashboard',
		'Test' => 'Test',
		'Test: banner και μπλοκάρισμα μόνο για διαχειριστές' => 'Test: banner and blocking for administrators only',
		'WP Consent API' => 'WP Consent API',
		'Άγνωστη ενέργεια.' => 'Unknown action.',
		'Άδειασμα λίστας' => 'Empty the list',
		'Άνοιγμα' => 'Open',
		'Έγινε: το Cookie Choices δείχνει το banner σε όλους, το CookieYes απενεργοποιήθηκε και η page cache άδειασε. Αν ο host σου έχει δική του cache στον server (π.χ. nginx), άδειασέ την κι αυτή από τον πίνακά του. Άνοιξε το site σε ιδιωτικό παράθυρο για να το δεις.' => 'Done: Cookie Choices shows the banner to everyone, CookieYes was deactivated and the page cache was emptied. If your host has its own server cache (for example nginx), empty it too from the host\'s panel. Open the site in a private window to see it.',
		'Έκδοση πολιτικής' => 'Policy version',
		'Έκδοση πολιτικής: %d' => 'Policy version: %d',
		'Έλεγχος' => 'Check',
		'Έλεγχος σελίδων' => 'Page check',
		'Όλοι οι επισκέπτες βλέπουν το banner, και ό,τι στέλνει δεδομένα σε τρίτους περιμένει την επιλογή τους.' => 'Every visitor sees the banner, and whatever sends data to third parties waits for their choice.',
		'Όνομα' => 'Name',
		'Όσο το CookieYes είναι ενεργό, το Cookie Choices μένει σε Test. Δοκίμασε πρώτα το banner ως διαχειριστής (και «Έλεγχος σελίδων»). Η αλλαγή γίνεται σε ένα βήμα: ενεργοποιεί το Cookie Choices για όλους, απενεργοποιεί το CookieYes και καθαρίζει την page cache, ώστε να μη μείνει ούτε στιγμή χωρίς banner ή με δύο.' => 'While CookieYes is active, Cookie Choices stays in Test. Try the banner as an administrator first (and «Page check»). The switch is one step: it turns Cookie Choices on for everyone, deactivates CookieYes and purges the page cache, so the site is never without a banner or with two.',
		'Ώρα' => 'Time',
		'Αγγλικά' => 'English',
		'Αλλαγή από το CookieYes' => 'Switch from CookieYes',
		'Αλλαγή τώρα' => 'Switch now',
		'Αναζήτηση' => 'Search',
		'Ανεβάζει την έκδοση της πολιτικής: κάθε επισκέπτης βλέπει ξανά το banner. Γίνεται μόνο του όταν μια εισαγωγή προσθέτει cookie ή υπηρεσία που θέλει συγκατάθεση.' => 'Raises the policy version: every visitor sees the banner again. It happens by itself when an import adds a cookie or service that needs consent.',
		'Ανοίγει τις βασικές σελίδες σε κρυφό iframe, σε αυτόν τον browser, χωρίς συγκατάθεση, και γράφει ποια cookies και κλειδιά αποθήκευσης εμφανίστηκαν εκτός λίστας και από ποιους τρίτους φόρτωσε κάτι πριν τη συγκατάθεση. Κανένας εξωτερικός scanner, τίποτα δεν αποθηκεύεται.' => 'Opens the main pages in a hidden iframe, in this browser, without consent, and lists the cookies and storage keys that appeared outside the list and the third parties something loaded from before consent. No outside scanner, nothing is stored.',
		'Απαραίτητα' => 'Necessary',
		'Αποδοχή όλων %1$s · Απόρριψη όλων %2$s · Δική τους επιλογή %3$s' => 'Accept all %1$s · Reject all %2$s · Own choice %3$s',
		'Αποθήκευση' => 'Save',
		'Από' => 'From',
		'Αρχείο JSON «cookie-choices/1» (υπηρεσίες και cookies) ή CSV (μόνο cookies, με τα ίδια ονόματα στηλών). Η εισαγωγή αντικαθιστά τη λίστα· με CSV οι υπηρεσίες μένουν.' => 'A JSON file «cookie-choices/1» (services and cookies) or CSV (cookies only, same column names). The import replaces the list; with CSV the services stay.',
		'Αρχείο συγκατάθεσης' => 'Consent log',
		'Βάλε στη σελίδα πολιτικής το [ckc_cookie_list] για τον πίνακα των cookies και το [ckc_settings] για σύνδεσμο «Ρυθμίσεις cookies».' => 'Put [ckc_cookie_list] on the policy page for the cookie table and [ckc_settings] for a «Cookie settings» link.',
		'Βίντεο, μουσική και χάρτες' => 'Videos, music and maps',
		'Βλέπει μόνο ό,τι φαίνεται στη JavaScript: cookies τρίτων και cookies HttpOnly δεν φαίνονται. Γράφει μόνο ό,τι εμφανίστηκε κατά τον έλεγχο· για καθαρό αποτέλεσμα τρέξε τον σε ιδιωτικό παράθυρο, αφού συνδεθείς εκεί. Σε Test το μπλοκάρισμα ισχύει για σένα, άρα δείχνει τι θα δουν οι επισκέπτες στο Live. Στο τέλος η δική σου επιλογή επανέρχεται.' => 'It sees only what JavaScript sees: third-party and HttpOnly cookies do not show. It lists only what appeared during the check; for a clean result run it in a private window, after logging in there. In Test the blocking applies to you, so it shows what visitors will get in Live. At the end your own choice is put back.',
		'Γλώσσα' => 'Language',
		'Γραμμές στο αρχείο: %1$d (κρατιούνται %2$d έτη)' => 'Rows in the log: %1$d (kept %2$d years)',
		'Δεν έχει οριστεί σελίδα πολιτικής: το banner δεν δείχνει σύνδεσμο. Όρισέ την στις Ρυθμίσεις ή στις Ρυθμίσεις → Απόρρητο του WordPress.' => 'No policy page is set: the banner shows no link. Set it in Settings or in WordPress Settings → Privacy.',
		'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.' => 'You do not have permission to access this page.',
		'Δεν βρέθηκε λίστα cookies του CookieYes σε αυτό το site.' => 'No CookieYes cookie list was found on this site.',
		'Διάρκεια' => 'Duration',
		'Διατήρηση (έτη)' => 'Keep (years)',
		'Δοκίμασα το banner και θέλω να αντικαταστήσει το CookieYes τώρα.' => 'I tried the banner and want it to replace CookieYes now.',
		'Εισαγωγή' => 'Import',
		'Εισαγωγή από το CookieYes' => 'Import from CookieYes',
		'Εισαγωγή αρχείου' => 'Import file',
		'Εκτός λίστας' => 'Not in the list',
		'Ελέγχεται…' => 'Checking…',
		'Ελληνικά' => 'Greek',
		'Ενεργό banner: %s.' => 'Active banner: %s.',
		'Εξαγωγή CSV' => 'Export CSV',
		'Εξαγωγή JSON' => 'Export JSON',
		'Επιλογές τις τελευταίες 30 ημέρες: %d' => 'Choices in the last 30 days: %d',
		'Ζήτα ξανά συγκατάθεση' => 'Ask for consent again',
		'Η αλλαγή θέλει δικαίωμα ενεργοποίησης plugins.' => 'The switch needs the right to activate plugins.',
		'Η δική σου επιλογή επανήλθε.' => 'Your own choice was put back.',
		'Η εισαγωγή απέτυχε.' => 'The import failed.',
		'Η λίστα cookies δεν έχει τίποτα που θέλει συγκατάθεση.' => 'The cookie list has nothing that needs consent.',
		'Η λίστα άδειασε.' => 'The list was emptied.',
		'Η λίστα αποθηκεύτηκε: %1$d υπηρεσίες, %2$d cookies.' => 'The list was saved: %1$d services, %2$d cookies.',
		'Η λίστα του CookieYes δεν διαβάστηκε.' => 'The CookieYes list could not be read.',
		'Η πρώτη γραμμή του CSV πρέπει να έχει τα ονόματα των πεδίων (name, match, storage, category …).' => 'The first CSV row must hold the field names (name, match, storage, category …).',
		'Η σελίδα δεν άνοιξε σε iframe (X-Frame-Options ή CSP).' => 'The page did not open in an iframe (X-Frame-Options or CSP).',
		'Καμία εγγραφή με αυτόν τον κωδικό.' => 'No row with this code.',
		'Καμία υπηρεσία στη λίστα. Τα γνωστά trackers (Google Analytics, Meta Pixel, LinkedIn, TikTok …) και τα βίντεο μπλοκάρονται έτσι κι αλλιώς.' => 'No service in the list. Known trackers (Google Analytics, Meta Pixel, LinkedIn, TikTok …) and videos are held back anyway.',
		'Κανένα banner cookies δεν φαίνεται στους επισκέπτες (Cookie Choices σε δοκιμή ή κλειστό, κανένα άλλο plugin συγκατάθεσης).' => 'Visitors see no cookie banner (Cookie Choices in test or off, no other consent plugin).',
		'Κανένα banner cookies δεν φαίνεται στους επισκέπτες, αλλά η λίστα έχει cookies που θέλουν συγκατάθεση.' => 'Visitors see no cookie banner, but the list has cookies that need consent.',
		'Κατάσταση' => 'Status',
		'Κατηγορία' => 'Category',
		'Κατηγορίες' => 'Categories',
		'Κείμενο (επιτρέπονται μόνο σύνδεσμοι)' => 'Text (links only)',
		'Κενό = το κείμενο του plugin. Τα τρία κουμπιά («Αποδοχή όλων», «Απόρριψη όλων», «Ρυθμίσεις») έχουν πάντα το ίδιο μέγεθος, χρώμα και βάρος (ΑΠΔΠΧ, Συστάσεις 1/2020). Ένα νέο κείμενο κρατιέται με κάθε νέα συγκατάθεση (hash).' => 'Empty = the plugin\'s text. The three buttons («Accept all», «Reject all», «Settings») always have the same size, colour and weight (Hellenic DPA, Recommendations 1/2020). A new text is kept with every new consent (hash).',
		'Κλειστό' => 'Off',
		'Προσοχή' => 'Warning',
		'Σήμερα απορρίφθηκαν %d εγγραφές λόγω ορίου (ανά επισκέπτη ή ανά λεπτό). Πολλές απορρίψεις σημαίνουν συνήθως αυτόματα αιτήματα.' => 'Today %d records were refused by a limit (per visitor or per minute). Many refusals usually mean automated requests.',
		'Το CookieYes είναι ενεργό σε όλο το δίκτυο: μόνο ο διαχειριστής του δικτύου μπορεί να το απενεργοποιήσει. Τίποτα δεν άλλαξε.' => 'CookieYes is active across the network: only the network admin can deactivate it. Nothing changed.',
		'Κλειστό: κανένα banner, κανένα μπλοκάρισμα' => 'Off: no banner, no blocking',
		'Κλειστό: χωρίς σήματα Consent Mode (τα tags της Google περιμένουν την επιλογή)' => 'Off: no Consent Mode signals (Google tags wait for the choice)',
		'Κράτα κάθε επιλογή (τυχαίος κωδικός, ώρα, κατηγορίες, έκδοση πολιτικής, hash του κειμένου, γλώσσα), χωρίς IP, browser ή χρήστη' => 'Keep every choice (random code, time, categories, policy version, text hash, language), without IP, browser or user',
		'Κωδικός (16 χαρακτήρες)' => 'Code (16 characters)',
		'Κώδικας ανά κατηγορία' => 'Code per category',
		'Κώδικας που μπαίνει στο <head> μόνο αφού ο επισκέπτης επιτρέψει την κατηγορία (π.χ. το snippet του Google Analytics ή του Meta Pixel). Κάθε <script> του τυπώνεται ανενεργό.' => 'Code that runs in the <head> only after the visitor allows the category (e.g. the Google Analytics or Meta Pixel snippet). Each of its <script> tags is printed inert.',
		'Λίστα cookies' => 'Cookie list',
		'Λίστα: %1$d υπηρεσίες, %2$d cookies και κλειδιά αποθήκευσης' => 'List: %1$d services, %2$d cookies and storage keys',
		'Λείπει το "format": "cookie-choices/1".' => 'The "format": "cookie-choices/1" is missing.',
		'Λειτουργία' => 'Mode',
		'Με ενεργό το CookieYes το Live γίνεται μόνο από την «Αλλαγή από το CookieYes» στην Κατάσταση.' => 'With CookieYes active, Live is set only by «Switch from CookieYes» in Status.',
		'Με ενεργό το CookieYes το Live γίνεται μόνο από την «Αλλαγή από το CookieYes», ώστε να μη φανούν δύο banner.' => 'With CookieYes active, Live is set only by «Switch from CookieYes», so two banners never show.',
		'Μικρό κουμπί «Ρυθμίσεις cookies» κάτω στη γωνία (αλλιώς μόνο το [ckc_settings])' => 'Small «Cookie settings» button in a bottom corner (otherwise only [ckc_settings])',
		'Θέση του κουμπιού:' => 'Button position:',
		'κάτω αριστερά' => 'bottom left',
		'κάτω δεξιά' => 'bottom right',
		'Μοτίβα URL' => 'URL patterns',
		'Μπήκαν νέα cookies ή υπηρεσίες που θέλουν συγκατάθεση: η έκδοση πολιτικής ανέβηκε και οι επισκέπτες θα ερωτηθούν ξανά.' => 'New cookies or services that need consent were added: the policy version went up and visitors will be asked again.',
		'Μπλοκάρονται μέχρι τη συγκατάθεση: %1$d μοτίβα scripts, %2$d handles, %3$d μοτίβα iframes' => 'Held back until consent: %1$d script patterns, %2$d handles, %3$d iframe patterns',
		'Μόνο χρήστες με δικαίωμα unfiltered_html αλλάζουν τον κώδικα.' => 'Only users with the unfiltered_html right can change the code.',
		'Νέα έκδοση πολιτικής: %d. Κάθε επισκέπτης θα ερωτηθεί ξανά.' => 'New policy version: %d. Every visitor will be asked again.',
		'Νέα ερώτηση σε όλους' => 'Ask everyone again',
		'Ναι, άδειασε τη λίστα' => 'Yes, empty the list',
		'Ο έλεγχος τελείωσε.' => 'The check is finished.',
		'Οι επισκέπτες θα ερωτηθούν ξανά μία φορά, γιατί οι επιλογές τους στο CookieYes δεν είναι στο δικό μας αρχείο.' => 'Visitors will be asked again once, because their CookieYes choices are not in our log.',
		'Οι ρυθμίσεις αποθηκεύτηκαν.' => 'Settings saved.',
		'Πάροχος' => 'Provider',
		'Πολιτική' => 'Policy',
		'Προτιμήσεις' => 'Preferences',
		'Ρυθμίσεις' => 'Settings',
		'Σε Test: τα κουμπιά αυτά για όλους τους επισκέπτες, χωρίς banner (πριν από την αλλαγή από άλλο banner)' => 'In Test: these buttons for every visitor, without the banner (before the switch from another banner)',
		'Σελίδα' => 'Page',
		'Σελίδα πολιτικής cookies' => 'Cookie policy page',
		'Σελίδες (μία ανά γραμμή, μόνο αυτού του site)' => 'Pages (one per line, this site only)',
		'Σκοπός' => 'Purpose',
		'Στατιστικά' => 'Statistics',
		'Τίποτα' => 'Nothing',
		'Τίτλος' => 'Title',
		'Τελευταία εισαγωγή: %1$s (%2$s)' => 'Last import: %1$s (%2$s)',
		'Το Advanced στέλνει στη Google αιτήματα (με IP) πριν τη συγκατάθεση. Η ΑΠΔΠΧ θεωρεί ότι το Google Analytics θέλει συγκατάθεση· διάλεξέ το μόνο με τη γνώμη νομικού.' => 'Advanced sends requests (with the IP) to Google before consent. The Hellenic DPA considers that Google Analytics needs consent; choose it only on a lawyer\'s advice.',
		'Το Cookie Choices δεν δείχνει banner και δεν μπλοκάρει τίποτα.' => 'Cookie Choices shows no banner and holds nothing back.',
		'Το YouTube φορτώνει από το youtube-nocookie.com.' => 'YouTube loads from youtube-nocookie.com.',
		'Το banner και το μπλοκάρισμα φαίνονται μόνο σε διαχειριστές. Άνοιξε το site σε αυτόν τον browser για να τα δεις· οι επισκέπτες βλέπουν το site όπως πριν.' => 'The banner and the blocking show to administrators only. Open the site in this browser to see them; visitors see the site as before.',
		'Το site ζητά τη συγκατάθεσή σου πριν από cookies προτιμήσεων, στατιστικών και marketing, και πριν φορτώσει περιεχόμενο τρίτων (π.χ. βίντεο). Η επιλογή σου μένει στο cookie ckc_consent για 6 μήνες, μαζί με έναν τυχαίο κωδικό. Για απόδειξη της συγκατάθεσης κρατάμε τον κωδικό αυτό, την ώρα, τις κατηγορίες που επέτρεψες, την έκδοση της πολιτικής, ένα hash του κειμένου που είδες και τη γλώσσα, χωρίς διεύθυνση IP, browser ή λογαριασμό, για έως 3 χρόνια. Μπορείς να αλλάξεις ή να ανακαλέσεις την επιλογή σου όποτε θέλεις από τις «Ρυθμίσεις cookies».' => 'The site asks for your consent before preference, statistics and marketing cookies, and before it loads third-party content (e.g. videos). Your choice is kept in the ckc_consent cookie for 6 months, with a random code. As proof of consent we keep this code, the time, the categories you allowed, the policy version, a hash of the text you saw and the language, without IP address, browser or account, for up to 3 years. You can change or withdraw your choice at any time from «Cookie settings».',
		'Το αρχείο δεν ανέβηκε.' => 'The file was not uploaded.',
		'Το αρχείο δεν διαβάστηκε.' => 'The file could not be read.',
		'Το αρχείο δεν είναι έγκυρο JSON.' => 'The file is not valid JSON.',
		'Το αρχείο είναι κλειστό στις Ρυθμίσεις.' => 'The log is off in Settings.',
		'Το αρχείο είναι μεγαλύτερο από 1 MB.' => 'The file is larger than 1 MB.',
		'Το κείμενο του banner άλλαξε. Αν άλλαξε κάτι ουσιαστικό, πάτα «Ζήτα ξανά συγκατάθεση» στην Κατάσταση.' => 'The banner text changed. If something important changed, press «Ask for consent again» in Status.',
		'Το πολύ γραμμές' => 'Most rows',
		'Το πολύ εγγραφές ανά λεπτό' => 'Most writes per minute',
		'Τρίτοι πριν τη συγκατάθεση' => 'Third parties before consent',
		'Τσέκαρε την επιβεβαίωση.' => 'Tick the confirmation.',
		'Υπηρεσία' => 'Service',
		'Υπηρεσία %d: λείπει το id.' => 'Service %d: the id is missing.',
		'Υπηρεσίες που περιμένουν τη συγκατάθεση' => 'Services that wait for consent',
		'Χρειάζεται banner' => 'Needs a banner',
		'Χωρίς IP, browser ή χρήστη. Ο επισκέπτης βλέπει τον κωδικό του στις «Ρυθμίσεις cookies» και μπορεί να σου τον δώσει για να βρεις την επιλογή του.' => 'Without IP, browser or user. Visitors see their code in «Cookie settings» and can give it to you so you find their choice.',
		'Χωρίς πρόσβαση στη συσκευή (μόνο ενημέρωση):' => 'Without access to the device (information only):',
		'άλλο plugin συγκατάθεσης' => 'another consent plugin',
		'κανένα' => 'none',
		'κουμπί' => 'button',
		'λίστα' => 'list',
		'σουίτα Noxpress' => 'Noxpress suite',
		'— Η σελίδα απορρήτου του WordPress —' => '— The WordPress privacy page —',
		'♡ Στήριξε το Noxpress' => '♡ Support Noxpress',
	);

	public static function init(): void {
		add_filter( 'gettext_cookie-choices', array( __CLASS__, 'filter' ), 10, 3 );
	}

	/** 'el' | 'en' for a locale string. */
	public static function from_locale( string $locale ): string {
		return ( 0 === strpos( strtolower( $locale ), 'el' ) ) ? 'el' : 'en';
	}

	/** 'el' | 'en' for the current admin user. */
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

	/** gettext_cookie-choices filter. */
	public static function filter( $translation, $text, $domain ) {
		if ( 'cookie-choices' === $domain && isset( self::$dict[ $text ] ) && 'en' === self::lang() ) {
			return self::$dict[ $text ];
		}
		return $translation;
	}
}
