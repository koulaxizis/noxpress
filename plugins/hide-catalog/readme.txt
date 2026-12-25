=== Hide Catalog ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, hide category, hide products, shop page, catalog visibility
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.15
License: MIT
License URI: https://opensource.org/licenses/MIT

Hide product categories and their products from the shop, other listings, search, related products, shortcodes and blocks, one rule per category, without changing any product.

== Description ==

**One rule per category**

* Choose a product category and, if you like, its subcategories.
* Hide its products, each switch on its own, from:
  * the shop page,
  * other product listings (other categories, tags, attributes, brands),
  * search (product search and the WordPress search),
  * related products, upsells and cross-sells,
  * product shortcodes (`[products]` and friends) and blocks (Product Collection, the older product grid blocks, All Products).
* A product that is also in a visible category is hidden too, or, if you prefer, only when all its categories are hidden.
* A preview under each rule shows how many published products it covers and how many of them are also in another category.

**The category itself**

* Hide it from category lists (widgets, blocks, the shop's category display, Shop Filters), from a product's categories and from breadcrumbs.
* Its page stays open (default), or becomes noindex, a 404 page, or a redirect to the shop. Closed pages leave the WordPress and Rank Math sitemaps.
* On its own page a hidden category's products are always shown, so you can link to it from a menu or a campaign.
* One click hides WooCommerce's default category ("Uncategorized"), which cannot be deleted.

**Counts that agree**

* The rules go through WooCommerce's own catalog query, so the price and attribute filter widgets and Shop Filters count exactly what visitors see, with no extra setup.

**Safe by design**

* Nothing is written to products: every rule applies when the page loads. Deactivate the plugin and the catalog is back at once.
* Off by default, with a test mode that applies the rules to shop managers only.
* `define( 'HIC_DISABLE', true );` in wp-config.php stops every rule.
* Clears the page cache of WP Rocket, LiteSpeed Cache, W3 Total Cache and WP Super Cache when you save (optional).
* Moves the setting of "Hide Categories Or Products On Shop Page" over with one click.
* No cookies, no external requests, no visitor data. HPOS compatible.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `hic_hidden_terms( $context )`: the hidden category ids for the current request; `$context` is `shop`, `listings`, `search`, `related`, `blocks` or `terms`. Empty when the rules do not apply to the request.
* Filter `hic_hidden_terms` ( int[] $ids, string $context ) on that result.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `hide-catalog` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open **Noxpress → Hide catalog**, add a rule and tick where its products should disappear.
5. Check the shop in test mode, then switch to **On for everyone**.

== Frequently Asked Questions ==

= How is this different from WooCommerce's "Catalog visibility"? =

WooCommerce sets visibility per product and never hides a category itself. Hide Catalog works per category, also hides the category from lists, and changes no product data.

= Does it work with FiboSearch and other search plugins? =

Search plugins with their own index (such as FiboSearch) do not read WordPress's search query, so the search hiding does not reach their results yet. The settings page says so when FiboSearch is active.

= Are the products still reachable? =

Yes. A hidden product's own page stays open, and so does the category page unless you close it.

= Why does a category hidden from lists also leave the sitemap? =

The sitemaps build their category lists the same way the rest of the site does. A category you hide from lists is usually one you do not want indexed either.

= What happens on uninstall? =

The settings and the transients are removed. Nothing else exists: products, categories and orders were never changed. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.1.15 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.1.14 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.1.13 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.1.12 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.1.11 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.1.10 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.1.9 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.1.8 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.1.7 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.1.6 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.1.5 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.1.4 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.1.3 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.1.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.1.1 =
* Fix: with Fast Pages as the page cache, «Clear the page cache» after saving the rules now clears it too (through the suite hook noxpress_purge_page_cache).
* Noxpress Core 1.2.5.

= 1.1.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.0.1 =
* Fix: with a rule that hides a category from lists, a visitor's page could rebuild WordPress's stored category hierarchy without that category, so its subcategories vanished from get_term_children() site-wide (an empty subcategory page, rules with subcategories missing them). The full read behind that hierarchy is no longer filtered.

= 1.0.0 =
* Initial release.
* Rules per product category, with or without subcategories: hide products from the shop, other listings, search, related products / upsells / cross-sells, and product shortcodes and blocks (Product Collection, product grid blocks, Store API product list).
* "Only when all its categories are hidden" option, with a preview of affected products per rule.
* Hide the category itself from category lists, product categories and breadcrumbs; one-click rule for the default category.
* Category page: open, noindex (WordPress, Yoast, Rank Math), 404 or redirect to the shop; closed pages leave the core and Rank Math sitemaps.
* Import from "Hide Categories Or Products On Shop Page"; notice when FiboSearch is active.
* Test mode, HIC_DISABLE, page cache clearing on save, settings backup, clean uninstall.
