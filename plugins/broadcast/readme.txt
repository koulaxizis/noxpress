=== Broadcast ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: viber, channel, announcements, youtube, instagram
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.14
License: MIT
License URI: https://opensource.org/licenses/MIT

Announces your site's events on a Viber Channel: new products, a newsletter that went out, new YouTube videos, new Instagram posts and posts you prepare. A queue with approval, one template per source, no duplicates, a full history.

== Description ==

Broadcast routes events from sources to destinations through one queue. Every source and every destination is a module you switch on one by one; a module that is off loads no code.

**Sources**

* New products (WooCommerce): every product that becomes published, checked a few minutes later so fixes made right after publishing are in the post. Category filter (in / out, with subcategories), product types, only with an image. Other publishers' titles imported by Book Feed and categories hidden by Hide Catalog are left out by default. Pre-orders from Pre-Orders show their release date.
* Newsletter: MailerLite's «campaign.sent» webhook, accepted only with a valid signature, posts the email's subject (with an optional MailerLite API token; otherwise the campaign's name) and a link to the campaign's public preview, with a fixed link of your choice as the fallback. The post carries a picture: the email's first picture (with the API token) or a fixed newsletter picture from the media library. orOS Newsletter's «issue sent» notice (1.2.0) posts the issue's subject, the list and how many received it; it is signed with the list's notice key and must be at most 5 minutes old. One post per issue or campaign, even if a notice arrives twice.
* YouTube: new videos of up to five channels from their public feeds, no API key. Shorts are left out by default (the channel's «long videos» list), with a switch to include them and a separate switch for live streams.
* Instagram: new posts of your Business or Creator account through the Instagram API, with a token from your own Meta app (no app review for your own account). Checked every 30 minutes, so no webhook has to reach the site. Photos and albums by default, videos and Reels with a switch; hashtags at the end of the caption removed by default. The token renews itself every month.
* Post queue: posts prepared by a routine (for example Claude through Site Bridge, with the broadcast/queue-add ability; queue-list, queue-send and queue-reject let an app work the queue) or by you in the admin. They wait until you press «Published», on a screen that works on a phone.
* Weekly Book Feed digest (off by default): one message a week with the new titles of other publishers, instead of one post per title.

**Destination**

* Viber Channel through the Channels Post API: paste the channel's token (Developer Tools), press Connect, and the plugin registers its webhook and reads the channel and its superadmin. Pictures with a caption, text, or a bare link.
* Telegram Channel and Facebook Page show as «coming soon».

**Safe by design**

* Test mode by default: the queue fills as usual and the History shows exactly what would be sent, but nothing leaves the site.
* Approval for every source at first; after 14 days the plugin asks whether to make them automatic (it never switches on its own). The post queue always waits for «Published».
* No duplicates: every item is posted once per destination, a webhook delivered twice is ignored, and the same link is not posted to the same place twice within 7 days.
* A brake per source (5 an hour, 20 a day by default): a bulk publish waits for approval instead of flooding the channel.
* The first time a source runs, what already exists is only noted: nothing old is posted.
* Posting happens in the background (Action Scheduler or WP-Cron), with three retries, and never during a visitor's request. Nothing runs on the front end.
* The Viber token, the webhook secret and the Instagram token are sealed with the salts of wp-config.php (or set as constants), never exported and never shown in the history.
* `define( 'BRC_DISABLE', true );` in wp-config.php stops every source, every post and every webhook.
* History with filters and a CSV export (Excel Greek or standard), kept 90 days by default.
* Settings export / import (without the secrets).
* Part of the Noxpress ecosystem: shares the "Noxpress" admin menu and the Noxpress hub; updates come from noxpress.tech (GitHub releases) through WordPress's own update screens, checked with sha256 and an Ed25519 signature.

**For developers**

* Abilities (WordPress 6.9+): `broadcast/queue-add` ( text, url, image_url or attachment_id, ref ), `broadcast/queue-list`, `broadcast/queue-send` ( id, text ), `broadcast/status`.
* `brc_message` filter ( array $message, string $source, string $key ): change a message before it is queued; an empty array drops it.
* `brc_item_sent` action ( int $id, array $item ): after each post.
* REST `POST /wp-json/broadcast/v1/hook/newsletter/mailerlite` (signed), `POST /wp-json/broadcast/v1/hook/newsletter/oros` (X-Oros-Signature: sha256=HMAC-SHA256 of X-Oros-Timestamp "." body) and `POST /wp-json/broadcast/v1/viber` (Viber callbacks, signed).
* Constants `BRC_VIBER_TOKEN` and `BRC_MAILERLITE_SECRET` in wp-config.php take precedence over the saved secrets.

== Installation ==

1. Upload the `broadcast` folder to `/wp-content/plugins/` (or install the ZIP from Plugins → Add New).
2. Activate the plugin and open **Noxpress → Broadcast**.
3. In **Modules**, switch on Viber Channel and the sources you want. The mode stays «Test» until you change it.
4. In **Viber**, paste the channel token (Viber → channel info → Settings → Developer Tools) and press **Connect to Viber**.
5. In **Sources**, set the categories, the MailerLite webhook (address and secret) or the orOS Newsletter notice (address and key) and the YouTube channels. Adjust the texts in **Templates**.
6. Watch the **Queue** and the **History** in test mode, then switch the mode to live.

== Frequently Asked Questions ==

= Does it post my old products or videos? =

No. A product is posted only when it becomes published while the module is on, and the first YouTube check only notes the videos that are already there.

= Why does the newsletter post not have the subject? =

MailerLite's webhook sends the campaign's name, not its subject, and no public web-version link. The post uses the name and the fixed link you set (for example your newsletter archive). orOS Newsletter's notice carries the subject, so its posts show it.

= How are Shorts left out without an API key? =

The plugin reads the feed of the channel's «long videos» list. YouTube still lets some Shorts into that list, so each new video is also checked: one the feed links as a Short, or that opens at youtube.com/shorts/, is skipped. If the list cannot be read for a channel, it reads all uploads and checks each new video the same way; a video it cannot tell waits for your approval.

= What happens on uninstall? =

The webhook at Viber is removed, and the queue and history table, the settings, the sealed secrets, the transients and the background jobs are deleted. What was already posted stays in your channel. The shared Noxpress options stay while another Noxpress plugin is installed.

== Disclaimer ==

Use at your own risk. This plugin is free software, provided "as is", without warranty of any kind (MIT licence). Test it on a staging copy first and keep a full backup of your site and database before you install, update or remove any plugin. To the fullest extent permitted by law, there is no liability for any loss of data, orders, revenue or any other damage arising from its use.

== Changelog ==

= 1.4.14 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.4.13 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.4.12 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.4.11 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.4.10 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.4.9 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.4.8 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.4.7 =
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.4.6 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.4.5 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.4.4 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.4.3 =
* Core 1.4.0: the Noxpress hub can install suite plugins that were released after this copy of Core (read from the signed version list; a plugin counts as ours only with our Update URI).

= 1.4.2 =
* Security hardening (NXS-21): Noxpress Core 1.3.0. The update list is now signed together with each release's channel, a serial and an expiry date, so a site refuses an old, expired or altered list, a beta presented as stable, and a package older than the installed version; the hub says why. New shared security helpers. Update recommended.

= 1.4.1 =
* Security hardening (NXS-19). The history CSV quotes every cell the standard way, and secrets are sealed only when wp-config.php has its own keys.

= 1.4.0 =
* New: newsletter posts carry a picture. Neither MailerLite nor orOS sends one and Viber shows no preview for a link inside a text message, so a newsletter post went out as bare text. With «Picture from the email» on (default) and the MailerLite API token set, the first real picture of the email's HTML (https, JPEG/PNG/GIF, not a tracker or an icon under 120 px) is used; otherwise the new «Fixed newsletter picture» (chosen from the media library); otherwise text as before. orOS Newsletter issues get the fixed picture.

= 1.3.0 =
* Fix: a MailerLite post linked to the fixed link of the settings for every campaign, even with «use the campaign's preview_url» ticked, because a fixed link always won. With the box on (now the default), the post links to the campaign's public preview (`preview.mailerlite.io/preview/<account>/emails/<email>`), and the fixed link is only the fallback. A preview link on connect./dashboard.mailerlite.com, which needs signing in, is rewritten to the public host; any other link is not used.
* New: optional MailerLite API token (sealed like the other secrets, or `BRC_MAILERLITE_API_TOKEN` in wp-config.php). With it, each «campaign.sent» reads the campaign from the API (6 s, no redirects) and the post takes the email's subject instead of the campaign's internal name, and the preview link straight from MailerLite. The settings page shows the last call and its result. Without a token, or when the call fails, the webhook's own fields are used.

= 1.2.1 =
* Fix: the ability `broadcast/queue-reject` is no longer marked destructive (it only marks the item as rejected; it stays in the history). Site Bridge classed it "admin", so Reject in the Site Bridge app, which runs read and write abilities only, was refused.

= 1.2.0 =
* Newsletter: orOS Newsletter as a second provider. Route `/wp-json/broadcast/v1/hook/newsletter/oros` takes the «issue.sent» notice that orOS sends through its relay when an issue has gone out, checks X-Oros-Signature (HMAC-SHA256 of the timestamp and the raw body with the list's notice key, `hash_equals`) and a timestamp at most 5 minutes off, and queues one post per issue with the subject as its title. Placeholder {list} (the list's name) in the newsletter template.
* The notice key is sealed like the other secrets (or `BRC_OROS_SECRET` in wp-config.php) and removed on uninstall.

= 1.1.7 =
* Noxpress Core 1.2.8: a use-at-your-own-risk notice on the Noxpress hub page, and a Disclaimer section in this readme.

= 1.1.6 =
* Fix: the history CSV passes every fputcsv() argument, so PHP 8.4 prints no deprecation notice into the file.

= 1.1.5 =
* Fixed: when Instagram's list of posts leaves out the caption of a post, a waiting item without text now asks Instagram for that post on its own and takes the caption from there.
* New: the last check notes, for the five newest posts, their id, type and the length of the caption Instagram returned (no content). This helps support when a caption is missing.

= 1.1.4 =
* Fixed: with Shorts off, a YouTube Short could still enter the Queue, because YouTube lets some Shorts into the channel's «long videos» list. Every new video is now also checked: one the feed links as a Short, or that opens at youtube.com/shorts/, is skipped. The check sends the same consent cookies as the @handle lookup, so servers in the EU are not sent to the consent page, and a redirect anywhere other than the video page no longer counts as «not a Short».

= 1.1.3 =
* Fixed: Instagram pictures did not reach Viber or the Site Bridge app, so a post could go out as a bare link. Instagram's picture links are signed and often longer than 500 characters; they were cut at 500, which broke the signature. Links up to 2048 characters are now kept whole, and a longer one is dropped instead of cut.
* Changed: every check of Instagram also renews the picture link of waiting Instagram items, since Instagram's links expire.

= 1.1.2 =
* Fixed: an Instagram post could wait in the Queue with only its link and picture and no text, when Instagram gave the post without its caption at first (a caption added or edited after publishing). A waiting Instagram item without text now gets the caption on the next check, and at the latest just before it is posted. A text you wrote yourself is never replaced.

= 1.1.1 =
* Fixed: Instagram pictures showed as broken in the Queue, because Instagram's CDN does not let other sites show its images. The Queue now reads them on the server (only from Instagram's own hosts, only images) and asks for a fresh link once when the stored one has expired.
* Changed: the default Instagram template is «{text}» without the link to the Instagram post, since the Viber post already carries the picture and the caption. Saved templates stay as they are.

= 1.1.0 =
* New: module «Instagram» (source, off by default). New posts of your Instagram account (Business or Creator) through the Instagram API with Instagram Login and a token from your own Meta app, read every 30 minutes (15–120). Photos and albums by default; videos and Reels with a switch. Hashtags at the end of the caption are removed by default. A caption too long for a picture post is cut at a word so the picture and the link stay. The image is asked for again just before posting, since Instagram image links expire. The token is sealed and renewed every month; the admin warns 7 days before it expires.
* New: ability broadcast/queue-reject (drops a waiting item), for the Site Bridge app.
* Changed: the Viber connection no longer shows «0 subscribers» when Viber does not report the number.

= 1.0.4 =
* New: Viber → «Webhook on another site». When a firewall or CDN you do not control keeps Viber away from this site, set_webhook can point at any https address that answers 200 (e.g. Broadcast on another site). Posts still leave from this site; only the signed-callback note is lost.

= 1.0.3 =
* New: when Viber cannot reach the webhook at /wp-json/broadcast/v1/viber (status 1, no call reached the site), «Connect to Viber» tries the same route as /?rest_route=/broadcast/v1/viber, for hosts whose firewall or CDN keeps callers away from /wp-json/.

= 1.0.2 =
* Fix: «Connect to Viber» could fail with "set_webhook: status 1": the webhook route answered Viber's check call with 403 when it was not signed as expected. The route now answers every call with 200 and reads or stores nothing from an unsigned one (signed calls are still noted). When Viber reports status 1 again, the message says whether any call from Viber reached the site, which points to a firewall or Cloudflare rule.

= 1.0.1 =
* Fix: a YouTube @handle was not found on servers in the EU, where youtube.com answers with its cookie consent page; the lookup now skips that page. When a handle still cannot be read, the message says where to find the Channel ID (UC…).

= 1.0.0 =
* Initial release, with modules switched on one by one.
* Sources: new WooCommerce products (categories, types, image; Book Feed titles and Hide Catalog categories out by default; Pre-Orders dates), MailerLite «campaign.sent» webhook with signature check, YouTube channels without an API key and without Shorts by default, a post queue for routines and manual posts sent on «Published», and a weekly Book Feed digest.
* Destination: Viber Channel (Channels Post API) with one-click connect, webhook with signature check, pictures with captions and text.
* Queue with approval, a 14-day trial notice, dedupe, a brake per source, retries in the background, history with CSV export, templates per source.
* Test / live / off mode, BRC_DISABLE, sealed secrets, settings export / import, four abilities. Works without WooCommerce. Noxpress hub and updates from noxpress.tech (Noxpress Core 1.2.2).
