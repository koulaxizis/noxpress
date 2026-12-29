=== Revenue Splitter ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, revenue split, royalties, vat, reports
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.34.1
License: MIT
License URI: https://opensource.org/licenses/MIT

Split WooCommerce revenue between beneficiaries, with per-product VAT removal, a non-sales ledger, monthly email reports and a key-based author portal.

== Description ==

Revenue Splitter is built for publishers and shops that owe a share of each sale to authors, partners or other beneficiaries.

* **Per-product VAT removal** – a VAT rate per product (or a global default) is extracted from the line gross ("from inside": gross × rate / (100 + rate)).
* **Calculation with another rate** (1.27.0) – per beneficiary, optional: from a start date, the difference between the share computed with the product's VAT and the share computed with a higher rate (e.g. 24 %) is kept by the shop as its own line «Κράτηση εκδότριας», with a reason the creator sees in statements, the monthly email and the portal. Product VAT, orders and other beneficiaries are untouched. Off by default.
* **Beneficiary splits** – global default split plus an optional per-product override; percentages must sum to 100%. Amounts are reconciled to the cent (largest remainder).
* **Dashboard** – period presets or custom range, multi-product and beneficiary filters, per-product table (full price / discounted / free copies, average discount, coupons, stock), VAT by rate, per-channel table, beneficiary accounting (period and lifetime balance) and a 6/12-month trend chart. Exports to CSV, XLS, HTML and JSON.
* **Refunds** – refunds are netted out per line item; amount-only refunds (without line items) are distributed proportionally across the order's product lines.
* **Ledger** – non-sales income (positive or negative corrections) and payouts per beneficiary, each with a mandatory reason; "settle all" for a date range.
* **Sales channels & free copies** – when a configured free-copy coupon is applied at the classic checkout, the customer must pick a sales channel (or give a reason when no channels are configured). The WooCommerce Checkout block is not supported for this field; a warning is shown to admins.
* **Author portal** – shortcode `[rs_portal]` (alias `[author_portal]`). Beneficiaries sign in with a personal key (stored as sha256), see their own sales, shares, balance and history, download a CSV, toggle the monthly report, create or reset their key by email, or sign in with a one-time link sent to their email (1.29.0).
* **Monthly email report** – opt-in per beneficiary, sent in the first days of each month for the previous month (WP-Cron).
* **Backup & restore** – export/import the full plugin state as JSON.
* **WP-CLI** – `wp rs report`, `wp rs ledger-add`, `wp rs ledger-list`, `wp rs ledger-delete`, `wp rs balance`, `wp rs backup`.
* **Abilities** – on WordPress 6.9+, the reports, balances and monthly emails are also WordPress abilities (`revenue-splitter/report`, `balances`, `monthly-status`, `monthly-preview`, `send-test`, `monthly-send`) for AI and remote tools such as Site Bridge, with the same capability. They never return email addresses, portal keys or ledger notes.
* **REST for orOS** – two read-only routes under the WooCommerce REST API, `GET /wp-json/wc/v3/rs/balances` (per beneficiary: sales share, other income, payments, remaining) and `GET /wp-json/wc/v3/rs/report` (products sold in a period, this year by default, with splits and current stock; `name` keeps one beneficiary's titles). They take the shop's WooCommerce REST keys (a read key is enough) or an Application Password, need `manage_woocommerce`, answer in integer cents and never return email addresses, portal keys or ledger notes. orOS's CRM shows them on a partner's card.
* **Contract expiries (orOS)** – the orOS CRM sends the whole list of creators' contracts to `POST /wp-json/rs/v1/contracts` (a full, idempotent replacement, at most 2000; each row is checked, and a bad row is skipped with a reason; optional `renewals` with the renewal day, the old and the new end day; the beneficiary must be one Revenue Splitter knows). The Author Portal shows each beneficiary only their own contracts: title, format, signing and end date, days left and a colour status (in force, ending soon at 90 days or fewer, ended, terminated), worked out from today's date. A "let's talk / renew" button stores a request that orOS pulls (`GET /wp-json/rs/v1/contract-requests`, then `POST …/<id>`); no email is sent. The routes take a narrow contracts key made in **Noxpress → RS Contracts** (shown once, stored as sha256, revocable), which opens nothing else, so orOS keeps a read-only WooCommerce key. The same page shows when the last list came, what was skipped and the requests, and can restore the previous list. Ability `revenue-splitter/contracts`.
* **Consignments and copies (Author Portal, 1.19.0)** – with Trade Accounts 1.8.0+ (module Consignments) the portal shows «On consignment»: per bookstore and title (only titles where the creator has a share), all time, the copies given, sold, returned and on the shelf (with the settle-by date), the money collected and still owed, and the creator's expected share of what is owed, which is not added to the payable balance (money counts only when collected). Money from bookstores is labelled in «By product» («of which X received from <bookstore>», «0 + part» for payments that cover part of a copy) and shows in the transaction history as «Consignment receipt», for display only. «Where the copies went» per title: sold in the e-shop, sold via bookstores, on consignment, free copies by type, the author's copies and stock. The copies register **Noxpress → RS Copies** records copies that leave without a sale (promotion, review/press, legal deposit, author copies, author purchase, damaged) or come back, adjusts managed stock with undo, and turns an author purchase offset against the balance into a «Deduction»; a creator sees media recipients by name and private persons only as «private person». The monthly statement adds «On consignment at the end of the month». Abilities `copies-list`, `copies-add` (dry run) and `copies-undo`.
* **Creator's titles and page (Author Portal)** – a creator's titles are the products whose own split names them, plus, with Featured Creators, the products whose author attribute belongs to the creator page linked to them in **Noxpress → RS Creators** (only the roles you mark as author roles count; illustrators do not, by default). For each title the portal shows downloads of the digital files (in the period and in total), how many got the file, the last download and a 12-month chart; sample opens (Book Preview 1.2.0+), page views (Koko Analytics), wish lists (Wish Shelf), pre-orders (Pre-Orders), ratings and the latest reviews; a promotion kit (link, cover, short text to copy); and the monthly statements already sent, as PDF. Numbers only, never a buyer's name, email or order, and shop staff are left out. The creator never edits the page: a «change or addition» form (bio text, up to 6 links, a note, one JPG/PNG/WebP photo up to 5 MB) and an «author copies» form send a request to **RS Creators**, which shows the changes side by side and emails the site's admin address. Ability `revenue-splitter/downloads` (read-only).
* **Product splits as abilities (1.26.0)** – `revenue-splitter/split-get` and `revenue-splitter/split-set` (dry run) read and set a product's own split with the checks of the product box; only known beneficiaries unless `allow_new` is true.
* **Out of the split (1.23.0)** – an order, or some of its product lines, can be marked «Εκτός ποσοστών» (out of the split) in the order screen or with the ability `revenue-splitter/order-exclude` (dry run): an author buying out copies, an internal sale, a gift that is shipped, or another reason with a note. Those lines are credited to no beneficiary (reports, balances, statements, portal) and are listed in their own block of the report, so totals still match WooCommerce's sales; the order stays a normal order with product lines and WooCommerce moves the stock. For an author buyout with the author chosen, a paid order records by itself one «Author purchase» movement per line in the copies register, linked to the order and with no second stock change; cancelling, refunding or removing the flag undoes it once. Every change writes an order note and the RS log.
* **Bilingual UI** – Greek and English, chosen per user (or following the WordPress locale).
* **Noxpress hub** – the "Noxpress" menu opens the Noxpress hub: one page for the whole suite with status, installed and available version, and update, install, activate, changelog and auto-update links.
* **Updates** – updates come from noxpress.tech (GitHub releases), not WordPress.org, through WordPress's own update screens. Stable or Beta channel (Stable by default, in the hub); every package is checked with sha256 and an Ed25519 signature before it is installed.

HPOS (custom order tables) compatible.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `revenue-splitter` folder to `/wp-content/plugins/` and activate the plugin.
3. Go to **Noxpress → RS Settings** and set the default VAT rate and the global beneficiaries (`Name|Percent`, one per line).
4. Optionally override the split and VAT rate per product in the "Revenue Splitter — Beneficiaries" box on the product edit screen.
5. To give beneficiaries access, add `[rs_portal]` to a page and add their e-mail addresses in the settings. They then create their own key, or sign in with an e-mailed link, from the portal page; you can also create keys under **Noxpress → RS Portal**.

== Frequently Asked Questions ==

= Does the free-copy channel/reason field work with the Checkout block? =

No. It uses the classic checkout hooks, so it only appears with the `[woocommerce_checkout]` shortcode checkout. Admins see a warning when the checkout page uses the block.

= Do WP-CLI commands need a user? =

Without `--user` the commands run as a trusted shell context. If you pass `--user`, that account needs the `manage_woocommerce` capability.

= What does uninstall remove? =

Only this plugin's own options, transients, cron event, product/order meta and order item meta. The shared `rs_lang` user meta is kept when Store Pulse or Smart Formatter is still installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.34.1 =
* «Αγόρασε αντίτυπα»: a button near the top of the Author Portal names both discounts and jumps to the section.
* The section opens with the terms as a list: the discount on the creator's own titles, the discount on titles by the shop's other authors and partners, that other publishers' titles and gift cards are not included, that shipping is charged as usual by the order and the chosen method, and that the price holds only while signed in and does not combine with coupons. The cart notice also says that shipping is charged as usual.
* Fix: the title tables of «Αγόρασε αντίτυπα» take the portal's own dark table style, so a theme with light tables (e.g. Storefront) no longer hides their text; «Οι αγορές σου» is readable too.

= 1.34.0 =
* New section «Αγόρασε αντίτυπα» in the Author Portal: a signed-in creator buys copies of their own titles at the author's discount (default 50 %) and of the shop's other authors' titles at a smaller one (default 40 %). Off by default; turn it on in «RS Αντίτυπα», box «Αγορά αντιτύπων από το Author Portal».
* The copies go into the normal WooCommerce cart and the order is completed at checkout, with shipping and payment like any order. The author's price holds only while the same creator's portal session is open; without it the lines leave the cart with a notice. No coupon applies to these lines, and the most copies per title in one cart is a setting (default 50).
* Which titles: the creator's own titles as in «Οι τίτλοι σου», and products with their own split that name another beneficiary. Products without their own split (e.g. other publishers' titles), gift cards, bundles, excluded categories and, unless allowed, digital products never appear. Beneficiaries who are not authors (e.g. the publisher) can be marked so they do not make a title «another author's».
* Shares: the creator's own titles are set «Εκτός ποσοστών» with the reason «Αγορά αντιτύπων από τον συγγραφέα» automatically, so they never count in shares and become author purchases in the copies register once paid. Other authors' titles count in their shares at the price paid.
* Fixed book price: these lines are exempt from the Product Formats safety net (Product Formats 1.7.0 or later).
* «Οι αγορές σου» in the portal lists the creator's purchases with the order's status. The order gets a note and the admin's order e-mails a line «Αγορά συγγραφέα από το Author Portal».
* New abilities `revenue-splitter/author-purchase-get` (read) and `revenue-splitter/author-purchase-set` (dry run by default).

= 1.33.0 =
* Sealed import of creator details: new abilities `revenue-splitter/details-import-key` (a one-time X25519 public key, valid for 2 hours) and `revenue-splitter/details-import` (fills only empty fields from a payload sealed with libsodium `crypto_box_seal` to that key). The call, its logs and the Site Bridge history hold only ciphertext; the answer lists field keys set, skipped and in error per beneficiary, never a value.
* Dry run by default; every value is checked as in the portal and an item with a bad value changes nothing for that beneficiary. A real run uses the key up. Entries are marked «import» in the access history.

= 1.32.0 =
* Beneficiaries can rate the Author Portal: 1 to 5 stars overall, three optional sub-ratings (by default «Ταχύτητα», «Χρησιμότητα», «Ευκολία»; the labels can be changed) and an optional comment of up to 1,000 characters. One answer per beneficiary; sending again replaces the earlier answer.
* New variable {αστέρια} in «RS Αποστολή»: five star links in the e-mail, with a personal link per recipient that works for 30 days and can be used again to change the answer. The link opens no portal session and shows no data; it stops working when the beneficiary's e-mail changes.
* A click on a star only opens the form with that star chosen. Nothing is stored before «Αποστολή», so mail scanners and link previews that open every link of an e-mail never count as votes.
* «Βαθμολόγησε το portal» at the end of the portal, for a signed-in beneficiary, with the same form.
* New section «Αξιολογήσεις portal» in «RS Αποστολή»: answers out of beneficiaries, average, distribution, the average of each sub-rating, every answer with name, date and where it came from, CSV export. Answers from test e-mails are marked «Δοκιμή», stay out of every average and can be deleted with one button. Optional e-mail to the site's admin address for every new or changed comment (on by default). Nothing is shown in public.
* New read-only ability `revenue-splitter/feedback-list`. The ratings are part of the personal data export and erasure and of the privacy policy text.

= 1.31.0 =
* New in the Author Portal: «Τα στοιχεία σου». Each beneficiary fills in or changes the details of the creator form (birth date, name, father's name, address, phones, Viber, occupation, ΑΦΜ, ΔΟΥ, bibliographic registries, social networks, newsletter consent) and picks how to be paid: bank transfer (IBAN, checked with mod 97, bank filled in from a Greek IBAN), IRIS (mobile number or ΑΦΜ) or another way. The short bio and photo still go through «Η σελίδα σου».
* Nothing changes at once: every submission is a request that applies only when the publisher presses «Εφαρμογή» in the new screen «RS Στοιχεία» (or orOS marks it applied). A new submission replaces the one still waiting.
* Every submission e-mails the site's admin address with the names of the fields that changed, never their values. A change of the payment details also e-mails the beneficiary («if this was not you, reply»), without the number; in test mode (on until you turn it off) that e-mail goes to the admin address.
* The values are stored encrypted (AES-256-GCM) with the constant RS_DETAILS_KEY in wp-config.php when it is set (32 characters or more), else with the wp-config salts. The portal shows ΑΦΜ, IBAN, phones and birth date masked and leaves them empty in the form (empty = keep). «RS Στοιχεία» shows values only after «Εμφάνιση», lets you correct them, and logs every view and change.
* orOS: GET rs/v1/details-requests, POST rs/v1/details-requests/<id> (oros, applied, declined), GET rs/v1/details (keys=1: only which fields are filled, no values) and POST rs/v1/details (fill empty fields, or overwrite; dry run), with the narrow contracts key and over HTTPS only.
* The Ledger shows the beneficiary's payment method, masked, when you record a «Πληρωμή».
* New ability `revenue-splitter/details-status` (read only): who has details on file and which payment method, never a value. Privacy: the details are in the personal data export and stay on erase as accounting records; values of a closed request go after 30 days, the request after 12 months.

= 1.30.1 =
* Fix: opening a document (title of acquisition, receipt, photo) from the Author Portal or the admin no longer fails with a PHP fatal error on hosts that disable `fpassthru()`. Files and the portal guide are now streamed in chunks with `fread`, and the plugin calls none of `fpassthru`, `readfile` or `passthru`.

= 1.30.0 =
* New screen «RS Αποστολή» (Noxpress → RS Αποστολή): one e-mail to every beneficiary with an address on file, through the site's own mail. Subject and HTML text with {όνομα} (the beneficiary's name) and {portal} (the Author Portal address), one optional PDF from the Media Library (up to 5 MB), an optional reply address, and names you leave out (for example the one you test with). Each e-mail has a single recipient, so nobody sees another address; two beneficiaries with the same address get one e-mail.
* Before sending: a dry run with the recipient list, who has no address, the PDF size, the time it will take and a preview, plus a test e-mail with «[ΔΟΚΙΜΗ]» in the subject to one beneficiary or the admin address. Scheduling freezes the list you saw, for «now» or a set time in the site's time zone.
* Each person gets it exactly once: every recipient is a row in the send's log and is claimed before the e-mail goes, so a second cron run or a double click sends nothing more. An e-mail interrupted half way is marked «Άγνωστο» and is never sent again on its own. Only a refused e-mail is tried again, three times at most. If an address changes after scheduling, that person is skipped.
* A steady pace (1 e-mail a minute by default, up to 20), «Παύση», «Συνέχεια» and «Ακύρωση». A send whose start was missed by more than 12 hours (WP-Cron did not run) pauses instead of going out late. The log keeps name, masked address, state, time and error per person for 90 days.
* Portal guide: choose one PDF as «Οδηγός portal». It has a fixed address that stays the same when you replace the file, a «Οδηγός χρήσης (PDF)» link below the sign-in form and inside the portal, and «Στείλε μου τον οδηγό» on the sign-in page, which e-mails it only to an address on file, with the same limits and the same answer as the other sign-in e-mails.
* New abilities: `revenue-splitter/mailout-preview`, `mailout-status`, `guide-get` (read only) and `mailout-draft`, `mailout-test`, `mailout-schedule`, `mailout-control`, `guide-set`. Addresses are always masked.

= 1.29.0 =
* New on the Author Portal login screen: «Σύνδεση με link στο email». A beneficiary who does not want to use a key enters the e-mail on file and receives a one-time sign-in link (one hour, used once, after a «Σύνδεση» press; the key does not change). The answer is the same whether the address is known or not, the e-mail is sent in the background, and the same per-IP limit and a per-beneficiary limit (3 per hour) apply as for the key e-mail.
* «Ξέχασες το κλειδί;» is now «Δημιουργία ή επαναφορά κλειδιού», since it also gives a first key to a beneficiary who never had one. For someone without a key, the e-mail, the confirm button («Δημιουργία κλειδιού») and the key e-mail are worded as a first key. Nothing changes in how a key is made or checked.
* New ability `revenue-splitter/portal-access` (read only): how many beneficiaries have an e-mail address on file, a portal key and the monthly report, and the names of those without an address, who cannot sign in on their own until one is added. Never an address or a key.

= 1.28.3 =
* «Your documents» is easier to find: a «Your documents (N)» button at the top of the portal jumps to the section, which sits below the sales and the history.
* Each document carries a small tag (Title, Receipt or Document), so titles and receipts are told apart at a glance.
* A payment receipt now sits under the title it pays, also when it is dated in the next year. It goes to the title that shares a code with its label (such as «ΤΚΤ0057»; one receipt can name two titles), or else to the earlier title of the same amount that has no receipt yet. Receipts that match no title stay in their own year.

= 1.28.2 =
* Documents whose file has disappeared from the server (for example removed by a host's virus scanner) are now noticed. «RS Έγγραφα» marks them and counts them at the top, and the documents ability returns `missing: true`. The portal shows «not available right now» instead of a dead link. No e-mail goes out for them, alone or in the summary. A daily check, which also verifies each file's sha256, sends the admin one e-mail that lists the documents gone wrong since the last check (in test mode, to the test address). «Αντικατάσταση» brings a document back.

= 1.28.1 =
* Hardening: portal documents and profile photos are now stored as files that only the plugin can read back. A request for the file from the browser returns nothing on any server, whatever its rules for the folder. Files stored by earlier versions are converted once, on the first page load after the update.

= 1.28.0 =
* New «RS Έγγραφα» screen and «Τα έγγραφά σου» section in the Author Portal: the publisher uploads the documents it issues to each beneficiary (τίτλος κτήσης, payment receipt, other; PDF, JPG or PNG up to 10 MB, with date, optional amount and title) and the beneficiary sees only their own, grouped by year. Files live in a private folder (index.php, .htaccess and web.config deny, unguessable HMAC names) and are served only by PHP to the signed-in owner or to shop managers, never through a media URL.
* E-mail on upload: «a new document is in your portal», without the file, with a one-time login link (72 hours, used once, after a «Σύνδεση» press; the portal key does not change). A document is never e-mailed twice, and the same file for the same beneficiary is refused as a duplicate.
* Past documents: bulk import from a ZIP with manifest.csv (check first, no e-mails), then one summary e-mail per beneficiary, once, from a button.
* Test mode, on until turned off: every e-mail goes only to the test address (default the site's admin address) and the real e-mail stays pending for «Στείλε τα εκκρεμή». Every attempt is logged with the address masked.
* New abilities `revenue-splitter/document-add` (url to a short-lived HTTPS link, or content_base64 up to 2 MB; dry run) and `revenue-splitter/documents` (read only).
* Fix: the «Ξέχασες το κλειδί;» e-mail linked to the home page instead of the portal page, because it is sent in the background. Links made outside the portal now find the portal page (or the page chosen in «RS Έγγραφα»).
* Privacy: the documents are listed in the personal data export and kept by the eraser as tax records. Uninstall removes them and their folder.

= 1.27.2 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.27.1 =
* New abilities `revenue-splitter/rate-overrides` (read the «Υπολογισμός με άλλο συντελεστή %» settings) and `revenue-splitter/rate-override-set` (set or remove one beneficiary's setting with the same checks as the Settings form, with a dry run), so the setting can be managed remotely, e.g. through Site Bridge.

= 1.27.0 =
* New per-beneficiary setting «Υπολογισμός με άλλο συντελεστή %» in Settings (rate, start date, reason; empty = off). For sales from the start date, when the rate is higher than the product's VAT, the difference between the share computed with the product's VAT and with that rate is kept as «Κράτηση εκδότριας (συντελεστής X%)»: shown as its own line in monthly statements and their PDF, the monthly email, the Author Portal (balance and CSV) and «Γρήγορες ερωτήσεις», and counted in the deductions of the admin balances, wp rs balance, the balances ability and REST route. Payable = share − withholding. Product VAT, orders, splits and other beneficiaries are unchanged; statements already sent are never rewritten.
* Reports: each split and each beneficiary row carry a `withholding` field (0 without the setting).

= 1.26.8 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.26.7 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.26.6 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.26.5 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.26.4 =
* Security: hardening from the full security review before the stable release. The monthly statement PDF that goes with the e-mail is written to a new private temporary folder with a random name, readable only by the site, and removed with its folder even when sending fails. The Author Portal's login, «Ξέχασες το κλειδί;» and monthly report forms now refuse a request that the browser marks as sent from another site.
* Fix: the totals per beneficiary in the report (and the balances, statements and e-mails built on it) add up the same cents as the product rows, so the two tables no longer differ by a cent.

= 1.26.3 =
* Fix: beneficiary percentages and VAT rates are read with either decimal mark, as the Ledger amounts are since 1.26.2. They went through `wc_format_decimal()`, which drops the decimal mark the store does not use: on a store whose decimal mark is the dot, a product VAT of «6,5» was saved as 65 % and a share of «33,33» as 3333 (refused). Now «6,5» and «6.5» are both 6.5 %, and «33,33» and «33.33» are both 33.33 %, in the product box (shares and VAT), the default VAT and beneficiaries in Settings («Όνομα|33,33») and the state import. A percentage takes one mark at most, always the decimal one (it never needs thousands); «%» and spaces are ignored. A VAT rate stored with a comma is now read too, instead of falling back to the default.

= 1.26.2 =
* Fix: a Ledger amount typed with the decimal mark the store does not use was read wrongly. With WooCommerce's default separators «100,50» was saved as 10050, and with Greek separators «1.500» was saved as 1.50. The Ledger now reads both marks itself, whatever the store's settings: «100.50» and «100,50» are 100.50, «1.234,50» and «1,234.50» are 1234.50, «1.234.567» is 1234567. A single mark followed by exactly three digits («1.234», «1,500») could be thousands or decimals, so it is refused with a message that says how to write it, instead of being guessed. The same reading applies to the Ledger form, WP-CLI (`wp rs ledger-add`) and the `revenue-splitter/ledger-add` ability; numbers given as numbers (JSON) are taken as they are.
* Change: after an entry is added, the message shows the amount as it was saved (e.g. «Η εγγραφή καταχωρήθηκε: 1.234,50.»), and the amount field opens the decimal keyboard on phones.

= 1.26.1 =
* Privacy: the Author Portal no longer shows coupon codes. Its products table and CSV show «Με κουπόνι», the number of copies sold with a coupon (paid and free), so a beneficiary sees that a coupon was used but never the shop's codes. The admin dashboard and exports keep the codes.

= 1.26.0 =
* New: abilities `revenue-splitter/split-get` (read) and `revenue-splitter/split-set` (dry run) for AI and remote tools such as Site Bridge: read a product's split and where it comes from (its own, the default or none), and set or remove (`split: []`) a product's own split without opening the product screen. Same checks as the product's «Revenue Splitter» box (percents above 0, sum 100, no «|»), plus: no name twice, and only beneficiaries RS already knows unless `allow_new` is true, so a typo never makes a new beneficiary. Needs `manage_woocommerce` and the right to edit that product; variations are refused (they follow their product).
* Change: the product box and the ability store the split through one function (`RS_Beneficiaries::set_override`), so both slash the JSON and clear the cached reports the same way.

= 1.25.0 =
* New: read-only REST route `GET /wp-json/wc/v3/rs/copies` for orOS (and any client with the shop's WooCommerce Read key): the copies register («RS Αντίτυπα») without undone movements, newest first, at most 1000 rows, filtered by `date_start`, `date_end`, `name` (beneficiary) and `product_id`. Each row: id, date, product_id, title, qty, direction (−1 out, +1 back), kind (promo, review, legal, author_free, author_buy, damaged, return), beneficiary, recipient, recipient_kind, unit_price_c (cents), payment and the movement's note. A private recipient is always sent as «ιδιώτης»; media and public bodies by name. Same check as `/rs/balances` (manage_woocommerce), no caching, nothing written.

= 1.24.0 =
* New: «Γρήγορες ερωτήσεις» (quick questions) in the Author Portal, right under «Με μια ματιά»: 17 ready questions in four groups (money, sales, copies and stock, your book) with a one-line answer from the signed-in creator's own data: what am I owed and how it adds up, what I get from each title and this month, income outside the titles, the last payment, deductions, copies sold, through bookstores (consignment and wholesale apart), at book fairs, with a coupon, in a bundle, stock left, legal deposit to the National Library, my own copies, free copies for promotion or the press, the stage of the book in production and when the contract ends. Every number comes from the same functions as the dashboard's tables; worked out on the site, no AI, nothing sent anywhere, no new endpoint.
* New: a search box («Τι θέλεις να μάθεις;») that filters the questions in the browser, Greek without accents and Greeklish, and a title picker; without JavaScript the answers still open.
* New: RS Settings → «Γρήγορες ερωτήσεις»: hide questions, and pick which sales channels count as book fairs (by default the channels named «Έκθεση…» or «fair»). A question without a source (no Trade Accounts, no fair channel, no contracts, nothing in production) is not shown.
* New: box «Revenue Splitter: κανάλι πώλησης» in the order screen (when a channel list is set), for orders entered by hand, e.g. at a fair. Only channels of the list; a value set by another plugin (e.g. «Χονδρική») is kept while unchanged; an order note records each change.
* New: the report gives per product the key `qa`: copies with a coupon discount, free with a coupon, in a bundle (by bundle name, from the Product Bundles line meta), wholesale (Trade Accounts orders that are not consignment) and per sales channel.
* Change: cached reports are keyed by the plugin version, so an update never serves a report without the new fields.

= 1.23.0 =
* New: «Εκτός ποσοστών» (out of the split) for a whole order or some of its lines, with a reason (author buyout, internal sale, gift shipped, other), a note and, for an author buyout, the author. Set in a new box of the order screen or with the ability `revenue-splitter/order-exclude` (dry run, idempotent). Flagged lines are credited to no beneficiary and are listed in a new «Εκτός ποσοστών» block of the report (and `excluded` / `excluded_totals` in the report ability), so totals still reconcile with WooCommerce.
* New: an author buyout order, once paid, records one «Αγορά από τον συγγραφέα» movement per flagged line in the copies register, linked to the order (payment separate, no second stock change). Cancel, refund (also partial) or un-flag undoes it once; the movement can only be undone through its order. The portal's copies list shows the order number.
* Each change writes an order note and a line of the RS log (latest 500) and fires `rs_order_exclusion_changed`. Uninstall also removes the new order and line meta and the log.

= 1.22.3 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.22.2 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.22.1 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.22.0 =
* Privacy (Bible §12 «Προσωπικά δεδομένα»): Tools → Export / Erase Personal Data now find a beneficiary by the e-mail in the Revenue Splitter map. The export holds the name, e-mail, creator page, whether a portal key exists (never the key), contracts, ledger entries, monthly statements, profile requests and renewal requests. The eraser deletes closed profile requests (with their photos) and closed renewal requests; contracts, ledger, statements and the e-mail stay as contract and accounting records (GDPR art. 17(3)(b), (e)), and the message says so. An address that is not in the map is never touched.
* Suggested privacy policy text (Settings → Privacy): what is kept for beneficiaries, how long, and that the plugin keeps no customer data of its own.

= 1.21.0 =
* New: the production flow in the Author Portal can use the publisher's own steps. In the orOS Kanban the publisher marks which columns of a board are steps for the creator, with a name and an explanation (Greek, optional English); orOS sends them with the works (POST rs/v1/production with v 2: flows with their steps in the order of the columns, and each work's flow, step and shop products). The portal shows the steps in order with the current one marked, each step's explanation on hover, keyboard focus or tap (in the portal's language; English falls back to Greek), the date each step was reached, and a link to the work's published shop products. A step or flow that is not in the list skips the work with a reason (bad_flow, bad_step).
* The v1 format (seven fixed phases) still works; the last push is the list. Noxpress → RS Production lists the steps orOS sent.
* Author Portal, at a glance before everything else: the creator's works still in production, as a horizontal bar with stops (a vertical list on phones), then a small table with copies sold (all time, not free copies), the current stock of their titles and the balance to receive. The analyses follow as before. A work at its last step (released) is no longer shown in production.

= 1.20.1 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.20.0 =
* Author Portal «Πορεία αντιτύπων»: separate columns for copies to the author, to bodies (legal deposit) and for promotion / press, a per-title «total outside the percentages» and a totals row; the note says these copies never count in the percentages and leave the stock.
* Copies register: new recipient kind «Φορέας» (e.g. the National Library), shown to the creator by name like media; ability copies-add accepts recipient_kind body.

= 1.19.3 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.19.2 =
* «Ξέχασες το κλειδί;» in the Author Portal now emails a one-time link (valid one hour); the key changes, and open sessions end, only after the beneficiary confirms on that link.
* Security hardening (internal audit 2026-11, NXS-30).

= 1.19.1 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.19.0 =
* New: «On consignment» in the Author Portal (with Trade Accounts 1.8.0+): per bookstore and title, all time, copies given, sold, returned and on the shelf (with the settle-by date), money collected and owed, and the expected share of what is owed. The expected share is not part of the payable balance: money counts only when collected.
* New: money from bookstores is labelled. «By product» shows «of which X received from <bookstore>» under the title, and «N + part» when a payment covered only part of a copy (with an explanation); the transaction history shows each receipt as «Consignment receipt» with the bookstore and the creator's share, for display only (it is already in the sales shares). The monthly statement PDF shows the same labels and a new block «On consignment at the end of the month». No amount, share or balance changes.
* New: the copies register, Noxpress → RS Copies («Κινήσεις αντιτύπων»), for copies that leave the warehouse without an e-shop sale or a consignment: promotion / gift, review / press, legal deposit, author copies per contract, author purchase, damaged / destroyed, and return to the warehouse. No orders are made. Managed stock changes with each movement and «Undo» puts it back. An author purchase has a unit price and, per entry, a payment mode: offset against the balance (a Ledger «Deduction», removed again on undo) or paid separately (no balance change). A warning shows when the author has an e-shop order of the same title in the last 30 days. Marking an author copies request done opens the form prefilled. The register starts empty.
* New: «Where the copies went» per title in the Author Portal: sold in the e-shop, sold via bookstores, on consignment, free copies by type, the author's copies and stock, with the list of movements. Recipients: media and press by name, private persons only as «private person».
* New abilities `copies-list` (read), `copies-add` (with dry run) and `copies-undo`.
* Changed: the «Stock» column of the Author Portal and of the exports shows «—» instead of «∞» for products that do not manage stock (the admin table keeps «∞»).

= 1.18.4 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.18.3 =
* Security hardening (NXS-29): CSV exports are written with an empty escape character, so a cell that ends in a backslash can no longer move data into the next column when the file is opened in a spreadsheet. Update recommended.

= 1.18.2 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.18.1 =
* Security hardening (NXS-06, NXS-11, NXS-15). Update recommended. Portal sessions end when the person's key changes and last at most 30 days; everyone signs in to the portal once more after this update. The «Ξέχασες το κλειδί;» e-mail is sent in the background.

= 1.18.0 =
* New: «Your work in production» in the Author Portal. orOS sends the phase of each creator's current work (POST rs/v1/production with the contracts key, the whole list each time) and the creator sees seven phases (review and agreement, editing, illustration and cover, typesetting, proofs, production, release), the date each phase was reached, the expected release, a note written for them and a short text on what happens in that phase. A «new» badge shows for 14 days after a change; a released work stays 30 days. Only the phase and that note reach the site, never the board's internal columns or comments.
* New: Noxpress → RS Production: the list orOS sent and the seven phase texts, with defaults you can change.
* New: orOS route for creator requests (page changes and author copies): GET rs/v1/profile-requests?state=new|oros|closed|all, POST rs/v1/profile-requests/<id> with {state: oros} or {state: done|declined, reply} (the creator sees the reply), GET …/<id>/photo. Same narrow contracts key; the photo's file name never leaves the site.
* New: setting in RS Creators to stop the admin email for new requests when orOS picks them up.
* Fix: the stored contracts list is read also when a remote tool stored it as an array; the mapping, requests, contracts and production lists are read also when a remote tool encoded the JSON twice (found on glarolykoi).

= 1.17.1 =
* Fix: an order line from Trade Accounts «Amount received» (item meta `_tra_part`) counts its money also when it pays only part of a copy (quantity 0), so every euro a bookstore pays reaches the creators. Such a line adds no copies.

= 1.17.0 =
* New: a third Ledger entry type, «Deduction» («Κράτηση»): money kept from what a beneficiary is owed, for example their share in a production they co-fund. Always a positive amount, subtracted from the balance, with a required reason and, optionally, the product it is for. A deduction has no sales channel.
* New: a deduction larger than the payable balance is allowed. The form asks first, and after saving a notice shows the balance below zero, which the next sales cover. A statement whose closing balance is below zero waits for review, as before.
* New: deductions everywhere the balance shows: a «Deductions» column on the dashboard's beneficiary accounting, «Deduction» rows (with the product's title) in the Author Portal history, a «Deductions» line in the portal CSV, a «Deductions» list in the monthly report email, and a «Deductions» line and section in the monthly statements (email and PDF). «Pay all (period)» subtracts them too.
* New: wp rs ledger-add --type=expense [--product=<id>], wp rs ledger-list --type=expense, a «Deductions» line in wp rs balance; ability revenue-splitter/ledger-add accepts type expense and product_id; balances, statements-list and the orOS route wc/v3/rs/balances return deductions.
* Developer: the balance formula lives in one place, RS_Ledger::net() (other income − deductions − payments). RS_Ledger::sum( ..., 'income' ) still returns income minus deductions, so older add-ons (e.g. Store Pulse before 1.8.5) keep showing the right balance; pass true as the fifth argument for the other income alone.
* Note: going back to an older version drops deduction entries from the Ledger on its next change. Export the state first if you ever downgrade.

= 1.16.1 =
* Fix: the portal tables (per product, VAT by rate, transaction history) scroll sideways inside their box on narrow themes instead of overflowing the page; the monthly chart does the same.
* Fix: the beneficiary ↔ creator page mapping is read also when a remote tool (such as Site Bridge) stored it as an array instead of JSON text.

= 1.16.0 =
* New: «Your titles» in the Author Portal. For each of the creator's titles: downloads of the digital files in the period and in total, how many orders got the file (free or paid), the last download and the last 12 months as a chart. Downloads by shop staff do not count; variations count under their product.
* New: interest and reviews per title, from the suite and from Koko Analytics when they are active: page views, sample opens (Book Preview 1.2.0+), wish lists (Wish Shelf), pre-orders and release day (Pre-Orders), the rating and the latest reviews (first name and initial only).
* New: «Your page» in the portal: a link to the creator's page and a request for a change or addition (bio text, up to 6 links, a note, one JPG/PNG/WebP photo up to 5 MB, re-encoded, stored outside public reach). The creator never edits the page; the request goes to the shop.
* New: promotion kit per title (link, cover and a short text to copy), a request for author copies (title, quantity, note) and «Your statements» (the monthly statements already sent, as PDF, each creator only their own).
* New: Noxpress → RS Creators: open requests with the bio changes side by side, the links and the photo, Done or Decline with an optional reply the creator sees in the portal; the beneficiary ↔ creator page mapping (with suggestions by name); which roles count as author. A new request emails the site's admin address.
* New: ability revenue-splitter/downloads (read-only, numbers only).
* Safety: requests are rate-limited (3 per beneficiary per day, 10 per IP per hour, at most 3 open author-copies requests); photos are served to shop managers only and deleted 30 days after the request closes; closed requests are kept for 12 months.

= 1.15.0 =
* New: monthly creator statements (Noxpress → RS Statements). For every beneficiary with a balance or any movement in the month: the opening balance, the share per title (copies, %, amount), the Ledger's other income and payments, and the closing balance. It goes out as a short email with the statement as a PDF attached. No opt-in is needed; beneficiaries can be left out in the settings.
* New: two sending modes. «Review» (default): every statement waits until you press Send (one by one, or the selected ones). «Automatic»: the daily check makes and sends the previous month's statements on the 1st, except statements with a warning, beneficiaries without an email and December statements, which always wait. A statement made by hand is never sent by itself, and turning the feature on never sends an older month.
* New: checks that hold a statement: the VAT RS removes does not fit the product (no tax in WooCommerce, ISBN → 6%, other GTIN → 24%), more copies of one title in a month than a set limit (default 50), a negative balance, no email.
* New: yearly settlement. December's statement is «Year-end settlement» and can be marked «Paid», which adds a Ledger payment of its closing balance (same checks as the Ledger form).
* New: a small built-in PDF writer (no external service or library) with DejaVu Sans (Latin and Greek; licence in assets/fonts). Each PDF embeds only the glyphs it uses.
* New: abilities revenue-splitter/statements-list and revenue-splitter/statement-preview (read-only).
* Fix: the monthly report's «Balance payable» (and the monthly-preview ability's remaining) is now the balance at the end of the month, not on the day the report is sent.

= 1.14.3 =
* Changed: the «Sales» column in the dashboard widget and in the dashboard's beneficiary accounts is now «Share (excl. VAT)», because it shows each beneficiary's share of net sales, not the sales. No amount changes.

= 1.14.2 =
* New: optional "renewals" on each contract, [ { on, prev_to, to } ] (the day of the renewal, the end day before it and the new end day; all YYYY-MM-DD, at most 50, a bad entry skips the row with bad_renewed). Stored and returned by GET only when sent. The Author Portal and RS Contracts show each renewal as «Renewed on … (was ending …, now ends …)»; without it they show "renewed" as before. "renewed" is unchanged, and unknown keys are still ignored.

= 1.14.1 =
* Changed: the contracts routes moved from wc/v3/rs/… to rs/v1/… (contracts, contract-requests) and take their own narrow key instead of a WooCommerce Read/Write key. RS Contracts makes the key (shown once, stored as sha256), shows when it was last used, and can replace or revoke it. orOS sends it as "Authorization: Bearer rsc_…" (or X-RS-Key); after 10 failed keys from one IP in 15 minutes, wrong keys get 429 (the right key always works). The key opens these four routes only. Nothing used the 1.14.0 routes yet.

= 1.14.0 =
* New: creators' contract expiries in the Author Portal. orOS sends the list of contracts (POST wc/v3/rs/contracts, full replacement, strict per-row checks, answer with saved and skipped rows); each beneficiary sees only their own under «Your contracts», with signing and end date (dd/mm/yyyy), days left and a coloured status, recomputed from today's date. Open-ended contracts show as «Open-ended».
* New: «I'd like to discuss it / renew» request per contract, with an optional note, rate-limited (one open request per contract, 3 per beneficiary per day, 10 per IP per hour). orOS pulls the requests (GET wc/v3/rs/contract-requests) and marks them (POST wc/v3/rs/contract-requests/<id>). No email is sent.
* New: Noxpress → RS Contracts (read-only): last list received, skipped rows with reasons, beneficiaries without a portal key, open requests (with Close), all contracts, and one-click restore of the previous list.
* New: ability revenue-splitter/contracts (read-only), and GET wc/v3/rs/contracts.

= 1.13.0 =
* New: abilities revenue-splitter/ledger-add and revenue-splitter/ledger-delete. A remote tool (e.g. Site Bridge) can add other income or payments to the Ledger, several at once, with the same validation as the Ledger form, all-or-nothing, a dry run and protection against adding the same entry twice; and delete entries by id to undo an add.

= 1.12.3 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.12.2 =
* Noxpress Core 1.2.5: the client portal keeps itself out of page caches through the shared Core helper (DONOTCACHEPAGE and no-store headers), the same as before.

= 1.12.1 =
* Fix: the Author Portal is never stored by a page cache (Fast Pages, WP Rocket, host caches). Its page, and every front page of a visitor with a portal session, now sends DONOTCACHEPAGE and no-cache headers; before, one beneficiary's dashboard could be cached and shown to every visitor.
* Fix: CSV exports pass every fputcsv() argument, so PHP 8.4 prints no deprecation notice into the file.
* Tested up to WordPress 7.1 and WooCommerce 11.2.

= 1.12.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.11.0 =
* New: read-only REST routes for orOS, `GET /wp-json/wc/v3/rs/balances?name=` and `GET /wp-json/wc/v3/rs/report?date_start=&date_end=&name=`, with the same figures as the `balances` and `report` abilities, amounts in integer cents and each product's current stock. Authenticated by the shop's WooCommerce REST keys (read is enough) or an Application Password, with `manage_woocommerce`. Nothing is written or stored.

= 1.10.0 =
* New: WordPress abilities (6.9+) in the "noxpress" category: `revenue-splitter/report` (the sales report of a period), `revenue-splitter/balances` (lifetime sales, income, payments and what is owed per beneficiary), `revenue-splitter/monthly-status` (who gets the monthly report and whether last month's was sent), `revenue-splitter/monthly-preview` (one beneficiary's monthly report as figures), `revenue-splitter/send-test` (the test email, to the site's admin address) and `revenue-splitter/monthly-send` (last month's reports now; marked destructive, and a month already sent needs `resend`). They need `manage_woocommerce`, are not in the REST API, and never return email addresses, portal keys or ledger notes.
* Changed: the monthly email's figures and its sending are shared functions (`RS_Emails::monthly_data()`, `RS_Emails::send_monthly()`); the daily check and the email itself are unchanged.

= 1.9.3 =
* Fixed: saving a product's beneficiaries stored Greek names as "u0393u039b..." in `_rs_split`, because the JSON escapes lost their backslashes. Names are now stored as real UTF-8, and saving a product once repairs an older damaged value.
* Fixed: restoring a JSON backup no longer strips the backslashes from product overrides and free-copy reasons, so beneficiary names with Greek letters or quotes come back intact.

= 1.9.2 =
* Fixed: the tables in the beneficiary portal are readable on light themes such as Storefront. The theme's table colours turned the cells white with light text.
* Fixed: the live split total under the product's beneficiaries is readable on the white product box.
* Fixed: the internal regular-price stamp (_rs_reg_unit) no longer shows under each item on the order screen.

= 1.9.1 =
* Fixed: report periods now start and end at the exact local time. WooCommerce compared the old period bounds by day only, so an order placed late in the evening of the last day of a period (for example 23:50 on 31 December in Athens) could be counted in the next period.

= 1.9.0 =
* New: the Noxpress hub tells you when the other update channel has a newer version (in practice, a newer beta while the site follows Stable), with a counter on the Noxpress menu.
* New: "Install beta" for a single plugin, without moving the whole suite to Beta, or "Switch everything to Beta". Every package is still checked with sha256 and its signature.
* New: "Hide for this version" per user; the notice comes back with a newer version.
* Changed: Noxpress Core 1.1.0.

= 1.8.2 =
* New: Shop Filters joins the Noxpress suite: the hub lists it and can install it (Noxpress Core 1.0.2).
* Fix: uninstalling Revenue Splitter keeps the shared Noxpress data (update channel, hub notices) and the language choice (rs_lang) while Shop Filters is still installed.

= 1.8.1 =
* Fix: the hub's "Changelog" link and "Install" button no longer end in "Plugin not found" when another plugin on the site overrides plugin details. The suite's own details are now applied last (Noxpress Core 1.0.1).
* Changed: the Noxpress hub page uses the full width of the screen (Noxpress Core 1.0.1).

= 1.8.0 =
* New: Noxpress hub. The "Noxpress" menu now opens one page for the whole suite: status, installed and available version, with update, install, activate, changelog and auto-update links (each shown only to users who may use it).
* New: updates without WordPress.org. WordPress shows Noxpress updates like any other, from noxpress.tech. Stable or Beta channel (Stable by default); every package is checked with sha256 and an Ed25519 signature before it is installed.
* New: `Update URI` header, so WordPress.org can never offer a different plugin with the same slug as an update.
* Removed: the old Noxpress overview page of Revenue Splitter (replaced by the hub).
* Changed: the shared "Noxpress" menu is created by Noxpress Core (bundled in every suite plugin, the newest copy loads), no longer by this plugin. It also works without WooCommerce, so updates keep arriving.
* Note: sites on an earlier version need this version installed by hand once; later versions arrive as updates.

= 1.7.0 =
* Fixed: WP-CLI was broken by stray JavaScript appended to the CLI class file; `wp rs report --ben` no longer calls a private method; CLI runs without `--user` are allowed, with `--user` the capability is enforced.
* Fixed: whitespace before `<?php` in the admin UI file (headers already sent).
* Fixed: state import now restores product overrides before the ledger, so ledger entries for override-only beneficiaries are accepted.
* Fixed: contradictory notices on product save (invalid email vs. split not saved).
* Fixed: amount-only refunds were ignored in reports; they are now netted out proportionally.
* Fixed: portal session cookie is handled on `init` instead of inside the shortcode output; currency symbols are decoded in the portal CSV and emails.
* Fixed: free-copy coupon codes with spaces or non-ASCII characters were mangled; they are now normalized and compared the same way WooCommerce does.
* Security: portal login rate limit is keyed on the (hashed) IP only; key resets have their own per-IP limit and a per-beneficiary limit (3 per hour) that a successful reset does not clear.
* Fixed: uninstall no longer deletes other plugin folders; it removes all own options (including email settings), escapes LIKE patterns, clears the cron event and keeps the shared `rs_lang` meta when Store Pulse or Smart Formatter is installed.
* Fixed: the monthly report cron is unscheduled on deactivation.
* Fixed: ledger changes now fire `rs_invalidate_cache`.
* Fixed: reports, portal and Store Pulse no longer show stale figures for up to 5 minutes after an order status change or refund (cache is invalidated on those events).
* Fixed: trend chart bars had zero width; discount-estimate flag is shown on the dashboard.
* Added: shared "Noxpress" menu (priority 9, position 57) with an overview listing the active Noxpress plugins; assets load by page slug.
* Cleanup: complete and exact English dictionary, removed a dead admin menu block, stray foreign-script words and inline styles; consistent version strings.

= 1.6.3 =
* Previous release.
