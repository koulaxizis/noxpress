=== Theme Patcher ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, theme compatibility, product cards, price labels, product badges
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.10.6
License: MIT
License URI: https://opensource.org/licenses/MIT

Fixes classic WooCommerce themes without a child theme and without touching theme files: product cards, texts, category tiles, theme settings, accessibility and price labels.

== Description ==

Many classic themes draw product cards, category tiles and texts with their own code. The price and the add-to-cart button go missing, English texts are hardcoded, settings are rewritten on every page view, full-size images slow the home page down. Theme Patcher fixes all of this at runtime, per theme, without a child theme and without editing a single theme file. Every feature has its own switch.

**Product cards**

* **Areas:** shop / categories / product search, related products, up-sells, cross-sells, and any theme file that runs its own product query (home page sections, template parts…). Each area is configured on its own.
* **Inject mode:** adds a slot inside the theme's own card, right after the element that holds the product title or image: sale badge, rating, price (with the old price struck through on sale) and add-to-cart button, each on or off. It uses WooCommerce's own loop templates, so taxes, variable / external / out-of-stock products and AJAX add to cart work as usual.
* **Sale badge:** the discount percentage for every product type; for variable products, the largest discount among the variations. The theme's own sale tag can be hidden so two badges never show.
* **Card hooks for other plugins:** prints what other plugins add to the standard card (colour swatches, wishlist buttons…) without duplicating WooCommerce's own price, rating and button.
* **Card title:** maximum number of lines and font size.
* **Card image size:** e.g. `woocommerce_thumbnail` instead of a full-size image.
* **Replace mode:** draws the area with WooCommerce's own template: standard cards with every hook. It also fixes theme templates with broken loops.
* **Standard cards are never touched:** cards that already fire WooCommerce's card hooks are detected and skipped.
* **Per-area styling:** price, button and badge colours, price colour on card hover, alignment, spacing and custom CSS, printed once in `<head>`.

**Texts and page**

* **Text table** "theme text → my text": exact replacements for the whole site, shop pages, the home page or product pages. The replacement can be your own text (simple HTML allowed, e.g. a footer link) or the WooCommerce page title (a fixed `<h1>Shop</h1>` becomes the right title). Hidden texts are covered too.
* **Remove elements:** e.g. the theme's credit link (`span.credit_link`) or empty boxes only (`span.product-sale-tag:empty`).
* **Same-tab links:** links to the site itself no longer open a new tab; external links keep theirs.
* **Alt text:** category images get the category name, media library images their alt text or title.
* **Accessible names:** icon-only links and buttons get an `aria-label` from their icon or address (Facebook, Instagram, cart, search, menu, next / previous, back to top…).
* **Page CSS** printed in `<head>`.

**Theme settings**

* **Settings guard:** page views can no longer write the theme's settings. Themes that call `set_theme_mod()` inside templates stop writing to the database on every view and stop overwriting what you saved in the Customizer. The Customizer and the admin are never blocked.
* **Fixed values** for settings the theme resets in its templates (e.g. a slider delay).
* **Local files:** theme lines that read the theme's own files over HTTP (`file_get_contents( get_template_directory_uri() … )`) read them from disk instead, so the site stops calling itself.
* The Theme tab lists the theme files that write settings or read files over HTTP.

**Categories**

* **Image fallback:** categories without an image show the image of one of their products (most recent or best selling). The choice is computed in the admin and when products or categories are saved, never on a page view; categories with their own image are never changed.
* **Category lists of the theme:** for theme files that print category tiles, choose which categories show and in what order, and hide empty ones.
* **Category image size:** a smaller image instead of the full-size file the theme prints.

**Checks**

* Warns on the Widgets screen when WooCommerce block filters are used in widget areas of a classic theme, and points to the classic filter widgets.

**Price labels**

* **Price 0:** "Free" (your own text, Greek and English) instead of 0,00 € on the product page, shop and category lists, related products, up-sells, cross-sells, widgets and the product blocks. A variable product changes only when all its variations cost 0; a sale price of 0 shows the text only.
* **Cart, mini cart and checkout:** the price and subtotal of each free line show the same text. The order subtotal and total stay numbers.
* **Products without a price** (they cannot be bought, e.g. music to listen to): a label where the price would be, per category ("Free listening", "Free viewing"…), with subcategories, the first matching rule winning, and a general text for the rest.
* **Language:** automatic (site language), Greek or English.
* Store-wide, with any theme (block themes too). Orders, emails, the thank-you page, My Account, invoices, product feeds and the price schema keep the real price. The Cart and Checkout blocks draw prices with JavaScript and keep 0,00 €; the Prices tab says so when they are in use.

**Sale badge**

* **Your own text** instead of WooCommerce's "Sale!" across the site: "Sale {percent}" becomes "Sale 20%". `{amount}` shows the money saved (e.g. €4.00), with or without tax as the store shows prices.
* **"Up to" text** for variable and grouped products whose discounts differ ("Up to 30%"); they always show their largest discount.
* **Fallback text** when there is no percentage or it is below a minimum you set, and an optional text for the product page.
* **Rounding:** down by default, so the badge never shows more than the real discount (20.5% → 20%), or to the nearest whole number.
* **Where:** shop and category lists, related products, the product page, the "Product Sale Badge" block (WooCommerce 10.0+, left alone when the block is set to show a percentage or an amount) and the cards Theme Patcher fixes. The theme's own badge element is kept; only its text changes. Themes that build their own badge without WooCommerce keep theirs.
* **Import from Customizer for WooCommerce** with one click; its `{percent}` means the same. Texts in Greek and English with the language of the price labels; developers can change a text with the `tp_sale_badge_text` filter.

**Product badges** (Badges tab, together with the sale badge)

* **New** for products published in the last 30 days (you set the days).
* **Last pieces** for products that manage stock, are in stock and have 1 up to a limit left (default: WooCommerce's low stock amount). Variable products count their variations. `{stock}` writes the quantity ("Only {stock} left").
* **Sold out** on cards and the product page.
* **Per tag or category:** up to 10 rules "tag / category → text" ("Award", "Signed copies"); a category covers its subcategories.
* **Per product:** a "My badge" field in the product's General tab.
* **At most 2 per product** by default (1–4), the sale badge included, in a fixed order: sale, my badge, tag / category, last pieces, new, sold out. Products with an active pre-order (Pre-Orders) never show "Last pieces" or "Sold out".
* **Where:** shop and category lists, related products, the product page, the Product Image and Product Image Gallery blocks of block themes, and Theme Patcher's card slot. Top left, top right or in a row; colours per badge, and CSS variables for themes. Display only: prices, carts, orders, emails, feeds and the schema never change. Developers can change the list with the `tp_badges` filter.

**Care & safety tab**

* **Product tab "Care and safety"** on the product page: care instructions, product safety, the manufacturer and the EU responsible person (GPSR), plus a link to your terms. It works with any theme that uses WooCommerce's product tabs (classic themes, block themes and accordion layouts alike).
* **Care profiles:** five ready profiles (clothing, hats, mugs, small accessories, home) with Greek texts you can edit, an optional English version, and your own profiles. Texts may use simple HTML and the placeholders `{product_name}`, `{material}` and `{method}`; a sentence whose placeholder has no value is left out.
* **Which profile:** chosen on the product, else by the product type attribute (e.g. `pa_eidos`), else by SKU prefix, else no tab. External, grouped and virtual products (e.g. e-books, music) and products no profile matches (e.g. books) get no tab unless a profile is set on the product; "None" on a product hides the tab.
* **Manufacturers and EU responsible person:** a list of manufacturers with address and contact, a manufacturer per shipping class (e.g. every product of the class "printful" is made by Printful), a default manufacturer per profile, and the person responsible in the EU. Empty sections are not shown.
* **Product box:** profile, manufacturer and an extra safety note per product, also in the REST API (`_tp_care_profile`, `_tp_care_manufacturer`, `_tp_care_note`).
* **Preview** by product ID (which profile, why, and the HTML), and `wp theme-patcher care resolve <id>` or `--all` in WP-CLI.
* Off until enabled, with its own switch; follows the Theme Patcher switch and test mode. Product data stays on uninstall unless you tick "delete" in Settings.

**Tools and safety**

* **Theme detector:** a code scan (comments ignored) lists template overrides and product loops of the active theme, with what each one is missing and a suggested mode.
* **Page probe:** open any page with the current settings applied for you only and see, per product loop, how many cards were found and fixed, plus every page-level change (texts, removed elements, names, images, blocked setting writes).
* **Safe by design:** off until enabled; test mode shows changes to shop managers only; settings are stored per theme (switching themes switches settings); areas are suspended automatically when the theme files they depend on change (e.g. after a theme update) until an admin confirms; any error leaves the theme's HTML untouched; no database writes on visitor requests; block themes are left alone (except the price labels); `define( 'TP_DISABLE', true );` in wp-config.php stops every front-end hook.
* **Backup:** export / import all settings as JSON (strictly validated).
* Bilingual admin UI (Greek / English) following the Noxpress language choice, or the WordPress user locale.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu with Revenue Splitter, Store Pulse and Smart Formatter.
* Noxpress hub: the "Noxpress" menu opens the Noxpress hub: one page for the whole suite with status, installed and available version, and update, install, activate, changelog and auto-update links.
* Updates: updates come from noxpress.tech (GitHub releases), not WordPress.org, through WordPress's own update screens. Stable or Beta channel (Stable by default, in the hub); every package is checked with sha256 and an Ed25519 signature before it is installed.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `theme-patcher` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open **Noxpress → Theme Patcher**: check the theme detector, set the mode of each area, then go through the Texts, Page, Theme settings and Categories tabs. Test with the page probe.
5. Enable Theme Patcher in **Noxpress → TP Settings** (keep test mode on until you have checked the pages).

== Frequently Asked Questions ==

= Does it change my theme files or settings? =

No. Theme Patcher works at runtime through WordPress and WooCommerce hooks. Theme files are only read (by the detector). Theme settings, categories and products are never written; fixed values and category images apply on the front end only.

= Inject or replace? =

Inject keeps the theme's card design and adds the missing parts. Replace gives you WooCommerce's standard cards (styled by the theme's WooCommerce CSS, if any) and is the right choice when the theme's template is broken. Files with their own product query have no WooCommerce template to fall back to, so they support inject only.

= The slot does not show up in a card. =

Run the page probe: the "Not placed" column counts cards where the closing element after the anchor was not found. Change the anchor (title / image) or the element (e.g. `</h3>`, `</a>`, `</div>`) of the area.

= A text is not replaced. =

The search is exact, against the page HTML: copy the text from the page source (View source), not from the screen. `&` is usually written `&amp;` in the HTML.

= An area is "suspended". =

The theme files of that area changed after you configured it (usually a theme update). Check the page with the probe and confirm on the Theme Patcher page to turn the area back on.

= The price label does not show up for visitors. =

Check that Theme Patcher is enabled and test mode is off (TP Settings), then clear the page cache (e.g. WP Rocket): cached pages keep the old price until they are rebuilt.

= Does "Free" change the price in Google results? =

No. The label is only text for visitors. The structured data (schema) keeps the real price: 0 for free products, which search engines show as free, and no offer for products without a price.

= What happens on uninstall? =

The plugin's own options (`tp_settings`, `tp_cat_images`, `tp_care`) and transients are removed. The care profile, manufacturer and note saved on products stay, unless "Delete the care details from the products when the plugin is deleted" is ticked in Settings. Nothing else was ever changed.

= The care tab does not show up. =

Check that the tab is on (Care tab), Theme Patcher is enabled and test mode is off. Use the Preview with the product ID to see which profile it gets and why, then clear the page cache (e.g. WP Rocket).

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.10.6 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.10.5 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.10.4 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.10.3 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.10.2 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.10.1 =
* Fix: Accessibility, "names" repair: the title of a cookie banner (CookieYes h3–h6) is given heading level 2, so it no longer breaks the page's heading order.

= 1.10.0 =
* New: Accessibility section (off by default; follows the plugin's test mode). Shop category cards lose an aria-label that hides their visible name (WCAG 2.5.3, label in name); counts and icons keep it with the visible text in front.
* New: the theme's quantity +/- links (javascript:void(0)) become keyboard buttons with role, tabindex, Enter / Space and a translated label; the theme's English screen-reader text is hidden.
* New: contrast repair for chosen selectors (default: stock text, footer, cookie banner). Text below 4.5:1 (3:1 for large text) is moved toward black or white until it passes; white or black text on its own coloured button moves the button colour instead; footer opacity below 1 is lifted. Runs after load, in idle time, at most 800 elements per area.

= 1.9.5 =
* PHP 8.6: loop keys use spl_object_id() instead of spl_object_hash(), which PHP 8.6 deprecates. No change in behaviour.

= 1.9.4 =
* Security hardening: a text-only text row stays text-only when an administrator saves the Texts tab, whatever line endings the browser sends; only new rows by users with the unfiltered_html capability may be raw.

= 1.9.3 =
* Security hardening: raw text rows written by anyone without the unfiltered_html capability, through any path, are kept as text only, as on the settings screen.
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.9.2 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.9.1 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.9.0 =
* Care & Safety (GPSR art. 19): the store-wide EU responsible person gets a postal address, shown between the name and the e-mail.
* Care & Safety: new line «Κωδικός προϊόντος» with the product's SKU and, when it differs, its GTIN / EAN / ISBN (WooCommerce 9.2+), so the product can be identified. On for new installs; stores that already saved Care & Safety settings switch it on in the tab's settings. The label is a visitor text (Greek and English).
* Admin warnings: profiles without a manufacturer, manufacturers without a postal or electronic address, an EU responsible person without an address or e-mail, and, in the product's side box and the preview, a product whose tab shows no manufacturer.

= 1.8.1 =
* Fix: settings (tp_settings) and Care & Safety (tp_care) stored as an array, as an option tool such as Site Bridge writes them, are now read instead of falling back to the defaults. The next save from the admin stores JSON again.

= 1.8.0 =
* New: «Scripts μετά τη συγκατάθεση cookies» (Settings). Listed script handles (default: MailerLite for WooCommerce, mailerlite-rewrite-universal / mailerlite-classic-universal) are printed inert and load only after the visitor accepts one of the chosen CookieYes categories (default functional or analytics), on page load from the cookieyes-consent cookie or right after the banner choice. Client side, so it works on cached pages. Off by default; follows the master switch and test mode.

= 1.7.4 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.7.3 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.7.2 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.7.1 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.7.0 =
* New: product badges for the whole store, in a new Badges tab: "New" (published in the last 30 days), "Last pieces" (stock from 1 up to a limit, WooCommerce's low stock amount by default, `{stock}` placeholder), "Sold out", up to 10 tag or category rules with your own text, and a "My badge" field per product. At most 2 per product by default (1–4), the sale badge included; top left, top right or in a row; colours per badge. Greek and English. Off until enabled.
* New: the badges show in classic shop lists and product pages, in the Product Image and Product Image Gallery blocks of block themes, and in Theme Patcher's card slot. In WooCommerce's blockified templates the classic hooks are taken off, so a badge never shows twice. On the product page a "top left" badge moves to the top right when the product is on sale, out of the way of the sale flash.
* New: products with an active pre-order (Pre-Orders) never show "Last pieces" or "Sold out".
* New: filter `tp_badges`. The badges are included in the settings backup; the per-product text (`_tp_badge`) stays after uninstall unless "delete on uninstall" is ticked.
* Changed: the sale badge settings moved from the Prices tab to the Badges tab (values unchanged).

= 1.6.3 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.6.2 =
* Security hardening (NXS-04). Update recommended. Text rows saved by an account without the unfiltered_html capability now change visible text only, without HTML; rows that are already stored keep working as before.

= 1.6.1 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.6.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.5.3 =
* Fixed: on the Prices tab the per-category labels table was wider than the panel at 1280 px; text fields and selects in settings tables now shrink with their column.

= 1.5.2 =
* Fixed: the sale badge showed one percent less on prices shown without tax (e.g. "Sale 24%" for 12.00 → 9.00 with 24% VAT, a 25% discount). Shop prices without tax are kept to 6 decimals, and rounding down caught that last digit.

= 1.5.1 =
* New: care tab, manufacturer by shipping class: products of a class get that manufacturer automatically (variations follow the parent). A manufacturer set on the product comes first, the profile's manufacturer last.

= 1.5.0 =
* New: sale badge text for the whole site (Prices tab): a template such as "Sale {percent}" with `{percent}` and `{amount}`, an "up to" text for variable and grouped products with different discounts, a fallback text, an optional product page text, a minimum percentage and rounding (down by default). Greek and English. Off until enabled.
* New: it covers WooCommerce's sale badge in classic themes (`woocommerce_sale_flash`), the Product Sale Badge block (`woocommerce_sale_badge_text`, WooCommerce 10.0+) and the badge of Theme Patcher's own card slot. The theme's badge element and classes are kept.
* New: one-click import of the sale texts of Customizer for WooCommerce, with a reminder while that plugin is still active.
* New: filter `tp_sale_badge_text`. The sale badge settings are included in the settings backup.

= 1.4.0 =
* New: "Care and safety" product tab (GPSR): care instructions, product safety, manufacturer, EU responsible person and a terms link, from care profiles chosen per product, by product type attribute or by SKU prefix. Off until enabled.
* New: Care tab in the settings: profiles with an editor and Greek / English texts, placeholders `{product_name}`, `{material}`, `{method}`, manufacturers, EU responsible person, visitor texts, terms link and anchor, link colour, preview, restore defaults.
* New: product box (profile, manufacturer, safety note); the three product fields are in the REST API for users who can edit the product.
* New: `wp theme-patcher care resolve <id>` and `--all` (read only).
* New: filters `tp_care_tab_title`, `tp_care_resolved_profile`, `tp_care_manufacturer`, `tp_care_tab_html`.
* New: the backup includes the care settings; Settings can delete the care data from products on uninstall (off by default).

= 1.3.0 =
* New: the Noxpress hub tells you when the other update channel has a newer version (in practice, a newer beta while the site follows Stable), with a counter on the Noxpress menu.
* New: "Install beta" for a single plugin, without moving the whole suite to Beta, or "Switch everything to Beta". Every package is still checked with sha256 and its signature.
* New: "Hide for this version" per user; the notice comes back with a newer version.
* Changed: Noxpress Core 1.1.0.

= 1.2.0 =
* New: price labels (Prices tab). Products with price 0 show "Free" (your own text) instead of 0,00 € on product pages, lists, related products, up-sells, cross-sells, widgets and product blocks, and on each cart, mini cart and checkout line. The order subtotal and total stay numbers.
* New: labels for products without a price, per product category (with subcategories, first matching rule wins), plus a general text for the rest.
* New: label texts in Greek and English, with the language chosen in the plugin (automatic from the site language, Greek or English). Developers can change a text with the `tp_price_label_text` filter.
* Price labels work on block themes too, follow the master switch, test mode and `TP_DISABLE`, run on the cart's AJAX requests, and never change orders, emails, invoices, feeds or the price schema. They are included in the settings backup.
* Changed: on block themes the Theme Patcher page shows the Prices tab (the only feature that applies there).
* New: Product Formats and Easy Withdrawal join the Noxpress suite: the hub lists them and can install them (Noxpress Core 1.0.4).
* Fix: uninstalling this plugin keeps the shared Noxpress data while Product Formats or Easy Withdrawal is still installed.

= 1.1.2 =
* New: Shop Filters joins the Noxpress suite: the hub lists it and can install it (Noxpress Core 1.0.2).
* Fix: uninstalling this plugin keeps the shared Noxpress data (update channel, hub notices) while Shop Filters is still installed.

= 1.1.1 =
* Fixed: the Theme Patcher admin pages now use the full width of the screen, like the other Noxpress plugins (they stopped at 1180px).
* Fix: the hub's "Changelog" link and "Install" button no longer end in "Plugin not found" when another plugin on the site overrides plugin details. The suite's own details are now applied last (Noxpress Core 1.0.1).
* Changed: the Noxpress hub page uses the full width of the screen (Noxpress Core 1.0.1).

= 1.1.0 =
* New: Noxpress hub. The "Noxpress" menu now opens one page for the whole suite: status, installed and available version, with update, install, activate, changelog and auto-update links (each shown only to users who may use it).
* New: updates without WordPress.org. WordPress shows Noxpress updates like any other, from noxpress.tech. Stable or Beta channel (Stable by default); every package is checked with sha256 and an Ed25519 signature before it is installed.
* New: `Update URI` header, so WordPress.org can never offer a different plugin with the same slug as an update.
* Changed: the shared "Noxpress" menu is created by Noxpress Core (bundled in every suite plugin, the newest copy loads), no longer by this plugin. It also works without WooCommerce, so updates keep arriving.
* Note: sites on an earlier version need this version installed by hand once; later versions arrive as updates.

= 1.0.0 =
* Initial release.
* Product cards: inject and replace modes per area (shop, related, up-sells, cross-sells, theme files with their own product query); sale badge for every product type; card hooks for other plugins; title lines and size; card image size; per-area styling.
* Texts and page: text table with scopes and HTML replacements, element removal (with `:empty`), same-tab internal links, alt texts, accessible names for icon-only links and buttons, page CSS.
* Theme settings: settings guard against writes from page views, fixed setting values, theme files read from disk instead of HTTP.
* Categories: image fallback from a product, category lists with chosen order, smaller category images.
* Checks: block filter widgets on classic themes.
* Theme detector, page probe with page-level counters, test mode, per-theme settings with automatic suspension on theme file changes, TP_DISABLE emergency switch, JSON backup, Greek / English admin.
