=== Home Sections ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, products shortcode, homepage, book trailer, page css
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.5.6
License: MIT
License URI: https://opensource.org/licenses/MIT

Smarter WooCommerce [products] shortcodes for your homepage and any page, plus [hs_video]: the newest book trailer or presentation from your products' video tabs, [hs_stats]: live store counters, and the page code: your homepage's CSS and JS kept outside its content.

== Description ==

WooCommerce's `[products]` shortcode is the easiest way to build homepage sections ("New books", "Latest T-shirt"), but it cannot leave out a category, pre-orders or the product a hero banner already shows. Home Sections adds that through the shortcode's own `class` attribute, so your pages stay plain shortcodes.

**Built-in markers (no setup)**

* `hs-exclude-{ID}`: leave out a product (repeatable), e.g. the one the hero already shows.
* `hs-exclude-cat-{slug}`: leave out a product category and its subcategories (repeatable).
* `hs-no-preorders`: leave out pre-orders (PRENA and Pre-Orders out of the box; filter `hms_preorder_meta` for others).
* `hs-title-{word}`: keep only products whose title contains the word, ignoring case (`hs-title-t-shirt` finds "T-Shirt").

Example:

`[products limit="4" orderby="date" order="DESC" class="hs-no-preorders hs-exclude-cat-magazines hs-exclude-123"]`

**Presets**

* A preset is a marker with a name of your own (`home-new-books`) that combines conditions: categories to leave out, no pre-orders, a phrase the title must contain (spaces allowed), product IDs to leave out.
* Change the preset once and every section that uses it follows.

**Alias prefix**

* An optional second prefix for the built-in markers. With `glk`, `glk-exclude-123` works like `hs-exclude-123`, so pages that already use such classes need no change.

**Page code: CSS and JS outside the page content**

* A homepage built with Custom HTML blocks often keeps its `<style>` and `<script>` inline. Only a user with the unfiltered HTML capability can then save it: any other editor, the REST API or a remote tool (such as Site Bridge) runs WordPress's filter, which strips the tags and leaves their code as visible text.
* Home Sections keeps that CSS and JS in its own setting and prints it on that one page only (by default the front page): CSS in the head after the theme's styles, JS in the footer. The page content becomes plain blocks that every save keeps.
* "Move from the page" copies the page's inline blocks in one click, without changing the page, and turns on test mode: shop managers see the page with the new code, visitors see it as before. While the same blocks are still in the page they are left out of the output, so nothing runs twice. Then remove them from the page and switch to "On for everyone".
* Only a user with unfiltered HTML changes the code (typed or moved); no REST route or ability writes it. Scripts with `src`, JSON-LD, modules and a script that builds an iframe from a `data-` attribute stay in the page.
* Click-to-load players without `onclick`: `<button type="button" data-hs-embed="https://open.spotify.com/embed/…" data-kind="spotify" data-title="…" data-target="parent">`. The player loads only after the click, from an allowlisted https host (YouTube, Vimeo, Spotify; filter `hms_embed_hosts`).
* Abilities (WordPress 6.9+): `home-sections/front-assets` (status) and `home-sections/front-assets-mode` (off / test / live).

**Homepage video: [hs_video]**

* Shows the newest published, visible product that has a video in its tab: from Product Tabs (the "Trailer" or "Presentation" video role) when it is active, else from Custom Product Tabs for WooCommerce (meta `wb_custom_tabs`), the trailer tab (position 30) or the presentation tab (position 31). A new trailer reaches the homepage without editing the page.
* The video ID comes from `[wb_cpt_youtube_embed_shortcode video_id="…"]` in the tab, or from a `youtube.com/watch?v=…`, `youtu.be/…` or `/embed/…` URL.
* `[hs_video type="trailer"]` or `[hs_video type="presentation"]`. Optional: `id="123"` (a specific product), `exclude="1,2"`, `category="slug,slug"`, `preorders="no"` (leave pre-orders out), `heading="…"` (empty = no heading).
* Prints a heading, a poster button and a line with the product name, its authors and a link. No iframe is printed: a small script, loaded only on pages with the shortcode, swaps the poster for the YouTube player (youtube-nocookie.com) on click, and it works next to a page script that already does the same.
* Nothing found: nothing is printed.
* The texts (headings, link, player names) are store settings in Greek and English, with an automatic, Greek or English choice.
* The pick is cached for 12 hours in one transient and refreshed whenever a product or its tabs change.

**Store counters: [hs_stats]**

* Three counters for the end of a homepage: available products (published, visible, in stock or on backorder; a variable product counts once), completed orders, and the distinct customers who placed them (customer account, or billing e-mail for guests).
* `[hs_stats]`, or `show="orders,buyers"` for a subset in your order, `heading="…"` for an H2 above, `class="…"` for extra classes.
* Counted in the background (Action Scheduler of WooCommerce, WP-Cron without it) one minute after an order is completed or leaves "completed", a product is published or unpublished, or a stock status changes; a bulk edit gives one count. A recurring count every 12 hours catches the rest. The page view only reads one stored option.
* Live: the numbers are in the HTML (they work without JavaScript), and a small script, loaded only where the shortcode rendered, asks the read-only route `GET /wp-json/home-sections/v1/stats` for the current ones, so a page held by a page cache still shows the latest numbers. It counts them up from 0 the first time they come into view (not with reduced motion).
* Each counter has a prefix, a label and a rounding step as store settings in Greek and English: "Over 600 completed orders" for 605 with step 10.
* Category groups (1.3.0): name groups of product categories ("printed": adult, teen and children's books and magazines) and show their available products with `show="groups"`, in a smaller row with `size="small"`: `[hs_stats show="groups" size="small"]` right under `[hs_stats]`.
* The settings page shows the stored counts, the time of the last count and a "Count now" button.

**Shortcode test**

* Paste a `[products …]` shortcode in the settings page to see which products it returns and how each of its classes is read (a typo shows up as a plain CSS class), or an `[hs_video …]` shortcode to see which product and video it picks and the markup it prints.

**Safe by design**

* Nothing changes after activation: a marker acts only where a shortcode carries it, and shortcodes without one give exactly the same output.
* Nothing is written to products: the markers apply when the page loads. Deactivate the plugin and the sections list what they listed before.
* Works with WooCommerce's shortcode cache: each section keeps its own cached results.
* `define( 'HMS_DISABLE', true );` in wp-config.php stops every marker, [hs_video] and [hs_stats].
* Clears the page cache of WP Rocket, LiteSpeed Cache, W3 Total Cache and WP Super Cache when you save.
* No cookies, no external requests from the server, no visitor data. [hs_stats] publishes only totals, never an order or a customer. The YouTube player and its thumbnails load from YouTube's servers, the player only after a click. HPOS compatible.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* Filter `hms_preorder_meta` ( array $meta ): the meta keys that mark a pre-order, as meta key => value. Default: `_simple_preorder` => `yes` (PRENA) and `_por_on` => `yes` (Pre-Orders).
* Filter `hms_video_source` ( array $source ): `meta_key` (default `wb_custom_tabs`) and `positions`, the tab position per type (default `trailer` => 30, `presentation` => 31).
* Filter `hms_video_classes` ( array $classes ): CSS classes of the [hs_video] output: `heading` (default `wp-block-heading glk-h`), `button` (`glk-yt`), `play` (`glk-yt-play`), `meta` (`glk-yt-meta`).
* Filter `hms_video_people_taxonomy` ( string $taxonomy ): the taxonomy whose terms follow the product name (default `pa_syggrafeis`; empty for none).
* Filter `hms_video_text` ( string $text, string $key, string $lang ): every visitor text of [hs_video].
* Filter `hms_video_script` ( bool $load ): false skips the plugin's click-to-load script when the page ships its own.
* Filter `hms_stats_text` ( string $text, string $key, string $part, string $lang ): every visitor text of [hs_stats] (`$part` is `prefix` or `label`; key `section` is the section's name, a group's key is `cat-{key}`).
* Filters `hms_stats_style` and `hms_stats_script` ( bool $load ): false skips the stylesheet or the live / count-up script of [hs_stats].
* REST `GET /wp-json/home-sections/v1/stats`: `{"products":…,"orders":…,"buyers":…}`, the numbers as shown (rounding applied), read-only and not cached; 404 before the first count.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `home-sections` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New, or from the Noxpress hub).
3. Activate the plugin.
4. Add marker classes to the `class` attribute of your `[products]` shortcodes, or create presets in **Noxpress → Home sections**.

== Frequently Asked Questions ==

= Does it work with the Product Collection block? =

Not in 1.0.0: only the `[products]` shortcode (and its `class` attribute).

= Which pre-order plugins are recognised? =

PRENA ("Pre-Orders for WooCommerce", meta `_simple_preorder`) and Pre-Orders from the Noxpress suite (meta `_por_on`). Add others with the `hms_preorder_meta` filter.

= Does the title marker care about accents or case? =

It uses the database's own comparison, which ignores case under the usual collations. Accents depend on the collation.

= Does [hs_video] need Custom Product Tabs for WooCommerce? =

No. Since 1.4.5 it reads Product Tabs first (the video tabs with the role "Trailer" or "Presentation"), and that plugin's tab meta only for products not imported yet. For another source, point the `hms_video_source` filter at a meta key that holds the same list of tabs.

= Why did [hs_video] pick a pre-order? =

It picks the newest product. Add `preorders="no"`, `exclude="ID"`, or `id="ID"` for a fixed product, and check the result with the shortcode test.

= What happens on uninstall? =

The settings, the page code, the stored counts, the background actions and the transients are removed. Shortcodes keep their classes and simply list products without the markers. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.5.6 =
* Accessibility (Bible §14.48): secondary text that visitors see no longer fades with opacity. It keeps the theme's text colour and stands out by size or weight, so it stays above 4.5:1 contrast. WC tested up to 11.4 (tested with WooCommerce 11.4.1 on WordPress 7.2).

= 1.5.5 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.5.4 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.5.3 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.5.2 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.5.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.5.0 =
* New: page code. The CSS and JS of one page (by default the front page) are kept in a Home Sections setting and printed on that page only, so the page content is plain blocks that an editor, the REST API or a tool without unfiltered HTML can save without breaking it. One-click move from the page's inline `<style>` / `<script>` blocks, test mode for shop managers, the moved blocks left out of the output while the page still holds them. Only users with unfiltered HTML change the code.
* New: click-to-load players without inline `onclick`, with `data-hs-embed` on any button (`data-kind`, `data-title`, `data-target="parent"`); the [hs_video] player loads only https URLs of allowlisted hosts (filter `hms_embed_hosts`).
* New abilities: `home-sections/front-assets` and `home-sections/front-assets-mode`.

= 1.4.12 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.4.11 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.4.10 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.4.9 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.4.8 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.4.7 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.4.6 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.4.5 =
* New: [hs_video] reads the trailer and presentation videos from Product Tabs (ptb_get_video()) when it is active, and from Custom Product Tabs for WooCommerce for products not imported yet, so the homepage keeps its video before, during and after the switch. The bridge shortcode of Product Tabs keeps old [wb_cpt_youtube_embed_shortcode] content working too.

= 1.4.4 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.4.3 =
* Security hardening (NXS-22). The stats REST route gives only the counters a [hs_stats] on the site shows.

= 1.4.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.4.1 =
* Fix: with Fast Pages as the page cache, saving a preset or the settings now clears the cached pages too (through the suite hook noxpress_purge_page_cache), and the notice names Fast Pages.
* Noxpress Core 1.2.5.

= 1.4.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.3.0 =
* New: category groups for [hs_stats]. Each group (key, product categories with their subcategories, label in Greek and English) counts the available products in it, each product once, as an exact number. Up to 12 groups, set on the settings page.
* New: show="groups" (every group, in the order of the settings) or a group key, mixed freely with products, orders and buyers.
* New: size="small", a smaller centred row that sits right under the store counters.
* Groups are counted with the other counters (one minute after a change, every 12 hours) and also when a published product's categories change, a product category is created, edited or deleted, or the groups are saved (counted at once).
* The REST route also returns the groups, as cat-{key}.
* Store counters, [products] markers and [hs_video] unchanged.

= 1.2.0 =
* New: [hs_stats] shortcode, store counters for available products, completed orders and distinct buyers, with show, heading and class attributes.
* Counted in the background (Action Scheduler, WP-Cron fallback) one minute after a relevant order, product or stock change, and every 12 hours; stored in one option (hms_stats_data, not autoloaded).
* Read-only REST route GET /home-sections/v1/stats and a small script that refreshes the numbers on cached pages and counts them up from 0 when they come into view (respects prefers-reduced-motion).
* Prefix, label and rounding step per counter as visitor settings in Greek and English; small scoped stylesheet.
* Settings page: stored counts, last count time and a "Count now" button.
* Filters hms_stats_text, hms_stats_style, hms_stats_script.
* [products] markers and [hs_video] unchanged.

= 1.1.0 =
* New: [hs_video] shortcode, the newest book trailer (tab position 30) or book presentation (position 31) from the products' video tabs (Custom Product Tabs for WooCommerce), with id, exclude, category, preorders and heading attributes.
* Poster markup only, no server-side iframe; a small click-to-load script (youtube-nocookie.com) loads only where the shortcode rendered and coexists with a page script that does the same.
* Visitor texts as settings in Greek and English, with an automatic, Greek or English choice.
* One 12-hour transient for the picks, cleared when a product or its tabs change.
* Shortcode test accepts [hs_video …]: the product, the video and the markup.
* Filters hms_video_source, hms_video_classes, hms_video_people_taxonomy, hms_video_text, hms_video_script.
* [products] markers unchanged: pages give byte-identical output.

= 1.0.0 =
* Initial release.
* Built-in markers for the [products] shortcode: hs-exclude-{ID}, hs-exclude-cat-{slug}, hs-no-preorders (PRENA and Pre-Orders), hs-title-{word}.
* Presets: named markers that combine categories to leave out, no pre-orders, a title phrase and product IDs.
* Optional alias prefix for the built-in markers.
* Shortcode test on the settings page: the products a shortcode returns and how each class is read.
* HMS_DISABLE, page cache clearing on save, clean uninstall.
