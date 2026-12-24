# Site Bridge app — changelog

## 1.9.0

* New: write-window scopes. A site card shows the scope of the open range of the schedule (name, what it allows, writes left in this opening), or that its scope still waits for approval, in which case the window is full as before.
* New: scope proposals waiting for the owner (for example from a Claude routine) show on the site card with what they allow, their range and note, and «Approve» / «Reject» buttons behind the fingerprint. Approving can only narrow what the site allows; a new range is added only on the site. Needs Site Bridge 1.17.0+ on the Hub and on the site; older sites look as before.

## 1.8.1

* Change: when Koulaxizis Apps (the app manager for all our Android apps) installed or updated the app, its own "New version" bar and notification stay quiet, since the manager already tells about new versions. Installed from the APK, the app tells as before.

## 1.8.0

* New: a notification for every change of a site's write window, without Firebase: opened or closed (from WP admin, the Hub, Claude or the schedule), its end moved, paused, the automatic schedule turned on, off or edited. The phone checks the Hub every 15 minutes (Android's shortest) and once more right after the next planned change, so the schedule's own openings and closings are told on time. Own channel "Write window", which can be silenced in Android's settings. Changes made from the app itself are not told back.
* New: each site card shows "Opened by the site's schedule", a pause of the schedule and the next scheduled opening. Needs Site Bridge 1.12.0+ on the Hub and on the site; older sites look as before.

## 1.7.1

* Fix: with the Book Feed and Broadcast tabs (4-5 tabs) the top labels were cut on narrow phones ("Broad", "Settin"). The tab row now scrolls sideways when it has more than 3 tabs, so every label shows in full; with 3 tabs it stays as before.

## 1.7.0

* New: the app is also in the Noxpress F-Droid repository (https://koulaxizis.github.io/noxpress-fdroid/), for F-Droid and Droid-ify.
* Change: when F-Droid, Droid-ify or Obtainium installed the app, its own "New version" bar and notification stay quiet, since the store already tells about new versions. Installed from the APK, the app tells as before.

## 1.6.1

* Fix: the "new version" check could miss a newer app. It read only the 50 newest releases of the repo, which also holds every plugin release; it now reads 100 per page, up to 5 pages, until it finds the app's own releases.

## 1.6.0

* New: a **Broadcast** tab on sites with Site Bridge 1.11.0+ and Broadcast 1.1.0+ (post queue module on). It lists the posts waiting in the queue, with their picture, source and why they wait. **Send** posts one now, **Edit** changes its text and sends it, **Reject** drops it; each asks for the fingerprint (act key), and a closed write window is opened for 15 minutes first when the site allows it. In test mode the tab says so and nothing reaches the channel.
* New: Broadcast notifications, on by default: about once an hour (`broadcast/queue-list`, read key) one notification per site when new posts wait. The first look only sets the starting point. A switch at the end of the tab turns them off.

## 1.5.0

* New: a notification for a newer signed app, also while the app is closed. WorkManager looks at the `nox-sba-*` releases every 12 hours; each new version is told once, and a tap (or "Download") downloads its APK in the browser. Android 13+ asks for the notification permission once, at the first start of this version.

## 1.4.0

* New: the app looks on GitHub for a newer `nox-sba-*` release (when it comes to the front, at most every 12 hours) and shows "New version X" under the header with a "Download" link to the signed APK. Nothing is installed by itself and nothing about the phone or the Hub is sent; a failed look stays silent.
* Obtainium can follow the releases too (see the README).

## 1.3.0

* New: "Preview" in the rule dialog: what the rule as filled in would bring on its next run (matching titles, already in the store, new, to be imported, and the first new titles), without saving or importing anything. Needs Book Feed 1.12.0+ on the site and Site Bridge 1.7.1+ on the Hub. Uses the read key, no fingerprint.

## 1.2.1

* New: a rule's publishing status can be "Every status except this one" (e.g. every status but «Εξαντλημένο»), as in WP admin. Before, the app kept such a rule but could not make one.

## 1.2.0

* New: a Book Feed tab, shown when a site of the Hub has Book Feed 1.11.0+ and Site Bridge 1.7.0+. The sync's state with "Sync now" and "Stop"; the rules with "Run now", new rules and changes (publisher search, title words, contributor, kind, publishing status, years, every how many days, draft or published, on/off) and delete; an ISBN lookup by typing or by scanning the barcode, with "Import as a draft" for a title the store does not have.
* Anything that changes the site asks for the fingerprint. If the site's write window is closed and the site lets the Hub open it, the Hub opens it for 15 minutes first and the app says so.
* New: Book Feed notifications (off until you turn them on): about once an hour the app asks the Hub what happened on each site with Book Feed and shows new titles, sync errors and titles that left the catalogue. No Firebase: WorkManager, with the read key.

## 1.1.0

* New: "Renew for <length> from now" on a site whose window is open. It asks for the fingerprint like opening and starts the picked length from that moment (it replaces the time left, it does not add to it). Needs no Hub change.
* Fixed: "The phone's clock is wrong" when opening, with the phone's clock right. Most likely a GET answered from a cache in front of the Hub (e.g. a CDN) brought an old "now", and the app took it as the Hub's time. GETs now carry a throwaway parameter so no cache can answer them, opening retries once after a clock refusal (a second fingerprint), and the message shows the difference in seconds.
* Debug builds are signed with a fixed debug key from the repo, so a newer debug APK installs over the old one (each CI run used a new key).

## 1.0.0

* First release (beta). Pair the phone with a Site Bridge Hub (1.6.0+) by scanning the QR of the Hub's App tab, or by pasting its code.
* Sites: every site of the Hub with level write or admin, with the state of its write window and a live countdown. Pick a length (15 minutes to 12 hours), open the window after your fingerprint or screen lock, or close it early.
* Log: the latest 50 rows of the Hub's log, for all sites or one.
* Quick Settings tile for one site: a tap opens its window (through the app, for the fingerprint) or closes it.
* Two EC P-256 keys in the Android Keystore that never leave the phone; the key that opens windows signs only right after authentication. No password, token, analytics or Firebase.
* Greek and English, from the phone's language.
