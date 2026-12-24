=== Live Operator ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: live chat, operator, push notifications, pwa, android
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.10
License: MIT
License URI: https://opensource.org/licenses/MIT

The live chat of PurioChat Pro on your phone: an online / offline switch kept on the server, a notification for every request and message, and replies from an app.

== Description ==

PurioChat Pro shows «talk to a human» only while an operator is present, and it counts as present only while its Live Chat page is open on a screen. On a phone that page sleeps within minutes. Live Operator moves that decision to a switch on the server and gives you an app to answer from.

**Online / offline from the phone**

* One tap makes you online; visitors see the human option even with the phone in your pocket and the screen off.
* Automatic offline after 1, 2, 4, 8 (default), 12 or 24 hours, with a notification when it happens. «Extend» starts the count again.
* Optional: an open PurioChat Live Chat page also counts as online (off by default, so a forgotten computer does not keep you online).

**Weekly schedule**

* Online by itself on the days and hours you choose: up to 3 windows a day, in the site's time zone, also past midnight (22:00–02:00).
* «Go offline» inside a window pauses only that window; the next one opens as usual. Outside the schedule the switch works as before.
* Closed dates (holidays, leave), up to 30; past ones are removed by themselves.
* A notification when a window starts (can be turned off) and when it ends. Set it in the settings or in the app.

**The hours for visitors**

* The `[lop_hours]` shortcode prints the same schedule in a page, post or widget: «Monday–Friday 10:00–20:00 · Saturday–Sunday 12:00–20:00». Consecutive days with the same hours are merged by themselves, and days without hours are left out.
* `format="list"` for a list, `closed="1"` for the next closed dates, `before="Service:"` for a text in front.
* Optional: the same hours in the structured data as `hoursAvailable` on the contact points of the JSON-LD of Rank Math or Search Signals, so search engines show them.
* A module: off after activation, and an off module loads no code. Change the schedule once and the site follows, so the hours shown are the hours the chat keeps.

**Notifications for every request and message**

* Web Push sent by your own site: VAPID keys made on activation, messages encrypted end to end (RFC 8291 / 8292) with PHP's OpenSSL. No Firebase project, no Telegram, no third-party account.
* A notification for every new request and every visitor message. A conversation you claimed notifies only you.
* Optional message preview (on by default); off, the notification only says who wrote.

**Answer from the app**

* `/live-operator/` on your site: waiting, active, with the AI and recent conversations, with live waiting counters.
* Claim, take over from the AI, reply and return to the AI, through PurioChat's own operator routes: everything stays in PurioChat's inbox.
* Add it to the home screen, or use the Android app (below).

**Android app**

* One app for every site (2.0.0+): install it from the Noxpress F-Droid repository (F-Droid, Droid-ify), Obtainium or as `live-operator.apk` from the latest `nox-loa-*` release, then connect it to your site with «Connect the app» in the settings (open them on the phone) or by typing the site's address in the app.
* The plugin (1.4.0+) serves `/.well-known/assetlinks.json` with the official app's certificate by itself, so the app opens full screen with nothing to paste. Notifications show as the app's own. A fingerprint field stays for your own builds.

**Safe by design**

* Administrators only (`manage_options`, the capability PurioChat's Live Chat asks for). The app page and its REST routes are never cached.
* The switch is off after activation: nothing changes until you enable it.
* Nothing of PurioChat is written: its presence is answered through WordPress's transient filters. `define( 'LOP_DISABLE', true );` in wp-config.php stops everything and PurioChat works exactly as without the plugin.
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

== Installation ==

1. Install and activate the plugin. PurioChat Pro with Live Chat must be active.
2. In PurioChat › Live Chat, set the availability to «online». A waiting time of 300 seconds is recommended, so a request waits long enough for you to reach the phone.
3. Open **Noxpress → Live Operator**, tick «The app's switch decides when I am online» and save.
4. On the phone, open the app (or `https://your-site/live-operator/`), log in, tap «Turn on notifications» and then «Test».
5. For the Android app: install it (https://noxpress.tech/#fdroid), then open the settings on the phone and tap «Connect the app».

== Frequently Asked Questions ==

= Does it need Telegram or Firebase? =

No. Notifications go from your site straight to the phone's push service (Google's for Chrome on Android), encrypted so that only your device can read them.

= My host strips the Authorization header. Does push still work? =

Yes. The Authorization header is sent by your site to the push service, not received by it.

= The Android app shows an address bar. =

For the official app the plugin 1.4.0+ serves the fingerprint by itself; for your own build add its fingerprint in the settings. Otherwise the server does not pass `/.well-known/assetlinks.json` to WordPress. The settings page links the file; if it gives a 404, upload it by hand with the same content.

= What happens on uninstall? =

The settings, the switch state, the push keys, the devices and the transients are removed. PurioChat Pro's data and settings are never touched. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.6.10 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.6.9 =
* Security hardening: on a multisite network each site keeps its own phone subscriptions, so a new key pair on one site no longer removes another's (phones on sites other than the main one subscribe once more).
* The sealing key of the push keys uses WordPress's own salts when wp-config.php has missing or sample salts.
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.6.8 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.6.7 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.6.6 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.6.5 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.6.4 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.6.3 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.6.2 =
* Privacy (Bible §12 «Προσωπικά δεδομένα»): suggested privacy policy text (Settings → Privacy): the operator's push notifications, the end-to-end encrypted message preview, and that the chat itself is the chat plugin's.

= 1.6.1 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.6.0 =
* Other apps of this site: assetlinks.json can also declare up to 5 other Android apps of the same site (a shop's own app), each as its own statement, so they open the site's links as App Links. Settings › Android app, one «package fingerprint» pair per line.

= 1.5.5 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.5.4 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.5.3 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.5.2 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.5.1 =
* The opening hours in the structured data work with Search Signals too (the `noxpress_seo_graph` filter), so they stay after the switch from Rank Math.

= 1.5.0 =
* New: the hours for visitors. The `[lop_hours]` shortcode shows the weekly schedule in a page, post or widget, merging consecutive days with the same hours, with `format="list"`, `closed="1"` and `before="…"`. Off after activation («Hours for visitors» in the settings).
* New: optional `hoursAvailable` on the contact points of Rank Math's JSON-LD, from the same schedule.

= 1.4.0 =
* New: the Live Operator Android app 2.0.0 works with any site. The settings' Android app section has «Connect the app», which opens the app on the phone with this site filled in (the app asks before it connects), and a link to install it from F-Droid, Droid-ify or as an APK.
* New: `/.well-known/assetlinks.json` always lists the official app's signing certificate for the default package, so the app opens full screen without pasting a fingerprint. The field stays for extra fingerprints of your own builds; fingerprints already saved keep working.

= 1.3.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.3.1 =
* Fix: the app page could miss the «new app version» notice, because it read only the 50 newest releases of the repo and the app's own releases are further down among the plugin releases. It now reads 100 per page, up to 5 pages, until it finds the app's releases.
* Noxpress Core 1.2.5.

= 1.3.0 =
* New: weekly schedule. Online by itself on the days and hours you choose (up to 3 windows a day, in the site's time zone, also past midnight), with closed dates for holidays. «Go offline» inside a window pauses it until its end, and the next window opens as usual; «Go online» outside it works as before. A notification when a window starts (optional, on by default) and when it ends. Set it in Noxpress › Live Operator or from the app («Schedule»); the Android app shows it without a new version. Off by default.
* The availability is worked out on every check, so it is right even when WP-Cron runs late; one WP-Cron event at the next change only sends the notifications.

= 1.2.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.1.1 =
* Fix: a message with "<" (as in "<3") showed as "&lt;3" in the app and in the notification preview. PurioChat stores a lone "<" as an HTML entity; the app and the push now show the character again (still as plain text, never as HTML).
* The Android app 1.3.0 lights the screen and shows a heads-up for every chat notification.

= 1.1.0 =
* New: opened from the official Android app (1.1.0+), the page shows "New app version X. Download" when a newer nox-loa-* release exists. It looks at GitHub at most every 12 hours, from the phone, and stays silent on any error. In a browser, or in an app built for another site, nothing changes.

= 1.0.0 =
* Initial release.
* Server-side online / offline switch for PurioChat Pro's Live Chat, with automatic offline and a notification at the end.
* Web Push without third parties (VAPID, aes128gcm) for every new request and visitor message, with a test button.
* Operator app at /live-operator/ (installable), and Digital Asset Links for the companion Android app.
* LOP_DISABLE, bilingual admin, Noxpress hub and updates from noxpress.tech (Noxpress Core 1.1.18).
