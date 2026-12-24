=== Trade Feed Import ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: bookstores, wholesale, import, sync, woocommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.17
License: MIT
License URI: https://opensource.org/licenses/MIT

For bookshops: a publisher's titles in your own WooCommerce shop, from the publisher's Trade Feed (Trade Accounts). Paste the publisher's e-mail, press one button, and the books come in with cover, ISBN, authors, category and retail price; price, availability and pre-orders then update by themselves every day.

== Description ==

A publisher that runs Trade Accounts gives each bookshop a trade account and a Trade Feed: a catalogue with retail and trade prices, availability and pre-orders. Trade Feed Import is the bookshop's side of it. It is made for shop owners without technical knowledge: there is nothing to configure before the first import.

**Set up in three steps**

1. Paste the publisher's «Trade Feed access» e-mail as it came. The address, the username and the password are read from it and checked at once (or type the three fields by hand).
2. Choose where the books go (a new category with the publisher's name, or one you already have) and whether customers see them at once or as drafts first. Press «Bring all the titles».
3. Done: a summary and a link to the new products.

**What comes in**

* Simple products with title, description, short description, cover (downloaded once, reused when the same image is already in the library), ISBN as GTIN and SKU (when no other product has it), contributors and the other attributes (as global attributes when your shop has the same attribute, otherwise as product attributes), dimensions and weight (converted to your units), the publisher as a brand, your category and tax class.
* A book you already sell with the same ISBN is never duplicated. The first import leaves it as it is and tells you; once you link it in «Titles», only its price, availability and pre-order follow the publisher, and its content stays yours.

**Every day**

* At the hour you choose (default 05:00, your time zone), in the background (Action Scheduler).
* The retail price follows the publisher (fixed book price). Your sale price is never touched.
* Availability follows the publisher, unless you count your own stock for the book: then it is never touched.
* Pre-orders: with the Noxpress Pre-Orders plugin the release date goes into its fields; without it the book is put on backorder and the date is kept.
* The trade price is kept on the product and, where WooCommerce's Cost of Goods field is on, written as the cost while the cost is still the one the plugin wrote.
* Title, descriptions, cover, attributes and dimensions follow the publisher only while they are what the plugin wrote. Change one by hand and it is locked: the sync leaves it as it is, and the product page and the Titles tab say so. «Take everything from the publisher again» unlocks.
* A title the publisher no longer offers becomes out of stock (or a draft, as you choose). A day when the publisher lists nothing at all changes nothing.
* New titles of the publisher: listed in the Titles tab to import with one click, or imported by themselves (setting, off by default).
* The publisher's rate limit is respected: after a 429 the job waits for its Retry-After.

**Safe by design**

* The password is kept sealed (AES-256-GCM with your site's keys) and is never shown, logged or exported. Calls are HTTPS only, with no redirects.
* `define( 'TFI_DISABLE', true );` in wp-config.php stops every call and the sync.
* Nothing on the front end: visitors see ordinary WooCommerce products.
* A history of the last 300 imports, updates, locks and syncs, without personal data.
* Settings export / import (without the password).
* Uninstall keeps your products unless you tick «delete the products it brought»; linked products are never deleted.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `tfi_get_source( int $product_id )`: where a product came from (publisher host, remote id, ISBN, last sync, linked, gone), or null.
* Fires `noxpress_products_changed( int[] $ids )` after each import or sync step that changed products.

== Installation ==

1. Upload the `trade-feed-import` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New). WooCommerce is required.
2. Activate the plugin and open **Noxpress → Trade Feed Import**.
3. Follow the three steps on the page.

== Frequently Asked Questions ==

= Where do I find the username and password? =

In the e-mail «Trade Feed access» the publisher sent you. If you do not have it, ask the publisher for a new password.

= Will the plugin change my own prices? =

The retail price of the publisher's books follows the publisher, because books have a fixed price. Your sale price, and every product that does not come from the publisher, are never touched.

= I changed a description. Will tomorrow's sync undo it? =

No. A field you change by hand is locked and stays as you wrote it.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.0.17 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.0.16 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.0.15 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.0.14 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.0.13 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.0.12 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.0.11 =
* Security hardening (NXS-32): covers are downloaded through Core's public_get(), so only public addresses are reached, redirects included, and the download stops at the 10 MB limit.
* Images above 25 megapixels or animated GIF/WebP files are refused before they are decoded.
* A cover that Trade Feed downloaded and then replaced is deleted once no product uses it.
* The feed itself is read through Core's public_get() too, and the feed password is sealed only when wp-config.php has salts of its own.

= 1.0.10 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.0.9 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.0.8 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.0.7 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.0.6 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.0.5 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.0.4 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.0.3 =
* Security hardening (NXS-17). Update recommended. A new publisher address (typed or from a settings backup) clears the saved password. The first import no longer links books you already sell by ISBN on its own: it lists them, and you link them in «Titles».

= 1.0.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.0.1 =
* Fix: a publisher without pretty permalinks (feed address with ?rest_route=) now connects; the plugin tries the other address form by itself and keeps the one that works.
* Messages with a number now use the singular for one ("1 book", "1 title").
* The first step's button now reads «Connect to the publisher», and the «start again» link takes the plugin's link colour.
* Tested end to end on WordPress 7.1.4 with WooCommerce 11.2.1 against Trade Accounts 1.4.1: connection by pasting the e-mail, first import, linking by ISBN, daily sync of price, availability, pre-orders and cost, locks, titles that leave the feed.

= 1.0.0 =
* First release: a three-step set-up guide that reads the connection details from the publisher's e-mail, import of every title (or the ones you pick) as simple products with cover, ISBN, contributors, attributes, category, brand, tax class and retail price, linking of books the shop already sells, a daily background sync of price, availability, pre-orders and trade price with field locks for hand edits, a titles tab, a history, settings backup and TFI_DISABLE.
