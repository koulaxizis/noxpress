=== Invoice Details ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, invoice, vat number, vies, greece
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.13
License: MIT
License URI: https://opensource.org/licenses/MIT

Receipt or invoice at checkout (classic and block): company name, VAT number, tax office and activity, a check of the number, and the details on the order, in the emails and in an invoice list with CSV.

== Description ==

Customers choose a **receipt or an invoice** at checkout. For an invoice they give the company name, the VAT number and, for a Greek billing address, the tax office (ΔΟΥ) and the business activity. The details are checked, stored on the order and handed to your invoicing provider. The plugin does not issue documents and does not talk to myDATA: that stays with your invoicing provider.

**At checkout**

* Classic checkout: «Receipt / Invoice» radios after the billing form; the invoice fields show only for an invoice, the Greek ones only for a Greek billing address.
* Checkout block (WooCommerce 9.9+): a «I need an invoice» checkbox and the same fields as additional checkout fields, shown and required only when ticked.
* The company name is WooCommerce's own Company field (every invoicing provider reads it). When the store hides that field, the plugin shows its own, for invoices only.
* Tax office and activity: required, optional or hidden. Head-office address: optional.
* Returning customers find their details filled in; they can change them in My account.
* Another plugin can ask for an invoice (filter `ivd_require_invoice`), e.g. for trade orders.

**Details from AADE (optional)**

* With your special Taxisnet credentials for the «Basic Registry Details» service in wp-config.php (`IVD_AADE_USER`, `IVD_AADE_PASS`), a Greek VAT number fills in the company name, tax office, activity and head office at checkout (classic and block) and with «Fill in from AADE» on the order. Only empty fields are filled; the customer can change everything.
* The credentials are never stored in the database or shown in a screen. AADE receives the VAT number only. Only numbers with a correct check digit, one lookup per number for 7 days, at most 10 lookups per visitor in 10 minutes and 300 per hour for the site. An outage changes nothing: the customer types the details.

**Checking the number**

* Greek ΑΦΜ: the check digit is tested locally, without any network. VIES is not used as a gate for Greek numbers, because it only knows businesses registered for intra-EU trade.
* VAT numbers of other EU countries: checked in the European Commission's VIES service when the order is placed (public service, no key). When VIES does not answer, the order always goes through with a note and can be checked later with one click. A number VIES does not know is accepted with a note, or refused, as you choose.

**On the order**

* Rows in the order totals: thank-you page, My account and every order email.
* A «Invoice details» box on the admin order screen: edit the details, see the last check (with the VIES name, address and request number), «Check in VIES».
* An «I» column and an «Invoices only» filter in the orders list (HPOS and legacy).
* «Invoices» page: the invoice orders of a period with net, VAT and total after refunds, and a CSV export («Excel Greek» with ; and decimal comma, or standard CSV).

**Switching from another plugin**

* Orders made with «Timologia for WooCommerce» or «Timologia for WooCommerce OBS» keep showing their details, appear in the list and the filter, and can be edited.
* Optionally the details are also written under the meta names of one of those plugins, so an invoicing provider that reads them keeps working.

**Safety**

* Test mode after activation: only shop managers see the choice until you switch it on for everyone.
* `define( 'IVD_DISABLE', true );` in wp-config.php stops every checkout hook at once; orders keep showing their details.
* No cookie, no session. The only external requests are VIES (country and number) and, when you set it up, AADE (the Greek number). The only public point is the AADE lookup at checkout (nonce, check digit, cache, limits).
* WordPress privacy tools: the invoice details are in the order export and erasure, the customer's saved details have their own exporter and eraser, and a paragraph is suggested for the privacy policy.

**For developers**

* `ivd_get( $order )`: the invoice details of an order (array) or null.
* `ivd_is_invoice( $order )`: true for an invoice.
* `ivd_offered()`: true when the current visitor sees the choice at checkout (1.0.1).
* Filter `ivd_require_invoice( bool $required, WC_Cart|null $cart )`.
* Filter `ivd_text( string $text, string $key, string $lang )` for the customer texts.
* Filter `ivd_vies_response( $pre, string $country, string $number )` to answer VIES in tests.
* Filter `ivd_aade_response( $pre, string $afm )` to answer AADE in tests (the SOAP answer as XML).
* Ability `invoice-details/get-order` (WordPress 6.9+, read only).

== Installation ==

1. Upload the `invoice-details` folder to `/wp-content/plugins/` or install the zip from Plugins › Add New, or from Noxpress › Dashboard.
2. Activate it. WooCommerce must be active.
3. Open Noxpress › Τιμολόγια › Settings, check the fields and the texts, place a test order as a shop manager, then switch the mode to «On for everyone».

== Frequently Asked Questions ==

= Does it issue invoices or send them to myDATA? =

No. It collects and checks the details your invoicing provider needs. The provider (or orOS Invoices) issues the document.

= Why is a Greek ΑΦΜ not checked in VIES? =

VIES only knows businesses registered for intra-EU trade. Many Greek businesses are not, so a correct number would look invalid. The check digit catches typing mistakes without any network. You can still look a Greek number up in VIES from the order screen, as information.

= What is kept when I delete the plugin? =

The details on the orders (they are store records) and, unless you tick the option, the customers' saved details. The settings are deleted.

== Disclaimer ==

The plugin helps collect invoice details; checking that an invoice is issued correctly and on time stays with the store and its accountant.

== Changelog ==

= 1.1.13 =
* Accessibility (Bible §14.48): secondary text that visitors see no longer fades with opacity. It keeps the theme's text colour and stands out by size or weight, so it stays above 4.5:1 contrast. WC tested up to 11.4 (tested with WooCommerce 11.4.1 on WordPress 7.2).

= 1.1.12 =
* Invoices page: on stores that keep orders as posts (HPOS off), the list counted and paged every order of the period, not only the invoice ones, so invoices could be missing from a page. WooCommerce ignores that filter there since 9.2; the plugin now adds it through WooCommerce's own query filter. The CSV export reads the same list.

= 1.1.11 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.1.10 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.1.9 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.1.8 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.1.7 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.1.6 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.1.5 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.1.4 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.1.3 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.1.2 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.1.1 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.1.0 =
* New: details from AADE. With the special Taxisnet credentials in wp-config.php, a Greek VAT number fills in the company name, tax office, activity and head office in the classic checkout and the Checkout block, and «Fill in from AADE» on the order fills the empty ones. Only empty fields are filled, one lookup per number for 7 days, limits per visitor and per site, never stops an order. Off until you switch it on.

= 1.0.2 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.0.1 =
* New `ivd_offered()`: true when the current visitor sees the receipt / invoice choice. Trade Accounts 1.7.0 uses it to hand its «trade orders need an invoice» rule to Invoice Details, in the classic checkout and the Checkout block.

= 1.0.0 =
* First release: receipt / invoice choice in the classic checkout and the Checkout block, company name, VAT number, tax office, activity and head office, Greek check digit, VIES for other EU countries (an outage never stops an order), details on the order, in the emails and in My account, admin box with «Check in VIES», orders list column and filter, «Invoices» page with CSV, reading of Timologia / OBS orders and optional compatible meta, test mode, IVD_DISABLE, read-only ability, privacy export and erasure.
