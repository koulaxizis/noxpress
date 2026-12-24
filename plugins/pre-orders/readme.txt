=== Pre-Orders ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, pre-order, preorder, release date, coming soon
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.5
License: MIT
License URI: https://opensource.org/licenses/MIT

Pre-orders for WooCommerce products that are not released yet: a release date (or "Coming soon"), a badge and a "Pre-order" button, the date in the cart, on the order and in emails. On the release day the product becomes a normal product by itself.

== Description ==

**A pre-order is a normal product with a release date**

* Tick "Pre-order" on a simple product (General tab) or on any variation, and give a release date, or leave it empty for "Coming soon".
* Stock, prices, order statuses and payment are not changed: the product is sold as usual, with the pre-order shown around it. Out of stock products stay out of stock (the editor warns you).
* On the release date the product is a normal product again. This holds on every page view, so it is right even when WordPress's cron does not run.
* An optional text per product replaces the general one (`{date}` becomes the date).
* "Sale until release" fills WooCommerce's own sale dates, from today until the day before the release.
* Quick edit and bulk edit in the products list, a "Release" column and an "On pre-order" filter.

**In the store**

* A small "Pre-order" badge on product cards and on the product page (or only one of them, or none). Classic themes and block themes (from the Product Price block, so it never shows twice). Its colours follow the CSS variables `--por-badge-bg` and `--por-badge-fg`.
* The add to cart button says "Pre-order" (also in the Product Button block); on variable products it changes with the chosen variation.
* "Releases on 15/11/2026" or "Coming soon" as the availability text on the product page (also in the Stock Indicator block).
* Structured data: `availability` PreOrder and `availabilityStarts` on the product's Offer (WooCommerce's data, or Rank Math's when it prints the graph). Never a second graph.
* `[nox_preorders limit="12" columns="4"]` and the "Pre-orders" block: the products on pre-order with the theme's own product cards, the nearest release first.

**Cart, checkout and orders**

* Each pre-order line in the cart, mini-cart and checkout says "Pre-order: Releases on …" (classic pages and the Cart / Checkout blocks).
* A cart with pre-orders and available products: allowed with a note, allowed with a warning that suggests two orders, or not allowed (pre-orders in a separate order; this also holds in the Cart / Checkout blocks).
* At checkout the release date is saved on the order line as a readable row, so it shows in the admin, in emails, on the thank-you page and in My account, even without the plugin. Lines a shop manager adds by hand get it too.
* Orders list (HPOS and legacy): a "Pre-order" column with the date still waited for, and a "With pre-orders" filter.

**Release day and changed dates**

* At 00:01 of the release date an Action Scheduler job removes the pre-order from the product and saves it, so page caches (WP Rocket, LiteSpeed …), WooCommerce's caches and feeds see the change. It fires `por_released`.
* Then the open orders (processing, on hold) get a note, and optionally the "Released" email.
* When you change the date of a product with open pre-orders, the editor offers to update those orders with the new date, and optionally to send the "New release date" email. Done in the background, in batches.
* Both emails are WooCommerce emails (WooCommerce → Settings → Emails), off by default, in the store's email template, written in the plugin's text language.

**Plugin page**

* Upcoming releases: product, format (from Product Formats, when active), release date, open orders, units and revenue, a link to the orders of each product.
* A shipping list as CSV (all products or one): order, date, status, customer, email, phone, shipping address, product, SKU, units, amount, release. "Excel Greek" or "Standard" format.

**Works with the Noxpress suite**

* Shipping Notes: the release date feeds its delivery estimate (`shn_available_from`), so the estimate counts from the release day.
* Product Formats: the format column on the plugin page.

**Safe by design**

* Off by default, with a test mode that shows pre-orders to shop managers only.
* While another pre-order plugin is active, Pre-Orders stays in test mode, so the two never run together.
* `define( 'POR_DISABLE', true );` in wp-config.php stops every front-end hook; pre-order products then sell as normal products.
* No cookies, no external requests, no data about visitors. HPOS compatible.
* Editable Greek / English customer texts, own date format, settings export / import.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `por_get_release( $product )`: the pre-order of a product (`active`, `date` as `YYYY-MM-DD` or empty for "Coming soon", `text`, and `variations` for variable products), or `null`.
* `por_is_preorder` ( bool $on, WC_Product $product ): whether a simple product or a variation is on pre-order right now.
* `por_text` ( string $text, string $key, string $lang ): change any customer text.
* `por_released` ( int $product_id, string $date ): action on the release day, after the product became a normal product.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `pre-orders` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open a product, tick "Pre-order" in the General tab (or in a variation) and set the release date.
5. In **Noxpress → Pre-orders → Settings**, test with test mode, then switch to **live**.
6. Optional: turn on the "Released" and "New release date" emails in WooCommerce → Settings → Emails.

== Frequently Asked Questions ==

= Does the customer pay now? =

Yes. A pre-order is a normal order paid at checkout. Charging later, on the release day, needs a stored card at each payment gateway and is not part of the plugin.

= How do I limit the number of pre-orders? =

Use WooCommerce's stock management on the product: the plugin does not change stock.

= What happens if cron does not run? =

The store is still right: every page view checks the date. Only a page cache may keep the old page until it expires, and the "Released" emails wait for the next cron run.

= I use another pre-order plugin. How do I move? =

Activate Pre-Orders: it stays in test mode while the other plugin is active. Mark the products here, check them as a shop manager, then deactivate the other plugin. Its data is not changed or imported.

= What happens on uninstall? =

The settings, the products' pre-order data and the scheduled jobs are removed, and the products sell as normal products. The pre-order rows on past orders stay: they are part of the order record. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.2.5 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.2.4 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.2.3 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.2.2 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.2.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.2.0 =
* New: read-only ability `pre-orders/schedule` (WordPress 6.9+): products and variations on pre-order with their release date (or «tba») and last pre-order day, and those released in the last `days` days (default 365). orOS Connect 1.6.0 shows it to orOS (area «dates»).
* New: the release day job keeps the release date in the product meta `_por_released_on`, so a release stays known after the pre-order ends; putting the product on pre-order again removes it, uninstall deletes it.

= 1.1.11 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.1.10 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.1.9 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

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
* Fix: the pre-orders CSV passes every fputcsv() argument, so PHP 8.4 prints no deprecation notice into the file.

= 1.1.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.0.1 =
* Fixed: the placeholder of "Text for this product" shows the store's release text in the visitor language (it was always Greek).
* Changed: the "Format" column of Upcoming releases shows only when Product Formats is active.

= 1.0.0 =
* Initial release.
* Pre-order with a release date or "Coming soon" on simple products and variations, with an optional text per product; quick edit, bulk edit, list column and filter; "Sale until release".
* Badge, "Pre-order" button and availability text, for classic and block themes; PreOrder structured data (WooCommerce and Rank Math).
* Cart line note, three mixed-cart rules, release date saved on the order lines; orders list column and filter (HPOS and legacy).
* Release day job (Action Scheduler) with `por_released`; "Released" and "New release date" emails (off by default); background update of open orders when the date changes.
* Upcoming releases page with counts and CSV shipping list.
* `[nox_preorders]` and the "Pre-orders" block.
* Shipping Notes delivery estimate from the release date; Product Formats format column.
* Public function `por_get_release()`, filters `por_is_preorder` and `por_text`.
* Editable Greek / English texts, date format, settings export / import.
* Test mode, rival plugin rule, POR_DISABLE, HPOS compatible.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.11).
