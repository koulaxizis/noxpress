=== Cookie Choices ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: cookies, consent, gdpr, cookie banner, consent mode
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.4
License: MIT
License URI: https://opensource.org/licenses/MIT

A cookie consent banner with three equal buttons (Accept all, Reject all, Settings) that holds back third-party scripts and iframes until the visitor chooses. Google Consent Mode v2, WP Consent API, a consent log without IP addresses and a cookie table for the policy page. Works with page caches.

== Description ==

A consent banner should ask a real question: the "Reject all" button is as easy to find and press as "Accept all", and nothing that tracks the visitor runs before the answer. Cookie Choices does that, and keeps working when pages come from a page cache.

**The banner**

* Three buttons of the same size, colour and weight: «Accept all», «Reject all», «Settings» (Hellenic DPA Recommendations 1/2020, EDPB cookie banner taskforce 2023). No close button that means "yes", no cookie wall, no dark overlay.
* Settings: Necessary (always on), Preferences, Statistics, Marketing, every switch off by default, with the cookies and the services of each category (name, provider, purpose, duration, recipients, privacy policy, transfer outside the EU).
* The same lifetime for accept and reject: 6 months. A new policy version asks everyone again.
* A small «Cookie settings» button bottom left or right, or only the `[ckc_settings]` link. `[ckc_cookie_list]` prints the cookie table on the policy page, from the same list as the banner.
* Greek and English, following the page language (Visitor Language `/en/` included).
* Keyboard and screen readers: dialog roles, focus on the first button, Esc closes the settings, WCAG AA contrast. Inline CSS and script, no extra file, font or third-party call, no layout shift.

**Nothing before consent**

* Script handles and URL patterns of the services in the list, and the known trackers (Google Analytics and Tag Manager, Meta Pixel, Google Ads, LinkedIn, TikTok, Pinterest, X, Hotjar, Clarity), are printed inert and start in the browser after the choice, without a reload.
* Iframes of YouTube, Vimeo, Spotify, SoundCloud, Google Maps, Instagram and others become a «Load only this» placeholder until Marketing consent. YouTube loads from youtube-nocookie.com.
* Code you paste per category (for example the Google Analytics snippet) runs only after that category is allowed.
* Withdrawing a category deletes its first-party cookies and storage keys and reloads the page.
* The HTML is the same for every visitor and every decision is taken in the browser, so Fast Pages, WP Rocket or Cloudflare keep serving one correct page.

**Signals to other code**

* Google Consent Mode v2: «denied» defaults before any tag, then «update» after the choice and on every page. Basic mode by default (Google tags wait for the choice); advanced mode as an option.
* WP Consent API: Cookie Choices registers as an opt-in consent plugin and sets the consent of every category, so WooCommerce, Site Kit and other plugins that use the API follow it. Cookies registered with `wp_add_cookie_info()` appear in the list.
* Events `ckc_consent_change` and `fpg_consent_change` (Fast Pages), `window.ckcConsent`, a `ckc_consent_update` dataLayer event. Theme Patcher's consent gate starts with the same choice.
* Other Noxpress plugins add their cookies with the filter `noxpress_cookie_info`.

**Consent log without personal data**

Every choice is stored with a random code (also in the visitor's settings, so they can tell it to you), the time, the categories, the policy version, a hash of the banner text and the language. No IP address, browser or user. Kept 3 years or 200,000 rows (you choose), CSV export, search by code. Automated requests cannot flood it: at most 6 records a minute per visitor (counted for 60 seconds under a keyed hash of the address, never stored in the log), a site-wide limit per minute, and the records refused today are shown on the Log tab.

**The cookie list**

Import a JSON file (format "cookie-choices/1", services and cookies) or a CSV of cookies, or read the list of CookieYes. Export it back as JSON.

**Page check**

«Page check» opens the main pages in a hidden iframe in your own browser, without consent, and lists the cookies and storage keys that are not in the list and the third parties that loaded something before consent. No outside scanner.

**Switching from CookieYes**

While CookieYes is active, Cookie Choices stays in Test: only administrators see its banner. One confirmed step turns it on for everyone, deactivates CookieYes and purges the page cache, so the site is never without a banner or with two. Visitors are asked once more, because their CookieYes choices are not in the new log.

**Test first**

After activation the plugin is in Test mode: only administrators see the banner and the blocking. Switch to Live in Settings (or with the switch from CookieYes).

== Installation ==

1. Upload the zip from noxpress.tech and activate it, or install it from the Noxpress hub.
2. Open Noxpress → Cookie Choices. The plugin starts in Test mode.
3. Import your cookie list (or from CookieYes), set the policy page and put `[ckc_cookie_list]` on it.
4. Open the site as administrator, try the banner, run «Page check».
5. Choose Live, or press «Switch now» if CookieYes is active.

== Frequently Asked Questions ==

= Does it work with a page cache? =

Yes. The page is the same for everyone; the browser reads the visitor's choice and starts what was allowed. The ckc_consent cookie must not be added to the cookies that bypass the cache.

= Does it need WooCommerce? =

No. It works on any WordPress site.

= Can it block a script that another plugin adds in a way it cannot see? =

Only what reaches the page HTML (script handles, script tags, iframes) can be held back. Run «Page check» after every change of plugins.

= Does it support IAB TCF or geo-targeting? =

Not in 1.0.0: the banner is shown to every visitor.

== Changelog ==

= 1.0.4 =
* Fix: «Switch now», saving the settings, a new policy version and a list import now empty the Fast Pages cache at once. Before, the cache was refreshed page by page, so visitors kept seeing the old cookie banner for a while. A server cache of the host (for example nginx FastCGI) is outside the plugin: the message after «Switch now» now says to empty it too.

= 1.0.3 =
* Fix: the floating «cookie settings» button no longer sits on top of the theme's back-to-top button. With Astra's back-to-top button on the same side, it moves just above it; with the Visitor Language switch on the same side, it moves above that too. Other themes keep the corner position.

= 1.0.2 =
* Fix: a script handle in the cookie list now follows the list's category also when Theme Patcher's consent gate has already held it back with its own categories. Before, such a script (for example MailerLite's universal.js gated as «functional analytics») loaded on Preferences consent although the list put it under Marketing. Handles that are not in the list stay as Theme Patcher left them.
* Cookie settings: the services of a category are listed one per line.
* Fix: an embed with width="100%" (Spotify, SoundCloud) was read as 100 px, so its placeholder and the player after consent were cut to a narrow column. A width in percent now keeps the full width and the iframe's own height.
* New: the «Cookie settings» button can sit bottom right, for themes with a scroll-to-top button bottom left.

= 1.0.0 =
* First release (beta): banner with three equal buttons, settings with four categories and the cookie list, floating button, [ckc_settings] and [ckc_cookie_list]; client-side blocking of script handles, URL patterns, known trackers and embed iframes (click-to-load); code per category; Google Consent Mode v2 (basic / advanced); WP Consent API; consent log without IP with CSV export and search; import JSON / CSV / CookieYes and export; page check in the admin's browser; one-step switch from CookieYes; Site Alerts and suite status checks; read-only ability cookie-choices/status; filter noxpress_cookie_info.
