=== Product Bundles ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, product bundles, bundle discount, kits, gift sets
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.7
License: MIT
License URI: https://opensource.org/licenses/MIT

Product bundles for WooCommerce: a "Bundle" product type made of other products, each with its own stock, VAT and sales, and a bundle discount that your reports see as a discount.

== Description ==

**A bundle is its products**

* A new product type, "Bundle", with its own page, images, category and URL. Inside it you pick products (simple or a specific variation) with a quantity each.
* For a variable product you can leave the size to the customer: the bundle page shows a choice of the variations you tick.
* In the cart and in the order every product inside is its own line, with its own stock, VAT rate, weight and refunds, and the meta "Bundle: …". The bundle's lines are added, changed and removed together; their quantities are locked to the bundle.
* The bundle's own price, stock status ("Out of stock" when a product inside runs out) and weight come from the products inside, and are kept up to date in the background when their prices or stock change.

**The discount is a discount**

* Discount per bundle as a percentage of the separate price, or as a final price.
* Each line's subtotal is the product's normal price and its total is its share of the bundle price, like a coupon. WooCommerce, Revenue Splitter and Store Pulse see the products at their own price and the bundle saving as a discount, so sales per product, per beneficiary and per channel stay correct.
* Coupons skip bundle lines unless you allow them (a 100 % coupon always applies). From 1.3.1 a single coupon can be allowed on its own screen (Usage restriction → "Applies to the products of bundles too"), e.g. your own coupons for bookstore or wholesale orders.
* Optional limit of bundles to sell, "This bundle contains" list and "Separately … · You save …" line on the bundle page.

**Orders in the admin**

* A "Bundles" box on the order screen adds a bundle to a manual order, with its discount. Recalculating an order keeps the bundle discount.

**Turn an existing product into a bundle**

* Noxpress › Bundles › Convert turns a simple or variable product into a bundle in place: it keeps its id, URL, images, reviews and SEO. The products linked from its description are suggested as contents. A backup is written first and Undo restores the product as it was (a variable product's variations go to the trash and come back).

**Fixed book price (1.3.0)**

With Product Formats 1.6.0+, a bundle whose discount takes a book in its fixed price window below its floor gets a warning on its screen and is listed with the offers that touch such books; the cart sells that book at its floor. When every book of a bundle has left the window, the orOS Πίνακας gets a signal. Abilities product-bundles/get and product-bundles/discount-set (dry run by default, history of the previous value).

**Safe by design**

* Off by default, with a test mode in which only shop managers can buy bundles.
* While another bundles plugin is active (WooCommerce Product Bundles, WPC Product Bundles, Easy Product Bundles), live mode works as test mode.
* On deactivation every bundle becomes "Out of stock", so WooCommerce never sells it as a plain product; on activation they are rebuilt.
* `define( 'PBN_DISABLE', true );` in wp-config.php stops the sale of bundles and the bundle page form; orders that already hold bundle lines stay correct.
* Classic and block cart / checkout, HPOS compatible. No cookies, no external requests, no data about visitors.
* Editable Greek / English customer texts, export / import of the settings and the bundle definitions.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `pbn_get_item_bundle( $item )`: the bundle an order line came from (`bundle_id`, `name`, `group`, `bundles`, `per`, `separate`, `share`), or `null`.
* `pbn_text` ( string $text, string $key, string $lang ): change any customer text.
* Fires `noxpress_products_changed` after bundles are rebuilt.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `product-bundles` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Create a product and choose the type "Bundle", or convert an existing product in **Noxpress → Bundles → Convert**.
5. In **Noxpress → PB Settings**, test with test mode, then switch to **live**.

== Frequently Asked Questions ==

= Why does the cart show the products and not the bundle? =

Because each product keeps its own stock, VAT rate and sales. The lines carry "Bundle: …" and the customer cannot change their quantities or remove one of them alone; removing one removes the whole bundle.

= Does it work with block themes? =

Yes. The bundle form shows in the product page's "Add to Cart with Options" block (tested with Twenty Twenty-Five), and the Cart and Checkout blocks keep bundle lines together.

= What happens on uninstall? =

The settings, the derived data on bundles and the background jobs are removed. The bundle contents and discounts and the conversion backups stay, so a new install finds them, unless "Delete … when the plugin is deleted" is ticked. The bundle meta on order lines is order history and always stays. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.3.7 =
* Accessibility (Bible §14.48): secondary text that visitors see no longer fades with opacity. It keeps the theme's text colour and stands out by size or weight, so it stays above 4.5:1 contrast. WC tested up to 11.4 (tested with WooCommerce 11.4.1 on WordPress 7.2).

= 1.3.6 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.3.5 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.3.4 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.3.3 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.3.2 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.3.1 =
* New: "Applies to the products of bundles too" on the coupon screen (Usage restriction). With coupons set to "Do not apply", a ticked coupon still applies to bundle lines, in the cart, the Cart/Checkout blocks and when applied to an order in the admin. Stored as coupon meta _pbn_bundles; removed on uninstall only with "Delete … when the plugin is deleted".

= 1.3.0 =
* New: fixed book price (with Product Formats 1.6.0+). A warning on the bundle's screen when the discount takes a book in its window below its floor, the bundle in the list "Offers that touch books in the window", and an attention item for the orOS Πίνακας when every book of a bundle has left the window.
* New: abilities product-bundles/get (read) and product-bundles/discount-set (type and amount of a bundle's discount; dry run by default; the previous value goes to the bundle's history; refused when books would fall below their floor unless allow_below_floor).

= 1.2.3 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.2.2 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.2.1 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.2.0 =
* New setting «Ένδειξη έκπτωσης» (Settings → Bundle page, on by default). Off: a bundle shows only its own price everywhere (product page, shop lists, cart), with no struck-through value and no theme "Sale" badge, is_on_sale() is false and _regular_price = _price, for fixed book price laws (Greek law 4549/2018). The bundle price and the «Χωριστά … · Εξοικονομείς …» line stay as they are. Changing it rebuilds every bundle.

= 1.1.8 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.1.7 =
* The bundle page lists its products at the retail prices the bundle price comes from, for a trade account too (1.1.6 fixed the bundle and cart prices; the rows still showed trade prices).

= 1.1.6 =
* No wholesale on bundles: with Trade Accounts 1.8.3+, a bundle, its price and the lines of a bundle in the cart stay at the bundle's own price for a trade account too (before, the trade price replaced the bundle price on the lines and the bundle page counted the bundle discount on top of the trade price). The same products bought separately keep their trade price.

= 1.1.5 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.1.4 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.1.3 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.1.2 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.1.1 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.1.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.0.1 =
* Fixed: saving a bundle kept no record of the variations you ticked for a variable product, so the bundle page offered every variation of it. Bundles saved with 1.0.0 offer all variations until you tick them again and update the bundle.

= 1.0.0 =
* Initial release.
* Product type "Bundle" with simple products, variations and customer choice of variation.
* Every product inside as its own cart and order line, with locked quantities and the "Bundle" meta.
* Bundle discount as a % or as a final price, shown as a discount (line subtotal / total) in WooCommerce, Revenue Splitter and Store Pulse.
* Price, stock status and weight from the products inside, updated in the background (Action Scheduler).
* Coupon policy for bundle lines, limit of bundles to sell.
* "Bundles" box on the order screen; recalculation keeps the discount.
* Convert an existing product into a bundle, with backup and undo.
* Test mode, PBN_DISABLE, test mode while another bundles plugin is active, out of stock on deactivation.
* Classic and block cart / checkout, HPOS compatible.
* Editable Greek / English texts, export / import of settings and bundles.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.9).
