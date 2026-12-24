=== Easy Withdrawal ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, withdrawal, right of withdrawal, eu directive 2023/2673, returns
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.9
License: MIT
License URI: https://opensource.org/licenses/MIT

The online withdrawal function for WooCommerce (EU Directive 2023/2673): a form for customers and guests, item and quantity selection, two-step confirmation, an email receipt and a request list in the admin.

== Description ==

From 19 June 2026, online shops that sell to EU consumers must offer a withdrawal function (art. 11a of Directive 2011/83/EU, added by Directive 2023/2673; in Greece art. 3ζα of law 2251/1994, added by law 5317/2026): clearly labelled, easy to find, available for the whole withdrawal period, with a confirmation step and an acknowledgement of receipt on a durable medium. Easy Withdrawal adds it to any WooCommerce store.

**For customers and guests**

* A link on every page (automatic, at the end of the page; on by default) with the wording of the Greek law, «Πατήστε εδώ για υπαναχώρηση», or «Withdraw from contract here» in English. Both texts can be changed. If the shop is live and no menu links to the form while the automatic link is off, the admin shows a warning.
* A form on any page with the shortcode `[nox_withdrawal]`, in four steps: find the order (order number + billing email, or a list of the customer's own orders), choose products and quantities, review the statement and press "Confirm withdrawal", read the receipt.
* The statement is recorded the moment it is confirmed, with date and time, and the receipt goes at once to the order's billing email. No email verification step that could push a last-day statement past the deadline, and no way to send email to third parties.
* Links that skip the lookup: in the customer's order emails, on the thank-you page (both with the order key) and in My Account (orders list and order view, with the status of earlier requests).
* Products that cannot be returned are shown dimmed with the reason.
* Partial withdrawals: per product and per quantity, several requests per order.

**Withdrawal period**

* Open from the moment the order is placed (processing, on hold, completed).
* Goods: closes the withdrawal days (14 by default) plus delivery days (7 by default) after the order is completed, because the period runs from delivery, which the store does not know. Pre-orders and late shipments never close early.
* Virtual items: the withdrawal days from payment.

**Exclusions**

* "Personalised" flag on each product.
* Excluded categories (with their subcategories) and products, for example sealed hygiene goods.
* Digital content: an optional consent checkbox at checkout (classic checkout and checkout block, WooCommerce 9.9+). Digital items are excluded only in orders where the customer gave the consent; without it they stay returnable, as the Directive requires.

**For the store**

* Noxpress → Withdrawals: list with status filter, search by order number, request id or email, paging and CSV export; a new-requests badge in the menu.
* Statuses that describe the return, not an approval: New, In progress, Completed, Disputed. A withdrawal is the consumer's right: the store records what happens next. "Completed" and "Disputed" (with a required note) email the customer.
* A refund button that opens the order with WooCommerce's refund form already filled in with the request's quantities. You check the amounts and shipping and refund as usual.
* Order notes on every statement and status change, and a metabox on the order screen.
* Three WooCommerce emails (receipt, store notice, status change) in WooCommerce → Settings → Emails, with the store's template; theme overrides in `woocommerce/emails/`.
* No custom order statuses: revenue reports (WooCommerce, Revenue Splitter, Store Pulse) stay correct.

**Privacy**

* WordPress's personal data tools (Tools → Export / Erase Personal Data) include the withdrawal statements of an address. The eraser keeps them as the store's record of the consumer's statement (GDPR art. 17(3)(e)) and says so, unless the store removes personal data from orders on request in the WooCommerce settings: then it anonymises the name, email, reason and notes and keeps the rest.
* Suggested text for the privacy policy (Settings → Privacy).

**Safe by design**

* Test mode by default: the form, the buttons, the links and the checkout consent are visible to shop managers only until you switch to live.
* `define( 'EWD_DISABLE', true );` in wp-config.php stops every front-end hook.
* The form page is never cached (works with WP Rocket, LiteSpeed Cache and others). Steps travel in a signed token; nothing is written before the confirmation. Failed lookups are limited per IP (5 per 15 minutes, IP stored only as a hash).
* HPOS and the legacy order storage are both supported (CRUD only).
* Bilingual (Greek / English): the admin follows the Noxpress language choice, the form follows the page language (WPML, Polylang and TranslatePress included), each customer email is sent in the language the customer used.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

This plugin implements the technical requirements as we read them. It is not legal advice.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `easy-withdrawal` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open **Noxpress → EWD Settings**: press "Create a page with the shortcode" (or choose a page that holds `[nox_withdrawal]`), write the return instructions and check the period and the exclusions.
5. Put a link to the page in the site's menu or footer.
6. Test with an order while in test mode, then switch to **live**.

== Frequently Asked Questions ==

= I used another withdrawal plugin. =

Deactivate it and replace its shortcode on the withdrawal page with `[nox_withdrawal]` (or create a new page from the settings).

= Does a guest need an account? =

No. Guests enter the order number and the billing email, or follow the link in their order email.

= Does the plugin refund automatically? =

No. Version 1.0 opens WooCommerce's refund form pre-filled; you confirm the refund.

= What happens on uninstall? =

The settings, the email settings, the transients and the "personalised" flags are removed. The requests and the digital-content consent stay in the order meta: they are your record of what customers declared and agreed to, and they go away with their orders.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.3.9 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.3.8 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.3.7 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.3.6 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.3.5 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.3.4 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.3.3 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.3.2 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.3.1 =
* Accessibility (WCAG 2.1 AA, 1.4.3): secondary visitor text no longer uses opacity, which brought it under the 4.5:1 contrast ratio on light themes; it keeps its smaller size and the theme's text colour.

= 1.3.0 =
* Art. 3ζα of law 2251/1994 (Greek transposition of the EU withdrawal button, law 5317/2026): the default Greek label is now «Πατήστε εδώ για υπαναχώρηση», the wording of the law. A label you never changed («Υπαναχώρηση από τη σύμβαση εδώ») switches by itself; a label you wrote stays.
* The automatic link at the end of every page is on by default, so the function stays easy to find for the whole withdrawal period. Shops that saved it off keep it off.
* New warning in the admin (dashboard, plugins screen, plugin pages) when the shop is live, the automatic link is off and no menu links to the form page; it can be hidden by a user who added a link elsewhere.
* WordPress personal data exporter and eraser for the withdrawal statements, and suggested privacy policy text.

= 1.2.9 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.2.8 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.2.7 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.2.6 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.2.5 =
* Security hardening (NXS-29): CSV exports are written with an empty escape character, so a cell that ends in a backslash can no longer move data into the next column when the file is opened in a spreadsheet. Update recommended.

= 1.2.4 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.2.3 =
* Security hardening (NXS-24). Every guest order lookup counts toward the limit, per address and per typed e-mail and order number.

= 1.2.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.2.1 =
* Fix: the requests CSV passes every fputcsv() argument, so PHP 8.4 prints no deprecation notice into the file.

= 1.2.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.1.0 =
* New: the Noxpress hub tells you when the other update channel has a newer version (in practice, a newer beta while the site follows Stable), with a counter on the Noxpress menu.
* New: "Install beta" for a single plugin, without moving the whole suite to Beta, or "Switch everything to Beta". Every package is still checked with sha256 and its signature.
* New: "Hide for this version" per user; the notice comes back with a newer version.
* Changed: Noxpress Core 1.1.0.

= 1.0.0 =
* Initial release.
* Withdrawal form `[nox_withdrawal]` for customers and guests: order lookup, products and quantities, review with "Confirm withdrawal", receipt page.
* Immediate recording with date and time, receipt to the order's billing email, signed tokens between steps, rate limit, honeypot, no page cache.
* Links in My Account, customer order emails and the thank-you page; optional footer link.
* Withdrawal window from order creation until completion + delivery days + withdrawal days; virtual items from payment.
* Exclusions: personalised products, categories, products, digital content with checkout consent (classic and block checkout).
* Admin: request list with filters, search, paging and CSV; request detail with statuses, notes, history and refund pre-fill; order metabox and notes.
* WooCommerce emails: receipt, store notice, status change, each customer email in the customer's language.
* Test mode, EWD_DISABLE, HPOS compatible, Greek / English.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.0.4).
