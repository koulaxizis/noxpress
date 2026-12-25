=== Shipping Notes ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, free shipping, delivery time, tracking number, printful
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.8.6
License: MIT
License URI: https://opensource.org/licenses/MIT

Two messages for your customers: how much is left for free shipping (with a progress bar) in the cart, mini-cart and checkout, and how many business days delivery takes on the product page. Plus the tracking number and link in the «Completed order» email.

== Description ==

**Free shipping progress**

* "€15.00 left for free shipping" with a progress bar, and "You've got free shipping!" once the cart qualifies. An optional message for an empty cart.
* The threshold comes from WooCommerce itself: the "Free shipping" method of the customer's shipping zone (minimum order amount, or "minimum amount or coupon"). You can also set a fixed amount.
* Carrier methods with their own "free over X" setting count too (BOX NOW Delivery), when the zone has no Free shipping method with an amount.
* Product page line (optional): under the "Add to cart" button, "Free shipping from €35.00. With this in your cart, €12.00 to go." or "With this in your cart, shipping is free.", counted from the visitor's cart plus the product (the lowest price of a variable product). Never on digital products.
* Optional product suggestions under the bar in the cart, from a list you choose.
* The amount is counted exactly like WooCommerce counts it: coupons, tax display and the method's "apply minimum before coupon discount" option. The "won" state is confirmed by WooCommerce's own method, so the message never promises what checkout will not give.
* Hidden for carts that need no shipping (virtual or downloadable products only).
* Classic cart, mini-cart and checkout, and the Cart and Checkout blocks. Refreshes with WooCommerce's own cart fragments and the Store API; the plugin adds no AJAX endpoints of its own.

**Delivery time**

* "Delivery in 2–4 business days" or a list per shipping method ("BOX NOW: 1–2 business days", "ACS: 2–3 business days") on the product page.
* Delivery days per shipping method of one zone, plus preparation days per store, per product category (subcategories included) or per product, for example production time. Separate preparation days for products on backorder.
* Pre-orders: an "available from" date on the product. Delivery counts from that date.
* Business-day calendar: dispatch days, a cut-off time for same-day dispatch, Saturday delivery per method, and a holiday list. One button adds the Greek public holidays, including the movable ones of Orthodox Easter, computed locally.
* Optional dates instead of days ("Delivery Tue 13/10 – Thu 15/10") and an "Order within 3 h 20 min to ship today" line. Dates and the countdown are computed in the visitor's browser in the store's timezone, so pages served from a page cache stay correct.

**Parcels (mixed carts)**

* When a plugin such as Printful splits the cart into a parcel from the production partner and a parcel from your store, WooCommerce shows two "Shipping" rows with two charges and no explanation. Shipping Notes names them ("Parcel 1 · Made to order (from our production partner)", "Parcel 2 · From our store") and shows a short "two parcels" message above the shipping rows of the classic cart and checkout.
* The partner's rate labels in Greek: "Flat Rate (Estimated delivery: Oct 20–22)" becomes "Τυπική αποστολή (Εκτιμώμενη παράδοση: 20–22 Οκτ)", also across months ("30 Οκτ – 2 Νοε"). The word list is editable. Only what the customer sees changes: the order keeps the partner's own label, so the partner's order import is not affected.
* The order lists its parcels, each with its method and cost, on the thank-you page, in My account and in the customer emails (HTML and plain text). Each shipping line keeps its parcel name, visible in the admin order screen.
* Optional line under the price of partner products ("Printed to order · ships separately from the other products").
* Partner parcels are recognised from the Printful plugin's own parcel, or from the WooCommerce shipping classes you choose. Off by default, with its own test mode.

**Tracking**

* The tracking number and a "Track parcel" button in the "Completed order" email (HTML and plain text) and in My account → order.
* BOX NOW: the voucher numbers the BOX NOW Delivery plugin keeps on the order are used by themselves, with a link straight to the parcel. Other carriers: a "Tracking number" box on the order screen (classic and HPOS), up to 5 numbers per order. Type the number before you mark the order "Completed": it goes out in that same email.
* Carriers with their tracking page; `{number}` in the address opens the parcel directly, otherwise the button opens the page and the email tells the customer to type the number there. One carrier per shipping method type (e.g. Flat rate → your courier, local pickup → none).
* Completing an order that ships with a carrier but has no number adds an order note and an admin notice; it never blocks the order. An order action resends the "Completed order" email with the number, and an order note records each email that carried one.
* Parcels of a print-on-demand partner (e.g. Printful) are left out, since the partner sends its own tracking.
* Abilities `shipping-notes/tracking-get` and `shipping-notes/tracking-set` (WordPress 6.9+, `manage_woocommerce`) for remote tools.
* Off by default, with a test mode that adds the block only to orders of shop managers.

**Placement**

* Shortcodes `[nox_free_shipping]` and `[nox_delivery]` (or `[nox_delivery id="123"]` for a specific product).
* Blocks "Free shipping (Shipping Notes)" and "Delivery time (Shipping Notes)".
* Works with classic themes (Storefront, Astra and others) and block themes (Twenty Twenty-Five).

**Texts**

* Every customer text is editable in Greek and English, with placeholders such as `{remaining}`, `{days}`, `{method}` and `{dates}`. The language follows the page language or a fixed choice.

**Safe by design**

* Off by default, with a test mode that shows the messages to shop managers only.
* `define( 'SHN_DISABLE', true );` in wp-config.php stops every front-end hook.
* No cookies, no external requests, no data about visitors.
* HPOS compatible, Cart and Checkout blocks compatible.
* A preview tab that shows the messages for any amount, zone or product, and settings export / import.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `shn_threshold` ( float $threshold, WC_Shipping_Zone $zone ): change the free shipping threshold.
* `shn_carrier_threshold` ( float $over, WC_Shipping_Method $method ): the "free over X" amount of a carrier method (BOX NOW Delivery is read by default).
* `shn_available_from` ( string $date, WC_Product $product ): a release date (`YYYY-MM-DD`) for pre-order plugins.
* `shn_text` ( string $text, string $key, string $lang ): change any customer text.
* `shn_partner_package` ( bool $partner, array $package ), `shn_partner_rate` ( bool $partner, string $method_id ) and `shn_partner_product` ( bool $partner, WC_Product $product ): which parcels, rates and products belong to the partner.
* The cart data is also available to Store API clients under the `shipping-notes` extension key (read-only).
* `shn_tracking_numbers` ( array $rows, WC_Order $order ) and `shn_tracking_url` ( string $url, string $number, string $carrier ): the tracking rows of an order and the link of one number.

**Courier (Excel)**

* For carriers whose desktop program imports shipments from Excel (for example AllOver Courier: ΣΥ.ΔΕ.ΤΑ. → Import from Excel). Off by default; a shop manager's tool, visitors see nothing.
* The open orders (processing, on hold) whose shipping method goes to the chosen carrier, in one .xlsx with a header row and fixed columns: recipient, address, area, postcode, mobile, phone, email, Reference No (the order number), cash on delivery (for the payment methods you tick), comments (the customer's note). From the module's tab or the orders list bulk action (classic and HPOS). Orders without address, area, postcode or phone are listed with what they lack and left out.
* Voucher numbers back: upload the program's Excel export (.xlsx or .csv) or paste rows. Each row is matched to an exported order by its order number and the voucher number is added to the order's tracking numbers, so it goes out in the «Completed order» email. Optionally the matched orders are marked completed. A different number already on the order is never overwritten.
* On the order screen, a «Download Excel» button gives the file for that one order (1.7.1).
* Ability `shipping-notes/courier-export` (read-only) returns the same file as base64. The .xlsx is written and read without any library.

**Courier (API)**

* Courier vouchers straight from the order, through the courier's own web service: no Excel round trip. First courier: AllOver (its «PEL» SOAP service). Off by default; a shop manager's tool, visitors see nothing.
* Order screen box (classic and HPOS): «Create voucher» with parcels, weight (sum of the products' weights, else a default) and cash on delivery for that order; then the voucher number, the courier's label PDF (A6 or A4), the shipment's status and «Cancel voucher». Bulk actions: create vouchers and download labels (one .zip).
* Live: the voucher number becomes the order's tracking number, so the «Completed order» email carries it (optionally the order is completed at once). Test: separate test credentials (e.g. the courier's demo user); test vouchers never reach a customer.
* One voucher per order: a lock around each request, and after a request without an answer a new try needs «I checked, no voucher was made», so a slow answer never becomes two paid vouchers.
* Passwords sealed with your wp-config.php salts (or constants SHN_CA_LIVE_PASS / SHN_CA_TEST_PASS), bound to the address and codes they were typed for, never shown or exported. AllOver's service is plain http://: live needs an explicit confirmation in the settings.
* Privacy: the courier receives the recipient's name, shipping address, phones, the order number and note and the cash on delivery amount, only for the delivery. Only the voucher number stays on the order; the courier's status is cached for 30 minutes. A suggested privacy policy text is added under Settings → Privacy.
* Abilities `shipping-notes/courier-api-create` (dry run by default), `courier-api-status`, `courier-api-label`.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `shipping-notes` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open **Noxpress → Shipping**. On the "Free shipping" tab check the threshold the plugin found in your zones and choose where the bar appears.
5. On the "Delivery time" tab enter the business days of each shipping method, the preparation days and the cut-off time.
6. Check the "Preview" tab, test with test mode, then switch to **live**.

== Frequently Asked Questions ==

= Where does the free shipping threshold come from? =

From the "Free shipping" method of the customer's shipping zone in WooCommerce → Settings → Shipping. If a zone has several, the lowest minimum counts. Methods that need a coupon only are skipped. You can set a fixed amount instead.

= Which zone is used before the customer enters an address? =

The zone WooCommerce matches for the customer's address, which before checkout is usually the store's base address or the geolocated country.

= Why does the product page use one zone? =

So that a page cache shows the same, correct text to every visitor. Choose the zone in the "Delivery time" tab.

= Does it slow down the cart? =

No. The message rides along WooCommerce's own fragment and Store API responses.

= What happens on uninstall? =

The settings, the transients and the preparation days and release dates on products and categories are removed. The parcel name saved on the shipping lines of past orders stays: it is part of the order record. The shared Noxpress options stay while another Noxpress plugin is installed.

= Does it work with the Checkout block? =

The free shipping bar does. The parcel names, the "two parcels" message and the Greek partner labels are for the classic cart and checkout (`[woocommerce_cart]`, `[woocommerce_checkout]`); the order list on the thank-you page and in the emails works with both.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.8.6 =
* Accessibility (Bible §14.48): secondary text that visitors see no longer fades with opacity. It keeps the theme's text colour and stands out by size or weight, so it stays above 4.5:1 contrast. WC tested up to 11.4 (tested with WooCommerce 11.4.1 on WordPress 7.2).

= 1.8.5 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.8.4 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.8.3 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.8.2 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.8.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.8.0 =
* New module «Courier (API)» (tab of its own, off by default, test and live): courier vouchers through the courier's web service, first driver AllOver PEL (SOAP, written without ext-soap). Order screen box: create voucher (parcels, weight, cash on delivery), label PDF A6/A4, status (tracking), cancel. Bulk actions: create vouchers (up to 50) and labels as one .zip.
* Live voucher numbers go to the order's tracking numbers (carrier of the module), so the «Completed order» email carries them; optional «complete the order». Test vouchers stay on the order only (meta `_shn_ca_voucher`, mode test).
* One voucher per order (lock + meta; after a request without an answer, a new try needs an explicit confirmation). Passwords sealed with the salts (or wp-config.php constants), bound to endpoint and codes, never exported; changing the endpoint needs manage_options; live over plain http:// needs an explicit confirmation.
* Abilities `shipping-notes/courier-api-create` (dry_run by default), `courier-api-status`, `courier-api-label`. Suggested privacy policy text for the data sent to the courier.

= 1.7.1 =
* Courier (Excel): a «Courier (Excel)» box on the order screen (classic and HPOS) with a «Download Excel (<carrier>)» button that downloads the .xlsx for that one order (same file as the bulk action; the order is marked as exported). Shown only for orders whose shipping method goes to the module's carrier. When the order lacks recipient, address, area, postcode or phone, the button is disabled and the missing fields are listed; an order already exported can be downloaded again and shows «Exported on …».

= 1.7.0 =
* New module «Courier (Excel)» (tab of its own, off by default): the open orders of a carrier as an .xlsx for the courier's desktop program (header row; recipient, address, area, postcode, mobile, phone, email, Reference No = order number, cash on delivery, comments), from the tab or as a bulk action of the orders list (classic and HPOS). Orders missing address, area, postcode or phone are left out and listed.
* Voucher numbers back from the program's Excel export (.xlsx/.csv) or pasted rows, matched by order number, added to the order's tracking numbers (never overwriting another number of that carrier); optionally the orders are marked completed, so the «Completed order» email carries the number.
* Exported orders get the meta `_shn_cx_exported` and a note. Ability `shipping-notes/courier-export` (read-only, base64 .xlsx). The .xlsx is written and read without ZipArchive or any library.

= 1.6.0 =
* New module «Παρακολούθηση» (Tracking, tab of its own, off by default, test mode): the tracking number and a «Track parcel» button in the «Completed order» email (HTML and plain text, before the order table) and in My account → order.
* BOX NOW numbers come from the voucher the BOX NOW Delivery plugin keeps on the order (meta `_boxnow_parcel_ids`, read live), linked to `https://t.boxnow.gr/?track={number}`. Other carriers: a «Tracking number» box on the order screen (classic and HPOS) that saves before WooCommerce changes the status, so a number typed together with «Completed» goes out in that email.
* Carriers with editable tracking pages (`{number}` placeholder, or the page only with a «type the number there» line), one carrier per shipping method type; partner (Printful) parcels are skipped.
* Completing an order that ships with a carrier but has no number adds an order note and an admin notice (never blocks); order action «Resend the Completed order email»; order note for each email that carried a number.
* Abilities `shipping-notes/tracking-get` and `shipping-notes/tracking-set` (`manage_woocommerce`); filters `shn_tracking_numbers` and `shn_tracking_url`.

= 1.5.4 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.5.3 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.5.2 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.5.1 =
* Shipping rules: the product page no longer says a product does not count toward free shipping when the product cannot be bought yet (e.g. a forthcoming title with no price), since it never reaches a cart.

= 1.5.0 =
* New module «Κανόνες αποστολής» (Shipping rules, tab of its own, off by default, test mode for shop managers). Made-to-order (partner) products, from chosen shipping classes and the Printful parcel, always pay one flat fee per order whatever the quantity, with a higher fee when the cart holds a large product (classes of their own). The fee replaces the partner's live rates on the partner's package and keeps the cheapest partner rate's id, so the partner's order import reads the order as before; tax included in the fee or none. When the cart is not split (partner API outage), the fee is added to every rate.
* Free shipping counts only products that need shipping, are not the partner's and, when categories are chosen, belong to them (sub-categories included). Carriers' own «free over X» (BOX NOW Delivery) get their cost back when the counted amount is below X; WooCommerce Free shipping with a minimum amount is removed by the same rule. The free-shipping bar and product-page line use the same amount; the bar hides for carts of made-to-order products only, and the product page of a product that does not count shows a line of its own ({fee} for made-to-order products).
* The rules also run in the Store API (Cart and Checkout blocks, place order), since they decide what an order costs. Saving the settings bumps WooCommerce's shipping cache version. Filters shn_rules_partner_product, shn_rules_counts, shn_rules_fee.

= 1.4.4 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.4.3 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.4.2 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.4.1 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.4.0 =
* New: an optional line on the product page, under the "Add to cart" button, that tells what this product does for free shipping with the visitor's cart: how much is still left, or that shipping becomes free. Classic themes, Astra and block themes; its own texts (with {threshold}, {remaining} and {price}); follows the free-shipping test mode. Off until you tick it.

= 1.3.1 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.3.0 =
* New: product suggestions under the free-shipping bar while an amount is left. Up to 6 products from a list you choose; the ones that cover the amount left come first, cheapest first; products already in the cart or out of stock are skipped. Simple products add to the cart in place, variable ones open their page. Shown in the cart, hidden in the mini-cart and checkout. Off by default, with editable title and button texts.
* New: the threshold is also read from a carrier method that turns free over an amount of its own: BOX NOW Delivery's "free delivery threshold", when the zone has no Free shipping method with an amount. Filter `shn_carrier_threshold` for other carriers.

= 1.2.1 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.2.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.1.1 =
* Changed: with Pre-Orders active, the product's "Available from" field gives way to the Pre-Orders release date (a short line in the Shipping tab). A date already saved stays and can still be edited or cleared.
* Fixed: saving a product without the "Available from" field on the form no longer clears a saved date.

= 1.1.0 =
* New: Parcels tab for carts split into several shipping packages (e.g. by the Printful plugin): parcel names, a "two parcels" message with a coloured left border, the partner's rate labels and dates in Greek (display only), the parcel list in the order (thank-you page, My account, customer emails) and an optional product-page line. Off by default.
* New: filters `shn_partner_package`, `shn_partner_rate`, `shn_partner_product`.

= 1.0.0 =
* Initial release.
* Free shipping progress bar in the classic cart, mini-cart and checkout and in the Cart and Checkout blocks; threshold from the WooCommerce shipping zones or fixed.
* Delivery time on the product page per shipping method, with preparation days per store, category and product, backorders, pre-orders, cut-off time, Saturday delivery and holidays (Greek holidays button).
* Optional dates and cut-off countdown computed in the browser for page-cache safety.
* Shortcodes `[nox_free_shipping]`, `[nox_delivery]` and two blocks.
* Editable Greek / English texts, preview tab, settings export / import.
* Test mode, SHN_DISABLE, HPOS and Cart / Checkout blocks compatible.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.1).
