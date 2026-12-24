=== Production Ledger ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: costs, profit, bookkeeping, woocommerce, publishers
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.5
License: MIT
License URI: https://opensource.org/licenses/MIT

Costs and net result per WooCommerce product: production costs by category, shipping, consumables and payment fees spread over the month's orders, creator payouts, general expenses, break-even and CSV. Every amount net, with VAT in its own column.

== Description ==

A small publisher or label sells books, records and merch, and pays for printing, editing, design, mastering, ISBNs, couriers, boxes and card fees. WooCommerce shows what came in; Production Ledger shows what each product earned after everything it cost, and what is left after the general expenses of the business.

The unit is each WooCommerce product (a variation counts as its parent). Every amount is net; VAT sits in its own column, so the result never mixes money that belongs to the tax office.

**Entries**

* One entry per invoice line: date, product, category, supplier, invoice number, description, net, VAT rate and VAT (computed from the rate when left empty), quantity (e.g. parcels) and a link to the document.
* Categories: printing, editing/proofreading, design/illustration, sound/mastering, ISBN/licences, shipping, consumables, promotion, events, payment fees, creators. «Off-site revenue» (sales at events, bookshops paying by invoice) is a monthly line per product.
* Shared entries: a carrier's monthly invoice falls equally on each of its parcels that month, consumables on every shipped order, and a payment provider's fee invoice on the orders paid through it, by their value. A month without such orders shows the amount as «No orders to split over», never lost.
* General expenses (rent, software, accountant) in a separate ledger: they lower the final result, not a product.
* Deleting an entry is a soft delete with «Undo»; deleted entries can be listed and restored. Test entries never count and can be erased in one go.
* A start date: nothing before it counts and no entry can be dated earlier, so a half-entered past never distorts the numbers.
* Historical entries: costs from before the start date can still be kept, ticked «Historical», for statistics only. They never count in the report, totals, break-even, the orOS feed or the monthly CSV, and export in a file of their own.

**Report («Costs & Returns»)**

* A month or a year: revenue (retail and trade apart), shipping paid by customers, creator payouts, production costs, shipping ±, consumables and fees, net per product and the final result after general expenses.
* Orders count in the month they were paid, the same day the money reaches the bank (pre-orders too, without waiting for shipment), with WooCommerce's own paid statuses; refunds come off the line they refund (an amount-only refund is spread in proportion).
* Creator payouts come from Revenue Splitter's own report for the same orders. Tick which beneficiary names are the publisher itself: their share stays in the result, everyone else's is a cost. Without Revenue Splitter, payouts count only from «Creators» entries.
* Trade orders are recognised from the flag Trade Accounts writes on them.
* Break-even per product: how many more units must sell to cover everything spent on it since the start date.
* Sortable, searchable table; a click on a product lists its entries.

**Export**

* Two CSV files per month: every entry, and the summary per product with the general ledger and the totals. UTF-8 with BOM, «Excel Greek» (; and decimal comma) or «Standard» (, and decimal point), formula guard on text cells.

**Modules (off after activation)**

* **orOS Budget:** a read-only feed at `/wp-json/wc/v3/pl/records` that orOS Budget pulls with the shop's WooCommerce REST keys while it is open. Every sale, shipping charge and entry has a stable id, so the same record is never added twice, on any device; a deleted or unpaid one comes back as a deletion. Records carry the payment method, gateway transaction id, order number and invoice number for bank reconciliation, and each answer has the month totals to check against. Amounts in cents.
* **orOS Publishing (1.1.0):** the report per product, read only, at `/wp-json/wc/v3/pl/report`, so each title in orOS Publishing shows its «Cost & result» with the same figures as the report screen.
* **Printful:** with a read-only Printful API key, the cost of every completed Printful order (net and VAT) becomes «Printing» entries of the products in it, spread by Printful's own item prices. Queued in the background with retries; a second look-up updates the same entries. The key goes in `define( 'PL_PRINTFUL_KEY', '…' );` in wp-config.php, or in the settings, where it is stored encrypted (AES-256-GCM from the site's salts) and never shown again.

**Safe by design**

* No front end: nothing runs on a visitor request, and the Printful call never runs in the request that completed the order.
* Every change needs `manage_woocommerce`, a nonce and server-side validation; amounts are checked to the cent.
* `define( 'PL_DISABLE', true );` in wp-config.php stops both modules (the orOS feed answers 403).
* WordPress Abilities API (WordPress 6.9+): `production-ledger/report`, `entries` and `export-csv` (read), `add-entry` (1–100 entries, all or nothing, duplicate guard on supplier + invoice + product + category + net), `update-entry` and `delete-entry` (soft, restorable), for Site Bridge.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `pl_get_report( string $from, string $to, int $product_id = 0 ): ?array`: the report for a date range (Y-m-d), or null.
* Action `pl_entries_changed` ( int[] $ids ): after every add, change, delete or restore of entries.

== Installation ==

1. Upload the `production-ledger` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New, or from the Noxpress hub).
2. Activate it and open **Noxpress → Costs & Returns → Settings**.
3. Set the start date, tick the publisher's names among the Revenue Splitter beneficiaries, and check the carriers and payment groups.
4. Enter the month's invoices in **Entries** and **General expenses**.
5. For orOS Budget or Printful, switch the module on in Settings.

== Frequently Asked Questions ==

= Why net amounts? =

VAT you collect is owed to the tax office and VAT you pay is mostly deductible, so neither is the business's money. The VAT columns are there for the accountant and for reconciliation.

= Does it change orders or products? =

No. Orders, products and Revenue Splitter data are only read. The only order meta it writes is a small Printful look-up status (`_pl_pf`) when that module is on.

= What happens on uninstall? =

Settings, the stored Printful key, caches and queued look-ups are always removed. The entries are your books: the table stays unless you ticked «Delete all entries when the plugin is deleted». The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). It is not accounting or tax software and does not replace your accountant. Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.4.5 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.4.4 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.4.3 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.4.2 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.4.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.4.0 =
* The report the shop gives orOS (GET /wc/v3/pl/report) also lists the historical costs (entries marked «Ιστορική», whatever their date) per product and as general, apart from every total, so orOS Publishing can show a title's result with them when asked. Each product row also carries its net per copy since the start (avg_unit), the base of the break-even. Nothing else changes: historical entries still count nowhere in the ledger's own report.
* Co-production: a cost can carry the part a co-producer (the author, a partner) paid with their own money, and who (fields «Από αυτά πλήρωσε συμπαραγωγός» and «Ποιος συμπαραγωγός»; abilities add-entry / update-entry: cofund, cofund_by). The ledger's figures stay whole; the report adds cofund per product (and in the historical list), so orOS Publishing can show both the whole project's result and the publisher's own.

= 1.3.5 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.3.4 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.3.3 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.3.2 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.3.1 =
* Fix: the title analysis (tab, REST /pl/analysis and the analysis ability) stopped with an error while reading a title's promotion entries; historical entries now count in the promotion cost too.

= 1.3.0 =
* New «Title analysis» tab: per title, copies sold per sales channel (e-shop full price, discounted, in a bundle, free order, old imported sales, events, bookstores direct, consignment sold from Trade Accounts, bought by the author), per delivery method (Allover, BOX NOW, warehouse, GrafoExMachina, other pickup, hand to hand, none), free copies from the Revenue Splitter copies register with their recipients, and promotion cost per material. Only paid orders count; cancelled, failed and refunded quantities stay out, and each book of a bundle counts once under its own title.
* New «Price list & events» tab: a price list of promotion materials with dated versions (a new price never erases the old one, so cost changes show year by year), a promotion package per title applied in one step (one entry per material at the prices of that day, never twice), and an event sale form that creates a normal completed order with hand delivery, cash or card, no e-mails.
* New shipping method «Delivered by the publisher» (pl_hand): never offered at checkout, picked only on an order in the admin.
* Entries get an optional «item» field that links them to a price-list material (database version 2, added on the next write).
* REST for orOS: GET /pl/analysis, GET/POST /pl/rates, POST /pl/package, /pl/promo-apply, /pl/event-sale; matching abilities for Site Bridge (analysis, rates, rate-add, package-set, promo-apply, event-sale), each with dry_run where it writes.

= 1.2.2 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.2.1 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.2.0 =
* Gift cards are not sales: lines that answer the suite filter noxpress_is_stored_value_item (Gift Cards) stay out of revenue, product results, the orOS feed lines and Printful matching. Products bought with a gift card count as usual.
* «Outstanding gift cards» under the overview figures: what the shop owes on gift cards today (suite filter noxpress_stored_value_owed), shown apart and never as revenue.

= 1.1.4 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.1.3 =
* Security hardening (NXS-29): CSV exports are written with an empty escape character, so a cell that ends in a backslash can no longer move data into the next column when the file is opened in a spreadsheet. Update recommended.

= 1.1.2 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.1.1 =
* Fix: an order line from Trade Accounts «Amount received» (item meta `_tra_part`) that pays only part of a copy (quantity 0) counts in the title's income, with no copies.

= 1.1.0 =
* orOS: the report per product is also readable at wc/v3/pl/report (read only, amounts in cents), so orOS Publishing shows each title's cost and result with the same figures as the report screen: direct costs, its shares of shipping, consumables and payment fees, shipping charged, creator payouts, VAT and break-even.

= 1.0.1 =
* orOS feed: an entry that is deleted, marked historical or marked test after orOS pulled it now comes back as a deletion, so orOS Budget removes its copy instead of keeping it.

= 1.0.0 =
* Initial release.
* Cost entries per product and category, shared entries spread over the month's orders (carrier, consumables, payment provider), general expenses ledger, off-site revenue.
* Report per product for a month or a year: retail and trade revenue, creator payouts from Revenue Splitter, production costs, shipping ±, net, final result and break-even.
* CSV export (entries and summary) per Noxpress §5.
* Module orOS Budget: read-only records feed at wc/v3/pl/records with stable ids and reconciliation fields.
* Module Printful: completed Printful orders become «Printing» entries (read-only key, background look-ups with retries).
* Abilities report, entries, export-csv, add-entry, update-entry, delete-entry; PL_DISABLE; Greek and English admin.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.2.10).
