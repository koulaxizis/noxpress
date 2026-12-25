=== Fast Pages ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: cache, page cache, performance, minify, lazy load
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.8
License: MIT
License URI: https://opensource.org/licenses/MIT

A page cache for visitors with smart purging and background preload, CSS / JS minify, lazy load and click-to-play YouTube. No account, no external service, and Claude can run it through Site Bridge.

== Description ==

Fast Pages keeps a ready copy of every public page and gives it to visitors before WordPress loads. It replaces the parts of WP Rocket that a typical WordPress or WooCommerce site uses, with defaults that are safe for shops.

**Page cache**

* A drop-in (`wp-content/advanced-cache.php`) answers visitors from `wp-content/cache/fast-pages/` before WordPress loads. Works on Apache, Nginx and LiteSpeed, with no `.htaccess` rules.
* Never cached: logged-in users, the cart, the checkout and the account pages, visitors with a cart or a pending comment, searches, feeds, 404s, addresses with parameters, and any page that sends a cookie or asks not to be cached (`DONOTCACHEPAGE`). Tracking parameters (utm_*, fbclid, gclid…) are ignored.
* A page lives 10 hours by default, so forms never keep an old nonce. One cache for all devices, or a separate one for mobile when the theme needs it.
* Every answer says what happened in the `X-Fast-Pages` header: HIT, MISS or BYPASS with the reason.

**Smart purging and preload**

* Saving a post, page or product purges that page, the home page, its archives and its terms. A stock change (also from an order) purges the product. Theme, menu, widget and Customizer changes purge everything.
* Other plugins ask for a purge with `do_action( 'noxpress_purge_page_cache' )` (everything) or `do_action( 'noxpress_purge_page_cache', array( $url ) )`.
* Background preload from the sitemap (Rank Math, Yoast or WordPress), 10 pages per minute by default, with Action Scheduler when available. Purged pages are refilled first.

**Optimizations (off until you turn them on)**

* Minify of the site's CSS and JavaScript files: one smaller copy per file, no combining, so nothing breaks the order of scripts.
* Lazy load for images, iframes and inline background images; the first images of the page load right away.
* YouTube as an image with a play button: the player and its cookies load only on click, from youtube-nocookie.com.
* Missing width / height on local images (less layout shift).
* Preload on hover through WordPress's speculative loading (6.8+), with the cart, the checkout and the account always left out.

**Moving from WP Rocket**

* Tools → Import from WP Rocket reads WP Rocket's settings (never changes them) and copies minify, lazy load, YouTube, dimensions, preload and exclusions, with a report of what was left out.
* While WP Rocket (or another page cache) is active, Fast Pages waits and says so.

**Claude through Site Bridge**

* Abilities (WordPress 6.9+): `fast-pages/status`, `fast-pages/settings-get`, `fast-pages/test-url` (read), `fast-pages/purge`, `fast-pages/preload`, `fast-pages/settings-set` (write) and `fast-pages/db-cleanup` (destructive). Turning the page cache on or off stays in WP admin.
* Site Bridge's cache flush also purges the page cache (Site Bridge 1.9.0).

**Safe by design**

* Nothing changes on activation. «Turn on page cache» asks first, writes the drop-in and the `WP_CACHE` line, and starts in test mode: cached pages answer only `?fpg-test=1` until you leave test mode.
* `wp-config.php` is changed only after the result is checked to be valid PHP, and it is restored if the write fails. Deactivation removes the drop-in, the line it added and the cache.
* `define( 'FPG_DISABLE', true );` in wp-config.php stops the drop-in, the cache writes and the optimizations; the site then works as without the plugin.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

== Installation ==

1. Install and activate the plugin. If WP Rocket is active, open **Noxpress → Fast Pages → Tools** and import its settings first, then deactivate WP Rocket.
2. On the **Overview** tab, tick the agreement and press «Turn on page cache». If wp-config.php cannot be written, the page shows the line to add by hand.
3. Check a few pages with `?fpg-test=1` (the admin bar has «This page as cached»), then press «Leave test mode».
4. Turn on the optimizations you want on the **Optimization** tab and check the site again.

== Frequently Asked Questions ==

= Does it work with Cloudflare or a host cache? =

Yes. Fast Pages answers before WordPress; a CDN in front of it keeps working as before. Two page caches inside WordPress do not work together, so Fast Pages waits while another one is active.

= My host has its own cache plugin (SiteGround, LiteSpeed). =

Use one page cache. Keep the host's object cache (Memcached, Redis): it works together with Fast Pages.

= What happens on uninstall? =

The drop-in (only if it is ours), the `WP_CACHE` line (only if Fast Pages added it), the cache folder, the settings and the scheduled events are removed. WP Rocket's settings are never touched. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.1.8 =
* Privacy fix: «YouTube in HD» loads YouTube's player before a click only when the visitor has given marketing consent (CookieYes, the WP Consent API, or a window.fpgConsent function). Without that consent, or without a consent plugin, the HD button waits for a click like the plain one.
* Pages that are not cached (a visitor with a cart, a logged-in customer, an address with a query string) now get the YouTube button too, instead of the raw YouTube iframe.
* The clicked player fills its container at 16:9, so YouTube picks its quality for the real size. Portrait videos keep their own ratio.
* A page that was being made while the whole cache was purged (for example after a settings change) is sent but no longer stored, so it cannot keep the old settings for hours.

= 1.1.7 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.1.6 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.1.5 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.1.4 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.1.3 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.1.2 =
* Fix: the preload could stay "running" at 0 pages for hours. On sites with the Action Scheduler (WooCommerce) each tick asked for the next one while it was itself still running, which the scheduler counts as already scheduled, so the job stopped after one tick. Now only a waiting tick counts, and the hourly upkeep gives a running job a missing tick.
* Fix: purged pages waiting for a refill took the whole tick, so on a shop with many product changes the main job never moved. They now take at most half of each tick while the job runs, within the same 20 s budget.
* A restart while the job runs (for example after a refresh) keeps its URL list instead of reading every sitemap again.

= 1.1.1 =
* Fix: with "The main product image shows at once" on and the WooCommerce gallery slider, the slider's viewport keeps the main image's shape until the slider has sized it. While it starts, flexslider widens its strip one frame before it sizes the slides, so the first image was drawn several screens tall and everything below jumped (layout shift 0.62 → 0.09 on a book page).

= 1.1.0 =
* New: "YouTube in HD" (youtube_hd). The video shows its largest thumbnail, and YouTube's own player takes its place as soon as it is on screen (for example when its product tab opens), so it starts at the normal player's quality instead of the lowest one of an autoplay frame made on click. Videos in hidden tabs no longer load YouTube's scripts with the page. A click before that loads the player with autoplay; a missing HD thumbnail falls back to the standard one.
* New: "The main product image shows at once" (lcp_product). Product pages preload the main gallery image (with its srcset and sizes) at high priority, and the gallery no longer waits for WooCommerce's gallery script to become visible; with the slider on, the other gallery images stay hidden until the slider wraps them. Works with or without the page cache.
* New: refresh instead of emptying (refresh, on by default). Plugin and theme updates, plugin (de)activation, menus, widgets, the Customizer, site title, WooCommerce settings and the suite's "purge all" keep the cached pages and let the preload rebuild them in the background, so visitors never meet an empty cache. A theme switch, permalink or front page change still empties it, as does the admin's "purge all". Needs the preload; without it, or from a visitor's request, the cache is emptied as before.
* New: the preload's requests carry a secret warm key (option fpg_warm, in the drop-in config), so a host cache in front of PHP (nginx FastCGI, Varnish) cannot answer them and the pages really get stored. The key is removed from the request before WordPress sees it; a wrong key is an ordinary query and nothing is stored.
* New: the preload notes the host cache headers of the home page (x-fastcgi-cache, x-cache, cf-cache-status and others), shown on the settings page with what it means, and in the status ability (host_cache, refresh_at, warm_key).
* New: header X-Fast-Pages-Stored with the time the page was stored, so a copy that a host cache replays with an old X-Fast-Pages header can be recognised.
* New: action fpg_purged( string[] $urls ) after each purge or refresh (empty = everything), for a host cache purger.

= 1.0.15 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.0.14 =
* The bundled minifier (matthiasmullie/minify) updated from 1.3.75 to 1.3.76: JavaScript regular expressions with the d, s and v flags or after an arrow function, and a regex followed by ], are kept intact; in CSS, url(#id) references (SVG fragments) are no longer treated as files.

= 1.0.13 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.0.12 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.0.11 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.0.10 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.0.9 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.0.8 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.0.7 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.0.6 =
* Security hardening (NXS-08). Image, frame, background and file tags are read and changed with WordPress's HTML parser (WordPress 6.2 and later).

= 1.0.5 =
* Security hardening (NXS-01). Update recommended. The page cache is emptied once on update.

= 1.0.4 =
* Fix: an empty wp-content/advanced-cache.php (WP Rocket leaves one behind when it is deactivated) no longer counts as another plugin's drop-in. «Turn on page cache» now replaces it, so no server access is needed after moving from WP Rocket.

= 1.0.3 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.0.2 =
* Fix: a plugin activated or updated after Fast Pages was turned on could add a private cookie (noxpress_private_cookies) that the drop-in did not know until the settings were saved again. The drop-in config is now compared with the current one on every admin page and written again when anything differs.
* Fix: an attribute set by the optimizations (e.g. loading or decoding) is replaced only once per tag, as intended.
* Noxpress Core 1.2.5.

= 1.0.1 =
* Fix: a page lives at most 12 hours in the cache. The 24 h, 48 h and "until the next purge" choices are gone (a saved one becomes 12 h): WordPress nonces in older pages stopped forms and buttons from working.
* Fix: a site whose drop-in names another copy of the plugin (a staging copy, a moved site, a symlinked plugins folder) no longer stops with "Cannot declare class FPG_Key". The drop-in now loads the plugin from the site's own plugins folder first, and a 1.0.0 drop-in is rewritten on update.
* Fix: no PHP 8.4 deprecation notice for an implicitly nullable parameter (FPG_Files).
* New: the Author Portal cookie of Revenue Splitter (rs_ptok) means "personal page", like a login. Other plugins add their own session cookies with the filter noxpress_private_cookies.

= 1.0.0 =
* First release (beta): page cache with a drop-in and test mode, smart purging, background preload from the sitemap, CSS / JS minify, lazy load for images, iframes and backgrounds, click-to-play YouTube, image dimensions, hover preload, import from WP Rocket, database cleanup, and seven abilities for Site Bridge.
