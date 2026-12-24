=== Greeklish Permalinks ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: greeklish, permalinks, slugs, greek, rename media
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.12
License: MIT
License URI: https://opensource.org/licenses/MIT

Greek to Latin in new permalinks and, if you want, in uploaded file names, with on-demand bulk conversion of existing ones, media file renames, redirects and undo.

== Description ==

**New slugs in Latin**

* New slugs of posts, pages, products, categories, tags, product attributes and users are written in Latin when they are created: "Τα χέρια μου" becomes `ta-cheria-mou`.
* Existing slugs never change on their own. Old Greek addresses keep opening, Greek term slugs included.
* Two styles: simple (letter by letter) or phonetic (αυ / ευ → av / ev or af / ef, ου → ou, μπ / ντ / γκ → b / d / g at the start of a word).
* Monotonic and polytonic Greek, final sigma, diaeresis and combining accents.
* Optional removal of short words (και, το, της …) and your own whole-word rules (`Γλαρόλυκοι = glarolykoi`).
* Live test: type any text and see the slug and the file name with the settings on screen, before saving.

**File names (optional, off by default)**

* When enabled, uploaded files and images get Latin names (`Καλοκαίρι.jpg` → `kalokairi.jpg`), with the extension kept and an option for lower case.

**Bulk conversion on demand**

* A scan lists every existing Greek slug and file name with its new form: posts, pages, products and any public post type, categories, tags, product categories and attributes, and media files.
* Pick rows one by one or all of them, try a dry run that writes nothing, then apply with an explicit confirmation.
* Runs in small batches with a progress bar; a name already in use gets a `-2` suffix and no file is ever overwritten.
* Files are renamed with all their sizes, the scaled original and webp / avif copies. Links in post content, excerpts and downloadable product files are updated. Links found in other plugins' data (page builders) are listed before applying and left alone.
* Old addresses answer with a 301: posts through WordPress's own old-slug redirect, pages, terms and files through the plugin's redirect table. A server check on the bulk page tells whether missing files reach WordPress.
* The last run can be undone; anything edited after the conversion is left as it is and reported.
* Every change is written to the undo log before it happens. If that write fails, the run stops and everything it changed goes back. "Download backup" saves the last run as JSON, and Tools → Import loads it back for undo.

**Rename a media file (1.3.0)**

* Give any media file a name of your own, Greek or not: a "File name" field on the attachment screen and in the media library details, a "Rename" row action in the list view, and two bulk actions, "File name from the title" and "File name from the product/post" (for example `IMG_4471.jpg` → `o-dromos-tis-siopis.jpg`, up to 50 files at a time).
* Greek becomes Greeklish with your rules; names are lower case, with dashes for spaces. A name that is taken gets `-2`, `-3`.
* Before anything changes, Media → Renames shows the final name and what will change: files on disk (sizes, the scaled original, webp / avif copies), posts and pages, downloadable files, and other references that stay on the old URL and rely on the 301. Saving the attachment never renames it.
* Same engine as the bulk conversion: every file, the links in content, excerpts and downloadable files, and a 301 from each old URL. Older redirects to a renamed file go straight to its newest name. The page caches of the affected pages are cleared.
* Its own undo log, separate from the bulk conversion: the last 100 renames, each with its own Undo, which works while the file still has the name the rename gave it.
* For Editors, Shop Managers and Administrators (`edit_others_posts`), because a rename changes URLs across the site.

**Redirects for Greek links**

* A Greek address that leads to a 404 is converted the way new slugs are; when a post or a term lives at the Latin address, the visitor gets a 301 there.

**Coming from AutoConvert Greeklish Permalinks**

* On first activation the plugin keeps that plugin's style (diphthongs on → phonetic, off → simple). It never changes that plugin's settings.
* While that plugin is active it converts first, so a notice asks you to deactivate it.

**Safe by design**

* Works with or without WooCommerce.
* `define( 'GLP_DISABLE', true );` in wp-config.php stops the automatic conversions and the redirects.
* On the front end it only acts on requests WordPress already answers with a 404 (and on Greek term addresses), and only reads. No cookies, no external requests.
* Settings export / import.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* `glp_convert( $text, $context )`: Greek to Latin with the site's settings. Context `slug`, `file` or `plain`.
* `glp_convert` filter ( string $latin, string $original, string $context ): change any conversion.
* Fires `noxpress_products_changed` after the bulk page changes products, and asks Noxpress Core to clear the page cache of the pages that show a renamed file.

== Installation ==

1. Upload the `greeklish-permalinks` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
2. Activate the plugin. New slugs are converted from now on.
3. Open **Noxpress → Greeklish** to choose the style, rules and the file name option, and to try the live test.
4. To convert existing slugs or files, take a backup, then use the **Bulk conversion** tab: scan, dry run, apply.

== Frequently Asked Questions ==

= Will my existing links break? =

No. Nothing existing changes unless you run a bulk conversion, and a bulk conversion leaves a 301 from every old address.

= Do redirects for renamed files work on every server? =

Only when the web server sends requests for missing files to WordPress, which most do. The bulk page checks this before you rename files.

= What if a bulk run is interrupted? =

What changed before the interruption is in the undo log. Scan again: the remaining items show up and can be applied as a new run (undo then covers the newer run only).

= What happens on uninstall? =

The settings, both undo logs and the transients are removed. The redirect table is removed too, unless you ticked "Keep the redirect table" in Tools. Slugs and files you converted stay converted, and WordPress's own old-slug redirects for posts stay. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.3.12 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.3.11 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.3.10 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.3.9 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.3.8 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.3.7 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.3.6 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.3.5 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.3.4 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.3.3 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.3.2 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.3.1 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.3.0 =
* New: rename a media file to a name of your own, Greek or not. A "File name" field with a live preview on the attachment screen and in the media library, a "Rename" row action, and the bulk actions "File name from the title" and "File name from the product/post". Media → Renames shows the final name and every reference before the change, and keeps the last 100 renames with an Undo for each, in a log separate from the bulk conversion.
* Renames, like the bulk conversion, now clear the page cache of the affected pages, and older file redirects follow a file that is renamed again.

= 1.2.2 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.2.1 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.2.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.1.0 =
* Bulk conversion follows the bulk-change rule of Noxpress Bible §12: each change is written to the undo log before it happens; if that write fails, the item is left alone, the run stops and everything it changed goes back.
* "Download backup" saves the last run as JSON; Tools → Import checks it strictly and loads it back as the run to undo.
* Content and downloadable files change only while they still hold the value in the log; undo of downloadable files checks the same.

= 1.0.0 =
* Initial release.
* Latin slugs for new posts, pages, products, terms, attributes and users; simple and phonetic styles; monotonic and polytonic Greek; stop words and custom rules; live test.
* Optional Latin file names on upload (off by default).
* Bulk conversion on demand of existing slugs and files: scan, dry run, batches, file sizes and variants, link updates in content and downloads, 301 redirect table, undo of the last run.
* 301 for Greek addresses that lead to a 404; legacy Greek term slugs keep working.
* Keeps the style of AutoConvert Greeklish Permalinks on first activation, with a notice while it is active.
* Works without WooCommerce. GLP_DISABLE, settings export / import.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.7).
