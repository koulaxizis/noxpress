=== Product Formats ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, product formats, ebook, audiobook, linked products
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.7.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Link the products that are the same work in another format (print, e-book, audiobook, film, music) and show an "Available formats" block with label, price and link on each product page.

== Description ==

Many shops sell one work as separate products, one per format: a printed book, its e-book, its audiobook, the film. Product Formats joins them into a **work** and shows the other formats where a buyer looks for them, next to the price. The products stay separate, each with its own price, stock, SKU and page.

**Works**

* One work per product, with a format and an optional subtitle (for two products of the same format, e.g. two editions).
* Built-in formats: Print, E-book, Audiobook, Film, Music. Add your own (e.g. Vinyl) with Greek and English labels, turn formats off, and drag them into the order the block uses.
* A "Formats" tab in the product data panel: pick the work (autocomplete from the 3rd letter, a new name creates a work), the format and the subtitle; links to the other formats.
* A works screen with search and paging: edit members, add products, merge two works, delete a work (the products are not touched).
* Drafts can belong to a work; they show in the block only once published.

**Suggestions**

* A scan of the catalogue groups products with the same slug without a format suffix (`-ebook`, `-audiobook`, `-film`, `-music`… editable per format) or the same title without bracketed notes (accent and case insensitive).
* The format comes from the slug suffix, or from the product category set per format.
* Existing upsells between the products raise the confidence. Each suggestion can be edited, accepted or rejected; nothing changes before you accept.

**On the product page**

* The "Available formats" block with each format's label, price (WooCommerce's own price HTML, sale prices included) and link; the current format is marked; optional "Out of stock" note.
* Position: below the price, below the add to cart button, above the description tabs, or only through the `[nox_formats]` shortcode (`[nox_formats id="123"]` for another product). Works with classic themes (WooCommerce hooks, Astra's own hooks) and block themes (the product price, add to cart and details blocks).
* Optional line "Also: E-book · Audiobook" below the price in product lists.
* Theme-proof markup and CSS: no `ul / li`, colours and fonts from the theme.

**Upsells that did the job before**

* Hide them on the front end (no change to the products), or
* Clean them up for good: a preview lists what goes and what stays (upsells to other products are kept), the cleanup runs in batches with a progress bar, and a snapshot of every changed product allows a full restore.

**Book details (1.3.0)**

* Map the attributes your shop already has (pages, publication year, language, edition, series, binding) in the new "Books" tab; suggestions come from the attribute names.
* Schema: the book details go into the Product node the page already prints (WooCommerce, Search Signals or Rank Math, after Featured Creators), never a second node: `numberOfPages`, `datePublished`, `inLanguage`, `bookEdition`, `isPartOf` (BookSeries), `bookFormat` (Hardcover / Paperback from the binding, EBook, AudiobookFormat), `isbn` from the GTIN field, and `workExample` with the other formats of the work. Optionally marks print and e-book products as Book and audiobooks as Audiobook when no work type is set. Filter `pfm_book_schema`.
* "Publication details" table on the product page (format, ISBN, pages, year, binding, dimensions, language, edition, series; only filled rows), below the product meta, above the tabs, or with `[nox_book_details]`.
* "Pages from the description" tool: finds "176 pages" style phrases in descriptions, shows a preview, writes only the checked rows to a "Pages" attribute (never over an existing value), and undoes exactly what it wrote.

**Fixed book price (1.6.0)**

* Tab "Ενιαία τιμή", off by default: a book may not be sold below a share of the publisher's price for some months from its release. Greek defaults (law 4549/2018): at most −10 % for 18 months, a reprint at most −20 % for 12 months. Every number is a setting, for any country. Not legal advice.
* Release month and reprint month per product; without them the Pre-Orders date, the catalogue's date (Book Feed) or the publication year. Books without a date are listed.
* Safety net: the price shown, the cart (also with bundles and discount rules) and coupons never take a book in its window below the floor. Trade accounts, gift cards and non-books are not limited.
* Products list column and filter, warnings, one list of the offers that touch books in the window, notices and orOS Πίνακας signals when a window ends, abilities product-formats/fixed-price-status and fixed-price-set.

**Safe by design:** off until enabled; test mode shows the block to shop managers only; `define( 'PFM_DISABLE', true );` in wp-config.php stops every front-end hook. No database writes on visitor requests: the member list of each work is stored when a product is saved, and caches (WooCommerce, WP Rocket, LiteSpeed) are purged for every product of a work that changes.

* Public API for other plugins: `pfm_get_work( $product_id )` and the `pfm_formats` filter.
* Backup: export / import settings, formats and works as JSON (strictly validated; products are matched by ID and slug or SKU).
* Bilingual admin UI (Greek / English) following the Noxpress language choice, or the WordPress user locale. Front-end texts follow the site language.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `product-formats` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open **Noxpress → Formats → Suggestions**, press "Scan the catalogue", check the suggestions and accept them.
5. Check the formats tab (labels, order, slug suffixes, categories) if your shop uses other names.
6. Enable the block in **Noxpress → PFM Settings** (keep test mode on until you have checked the pages).
7. Optional: hide or clean up the upsells that linked the formats before (Upsells tab).

== Frequently Asked Questions ==

= Does it merge my products into one? =

No. Each format stays a separate product with its own price, stock and page. A work only links them.

= Where is the work stored? =

In a hidden product taxonomy (`pfm_work`, one term per work) and two product meta fields (`_pfm_format`, `_pfm_variant`). Nothing shows in the shop's URLs or menus.

= Which price does the block show? =

The product's own price HTML, as WooCommerce (and plugins that change it) prints it. A product without a price shows no price.

= What happens on uninstall? =

The plugin's options, works, product meta and transients are removed, including the upsell snapshots. **Upsells removed by the cleanup are not restored on uninstall**: restore them from the Upsells tab first if you want them back. Nothing else was ever changed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.7.0 =
* Fixed book price: new filter `noxpress_book_price_exempt( false, $product )`. Another plugin can exempt one cart line from the safety net (price floor and coupon cap) without touching the same book elsewhere. Revenue Splitter 1.34.0 uses it for author copies bought from the Author Portal at the author's price.

= 1.6.6 =
* Accessibility (Bible §14.48): secondary text that visitors see no longer fades with opacity. It keeps the theme's text colour and stands out by size or weight, so it stays above 4.5:1 contrast. WC tested up to 11.4 (tested with WooCommerce 11.4.1 on WordPress 7.2).

= 1.6.5 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.6.4 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.6.3 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.6.2 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.6.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.6.0 =
* New: tab "Ενιαία τιμή" (fixed book price, off by default). A book may not be sold below a share of the publisher's price (the regular price) for some months from its release. Greek defaults (law 4549/2018): at most −10 % for 18 months, a reprint at most −20 % for 12 months, a year only counts from January. Every number is a setting. Not legal advice.
* New: release month and reprint month in the product's "Formats" tab. Without a month: the Pre-Orders date, a date another plugin gives (Book Feed's catalogue), or the publication year.
* New: safety net (on with the section): the price and sale price shown, every cart line (also from Product Bundles and Discount Rules) and coupons never take a book in its window below the floor. Not limited: trade accounts, gift cards, non-books in a bundle, orders made by hand; a 100 % coupon (free copies) stays whole (setting).
* New: column and filter "Ενιαία τιμή" in the products list, a warning when a sale price is below the floor, the list "Offers that touch books in the window", a notice when a window ended, books without a date.
* New: filters noxpress_book_price_floor, noxpress_book_price_info, noxpress_book_price_window (answered) and noxpress_book_price_dates, noxpress_book_price_offers (gathered), for the other plugins. Attention items for the orOS Πίνακας (orOS Connect): books whose window ended in the last 30 days, sale prices below the floor.
* New: abilities product-formats/fixed-price-status (read) and product-formats/fixed-price-set (release months by id, SKU or ISBN, dry run by default).

= 1.5.0 =
* New: an issue of a periodical (attribute issn or pa_issn, or Rank Math's additionalProperty issn, with a valid ISSN check digit) gets the type PublicationIssue, its issue number from the product name ("τεύχος 4ο", "issue 4", "#4") and isPartOf a Periodical with the ISSN, when "add Book type" is on. Product and its offer stay. Filter pfm_issue_schema.

= 1.4.0 =
* Fix: the book schema writes GTIN and ISBN as digits only. Rank Math's gtin with hyphens (978-618-…) is replaced by gtin13 (or gtin8 / gtin12 / gtin14 by length) and isbn, the form Google reads.
* Fix: a product with an ISBN-13 but no format chosen also gets the Book type, when "add Book type" is on.
* New: "Products without a price as works" (unpriced, on by default). A product with no price and no offers (streaming music, audiobooks, films) is described as a work instead of a Product without offers, which Google reports as an error: MusicRecording (with isrcCode) when it has an ISRC, else CreativeWork. Shop-only properties are removed; filter pfm_unpriced_schema to change the result.

= 1.3.7 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.3.6 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.3.5 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.3.4 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.3.3 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.3.2 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.3.1 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.3.0 =
* New: book details (tab "Books"). Attribute mapping for pages, year, language, edition, series and binding; book properties in the existing Product schema node (no second node); "Publication details" table and `[nox_book_details]`; "Pages from the description" tool with preview, batches of 100 and undo. All off until enabled; test mode applies.
* New filter `pfm_book_schema( $node, $product )`.

= 1.2.4 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.2.3 =
* Security hardening (NXS-25). [nox_formats id=…] shows nothing for a draft, private or password-protected product the visitor may not see.

= 1.2.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.2.1 =
* Fix: with Fast Pages as the page cache, a change in a work or in the settings now clears the cached product pages (through the suite hook noxpress_purge_page_cache); before, only WP Rocket and LiteSpeed were cleared.
* Noxpress Core 1.2.5.

= 1.2.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.1.0 =
* New: the Noxpress hub tells you when the other update channel has a newer version (in practice, a newer beta while the site follows Stable), with a counter on the Noxpress menu.
* New: "Install beta" for a single plugin, without moving the whole suite to Beta, or "Switch everything to Beta". Every package is still checked with sha256 and its signature.
* New: "Hide for this version" per user; the notice comes back with a newer version.
* Changed: Noxpress Core 1.1.0.

= 1.0.0 =
* Initial release.
* Works: hidden taxonomy, one format and an optional subtitle per product, precomputed member list, cache purge for every product of a changed work.
* Formats: five built-in formats plus custom ones, Greek and English labels, slug suffixes and categories, drag-and-drop order.
* Suggestions from slugs, normalised titles and upsells, with confidence, editing, accept, reject and bulk accept.
* "Formats" tab in the product data panel and a works screen (search, edit, add, merge, delete).
* "Available formats" block with label, price and link: below the price, below add to cart, above the tabs, or by shortcode; classic themes, Astra hooks and block themes.
* Optional "Also: …" line in product lists; optional front-end hiding of upsells.
* Upsell cleanup with preview, batches, snapshots and restore.
* Test mode, PFM_DISABLE, backup / import, public API (`pfm_get_work`, `pfm_formats` filter).
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.0.3).
