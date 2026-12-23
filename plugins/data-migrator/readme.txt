=== Data Migrator ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: backup, restore, migration, clone, woocommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.7.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Full backup of a WordPress / WooCommerce site and restore on the same or another server, at the same or another address, with no manual fixes afterwards. No external services, unless you connect your own Dropbox.

== Description ==

**Backup**

* Full (database and every file of the site), database only, files only, or a custom choice: database, uploads, themes, plugins, mu-plugins, drop-ins, languages, WordPress core, root files.
* One ZIP file, or parts of 100 MB to 2 GB for hosts with upload or file size limits. ZIP64 for archives over 4 GB.
* Runs in short steps, so it works on shared hosting with a 30-second limit and continues after a reload or a lost connection.
* Database dump in pages by primary key, one statement per line, with binary, BIT, spatial and generated columns handled; tables of other applications in the same database only when you tick them.
* Caches, other backup plugins' folders, logs and its own folder stay out by default; your own exclusion patterns in DM Settings.
* A manifest inside each archive: site address, table prefix, versions of PHP, WordPress, the database server and WooCommerce, the active plugins and theme. A CRC for every file inside the ZIP and a sha256 for every part.
* Optional check of the WordPress core files against the official checksums (api.wordpress.org), and a warning for unknown PHP files in the site's root.

**Scheduled backups**

* Up to three schedules: database only or full, every day, week or month, at a time in the site's time zone (a quiet hour, 03:00 by default).
* They run in the background, without an open browser: short steps of at most 10 seconds, one after the other, through WP-Cron or the Action Scheduler of WooCommerce. A visit-free site needs a real cron job; the page says so when a run is late.
* They never take the site down: one job at a time (a manual backup or a restore makes the schedule wait), a free-space check before the archive is written, and a hard stop that deletes the unfinished backup when the free disk space falls under 256 MB.
* Retention: the last N backups of each schedule and a size limit for all scheduled backups together (5 GB by default). Manual backups are never deleted, and a failed run never removes the last good backup.
* The backups stay in the same private folder with the others: download them from the list with one click. If the folder turns out to be downloadable, the schedules pause.
* An email to the site's administrator when a run fails or is skipped (or after every run). Text and a link to the admin only, never the backup.

**Encryption (optional, off by default)**

* Turn it on in DM Settings to encrypt every new backup, scheduled ones included, with a password: AES-256 in the WinZip format, so the archive also opens with the password in 7-Zip, WinZip or macOS Archive Utility. Each file has its own salt and an HMAC check.
* The password is stored sealed with the keys of wp-config.php, or set as `define( 'NM_BACKUP_PASSWORD', '…' );` in wp-config.php. A "Generate password" button makes a strong one. At least 12 characters.
* **If the password is lost, the encrypted backups cannot be opened in any way.** Keep it in a password manager, away from the site.
* The restore, the analysis and the installer ask for the password of an encrypted backup (the stored one is tried first). A backup made on another site registers without it and asks for it at the analysis.
* What is not hidden: the names and sizes of the files inside the ZIP, and a small plain header (`nm/encrypted.json`: backup id, date, address, parts). The SQL dump is in plain text in the private work folder for the few seconds until it is in the archive.
* It never falls back to an unencrypted backup: with encryption on and the password missing or unreadable (e.g. the keys in wp-config.php changed), or without PHP's OpenSSL extension, the backup does not start and a scheduled run emails the administrator.
* Cost: about 3 ms of extra CPU per file inside the archive (10,000 files take about half a minute more), plus the encryption of the data itself.

**Dropbox (optional, off until you connect it)**

* Each site connects the Dropbox account its owner picks, in DM Settings. The site talks to Dropbox directly; nothing goes through a server of ours.
* The app has "App folder" access only: the site sees `Apps/<app name>/` and nothing else of the account. Each site keeps its backups in its own subfolder, named after its address.
* Connecting: press Connect, allow the app on the Dropbox page that opens, and paste the code Dropbox shows back on the site (OAuth 2 with PKCE, no redirect and no app secret). The app key is the suite's shared one, or your own app's key typed in DM Settings, or `define( 'NM_DROPBOX_APP_KEY', '…' );` in wp-config.php.
* The refresh token is stored sealed with the keys of wp-config.php, or set as `define( 'NM_DROPBOX_TOKEN', '…' );` in wp-config.php. Without real keys in wp-config.php the site refuses to store it. It never goes into a backup, a log, a job file or an email. Disconnect revokes it at Dropbox.
* Where each backup goes: only on the server (the default), on the server and in Dropbox, or only in Dropbox. For manual backups, schedules and `wp data-migrator backup --dest=local|both|remote`. "Only in Dropbox" deletes the copy on the server only after the upload is checked against Dropbox's own hash and size.
* Backups sent to Dropbox are encrypted by default with the backup password (see Encryption); you can turn that off in DM Settings. Without a password the backup does not start. While it is on, an unencrypted backup already on the server is not sent to Dropbox: make a new one with Dropbox as its destination.
* Uploads in pieces of 4, 8 or 16 MB (8 by default), in the same short steps as the backup, with retries after a lost answer or a "too many requests". If the upload fails, the backup stays on the server and the list says so; "Send to Dropbox" tries again.
* Optional Dropbox folder (DM Settings, or `define( 'NM_DROPBOX_FOLDER', 'wordpress' );` in wp-config.php): empty puts each site at the app folder's root (/<site>/, as before); with a folder such as `wordpress` every site goes to /wordpress/<site>/, so one Dropbox app can hold all your sites next to other files. The site then lists, reads and deletes only inside that folder. 1 to 3 levels of lowercase letters, digits, `.`, `_` and `-`, up to 80 characters. Changing it moves nothing: older backups stay where they are, still listed, until you delete them by hand; retention counts only the folder in use.
* Each schedule keeps its own number of backups in Dropbox, and an optional size limit for all scheduled backups in Dropbox together (no limit by default).
* "Read backups in Dropbox" lists what the folder holds, including backups of a site you are moving from. "Get from Dropbox" brings a backup back to the server (checked with sha256) for a restore; you can also download it straight from Dropbox.

**Restore and migration**

* Upload a backup from any site (in small chunks, so the server's upload limit does not matter) or pick one already on the server.
* **Analysis first**, changing nothing: every file's CRC, the SQL, the PHP, WordPress and database versions, max_allowed_packet, disk space, and what will change.
* Change of address with every variant of the old URL replaced (http / https, www, protocol-relative, JSON-escaped, URL-encoded) and the old server paths, in serialized data too (lengths are recounted; a broken serialized value is left as it was).
* Change of table prefix, including the roles option and the user meta keys.
* The database is imported into temporary tables and swapped in at once; files are staged and moved into place. The site is in maintenance mode only for those last seconds.
* **Undo with one click**: the replaced tables and files are kept until you finalize. A failure while swapping undoes the restore by itself.
* After the restore: the object cache and the rewrite rules are rebuilt, and on WooCommerce the product lookup tables are regenerated.
* Search engine visibility (blog_public) chosen on the plan: a copy on a staging address stays hidden.
* The restore runs through its own runner, so it finishes even while the plugins and users of the site are being replaced. It needs a one-time recovery code shown when it starts.

**Empty server**

* A one-file installer (`nm-installer.php`) for a server with no WordPress: upload it with the backup's parts, open it in the browser, give the one-time key and the database details. It writes a new wp-config.php with fresh keys, restores the site at the new address and deletes itself and the archive at the end.
* The key is valid for 7 days; 5 wrong attempts lock the installer for 15 minutes.

**Safety**

* Backups are kept outside the web root when the host allows it; otherwise in a folder under uploads with a random name, a deny .htaccess and web.config, and an HTTP self-test that warns if the folder can be downloaded.
* Downloads only from the admin, for administrators, with a nonce. File names are checked against strict patterns on every read and delete.
* wp-config.php, .maintenance and the plugin's own folder are never taken from an archive.

**WP-CLI**

* `wp data-migrator backup [--scope=full|db|files] [--part-mb=<mb>] [--note=<text>] [--dest=local|both|remote]`
* `wp data-migrator import <file>...`, `list`, `verify <id>`, `delete <id>`, `check`
* `wp data-migrator restore <id> [--new-url=<url>] [--local] [--bare] [--db-only|--files-only] [--blog-public=<0|1>] [--salts] [--password | --password-file=<file>] [--dry-run] [--yes]`
* `verify` and `restore` take `--password` (asks for it, without echo, or reads one line from STDIN) or `--password-file=<file>` for an encrypted backup; without either they use the stored password. A password is never given as a value on the command line, where other users of the server could read it.
* `wp data-migrator undo`, `wp data-migrator finalize`
* `wp data-migrator schedule list`, `wp data-migrator schedule run <id>`

== Installation ==

1. Upload the `data-migrator` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New) and activate it.
2. **Noxpress → Αντίγραφα** (Backups): choose what to back up and press Create. Download the file(s) when it ends.
3. To move the site: install the plugin on the new WordPress, **Noxpress → Επαναφορά** (Restore), upload the backup, press Analyse, check the plan and the new address, and start. Or, on an empty server, use the installer from the backup's row.

== Frequently Asked Questions ==

= Does it work without WooCommerce? =

Yes. It backs up and restores any single-site WordPress. The WooCommerce steps run only when WooCommerce is active.

= The scheduled backup did not run on time. =

WP-Cron runs only when someone visits the site. On a quiet site ask the host for a real cron job that calls `wp-cron.php` every 5 minutes. On hosts that block requests from the site to itself, the backup still advances, one step per minute.

= I forgot the password of an encrypted backup. =

It cannot be recovered: there is no master key and no reset. Backups made with another password still open with theirs. To restore an encrypted backup on a site where the stored password is different, type the backup's own password on the Restore page.

= Multisite? =

Not in 1.0.0. On a network the plugin shows a notice and does nothing.

= Who can sign in after a restore? =

The users of the backup. The plan names the backup's administrators.

= Something is wrong after the restore. =

Press **Undo** on the Restore page (or `wp data-migrator undo`). The site goes back to how it was before the restore. When everything is fine, press **Finalize** to delete the undo data.

= What happens on uninstall? =

Settings, jobs, work files, logs and any undo data are deleted, and so is the stored Dropbox token (it is not revoked: press Disconnect first if you want that). Backups in Dropbox stay where they are. The backups are deleted too, unless "Keep backups" is ticked in DM Settings. The stored encryption password is always deleted: kept encrypted backups need their password typed in. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.7.0 =
* Security hardening of the installer: it puts a placeholder wp-config.php in place before any WordPress file goes live, adds rules against listing and downloading in the site folder (.htaccess, web.config, an empty index.php), moves the backup parts into its work folder once the key is given, and keeps that folder above the web root when it can (with a random name either way). It deletes the decrypted data when an install stops or the installer expires, and says where the backup parts are.
* The installer changes its state under a lock; the language choice lives in a cookie.
* Encrypted backups: the name of every file in the archive is now authenticated with the password too (a tag in the ZIP's central directory, which 7-Zip, WinZip and macOS skip). The restore, the analysis and the installer refuse a file whose name does not match; older encrypted backups still restore as before.
* The analysis checks the parts against the checksums of the encrypted manifest, and the disk space for the database before it unpacks it.
* Archive reading never unpacks more than an entry's stated size, checks that each entry of the directory points to the file of the same name, and refuses names with control characters; the undo journal is read exactly as it is written.
* The SQL chunks of a restore are deleted as soon as they are imported.
* The backup password is stored only when wp-config.php has real salts (otherwise use NM_BACKUP_PASSWORD); the option is now nm_crypt_pass (moved over automatically) and is never in a backup.
* drop-tables refuses every table of another WordPress install or network site in the same database, and accepts as the copy before a drop only a recent backup that this site made itself, with its list of tables. The backups ability shows each backup's address and origin.
* Reading backups in Dropbox marks a local backup as stored there only when the content of every part matches.
* WP-CLI: `--password` now asks for the password (or reads it from STDIN) and `--password-file=<file>` reads it from a file; a password given as a value on the command line is refused. Notes and addresses from a backup are printed without control characters, and imported notes are cleaned.
* Ability output that lists text written elsewhere (backups, db-health, delete-options, unschedule-cron) says so for AI clients.

= 1.6.0 =
* `data-migrator/db-health`: a table counts as used only when a code file (php, inc, sql) of an active plugin, mu-plugin or theme names it. A data file such as a JSON list of other plugins' tables (WP-Optimize's plugin.json) no longer marks hundreds of tables "in_use". A table that only an inactive plugin or theme names gets the new verdict `named_by_inactive`, with the file; `drop-tables` drops it only with `allow_inactive: true`.
* A plugin table whose name merely ends in `_posts`, `_users`, `_terms`, … (aioseo_posts, mailpoet_newsletter_posts) is no longer refused as "a core table with another prefix". That refusal now needs a real second WordPress install or network site: a table with the same prefix and `options` or `posts`.
* `data-migrator/drop-tables`: the backup made before a drop follows the Dropbox destination of a manual backup when Dropbox is connected, or the new `dest` (local, both, remote), and is encrypted like any copy for Dropbox. The archive is finished before the drop; the upload goes on in the background, and with `remote` the local copy is deleted once Dropbox has it, verified.
* New ability `data-migrator/backup-upload`: sends an existing backup to Dropbox, and with `remove_local` deletes its local parts once Dropbox has them all, verified. An unencrypted backup is refused while Dropbox copies are encrypted.
* New ability `data-migrator/schedules`: lists, adds, changes and deletes scheduled backups (database only or full, daily/weekly/monthly, keep, Dropbox destination), dry run by default. `data-migrator/backups` lists the schedules too.

= 1.5.1 =
* `data-migrator/drop-tables` also takes a table name without the site's table prefix (the `short` name `db-health` lists) and reads it with the prefix. Before, such names were all refused as "no such table". A name that is still not a table now says to give the full name.
* `data-migrator/backups`: the core integrity entry now lists the file names (up to 50 each) next to the counts and says what it means: WordPress core files checked against the official checksums when the backup was taken, not the backup's own files.

= 1.5.0 =
* New abilities (WordPress 6.9+, `manage_options`), e.g. for Site Bridge's `ability_run`: `data-migrator/backups` (backups with status, parts on disk, Dropbox copy and upload time, tables with rows, files, integrity; optional sha256 check; exports), `data-migrator/db-health` (table sizes and free space, tables no installed code uses, autoload size and top options, option counts by prefix, cron hooks nothing listens to), `data-migrator/drop-tables`, `data-migrator/delete-options`, `data-migrator/unschedule-cron` and `data-migrator/optimize-tables`.
* Every write ability is a dry run unless `dry_run` is false, and nothing is deleted before its copy exists: tables go into a normal backup of exactly those tables (restorable from Backups), options and cron events into a JSON export in the storage folder. WordPress core, WooCommerce and Noxpress data are refused, and so are tables any installed plugin or theme still names.
* Backups now record rows per table and file bytes in their metadata.

= 1.4.4 =
* Dropbox: the suite's shared Dropbox app is now built in, so a site connects its own Dropbox without creating an app first. Your own app key in DM Settings or `NM_DROPBOX_APP_KEY` still takes precedence; a site connected with its own key stays connected.

= 1.4.3 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.4.2 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.4.1 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.4.0 =
* New: optional "Dropbox folder" setting next to the app key (or the constant `NM_DROPBOX_FOLDER`), so several sites can share one Dropbox app under one subfolder, such as /wordpress/<site>/. Empty keeps today's layout (/<site>/ at the app folder's root), so existing sites work unchanged.
* With a folder set, "Read backups in Dropbox" lists only that folder, never the whole app folder, and retention and every delete stay inside /<folder>/<site>/.
* Each backup remembers the Dropbox folder it went to: after a change, older backups stay where they are and can still be downloaded or deleted by hand; a line in DM Settings says how many are left there. A constant with an invalid value stops every Dropbox request instead of falling back to the root.

= 1.3.4 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.3.3 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.3.2 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.3.1 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.3.0 =
* New: optional backups to your own Dropbox (App folder only). Connect in DM Settings with a pasted code (OAuth 2 with PKCE); the token is sealed with the keys of wp-config.php or set as a constant, and never goes into a backup.
* New: choose where each backup goes (server, server and Dropbox, only Dropbox) for manual backups, schedules and WP-CLI (`--dest`). Dropbox copies are encrypted by default; the server copy is deleted only after a checked upload.
* New: uploads in pieces of 4/8/16 MB with retries, per-schedule retention in Dropbox and an optional size limit, "Read backups in Dropbox", "Send to Dropbox" and "Get from Dropbox".
* The database dump now skips the plugin's own Dropbox token rows.

= 1.2.4 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.2.3 =
* Security hardening (NXS-12, NXS-13, NXS-27). Update recommended. An encrypted backup refuses entries that are not encrypted; the installer's form always posts to itself on the same host and locks out only the address that typed wrong keys; deeply nested serialized values are replaced safely.

= 1.2.2 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.2.1 =
* Fix: uninstall keeps the suite's shared settings (update channel, version list, hub notices) while any Noxpress plugin is still installed. Its list missed the 12 newest plugins, so uninstalling Data Migrator could switch a site from Beta back to Stable.

= 1.2.0 =
* Optional backup encryption (beta), off by default: AES-256 (WinZip AE-2), readable by 7-Zip, WinZip and macOS, with a password stored sealed or set in wp-config.php (`NM_BACKUP_PASSWORD`), and a password generator.
* Encrypted backups in the analysis, the restore, the installer and WP-CLI (`--password`); uploaded encrypted backups register without the password.
* `wp data-migrator list` shows whether a backup is encrypted.

= 1.1.0 =
* Scheduled backups (beta): database only or full, daily, weekly or monthly, in the background, with retention per schedule, a size limit for all scheduled backups, and an email when a run fails.
* Backups stop and delete the unfinished archive when the free disk space falls under 256 MB; scheduled backups check the space before they write.
* WP-CLI: `wp data-migrator schedule list|run`.
* Fix: the Save button of DM Settings read "Storage" in English.

= 1.0.0 =
* Rewritten from scratch (beta).
* Resumable backup in short steps: streaming ZIP with ZIP64 and parts, paged SQL dump, manifest with checksums.
* Restore and migration with analysis first, serialized-safe URL and path replacement, table prefix change, temporary tables and an atomic swap, staged files, undo and finalize.
* Standalone restore runner with a one-time recovery code; installer for an empty server with a one-time key.
* Post-restore cache, rewrite and WooCommerce lookup table rebuild.
* Private storage folder with an HTTP self-test; WordPress core checksum check.
* WP-CLI commands; Greek / English admin (Noxpress menu).
