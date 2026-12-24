<?php
/**
 * SBR_Lang — domain dictionary + gettext filter (pattern RS_Lang, compact).
 *
 * Admin only: rs_lang (user meta) is READ only (Bible §9): 'el' | 'en' |
 * ''/'auto'. Only Revenue Splitter writes it. Without an explicit choice
 * (or without RS) the user's locale decides: el* → Greek (msgids pass
 * through as they are), anything else → English.
 *
 * Tool results and MCP errors are English for the model; only the admin
 * screens and the consent page are translated.
 *
 * Dictionary keys are byte-identical to the msgids in the code (checked
 * with a script on every release — no Latin letters inside Greek words,
 * no duplicates, no missing keys).
 */

defined( 'ABSPATH' ) || exit;

final class SBR_Lang {

	/** Per-request cache: 'el' | 'en'. */
	private static $lang = null;

	private static $dict = array(
		// Tabs, menu.
		'Επισκόπηση'                                                  => 'Overview',
		'Πρόσβαση'                                                    => 'Access',
		'Sites'                                                       => 'Sites',
		'Συνδέσεις'                                                   => 'Connections',
		'Ιστορικό'                                                    => 'Log',
		'Site Bridge'                                                 => 'Site Bridge',
		'Ρυθμίσεις'                                                   => 'Settings',
		'Αντιγράφηκε'                                                 => 'Copied',
		'Τα κλειδιά του Site Bridge δεν διαβάζονταν πια (άλλαξαν τα salts του wp-config.php;) και φτιάχτηκαν νέα. Κάνε ξανά σύζευξη των sites με το Hub.' => 'Site Bridge\'s keys could no longer be read (did the wp-config.php salts change?) and new ones were made. Pair the sites with the Hub again.',
		'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.'             => 'You do not have access to this page.',

		// Overview.
		'Το Claude διαχειρίζεται τα sites σου μέσω MCP, από τους δικούς σου servers. Κάθε site αποφασίζει μόνο του τι επιτρέπεται.' => 'Claude manages your sites over MCP, from your own servers. Each site decides for itself what is allowed.',
		'Το SBR_DISABLE είναι ενεργό στο wp-config.php: όλα τα endpoints είναι κλειστά.' => 'SBR_DISABLE is on in wp-config.php: every endpoint is closed.',
		'Ρόλοι'                                                       => 'Roles',
		'Site'                                                        => 'Site',
		'το Claude μπορεί να δουλέψει σε αυτό το site, μέσα από ένα Hub, με όσα επιτρέπει η καρτέλα Πρόσβαση.' => 'Claude can work on this site, through a Hub, within what the Access tab allows.',
		'Hub'                                                         => 'Hub',
		'εδώ συνδέεται το Claude (OAuth) και από εδώ φτάνει σε όλα τα sites. Ένα Hub αρκεί για όλα.' => 'Claude connects here (OAuth) and reaches every site from here. One Hub is enough for all of them.',
		'Αποθήκευση'                                                  => 'Save',
		'Σύνδεση του Claude'                                          => 'Connecting Claude',
		'Διεύθυνση MCP:'                                              => 'MCP address:',
		'Αντιγραφή'                                                   => 'Copy',
		'Στο Claude: Settings → Connectors → Add custom connector. Όνομα «Site Bridge», URL η διεύθυνση πιο πάνω. Άφησε κενά τα πεδία OAuth client.' => 'In Claude: Settings → Connectors → Add custom connector. Name "Site Bridge", URL the address above. Leave the OAuth client fields empty.',
		'Πάτα Connect: ανοίγει αυτό το site, μπαίνεις με τον λογαριασμό σου και εγκρίνεις τα scopes και τα sites.' => 'Press Connect: this site opens, you log in with your account and approve the scopes and the sites.',
		'Οι συνδέσεις φαίνονται και ανακαλούνται στην καρτέλα Συνδέσεις.' => 'Connections are listed and revoked in the Connections tab.',
		'Κλειδί του Hub: %s'                                          => 'Hub key: %s',
		'Διάγνωση'                                                    => 'Diagnostics',
		'Ελέγχει HTTPS, permalinks, το header Authorization, τα metadata του OAuth, τα κλειδιά και αν μπορούν να αλλάζουν plugins από μακριά.' => 'Checks HTTPS, permalinks, the Authorization header, the OAuth metadata, the keys and whether plugins can be changed remotely.',
		'Έλεγχος τώρα'                                                => 'Check now',
		'Το site έχει HTTPS.'                                         => 'The site has HTTPS.',
		'Το site δεν έχει HTTPS: το Claude και τα sites δεν θα συνδεθούν.' => 'The site has no HTTPS: Claude and the sites will not connect.',
		'Τα permalinks είναι «όμορφα» (χρειάζονται για τις διευθύνσεις του OAuth).' => 'Permalinks are "pretty" (the OAuth addresses need them).',
		'Τα permalinks είναι «Απλά»: διάλεξε άλλη δομή στις Ρυθμίσεις → Μόνιμοι σύνδεσμοι.' => 'Permalinks are "Plain": pick another structure in Settings → Permalinks.',
		'Υπογραφές Ed25519 διαθέσιμες.'                               => 'Ed25519 signatures are available.',
		'Λείπουν οι συναρτήσεις sodium.'                              => 'The sodium functions are missing.',
		'Το site δεν απάντησε σε αίτημα προς τον εαυτό του (%s), οπότε το header Authorization δεν ελέγχθηκε.' => 'The site did not answer a request to itself (%s), so the Authorization header was not checked.',
		'Το header Authorization φτάνει στο WordPress.'               => 'The Authorization header reaches WordPress.',
		'Ο server κόβει το header Authorization: το OAuth δεν θα δουλέψει. Ζήτησε από τον host να το περνά στην PHP (π.χ. CGIPassAuth On).' => 'The server drops the Authorization header: OAuth will not work. Ask the host to pass it to PHP (e.g. CGIPassAuth On).',
		'Τα metadata του OAuth απαντούν στο /.well-known/.'           => 'The OAuth metadata answers at /.well-known/.',
		'Το /.well-known/oauth-authorization-server δεν απαντά (ο server το κρατά για τον εαυτό του;). Το Claude θα βρει τα metadata από το 401 του endpoint, αλλά αν η σύνδεση αποτύχει, αυτό είναι το πρώτο που ελέγχεις.' => '/.well-known/oauth-authorization-server does not answer (does the server keep it for itself?). Claude will find the metadata from the endpoint\'s 401, but if connecting fails, this is the first thing to check.',
		'Το Hub δέχεται συνδέσεις.'                                   => 'The Hub accepts connections.',
		'Το Hub χρειάζεται HTTPS.'                                    => 'The Hub needs HTTPS.',
		'Ο χρήστης εκτέλεσης είναι διαχειριστής.'                     => 'The run-as user is an administrator.',
		'Δεν έχει οριστεί διαχειριστής για την εκτέλεση των εργαλείων (Πρόσβαση).' => 'No administrator is set to run the tools (Access).',
		'Τα plugins και τα θέματα μπορούν να εγκατασταθούν και να ενημερωθούν από μακριά.' => 'Plugins and themes can be installed and updated remotely.',
		'Τα plugins και τα θέματα δεν μπορούν να αλλάξουν από μακριά (DISALLOW_FILE_MODS ή ο server θέλει FTP).' => 'Plugins and themes cannot be changed remotely (DISALLOW_FILE_MODS, or the server wants FTP).',
		'Το site έχει Hub.'                                           => 'The site has a Hub.',
		'Το site δεν έχει γίνει ακόμα σύζευξη με Hub (Πρόσβαση → Σύζευξη).' => 'The site is not paired with a Hub yet (Access → Pairing).',
		'Τα κλειδιά ξαναφτιάχτηκαν μετά από αλλαγή των salts: κάνε ξανά τις συζεύξεις.' => 'The keys were remade after a salts change: pair again.',

		// Access.
		'Ο ρόλος Site είναι κλειστός. Άνοιξέ τον στην Επισκόπηση για να μπορεί το Claude να δουλέψει σε αυτό το site.' => 'The Site role is off. Turn it on in Overview so Claude can work on this site.',
		'Παράθυρο εγγραφής'                                           => 'Write window',
		'Ανοιχτό ως %s'                                               => 'Open until %s',
		'Κλειστό'                                                     => 'Closed',
		'Τα εργαλεία εγγραφής και διαχείρισης δουλεύουν μόνο όσο είναι ανοιχτό, και μόνο αν το επιτρέπει το επίπεδο πιο κάτω. Κλείνει μόνο του.' => 'Write and admin tools work only while it is open, and only if the level below allows them. It closes by itself.',
		'Άνοιγμα για %s'                                              => 'Open for %s',
		'%d λεπτά'                                                    => '%d minutes',
		'%d ώρες'                                                     => '%d hours',
		'Κλείσιμο τώρα'                                               => 'Close now',
		// Write-window schedule (1.12.0).
		'Email στη διεύθυνση διαχειριστή για κάθε αλλαγή του παραθύρου εγγραφής (άνοιγμα, κλείσιμο, παύση, ωράριο)' => 'E-mail the admin address on every change of the write window (open, close, pause, schedule)',
		'Αγνοήθηκαν %d διαστήματα ή ημερομηνίες: λάθος μορφή, πάνω από 3 τη μέρα, συνεχόμενο άνοιγμα πάνω από 12 ώρες, ή επικάλυψη διαστημάτων με διαφορετικό εύρος.' => '%d ranges or dates were ignored: wrong format, more than 3 a day, an open stretch longer than 12 hours, or ranges with different scopes that overlap.',
		'Αντιγραφή της Δευτέρας σε όλες τις καθημερινές' => 'Copy Monday to every weekday',
		'Αποθήκευση ωραρίου' => 'Save schedule',
		'Αυτές τις μέρες το ωράριο δεν ανοίγει. Οι περασμένες σβήνονται μόνες τους.' => 'The schedule does not open on these days. Past dates are removed by themselves.',
		'Αυτόματο ωράριο' => 'Automatic schedule',
		'Δευ' => 'Mon',
		'Τρι' => 'Tue',
		'Τετ' => 'Wed',
		'Πεμ' => 'Thu',
		'Παρ' => 'Fri',
		'Σαβ' => 'Sat',
		'Κυρ' => 'Sun',
		'Διάστημα %d' => 'Range %d',
		'Επόμενο άνοιγμα από το ωράριο: %s' => 'Next opening by the schedule: %s',
		'Επόμενο: %s' => 'Next: %s',
		'Ζώνη ώρας του site: %s. Ένα διάστημα που τελειώνει πριν αρχίσει (22:00–02:00) περνά τα μεσάνυχτα.' => 'Site time zone: %s. A range that ends before it starts (22:00–02:00) runs past midnight.',
		'Κλειστές ημερομηνίες (έως 30, μία ανά γραμμή, 25/12/2026 ή 2026-12-25)' => 'Closed dates (up to 30, one per line, 25/12/2026 or 2026-12-25)',
		'Μέρα' => 'Day',
		'Το «Κλείσιμο τώρα» μέσα στο ωράριο κλείνει μόνο το τρέχον διάστημα· το επόμενο ανοίγει κανονικά.' => '"Close now" inside the schedule closes only the current stretch; the next one opens as planned.',
		'Το επίπεδο του site δεν είναι «Εγγραφή» ή «Διαχείριση»: το ωράριο δεν έχει αποτέλεσμα.' => 'The site\'s level is not "Write" or "Admin": the schedule has no effect.',
		'Το παράθυρο εγγραφής ανοίγει και κλείνει μόνο του τις μέρες και ώρες πιο κάτω. Κάθε συνεχόμενο άνοιγμα κρατά έως 12 ώρες. Όσο είναι ανοιχτό, το site δέχεται αλλαγές και όταν δεν κοιτάς: βάλε μόνο τις ώρες που δουλεύεις. Κλειστό για sites πελατών.' => 'The write window opens and closes by itself on the days and hours below. Each open stretch lasts up to 12 hours. While it is open the site accepts changes even when you are not watching: set only the hours you work. Off for client sites.',
		'Το ωράριο είναι σε παύση ως %s.' => 'The schedule is paused until %s.',
		'Ωράριο παραθύρου' => 'Window schedule',
		'έως' => 'to',
		'από' => 'from',
		'ωράριο' => 'schedule',
		'Επίπεδο'                                                     => 'Level',
		'Κανένα εργαλείο δεν δουλεύει.'                               => 'No tool works.',
		'Ανάγνωση'                                                    => 'Read',
		'Μόνο ανάγνωση: ρυθμίσεις, βάση (SELECT), REST GET, σελίδες, αρχεία κώδικα, logs. Η σωστή επιλογή για sites πελατών.' => 'Read only: settings, database (SELECT), REST GET, pages, code files, logs. The right choice for client sites.',
		'Εγγραφή'                                                     => 'Write',
		'Και αλλαγές περιεχομένου: REST εγγραφές (προϊόντα, σελίδες…), options, πολυμέσα, caches. Μόνο με ανοιχτό παράθυρο.' => 'Plus content changes: REST writes (products, pages…), options, media, caches. Only with an open window.',
		'Διαχείριση'                                                  => 'Admin',
		'Και plugins / θέματα: εγκατάσταση, ενεργοποίηση, ενημέρωση, κανάλι Noxpress. Μόνο με ανοιχτό παράθυρο.' => 'Plus plugins / themes: install, activate, update, Noxpress channel. Only with an open window.',
		'Το Hub μπορεί να ανοίξει το παράθυρο εγγραφής αυτού του site (κλειστό για sites πελατών)' => 'The Hub may open this site\'s write window (keep off for client sites)',
		'Χωρίς παράθυρο για abilities που μόνο προσθέτουν κάτι σε αναμονή' => 'No window for abilities that only add something that waits',
		'Widgets: το rest_write αλλάζει widgets και sidebars'         => 'Widgets: rest_write changes widgets and sidebars',
		'Με επίπεδο «Εγγραφή» ή πάνω και ανοιχτό παράθυρο: ένα widget ή ένα sidebar ανά κλήση, χωρίς κρυμμένες τιμές (***) και με το φίλτρο HTML ενός συντάκτη. Η προηγούμενη κατάσταση μένει στο ιστορικό. Η διάταξη του θέματος (Customizer) δεν αλλάζει. Κλειστό για sites πελατών.' => 'With level «Write» or above and an open window: one widget or one sidebar per call, no masked values (***), and an author\'s HTML filter. The previous state stays in the log. The theme layout (Customizer) does not change. Keep off for client sites.',
		'Με επίπεδο «Εγγραφή» ή πάνω, αυτές τρέχουν και με κλειστό παράθυρο, για μια καθημερινή ρουτίνα: %s. Ό,τι προσθέτουν περιμένει εσένα στο site (π.χ. το «Δημοσιεύτηκε» του Broadcast). Κλειστό για sites πελατών.' => 'With level «Write» or above, these run with the window closed too, for a daily routine: %s. What they add waits for you on the site (e.g. Broadcast\'s «Published»). Keep off for client sites.',
		'Εκτέλεση και προστασία'                                      => 'Execution and protection',
		'Χρήστης εκτέλεσης'                                           => 'Run-as user',
		'Τα εργαλεία τρέχουν ως αυτός ο διαχειριστής: τα δικαιώματά του ισχύουν και το όνομά του φαίνεται στις αλλαγές.' => 'Tools run as this administrator: their permissions apply and their name shows on the changes.',
		'Μάσκα σε προσωπικά δεδομένα (email, τηλέφωνο, διεύθυνση, ΤΚ, IP) σε κάθε αποτέλεσμα' => 'Mask personal data (email, phone, address, postcode, IP) in every result',
		'Email στη διεύθυνση διαχειριστή μετά από κάθε εργαλείο διαχείρισης (plugins, θέματα, κανάλι)' => 'Email the admin address after every admin tool (plugins, themes, channel)',
		'IP που δέχεται το site (μία ανά γραμμή, CIDR)'               => 'IPs the site accepts (one per line, CIDR)',
		'Κενό = κάθε IP (οι υπογραφές μένουν υποχρεωτικές). Βάλε μόνο την IP του Hub αν τη γνωρίζεις· μια λάθος IP κλειδώνει έξω το Hub.' => 'Empty = any IP (signatures stay mandatory). Only add the Hub\'s IP if you know it; a wrong IP locks the Hub out.',
		'Από πού επιτρέπεται εγκατάσταση plugin με zip (προθέματα URL)' => 'Where plugin zips may be installed from (URL prefixes)',
		'Σύζευξη με Hub'                                              => 'Pairing with a Hub',
		'Συνδεδεμένο με το Hub %1$s (κλειδί %2$s) ως «%3$s» από %4$s.' => 'Paired with Hub %1$s (key %2$s) as "%3$s" since %4$s.',
		'Τελευταίο αίτημα από το Hub: %s'                             => 'Last request from the Hub: %s',
		'Να ξεχάσει το site αυτό το Hub; Το Claude δεν θα φτάνει πια εδώ μέχρι νέα σύζευξη.' => 'Forget this Hub? Claude will no longer reach this site until it is paired again.',
		'Αποσύνδεση από το Hub'                                       => 'Unpair from the Hub',
		'Αυτό το site είναι και Hub: φαίνεται αυτόματα στη λίστα των sites του, χωρίς σύζευξη.' => 'This site is also the Hub: it shows in its site list automatically, with no pairing.',
		'Το site δεν έχει Hub ακόμα.'                                 => 'The site has no Hub yet.',
		'Αντέγραψε τον κωδικό στο Hub (Sites → Προσθήκη site). Ισχύει 15 λεπτά και μία φορά:' => 'Copy the code to the Hub (Sites → Add site). It is valid for 15 minutes and once:',
		'Νέος κωδικός σύζευξης'                                       => 'New pairing code',

		// Sites.
		'Id'                                                          => 'Id',
		'Παράθυρο'                                                    => 'Window',
		'Τελευταία επαφή'                                             => 'Last contact',
		'Ενέργειες'                                                   => 'Actions',
		'Κανένα site ακόμα. Πρόσθεσε ένα με κωδικό σύζευξης, ή άνοιξε τον ρόλο Site σε αυτό το site.' => 'No sites yet. Add one with a pairing code, or turn on the Site role on this site.',
		'αυτό το site'                                                => 'this site',
		'ανοιχτό ως %s'                                               => 'open until %s',
		'κλειστό'                                                     => 'closed',
		'Έλεγχος'                                                     => 'Check',
		'Κλείσιμο παραθύρου'                                          => 'Close window',
		'Διάρκεια παραθύρου'                                          => 'Window length',
		'Άνοιγμα παραθύρου'                                           => 'Open window',
		'Να αφαιρεθεί το site; Θα χρειαστεί νέα σύζευξη για να επιστρέψει.' => 'Remove the site? It needs a new pairing to come back.',
		'Αφαίρεση'                                                    => 'Remove',
		'Προσθήκη site'                                               => 'Add site',
		'Στο άλλο site: εγκατάσταση του Site Bridge, ρόλος Site, επίπεδο στην Πρόσβαση, και «Νέος κωδικός σύζευξης». Επικόλλησε τον κωδικό εδώ.' => 'On the other site: install Site Bridge, turn on the Site role, set the level in Access, and press "New pairing code". Paste the code here.',
		'Κωδικός σύζευξης'                                            => 'Pairing code',
		'Όνομα (προαιρετικό, γίνεται και το id)'                      => 'Name (optional, also becomes the id)',
		'Σύζευξη'                                                     => 'Pair',

		// Connections.
		'Client'                                                      => 'Client',
		'Scopes'                                                      => 'Scopes',
		'Εγκρίθηκε'                                                   => 'Approved',
		'Λήγει'                                                       => 'Expires',
		'Τελευταία χρήση'                                             => 'Last used',
		'Κλήσεις'                                                     => 'Calls',
		'Κατάσταση'                                                   => 'Status',
		'Καμία σύνδεση ακόμα.'                                        => 'No connections yet.',
		'όλα, και όσα προστεθούν'                                     => 'all, and any added later',
		'ενεργή'                                                      => 'active',
		'έληξε / ανακλήθηκε'                                          => 'expired / revoked',
		'Να ανακληθεί η σύνδεση; Το Claude θα πρέπει να συνδεθεί ξανά.' => 'Revoke the connection? Claude will have to connect again.',
		'Ανάκληση'                                                    => 'Revoke',
		'Kill switch'                                                 => 'Kill switch',
		'Τερματίζει αμέσως κάθε σύνδεση. Για να κλείσει και το endpoint, σβήσε τον ρόλο Hub ή βάλε define( \'SBR_DISABLE\', true ); στο wp-config.php.' => 'Ends every connection at once. To close the endpoint too, turn off the Hub role or add define( \'SBR_DISABLE\', true ); to wp-config.php.',
		'Να τερματιστούν ΟΛΕΣ οι συνδέσεις;'                          => 'End ALL connections?',
		'Ανάκληση όλων'                                               => 'Revoke all',
		'Ρυθμίσεις του Hub'                                           => 'Hub settings',
		'Clients που επιτρέπονται (προθέματα του client_id)'          => 'Allowed clients (client_id prefixes)',
		'Το Claude ταυτοποιείται με έγγραφο στο claude.ai (CIMD). Οι διευθύνσεις επιστροφής πρέπει να είναι σε αυτά τα hosts ή τοπικές (Claude Code).' => 'Claude identifies itself with a document on claude.ai (CIMD). Redirect addresses must be on these hosts or local (Claude Code).',
		'Δυναμική εγγραφή clients (DCR). Κλειστή, εκτός αν ένας client δεν υποστηρίζει CIMD.' => 'Dynamic client registration (DCR). Keep it off unless a client does not support CIMD.',
		'Κλήσεις ανά λεπτό ανά σύνδεση'                               => 'Calls per minute per connection',
		'Κλήσεις ανά ημέρα ανά σύνδεση'                               => 'Calls per day per connection',
		'Ημέρες ιστορικού'                                            => 'Days of log',
		'IP που δέχεται το endpoint MCP (μία ανά γραμμή, CIDR)'       => 'IPs the MCP endpoint accepts (one per line, CIDR)',
		'Κενό = κάθε IP. Το Claude καλεί από 160.79.104.0/21· το Claude Code από τη δική σου IP.' => 'Empty = any IP. Claude calls from 160.79.104.0/21; Claude Code from your own IP.',
		'Το Site Bridge δίνει στο Claude απομακρυσμένη πρόσβαση διαχειριστή στα sites που επιτρέπεις. Άνοιξε μόνο ό,τι χρειάζεσαι και κράτα τα sites σε Ανάγνωση.' => 'Site Bridge gives Claude remote administrator access to the sites you allow. Open only what you need and keep sites at read.',
		'Δουλεύει με το Claude. Δεν είναι προϊόν της Anthropic και δεν σχετίζεται με αυτήν.' => 'Works with Claude. Not a product of Anthropic and not affiliated with Anthropic.',

		// Log.
		'Hub και site'                                                => 'Hub and site',
		'Όλα τα sites'                                                => 'All sites',
		'Όλα τα εργαλεία'                                             => 'All tools',
		'Κάθε αποτέλεσμα'                                             => 'Any result',
		'Φίλτρο'                                                      => 'Filter',
		'Εξαγωγή CSV'                                                 => 'Export CSV',
		'Ώρες σε UTC. Τα μυστικά δεν γράφονται ποτέ στο ιστορικό.'    => 'Times in UTC. Secrets are never written to the log.',
		'Ώρα'                                                         => 'Time',
		'Πλευρά'                                                      => 'Side',
		'Εργαλείο'                                                    => 'Tool',
		'Ορίσματα'                                                    => 'Arguments',
		'Αποτέλεσμα'                                                  => 'Result',
		'Σύνδεση'                                                     => 'Connection',
		'Τίποτα ακόμα.'                                               => 'Nothing yet.',
		'Σελίδα %1$d από %2$d (%3$d εγγραφές)'                        => 'Page %1$d of %2$d (%3$d entries)',

		// Notices.
		'Οι ρυθμίσεις αποθηκεύτηκαν.'                                 => 'Settings saved.',
		'Ο χρήστης εκτέλεσης πρέπει να είναι διαχειριστής.'           => 'The run-as user must be an administrator.',
		'Σε multisite μόνο ο διαχειριστής του δικτύου ανοίγει το επίπεδο admin.' => 'On multisite only a network administrator can turn on the admin level.',
		'Σε multisite ο χρήστης εκτέλεσης είναι διαχειριστής αυτού του site, όχι του δικτύου.' => 'On multisite the run-as user is an administrator of this site, not a network administrator.',
		'Το παράθυρο εγγραφής είναι ανοιχτό ως %s.'                   => 'The write window is open until %s.',
		'Το παράθυρο εγγραφής έκλεισε.'                               => 'The write window is closed.',
		'Το site ξέχασε το Hub.'                                      => 'The site forgot the Hub.',
		'Το site προστέθηκε ως «%s».'                                 => 'The site was added as "%s".',
		'Το site αφαιρέθηκε.'                                         => 'The site was removed.',
		'Άγνωστο site.'                                               => 'Unknown site.',
		'Έγινε.'                                                      => 'Done.',
		'Η σύνδεση ανακλήθηκε.'                                       => 'The connection was revoked.',
		'Ανακλήθηκε 1 σύνδεση.'                                       => '1 connection was revoked.',
		'Ανακλήθηκαν %d συνδέσεις.'                                   => '%d connections were revoked.',
		'Μία γραμμή δεν ήταν έγκυρη και αφαιρέθηκε (IP / CIDR, ή διεύθυνση https που τελειώνει σε /).' => 'One line was not valid and was left out (IP / CIDR, or an https address ending in /).',
		'%d γραμμές δεν ήταν έγκυρες και αφαιρέθηκαν (IP / CIDR, ή διευθύνσεις https που τελειώνουν σε /).' => '%d lines were not valid and were left out (IP / CIDR, or https addresses ending in /).',
		'Άγνωστη ενέργεια.'                                           => 'Unknown action.',

		// Consent page.
		'Ο ρόλος Hub είναι κλειστός σε αυτό το site.'                 => 'The Hub role is off on this site.',
		'Μόνο διαχειριστές εγκρίνουν συνδέσεις.'                      => 'Only administrators approve connections.',
		'Το αίτημα σύνδεσης έληξε ή δεν υπάρχει. Ξεκίνα ξανά από το Claude.' => 'The connection request expired or does not exist. Start again from Claude.',
		'Ανάγνωση: ρυθμίσεις, βάση, REST GET, σελίδες, αρχεία, logs'  => 'Read: settings, database, REST GET, pages, files, logs',
		'Εγγραφή: περιεχόμενο, options, πολυμέσα, caches (όπου το site το επιτρέπει, με ανοιχτό παράθυρο)' => 'Write: content, options, media, caches (where the site allows it, with an open window)',
		'Διαχείριση: plugins, θέματα, κανάλι ενημερώσεων (όπου το site το επιτρέπει, με ανοιχτό παράθυρο)' => 'Admin: plugins, themes, update channel (where the site allows it, with an open window)',
		'Site Bridge: έγκριση σύνδεσης'                               => 'Site Bridge: approve connection',
		'Έγκριση σύνδεσης στο Site Bridge'                            => 'Approve a connection to Site Bridge',
		'Συνδεδεμένος ως %s.'                                         => 'Logged in as %s.',
		'Μετά την έγκριση η σύνδεση επιστρέφει στο:'                  => 'After approval the connection returns to:',
		'Τοπική διεύθυνση (Claude Code): έγκρινε μόνο αν μόλις ξεκίνησες εσύ τη σύνδεση από τον υπολογιστή σου.' => 'Local address (Claude Code): approve only if you just started this connection from your own computer.',
		'Έγκρινε μόνο αν μόλις πάτησες εσύ Connect στο Claude. Ένας σύνδεσμος έγκρισης που σου έστειλε κάποιος άλλος συνδέει τον δικό του λογαριασμό με τα sites σου.' => 'Approve only if you just pressed Connect in Claude yourself. An approval link someone else sent you connects their account to your sites.',
		'Κάθε site εφαρμόζει επιπλέον το δικό του επίπεδο και το παράθυρο εγγραφής.' => 'Each site also applies its own level and write window.',
		'Και όσα sites προστεθούν αργότερα'                           => 'And any sites added later',
		'Το wp-config.php δεν έχει δικά του AUTH_KEY / AUTH_SALT (λείπουν ή έχουν το κείμενο του δείγματος). Το κλειδί υπογραφής του Site Bridge προστατεύεται τότε μόνο όσο και η βάση: πρόσθεσε νέα salts από το api.wordpress.org/secret-key/1.1/salt/ και κάνε ξανά σύζευξη.' => 'wp-config.php has no AUTH_KEY / AUTH_SALT of its own (missing, or the sample text). The Site Bridge signing key is then only as safe as the database: add new salts from api.wordpress.org/secret-key/1.1/salt/ and pair again.',
		'Το site αφαιρέθηκε από τη λίστα, αλλά δεν απάντησε για να ξεχάσει το Hub: στο ίδιο το site, Site Bridge → Πρόσβαση → «Ξέχνα το Hub».' => 'The site was removed from the list, but it did not answer to forget the Hub: on that site, Site Bridge → Access → «Forget the Hub».',
		'Διάλεξε τουλάχιστον ένα site και πάτησε ξανά Έγκριση.'        => 'Pick at least one site and press Approve again.',
		'Ο client ζήτησε επίσης: %s. Τίκαρέ τα μόνο αν τα χρειάζεσαι.' => 'The client also asked for: %s. Tick them only if you need them.',
		'Η έγκριση ισχύει 90 ημέρες. Ανακαλείται όποτε θέλεις από Noxpress → Site Bridge → Συνδέσεις.' => 'The approval lasts 90 days. Revoke it any time in Noxpress → Site Bridge → Connections.',
		'Έγκριση'                                                     => 'Approve',
		'Άρνηση'                                                      => 'Deny',

		// Footer.
		'Made with ❤ by %s'                                           => 'Made with ❤ by %s',
		'More plugins at'                                             => 'More plugins at',
		'♡ Στήριξε το Noxpress'                              => '♡ Support Noxpress',
		'Noxpress Dashboard'                                          => 'Noxpress Dashboard',

		// Hub pairing.
		'Αυτός δεν είναι κωδικός σύζευξης του Site Bridge.'           => 'This is not a Site Bridge pairing code.',
		'Ο κωδικός σύζευξης είναι κατεστραμμένος. Αντέγραψέ τον ξανά ολόκληρο.' => 'The pairing code is damaged. Copy it again in full.',
		'Ο κωδικός σύζευξης έληξε. Φτιάξε νέο στο site.'              => 'The pairing code expired. Make a new one on the site.',
		'Η διεύθυνση του site στον κωδικό δεν είναι έγκυρη.'          => 'The site address in the code is not valid.',
		'Το site πρέπει να έχει HTTPS.'                               => 'The site must have HTTPS.',
		'Αυτό το site υπάρχει ήδη στη λίστα. Αφαίρεσέ το πρώτα αν θέλεις νέα σύζευξη.' => 'This site is already on the list. Remove it first if you want a new pairing.',
		'Το site δεν απάντησε: %s'                                    => 'The site did not answer: %s',
		'η διεύθυνσή του δεν είναι δημόσια'                           => 'its address is not public',
		'καμία απάντηση'                                              => 'no answer',
		'Η απάντηση του site ήταν πολύ μεγάλη.'                       => 'The site\'s answer was too large.',
		'Η σύζευξη απέτυχε (%s). Έλεγξε ότι ο ρόλος Site είναι ενεργός στο site και ότι ο κωδικός δεν χρησιμοποιήθηκε ή έληξε.' => 'Pairing failed (%s). Check that the Site role is on at the site and that the code was not used already or expired.',
		// App tab (1.6.0).
		'Εφαρμογή'                                                    => 'App',
		'Εφαρμογή Android'                                            => 'Android app',
		'Η εφαρμογή Site Bridge ανοίγει και κλείνει το παράθυρο εγγραφής των sites αυτού του Hub από το κινητό, και δείχνει το ιστορικό. Τίποτα άλλο. Βλέπει μόνο sites με επίπεδο Εγγραφή ή Διαχείριση, και ανοίγει παράθυρο μόνο όπου το site το επιτρέπει στο Hub.' => 'The Site Bridge app opens and closes the write window of this Hub\'s sites from your phone, and shows the log. Nothing else. It sees only sites with level Write or Admin, and opens a window only where the site lets the Hub do it.',
		'Κάθε κινητό έχει δικά του κλειδιά, που δεν φεύγουν ποτέ από αυτό. Το άνοιγμα θέλει δαχτυλικό αποτύπωμα (ή το PIN του κινητού) κάθε φορά.' => 'Each phone has its own keys, which never leave it. Opening needs a fingerprint (or the phone\'s PIN) every time.',
		'Η PHP αυτού του server δεν έχει το openssl με καμπύλες EC: η εφαρμογή δεν μπορεί να συνδεθεί εδώ.' => 'This server\'s PHP has no openssl with EC curves: the app cannot connect here.',
		'Η εφαρμογή μπορεί να συνδεθεί σε αυτό το Hub'                => 'The app can connect to this Hub',
		'Email στον διαχειριστή σε κάθε άνοιγμα παραθύρου από την εφαρμογή' => 'E-mail the administrator each time the app opens a window',
		'Σύνδεση κινητού'                                             => 'Connect a phone',
		'Εγκατάστησε την εφαρμογή από τα %s (αρχείο site-bridge.apk).' => 'Install the app from the %s (file site-bridge.apk).',
		'releases του Noxpress'                                       => 'Noxpress releases',
		'Πάτα «Νέος κωδικός για κινητό» και σάρωσε το QR με την εφαρμογή (ή επικόλλησε τον κωδικό). Ισχύει 15 λεπτά και μία φορά.' => 'Press "New code for a phone" and scan the QR with the app (or paste the code). It works for 15 minutes, once.',
		'QR κωδικός σύνδεσης'                                         => 'Connection QR code',
		'Νέος κωδικός για κινητό'                                     => 'New code for a phone',
		'Συσκευές'                                                    => 'Devices',
		'Συσκευή'                                                     => 'Device',
		'Συνδέθηκε'                                                   => 'Connected',
		'Καμία συσκευή ακόμα.'                                        => 'No devices yet.',
		'Να ανακληθεί η συσκευή; Θα χρειαστεί νέα σύνδεση με QR.'     => 'Revoke this device? It will need a new QR connection.',
		'Η συσκευή ανακλήθηκε.'                                       => 'The device was revoked.',
		'Άγνωστη συσκευή.'                                            => 'Unknown device.',
		// privacy policy text.
		'Κάθε κλήση καταγράφεται στο αρχείο ελέγχου του site (εργαλείο, ώρα, διεύθυνση IP του αιτήματος) και σβήνεται μετά από τις ημέρες που ορίζει το κατάστημα (προεπιλογή 90). Από τους επισκέπτες το plugin δεν κρατά τίποτα.' => 'Every call is recorded in the site\'s audit log (tool, time, IP address of the request) and deleted after the number of days the shop sets (default 90). The plugin keeps nothing about visitors.',
		'Το κατάστημα χρησιμοποιεί το Site Bridge για να διαχειρίζεται το site με τη βοήθεια του Claude (Anthropic). Όταν ο διαχειριστής το ζητήσει, το Claude μπορεί να διαβάσει δεδομένα του καταστήματος, όπως παραγγελίες. Με την απόκρυψη προσωπικών δεδομένων ανοιχτή (η προεπιλογή), τα email, τα τηλέφωνα, οι διευθύνσεις και οι διευθύνσεις IP φτάνουν κρυμμένα.' => 'The shop uses Site Bridge to manage the site with the help of Claude (Anthropic). When an administrator asks, Claude can read the shop\'s data, such as orders. With personal data masking on (the default), e-mails, phone numbers, addresses and IP addresses arrive masked.',
		// Window scopes (1.17.0).
		'Εύρος: %s' => 'Scope: %s',
		'Προτάσεις εύρους σε αναμονή: %d (εγκρίνονται στο site ή στην εφαρμογή)' => 'Scope proposals waiting: %d (approve them on the site or in the app)',
		'εύρος' => 'scope',
		'Πλήρες' => 'Full',
		'περιμένει έγκριση' => 'waiting for approval',
		'Πλήρες (το εύρος σβήστηκε)' => 'Full (the scope was deleted)',
		'Προϊόντα' => 'Products',
		'Παραγγελίες' => 'Orders',
		'Κουπόνια' => 'Coupons',
		'Περιεχόμενο' => 'Content',
		'Πολυμέσα' => 'Media',
		'Καθαρισμός cache' => 'Cache flush',
		'με διαγραφές' => 'with deletions',
		'χωρίς διαγραφές' => 'no deletions',
		'έως %d εγγραφές σε κάθε άνοιγμα' => 'up to %d writes per opening',
		'Δεν υπάρχει σε αυτό το site.' => 'Not on this site.',
		'Εύρη παραθύρου' => 'Window scopes',
		'Ένα εύρος περιορίζει τι αλλάζει σε ένα διάστημα του ωραρίου, π.χ. «μόνο προϊόντα» για μια εβδομαδιαία ρουτίνα. Μέσα στο διάστημα κάθε εγγραφή, από όποιον κι αν έρχεται, πρέπει να ανήκει στο εύρος· τα εργαλεία διαχείρισης δεν τρέχουν ποτέ. Τρεις αρνήσεις στο ίδιο άνοιγμα κλείνουν το διάστημα νωρίτερα και σου στέλνουν email. Το χειροκίνητο παράθυρο μένει πάντα πλήρες.' => 'A scope limits what can change in a range of the schedule, e.g. "products only" for a weekly routine. Inside the range every write, whoever makes it, must fit the scope; admin tools never run. Three refusals in one opening close the range early and send you an e-mail. A window opened by hand is always full.',
		'Ένα εύρος ισχύει μόνο αφού το εγκρίνεις. Κάθε αλλαγή του τι επιτρέπει θέλει νέα έγκριση· ως τότε το διάστημα ανοίγει πλήρες, όπως πριν. Αν γυρίσεις το Site Bridge σε έκδοση πριν την 1.17.0, τα εύρη αγνοούνται και τα διαστήματα γίνονται πάλι πλήρη.' => 'A scope is in force only once you approve it. Any change of what it allows needs a new approval; until then the range opens full, as before. If you go back to a Site Bridge version before 1.17.0, scopes are ignored and the ranges are full again.',
		'Τώρα ισχύει: %1$s, ως %2$s' => 'In force now: %1$s, until %2$s',
		'Απομένουν %d εγγραφές σε αυτό το άνοιγμα.' => '%d writes left in this opening.',
		'Το τρέχον διάστημα έχει το εύρος «%s», που περιμένει έγκριση: ως τότε το παράθυρο είναι πλήρες.' => 'The current range has the scope "%s", which is waiting for approval: until then the window is full.',
		'Εύρος' => 'Scope',
		'Επιτρέπει' => 'Allows',
		'Διαστήματα' => 'Ranges',
		'Πρόταση του Claude' => 'Proposed by Claude',
		'Προτεινόμενο: %1$s %2$s–%3$s' => 'Proposed: %1$s %2$s–%3$s',
		'Εγκεκριμένο' => 'Approved',
		'Περιμένει έγκριση' => 'Waiting for approval',
		'Λήγει %s' => 'Ends %s',
		'Πρόσθεσε και το διάστημα στο ωράριο' => 'Also add the range to the schedule',
		'Επεξεργασία' => 'Edit',
		'Διαγραφή' => 'Delete',
		'Απόρριψη' => 'Reject',
		'Δεν υπάρχουν εύρη ακόμα. Όλα τα διαστήματα είναι πλήρη.' => 'No scopes yet. Every range is full.',
		'Επεξεργασία εύρους' => 'Edit scope',
		'Νέο εύρος' => 'New scope',
		'Όνομα' => 'Name',
		'Τι επιτρέπει' => 'What it allows',
		'Προϊόντα: προϊόντα, παραλλαγές, κατηγορίες και ετικέτες προϊόντων' => 'Products: products, variations, product categories and tags',
		'Παραγγελίες: παραγγελίες, σημειώσεις, επιστροφές χρημάτων' => 'Orders: orders, notes, refunds',
		'Περιεχόμενο: άρθρα, σελίδες, όροι, σχόλια, μενού' => 'Content: posts, pages, terms, comments, menus',
		'Πολυμέσα: ανέβασμα αρχείων και βιβλιοθήκη πολυμέσων' => 'Media: uploads and the media library',
		'Επιτρέπονται διαγραφές (DELETE και force)' => 'Deletions allowed (DELETE and force)',
		'Abilities (ακριβές όνομα, ένα ανά γραμμή, έως 20)' => 'Abilities (exact name, one per line, up to 20)',
		'Options για option_set (ακριβές όνομα, ένα ανά γραμμή, έως 20)' => 'Options for option_set (exact name, one per line, up to 20)',
		'Έως πόσες εγγραφές σε κάθε άνοιγμα (1–2000)' => 'Writes per opening, at most (1–2000)',
		'Μετά, οι εγγραφές απορρίπτονται ως το επόμενο άνοιγμα. Διάλεξε το εύρος σε ένα διάστημα του ωραρίου πιο πάνω.' => 'After that, writes are refused until the next opening. Pick the scope for a range of the schedule above.',
		'Αποθήκευση και έγκριση' => 'Save and approve',
		'Αποθήκευση χωρίς έγκριση' => 'Save without approving',
		'Το εύρος δεν αποθηκεύτηκε (έως 20 εύρη).' => 'The scope was not saved (at most 20 scopes).',
		'Το εύρος αποθηκεύτηκε και εγκρίθηκε.' => 'The scope was saved and approved.',
		'Το εύρος αποθηκεύτηκε και περιμένει έγκριση: ως τότε τα διαστήματά του είναι πλήρη.' => 'The scope was saved and is waiting for approval: until then its ranges are full.',
		'Άγνωστο εύρος.' => 'Unknown scope.',
		'Το εύρος εγκρίθηκε.' => 'The scope was approved.',
		'Το προτεινόμενο διάστημα μπήκε στο ωράριο.' => 'The proposed range was added to the schedule.',
		'Το διάστημα του ωραρίου που ταιριάζει χρησιμοποιεί τώρα αυτό το εύρος.' => 'The matching range of the schedule now uses this scope.',
		'Το προτεινόμενο διάστημα δεν χωρά στο ωράριο (επικάλυψη ή πάνω από 12 ώρες) και δεν μπήκε.' => 'The proposed range does not fit the schedule (overlap or over 12 hours) and was not added.',
		'Το προτεινόμενο διάστημα δεν είναι στο ωράριο: διάλεξε το εύρος σε ένα διάστημα πιο πάνω.' => 'The proposed range is not in the schedule: pick the scope for a range above.',
		'Το εύρος σβήστηκε· τα διαστήματά του είναι πάλι πλήρη.' => 'The scope was deleted; its ranges are full again.',
	);

	public static function init(): void {
		add_filter( 'gettext_site-bridge', array( __CLASS__, 'filter' ), 10, 3 );
	}

	/** 'el' | 'en' for a locale string. */
	public static function from_locale( string $locale ): string {
		return ( 0 === strpos( strtolower( $locale ), 'el' ) ) ? 'el' : 'en';
	}

	/** 'el' | 'en' for the current user (admin screens). */
	public static function lang(): string {
		if ( null !== self::$lang ) {
			return self::$lang;
		}
		$uid    = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
		$choice = $uid ? (string) get_user_meta( $uid, 'rs_lang', true ) : '';
		if ( 'el' === $choice || 'en' === $choice ) {
			$lang = $choice;
		} else {
			$locale = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
			$lang   = self::from_locale( (string) $locale );
		}
		// Cache only once the user is known (not before set_current_user).
		if ( did_action( 'set_current_user' ) ) {
			self::$lang = $lang;
		}
		return $lang;
	}

	/** gettext_site-bridge filter. */
	public static function filter( $translation, $text, $domain ) {
		if ( 'site-bridge' === $domain && isset( self::$dict[ $text ] ) && 'en' === self::lang() ) {
			return self::$dict[ $text ];
		}
		return $translation;
	}
}
