=== Book Feed ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: woocommerce, books, isbn, bookpoint, product import
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.15.5
License: MIT
License URI: https://opensource.org/licenses/MIT

Bring titles of other publishers from a book catalogue (Bookpoint / OSDEL web service) into WooCommerce: search and import (also every result at once, in the background), rules that bring new titles every few days, a daily sync of price and availability, and locks for whatever you edit by hand.

== Description ==

**Search and import**

* Search the catalogue by title, contributor, ISBN, publisher (with autocomplete), years and kind.
* Each result shows whether the title is already in the store, or whether a product with the same ISBN exists. That product can be linked with one click instead of being duplicated.
* Import the ticked titles as drafts or published, into a category you choose or the one mapped in the settings.
* "Import all results" brings every title of a search, on every page, in the background: you can close the page, the progress and a stop button show on every tab. Titles already in the store are skipped, and a limit (1,000 by default, up to 5,000) keeps a search without filters from filling the store.
* "Save search as rule" turns the search into a rule that brings its new titles automatically.
* Every title is fetched again from the catalogue on the server: nothing that the browser sends ends up on a product.

**What a product gets**

* Title (with the subtitle in the title, in an attribute or nowhere), description and short description, ISBN as GTIN and SKU, the cover (and optionally the back cover) downloaded into the media library, weight and dimensions, tax class from the VAT rate.
* Publisher, contributors per role, year, pages, language, series, binding and kind as attributes: store attributes (pa_, filterable in Shop Filters and widgets), attributes of the product only, or skipped. The publisher can also be a brand.
* Catalogue categories map to store categories, optionally with their parent categories; they can also become an attribute (e.g. a "Genre" attribute). Each publisher can also get a subcategory of its own under a category you choose, with its brand logo as the image; [bkf_publishers] shows their logos in a small sliding strip (names="1" adds each name under its logo). Subjects and keywords (or the categories) can become product tags.
* Fit the products to the store's own structure: the order of the attributes on the product, renamed values ("Soft cover = Paperback", or dropped), and templates for the cover's file name and alt text (`{title}`, `{subtitle}`, `{authors}`, `{publisher}`, `{isbn}`).
* A product-only "display" mode makes an external product with a button to another site (`{isbn}`, `{isbn13}`, `{title}` in the address).

**Daily sync**

* Price and availability always follow the catalogue. Title, descriptions, cover, attributes, dimensions and tax class follow it too, until you edit them by hand: from then on that field is locked, and the history says so.
* A title that leaves the catalogue becomes out of stock (default) or a draft, and comes back when it returns.
* If the catalogue suddenly returns none of the store's titles, the sync stops without changing anything.
* Rules bring new titles in automatically: a publisher, title words or a contributor, with kind, publishing status and years, checked every X days (1–90), as drafts or published, with "Run now". One summary email when they bring something (can be turned off), and a history line per rule even when there is nothing new.
* Runs in the background (Action Scheduler) in steps of up to 10 seconds, one at a time, with a safety action and stall detection. "Sync now" and a live status on every tab.

**Prices from the publishers' own sites**

* Catalogue prices are often old. For each publisher you list, the plugin reads the price from the book's page on the publisher's site (schema.org structured data, a WooCommerce Store API answer, Open Graph or microdata) and uses it instead of the catalogue's when it is higher, on import and on every sync. A lower publisher price is not used (1.12.1): the catalogue's is the book's fixed price, and a lower one is usually the publisher's own sale. While the publisher's shop runs a sale, its list price is taken when the page shows it.
* A page that names another ISBN is ignored. A price below half or above double the catalogue's is not used. When the page cannot be read, a price read in the last 7 days still counts, else the catalogue's. Every change goes to the history; one look per title per day.
* Publishers whose addresses do not carry the ISBN: put the book's page in the Book Feed box of the product; the price is read from there.
* Pages without structured data: the first number after words such as "Τιμή εκδότη" (setting, one per line) is taken, before any other price on the page, since the publisher's e-shop often shows its own discounted price. When the page also lists other books with the same words, only the price right after this book's title counts; if none can be told apart, no price is taken from the page.
* Covers: the catalogue gives one small image. When the publisher's page has a cover (schema.org image or og:image) with more pixels than the product's, it takes its place; a smaller one is deleted again and not downloaded every day (setting, on by default).
* "Read the price" in Tools tries one ISBN (and, optionally, a page address) without changing anything.

**Fixed book price**

* For titles with a fixed-price end date in the catalogue, saving a sale price with a larger discount than allowed shows a warning (the percentage from the catalogue's price type, else the setting, default 10 %). Nothing is blocked.
* 1.15.0: the same date goes to Product Formats 1.6.0+, which limits these titles only while the catalogue says so (never from their year alone). A publisher's price read from its site is the regular price, also when the catalogue's is higher: never above the publisher's price.

**Safe by design**

* The service password is stored sealed (AES-256-GCM with the keys in wp-config.php) and never shown, logged or exported; `define( 'BKF_PASSWORD', '…' );` works too. https is tried first.
* Unknown values in the catalogue (kinds, statuses, roles, categories, VAT rates) are listed in the settings for mapping; an availability value that is not mapped makes a title out of stock.
* History of the last 500 actions with CSV export (Excel Greek or standard). Settings backup without the password.
* Nothing on the front end: visitors see ordinary WooCommerce products. HPOS compatible.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `bkf_get_source( $product_id )`: where a product came from (`source`, `id`, `isbn`, `synced`, `linked`), or null.
* Fires `noxpress_products_changed( $ids )` after each import or sync step that changed products.
* WP-CLI: `wp book-feed status`, `wp book-feed search --title=…` (read only), `wp book-feed sync --yes`.
* Abilities (WordPress 6.9+): status, history, publisher's price, sync now, stop, square covers and one product's sync, for remote tools such as Site Bridge. From 1.11.0 also rules (list, save, delete), publisher lookup, ISBN lookup, import of one ISBN as a draft and "what happened since", for the Site Bridge phone app; from 1.12.0 a rule's preview.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Upload the `book-feed` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
3. Activate the plugin.
4. Open **Noxpress → Publishers' titles → BF Settings**, enter the user name and password you got from OSDEL and press "Save and test the connection".
5. Search, tick and import a few titles as drafts, check them, then add rules per publisher if you like.

== Frequently Asked Questions ==

= Do I need an account? =

Yes. The web service needs a user name and password from OSDEL (Bookpoint). Make sure your contract allows publishing descriptions and covers.

= What if I already sell a title? =

A product with the same ISBN (in GTIN, SKU or the plugin's own field) is never duplicated. "Link" marks it as a catalogue title without changing anything; "Update from the catalogue" on the product takes it over later, if you want.

= Will the sync overwrite my edits? =

No. Each field the plugin wrote has a fingerprint; when you change the field, the sync leaves it alone. "Unlock and update everything" on the product writes every field again.

= How do I set a shipping time just for these titles? =

Put them in their own category and set preparation days on that category in Shipping Notes.

= What happens on uninstall? =

The settings, the history, the password, the scheduled actions and the plugin's marks on products are removed. Products, images and categories stay, unless "Also delete the imported products" is ticked; then the products the plugin created are deleted (linked products and images always stay). The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.15.5 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.15.4 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.15.3 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.15.2 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.15.1 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.15.0 =
* Change: when the publisher's price is read, it is the regular price, also when the catalogue's is higher: a shop never sells above the publisher's price (fixed book price).
* New: the catalogue's fixed price date (price_valid_until) goes to Product Formats 1.6.0+ (filter noxpress_book_price_dates), so other publishers' titles are limited only while the catalogue says so, never from their year alone.

= 1.14.0 =
* New: ability `book-feed/price-audit` (read only) for health checks: the imported products whose regular price is below the catalogue's price, with count, ids and the first 50 rows (regular, sale, catalogue and publisher's price, linked). Published products by default, or `status: "any"`. Nothing changes.

= 1.13.14 =
* Fix: in [bkf_publishers names="1"] the logos are also hidden from screen readers (aria-hidden), because SEO plugins such as Rank Math fill an empty alt from the file name.

= 1.13.13 =
* Fix: in [bkf_publishers names="1"] the logos are decorative (empty alt), because the publisher's name is printed next to them; screen readers no longer read each name twice.

= 1.13.12 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.13.11 =
* Security hardening (NXS-32): publisher pages are read with bounded, linear-time parsing (tags one by one, scripts and styles removed in one pass, at most 200 JSON-LD products, Store API answers up to 1 MB) and stream to a temporary file within the 2 MB limit.
* A book's page from a Store API answer is kept only when it is on the publisher's own site.
* Cover downloads stop at the 10 MB limit, and images above 25 megapixels or animated GIF/WebP files are refused before they are decoded.
* A cover that Book Feed downloaded and then replaced is deleted once no product uses it (catalogue, back and publisher covers). A cover file of another product is never reused or rewritten.
* Once https has worked for the catalogue's host, that is kept as an option for the host, so a cleared cache or a connection test never brings plain http back.

= 1.13.10 =
* Covers, publisher pages and prices are fetched through Core's public_get(), which ties the connection to the checked addresses.
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.13.9 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.13.8 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.13.7 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.13.6 =
* Security hardening (internal audit 2026-11, NXS-30): a move of the service address from https to http needs an administrator, like a move to another server.

= 1.13.5 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.13.4 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.13.3 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.13.2 =
* Security hardening (NXS-09, NXS-18). Update recommended. Titles, subtitles and other text from the feed are saved as plain text. Moving the service to another server needs an administrator and asks for the password again; requests go only to public addresses; the password is sealed only when wp-config.php has its own keys.

= 1.13.1 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.13.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.12.1 =
* Changed: the publisher's price replaces the catalogue's (OSDEL) only when it is higher. A lower one, often the publisher's own shop sale, would have undercut the fixed book price; the catalogue's price is kept then, and the history notes only the prices that are used.

= 1.12.0 =
* New: "Preview" on every rule card, the new one too: what the rule as filled in would bring on its next run, without saving or importing anything. It reads the catalogue as the run does (same filters, same order; a rule that has run counts only titles changed since its last run), up to 500 titles, and says how many match, how many the store has already, how many are new and how many will be imported (up to the rule's max), with the first 30 new titles.
* New: ability `book-feed/rule-preview` (read) for the same, used by the Site Bridge phone app.

= 1.11.0 =
* New: abilities for the Site Bridge phone app: `book-feed/rules`, `rule-save` (a new rule or changes to one; its category, display mode and last run are kept), `rule-delete`, `publishers` (autocomplete), `options` (kinds and statuses seen), `isbn` (the catalogue's title and the store's product for one ISBN), `import` (one ISBN as a draft, refused when the store has that ISBN) and `notices` (titles imported, errors, titles gone and the last run since a time).

= 1.10.1 =
* Fixed: a sync could stop for good after 1.9.1, when many titles got a larger cover from the publisher at once: downloading, squaring and resizing them all in one batch of 50 ran past PHP's 5-minute limit, and every retry started the same batch again. A batch now stops after the title that uses up the step's time and the next step goes on from there.

= 1.10.0 =
* WordPress Abilities API (WordPress 6.9+), category "Noxpress": `book-feed/status`, `book-feed/history`, `book-feed/price-check` (read), `book-feed/sync-start` (all, or one rule), `book-feed/sync-cancel`, `book-feed/square-start` and `book-feed/product-sync`. They do what the buttons in WP admin do, with the same capability (manage_woocommerce), so a remote tool such as Site Bridge's `ability_run` can start and follow a sync. Nothing returns the feed's account or password.

= 1.9.1 =
* The book's own page, also when the publisher's search page names the ISBN itself (Διόπτρα): the link with the book's title is still read, so the full-size cover and the book's address come from the book's page. A search page that 1.9.0 kept in `_bkf_pub_url` is replaced by the book's page on the next sync.
* A larger cover from the publisher's page keeps the alt text, caption and description of the cover it replaces; its title is the new file's name.

= 1.9.0 =
* Square covers (setting): every downloaded cover becomes a square PNG with a transparent background, the whole cover centred on a canvas as wide as its longer side, never cropped.
* Tools → "Make the existing covers square": the covers Book Feed already downloaded for imported titles, in place (same attachment, new PNG file and sizes, old files removed), in the background. Turning the setting on starts it too. Covers uploaded by hand are never touched.
* The book's own page on the publisher's site: when the publisher's address is a search page, the link whose text is the book's title is read as well, and taken when it names the ISBN (or gives a price and names no other ISBN). A Store API answer gives the product's permalink and image. The page found is kept as the product's page (`_bkf_pub_url`) when it has none, so later price and cover checks go straight to it.
* "Read the price" in Tools shows the book's page it found.

= 1.8.1 =
* "Publishing status" filter: also "All except: …", e.g. every title but the out-of-print ones («Εξαντλημένο»), so forthcoming titles still come in.
* Each imported product keeps the catalogue's publishing status in `_bkf_pub_status` (written on import and on every sync).
* Fixed: a rule run skipped the rest of a page of results when a step ran out of time, so a first run could import only part of a publisher's titles (165 found, 97 imported). The next step now reads the same page again; titles already imported are skipped.

= 1.8.0 =
* "Publishing status" filter in the search and in rules: any status, or one value of the feed, such as «Κυκλοφορεί», so out-of-print or forthcoming titles stay out. "Save search as rule" and "Import all results" keep it.

= 1.7.1 =
* [bkf_publishers] names="1" prints each publisher's name under its logo.

= 1.7.0 =
* "Import all results": every title of a search, on every page, imported in the background with the status and category you pick, under the same lock as the sync. A confirmation names the number of titles and warns when they will be published at once. Progress and a stop button on every tab; titles already in the store are skipped; a limit per run (setting, 1,000 by default, 100–5,000).
* "Save search as rule": a new rule with every filter of the search (title words, contributor, publisher, kind, years), the status and category you picked, checked every 7 days.
* Rules: any search, not only a publisher; "check every X days" (rules from earlier versions keep running daily); the status of the new titles (draft or published); "Run now" on each rule; the next run date on the card.
* After a run, one history line per rule ("new titles 0" included) and one summary email when rules brought new titles (setting, on by default; the site's admin address unless you give another).

= 1.6.0 =
* Shortcode [bkf_publishers]: the logos of the publisher subcategories that have titles, in a small strip that drifts slowly sideways, each linking to its subcategory. Greyscale until hovered; stops on hover and focus; stands still for visitors who ask for reduced motion. Attributes height, speed, parent.
* A brand logo now also reaches a publisher subcategory made by hand with the same name.

= 1.5.0 =
* A subcategory per publisher (setting, off by default): each publisher becomes a subcategory of the category you choose, with the logo of the brand of the same name as its image. Each title goes into it once: on import, or at the next sync for titles already in the store; a title taken out by hand is not put back.
* A category image you set yourself stays; while the subcategory still shows the copied logo, a new brand logo replaces it.

= 1.4.2 =
* Labelled publisher price: a small number between the title and the price (a series number) no longer hides it; a price, a year or an ISBN still does.
* When the publisher's page answers but has no price for the book, the catalogue price is used at once and the old publisher price is dropped. The last good price still covers a page that cannot be read.

= 1.4.1 =
* Labelled publisher price: on pages that also list other books (the author's other titles, "readers also bought"), the price after this book's title is taken, not the first one on the page; when the prices cannot be told apart, none is taken.
* Publisher cover: when the page links the same picture as a file of its own (a gallery link around a resized image), that full-size file is used.

= 1.4.0 =
* The cover from the publisher's page (schema.org image or og:image), only when it is larger than the catalogue's; setting, on by default.
* "Sync now" in the product box also keeps the page address typed there, without saving the product first.
* Weight and dimensions without trailing zeros ("600 g", not "600.000").

= 1.3.0 =
* A page on the publisher's site per product (Book Feed box), for publishers without an address per ISBN.
* Publisher price from the page's text after a label ("Τιμή εκδότη" by default, editable), read first.
* Contributor names as "Name Surname" instead of the catalogue's "Surname, Name" (setting).
* "Read the price" in Tools accepts a page address.

= 1.2.0 =
* Prices from the publishers' own sites: a page address per publisher ({isbn}, {isbn13}, {title}); the price found there replaces the catalogue's automatically, with plausibility checks and history lines.
* Publisher price on the product box, and "Read the price" in Tools.
* The connection test reports https correctly when the address itself is https.

= 1.1.0 =
* Order of the attributes on the product, by name; the default order now starts with the ISBN.
* Value renames for publisher, format, kind, categories, language, series and tags (an empty right side drops the value).
* Catalogue categories as an attribute (e.g. "Genre"), and the parent categories of a mapped category.
* Product tags on import from the catalogue's subjects and keywords, or from its categories, with a limit.
* Templates for the cover's file name and alt text.
* A contributor with a combined role ("Author, Illustration") counts for each role.
* The default address is https; the http warning shows only when the connection really uses http.
* Subjects and keywords seen in the catalogue are listed under the value renames.

= 1.0.0 =
* Initial release.
* Bookpoint / OSDEL Solr web service: search (title, contributor, ISBN, publisher with autocomplete, years, kind), https first, sealed password, redacted errors.
* Import into simple or external products: descriptions, ISBN (GTIN, SKU), cover and back cover into the media library, attributes per field and per contributor role, categories, tax class from the VAT rate, weight and dimensions.
* Same-ISBN detection with "Link", and "Update from the catalogue" / "Unlink" on the product.
* Daily background sync: price and availability always; other fields until edited by hand (field locks); titles that leave the catalogue go out of stock or to draft; mass-disappearance guard.
* Rules per publisher that import new titles as drafts.
* Fixed book price warning on save.
* Mapping tables built from the values seen in the catalogue.
* History with CSV export, settings backup, WP-CLI, clean uninstall.
