=== Wish Shelf ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, wishlist, wish list, save for later, favorites
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.18
License: MIT
License URI: https://opensource.org/licenses/MIT

A wishlist for WooCommerce: a heart on shop cards and product pages, guest lists without cookies, named lists, price-drop and back-in-stock emails, add all to cart, share links, a My Account tab and a report of what customers want.

== Description ==

**The heart**

* On shop, category and related-product cards (before or after the add-to-cart button, or over the image) and on the product page (before or after the add-to-cart form). Heart and text, heart only or text only.
* Classic and block themes: next to the "Product Button", "Product Image" and "Add to Cart" blocks, plus a "Wishlist button" block and `[nox_wishlist_button]` for anywhere else.
* On variable products the product page saves the variation the customer chose.
* A small notice after the click, with a "View wishlist" link.
* The button's HTML is the same for every visitor, so page caches keep working: the browser sets its state.

**Guests without cookies**

* A guest's list lives only in their browser (localStorage). Nothing is stored on the server and no cookie is set.
* When the guest signs in, the browser list joins their account list and is emptied from the browser.
* Or ask guests to sign in first.

**The list**

* A list page (`[nox_wishlist]` or the "Wishlist" block; one click creates it) and a "Wishlist" tab in My Account.
* Table (image, price, availability, date added, quantity, add to cart, remove; each column optional) or the theme's own product cards.
* "The price dropped by …" for signed-in customers.
* Add to cart per row, "Add all to cart", "Add selected to cart", "Empty wishlist". Products that need options open their page.
* Optionally remove products from the list once they go to the cart.
* A counter in a theme menu, as a block or with `[nox_wishlist_count]`.

**Named lists**

* Signed-in customers make named lists ("Gifts", "For me"), up to 10, besides their main list. Off by default.
* Tabs on the list page; create, rename and delete a list; "Move" a product to another list. Every form works without JavaScript.
* The heart puts a product in the main list and is on while the product is in any list. Each list has its own share link.

**Email alerts**

* "The price dropped" (at least the % you set, 5 % by default) and "Back in stock", for signed-in customers who tick the box under their list.
* One WooCommerce email ("Wishlist: price drop or back in stock", off by default), with the store's email template and a template the theme can override.
* Checked once a day in the background (Action Scheduler), one email per customer with all the news; the same news is never sent twice. Every email has a stop link that works without signing in.

**Sharing**

* Guests share a link with the products in the address. Signed-in customers create a private link with a random key, and can replace or stop it. The customer's name never shows.
* Copy link and the device's own share menu. No social network scripts. Shared pages are noindex.

**What customers want**

* A report of the products most often in lists, with stock, price and how many order lines were bought from a list; CSV export (Excel Greek or standard).
* A ♥ column in Products, sortable.

**Moving from another plugin**

* Tools › Import copies the signed-in customers' lists from WishSuite, YITH WooCommerce Wishlist or TI WooCommerce Wishlist, without duplicates and without changing their data. Named lists of YITH and TI become named lists.
* While another wishlist plugin is active (WishSuite, YITH, TI, Addonify, WPC, WebToffee), Wish Shelf stays in test mode so visitors never see two buttons.

**Safe by design**

* Off by default, with a test mode that shows the wishlist to shop managers only.
* `define( 'WSH_DISABLE', true );` in wp-config.php stops every front-end hook.
* No cookies, no external requests. Signed-in changes go through a nonce, a whitelist, an item limit (200) and a rate limit. HPOS compatible.
* WordPress's personal data export / erase tools and a suggested privacy policy paragraph.
* Editable Greek / English customer texts and settings export / import.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `wsh_get_items( $user_id )`: a signed-in customer's items in all their lists (`product_id`, `variation_id`, `added`, `list_id`).
* `wsh_product_count( $product_id )`: in how many customers' lists a product is.
* Actions `wsh_item_added` and `wsh_item_removed` ( int $user_id, int $product_id, int $variation_id ).
* Filters `wsh_text` ( string $text, string $key, string $lang ), `wsh_max_items` ( int $max, per customer ) and `wsh_max_lists` ( int $max ).
* Email template `emails/wsh-alert.php` (and `emails/plain/wsh-alert.php`), overridable in `yourtheme/woocommerce/emails/`.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `wish-shelf` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. In **Noxpress → Wishlist → List**, create the list page (or pick a page with `[nox_wishlist]`).
5. Coming from WishSuite? Import the lists in **Tools**, then deactivate WishSuite.
6. Test with test mode, then switch to **live**.

== Frequently Asked Questions ==

= Why does the report count only signed-in customers? =

A guest's list never leaves their browser, so the store cannot see it. "Bought from a list" counts guests too, because it is marked when a product goes from a list to the cart.

= Does a guest keep the list on another device? =

No. The list is in that browser only. Signing in keeps it in the account, on every device.

= Who gets the alert emails? =

Only signed-in customers who ticked "Email me …" under their list, while the email is on in WooCommerce → Settings → Emails and the wishlist is live. Each email has a link to stop them.

= Does it work with page caches? =

Yes. The heart is the same HTML for everyone and the guest list page loads its products after the page. The list of a signed-in customer and shared lists are never cached.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.2.18 =
* Accessibility (Bible §14.48): secondary text that visitors see no longer fades with opacity. It keeps the theme's text colour and stands out by size or weight, so it stays above 4.5:1 contrast. WC tested up to 11.4 (tested with WooCommerce 11.4.1 on WordPress 7.2).

= 1.2.17 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.2.16 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.2.15 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.2.14 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.2.13 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.2.12 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.2.11 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.2.10 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.2.9 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.2.8 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.2.7 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.2.6 =
* With Back in Stock: when the customer also asked Back in Stock to be notified about the same product (or variation), the daily email leaves out its «back in stock» line, so the customer gets one email, not two. Noxpress Core 1.4.10.

= 1.2.5 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.2.4 =
* Security hardening (NXS-29): CSV exports are written with an empty escape character, so a cell that ends in a backslash can no longer move data into the next column when the file is opened in a spreadsheet. Update recommended.

= 1.2.3 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.2.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.2.1 =
* Fix: products in categories that Hide Catalog hides are left out of the lists too (own, shared and guest), as everywhere else in the shop.
* Fix: the report CSV passes every fputcsv() argument, so PHP 8.4 prints no deprecation notice into the file.

= 1.2.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.1.0 =
* Named lists for signed-in customers (setting, off by default): tabs, create, rename, delete, move between lists, a share link per list. Filter wsh_max_lists.
* Email alerts for price drops and products back in stock: customer opt-in, a WooCommerce email (off by default), a daily background check in batches, one email per customer, a stop link without sign-in.
* Import from YITH WooCommerce Wishlist and TI WooCommerce Wishlist (their named lists too).
* wsh_get_items() also returns list_id.
* The tables upgrade on the first request after an update.
* Uninstall also removes the alert opt-ins, the email settings, the queued checks and (with "Delete the lists …") the named lists.

= 1.0.0 =
* Initial release.
* Heart on shop cards (before / after the button, over the image) and on the product page, classic and block themes; button, list and counter blocks and shortcodes.
* Guest lists in localStorage (no cookies), merged into the account on sign-in, or sign-in required.
* Saved variations, price-drop note, add to cart per row / all / selected, remove after adding, empty list.
* Table or theme-card layout, My Account tab, menu counter.
* Share links (guest ids or a private random key) with copy and the device share menu, noindex.
* Report of the most wanted products with "bought from a list", CSV export, ♥ column in Products.
* Import from WishSuite; test mode while another wishlist plugin is active.
* Privacy export / erase, editable Greek / English texts, settings export / import.
* Test mode, WSH_DISABLE, HPOS compatible.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.12).
