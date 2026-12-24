=== Site Bridge ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: mcp, claude, ai, remote management, woocommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.17.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Claude manages your WordPress / WooCommerce sites over MCP, from your own servers. One Hub takes Claude's connection and forwards each call, signed, to your sites. Each site decides for itself what is allowed.

== Description ==

**One connection, many sites, no service in between**

* One plugin with two roles. The **Hub** is the MCP server Claude connects to (a custom connector, OAuth 2.1 with PKCE). A **Site** is any WordPress where Claude may work. One install can be both.
* Sites are paired with the Hub by a one-time code (valid for 15 minutes). From then on every Hub → Site request is signed with Ed25519, with a timestamp and a single-use nonce, and every answer is signed back. No passwords or application passwords leave a site.
* Every tool takes a `site` id from `list_sites`. Read tools also take `site: "all"` to ask every site in one call.

**Each site decides**

* Level per site: off, read, write or admin. New sites start at read.
* Write and admin tools only run while the site's **write window** is open (15, 30 or 60 minutes, 3, 5 or 12 hours, opened by the site's owner in WP admin; the Hub may open it only when the site allows that, off by default).
* Optional **window schedule** per site (off by default): the write window opens and closes by itself on chosen days and hours (up to 3 ranges a day, past midnight too, 30 closed dates), in the site's time zone. No open stretch is longer than 12 hours. "Close now" inside a stretch pauses it until it ends. Set only in the site's own WP admin; no tool can change it.
* **Window scopes** (1.17.0): a range of the schedule can carry a scope, a short list of what may change in it (products, orders, coupons, content, media, cache, abilities and options by exact name, deletions off by default, a cap on writes per opening). Inside that range every write, whoever makes it, must fit the scope; admin tools never run. A scope is in force only once the site's owner approves it, in WP admin or in the Site Bridge app, and any change of what it allows needs a new approval. Claude can propose one with `window_scope_propose`. Three refused calls in one opening pause the range and e-mail the owner. A window opened by hand is always full.
* Tools run as an administrator chosen on the site, so WordPress's own permissions and hooks apply.
* Personal data (email, phone, address, postcode, IP) is masked by default; secrets (passwords, keys, tokens, salts) are always returned as `***`.
* Widgets and sidebars are writable only when the site's owner ticks «Widgets» in Access (off by default): one widget or sidebar per call, never with masked values.
* Optional IP lists for the site endpoint and the MCP endpoint.
* An email to the admin address after every admin-class call, and one for every change of the write window (opened, closed, paused, schedule start and end, schedule edited), on by default.

**Tools**

* Proposal: `window_scope_propose` (a pending scope for a range of the schedule; nothing is in force until the owner approves it).
* Read: `list_sites`, `site_info`, `bridge_status`, `audit_log`, `plugins_list`, `themes_list`, `option_get`, `db_tables`, `db_describe`, `db_select` (SELECT / SHOW / DESCRIBE / EXPLAIN only, with guards, optionally through a read-only database user), `rest_get`, `page_html`, `files_list`, `file_read`, `files_search`, `upload_read`, `logs_tail`, `cron_list`, `site_health`, `abilities_list`, `core_update_check`.
* Write: `rest_write` (the site's own REST API, so plugins validate and hook as usual), `option_set`, `media_upload_from_url`, `cache_flush`, `ability_run` (WordPress Abilities API, class taken from the ability's annotations), `write_window_close` (closes the window early, never opens it).
* Admin: `plugins_install` (zip only from allowed URL prefixes, by default the noxpress GitHub releases and downloads.wordpress.org), `plugins_activate`, `plugins_deactivate`, `plugins_update`, `themes_update`, `noxpress_channel_set`.
* Never: writing files, SQL writes, user or password changes, reading wp-config.php, .env, keys or backups.

**Connections and audit**

* Access tokens last 1 hour, refresh tokens 30 days with rotation and reuse detection, and the approval 90 days. Approve per scope (read / write / admin) and per site.
* Claude identifies itself with a Client ID Metadata Document (CIMD). Dynamic client registration is off by default.
* 120 calls per minute and 10,000 per day per connection (settings).
* Every call is logged on the Hub and on the site, with arguments (secrets redacted), result, time and size. Filters and CSV export. The log is kept for 90 days (setting).
* Kill switch: revoke every connection at once, or `define( 'SBR_DISABLE', true );` in wp-config.php to close every endpoint.

**Android app (beta, from 1.6.0)**

* The Site Bridge app opens and closes the write window of the Hub's sites from your phone, and shows the Hub's log.
* From 1.7.0 it also has a tab per Noxpress plugin that offers one (first: Book Feed 1.11.0+): status and "sync now", rules, an ISBN lookup with the camera and import as a draft, and notifications. The Hub runs only a short list of that plugin's abilities, through its own ability_run, so each site keeps its level and its window. Anything that changes a site needs the fingerprint; if the site's window is closed and the site lets the Hub open it, the Hub opens it for 15 minutes first (logged and emailed like any opening from the app).
* It talks only to the Hub, which opens the window the way its Sites tab does, so nothing changes on the sites. It shows only sites with level write or admin, and opens a window only where the site lets the Hub do it.
* Pairing: **App** tab on the Hub → turn the app on → **New code for a phone** → scan the QR (valid for 15 minutes, once).
* The phone makes two EC P-256 keys in the Android Keystore, which never leave it. Every request is signed (timestamp, single-use nonce). Opening a window is accepted only with the second key, which the Keystore uses only right after a fingerprint (or the screen lock) for that one request. No password or token travels, so hosts that drop the Authorization header do not matter.
* An email to the admin address after every opening from the app (setting). Devices are listed in the App tab and can be revoked.
* A Quick Settings tile opens and closes one site's window with a tap.
* The app's APK is in the noxpress releases (`nox-sba-*`).

**Before you install**

Site Bridge gives Claude remote administrator access to the sites you allow. Turn on only the roles you need, keep sites at read, and open the write window only while you work. It is provided as is, under the MIT license, with no warranty.

Works with Claude. Site Bridge is not a product of Anthropic and is not affiliated with Anthropic.

**Updates and support**

Updates arrive through the Noxpress hub like every other Noxpress plugin (beta channel until it is marked stable). It shares the "Noxpress" admin menu with the other Noxpress plugins. Support is through GitHub Issues at https://github.com/koulaxizis/noxpress/issues, with no guarantee of an answer.

== Installation ==

1. Upload the `site-bridge` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New) on the Hub and on every site. The Hub and the sites need HTTPS and pretty permalinks.
2. Activate the plugin. In **Noxpress → Site Bridge → Overview** turn on the Hub role (one install) and the Site role (every site Claude may work on). Run **Check now** under Diagnostics.
3. On each site: **Access** → choose the level and the run-as administrator → **New pairing code**.
4. On the Hub: **Sites** → paste the code → **Pair**.
5. In Claude: Settings → Connectors → Add custom connector, name "Site Bridge", URL the MCP address shown in Overview. Leave the OAuth client fields empty. Press Connect, log in to the Hub and approve.
6. Optional, the Android app: on the Hub, **App** → turn it on → **New code for a phone**, and scan the QR with the app. On each site the app should open, tick "The Hub may open this site's write window" in **Access**.

== Frequently Asked Questions ==

= Claude says the connection failed. =

Run **Check now** in Overview. The usual causes are a server that drops the Authorization header (ask the host to pass it to PHP, e.g. `CGIPassAuth On`), plain permalinks, or a server that answers /.well-known/ itself.

= A write tool is refused. =

The site's level must allow it and the site's write window must be open. Open it in **Access** on that site (or from the Hub when the site allows that).

= I changed the salts in wp-config.php. =

The secret key is sealed with the salts, so a new key pair is made and a notice asks you to pair the sites again.

= I lost my phone. =

Revoke it in the Hub's **App** tab (or turn the app off there). The phone's keys are useless without that Hub's device entry, and opening a window also needs the phone owner's fingerprint or screen lock.

= What happens on uninstall? =

Every setting, key, pairing, connection and the audit log are deleted, so no token or pairing outlives the plugin. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.17.0 =
* Window scopes: each range of the write-window schedule can carry a scope that lists what may change in it (products, orders, coupons, content, media, cache, named abilities and options, deletions, writes per opening). Every write inside the range is checked against it at the site's own gate; admin tools and destructive abilities never run in a scope; a window opened by hand stays full.
* A scope is in force only after the owner approves it (WP admin → Access, or the Site Bridge app through the Hub). Approval stores a hash of what the scope allows, so any change needs a new approval. Until then, and for ranges without a scope, the window opens as before.
* New tool `window_scope_propose`: Claude proposes a scope and a range; the owner gets an e-mail and approves or rejects it with one button. Proposals end after 14 days, at most 10 wait at once.
* Three calls outside the scope in one opening pause the range for the rest of it and e-mail the owner; the app sees the window closed.
* `list_sites`, `bridge_status` and the Hub's status show the scope in force, writes left and waiting proposals. App route `/app/scope` (fingerprint key) approves or rejects a waiting scope.
* The site status no longer logs a WordPress notice when Book Feed or Broadcast is not installed.
* Security hardening from a full review before release: one write per call (batch routes and block-theme templates are not reachable), stricter `db_select` checks and masking, bounded answers and counters, and locked updates of the device list and the scope counters.

= 1.16.6 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.16.5 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.16.4 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.16.3 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.16.2 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.16.1 =
* Security hardening from a full review before stable: stricter `db_select` checks on select lists, aliases, subqueries, sorting and value comparisons; masking of JSON, XML, `key=value` and `print_r` text, and of whole files before they are cut into windows or lines; `upload_read` masks text files; widget instances never come back encoded.
* Connections and paired phones end when the approving administrator is deleted, demoted or leaves the site; the approval screen starts with read only and no sites, and Approve opens after a short delay and a real interaction.
* The audit row is written before a tool runs (a tool does not run without it) and stays valid JSON; output printed by a tool or a REST route is discarded.
* Hub: site ids are never reused, removed sites leave every connection, requests to sites go only to checked public addresses, and a failed unpair is reported. The signing key is sealed with WordPress' own salts when wp-config.php has none of its own.
* Fewer things change through tools: `ping_sites` and related options, WooCommerce settings with any gateway id, product download files outside the uploads folder, and widget ids that differ from the route.

= 1.16.0 =
* `bridge_status` now lists who can reach the site: the paired Android app devices (name, user, paired, last used), the active Claude connector connections (client, user, created, last used, consent end, uses) and the administrators' application passwords (count and dates only, never names, values or IPs).
* Database hygiene and backup checks for an AI come from Data Migrator 1.5.0 abilities (`data-migrator/backups`, `db-health`, `drop-tables`, `delete-options`, `unschedule-cron`, `optimize-tables`), run through `ability_run` with the usual levels and write window.
* The file tools (`files_list`, `files_read`, `files_search`, `upload_read`) never enter Data Migrator's storage folder (`noxpress-data-migrator-…`) or its restore stage folders (`nm-stage-…`), wherever they sit, so its backups, jobs, logs and exports stay off-limits like other backup folders.

= 1.15.0 =
* New: ability `site-bridge/expiry-check` (read only, runs with `ability_run` at level read): when the site's TLS certificate expires, read by the server from its own host and port (issuer, names, whether it is trusted and covers the host), and when its domain registration expires, from the registry's RDAP service named in IANA's list (registrar and status, no contacts). Nothing comes from the input but `fresh`; the RDAP answer is kept 12 hours. A registry without RDAP (e.g. .gr) is reported as such.

= 1.14.1 =
* Security hardening (NXS-36): the checks added in 1.13.11 and 1.14.0 hold in more request shapes (meta wherever a request carries it, subqueries and DESCRIBE in `db_select`, column names in any case, long value lists, redirects and the site's own address during a call), and plain-text option values get the value-based masks.


= 1.14.0 =
* New: «Widgets» in Access (off by default). When the owner ticks it, `rest_write` reaches one widget (`/wp/v2/widgets`, `/wp/v2/widgets/<id>`) or one sidebar (`/wp/v2/sidebars/<id>`) per call, with level write and an open write window. A widget is written from `instance.raw` only. Where the body of a widget change still holds the masked form of one of that widget's e-mails, phones or IPv4 addresses, the real value is put back; any other masked value (`***`) is refused, so a masked e-mail or phone never replaces the real one; HTML gets an author's filter; the previous sidebars and widget instance go to the audit log. The theme layout (Customizer) stays out. `bridge_status` shows the setting.
* Privacy: while personal data is masked, widget answers leave out `instance.encoded` and `hash` (the serialized settings in base64, which the masking could not see into).

= 1.13.11 =
* Security hardening (NXS-35): masking holds for search, filters, logs, database errors and more file and value formats; the settings of Noxpress plugins and HTML an author could not save stay out of `option_set` and `rest_write` meta; the site fetches only public addresses during a call; on multisite the file, log and Site Health tools need network rights; `audit_log` arguments are masked; authorization requests are rate limited.
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.13.10 =
* Security hardening (NXS-34): more secret-bearing options and settings stay out of `option_get`/`option_set`, secrets in configuration files and logs come back masked, personal data and column names keep their masking in every query shape, `db_select` statements get a time limit, the db tools need network rights on multisite, `audit_log` shows only the current site, file search leaves the uploads and log folders out, and content written through the bridge is filtered like any author's.

= 1.13.9 =
* Security hardening (NXS-33): `db_select` accepts fewer query shapes that involve `option_value` or `meta_value` (each refusal says how to write the query instead), and database errors quote less.

= 1.13.8 =
* Security hardening (NXS-31): `rest_write` reaches only content and shop routes (an allowlist; a site can add its own with the `sbr_rest_write_routes` filter), `option_set` refuses more core options and masks the old value like `option_get`, and `upload_read` works only while the uploads folder lies inside the WordPress install.

= 1.13.7 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.13.6 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.13.5 =
* Privacy (Bible §12 «Προσωπικά δεδομένα»): suggested privacy policy text (Settings → Privacy): what Claude may read at an administrator's request, the personal data masking (on by default), the audit log and its retention.

= 1.13.4 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.13.3 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.13.2 =
* Security hardening (internal audit 2026-11, NXS-30).

= 1.13.1 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.13.0 =
* New: the actions sbr_call_start( $tool, $client, 0 ) and sbr_call_end( $tool, $status, $log_id ) around every tool run on this site, so Activity Log (1.0.0+) marks the changes Claude made through Site Bridge as such and points them to the row of this audit log. A listener that fails never changes the tool's result.
= 1.12.4 =
* Site info lists suite plugins that only the signed version list knows (Core 1.4.0).
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.12.3 =
* Security hardening (NXS-29): CSV exports are written with an empty escape character, so a cell that ends in a backslash can no longer move data into the next column when the file is opened in a spreadsheet. Update recommended.

= 1.12.2 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.12.1 =
* Security hardening (NXS-02, NXS-03, NXS-05, NXS-06, NXS-20). Update the Hub and every site. Some query shapes and option names that used to pass are now refused with a message that says what to do instead.

= 1.12.0 =
* New: automatic schedule of the write window, per site (Access → Window schedule, off by default). Up to 3 ranges a day in the site's time zone, a range may run past midnight, up to 30 closed dates. Ranges that touch count as one stretch, and no stretch may be longer than 12 hours (the longest manual window); a DST night is cut at 12 hours too. Worked out on every check, so it is right without cron; one WP-Cron event at the next change only writes the log and sends the e-mail.
* New: "Close now" inside a scheduled stretch (WP admin, Hub, app or Claude's write_window_close) pauses the schedule until that stretch ends; the next one opens as planned. Opening by hand inside a stretch keeps the later end.
* New: an e-mail to the admin address for every change of the write window: opened or closed by hand (and by whom: WP admin, Hub, app or Claude), opened or closed by the schedule, paused, and every schedule edit (before and after). Setting in Access, on by default.
* The site's status gives the Hub and the app what keeps the window open (manual / schedule), the next scheduled opening and the end of a pause; the Hub's Sites tab and list_sites show them. The Site Bridge app 1.8.0 notifies about every change.
* The schedule lives in option sbr_schedule, which no Site Bridge tool can write. Uninstall removes it and its cron event.

= 1.11.4 =
* Fix: when a site refuses or fails an app call (/app/ability, /app/window), the Hub answers 409 instead of 502. Hosts and proxies replace 5xx bodies with their own error page, so the app showed only "HTTP 502" instead of the reason.

= 1.11.3 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.11.2 =
* Plugin and theme changes (remote installs and updates, the status check) now follow wp_is_file_mod_allowed() instead of reading DISALLOW_FILE_MODS directly, so a site that blocks file changes through the file_mod_allowed filter is respected too.
* Noxpress Core 1.2.5 (the hub follows the same check).

= 1.11.1 =
* Fix: the history CSV passes every fputcsv() argument, so PHP 8.4 prints no deprecation notice into the file.

= 1.11.0 =
* New: the mobile app can work Broadcast's queue (Broadcast 1.1.0 with its post queue module on): `broadcast/queue-list` and `broadcast/status` with the read key, `broadcast/queue-send` (send, optionally with an edited text) and `broadcast/queue-reject` with the act key (fingerprint). As with Book Feed, a closed write window is opened for 15 minutes first when the site lets the Hub open it.

= 1.10.0 =
* New: Access → "No window for abilities that only add something that waits" (off by default). With level write or above, the abilities on that list run through `ability_run` while the write window is closed, so a daily routine can prepare posts without anyone opening the window. The list has one ability: `broadcast/queue-add` (Broadcast 1.0.0), whose posts wait for «Published» on the site. The write scope is still needed, and every call is in the history as before.

= 1.9.0 =
* New: `cache_flush` also purges the page cache of Fast Pages (through the suite hook `noxpress_purge_page_cache`), so one call clears every cache after a change. The result lists "page cache" when it ran.
* Noxpress Core 1.2.1: Fast Pages in the hub's catalog.

= 1.8.0 =
* New: Noxpress Core 1.2.0 adds Install all, Update all and Uninstall all to the Noxpress hub. Each opens a checklist to confirm and then works one plugin at a time through WordPress's own installer, with the usual sha256 and signature check. Install all follows the update channel and does not activate unless ticked; Uninstall all deactivates and deletes (each plugin's own uninstall runs), needs a typed word, and leaves Site Bridge and Data Migrator unticked by default.

= 1.7.1 =
* New: the phone app can preview a Book Feed rule (`book-feed/rule-preview`, read, Book Feed 1.12.0+): what it would bring on its next run, importing nothing. Only the Hub needs 1.7.1.

= 1.7.0 =
* New: the phone app can use other Noxpress plugins through the Hub, starting with Book Feed (1.11.0+). New route `app/ability` runs one ability from a short allow-list per plugin through the Hub's `ability_run`, so each site applies its level and write window as for Claude. Read abilities use the read key; the rest need the fingerprint key, and when the site's window is closed and the site lets the Hub open it, the Hub opens it for 15 minutes first (logged as `app_window_open`, emailed when that setting is on).
* New: a site's status lists the plugins the app can use there (`modules`), so the app shows their tabs only where they work. Sites need 1.7.0 for this.

= 1.6.0 =
* New: the Site Bridge Android app (beta). A new App tab on the Hub (off by default) pairs a phone with a QR code and lists the paired devices with revoke. The app sees the Hub's sites with level write or admin, opens a write window (fingerprint required, enforced by the phone's Keystore) or closes it early, and shows the Hub's log. Routes under site-bridge/v1/app/, signed per device with ECDSA P-256; nothing changes on the sites.
* New: an email to the admin address after every window opened from the app (setting, on by default).

= 1.5.1 =
* Fixed: `plugins_update` saw "no update" for a release made since the last check, because WordPress and the Noxpress manifest keep their update checks for 12 hours. It now checks afresh first, as the hub's "Check now" does.

= 1.5.0 =
* New: `bridge_status` shows the settings Claude is bound by on a site: level, write window and minutes left, whether the Hub may open it, run-as administrator, masking, admin e-mails, IP lists (on / off), rate limits, log retention and the paired Hub. Read only.
* New: `audit_log` reads the site's Site Bridge log, newest first, with filters (tool, status, side, from / to). IP addresses are masked when the site masks personal data.
* New: `write_window_close` closes the write window when the work is done. It can never open or extend it; the level, the window, run-as, IP lists and pairing stay with the owner in WP admin.
* New: `abilities_list` takes `search` (name, label or category) and `brief`, so the abilities of one plugin (e.g. `book-feed/`) come without the rest. The category is shown too.

= 1.4.0 =
* New: a 12 hour write window, for long sessions and heavy work, in Access and in the Hub's Sites list. Sites before 1.4.0 open 30 minutes when the Hub asks for 12 hours; update them too.

= 1.3.0 =
* New: Site Bridge is no longer for personal use only. It updates through the Noxpress hub (updates.json) like every other Noxpress plugin. Sites on 1.2.0 install 1.3.0 by hand once.
* New: Overview says that the plugin gives remote administrator access and that it is not affiliated with Anthropic.
* New: a card on noxpress.tech, and Site Bridge in the Noxpress hub of every site (Noxpress Core 1.1.17).
* Security: db_select no longer shows a secret option or meta value under another row's name. A query that reads option_value or meta_value must be one plain SELECT (no UNION, WITH, subquery or derived table) with option_name / meta_key as plain columns of the same table. The mysql, performance_schema and sys schemas are refused.
* Security: plugins_install refuses zip URLs with dot segments, escapes, user info, query or fragment, so "/../" can no longer leave an allowed prefix.
* Security: file tools no longer serve archives and backup copies (.zip, .tar, .gz, .7z, .rar, .jpa, .bak, .old, .swp and the like).
* Security: the approval screen warns that an approval link sent by someone else connects their account. Pairing from the Hub no longer follows redirects or reaches private addresses (except local test installs).
* Change: new installs allow plugin zips only from the noxpress GitHub releases and downloads.wordpress.org (was every github.com/koulaxizis/ repository). Saved settings are kept.

= 1.2.0 =
* New: the Hub's Sites list opens a site's write window for 15, 30 or 60 minutes, 3 or 5 hours (was 30 minutes only). Sites still on 1.0.0 open 30 minutes for 3 and 5 hours; update them too.
* Fix: after opening or closing a remote site's window, the Sites list shows the new state at once (it waited for "Check").

= 1.1.0 =
* New: 3 and 5 hour write windows, next to 15, 30 and 60 minutes.

= 1.0.0 =
* Initial release (beta).
* Hub and Site roles in one plugin; pairing with a one-time code; Ed25519-signed Hub → Site requests and answers with timestamp and nonce.
* MCP endpoint (Streamable HTTP, JSON answers) with 30 tools: read, write and admin classes; fleet reads with `site: "all"`.
* OAuth 2.1 authorization server: PKCE, CIMD, optional DCR, refresh rotation with reuse detection, 90-day approval, consent page per scope and site.
* Per-site level, write window, run-as administrator, PII masking, IP lists, admin email, read-only SQL guards and optional read-only database user.
* Audit log on Hub and site with filters and CSV export; rate limits; kill switch and SBR_DISABLE.
* Diagnostics for HTTPS, permalinks, the Authorization header, OAuth metadata, keys and file modifications.
* Greek / English admin (Noxpress Core 1.1.9 menu).
