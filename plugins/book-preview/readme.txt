=== Book Preview ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, book preview, pdf, sample, ebook
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.13
License: MIT
License URI: https://opensource.org/licenses/MIT

Let visitors read a sample of a book on its product page. The server builds a separate PDF with only the pages you choose; the full PDF never reaches the browser.

== Description ==

Book shops sell PDFs, but a buyer wants to leaf through a few pages first. Book Preview adds a "Read a sample" button to the product page. It opens a viewer with only the pages you picked, then a "Keep reading" card with a buy button.

**The sample is a separate file**

* In the product's "Book Preview" box, pick the PDF (one of the product's downloadable files, a variation's, or any PDF in the media library) and the pages, e.g. `1-12, 20, 35-40`. Empty = the first pages from the settings.
* "Create sample" builds a new PDF on the server with those pages only, in `uploads/noxpress-previews/`, under a name nobody can guess. The box shows its pages, size, date and a link to open it.
* The sample is rebuilt in the background when the PDF or the pages change (WooCommerce's Action Scheduler, or WP-Cron).
* Whatever app laid out the book (InDesign, Affinity, Scribus, LibreOffice, LaTeX, Word...), the result is the same: a valid PDF with the chosen pages, their fonts and images, and nothing from the other pages. Images and fonts the chosen pages do not draw are left out, so a sample of 10 pages from a 300-page book stays small.

**The PDF engine**

* Pure PHP, no extension needed. Reads PDF 1.0 to 2.0: classic and compressed cross-reference tables (PDF 1.5+ object streams), incremental updates, linearized files; repairs a damaged cross-reference by scanning the file.
* When a PDF uses something the engine does not read, and qpdf or Ghostscript is installed on the server, they are tried automatically (can be turned off). The settings page shows what the server has.
* Encrypted PDFs (DRM) are refused with a clear message. Every failure says what to do in plain words.

**On the product page**

* The "Read a sample" button below the short description or below the add to cart button, or only through the `[book_preview]` shortcode (`[book_preview id="123"]` for another product, `label="..."` for another text) and the "Book sample" block.
* Works with classic themes (WooCommerce hooks, Astra's own hooks) and block themes (the product excerpt, summary and add to cart blocks). The button keeps the theme's own button style.
* The viewer: full screen, page counter, zoom, keyboard and screen reader friendly, pages drawn only as they scroll into view (light on phones). Close with Esc, the X or a click outside the pages.
* Optional "Keep reading" card after the last page, with the cover, price and a buy button (scrolls to the add to cart form on the product page, adds to cart elsewhere). Not shown for products that cannot be bought.
* Visitor texts (button, card title, buy button) are settings, in Greek and English; the language follows the site or is set by hand.
* PDF.js (Mozilla) is bundled and loaded only on the first click: nothing extra on pages where nobody opens a sample.

**Bulk creation**

* For a category (with or without its subcategories): the first N pages of every book with a PDF, optionally skipping the first K (cover, blank pages, copyright). Only those without a sample, those that also need rebuilding, or all.
* Runs in small batches with a progress bar; it can stop and continue.
* A samples screen lists every product with a PDF, its sample state and errors, with category and state filters.

**How many opened the sample**

* The product's "Book Preview" box shows how many times visitors opened the sample (last 30 days and in total). One count per product and page view; opens by shop staff and in test mode do not count; at most 120 counted opens per product per hour.
* Other plugins read the numbers with `bpv_get_opens( $product_id, $from, $to )` and `bpv_get_opens_by_month( $product_id, $from, $to )` (local days, `Y-m-d`). Revenue Splitter shows them to each creator in the Author Portal.

**Safe by design:** off until enabled; test mode shows the button to shop managers only; `define( 'BPV_DISABLE', true );` in wp-config.php stops every front-end hook and the counter. The only database write on a visitor request is the open counter (one option). Caches (WooCommerce, WP Rocket, LiteSpeed, W3 Total Cache) are purged for a product when its sample changes.

* Hooks: `bpv_text` filters each visitor text ( $text, $key, $lang ); `bpv_tool_path` sets the path of `qpdf` or `gs` when they are not in the server's PATH.
* Backup: export / import the settings as JSON.
* Bilingual admin UI (Greek / English) following the Noxpress language choice, or the WordPress user locale.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

== Privacy ==

No cookies, no tracking, no external calls: the viewer, its fonts and decoders are served from your own site. The visitor's browser downloads only the sample PDF. When a sample opens, the browser sends the product's id to your own site (admin-ajax) so the open is counted; only the number per product and day is stored, never an IP address, user agent or visitor id.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `book-preview` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open a book's product page in the admin, pick the PDF and pages in the "Book Preview" box and press "Create sample". Or use **Noxpress → Samples → Bulk creation** for a whole category.
5. Enable the button in **Noxpress → BP Settings** (keep test mode on until you have checked a few product pages).

== Frequently Asked Questions ==

= Can a visitor get the full book? =

Not through Book Preview: the viewer only ever loads the sample file, which contains nothing from the other pages. The sample itself can be saved by anyone who opens it, like any page on the web, so choose pages you are happy to give away.

Keep the full PDF as a "Downloadable file" of the product (WooCommerce stores those in a protected folder). A PDF in the media library has a public address; the box warns about it. On nginx, WooCommerce's protection of that folder needs a server rule; the box warns about that too.

= Which PDFs does it read? =

Any PDF that is not encrypted, from any layout app. If the engine cannot read one and qpdf or Ghostscript is on the server, they are used instead. A file that none can read gets a clear message in the box.

= How big will a sample be? =

About the share of the book's pages, plus the fonts. Print PDFs with high-resolution images make heavier samples; the box warns above a size you set (10 MB by default). An e-book export of the same book is a better source.

= Does it change my PDF or my products? =

No. The source PDF is only read. The plugin stores its choices in product meta (`_bpv_source`, `_bpv_pages`, `_bpv_hidden`) and the sample details in `_bpv_sample`.

= What happens on uninstall? =

Everything the plugin created is removed: its options, product meta, background jobs and the sample files in `uploads/noxpress-previews/` (the folder too, when nothing else is in it). Your PDFs are never touched.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.3.13 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.3.12 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.3.11 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.3.10 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.3.9 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.3.8 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.3.7 =
* PDF.js updated from 6.3.289 to 6.5.438 (Mozilla, legacy build), with its fonts, colour profile and image decoders. The viewer works as before; the new optional renderer worker is not used.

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
* New: optional own tab «Ξεφυλλίστε το βιβλίο» / "Leaf through the book" on every product with a visible sample (Settings → "Also in its own tab"), with its title in Greek and English. With the position "Only with the shortcode or the block" the tab holds the only button on the page. Key bpv_preview, priority 35, so Product Tabs can order, rename or hide it with the other tabs.

= 1.2.2 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.2.1 =
* Security hardening (NXS-07). Update recommended. The viewer opens, shows and links only http and https addresses.

= 1.2.0 =
* New: sample open counter. When a visitor opens a sample, the viewer sends the product's id once per page view to your own site; the number of opens per product and day is kept for two years (option bpv_opens, no IP or visitor data). Opens by shop staff and in test mode do not count, and at most 120 opens per product per hour are counted.
* New: the product's "Book Preview" box shows the opens of the last 30 days and in total.
* New: bpv_get_opens( $product_id, $from, $to ) and bpv_get_opens_by_month( $product_id, $from, $to ) for other plugins (Revenue Splitter's Author Portal reads them).

= 1.1.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.1.1 =
* Fix: with Fast Pages as the page cache, saving the settings or a sample now clears the cached product pages (through the suite hook noxpress_purge_page_cache); before, only WP Rocket, LiteSpeed and W3 Total Cache were cleared.
* Noxpress Core 1.2.5.

= 1.1.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.0.1 =
* Fixed: on a product on sale, the "Keep reading" card shows the old price struck through next to the sale price, as the shop does.

= 1.0.0 =
* Initial release.
* Own pure-PHP PDF engine (classic and compressed cross-references, object streams, incremental updates, repair), unused images and fonts left out; qpdf and Ghostscript as automatic fallbacks.
* Product box: PDF from downloadable files or the media library, page list with clear errors, create / delete, state, size and warnings.
* Background rebuild when the PDF or the pages change.
* Bulk creation per category with first N pages and skip K, in batches with a progress bar; samples screen with filters.
* "Read a sample" button below the short description, below add to cart, by shortcode or block; classic themes, Astra hooks and block themes.
* Full-screen PDF.js viewer (bundled, loaded on the first click) with lazy pages, zoom and an optional "Keep reading" card.
* Greek and English visitor texts, test mode, BPV_DISABLE, backup / import, server check.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.2).
