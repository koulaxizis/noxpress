=== orOS Connect ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: oros, newsletter, signup form, woocommerce, offers
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.10.7
License: MIT
License URI: https://opensource.org/licenses/MIT

Connects your site to orOS (useoros.online). Modules you switch on one by one: newsletter sign-ups to orOS Newsletter, and Publishing Quote requests as draft offers in orOS.

== Description ==

orOS is a free operating system in your browser: its apps (Newsletter, Stock, CRM, Invoices and more) keep their data on your own devices. Nothing on a website can write into it. orOS Connect hands data to orOS's own channels, and orOS collects it when you open it.

Every module is off after activation. A module that is off loads no code.

**Newsletter module**

* A sign-up form for your list in orOS Newsletter, as a block («Newsletter (orOS)»), a shortcode (`[oros_newsletter]`) or a classic widget.
* Paste the "HTML for your site" that orOS gives (Newsletter → your list → Subscribe link); the plugin keeps only the sign-up address and checks it with one click.
* The form posts straight from the visitor's browser to the orOS relay, like orOS's own HTML: no script, a hidden field against bots, the visitor's language. Nothing is stored on your site, so page caches are fine. orOS sends the confirmation email; the visitor then sees the thank-you page you set in orOS.
* Texts in Greek and English (title, intro, fields, button, note), language automatic from the site or fixed.
* WooCommerce: an unticked "I want to receive the newsletter" checkbox at checkout, in the classic checkout and the Checkout block (WooCommerce 8.9+). When the order is paid, the billing email and name are sent to your orOS list in the background, with retries, an order note and a send log. The consent (time and text) stays in the order.
* Checkout sign-ups can skip the confirmation email (the default) or get one too (double opt-in). Skipping it needs a shop key: the same key goes into your list in orOS (Subscribe link → Shop key), which checks each signed sign-up. Without a key, everyone gets the confirmation email.
* Popup (1.3.0, off by default): the same form in a popup, after 20 seconds or half the page (both adjustable), at most once every 30 days per browser and never again after a sign-up. Never on the cart, the checkout, the customer's account or a page that already has the form. The browser remembers it in localStorage: no cookie, nothing on the server, page caches are fine. Its own title and text in Greek and English (empty = the form's), for example to promise the welcome coupon that orOS sends with the welcome email. `?orc_popup=1` opens it at once for testing.

**Offers module** (1.1.0)

* The «I'm interested» requests of Publishing Quote become draft offers in orOS: while orOS is open, it collects the new requests, makes a draft offer and a contact from each and marks the request «In orOS». The offer goes to the author only when you send it from orOS.
* Each offer carries the lines the author saw (typesetting already inside), the total, VAT and validity; the full breakdown goes in as an internal note that is never sent to the author.
* orOS connects with the WooCommerce REST keys it already has for the shop (a read key reads; marking needs read/write), or, without WooCommerce, with an Application Password of an administrator. Only managers can read the requests.
* Until orOS imports them, the requests stay in Publishing Quote → Requests and arrive by email: nothing is lost if orOS is closed.

**Data for orOS module** (1.4.0)

* orOS reads the shop's figures for its «Shop» app, Today, Calendar and CRM: sales today, this month and this year, sales per title, stock, creators' shares (Revenue Splitter), costs and result (Production Ledger), bookstores and consignments (Trade Accounts).
* Read only, with the WooCommerce Read key orOS already has. The site answers from the plugins' own read-only abilities, from a fixed list; an ability not marked read-only is never run.
* No customer's name, email, phone or address ever leaves the site through this module. You switch each area on or off; answers are kept for 5 minutes.

**orOS Πίνακας: widgets and attention** (1.7.0, part of «Data for orOS»)

* Widgets for the orOS «Πίνακας» dashboard, declared as data (orOS draws them): sales, open orders, top products, low stock, creators' payouts, consignments, shop figures and site health. A widget whose plugin is missing shows «connect / install» in orOS instead of an error.
* «What needs attention» signals in the open Πίνακας format (now, soon, deadline, to know): orders stuck in processing, pending payment or on hold, out-of-stock and low-stock products, money owed to creators, overdue consignments and amounts to collect, WordPress / plugin / theme updates (with names), PHP support ending, no page cache, a stuck Fast Pages preload, late WP-Cron tasks, an old or missing backup (Data Migrator), the SSL certificate expiring, fatal errors in the last 24 hours and critical Site Health items (1.8.0). Each rule has a switch and a threshold in WP admin.
* An open «widget feed» with the same signals at `GET /wp-json/wc/v3/oros/feed`, for any reader of the standard, with the same key as the digest. Plain text only, https links only, and no action can make the reader write anything.

**Coming next**

* Stock ledger: every stock change of the shop in orOS Stock, and changes from orOS as differences.
* Receipt link: the ΜΑΡΚ and the receipt PDF from orOS Invoices in the customer's account.
* Inbox: new orders, withdrawals and low stock in orOS Today.

**Safe by design**

* Works with or without WooCommerce (without it: the sign-up form only).
* Test mode by default: only managers see the form and the checkbox until you switch to live.
* `define( 'ORC_DISABLE', true );` in wp-config.php stops the forms, the checkbox, every send and the offers routes.
* Server requests only with `wp_safe_remote_post`, no redirects followed. No cookies, no tracking.
* Suggested text for your privacy policy (Settings → Privacy).
* Tools → Export / Erase Personal Data: the newsletter consent kept with an address's orders (time, text, language, sent to orOS). The eraser keeps it as proof of consent unless WooCommerce is set to remove personal data from orders, and reminds you to remove the address from the orOS Newsletter list.
* Settings export / import (without the shop key).
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `orc_text` filter ( string $text, string $key, string $lang ): change a visitor text (keys title, intro, email, name, button, note, checkbox, pop_title, pop_intro, close).
* `orc_popup_show` filter ( bool $show ): hide the popup on a page.
* REST `GET /wp-json/orc/v1/offers` (state=new|contact|oros|closed|all, limit, page), `GET /wp-json/orc/v1/offers/<id>` and `POST /wp-json/orc/v1/offers/<id>` ( { state, note } ), managers only.
* REST `GET /wp-json/wc/v3/oros/digest` (areas=sales,titles,stock,splits,costs,bookstores,dates,attention,widgets; fresh=1; lang=el|en) and `GET /wp-json/wc/v3/oros/status`, managers only, read only.
* REST `GET /wp-json/wc/v3/oros/feed` (fresh=1, lang=el|en): the attention signals as an orOS Πίνακας widget feed `{ version: 1, producer, name, updated, ttl, items }`, managers only, read only, with an ETag.
* `noxpress_attention_items` filter ( array $items, string $lang ): add attention signals `{ id, title, level, due?, source?, area?, amount?, link?, action?, why? }`; every item is checked against the contract.
* `orc_php_eol` filter ( array $branch => 'YYYY-MM-DD' ): PHP security support end dates.
* Abilities `oros-connect/attention` and `oros-connect/widgets` (read only, WordPress 6.9+).
* `orc_newsletter_sent` action ( int $order_id, string $result ): after each checkout sign-up attempt (`ok`, `bad`, `gone`, `busy`, `off`, `error`, `network`).

== Installation ==

1. Upload the `oros-connect` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
2. Activate the plugin and open **Noxpress → orOS Connect**.
3. In **Modules**, switch Newsletter on.
4. In orOS: Newsletter → your list → Subscribe link → turn the sign-up form on, set a thank-you page and copy the HTML.
5. In the **Newsletter** tab, paste it, press **Check connection** and adjust the texts. Turn on the checkout checkbox if you want it.
6. Add the block, the shortcode or the widget; check it as a manager, then switch the mode to live.

== Frequently Asked Questions ==

= Where are the subscribers kept? =

In orOS, on your own devices. The orOS relay keeps a new sign-up encrypted for your list until your orOS collects it, then deletes it. The plugin stores no subscriber list.

= Why do subscribers from the checkout get a confirmation email? =

Without the same shop key here and in your orOS list, orOS cannot tell a checkout sign-up from the public form, so it confirms everyone. Set the key on both sides (orOS from November 2026), or turn on "Confirmation email for checkout sign-ups too" if you want everyone to confirm.

= What happens on uninstall? =

The settings, the send log, queued sends, the last offers import and the transients are removed. The Publishing Quote requests belong to Publishing Quote and stay. The newsletter consent stays in the orders, as the shop's record, and goes with each order. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.10.7 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.10.6 =
* The consignments widget and the overdue / to collect attention signals read the totals of Trade Accounts again (they showed no data).

= 1.10.5 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.10.4 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.10.3 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.10.2 =
* The five-minute copy of the digest and of the widget feed is kept apart for site administrators and for shop managers, since some sources answer only the first.

= 1.10.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.10.0 =
* Data for orOS, two new areas for the orOS Πίνακας, numbers only: «coupons» (the 20 most used active coupons with their uses and discount this month and year, from Store Pulse's `store-pulse/coupons`) and «carts» (carts left for an hour or more without an order, this week and this month, from Store Pulse's `store-pulse/carts`). Both need Store Pulse 1.11.0; without it they are named in `errors` as `source_missing`. Each can be switched off in «Δεδομένα για orOS».

= 1.9.0 =
* Data for orOS, «sales»: new slot `daily`, the completed sales of each of the last 56 days (`d` date, `o` orders, `g` gross), for the weekly sales chart of the orOS Πίνακας. Totals only, no customer data. Needs Store Pulse 1.10.0; without it the slot is left out and named in `errors` as `sales.daily`.

= 1.8.0 =
* Data for orOS, «sales»: each period also carries `processing: { count }`, the paid orders waiting to be sent (WooCommerce status «processing»), next to `pending`.
* Four new attention rules for site health, each with a switch (and a threshold where it has one): last Data Migrator backup older than 7 days (or no backup at all), the site's SSL certificate expiring within 14 days (read once a day from the site's own https address), fatal PHP errors in WooCommerce's «fatal-errors» log in the last 24 hours plus plugins or themes that WordPress paused after an error, and critical items of the last Site Health check. Counts and names only: no error message, file path or customer detail leaves the site.
* The plugin and theme update items now name which plugins and themes wait (up to 8 in `why`).

= 1.7.1 =
* Attention rule «on hold»: leaves out the settlement orders of Trade Accounts consignments, which stay on hold on purpose until the bookstore pays (the consignment rules already show them). A switch under the rule, on by default; filter `orc_onhold_skip` for other plugins' orders.
* Attention rule «owed to creators» and the payouts widget: a new field names the Revenue Splitter beneficiaries that are the shop itself, which no longer count as owed. Creators who owe the shop (negative balances) are no longer dropped: they get their own item, `orc-rs-owed-to-us` (fyi, money). The `why` of both says the period («since 01/09/2026, before payments not yet recorded»).

= 1.7.0 =
* New: widgets and attention signals for the orOS «Πίνακας» dashboard, following its contract version 1. Two new areas in «Δεδομένα για orOS»: `attention` (signals: id, title, level now/soon/deadline/fyi, due, source, area, amount, link, action, why) and `widgets` (`{ version, list, data }`: sales, open orders, top products, low stock, payouts, consignments, shop figures, site health; `{ source_missing: true }` when the source plugin is missing). Both on by default.
* New: thirteen attention rules, each with a switch and, where it applies, a threshold in the «Δεδομένα για orOS» tab: orders in processing (3 days), pending payment (24 hours) or on hold (3 days), out of stock, low stock, owed to creators, overdue consignments, amounts to collect, updates, PHP support end (90 days), no page cache, Fast Pages preload stuck (6 hours), WP-Cron late (2 hours).
* New: open widget feed `GET /wp-json/wc/v3/oros/feed` (same key as the digest, ETag, 5-minute copy, `fresh=1`), abilities `oros-connect/attention` and `oros-connect/widgets`, filter `noxpress_attention_items` for other plugins (every item is checked against the contract: plain text, https links, only «open» and «url» actions).
* The digest takes `lang=el|en` for the texts of the two new areas (default: the site language).

= 1.6.0 =
* New: area «dates» in «Δεδομένα για orOS» (`GET /wp-json/wc/v3/oros/digest?areas=dates`): `upcoming` and `past` events from Events (`events/list`, 50 and 20) and `preorders` from Pre-Orders 1.2.0+ (`pre-orders/schedule`: titles on pre-order with their release date and last pre-order day, and those released in the last year). Each slot is optional: without Events or Pre-Orders that slot is left out and named in `errors` as `dates.<slot>`. On by default, also on sites that saved the settings before; switch it off in the «Δεδομένα για orOS» tab. A venue's street address never goes out (name and city do).

= 1.5.4 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.5.3 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.5.2 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.5.1 =
* Accessibility (WCAG 2.1 AA, 1.4.3): secondary visitor text no longer uses opacity, which brought it under the 4.5:1 contrast ratio on light themes; it keeps its smaller size and the theme's text colour.

= 1.5.0 =
* Privacy: personal data exporter and eraser for the newsletter consent kept with orders (kept as proof of consent unless WooCommerce removes order personal data; the eraser reminds you to remove the address from the orOS Newsletter list).

= 1.4.1 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.4.0 =
* New module «Δεδομένα για orOS» (Data for orOS), off by default: read-only routes GET /wp-json/wc/v3/oros/digest and /oros/status that give orOS the shop's sales, sales per title, stock, creator shares, costs and consignments, from the suite's own read-only abilities (Store Pulse, Revenue Splitter, Production Ledger, Trade Accounts). Each area can be switched off; secret-looking and personal keys are removed from every answer; answers are kept for 5 minutes.

= 1.3.4 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.3.3 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.3.2 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.3.1 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.3.0 =
* Newsletter: the form in a popup too (off by default). Opens after 20 seconds or half the page, at most once every 30 days per browser and never after a sign-up; not on the cart, the checkout, the account pages or a page that has the form. localStorage only, no cookie; the same HTML for every visitor. Its own title, text and close label in Greek and English; filter `orc_popup_show`; `?orc_popup=1` to test.
* Newsletter: the shop key is now checked by orOS (Subscribe link → Shop key), so signed checkout sign-ups join without a confirmation email; texts updated.
* Privacy policy text mentions the popup's localStorage entry.

= 1.2.1 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.2.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.1.1 =
* Fixed: the Offers status said "(1 requests)" for a single request; it now says "(1 request)" ("(1 αίτημα)" in Greek).

= 1.1.0 =
* New module «Offers»: Publishing Quote requests for orOS to import as draft offers (REST orc/v1/offers), with the shop's WooCommerce REST keys or an Application Password; waiting requests and the last import in the admin.
* Noxpress Core 1.1.11.

= 1.0.0 =
* Initial release, with modules switched on one by one.
* Newsletter module: sign-up form (block, shortcode, widget) that posts to the list's orOS sign-up address, connection check, Greek and English texts.
* Unticked checkout checkbox (classic and block checkout); paid orders sent to orOS in the background with retries, order notes and a send log; consent kept in the order; optional confirmation for checkout sign-ups and a shop key that signs them.
* Test / live / off mode, ORC_DISABLE, privacy policy text, settings export / import.
* Works without WooCommerce. Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.8).
