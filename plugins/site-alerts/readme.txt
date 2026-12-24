=== Site Alerts ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: monitoring, alerts, email, woocommerce, backups
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: MIT
License URI: https://opensource.org/licenses/MIT

The site itself emails you when something is wrong: no orders for days, a sharp drop in visitors, failed scheduled jobs, sync errors, old backups or new PHP errors. One email when a problem starts, not every hour, and one when it is back to normal.

== Description ==

You should not have to open the dashboard every day to learn that the shop stopped selling, that the backups stopped three weeks ago, or that a background job has been failing since Tuesday. Site Alerts checks every hour and writes to you only when something changes.

Each check appears only when its source exists on the site, so the plugin works on any WordPress site, with or without WooCommerce:

* **Orders** (WooCommerce): no paid or on-hold order for 4 days (you choose the number). Silent while the shop is closed with Maintenance Mode or on vacation with Checkout Extras, and on a new shop that has no older orders to compare with.
* **Visitors** (Koko Analytics): the last 7 days against the median of the 4 weeks before. An alert below 40% of a usual week (you choose the share). Needs 5 weeks of data and at least 50 visitors a week.
* **WP-Cron**: events more than 3 hours late, a sign that WP-Cron stopped.
* **Scheduled jobs** (Action Scheduler): jobs that failed in the last 24 hours and pending jobs more than an hour late. Old failures are history and never alert.
* **Book Feed**: job errors of the last 24 hours, or no finished sync for 2 days while the daily sync is on.
* **Backups** (Data Migrator schedules, UpdraftPlus): a failed run, or a last backup older than its frequency plus a day. Backups made by your host leave no trace on the site and cannot be checked from here.
* **PHP errors of the suite** (Noxpress Core 1.7.0+): a fatal error in a Noxpress plugin in the last 24 hours.

Other plugins can add their own checks with the filter `noxpress_alert_checks`.

**No email flood**

* One email when a check goes from fine to alert, or when the problem changes (e.g. a new failed job).
* Silence while the same problem stays. One reminder after 3 days.
* One email when it is back to normal.
* Everything found in one run goes in one email, and at most 5 alert emails go out in 24 hours.

**When the alarm itself fails**

A site cannot email you that it cannot email, and nothing runs when WP-Cron stops. So:

* An administrator's visit to wp-admin runs the checks when the hourly run is late, and the page says so.
* The page shows the last email accepted by WordPress and the last time any email of the site failed.
* The read-only ability `site-alerts/status` (WordPress 6.9+) gives the last run, the mail results and every check, so an outside check (for example a weekly Claude routine through Site Bridge) can notice a silent site.

**Test first**

After activation the plugin is in Test mode: the checks run and show on the page, with the email that would have gone out, but nothing is sent. Press «Test email» to see that the emails reach you, then switch to Live.

**Privacy**

The emails carry counts and the names of checks, plugins and jobs, never a customer's name, email or address. Nothing is sent anywhere except with wp_mail() to the addresses you set (by default the site's administration email), through the site's own mail plugin.

== Installation ==

1. Upload the zip from noxpress.tech and activate it, or install it from the Noxpress hub.
2. Open Noxpress → Site Alerts. The plugin starts in Test mode.
3. Press «Check now», read the results, press «Test email».
4. Set the recipients and the limits if needed, then choose Live.

== Frequently Asked Questions ==

= Does it need WooCommerce? =

No. Without WooCommerce the order check is simply not listed; the other checks work on any WordPress site.

= Why did it not warn me about my host's backups? =

Backups made by the hosting company (panel, ManageWP and similar) do not leave a record on the site, so the site cannot know their age. Site Alerts checks the backups the site makes itself (Data Migrator schedules, UpdraftPlus).

= What if WP-Cron is disabled? =

If a real server cron calls wp-cron.php, the checks run as usual. If nothing calls it, they run when an administrator opens wp-admin, and the WP-Cron check reports the late events.

== Changelog ==

= 1.0.0 =
* First release (beta): checks for orders, visitors (Koko Analytics), WP-Cron, Action Scheduler, Book Feed, backups (Data Migrator, UpdraftPlus) and PHP errors of the suite; one email per change, one reminder, one «back to normal», at most 5 a day; Test mode with the email that would have gone out; test email; read-only ability site-alerts/status; filter noxpress_alert_checks.
