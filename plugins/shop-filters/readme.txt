=== Shop Filters ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, product filters, layered navigation, attributes, classic themes
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.16
License: MIT
License URI: https://opensource.org/licenses/MIT

Lean WooCommerce product filters for classic themes: real category hierarchy, attribute filters with counts, a price slider, and value groups for messy attribute data.

== Description ==

Shop Filters is not another all-purpose filter plugin. It solves two things the usual ones do not:

* **Messy attribute data.** Imported attributes often have hundreds of values ("0-6M", "6 μηνών +", "12 μηνών-5 ετών", "Pink" and "Ροζ"…). Value groups put them under a few clean options (e.g. 88 ages in 6 ranges, 350 colours in 12) without touching the products: the filter shows the groups, the product page keeps showing the original value.
* **Themes that draw the product list with their own HTML.** Filtering changes WooCommerce's main product query, so it works with any theme that uses it, even when the theme prints its own product cards.

**Filters**

* **Category** with a real tree: open / close per parent, indent per level, any depth; each category links to its archive and keeps the other filters.
* **Attribute** (global attributes): list of options with product counts, OR inside a filter, AND between filters.
* **Price** with a two-handle slider and two number fields (WooCommerce's own `min_price` / `max_price`). No jQuery UI.
* Collapsible filters (open or closed by default), options without results hidden (or shown dimmed), active filters as removable tags, "Clear all".
* **Filter sets:** choose the filters and their order (drag and drop), and use a different set per product category (subcategories inherit it).

**Value groups**

* Groups per attribute; a value can belong to several groups (an age "0-12 years" fits every age range).
* Suggestions from ranges ("6-18M", "12 μηνών-5 ετών", "3 Ετών+" are read as months) and from keywords (accent and case insensitive: "grey, gray, γκρι, graphite"). Suggestions are shown in a matrix and applied only when you save.
* Values in no group: hidden from the filter, in an automatic "Other" group, or shown on their own. New values without a group are reported on the plugin page.
* Wrong values (e.g. a number in a brand attribute) can be ignored by the filter; the data stays as it is.

**Fast, clean, theme proof**

* Counts come from WooCommerce's attributes lookup table (kept up to date by WooCommerce on every product change), with the stock of each variation: "Pink" counts only products with a pink variation in stock. Without the table, product terms are used.
* No database writes on visitor requests; results are kept in the object cache when the site has one.
* Clean links that work without JavaScript and can be shared: `?shf_age=0-6m,1-3y`. Filter links are `rel="nofollow"`; filtered pages get `noindex, follow` and a canonical to the unfiltered page (works with Yoast SEO, Rank Math and Search Signals).
* Markup that survives theme rules: no `ul / li`, no checkbox inputs, no icon font; collapsible parts are `<details>`. One small CSS and one small JS file, only on product listing pages. No jQuery, no select2, no Font Awesome.
* Apply mode: immediate, with an "Apply" button, or immediate on desktop and with a button on narrow screens.

**Safe by design:** off until enabled; test mode shows the filters to shop managers only; `define( 'SHF_DISABLE', true );` in wp-config.php stops every front-end hook; products, terms and theme files are never changed.

* Classic widget "Noxpress: Φίλτρα" and shortcode `[shf_filters]` (optionally `set="set2"`).
* Backup: export / import settings, sets and groups as JSON (strictly validated).
* Bilingual admin UI (Greek / English) following the Noxpress language choice, or the WordPress user locale. Front-end texts follow the site language.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `shop-filters` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open **Noxpress → Shop Filters**: create a filter set, add the attribute filters and put them in order.
5. Optional: in the **Value groups** tab, create groups for attributes with many values, press "Suggest", check the matrix and save.
6. Add the widget "Noxpress: Φίλτρα" to the shop sidebar (Appearance → Widgets).
7. Enable the filters in **Noxpress → SHF Settings** (keep test mode on until you have checked the pages).

== Frequently Asked Questions ==

= Which attributes can be filtered? =

Global attributes (Products → Attributes). Attributes typed inside a single product are not shared terms and cannot be filtered.

= Do the groups change my products? =

No. Groups are stored in the plugin's own option and only change what the filter shows and how it queries. Product pages, attribute values and the WooCommerce data stay as they are.

= Does it work with AJAX? =

Version 1.0 loads the page for every change (with a jump to the product list). It needs no JavaScript and works with any theme that uses WooCommerce's main product query.

= Does it work with block themes? =

On block themes the widget and the shortcode work where a classic widget or a shortcode can be placed; WooCommerce's own filter blocks remain the native choice there.

= What happens on uninstall? =

The plugin's options (`shf_settings`, `shf_sets`, `shf_groups_*`, `widget_shf_filters`), its widgets in the sidebars and its transients are removed. Nothing else was ever changed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.3.16 =
* Accessibility (Bible §14.48): secondary text that visitors see no longer fades with opacity. It keeps the theme's text colour and stands out by size or weight, so it stays above 4.5:1 contrast. Checkbox borders are drawn at full strength (3:1). WC tested up to 11.4 (tested with WooCommerce 11.4.1 on WordPress 7.2).

= 1.3.15 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.3.14 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.3.13 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.3.12 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.3.11 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.3.10 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.3.9 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.3.8 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.3.7 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.3.6 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.3.5 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.3.4 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.3.3 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.3.2 =
* Search Signals: filtered listing pages get noindex, follow through its robots, and the plugin's own canonical tag is left out while Search Signals prints the SEO tags, so a page never has two.

= 1.3.1 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.3.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.2.0 =
* New: on a category page the category tree shows only that category's branch (its top-level category and the subcategories), so it matches what is listed. The shop page still shows the whole tree. Setting per category filter, «Only the category's branch», on by default.
* Fix: unticking «Counts» on a filter was not saved.

= 1.1.0 =
* New: the Noxpress hub tells you when the other update channel has a newer version (in practice, a newer beta while the site follows Stable), with a counter on the Noxpress menu.
* New: "Install beta" for a single plugin, without moving the whole suite to Beta, or "Switch everything to Beta". Every package is still checked with sha256 and its signature.
* New: "Hide for this version" per user; the notice comes back with a newer version.
* Changed: Noxpress Core 1.1.0.

= 1.0.0 =
* Initial release.
* Filters: category tree (any depth, open / close per parent), attributes with counts, price slider without jQuery UI; collapsible filters, hidden or dimmed empty options, active filter tags, "Clear all".
* Value groups per attribute, many-to-many, with suggestions from ranges and keywords, an ignore list and a choice for values in no group.
* Filter sets with drag-and-drop order and a set per product category.
* Counts from WooCommerce's attributes lookup table (stock per variation), fallback to product terms; object cache, no database writes on visitor requests.
* Clean links that work without JavaScript; noindex and canonical on filtered pages; nofollow filter links.
* Theme-proof markup and CSS; one small CSS and JS file, no external libraries.
* Apply mode (immediate, button, or button on narrow screens), test mode, SHF_DISABLE, backup / import, classic widget and shortcode.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.0.2).
