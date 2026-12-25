<?php
/**
 * Noxpress_Core — shared menu, suite catalog and language (Bible §16).
 *
 * Loaded once per request by noxpress_core_boot() (loader.php), from the
 * newest copy among the active Noxpress plugins. Runs with or without
 * WooCommerce, so a site can always reach the hub and receive updates.
 *
 * Dispatch map:
 *  - Noxpress_Core     → catalog of suite plugins (plus plugins known only
 *                        from the signed list, since 1.4.0), top-level menu, language,
 *                        page-cache helpers (no_page_cache, purge_page_cache)
 *  - Noxpress_Updater  → updates.json (signed, with serial and expiry since
 *                        1.3.0), update transient, plugin details, package
 *                        verification (sha256 + Ed25519)
 *  - Noxpress_Safe     → shared security helpers (public URLs, CSV, salts,
 *                        tag attributes, AI note, client IP), since 1.3.0
 *  - Noxpress_Hub      → the "Noxpress" landing page, channel setting
 *  - Noxpress_Menu     → short per-user submenu, tab bar, Ctrl+K (1.5.0)
 *  - Noxpress_Status   → one mode (off / test / live) per plugin, the hub's
 *                        «Κατάσταση σουίτας» panel, ability
 *                        noxpress/suite-status (1.7.0)
 *
 * Language (Bible §9): Greek msgids in the 'noxpress' domain, English from
 * the dictionary below; rs_lang (user meta) is read only.
 */

defined( 'ABSPATH' ) || exit;

final class Noxpress_Core {

	/** Shared top-level menu slug (Bible §8). */
	const MENU = 'noxpress';

	/** Per-request cache: 'el' | 'en'. */
	private static $lang = null;

	private static $dict = array(
		'Noxpress'                                              => 'Noxpress',
		'Επισκόπηση'                                            => 'Overview',
		'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.'       => 'You do not have access to this page.',

		// Catalog.
		'Καταμερισμός εσόδων ανά δικαιούχο, ΦΠΑ, ledger και portal δικαιούχων.' => 'Revenue split per beneficiary, VAT, ledger and beneficiary portal.',
		'Εικόνα του καταστήματος με μια ματιά: παραγγελίες, επιστροφές, στοκ και οφειλές.' => 'Your store at a glance: orders, refunds, stock and amounts owed.',
		'Μαζική μορφοποίηση κειμένων προϊόντων με preview, dry run και undo.' => 'Bulk formatting of product texts with preview, dry run and undo.',
		'Διορθώνει κλασικά θέματα WooCommerce χωρίς child theme και χωρίς αλλαγή στα αρχεία τους.' => 'Fixes classic WooCommerce themes without a child theme and without editing their files.',
		'Λιτά φίλτρα προϊόντων για κλασικά θέματα, με ομαδοποίηση τιμών χαρακτηριστικών.' => 'Lean product filters for classic themes, with value groups for attributes.',
		'Συνδέει τις μορφές ενός έργου (έντυπο, ebook, ηχητικό βιβλίο, ταινία) με το μπλοκ «Διαθέσιμες μορφές».' => 'Links the formats of a work (print, e-book, audiobook, film) with an "Available formats" block.',
		'Φόρμα υπαναχώρησης για πελάτες και επισκέπτες, με απόδειξη και λίστα αιτημάτων.' => 'Withdrawal form for customers and guests, with a receipt and a request list.',
		'Δείγμα βιβλίου στη σελίδα του προϊόντος: ξεχωριστό PDF μόνο με τις σελίδες που διαλέγεις.' => 'A book sample on the product page: a separate PDF with only the pages you choose.',
		'Δωρεάν αποστολή με μπάρα προόδου και χρόνος παράδοσης στη σελίδα προϊόντος.' => 'Free shipping progress bar and delivery time on the product page.',
		'Μία σελίδα για κάθε δημιουργό, με τα έργα του ανά ρόλο, συνδέσμους από τα προϊόντα και ευρετήριο.' => 'One page for every creator, with their works by role, links from the products and an index.',
		'Παραλαβή από το κατάστημα στο ταμείο, με επιλογή καταστήματος, ώρες και χωρίς μεταφορικά.' => 'Store pickup at checkout, with a choice of store, opening hours and no shipping cost.',
		'Απόκρυψη κατηγοριών και των προϊόντων τους από το shop, την αναζήτηση και τα blocks, χωρίς αλλαγή στα προϊόντα.' => 'Hide categories and their products from the shop, search and blocks, without changing the products.',
		'Swatches για τις παραλλαγές: χρώματα, εικόνες και κουμπιά, οδηγός μεγεθών και swatches στις κάρτες του καταστήματος.' => 'Swatches for variations: colors, images and buttons, a size guide and swatches on shop cards.',
		'Ελληνικά σε λατινικά στα slugs και στα ονόματα αρχείων, με μαζική μετατροπή των υπαρχόντων.' => 'Greek to Latin in slugs and file names, with bulk conversion of existing ones.',
		'Σύνδεση με το orOS σε modules: φόρμα εγγραφής και κουτάκι στο ταμείο για τη λίστα σου στο orOS Newsletter.' => 'Connects the site to orOS in modules: sign-up form and checkout checkbox for your list in orOS Newsletter.',
		'Πακέτα προϊόντων: κάθε προϊόν με το δικό του απόθεμα και ΦΠΑ, έκπτωση πακέτου και σωστές αναφορές πωλήσεων.' => 'Product bundles: every product with its own stock and VAT, a bundle discount and correct sales reports.',
		'Κοστολόγηση έκδοσης για υποψήφιους συγγραφείς: ποσό ανά υπηρεσία και σύνολο, με τους συντελεστές κρυφούς στον server και αιτήματα «Ενδιαφέρομαι».' => 'Publishing quotes for prospective authors: an amount per service and a total, with the rates hidden on the server and “I\'m interested” requests.',
		'Προπαραγγελίες με ημερομηνία κυκλοφορίας: σήμα και κουμπί στο κατάστημα, η ημερομηνία στο καλάθι και στην παραγγελία, αυτόματη κυκλοφορία και emails.' => 'Pre-orders with a release date: badge and button in the store, the date in the cart and on the order, automatic release and emails.',
		'Λίστα επιθυμιών: καρδιά στα προϊόντα, λίστα για επισκέπτες χωρίς cookies, κοινοποίηση και αναφορά με τα πιο επιθυμητά προϊόντα.' => 'Wishlist: a heart on products, guest lists without cookies, sharing and a report of the most wanted products.',
		'Δώρο με αφιέρωση στο ταμείο, μήνυμα και προϊόντα στη σελίδα ευχαριστίας, και κουπόνι ευχαριστίας για την επόμενη παραγγελία.' => 'A gift option with a message at checkout, a message and products on the thank-you page, and a thank-you coupon for the next order.',
		'Πλήρες αντίγραφο ασφαλείας και επαναφορά του site, εδώ ή σε άλλον server, με αλλαγή domain χωρίς χειροκίνητες διορθώσεις.' => 'Full backup and restore of the site, here or on another server, with a domain change and no manual fixes.',
		'Ενότητες προϊόντων με το shortcode [products]: marker classes που εξαιρούν προϊόντα, κατηγορίες ή προπαραγγελίες και φιλτράρουν με λέξη στον τίτλο.' => 'Product sections with the [products] shortcode: marker classes that leave out products, categories or pre-orders and filter by a word in the title.',
		'Τίτλοι άλλων εκδοτικών από τον κατάλογο Bookpoint (ΟΣΔΕΛ) ως προϊόντα: αναζήτηση και εισαγωγή, κανόνες ανά εκδότη και καθημερινός συγχρονισμός τιμής και διαθεσιμότητας.' => 'Titles of other publishers from the Bookpoint catalogue (OSDEL) as products: search and import, rules per publisher and a daily sync of price and availability.',
		'Το live chat του PurioChat στο κινητό: διακόπτης online / offline, ειδοποιήσεις για κάθε αίτημα και μήνυμα, και απαντήσεις από την εφαρμογή Android.' => "PurioChat's live chat on your phone: an online / offline switch, notifications for every request and message, and replies from the Android app.",
		'Λογαριασμοί χονδρικής για βιβλιοπωλεία: προκαθορισμένη έκπτωση στους τίτλους που ορίζεις, και API (Trade Feed) σε JSON ή XML για να περνούν τα βιβλία στα δικά τους e-shops.' => 'Trade accounts for bookstores: a preset discount on the titles you choose, and an API (Trade Feed) in JSON or XML to list the books in their own e-shops.',
		'Page cache για επισκέπτες με έξυπνο καθάρισμα και preload, minify CSS / JS, lazy load και YouTube με κλικ. Αντικαθιστά το WP Rocket· ο Claude το χειρίζεται μέσω Site Bridge.' => 'A page cache for visitors with smart purging and preload, CSS / JS minify, lazy load and click-to-play YouTube. Replaces WP Rocket; Claude runs it through Site Bridge.',
		'Ανακοινώνει γεγονότα του site σε ένα Viber Channel: νέα προϊόντα, newsletter που στάλθηκε, νέα βίντεο YouTube και αναρτήσεις που ετοιμάζεις, με ουρά, έγκριση και ιστορικό.' => "Announces your site's events on a Viber Channel: new products, a newsletter that went out, new YouTube videos and posts you prepare, with a queue, approval and a history.",
		'Σύνδεση πελατών χωρίς κωδικό: σύνδεσμος μίας χρήσης με email από τη φόρμα σύνδεσης και το ταμείο, με λήξη, όριο αιτημάτων και σελίδα επιβεβαίωσης.' => 'Passwordless login for customers: a one-time link by email from the login form and the checkout, with expiry, rate limits and a confirmation page.',
		'Για βιβλιοπωλεία: οι τίτλοι ενός εκδότη με Trade Accounts στο δικό σου κατάστημα, με επικόλληση του email του και ένα κουμπί· καθημερινή ενημέρωση τιμής, διαθεσιμότητας και προπαραγγελιών, χωρίς να χάνονται οι δικές σου αλλαγές.' => "For bookshops: a publisher's titles from its Trade Accounts feed in your own shop, by pasting its e-mail and pressing one button; price, availability and pre-orders update every day without losing your own edits.",
		'Οι εικόνες JPEG και PNG γίνονται WebP (και προαιρετικά AVIF) στον δικό σου server, σε μικρές παρτίδες στο παρασκήνιο. Τα πρωτότυπα δεν αλλάζουν ποτέ, χωρίς λογαριασμό, όριο ή εξωτερική υπηρεσία.' => 'JPEG and PNG images become WebP (and optionally AVIF) on your own server, in small background batches. The originals never change; no account, quota or external service.',
		'Ανακατευθύνσεις 301 / 410 για παλιές διευθύνσεις, μόνο εκεί που το site απαντά 404, και log των 404 σε ιδιωτικό αρχείο χωρίς IP και χωρίς bots, με πρόταση στόχου και εισαγωγή από Rank Math, Redirection, Yoast και CSV.' => '301 / 410 redirects for old addresses, only where the site answers 404, and a 404 log in a private file without IPs or bots, with suggested targets and import from Rank Math, Redirection, Yoast and CSV.',
		'Τίτλοι και περιγραφές από templates, robots, canonical, ένα γράφημα JSON-LD, Open Graph, XML sitemaps και llms.txt χωρίς προσωπικά δεδομένα. Εισαγωγή από το Rank Math με δοκιμαστική εκτέλεση, σύγκριση πριν τη μετάβαση και μετάβαση με ένα κλικ.' => 'Titles and descriptions from templates, robots, canonical, one JSON-LD graph, Open Graph, XML sitemaps and an llms.txt without personal data. Import from Rank Math with a dry run, a comparison before the switch and a one-click switch-over.',
		'Κόστη και καθαρό αποτέλεσμα ανά προϊόν: παραγωγή ανά κατηγορία, μεταφορικά, αναλώσιμα και προμήθειες πληρωμών μοιρασμένα στις παραγγελίες του μήνα, αμοιβές δημιουργών, γενικά έξοδα, νεκρό σημείο, CSV και ροή για το orOS Budget.' => 'Costs and net result per product: production by category, shipping, consumables and payment fees spread over the month\'s orders, creator payouts, general expenses, break-even, CSV and a feed for orOS Budget.',
		'Feeds προϊόντων για Google Merchant Center, Skroutz, BestPrice, τον κατάλογο Meta και CSV: ένα στατικό αρχείο ανά feed με σταθερό URL, ανανέωση στο παρασκήνιο, GTIN / ISBN, εκδότης, προπαραγγελίες, έλεγχος πριν τη δημοσίευση και εισαγωγή από το CTX Feed.' => 'Product feeds for Google Merchant Center, Skroutz, BestPrice, the Meta catalog and CSV: one static file per feed with a fixed URL, background refresh, GTIN / ISBN, publisher, pre-orders, a check before publishing and an import from CTX Feed.',
		'Κανόνες εκπτώσεων με ημερομηνίες: προσφορές σε προϊόντα και κατηγορίες, κλιμακωτή έκπτωση ποσότητας, «3 για 2» και έκπτωση καλαθιού, με ανώτατο όριο ανά παραγγελία, δοκιμή καλαθιού και τη χαμηλότερη τιμή 30 ημερών (Omnibus).' => 'Dated discount rules: sales on products and categories, quantity tiers, “3 for 2” and a cart discount, with an order cap, a test cart and the lowest price of 30 days (Omnibus).',
		'Σελίδα «Σύντομα κοντά σας» ή «Συντήρηση» για τους επισκέπτες, ενώ εσύ, ο πελάτης με σύνδεσμο προεπισκόπησης και οι IP σου βλέπετε κανονικά το site. 503 με Retry-After ή noindex, ώρα έναρξης και λήξης, καθάρισμα της page cache, και πληρωμές, REST και login που δεν κόβονται ποτέ.' => 'A “Coming soon” or “Maintenance” page for visitors, while you, your client with a preview link and your IPs see the real site. 503 with Retry-After or noindex, start and end times, page cache purging, and payments, REST and login never cut off.',
		'Φόρμα «Ειδοποίησέ με όταν ξαναέρθει» σε εξαντλημένα προϊόντα και παραλλαγές: επιβεβαίωση με email για τους επισκέπτες, ένα email όταν το προϊόν ξαναμπεί σε απόθεμα, αποστολή σε παρτίδες στο παρασκήνιο και ζήτηση ανά προϊόν, χωρίς newsletter.' => 'A “Notify me when it is back” form on out-of-stock products and variations: email confirmation for guests, one email when the product is back in stock, background sending in batches and demand per product, no newsletter.',
		'Εκδηλώσεις (παρουσιάσεις, βραδιές, υπογραφές, συναυλίες, εργαστήρια, online) με ημερομηνία, χώρο, κατάσταση και είσοδο, συνδεδεμένες με προϊόντα και δημιουργούς: λίστα επερχόμενων, αρχείο, «Πρόσθεσε στο ημερολόγιο» και Event schema.' => 'Events (book presentations, evenings, signings, concerts, workshops, online) with a date, venue, status and entry, linked to products and creators: an upcoming list, an archive, “Add to calendar” and Event schema.',
		'Επιπλέον καρτέλες στη σελίδα προϊόντος, ανά προϊόν και κοινές ανά κατηγορία, ετικέτα ή είδος, βίντεο που φορτώνουν μόνο με κλικ, μία σειρά για όλες τις καρτέλες και εισαγωγή από το Custom Product Tabs for WooCommerce.' => 'Extra tabs on the product page, per product and shared by category, tag or product type, videos that load only on a click, one order for every tab, and an import from Custom Product Tabs for WooCommerce.',
		'Αναζήτηση προϊόντων με προτάσεις καθώς γράφει ο επισκέπτης: τίτλος, ISBN, συγγραφείς, χωρίς τόνους, με greeklish και με ανοχή σε μικρά λάθη. Οι φόρμες του θέματος μένουν ίδιες, ένα ακριβές ISBN ανοίγει κατευθείαν το προϊόν, και εισαγωγή από το FiboSearch.' => 'Product search with suggestions as the visitor types: title, ISBN, authors, without accents, with greeklish and tolerant of small typos. The theme\'s forms stay the same, an exact ISBN opens the product directly, and an import from FiboSearch.',
		'Απόδειξη ή τιμολόγιο στο ταμείο (κλασικό και block): επωνυμία, ΑΦΜ, ΔΟΥ και δραστηριότητα, έλεγχος του ελληνικού ΑΦΜ με το ψηφίο ελέγχου και των ΑΦΜ της ΕΕ στο VIES, τα στοιχεία στην παραγγελία και στα emails, και λίστα τιμολογίων με CSV για τον λογιστή.' => 'Receipt or invoice at checkout (classic and block): company name, VAT number, tax office and activity, a check-digit test for Greek numbers and a VIES check for EU ones, the details on the order and in the emails, and an invoice list with CSV for the accountant.',
		'Όριο αποτυχημένων συνδέσεων ανά IP και ανά λογαριασμό με κλείδωμα και ξεκλείδωμα με email, κλείσιμο των συνδέσεων μέσω XML-RPC, προστασία από απαρίθμηση χρηστών και email σε σύνδεση διαχειριστή από νέα συσκευή.' => 'Limits on failed logins per IP and per account, with lockouts and an unlock link by e-mail, XML-RPC logins switched off, protection against user enumeration and an e-mail when an administrator logs in from a new device.',
		'Ποιος άλλαξε τι και πότε: προϊόντα, τιμές, παραγγελίες, κουπόνια, σελίδες, χρήστες, plugins και ρυθμίσεις, με την πηγή κάθε αλλαγής (admin, REST, WP-CLI, Site Bridge). Χωρίς μυστικά και χωρίς στοιχεία πελατών, IP με μάσκα, email για τις κρίσιμες αλλαγές.' => 'Who changed what and when: products, prices, orders, coupons, pages, users, plugins and settings, with the source of every change (admin, REST, WP-CLI, Site Bridge). No secrets and no customer details, masked IPs, e-mail for critical changes.',
		'Όλα τα email του site μέσω SMTP (με έτοιμη ρύθμιση για Proton Mail) ή μέσω Brevo, Mailgun, SendGrid, Postmark και Amazon SES, με εφεδρική σύνδεση, αρχείο αποστολών, δοκιμαστικό email και πάγωμα της αποστολής σε αντίγραφα του site.' => 'Every email of the site over SMTP (with a ready setup for Proton Mail) or through Brevo, Mailgun, SendGrid, Postmark and Amazon SES, with a backup connection, a sent log, a test email and sending paused on copies of the site.',
		'Ψηφιακές δωροκάρτες ως προϊόν, με αποστολή σε ημερομηνία με email και εκτυπώσιμο PDF, εξαργύρωση ως πληρωμή στο κλασικό και στο block ταμείο, υπόλοιπο για την επόμενη αγορά και ημερολόγιο κάθε κίνησης.' => 'Digital gift cards as a product, delivered on a date by email with a printable PDF, redeemed as a payment in the classic and block checkout, with the balance kept for the next order and a ledger of every movement.',
		'Υδατογράφημα με τα στοιχεία του αγοραστή στα PDF και EPUB που πουλάς, σελίδα «Η βιβλιοθήκη μου» στον λογαριασμό του πελάτη και εργαλείο που βρίσκει από ποια παραγγελία βγήκε ένα αρχείο που διέρρευσε.' => 'Buyer watermarks in the PDF and EPUB files you sell, a “My library” page in the customer\'s account and a tool that finds which order a leaked file came from.',

		'Μια αγγλική εκδοχή του site στο /en/ για επισκέπτες από το εξωτερικό: WordPress, WooCommerce, καλάθι και checkout στα αγγλικά, και αγγλικά κείμενα μόνο για όσα προϊόντα και σελίδες θέλεις.' => 'An English version of the site at /en/ for visitors from abroad: WordPress, WooCommerce, cart and checkout in English, and English texts only for the products and pages you want.',
		'Banner συγκατάθεσης για cookies με τρία ίσα κουμπιά. Κρατά scripts, βίντεο και χάρτες τρίτων μέχρι την επιλογή του επισκέπτη, με Google Consent Mode v2, WP Consent API, αρχείο συγκατάθεσης χωρίς IP και λίστα cookies για τη σελίδα πολιτικής. Δουλεύει με page cache.' => 'A cookie consent banner with three equal buttons. Holds back third-party scripts, videos and maps until the visitor chooses, with Google Consent Mode v2, WP Consent API, a consent log without IP addresses and a cookie list for the policy page. Works with page caches.',
		'Το Claude διαχειρίζεται τα sites σου μέσω MCP, από τους δικούς σου servers, με επίπεδο πρόσβασης ανά site και ιστορικό κάθε κλήσης.' => 'Claude manages your sites over MCP, from your own servers, with an access level per site and a log of every call.',

		// Hub.
		'Όλα τα plugins της σουίτας Noxpress: κατάσταση, εκδόσεις και ενημερώσεις.' => 'Every plugin of the Noxpress suite: status, versions and updates.',
		'Plugins'                                               => 'Plugins',
		'Plugin'                                                => 'Plugin',
		'Κατάσταση'                                             => 'Status',
		'Έκδοση'                                                => 'Version',
		'Ενέργειες'                                             => 'Actions',
		'Ενεργό'                                                => 'Active',
		'Ανενεργό'                                              => 'Inactive',
		'Δεν είναι εγκατεστημένο'                               => 'Not installed',
		'Ενημερωμένο'                                           => 'Up to date',
		'Διαθέσιμη: %s'                                         => 'Available: %s',
		'beta'                                                  => 'beta',
		'Άνοιγμα'                                               => 'Open',
		'Ενημέρωση'                                             => 'Update',
		'Εγκατάσταση'                                           => 'Install',
		'Ενεργοποίηση'                                          => 'Activate',
		'Αλλαγές'                                               => 'Changelog',
		'Αυτόματες ενημερώσεις: ναι'                            => 'Auto-updates: on',
		'Αυτόματες ενημερώσεις: όχι'                            => 'Auto-updates: off',
		'Απενεργοποίηση αυτόματων'                              => 'Disable auto-updates',
		'Ενεργοποίηση αυτόματων'                                => 'Enable auto-updates',
		'Ενημερώσεις'                                           => 'Updates',
		'Κανάλι ενημερώσεων'                                    => 'Update channel',
		'Stable: μόνο εκδόσεις που έχουν δοκιμαστεί.'           => 'Stable: tested releases only.',
		'Beta: και οι νέες εκδόσεις που δοκιμάζονται ακόμα.'    => 'Beta: also new releases still under testing.',
		'Αποθήκευση'                                            => 'Save',
		'Έλεγχος τώρα'                                          => 'Check now',
		'Τελευταίος έλεγχος: %s'                                => 'Last check: %s',
		'Τελευταίος έλεγχος: ποτέ'                              => 'Last check: never',
		'Η λίστα εκδόσεων δεν είναι διαθέσιμη αυτή τη στιγμή (noxpress.tech). Θα ξαναδοκιμάσει αυτόματα.' => 'The version list is not available right now (noxpress.tech). It will retry automatically.',
		'Η λίστα εκδόσεων έχει λήξει και δεν μπορεί να επιβεβαιωθεί, άρα το site δεν προτείνει ενημερώσεις. Θα ξαναδοκιμάσει αυτόματα· αν μένει έτσι πάνω από μία μέρα, ρώτα στο noxpress.tech.' => 'The version list has expired and cannot be confirmed, so the site offers no updates. It will retry automatically; if this lasts more than a day, ask at noxpress.tech.',
		'Η λίστα εκδόσεων που ήρθε είναι παλιότερη από αυτήν που έχει ήδη δει το site, άρα αγνοήθηκε. Οι ενημερώσεις συνεχίζουν με την επόμενη έγκυρη λίστα.' => 'The version list received is older than one this site has already seen, so it was ignored. Updates continue with the next valid list.',
		'Η λίστα εκδόσεων δεν έχει έγκυρη υπογραφή, άρα αγνοήθηκε. Οι ενημερώσεις συνεχίζουν με την επόμενη έγκυρη λίστα.' => 'The version list has no valid signature, so it was ignored. Updates continue with the next valid list.',
		'Η λίστα εκδόσεων έχει λήξει. Η εγκατάσταση ακυρώθηκε.' => 'The version list has expired. The installation was cancelled.',
		'Το πακέτο είναι παλιότερο από την εγκατεστημένη έκδοση. Η εγκατάσταση ακυρώθηκε.' => 'The package is older than the installed version. The installation was cancelled.',
		'Η διεύθυνση δεν είναι δημόσια (τοπικό ή εσωτερικό δίκτυο): το αίτημα δεν στάλθηκε.' => 'The address is not public (local or internal network): the request was not sent.',
		'Ο server δεν έχει cURL, οπότε η σύνδεση δεν δένεται με τη δημόσια διεύθυνση που ελέγχθηκε: το αίτημα δεν στάλθηκε.' => 'The server has no cURL, so the connection cannot be tied to the checked public address: the request was not sent.',
		'Ο server στέλνει τα αιτήματα μέσω proxy, οπότε η σύνδεση δεν δένεται με τη δημόσια διεύθυνση που ελέγχθηκε: το αίτημα δεν στάλθηκε.' => 'The server sends requests through a proxy, so the connection cannot be tied to the checked public address: the request was not sent.',
		'Οι αλλαγές αρχείων είναι απενεργοποιημένες σε αυτό το site (DISALLOW_FILE_MODS): οι ενημερώσεις και οι εγκαταστάσεις γίνονται εκτός WordPress.' => 'File changes are disabled on this site (DISALLOW_FILE_MODS): updates and installs happen outside WordPress.',
		'Οι εγκαταστάσεις και οι ενημερώσεις γίνονται από διαχειριστή του site.' => 'Installs and updates are done by a site administrator.',
		'Το κανάλι ενημερώσεων αποθηκεύτηκε.'                   => 'The update channel was saved.',
		'Ο έλεγχος για ενημερώσεις ολοκληρώθηκε.'               => 'The update check is complete.',
		'Χρήση με δική σου ευθύνη: τα plugins του Noxpress είναι δωρεάν λογισμικό που παρέχεται «ως έχει», χωρίς καμία εγγύηση. Δοκίμασέ τα πρώτα σε αντίγραφο του site και κράτα πλήρες backup του site και της βάσης πριν από κάθε εγκατάσταση, ενημέρωση ή αφαίρεση. Στο μέγιστο βαθμό που επιτρέπει ο νόμος, δεν υπάρχει καμία ευθύνη για απώλεια δεδομένων, παραγγελιών, εσόδων ή οποιαδήποτε άλλη ζημιά.' => 'Use at your own risk: Noxpress plugins are free software, provided "as is", without warranty of any kind. Test them on a staging copy first and keep a full backup of your site and database before any install, update or removal. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage.',
		'Κάθε πακέτο ελέγχεται με sha256 και ψηφιακή υπογραφή πριν από την εγκατάσταση.' => 'Every package is checked with sha256 and a digital signature before it is installed.',

		// Other channel (hub).
		'Υπάρχει νεότερη beta έκδοση για %d plugin.'            => 'There is a newer beta version for %d plugin.',
		'Υπάρχουν νεότερες beta εκδόσεις για %d plugins.'       => 'There are newer beta versions for %d plugins.',
		'Οι beta εκδόσεις δοκιμάζονται ακόμα. Σε live site, καλύτερα πρώτα σε δοκιμαστικό ή με πρόσφατο backup.' => 'Beta versions are still being tested. On a live site, try them on a test site first or have a recent backup.',
		'Μετάβαση στο Beta για όλα'                             => 'Switch everything to Beta',
		'ή «Εγκατάσταση beta» μόνο για όποιο plugin θέλεις, πιο κάτω.' => 'or "Install beta" only for the plugins you choose, below.',
		'Νεότερη beta: %s'                                      => 'Newer beta: %s',
		'Νεότερη stable: %s'                                    => 'Newer stable: %s',
		'Εγκατάσταση beta'                                      => 'Install beta',
		'Αλλαγές beta'                                          => 'Beta changelog',
		'Οι beta εκδόσεις δοκιμάζονται ακόμα. Να εγκατασταθεί η beta;' => 'Beta versions are still being tested. Install the beta?',
		'Απόκρυψη για αυτή την έκδοση'                          => 'Hide for this version',
		'Η ειδοποίηση για το %1$s %2$s κρύφτηκε. Θα ξαναεμφανιστεί με νεότερη έκδοση.' => 'The notice for %1$s %2$s is hidden. It comes back with a newer version.',

		// Bulk actions (hub).
		'Άγνωστο plugin της σουίτας.'                           => 'Unknown suite plugin.',
		'Η απενεργοποίηση δεν έγινε.'                           => 'The plugin could not be deactivated.',
		'Οι μαζικές ενέργειες γίνονται από το network admin.'   => 'Bulk actions are done from the network admin.',
		'Σβήνει κλειδιά και συζεύξεις: κόβεται η σύνδεση του Claude με τα sites.' => 'Deletes keys and pairings: Claude loses its connection to the sites.',
		'Χωρίς το τικ «Να μείνουν τα αντίγραφα» στις ρυθμίσεις του, σβήνει όλα τα backups.' => 'Without the "Keep backups" tick in its settings, it deletes every backup.',
		'Εγκατάσταση όλων (%d)'                                 => 'Install all (%d)',
		'Ενημέρωση όλων (%d)'                                   => 'Update all (%d)',
		'Απεγκατάσταση όλων (%d)'                               => 'Uninstall all (%d)',
		'ΔΙΑΓΡΑΦΗ'                                              => 'DELETE',
		'Εγκατάσταση όλων'                                      => 'Install all',
		'Ενημέρωση όλων'                                        => 'Update all',
		'Απεγκατάσταση όλων'                                    => 'Uninstall all',
		'Τα plugins εγκαθίστανται ένα-ένα, από το κανάλι ενημερώσεων του site. Δεν ενεργοποιούνται, εκτός αν το τσεκάρεις.' => 'The plugins are installed one by one, from the site\'s update channel. They are not activated unless you tick it.',
		'Τα plugins ενημερώνονται ένα-ένα. Όσα είναι ενεργά μένουν ενεργά.' => 'The plugins are updated one by one. Active ones stay active.',
		'Τα plugins απενεργοποιούνται και διαγράφονται. Η διαγραφή τρέχει το uninstall κάθε plugin: σβήνει ρυθμίσεις και δεδομένα του, εκτός από όσα κρατά το ίδιο το plugin (π.χ. παραγγελίες ή ό,τι έχεις τσεκάρει να μείνει στα Εργαλεία του). Δεν αναιρείται.' => 'The plugins are deactivated and deleted. Deleting runs each plugin\'s uninstall: it removes its settings and data, except what the plugin itself keeps (e.g. orders, or whatever you ticked to keep in its Tools). This cannot be undone.',
		'Σε live site τα χαρακτηριστικά τους φεύγουν αμέσως από το κατάστημα. Καλύτερα με πρόσφατο backup.' => 'On a live site their features leave the store at once. Best with a recent backup.',
		'Plugins μόνο με beta έκδοση, που δεν μπαίνουν στο κανάλι Stable: %d. Για αυτά, «Μετάβαση στο Beta για όλα» ή «Εγκατάσταση beta» στη γραμμή τους.' => 'Plugins with only a beta version, left out on the Stable channel: %d. For those, use "Switch everything to Beta" or "Install beta" on their row.',
		'Ενεργοποίηση μετά την εγκατάσταση'                     => 'Activate after installing',
		'Γράψε %s για επιβεβαίωση:'                             => 'Type %s to confirm:',
		'Έναρξη'                                                => 'Start',
		'Άκυρο'                                                 => 'Cancel',
		'Κλείσιμο'                                              => 'Close',
		'Σε αναμονή'                                            => 'Waiting',
		'Γίνεται…'                                              => 'Working…',
		'Έγινε'                                                 => 'Done',
		'Σφάλμα'                                                => 'Error',
		'Ολοκληρώθηκε. Έγιναν: %1$d, σφάλματα: %2$d.'          => 'Finished. Done: %1$d, failed: %2$d.',
		'Δεν έμεινε κανένα plugin της σουίτας, άρα ούτε αυτή η σελίδα. Συνέχεια στη σελίδα Plugins.' => 'No suite plugin is left, so neither is this page. Continue on the Plugins page.',
		'Η εργασία δεν τελείωσε. Να φύγεις από τη σελίδα;'       => 'The task is not finished. Leave the page?',
		'Σφάλμα δικτύου.'                                       => 'Network error.',

		// Updater errors.
		'Το πακέτο δεν υπάρχει στη λίστα εκδόσεων του Noxpress.' => 'The package is not in the Noxpress version list.',
		'Δεν υπάρχει τώρα έγκυρη υπογεγραμμένη έκδοση για αυτό το plugin του Noxpress. Δοκίμασε ξανά αργότερα.' => 'There is no valid signed release of this Noxpress plugin right now. Try again later.',
		'Αυτό το πακέτο του WordPress.org έχει το όνομα ενός plugin του Noxpress και δεν εγκαθίσταται στη θέση του.' => 'This WordPress.org package has the name of a Noxpress plugin and is not installed in its place.',
		'Το πακέτο δεν ταιριάζει με το sha256 της λίστας εκδόσεων. Η εγκατάσταση ακυρώθηκε.' => 'The package does not match the sha256 of the version list. The install was cancelled.',
		'Η ψηφιακή υπογραφή του πακέτου δεν είναι έγκυρη. Η εγκατάσταση ακυρώθηκε.' => 'The digital signature of the package is not valid. The install was cancelled.',
		'Φόρμες επικοινωνίας με block και shortcode, ειδοποίηση με email και προστασία από spam χωρίς υπηρεσίες τρίτων. Κανένα μήνυμα δεν χάνεται όταν αποτύχει το email, και εισαγωγή από το Contact Form 7 με το ίδιο shortcode.' => 'Contact forms with a block and a shortcode, e-mail notifications and spam protection without third-party services. No message is lost when the e-mail fails, and an import from Contact Form 7 that keeps its shortcode.',

		// Menu (Bible §8, Core 1.5.0).
		'Όλα τα εργαλεία'                                       => 'All tools',
		'Μετάβαση σε…'                                          => 'Go to…',
		'Plugin ή σελίδα'                                       => 'Plugin or page',
		'Δεν βρέθηκε τίποτα.'                                   => 'Nothing found.',
		'Προσθήκη στα αγαπημένα του μενού'                      => 'Add to menu favourites',
		'Αφαίρεση από τα αγαπημένα του μενού'                   => 'Remove from menu favourites',
		'Μενού: πλήρες, με όλες τις σελίδες.'                   => 'Menu: full, with every page.',
		'Μενού: σύντομο, με τα αγαπημένα (★) ή τα 5 πιο πρόσφατα.' => 'Menu: short, with your favourites (★) or the 5 most recent.',
		'Σύντομο μενού'                                         => 'Short menu',
		'Πλήρες μενού'                                          => 'Full menu',
		'Αναζήτηση plugin ή σελίδας…'                           => 'Search a plugin or page…',
		'Κανένα plugin δεν ταιριάζει με την αναζήτηση.'          => 'No plugin matches the search.',
		'Σελίδες:'                                              => 'Pages:',
		'Κατάστημα & προϊόντα'                                  => 'Shop & products',
		'Παραγγελίες & πελάτες'                                 => 'Orders & customers',
		'Χρήματα & αναφορές'                                    => 'Money & reports',
		'Εκδόσεις & δημιουργοί'                                 => 'Publishing & creators',
		'Ταχύτητα & SEO'                                        => 'Speed & SEO',
		'Επικοινωνία'                                           => 'Communication',
		'Ασφάλεια & σύστημα'                                    => 'Security & system',
		'Άλλα'                                                  => 'Other',

		// Suite status panel (Core 1.7.0).
		'Κατάσταση σουίτας'                                     => 'Suite status',
		'Σε λειτουργία: %d'                                     => 'Live: %d',
		'Σε δοκιμή: %d'                                         => 'In test: %d',
		'Κλειστά: %d'                                           => 'Off: %d',
		'Ανενεργά: %d'                                          => 'Inactive: %d',
		'Με σφάλμα PHP: %d'                                     => 'With a PHP error: %d',
		'Θέλουν ρύθμιση: %d'                                    => 'Need settings: %d',
		'Λεπτομέρειες ανά plugin'                               => 'Details per plugin',
		'Λειτουργία'                                            => 'Mode',
		'Τελευταίο σφάλμα PHP'                                  => 'Latest PHP error',
		'Τι λείπει'                                             => 'What is missing',
		'Σε λειτουργία'                                         => 'Live',
		'Δοκιμή'                                                => 'Test',
		'Κλειστό'                                               => 'Off',
		'χωρίς διακόπτη'                                        => 'no switch',
		'%d γραμμές στο πρόσφατο log'                           => '%d lines in the recent log',
		'Κανένα module δεν είναι ενεργό.'                       => 'No module is on.',
		'σφάλμα PHP στο %1$s (%2$s)'                           => 'PHP error in %1$s (%2$s)',
		'Τα σφάλματα έρχονται από το τέλος του PHP error log του site (fatal και warnings από τον φάκελο κάθε plugin). Μόνο ανάγνωση: τίποτα δεν αλλάζει και τίποτα δεν φεύγει από το site.' => "Errors come from the end of the site's PHP error log (fatal errors and warnings from each plugin's folder). Read only: nothing changes and nothing leaves the site.",
		'Δεν βρέθηκε PHP error log που μπορεί να διαβαστεί (π.χ. WP_DEBUG_LOG κλειστό), άρα η στήλη των σφαλμάτων μένει κενή. Μόνο ανάγνωση: τίποτα δεν αλλάζει και τίποτα δεν φεύγει από το site.' => 'No readable PHP error log was found (e.g. WP_DEBUG_LOG is off), so the error column stays empty. Read only: nothing changes and nothing leaves the site.',

		// Footer (Bible §7).
		'Made with ❤ by %s'                                     => 'Made with ❤ by %s',
		'More plugins at'                                       => 'More plugins at',
		'♡ Στήριξε το Noxpress'                       => '♡ Support Noxpress',
		'Noxpress Dashboard'                                    => 'Noxpress Dashboard',
	);

	public static function init(): void {
		add_filter( 'gettext_noxpress', array( __CLASS__, 'translate' ), 10, 3 );
		add_filter( 'ngettext_noxpress', array( __CLASS__, 'translate_plural' ), 10, 5 );

		require_once NOXPRESS_CORE_PATH . '/class-noxpress-safe.php';
		if ( ! class_exists( 'Noxpress_Private', false ) ) {
			require_once NOXPRESS_CORE_PATH . '/class-noxpress-private.php';
		}
		require_once NOXPRESS_CORE_PATH . '/class-noxpress-updater.php';
		Noxpress_Updater::init();
		require_once NOXPRESS_CORE_PATH . '/class-noxpress-status.php';
		Noxpress_Status::init();

		if ( is_admin() ) {
			require_once NOXPRESS_CORE_PATH . '/class-noxpress-hub.php';
			Noxpress_Hub::init();
			require_once NOXPRESS_CORE_PATH . '/class-noxpress-menu.php';
			Noxpress_Menu::init();
			// Before every suite plugin (RS 9, SP 20, SF 30, TP 40, SHF 50, PFM 60, EWD 70, BPV 80, SHN 90, CRT 100, PKP 110, HIC 120, VPK 130, GLP 140, ORC 150, PBN 160, SBR 170, PBQ 180, POR 190, WSH 200, CKE 210, NM 220).
			add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 5 );
			add_action( 'network_admin_menu', array( __CLASS__, 'admin_menu' ), 5 );
		}
	}

	/**
	 * Suite plugins the hub and the updater handle, keyed by slug
	 * (folder and main file name). "unlisted" plugins get updates but
	 * show in the hub only where they are installed. "cat" is the hub
	 * category (categories(), Core 1.5.0); "more" lists extra submenu slugs
	 * of the plugin that are not page slugs (e.g. a post type list).
	 */
	public static function catalog(): array {
		return array(
			'revenue-splitter' => array(
				'name' => 'Revenue Splitter',
				'desc' => __( 'Καταμερισμός εσόδων ανά δικαιούχο, ΦΠΑ, ledger και portal δικαιούχων.', 'noxpress' ),
				'page' => 'revenue-splitter-dashboard',
				'cat'  => 'money',
			),
			'store-pulse'      => array(
				'name' => 'Store Pulse',
				'desc' => __( 'Εικόνα του καταστήματος με μια ματιά: παραγγελίες, επιστροφές, στοκ και οφειλές.', 'noxpress' ),
				'page' => 'sp-dashboard',
				'cat'  => 'money',
			),
			'smart-formatter'  => array(
				'name' => 'Smart Formatter',
				'desc' => __( 'Μαζική μορφοποίηση κειμένων προϊόντων με preview, dry run και undo.', 'noxpress' ),
				'page' => 'sf-formatter',
				'cat'  => 'shop',
			),
			'theme-patcher'    => array(
				'name' => 'Theme Patcher',
				'desc' => __( 'Διορθώνει κλασικά θέματα WooCommerce χωρίς child theme και χωρίς αλλαγή στα αρχεία τους.', 'noxpress' ),
				'page' => 'tp-theme-patcher',
				'cat'  => 'shop',
			),
			'shop-filters'     => array(
				'name' => 'Shop Filters',
				'desc' => __( 'Λιτά φίλτρα προϊόντων για κλασικά θέματα, με ομαδοποίηση τιμών χαρακτηριστικών.', 'noxpress' ),
				'page' => 'shf-filters',
				'cat'  => 'shop',
			),
			'product-formats'  => array(
				'name' => 'Product Formats',
				'desc' => __( 'Συνδέει τις μορφές ενός έργου (έντυπο, ebook, ηχητικό βιβλίο, ταινία) με το μπλοκ «Διαθέσιμες μορφές».', 'noxpress' ),
				'page' => 'pfm-formats',
				'cat'  => 'shop',
			),
			'easy-withdrawal'  => array(
				'name' => 'Easy Withdrawal',
				'desc' => __( 'Φόρμα υπαναχώρησης για πελάτες και επισκέπτες, με απόδειξη και λίστα αιτημάτων.', 'noxpress' ),
				'page' => 'ewd-requests',
				'cat'  => 'orders',
			),
			'book-preview'     => array(
				'name' => 'Book Preview',
				'desc' => __( 'Δείγμα βιβλίου στη σελίδα του προϊόντος: ξεχωριστό PDF μόνο με τις σελίδες που διαλέγεις.', 'noxpress' ),
				'page' => 'bpv-samples',
				'cat'  => 'publishing',
			),
			'shipping-notes'   => array(
				'name' => 'Shipping Notes',
				'desc' => __( 'Δωρεάν αποστολή με μπάρα προόδου και χρόνος παράδοσης στη σελίδα προϊόντος.', 'noxpress' ),
				'page' => 'shn-settings',
				'cat'  => 'orders',
			),
			'featured-creators' => array(
				'name' => 'Featured Creators',
				'desc' => __( 'Μία σελίδα για κάθε δημιουργό, με τα έργα του ανά ρόλο, συνδέσμους από τα προϊόντα και ευρετήριο.', 'noxpress' ),
				'page' => 'crt-settings',
				'cat'  => 'publishing',
				'more' => array( 'edit.php?post_type=nox_creator' ),
			),
			'store-pickup'      => array(
				'name' => 'Store Pickup',
				'desc' => __( 'Παραλαβή από το κατάστημα στο ταμείο, με επιλογή καταστήματος, ώρες και χωρίς μεταφορικά.', 'noxpress' ),
				'page' => 'pkp-settings',
				'cat'  => 'orders',
			),
			'hide-catalog'      => array(
				'name' => 'Hide Catalog',
				'desc' => __( 'Απόκρυψη κατηγοριών και των προϊόντων τους από το shop, την αναζήτηση και τα blocks, χωρίς αλλαγή στα προϊόντα.', 'noxpress' ),
				'page' => 'hic-settings',
				'cat'  => 'shop',
			),
			'variation-picker'  => array(
				'name' => 'Variation Picker',
				'desc' => __( 'Swatches για τις παραλλαγές: χρώματα, εικόνες και κουμπιά, οδηγός μεγεθών και swatches στις κάρτες του καταστήματος.', 'noxpress' ),
				'page' => 'vpk-settings',
				'cat'  => 'shop',
			),
			'greeklish-permalinks' => array(
				'name' => 'Greeklish Permalinks',
				'desc' => __( 'Ελληνικά σε λατινικά στα slugs και στα ονόματα αρχείων, με μαζική μετατροπή των υπαρχόντων.', 'noxpress' ),
				'page' => 'glp-settings',
				'cat'  => 'speed',
			),
			'oros-connect'      => array(
				'name' => 'orOS Connect',
				'desc' => __( 'Σύνδεση με το orOS σε modules: φόρμα εγγραφής και κουτάκι στο ταμείο για τη λίστα σου στο orOS Newsletter.', 'noxpress' ),
				'page' => 'orc-settings',
				'cat'  => 'comms',
			),
			'product-bundles'   => array(
				'name' => 'Product Bundles',
				'desc' => __( 'Πακέτα προϊόντων: κάθε προϊόν με το δικό του απόθεμα και ΦΠΑ, έκπτωση πακέτου και σωστές αναφορές πωλήσεων.', 'noxpress' ),
				'page' => 'pbn-bundles',
				'cat'  => 'shop',
			),
			'publishing-quote'  => array(
				'name' => 'Publishing Quote',
				'desc' => __( 'Κοστολόγηση έκδοσης για υποψήφιους συγγραφείς: ποσό ανά υπηρεσία και σύνολο, με τους συντελεστές κρυφούς στον server και αιτήματα «Ενδιαφέρομαι».', 'noxpress' ),
				'page' => 'pbq-settings',
				'cat'  => 'publishing',
			),
			'pre-orders'        => array(
				'name' => 'Pre-Orders',
				'desc' => __( 'Προπαραγγελίες με ημερομηνία κυκλοφορίας: σήμα και κουμπί στο κατάστημα, η ημερομηνία στο καλάθι και στην παραγγελία, αυτόματη κυκλοφορία και emails.', 'noxpress' ),
				'page' => 'por-settings',
				'cat'  => 'orders',
			),
			'wish-shelf'        => array(
				'name' => 'Wish Shelf',
				'desc' => __( 'Λίστα επιθυμιών: καρδιά στα προϊόντα, λίστα για επισκέπτες χωρίς cookies, κοινοποίηση και αναφορά με τα πιο επιθυμητά προϊόντα.', 'noxpress' ),
				'page' => 'wsh-settings',
				'cat'  => 'shop',
			),
			'checkout-extras'   => array(
				'name' => 'Checkout Extras',
				'desc' => __( 'Δώρο με αφιέρωση στο ταμείο, μήνυμα και προϊόντα στη σελίδα ευχαριστίας, και κουπόνι ευχαριστίας για την επόμενη παραγγελία.', 'noxpress' ),
				'page' => 'cke-settings',
				'cat'  => 'orders',
			),
			'data-migrator'     => array(
				'name' => 'Data Migrator',
				'desc' => __( 'Πλήρες αντίγραφο ασφαλείας και επαναφορά του site, εδώ ή σε άλλον server, με αλλαγή domain χωρίς χειροκίνητες διορθώσεις.', 'noxpress' ),
				'page' => 'nm-backups',
				'cat'  => 'system',
			),
			'home-sections'     => array(
				'name' => 'Home Sections',
				'desc' => __( 'Ενότητες προϊόντων με το shortcode [products]: marker classes που εξαιρούν προϊόντα, κατηγορίες ή προπαραγγελίες και φιλτράρουν με λέξη στον τίτλο.', 'noxpress' ),
				'page' => 'hms-settings',
				'cat'  => 'shop',
			),
			'book-feed'         => array(
				'name' => 'Book Feed',
				'desc' => __( 'Τίτλοι άλλων εκδοτικών από τον κατάλογο Bookpoint (ΟΣΔΕΛ) ως προϊόντα: αναζήτηση και εισαγωγή, κανόνες ανά εκδότη και καθημερινός συγχρονισμός τιμής και διαθεσιμότητας.', 'noxpress' ),
				'page' => 'bkf-feed',
				'cat'  => 'publishing',
			),
			'live-operator'     => array(
				'name' => 'Live Operator',
				'desc' => __( 'Το live chat του PurioChat στο κινητό: διακόπτης online / offline, ειδοποιήσεις για κάθε αίτημα και μήνυμα, και απαντήσεις από την εφαρμογή Android.', 'noxpress' ),
				'page' => 'lop-settings',
				'cat'  => 'comms',
			),
			'trade-accounts'    => array(
				'name' => 'Trade Accounts',
				'desc' => __( 'Λογαριασμοί χονδρικής για βιβλιοπωλεία: προκαθορισμένη έκπτωση στους τίτλους που ορίζεις, και API (Trade Feed) σε JSON ή XML για να περνούν τα βιβλία στα δικά τους e-shops.', 'noxpress' ),
				'page' => 'tra-settings',
				'cat'  => 'orders',
			),
			'fast-pages'        => array(
				'name' => 'Fast Pages',
				'desc' => __( 'Page cache για επισκέπτες με έξυπνο καθάρισμα και preload, minify CSS / JS, lazy load και YouTube με κλικ. Αντικαθιστά το WP Rocket· ο Claude το χειρίζεται μέσω Site Bridge.', 'noxpress' ),
				'page' => 'fpg-settings',
				'cat'  => 'speed',
			),
			'broadcast'         => array(
				'name' => 'Broadcast',
				'desc' => __( 'Ανακοινώνει γεγονότα του site σε ένα Viber Channel: νέα προϊόντα, newsletter που στάλθηκε, νέα βίντεο YouTube και αναρτήσεις που ετοιμάζεις, με ουρά, έγκριση και ιστορικό.', 'noxpress' ),
				'page' => 'brc-settings',
				'cat'  => 'comms',
			),
			'magic-login'       => array(
				'name' => 'Magic Login',
				'desc' => __( 'Σύνδεση πελατών χωρίς κωδικό: σύνδεσμος μίας χρήσης με email από τη φόρμα σύνδεσης και το ταμείο, με λήξη, όριο αιτημάτων και σελίδα επιβεβαίωσης.', 'noxpress' ),
				'page' => 'mgl-settings',
				'cat'  => 'system',
			),
			'trade-feed-import' => array(
				'name' => 'Trade Feed Import',
				'desc' => __( 'Για βιβλιοπωλεία: οι τίτλοι ενός εκδότη με Trade Accounts στο δικό σου κατάστημα, με επικόλληση του email του και ένα κουμπί· καθημερινή ενημέρωση τιμής, διαθεσιμότητας και προπαραγγελιών, χωρίς να χάνονται οι δικές σου αλλαγές.', 'noxpress' ),
				'page' => 'tfi-settings',
				'cat'  => 'orders',
			),
			'lean-images'       => array(
				'name' => 'Lean Images',
				'desc' => __( 'Οι εικόνες JPEG και PNG γίνονται WebP (και προαιρετικά AVIF) στον δικό σου server, σε μικρές παρτίδες στο παρασκήνιο. Τα πρωτότυπα δεν αλλάζουν ποτέ, χωρίς λογαριασμό, όριο ή εξωτερική υπηρεσία.', 'noxpress' ),
				'page' => 'lim-settings',
				'cat'  => 'speed',
			),
			'redirects'         => array(
				'name' => 'Redirects',
				'desc' => __( 'Ανακατευθύνσεις 301 / 410 για παλιές διευθύνσεις, μόνο εκεί που το site απαντά 404, και log των 404 σε ιδιωτικό αρχείο χωρίς IP και χωρίς bots, με πρόταση στόχου και εισαγωγή από Rank Math, Redirection, Yoast και CSV.', 'noxpress' ),
				'page' => 'rdr-settings',
				'cat'  => 'speed',
			),
			'search-signals'    => array(
				'name' => 'Search Signals',
				'desc' => __( 'Τίτλοι και περιγραφές από templates, robots, canonical, ένα γράφημα JSON-LD, Open Graph, XML sitemaps και llms.txt χωρίς προσωπικά δεδομένα. Εισαγωγή από το Rank Math με δοκιμαστική εκτέλεση, σύγκριση πριν τη μετάβαση και μετάβαση με ένα κλικ.', 'noxpress' ),
				'page' => 'ssg-settings',
				'cat'  => 'speed',
			),
			'production-ledger' => array(
				'name' => 'Production Ledger',
				'desc' => __( 'Κόστη και καθαρό αποτέλεσμα ανά προϊόν: παραγωγή ανά κατηγορία, μεταφορικά, αναλώσιμα και προμήθειες πληρωμών μοιρασμένα στις παραγγελίες του μήνα, αμοιβές δημιουργών, γενικά έξοδα, νεκρό σημείο, CSV και ροή για το orOS Budget.', 'noxpress' ),
				'page' => 'pl-ledger',
				'cat'  => 'money',
			),
			'product-tabs'      => array(
				'name' => 'Product Tabs',
				'desc' => __( 'Επιπλέον καρτέλες στη σελίδα προϊόντος, ανά προϊόν και κοινές ανά κατηγορία, ετικέτα ή είδος, βίντεο που φορτώνουν μόνο με κλικ, μία σειρά για όλες τις καρτέλες και εισαγωγή από το Custom Product Tabs for WooCommerce.', 'noxpress' ),
				'page' => 'ptb-settings',
				'cat'  => 'shop',
			),
			'product-feed'      => array(
				'name' => 'Product Feed',
				'desc' => __( 'Feeds προϊόντων για Google Merchant Center, Skroutz, BestPrice, τον κατάλογο Meta και CSV: ένα στατικό αρχείο ανά feed με σταθερό URL, ανανέωση στο παρασκήνιο, GTIN / ISBN, εκδότης, προπαραγγελίες, έλεγχος πριν τη δημοσίευση και εισαγωγή από το CTX Feed.', 'noxpress' ),
				'page' => 'pfd-feeds',
				'cat'  => 'shop',
			),
			'invoice-details'   => array(
				'name' => 'Invoice Details',
				'desc' => __( 'Απόδειξη ή τιμολόγιο στο ταμείο (κλασικό και block): επωνυμία, ΑΦΜ, ΔΟΥ και δραστηριότητα, έλεγχος του ελληνικού ΑΦΜ με το ψηφίο ελέγχου και των ΑΦΜ της ΕΕ στο VIES, τα στοιχεία στην παραγγελία και στα emails, και λίστα τιμολογίων με CSV για τον λογιστή.', 'noxpress' ),
				'page' => 'ivd-invoices',
				'cat'  => 'orders',
			),
			'login-guard'       => array(
				'name' => 'Login Guard',
				'desc' => __( 'Όριο αποτυχημένων συνδέσεων ανά IP και ανά λογαριασμό με κλείδωμα και ξεκλείδωμα με email, κλείσιμο των συνδέσεων μέσω XML-RPC, προστασία από απαρίθμηση χρηστών και email σε σύνδεση διαχειριστή από νέα συσκευή.', 'noxpress' ),
				'page' => 'lgd-settings',
				'cat'  => 'system',
			),
			'activity-log'      => array(
				'name' => 'Activity Log',
				'desc' => __( 'Ποιος άλλαξε τι και πότε: προϊόντα, τιμές, παραγγελίες, κουπόνια, σελίδες, χρήστες, plugins και ρυθμίσεις, με την πηγή κάθε αλλαγής (admin, REST, WP-CLI, Site Bridge). Χωρίς μυστικά και χωρίς στοιχεία πελατών, IP με μάσκα, email για τις κρίσιμες αλλαγές.', 'noxpress' ),
				'page' => 'acl-log',
				'cat'  => 'system',
			),
			'mail-relay'        => array(
				'name' => 'Mail Relay',
				'desc' => __( 'Όλα τα email του site μέσω SMTP (με έτοιμη ρύθμιση για Proton Mail) ή μέσω Brevo, Mailgun, SendGrid, Postmark και Amazon SES, με εφεδρική σύνδεση, αρχείο αποστολών, δοκιμαστικό email και πάγωμα της αποστολής σε αντίγραφα του site.', 'noxpress' ),
				'page' => 'mrl-settings',
				'cat'  => 'comms',
			),
			'forms'             => array(
				'name' => 'Forms',
				'desc' => __( 'Φόρμες επικοινωνίας με block και shortcode, ειδοποίηση με email και προστασία από spam χωρίς υπηρεσίες τρίτων. Κανένα μήνυμα δεν χάνεται όταν αποτύχει το email, και εισαγωγή από το Contact Form 7 με το ίδιο shortcode.', 'noxpress' ),
				'page' => 'frm-forms',
				'cat'  => 'comms',
			),
			'live-search'       => array(
				'name' => 'Live Search',
				'desc' => __( 'Αναζήτηση προϊόντων με προτάσεις καθώς γράφει ο επισκέπτης: τίτλος, ISBN, συγγραφείς, χωρίς τόνους, με greeklish και με ανοχή σε μικρά λάθη. Οι φόρμες του θέματος μένουν ίδιες, ένα ακριβές ISBN ανοίγει κατευθείαν το προϊόν, και εισαγωγή από το FiboSearch.', 'noxpress' ),
				'page' => 'lvs-settings',
				'cat'  => 'shop',
			),
			'back-in-stock'     => array(
				'name' => 'Back in Stock',
				'desc' => __( 'Φόρμα «Ειδοποίησέ με όταν ξαναέρθει» σε εξαντλημένα προϊόντα και παραλλαγές: επιβεβαίωση με email για τους επισκέπτες, ένα email όταν το προϊόν ξαναμπεί σε απόθεμα, αποστολή σε παρτίδες στο παρασκήνιο και ζήτηση ανά προϊόν, χωρίς newsletter.', 'noxpress' ),
				'page' => 'bis-requests',
				'cat'  => 'shop',
			),
			'events'            => array(
				'name' => 'Events',
				'desc' => __( 'Εκδηλώσεις (παρουσιάσεις, βραδιές, υπογραφές, συναυλίες, εργαστήρια, online) με ημερομηνία, χώρο, κατάσταση και είσοδο, συνδεδεμένες με προϊόντα και δημιουργούς: λίστα επερχόμενων, αρχείο, «Πρόσθεσε στο ημερολόγιο» και Event schema.', 'noxpress' ),
				'page' => 'evt-settings',
				'cat'  => 'orders',
				'more' => array( 'edit.php?post_type=nox_event' ),
			),
			'gift-cards'        => array(
				'name' => 'Gift Cards',
				'desc' => __( 'Ψηφιακές δωροκάρτες ως προϊόν, με αποστολή σε ημερομηνία με email και εκτυπώσιμο PDF, εξαργύρωση ως πληρωμή στο κλασικό και στο block ταμείο, υπόλοιπο για την επόμενη αγορά και ημερολόγιο κάθε κίνησης.', 'noxpress' ),
				'page' => 'gfc-cards',
				'cat'  => 'orders',
			),
			'ebook-delivery'    => array(
				'name' => 'Ebook Delivery',
				'desc' => __( 'Υδατογράφημα με τα στοιχεία του αγοραστή στα PDF και EPUB που πουλάς, σελίδα «Η βιβλιοθήκη μου» στον λογαριασμό του πελάτη και εργαλείο που βρίσκει από ποια παραγγελία βγήκε ένα αρχείο που διέρρευσε.', 'noxpress' ),
				'page' => 'ebd-settings',
				'cat'  => 'orders',
			),
			'maintenance-mode'  => array(
				'name' => 'Maintenance Mode',
				'desc' => __( 'Σελίδα «Σύντομα κοντά σας» ή «Συντήρηση» για τους επισκέπτες, ενώ εσύ, ο πελάτης με σύνδεσμο προεπισκόπησης και οι IP σου βλέπετε κανονικά το site. 503 με Retry-After ή noindex, ώρα έναρξης και λήξης, καθάρισμα της page cache, και πληρωμές, REST και login που δεν κόβονται ποτέ.', 'noxpress' ),
				'page' => 'mmd-settings',
				'cat'  => 'system',
			),
			'discount-rules'    => array(
				'name' => 'Discount Rules',
				'desc' => __( 'Κανόνες εκπτώσεων με ημερομηνίες: προσφορές σε προϊόντα και κατηγορίες, κλιμακωτή έκπτωση ποσότητας, «3 για 2» και έκπτωση καλαθιού, με ανώτατο όριο ανά παραγγελία, δοκιμή καλαθιού και τη χαμηλότερη τιμή 30 ημερών (Omnibus).', 'noxpress' ),
				'page' => 'dsr-rules',
				'cat'  => 'orders',
			),
			'visitor-language'  => array(
				'name' => 'Visitor Language',
				'desc' => __( 'Μια αγγλική εκδοχή του site στο /en/ για επισκέπτες από το εξωτερικό: WordPress, WooCommerce, καλάθι και checkout στα αγγλικά, και αγγλικά κείμενα μόνο για όσα προϊόντα και σελίδες θέλεις.', 'noxpress' ),
				'page' => 'vlg-settings',
				'cat'  => 'shop',
			),
			'site-alerts'       => array(
				'name' => 'Site Alerts',
				'desc' => __( 'Το ίδιο το site σού στέλνει email όταν κάτι δεν πάει καλά: καμία παραγγελία για μέρες, πτώση επισκεπτών, αποτυχημένες εργασίες, σφάλματα συγχρονισμού, παλιά αντίγραφα ασφαλείας. Ένα email ανά αλλαγή, όχι κάθε ώρα.', 'noxpress' ),
				'page' => 'sal-settings',
				'cat'  => 'system',
			),
			'cookie-choices'    => array(
				'name' => 'Cookie Choices',
				'desc' => __( 'Banner συγκατάθεσης για cookies με τρία ίσα κουμπιά. Κρατά scripts, βίντεο και χάρτες τρίτων μέχρι την επιλογή του επισκέπτη, με Google Consent Mode v2, WP Consent API, αρχείο συγκατάθεσης χωρίς IP και λίστα cookies για τη σελίδα πολιτικής. Δουλεύει με page cache.', 'noxpress' ),
				'page' => 'ckc-settings',
				'cat'  => 'system',
			),
			'site-bridge'       => array(
				'name' => 'Site Bridge',
				'desc' => __( 'Το Claude διαχειρίζεται τα sites σου μέσω MCP, από τους δικούς σου servers, με επίπεδο πρόσβασης ανά site και ιστορικό κάθε κλήσης.', 'noxpress' ),
				'page' => 'sbr-settings',
				'cat'  => 'system',
			),
		);
	}

	/**
	 * Hub categories, in display order (Bible §8, Core 1.5.0). Plugins
	 * known only from the version list, or with an unknown key, go to "other".
	 */
	public static function categories(): array {
		return array(
			'shop'       => __( 'Κατάστημα & προϊόντα', 'noxpress' ),
			'orders'     => __( 'Παραγγελίες & πελάτες', 'noxpress' ),
			'money'      => __( 'Χρήματα & αναφορές', 'noxpress' ),
			'publishing' => __( 'Εκδόσεις & δημιουργοί', 'noxpress' ),
			'speed'      => __( 'Ταχύτητα & SEO', 'noxpress' ),
			'comms'      => __( 'Επικοινωνία', 'noxpress' ),
			'system'     => __( 'Ασφάλεια & σύστημα', 'noxpress' ),
			'other'      => __( 'Άλλα', 'noxpress' ),
		);
	}

	/** A suite slug: lowercase letters, digits and hyphens (folder and main file name). */
	const SLUG_RE = '/^[a-z][a-z0-9-]{1,38}[a-z0-9]$/';

	/** Update URI of every suite plugin header (Bible §10), plus the slug. */
	const UPDATE_URI = 'https://noxpress.tech/updates/';

	/**
	 * The catalog plus suite plugins that only the signed version list
	 * knows (Core 1.4.0): a plugin released after this Core copy can be
	 * installed and updated without waiting for a Core that lists it. Their
	 * name, description and page come from updates.json (display only; the
	 * package itself is verified by sha256 and Ed25519 in the updater).
	 * Reads the cached list only, never fetches.
	 */
	public static function suite(): array {
		$suite  = self::catalog();
		$cached = get_site_transient( Noxpress_Updater::CACHE );
		if ( ! is_array( $cached ) ) {
			return $suite;
		}
		$en = 'en' === self::lang();
		foreach ( $cached as $slug => $entry ) {
			$slug = (string) $slug;
			if ( isset( $suite[ $slug ] ) || ! preg_match( self::SLUG_RE, $slug ) || ! is_array( $entry ) ) {
				continue;
			}
			$info  = isset( $entry['info'] ) && is_array( $entry['info'] ) ? $entry['info'] : array();
			$name  = isset( $info['name'] ) ? (string) $info['name'] : '';
			$desc  = (string) ( $en ? ( $info['desc_en'] ?? '' ) : ( $info['desc_el'] ?? '' ) );
			$desc  = '' !== $desc ? $desc : (string) ( $info['desc_en'] ?? '' );
			$suite[ $slug ] = array(
				'name'   => '' !== $name ? $name : ucwords( str_replace( '-', ' ', $slug ) ),
				'desc'   => $desc,
				'page'   => isset( $info['page'] ) ? (string) $info['page'] : '',
				'cat'    => isset( $info['cat'] ) && is_string( $info['cat'] ) ? sanitize_key( $info['cat'] ) : 'other',
				'remote' => true,
			);
		}
		return $suite;
	}

	/** Main plugin file of a suite slug, relative to the plugins folder. */
	public static function plugin_file( string $slug ): string {
		return $slug . '/' . $slug . '.php';
	}

	/**
	 * Installed suite plugins: slug => header data (get_plugins() format).
	 * Only the canonical folder/file name counts. A plugin known only from
	 * the version list counts only with our Update URI in its header, so a
	 * third-party plugin in a folder of the same name is never replaced.
	 */
	public static function installed(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();
		$out = array();
		foreach ( self::suite() as $slug => $info ) {
			$file = self::plugin_file( $slug );
			if ( ! isset( $all[ $file ] ) ) {
				continue;
			}
			if ( ! empty( $info['remote'] ) && self::UPDATE_URI . $slug !== (string) ( $all[ $file ]['UpdateURI'] ?? '' ) ) {
				continue;
			}
			$out[ $slug ] = $all[ $file ];
		}
		return $out;
	}

	/** Capability for viewing the hub: shop managers with WooCommerce, admins without it. */
	public static function view_cap(): string {
		return current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'activate_plugins';
	}

	public static function admin_menu(): void {
		$cap   = self::view_cap();
		$title = __( 'Noxpress', 'noxpress' );

		// Bubble: newer releases in the other channel (hub, Bible §16).
		$count = current_user_can( 'update_plugins' ) ? Noxpress_Updater::other_count() : 0;
		if ( $count ) {
			$title .= ' <span class="update-plugins count-' . (int) $count . '"><span class="plugin-count">' . (int) $count . '</span></span>';
		}

		add_menu_page(
			__( 'Noxpress', 'noxpress' ),
			$title,
			$cap,
			self::MENU,
			array( 'Noxpress_Hub', 'render' ),
			'dashicons-chart-pie',
			57
		);

		// WordPress repeats the top-level as first submenu: give it a label.
		add_submenu_page(
			self::MENU,
			__( 'Noxpress', 'noxpress' ),
			__( 'Επισκόπηση', 'noxpress' ),
			$cap,
			self::MENU,
			array( 'Noxpress_Hub', 'render' )
		);
	}

	/**
	 * Mode of a suite plugin: 'off' | 'test' | 'live' (Core 1.7.0, Bible §16
	 * «Ενιαίο mode»). Read from the plugin's own settings, which keep their
	 * old fields; an inactive plugin is 'off', an active one without a switch
	 * of its own is 'live'. Filter: noxpress_mode.
	 */
	public static function mode( string $slug ): string {
		return Noxpress_Status::detail( $slug )['mode'];
	}

	/** URL of a file inside the loaded core copy. */
	public static function url( string $file ): string {
		return plugins_url( $file, NOXPRESS_CORE_PATH . '/class-noxpress-core.php' );
	}

	/** 'el' | 'en' for the current user (rs_lang → locale fallback). */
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
			$lang   = ( 0 === strpos( strtolower( (string) $locale ), 'el' ) ) ? 'el' : 'en';
		}
		// Cache only once the user is known (not before set_current_user).
		if ( did_action( 'set_current_user' ) ) {
			self::$lang = $lang;
		}
		return $lang;
	}

	/* =====================================================================
	 * Page caches (Bible §6, §14.34), since Core 1.2.5
	 * =================================================================== */

	/**
	 * Keeps the current response out of every page cache: DONOTCACHEPAGE
	 * (Fast Pages, WP Rocket, LiteSpeed, W3TC, WP Super Cache) and no-store
	 * headers for proxies and CDNs while headers can still be sent.
	 */
	public static function no_page_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/**
	 * Clears the page caches we know: Fast Pages through the suite hook
	 * noxpress_purge_page_cache, the others through their own public
	 * functions. Never throws.
	 *
	 * @param int[] $post_ids Only the pages of these posts; empty = everything.
	 * @return string[] Names of the page caches cleared.
	 */
	public static function purge_page_cache( array $post_ids = array() ): array {
		$ids  = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ), static function ( $id ) { return $id > 0; } ) ) );
		$done = array();
		try {
			if ( $ids ) {
				$urls = array();
				foreach ( $ids as $id ) {
					$link = get_permalink( $id );
					if ( $link ) {
						$urls[] = $link;
					}
				}
				if ( $urls ) {
					do_action( 'noxpress_purge_page_cache', $urls );
				}
			} else {
				do_action( 'noxpress_purge_page_cache', array() );
			}
			if ( class_exists( 'FPG_Purge', false ) ) {
				$done[] = 'Fast Pages';
			}
			// Each cache through its own public functions, when it is there.
			if ( $ids && function_exists( 'rocket_clean_post' ) ) {
				array_map( 'rocket_clean_post', $ids );
				$done[] = 'WP Rocket';
			} elseif ( ! $ids && function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
				$done[] = 'WP Rocket';
			}
			if ( defined( 'LSCWP_V' ) ) {
				if ( $ids ) {
					foreach ( $ids as $id ) {
						do_action( 'litespeed_purge_post', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- LiteSpeed Cache's own action.
					}
				} else {
					do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- LiteSpeed Cache's own action.
				}
				$done[] = 'LiteSpeed Cache';
			}
			if ( $ids && function_exists( 'w3tc_flush_post' ) ) {
				array_map( 'w3tc_flush_post', $ids );
				$done[] = 'W3 Total Cache';
			} elseif ( ! $ids && function_exists( 'w3tc_flush_all' ) ) {
				w3tc_flush_all();
				$done[] = 'W3 Total Cache';
			}
			if ( $ids && function_exists( 'wpsc_delete_post_cache' ) ) {
				array_map( 'wpsc_delete_post_cache', $ids );
				$done[] = 'WP Super Cache';
			} elseif ( ! $ids && function_exists( 'wp_cache_clear_cache' ) ) {
				wp_cache_clear_cache();
				$done[] = 'WP Super Cache';
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		return $done;
	}

	/** ngettext_noxpress filter: both Greek forms are dictionary keys. */
	public static function translate_plural( $translation, $single, $plural, $number, $domain ) {
		$text = 1 === (int) $number ? $single : $plural;
		if ( 'noxpress' === $domain && isset( self::$dict[ $text ] ) && 'en' === self::lang() ) {
			return self::$dict[ $text ];
		}
		return $translation;
	}

	/** gettext_noxpress filter. */
	public static function translate( $translation, $text, $domain ) {
		if ( 'noxpress' === $domain && isset( self::$dict[ $text ] ) && 'en' === self::lang() ) {
			return self::$dict[ $text ];
		}
		return $translation;
	}
}
