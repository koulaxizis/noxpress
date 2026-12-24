=== Magic Login ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: passwordless, magic link, login, email, woocommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.9
License: MIT
License URI: https://opensource.org/licenses/MIT

Passwordless login for WooCommerce customers: one button in the login form emails a one-time link that expires in minutes. The password stays as an alternative.

== Description ==

Customers forget passwords, and a forgotten password at checkout is a lost order. Magic Login adds «Email me a login link» to WooCommerce's login form. The customer writes their email, presses the button and gets a link; one click on «Log in» and they are back where they were, the checkout with their cart included.

Nothing changes after activation: the mode is off until you choose test or live.

**How it works**

* The button sits in the login form of My Account and of the classic checkout (each can be switched off). It uses the email or username already typed in the form.
* The link is valid for 5–60 minutes (default 15) and works once. A new request cancels the previous link, and a password change or reset cancels any pending one.
* The link opens the My Account page with a «Log in» button and logs in nothing by itself. Mail scanners (Outlook Safe Links, Gmail) open links before the customer does; a link that logged in on opening would be used up by them.
* After the login the customer goes back to the page where they asked for the link, and stays logged in for 14 days like «Remember me» (a setting).
* The email is a WooCommerce email («Magic Login: login link» in WooCommerce → Settings → Emails): your email template, subject and heading, sent through wp_mail, so FluentSMTP or any SMTP plugin sends it. Switching the email off hides the button.

**Safe by design**

* Customers and trade accounts only. Staff accounts (edit_posts, manage_woocommerce or manage_options: administrators, shop managers, editors, authors) never log in by link, whatever a filter says: a stolen mailbox must not open the admin.
* 256-bit random tokens; only their HMAC (with the site's salt) is stored in user meta, with the expiry. Using a link is a compare-and-delete, so two quick clicks never make two logins.
* The same answer whether the email has an account or not. Limits per account (default 3 links in 15 minutes) and per IP address (default 20 requests an hour) count every request, existing account or not. IP addresses are never stored: only a salted hash, for an hour.
* The page the link opens is sent with no-cache, `Referrer-Policy: no-referrer` and noindex; the token travels in the body of the «Log in» POST, never in the form's address.
* Test mode: the button shows only on a login form opened with `?mgl-test` in the address, and links go only to the test accounts you list. A manager is logged in and never sees a login form, so this replaces the usual "managers only" preview.
* `define( 'MGL_DISABLE', true );` in wp-config.php stops every button and link.
* A log of the newest 200 events (time, user id, event: sent, used, expired, unknown email, staff, rate limit, email not sent), without emails or IP addresses, and counts for the last 30 days.
* Suggested text for your privacy policy (Settings → Privacy). Settings export / import.
* WordPress Abilities API (WordPress 6.9+): `magic-login/status` (read only; never a token, email or IP).
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**Not covered**

* The Checkout block has no login form; customers on it log in from My Account.
* wp-login.php is left as it is.
* No account is ever created by a link request: an email without an account gets the neutral message and nothing else.

**For developers**

* Filter `mgl_user_allowed` ( bool $ok, WP_User $user ): staff stay excluded whatever it returns.
* Filter `mgl_text` ( string $text, string $key, string $lang ).
* Action `mgl_logged_in` ( int $user_id ), after WordPress's own `wp_login`.
* Templates `emails/mgl-link.php` and `emails/plain/mgl-link.php`, overridden by the theme in `yourtheme/woocommerce/emails/`.

== Installation ==

1. Upload the `magic-login` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New, or from the Noxpress hub). WooCommerce is required.
2. Activate the plugin and open **Noxpress → Magic Login**.
3. Check the email in **WooCommerce → Settings → Emails → Magic Login: login link**.
4. Choose **Test**, list a test customer's email, and open My Account with `?mgl-test` in a private window. Ask for a link, open it, log in.
5. Switch the mode to **Live**.

== Frequently Asked Questions ==

= Can an administrator log in with a link? =

No. Accounts that can edit posts or manage the shop log in with their password only. A request for such an account gets the neutral message and no email.

= What if the customer opens the link on another device? =

It works: the link is not tied to a browser. The customer logs in on the device where they press «Log in».

= What if the email never arrives? =

The customer can ask again (within the limits) or log in with their password. The log shows «The email was not sent» when wp_mail refused it; check your SMTP plugin's log.

= What happens on uninstall? =

The settings, the log, the email's WooCommerce settings, pending links and rate-limit counters are removed. No user, password or order is touched. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.1.9 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.1.8 =
* Security hardening: the answer is the same when an account reaches its request limit; only the first refused request of a window is logged; the limits are counted under a database lock; IPv6 addresses count by their /64 network; the e-mail is sent after the page.
* A password reset through WooCommerce now cancels a pending link on every supported WordPress version.
* Multisite: staff on archived or deactivated sites are also kept to the password login.
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.1.7 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.1.6 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.1.5 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.1.4 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.1.3 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.1.2 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.1.1 =
* Accessibility (WCAG 2.1 AA, 1.4.3): secondary visitor text no longer uses opacity, which brought it under the 4.5:1 contrast ratio on light themes; it keeps its smaller size and the theme's text colour.

= 1.1.0 =
* Personal data: WordPress's exporter and eraser (Tools → Export / Erase Personal Data). The export lists the account's log events and a pending link; the eraser deletes them.

= 1.0.9 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.0.8 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.0.7 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.0.6 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.0.5 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.0.4 =
* Security hardening (NXS-14). Update recommended. «Σύνδεση» works only in the browser that opened the link; a new password or e-mail address from the profile ends pending links; on multisite, staff anywhere on the network never get links.

= 1.0.3 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.0.2 =
* Fix: the limit per IP address reads REMOTE_ADDR, and CF-Connecting-IP only when the request comes from Cloudflare. Headers such as X-Forwarded-For, which any visitor can send, are no longer used, so the limit cannot be bypassed by changing them.

= 1.0.1 =
* The log option is created on activation, so a persistent object cache (Redis) never loses the first event.
* The front-end CSS loads only on a page that shows the button or the confirmation box (not in test mode without ?mgl-test, nor where a login form has the button switched off).

= 1.0.0 =
* Initial release.
* «Email me a login link» in the My Account and classic checkout login forms, with the email or username of the form.
* One-time links (256-bit, HMAC stored, 5–60 minutes), a confirmation page with a «Log in» button, back to the page of the request.
* Neutral answer, limits per account and per IP (hashed), staff never by link, links cancelled by a new link or a password change.
* WooCommerce email «Magic Login: login link» in the visitor's language (Greek / English), with HTML and plain-text templates.
* Off / test / live mode with test accounts, Greek and English visitor texts, log, privacy policy text, settings export / import, MGL_DISABLE, Abilities API status.
* Noxpress hub and updates from noxpress.tech (Noxpress Core 1.2.3).
