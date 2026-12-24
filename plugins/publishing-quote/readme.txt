=== Publishing Quote ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: publishing, quote, calculator, books, authors
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.17
License: MIT
License URI: https://opensource.org/licenses/MIT

A publishing cost calculator for prospective authors. The visitor sees the amount of each service and a total; your rates stay on the server.

== Description ==

For publishers, self-publishing services and print shops. The visitor picks what their book needs and gets a quote on the spot. With «I'm interested» they leave their contact details and the request reaches you, with what they chose and what they saw. The offer goes out only when you send it.

**What the visitor picks**

* Book size (e.g. 14×21, 17×24), manuscript pages (A4) or words, or the book pages when the text is already typeset.
* Editing, with the kinds you define (e.g. proofreading, language editing, full editing).
* Cover design (with an extra for hardcover).
* Interior illustration: number of drawings, black and white or colour, with discount tiers.
* Printing: print run, body paper, black and white or colour pages, binding (with page limits and hardcover), cover finishes (one basic, e.g. lamination, plus add-ons, e.g. flaps), with print run tiers.
* Extras you define: fixed (e.g. book presentation, ISBN, e-book), per item (e.g. t-shirts), per copy of the print run (e.g. bookmarks), per word (e.g. translation), or «on request» without an amount (e.g. ad campaign, shipping, bookstore distribution).

**What the visitor sees**

* One line per service with its final amount, and the total. Never the rates, the formula or a breakdown.
* Typesetting as «Included»: its cost is spread inside the services you choose, so the total is always the sum of the lines.
* An estimate of the book pages from the words and the size, rounded up to whole signatures.
* Prices with VAT (for individuals) or without VAT and the VAT per rate at the end (for businesses), a per-copy price when printing, and a «valid until» date.

**Your rates stay yours**

* The calculation runs only on the server. The page holds the option labels; the browser sends the choices and gets back formatted amounts.
* Every line is rounded on its own to a step you set (e.g. to the euro or to five euros), up or to the nearest, which also makes it harder to work the rates out by trying values.
* Minimum charges per service, VAT per service or per extra.

**Requests**

* «I'm interested» opens a short form (name, email, phone, book title, message, consent) with a hidden field against bots, a per-visitor limit and a guard against double sends.
* Every request comes to you by email (reply goes straight to the visitor) and is kept in Noxpress → Publishing Quote → Requests, with states (new, in contact, in orOS, closed), notes and CSV export.
* The visitor gets a «we got your request» email without amounts (optional).
* Requests are deleted after the months you set (24 by default), with the WordPress personal data exporter and eraser.

**Safe by design**

* Works on any WordPress site, with or without WooCommerce (with it, the currency and the number format come from the shop).
* Test mode by default: only managers see the calculator until you switch to live.
* `define( 'PBQ_DISABLE', true );` in wp-config.php stops the calculator, the REST routes and the form.
* Works without JavaScript too (the form posts and the page shows the result) and with page caches (the quote comes from the REST route, never from the cached page).
* A test bench in the admin with the full breakdown the visitor never sees.
* Greek and English texts for the visitor, every one editable; language automatic from the site or fixed.
* Suggested text for your privacy policy (Settings → Privacy). Settings export / import.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* REST: `POST /wp-json/pbq/v1/quote` ( { q: choices, lang } → amounts per service and total, without breakdown ) and `POST /wp-json/pbq/v1/request`.
* `pbq_get_request( $id )`, `pbq_get_requests( $args )`, `pbq_set_request_state( $id, $state, $note )`: the requests for other plugins (e.g. orOS Connect).
* `pbq_request_created` action ( int $id, array $request ) and `pbq_request_state` action ( int $id, string $state, string $old ).
* `pbq_text` filter ( string $text, string $key, string $lang ): change a visitor text.

== Installation ==

1. Upload the `publishing-quote` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
2. Activate the plugin and open **Noxpress → Publishing Quote**.
3. In **Services**, set the prices of editing, cover, illustration, printing and the hidden typesetting. In **Templates**, the sizes, papers, bindings and finishes. In **Extras**, switch on the extras you offer and set their prices.
4. Check the amounts in **Test**, where you see the full breakdown.
5. Add the «Publishing quote» block, the `[publishing_quote]` shortcode or the widget to a page; check it as a manager, then switch the mode to live.

== Frequently Asked Questions ==

= Can a visitor see my rates in the page source? =

No. The page has the option names only. The amounts come from the server already rounded, one per service.

= Where does the typesetting cost go? =

Into the services, in proportion to their amounts (or into one service you choose). The visitor sees «Typesetting: Included».

= What happens on uninstall? =

The settings, the transients and the cleanup event are removed. The requests stay, as your business record, unless you tick «Delete the requests on uninstall» in General. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.1.17 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.1.16 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.1.15 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.1.14 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.1.13 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.1.12 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.1.11 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.1.10 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.1.9 =
* Accessibility (WCAG 2.1 AA, 1.4.3): secondary visitor text no longer uses opacity, which brought it under the 4.5:1 contrast ratio on light themes; it keeps its smaller size and the theme's text colour.

= 1.1.8 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.1.7 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.1.6 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.1.5 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.1.4 =
* Security hardening (NXS-29): CSV exports are written with an empty escape character, so a cell that ends in a backslash can no longer move data into the next column when the file is opened in a spreadsheet. Update recommended.

= 1.1.3 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.1.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.1.1 =
* Fix: the requests CSV passes every fputcsv() argument, so PHP 8.4 prints no deprecation notice into the file.

= 1.1.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.0.0 =
* Initial release.
* Server-side quote for editing, cover design, illustration, printing and extras (fixed, per item, per copy, per word, on request), with sizes, papers, bindings and finishes as templates, tiers, minimums, VAT per service and rounding per line.
* Hidden typesetting fee spread inside the services and shown as «Included»; prices with or without VAT; per-copy price and validity date.
* Block, shortcode and widget; works without JavaScript and with page caches.
* «I'm interested» requests with email to the owner, acknowledgement to the visitor, states, notes, CSV export, retention, privacy exporter and eraser, and an API for other plugins.
* Test / live / off mode, PBQ_DISABLE, test bench with the full breakdown, editable Greek and English texts, settings export / import.
* Works without WooCommerce. Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.10).
