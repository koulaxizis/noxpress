=== Variation Picker ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, variation swatches, color swatches, image swatches, size guide
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.6
License: MIT
License URI: https://opensource.org/licenses/MIT

Swatches for WooCommerce variations: buttons, colors, two-tone colors, images, the variation's own image, radio lists, a size guide and swatches on shop cards.

== Description ==

**Six ways to show an attribute**

* Text buttons, color swatches (with an optional second color for two-tone values), image swatches, the variation's own image (automatic, nothing to upload), a radio list, or WooCommerce's dropdown.
* The type is set per attribute (Products › Attributes or Noxpress › Swatches) and can be changed per product in its "Swatches" tab. Attributes without a setting become text buttons (or stay dropdowns, your choice).
* Colors, images and short labels (e.g. "XL" for "Extra Large") are set once on each attribute value. Custom product attributes get them in the product's "Swatches" tab.
* Shape (square, rounded, circle), size, font size, border width and colors, with a live preview.

**Clear choices**

* Combinations that do not exist and out-of-stock values are blurred, crossed out or hidden (separately).
* A click on a value that does not match the other choices selects it and clears the rest, so a customer is never stuck.
* "Color: Black" next to the attribute name, a tooltip with the name (and image), optional price difference ("+3.00 €") and "Only N left".
* Optional: automatic selection when only one value is possible, a second click clears a choice, choices kept in the page address (a shared link opens the same variation).
* Keyboard and screen readers: each attribute is a radio group with arrow keys, and WooCommerce's own select stays in the page underneath.

**Size guide**

* Size guides with a Greek and English title, table and note, and an optional image. A product gets the first active guide of its categories (or another one, or none, in its "Swatches" tab). The guide opens in an accessible dialog next to the attribute you choose.
* Products with a Printful size guide (Printful Integration for WooCommerce) get a clear "Size guide" button with a ruler icon and a short note under the options, in your accent color, which opens Printful's own dialog; Printful's small link is hidden only once the button works. Printful's dialog texts in Greek, and an optional line under the short description linking to a page with all your size charts (shown only while that page is published).

**Shop cards**

* Optional swatches on shop, category and related-product cards for one attribute (or the first one with colors or images), after the title, price or button, with a limit and "+N".
* Hover or focus swaps the card's image to the variation's image; a click opens the product with the value already chosen.

**Fast with many variations**

* An availability map per product (which combinations exist, their stock and images) is built when the product is saved or its stock changes, in the background with WooCommerce's Action Scheduler. Products with more variations than WooCommerce loads at once still show what is available, without extra requests.

**Moving from another plugin**

* Tools › Import reads colors, images, labels and attribute types from CartFlows Variation Swatches, Variation Swatches (GetWooPlugins) and WCBoost Variation Swatches, and copies them only where Variation Picker has no value yet. Their data is not changed.
* While another swatches plugin is active, Variation Picker stays in test mode so visitors never see two sets of swatches.

**Safe by design**

* Off by default, with a test mode that shows the swatches to shop managers only.
* WooCommerce's dropdown stays in the page and the swatches only drive it: without JavaScript, or if anything fails, the visitor gets the normal dropdown.
* `define( 'VPK_DISABLE', true );` in wp-config.php stops every front-end hook.
* No cookies, no external requests, no data about visitors. HPOS compatible.
* Editable Greek / English customer texts and settings export / import.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `vpk_get_term_swatch( $term )`: the look of an attribute value (`type`, `color`, `color2`, `image` URL, `label`), or `null`, e.g. for color dots in filters.
* `vpk_text` ( string $text, string $key, string $lang ): change any customer text.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `variation-picker` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. In **Products → Attributes**, set the swatch type of each attribute; open **Configure terms** to give values their colors or images. Or import them from your old plugin in **Noxpress → Swatches → Tools**.
5. In **Noxpress → Swatches**, test with test mode, then switch to **live**.

== Frequently Asked Questions ==

= Does it work with block themes? =

On the product page, yes: the swatches follow WooCommerce's classic add-to-cart form, which block themes use in the "Add to Cart with Options" block (tested with Twenty Twenty-Five). The newer "Add to Cart + Options" block, with its own variation selector, does not show them. On the shop, category and search pages of a block theme, WooCommerce runs the classic card hooks, so shop-card swatches show below the title; Product Collection blocks on other pages do not show them.

= Why is there no color dot in my cart? =

The dot goes next to the color where the cart lists the attribute values. WooCommerce puts the values of products with one or two attributes in the product name instead ("T-shirt - Black, M"), so there it has no place. The Cart and Checkout blocks do not show it either.

= What happens on uninstall? =

The settings, size guides, availability maps and background jobs are removed. The colors, images and labels on attribute values and the per-product settings stay, so a new install finds them, unless "Delete … when the plugin is deleted" is ticked in Tools. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.2.6 =
* Accessibility (Bible §14.48): secondary text that visitors see no longer fades with opacity. It keeps the theme's text colour and stands out by size or weight, so it stays above 4.5:1 contrast. WC tested up to 11.4 (tested with WooCommerce 11.4.1 on WordPress 7.2).

= 1.2.5 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.2.4 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.2.3 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.2.2 =
* The stored variation map is always built with the prices a visitor sees, never the prices of the logged-in user who triggered the rebuild.
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.2.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.2.0 =
* Printful size guides: on products with a Printful size guide, a «Size guide» button with a ruler icon (outline in the accent color, or a color of its own) and a short note right after the variations table, which opens Printful's own dialog. Printful's small text link is hidden only once Printful's script is on the page, so without JavaScript nothing changes. Keyboard and focus visible, aria-haspopup="dialog".
* Printful's dialog texts in Greek on Greek pages (Measure yourself, Product measurements, Size, Inches, Centimeters), unless Printful already has a translation.
* Optional line under the short description of those products, linking to a page you choose in Swatches › Size guides (e.g. a page with all your size charts); hidden while the page is not published.
* Settings in Swatches › Size guides (on/off, note, Greek texts, color, page) and two new customer texts in Texts. Products with their own Variation Picker guide keep it.

= 1.1.9 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.1.8 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.1.7 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.1.6 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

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

= 1.0.0 =
* Initial release.
* Swatch types per attribute and per product: text button, color (two-tone), image, variation image, radio list, dropdown.
* Value looks (color, second color, image, short label) on attribute terms and on custom product attributes.
* Shape, size, font size, border width and colors with a live preview.
* Blurred / crossed / hidden values for missing combinations and out of stock; smart selection; "Color: Black"; tooltip with name, image, price difference and low stock.
* Automatic selection, deselect on second click, choices in the page address.
* Size guides by category or per product, in an accessible dialog.
* Swatches on shop cards with image swap and pre-selected links.
* Availability maps built in the background (Action Scheduler) for products with many variations.
* Import from CartFlows Variation Swatches, Variation Swatches (GetWooPlugins) and WCBoost Variation Swatches.
* Color dot in the cart and mini-cart.
* Editable Greek / English texts, settings export / import.
* Test mode, VPK_DISABLE, HPOS compatible.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.6).
