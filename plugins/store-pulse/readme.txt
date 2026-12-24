=== Store Pulse ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, dashboard, orders, stock, sales report
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.11.5
License: MIT
License URI: https://opensource.org/licenses/MIT

Your WooCommerce store at a glance: pending and completed orders, refunds, cancellations, low/out-of-stock products and, with Revenue Splitter, publisher profit and amounts owed.

== Description ==

Store Pulse adds a compact dashboard and a WordPress home-screen widget ("Quick View") for WooCommerce store managers.

* Pending orders (pending, processing, on hold) and how many of them are older than 7 days.
* Completed orders in a configurable period (by completion date), unique customers, average order value and the top 10 best-selling products. Amounts use line items only (shipping and fees are excluded) minus refunds.
* Refunds (count and amount) and cancelled orders in their own configurable periods.
* Low-stock and out-of-stock products, including variations that manage their own stock. Counts are complete; the lists show up to 50 products.
* Sales by product (Noxpress → SP Sales): units and amounts per product, or per variation, for any period (presets, this or last month or year, all time, or your own dates), counted by completed, paid or created date. Choose the order statuses, all products, some categories (subcategories included) or specific products, whether free lines count and whether refunds are subtracted, the columns (ID, name, SKU, categories, units, before discount, discount, sales, VAT, net, refunded units and amount, orders, stock) and the sort order. See the first 50 rows on screen with totals, or download everything as CSV: "Excel, Greek" (semicolon and decimal comma) or standard (comma and decimal point), UTF-8 with BOM. Amounts include VAT; shipping and fees never count. With Revenue Splitter, VAT uses its rate for each product, so the figures match Revenue Splitter; without it, the tax WooCommerce stored on each order line. Your last choices are remembered per user.
* With the Revenue Splitter plugin active: the publisher's share and net amount for the period, and what is owed to every other beneficiary. Store Pulse only reads Revenue Splitter's public APIs and never recalculates splits, VAT or shipping.
* Abilities (WordPress 6.9+): the dashboard, the stock lists and the sales report are also read-only WordPress abilities (`store-pulse/overview`, `store-pulse/stock`, `store-pulse/sales`) for AI and remote tools such as Site Bridge, with the same capability. Customers are only ever a count.

Part of the Noxpress plugin family. All Noxpress plugins share a single "Noxpress" admin menu; its first page is the Noxpress hub (status, versions and updates of the whole suite), and Store Pulse adds its pages under it. The pages are always available at `admin.php?page=sp-dashboard`, `admin.php?page=sp-sales` and `admin.php?page=sp-settings`.

Updates: updates come from noxpress.tech (GitHub releases), not WordPress.org, through WordPress's own update screens. Stable or Beta channel (Stable by default, in the hub); every package is checked with sha256 and an Ed25519 signature before it is installed.

The interface is available in Greek and English. The language is chosen per user in the Revenue Splitter settings; without Revenue Splitter it follows the user's WordPress profile language.

Results are cached for 5 minutes. The cache is refreshed when settings are saved, when Revenue Splitter data changes (`rs_invalidate_cache`) and when Smart Formatter changes products (`noxpress_products_changed`).

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `store-pulse` folder to `/wp-content/plugins/` or install the zip from Plugins → Add New.
3. Activate the plugin.
4. Open Noxpress → SP Settings to choose the periods, the low-stock threshold, the publisher (requires Revenue Splitter) and the cards shown in the Quick View widget.

== Frequently Asked Questions ==

= Do I need Revenue Splitter? =

No. Every card works without it except the money cards (publisher profit and amounts owed), which show a notice instead.

= Is it compatible with HPOS (custom order tables)? =

Yes. All order queries use the WooCommerce order API.

= What is removed on uninstall? =

Only Store Pulse's own options, cached transients and each user's last choices on the SP Sales page. Revenue Splitter data and the shared language setting are left untouched.

= Why can the sales figures differ from Revenue Splitter's report? =

VAT is the same (Store Pulse uses Revenue Splitter's rate for each product). The totals differ only when the choices differ: Revenue Splitter counts completed and processing orders by order date, from its "sales start" date, while SP Sales counts the statuses and the date you choose.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.11.5 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.11.4 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.11.3 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.11.2 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.11.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.11.0 =
* New read-only ability `store-pulse/coupons`: the active coupons (published, not expired, with uses left), most used first, with their uses and the discount they gave incl. VAT in completed orders this month and this year, usage limit, uses left and expiry. No email restrictions and no customer data.
* Abandoned carts, numbers only: once an hour Store Pulse counts the carts in WooCommerce's sessions that have not changed for an hour and did not become an order, and keeps only a count and a value per day for 62 days (no session, customer or product). New read-only ability `store-pulse/carts` (this week, this month). Switch in SP Ρυθμίσεις, on by default.

= 1.10.0 =
* New read-only ability `store-pulse/daily`: completed sales per day for the last N days (1-92, default 56), oldest first, every day listed with its date, orders and gross (product lines incl. VAT, refunds subtracted, no shipping, fees or gift cards), plus the totals. Same rules as the dashboard's completed card. No customer data.

= 1.9.6 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.9.5 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.9.4 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.9.3 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.9.2 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.9.1 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.9.0 =
* Gift cards are not sales: lines that answer the suite filter noxpress_is_stored_value_item (Gift Cards) stay out of completed revenue, best sellers, the order count and the sales report, with their refunds. Products bought with a gift card count as usual.
* Cached figures of older versions are not reused.

= 1.8.9 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.8.8 =
* Security hardening (NXS-29): CSV exports are written with an empty escape character, so a cell that ends in a backslash can no longer move data into the next column when the file is opened in a spreadsheet. Update recommended.

= 1.8.7 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.8.6 =
* Fix: an order line from Trade Accounts «Amount received» (item meta `_tra_part`) that pays only part of a copy (quantity 0) counts in the top sellers' money, with no copies.

= 1.8.5 =
* Changed: «Publisher profit» and «Owed to others» also subtract the Revenue Splitter's new «Deduction» ledger entries (money kept from a creator's balance, e.g. their share in a production; Revenue Splitter 1.17.0). With an older Revenue Splitter nothing changes.

= 1.8.4 =
* New: two more periods, «This month» (from the 1st) and «This year» (from 1 January), for every period setting. «This year» matches the Revenue Splitter widget.
* Changed: «Last month» is now called «Last 30 days», which is what it always counted.
* Changed: the Quick View widget shows the period next to «Publisher profit» and «Owed to others», and a note that the amounts are without VAT, after ledger entries and without shipping.
* Changed: «Owed to others» now counts like the publisher's profit: share plus ledger income minus payments in the period (it was the share only). The per-beneficiary table on the dashboard shows that total under «Net (after deductions)».
* The abilities' period input accepts this_month and year.

= 1.8.3 =
* Ships Noxpress Core 1.2.10, so the Noxpress hub lists and installs Production Ledger. No other change.

= 1.8.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.8.1 =
* Fix: the sales CSV passes every fputcsv() argument, so PHP 8.4 prints no deprecation notice into the file.
* Tested up to WordPress 7.1 and WooCommerce 11.2.

= 1.8.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.7.0 =
* New: WordPress abilities (6.9+) in the "noxpress" category, all read-only: `store-pulse/overview` (the dashboard cards of a period, with the money cards when Revenue Splitter is active), `store-pulse/stock` (the low-stock and out-of-stock lists) and `store-pulse/sales` (the Sales screen's rows per product and totals, with the same filters). For AI and remote tools such as Site Bridge; they need `manage_woocommerce`, are not in the REST API and never return customer details (customers are a count).

= 1.6.1 =
* Fixed: the publisher profit card says "Publisher profit (last month)" instead of "Publisher profit (period) (last month)".

= 1.6.0 =
* New: SP Sales page (Noxpress → SP Sales): sales per product or per variation for any period, with an on-screen preview and a CSV download. Filters for period, date type, order statuses, categories and products; options for variations, free lines, refunds and a totals row; choice of columns and sort order; CSV for Greek Excel (semicolon, decimal comma) or standard. Replaces third-party "sales by product" exporters.
* New: with Revenue Splitter, VAT uses Revenue Splitter's rate for each product.
* Changed: the dashboard's top sellers subtract refunds per order line (units included), so they match SP Sales. Before, a refund was spread over the whole order.
* Fixed: the dashboard's periods start and end at the exact local time. WooCommerce compared the old bounds by day only, so refunds and cancellations from late in the evening could land in the next day's figures.

= 1.5.0 =
* New: the Noxpress hub tells you when the other update channel has a newer version (in practice, a newer beta while the site follows Stable), with a counter on the Noxpress menu.
* New: "Install beta" for a single plugin, without moving the whole suite to Beta, or "Switch everything to Beta". Every package is still checked with sha256 and its signature.
* New: "Hide for this version" per user; the notice comes back with a newer version.
* Changed: Noxpress Core 1.1.0.

= 1.4.2 =
* New: Shop Filters joins the Noxpress suite: the hub lists it and can install it (Noxpress Core 1.0.2).
* Fix: uninstalling this plugin keeps the shared Noxpress data (update channel, hub notices) while Shop Filters is still installed.

= 1.4.1 =
* Fix: the hub's "Changelog" link and "Install" button no longer end in "Plugin not found" when another plugin on the site overrides plugin details. The suite's own details are now applied last (Noxpress Core 1.0.1).
* Changed: the Noxpress hub page uses the full width of the screen (Noxpress Core 1.0.1).

= 1.4.0 =
* New: Noxpress hub. The "Noxpress" menu now opens one page for the whole suite: status, installed and available version, with update, install, activate, changelog and auto-update links (each shown only to users who may use it).
* New: updates without WordPress.org. WordPress shows Noxpress updates like any other, from noxpress.tech. Stable or Beta channel (Stable by default); every package is checked with sha256 and an Ed25519 signature before it is installed.
* New: `Update URI` header, so WordPress.org can never offer a different plugin with the same slug as an update.
* Changed: the shared "Noxpress" menu is created by Noxpress Core (bundled in every suite plugin, the newest copy loads), no longer by this plugin. It also works without WooCommerce, so updates keep arriving.
* Note: sites on an earlier version need this version installed by hand once; later versions arrive as updates.

= 1.3.0 =
* Shared "Noxpress" menu: attaches at admin_menu priority 20, creates the menu only when it does not exist yet, and always registers `sp-dashboard` and `sp-settings` (the "Dashboard" link in the widget and on the Plugins screen no longer points to a missing page when Revenue Splitter is inactive).
* Stylesheet is now loaded by page slug, so the plugin pages are styled in every menu combination.
* Settings are saved before any output, so the save redirect works; an invalid period now produces a single error message.
* Stock: low/out-of-stock counts are true totals (only the lists are limited to 50), variations with their own stock are included and parent-managed stock is no longer counted twice.
* Pending, refund, cancelled and completed queries no longer load every order at once (counts or batched pages).
* Cache listens to `rs_invalidate_cache` (the listener was never registered before) and `noxpress_products_changed`.
* Quick View widget shows "No publisher selected" / "Unknown publisher" instead of "Requires Revenue Splitter" when Revenue Splitter is active.
* Escaping fixes (top-sellers heading, card sub-labels no longer double-escaped).
* English dictionary completed and cleaned up; the footer text is translatable and matches the other Noxpress plugins.
* Uninstall removes only Store Pulse's own transients (escaped LIKE pattern) and works from WP-CLI.
* Plugin header aligned with the Noxpress family; requires WooCommerce.
* Fixed: the sticky table header covered the first row of every table (stock lists and top sellers looked one row short).

= 1.2.5 =
* Previous release.
