=== Mail Relay ===
Contributors: koulaxizis
Donate link: https://noxpress.tech/support/
Tags: smtp, email, mail log, proton mail, deliverability
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.13
License: MIT
License URI: https://opensource.org/licenses/MIT

Every email of your site through the account you choose: SMTP (with a ready setup for Proton Mail) or Brevo, Mailgun, SendGrid, Postmark and Amazon SES, with a backup connection and a sent log that shows which plugin sent each mail.

== Description ==

WordPress sends mail with the server's mail() function, which many mailboxes treat as spam or never receive. Mail Relay sends every mail of the site (WordPress, WooCommerce, every plugin) through a real mail account, and keeps a log so you can see what went out, what failed and why.

Nothing changes after activation: sending through Mail Relay stays off until you set up a connection, send a test that arrives, and turn it on.

**Connections**

* SMTP, with ready setups for Proton Mail (smtp.protonmail.ch, STARTTLS, with the SMTP token Proton gives you per address), Gmail / Google Workspace (app password), Microsoft 365 and your hosting's mail server, or any other server.
* HTTP APIs: Brevo, Mailgun (US or EU), SendGrid, Postmark, Amazon SES (v2, Signature Version 4). Each endpoint is fixed in the code.
* A backup connection: when the primary fails, the same mail is tried at once through the backup, and the caller of wp_mail() gets the final result.
* WordPress's own wp_mail() and PHPMailer stay in charge: the plugin does not replace wp_mail(), so headers, attachments, HTML and text parts are exactly what WordPress builds.
* While FluentSMTP, WP Mail SMTP, Post SMTP or another mail plugin is active, sending through Mail Relay cannot be turned on, so mail never goes out twice or from the wrong account.
* The From address can be forced on every mail (Proton Mail and the APIs refuse other senders); the original From of a plugin becomes Reply-To.

**Passwords and keys**

* A constant in wp-config.php wins: MRL_PRIMARY_SECRET, MRL_BACKUP_SECRET. It is only used for the connection it is tied to, with a pin signed with your salts (so real salts are needed for constants too). Only an administrator who can change the site's files ties it, by saving the connection (the first time and after a change of server, user or provider). When file editing is off, add define( 'MRL_ALLOW_PIN', true ); to wp-config.php for a moment, save the connection, then remove it.
* Otherwise the secret is sealed with AES-256-GCM under a key made from your wp-config.php salts. Without real salts or OpenSSL it is not stored at all and the page asks for the constant.
* Never shown again (an empty field keeps the current one), never in the settings backup, the log, an error message or PHPMailer's debug output.
* Deleted by itself when the server, the user or the provider changes, so a password typed for one server never goes to another.
* A password is only sent over SSL or STARTTLS, with the certificate checked. The SMTP server must be a public address, and the connection goes to the very address that was checked; a local relay needs MRL_ALLOW_LOCAL_SMTP and no password.

**Sent log**

* Date, status (sent, failed, held), connection, recipients, subject, source (plugin, theme, WordPress or the WooCommerce email, e.g. woocommerce:customer_processing_order), attachment names and sizes, error.
* The content of mails is not kept, unless you turn it on. Then it is kept sealed for 7 days, for viewing and resending, and never for sensitive mails: password reset, new user, email change and privacy confirmations, recovery mode, any mail with a key=, token=, nonce= or login link, and whatever the noxpress_mail_sensitive filter marks. Attachments are never kept.
* Rows are deleted after 30 days (1–90). Tools → Export / Erase Personal Data find and delete the rows of an address.
* Only administrators (manage_options) see the log and the settings; on multisite only network administrators (manage_network_options), since whoever sets the connection receives every mail of the site.
* CSV export of the log (without content).

**When mail fails**

* A banner in the admin while there are failures of the last 24 hours you have not seen.
* At most one summary email an hour (counts and the last error only), through the primary, the backup and, last, the server's mail().
* Site Bridge reads the state and the log through two read-only abilities, with masked recipients and never the content.

**Staging guard**

When the address of the site changes (a staging copy, a move with Data Migrator), sending pauses and mails are logged as «held», so a test site never mails real customers. One click confirms the new address.

**Tools**

* Test email through the primary or the backup.
* SPF, DKIM and DMARC check of the From domain (read only).
* Import of the non-secret settings from FluentSMTP (server, port, encryption, user, sender). Passwords and keys are typed again.
* Settings backup to JSON, without secrets.

**Developers**

* noxpress_mail_sensitive( bool $sensitive, array $atts ): mark a mail as sensitive (no content kept, no resend).
* mrl_mail_source( string $source, string $file ): the source written in the log.
* Abilities (WordPress 6.9+): mail-relay/status, mail-relay/log.
* MRL_DISABLE in wp-config.php: WordPress sends as without the plugin.

What is not in 1.0.0: OAuth sign-in for Gmail and Microsoft 365 (their SMTP with an app password works), a send queue, DKIM signing by the site itself.

== Installation ==

1. Install and activate. Nothing changes yet.
2. Noxpress → Mail Relay → Connection: the sender and the primary connection (for Proton Mail: the preset, your address as user and the SMTP token as password).
3. Tools → Test email. When it arrives, deactivate your old mail plugin, then Connection → Turn on.

== Changelog ==

= 1.0.13 =
* Noxpress Core 1.7.0: one mode (off, test, live) for every suite plugin, and a read-only «Suite status» panel in the hub for administrators (mode, latest PHP error from the plugin's folder, missing settings), also as the ability noxpress/suite-status.

= 1.0.12 =
* Noxpress Core 1.6.7: a beta picked in the hub is installed only from the hub's own link, on the update screen.

= 1.0.11 =
* Noxpress Core 1.6.6: requests to outside addresses are refused when WordPress would send them through a proxy, since the connection then cannot be tied to the checked address.

= 1.0.10 =
* Noxpress Core 1.6.5: suite plugins install only from their signed releases. While no valid signed release is available, the install is refused instead of falling back to WordPress.org.

= 1.0.9 =
* Noxpress Core 1.6.4: requests to outside addresses are refused when the server has no cURL (their connection cannot be tied to the checked address), and the site's own host is trusted only at its own scheme and port.

= 1.0.8 =
* Noxpress Core 1.6.3 (security hardening): addresses whose host name ends with a dot are refused, so the connection check of 1.6.2 always applies.

= 1.0.7 =
* Noxpress Core 1.6.2 (security hardening): requests to addresses that come from settings or other sites connect only to the addresses that were checked as public, redirects included, so a DNS answer that changes in between (DNS rebinding) cannot reach the local network.

= 1.0.6 =
* Security hardening: a wp-config.php constant (MRL_PRIMARY_SECRET, MRL_BACKUP_SECRET) is tied to a connection with a pin signed with the salts, and only an administrator who can change the site's files ties it, the first time too. A pin written by hand counts as another connection, and without real salts no pin is valid. Pins from earlier versions are not signed by themselves: after the update, such an administrator checks the connection and saves it once (until then the constant is not used). On multisite the same file rule applies to network administrators. When file editing is off, define MRL_ALLOW_PIN as true in wp-config.php for a moment to tie the constant.
* The log viewer blocks every remote load (images, styles, fonts) in a stored email, so opening it never reveals your IP or when you read it.
* Noxpress Core 1.6.1 (security hardening): the public-address check also checks a host's IPv6 answers and refuses a host that does not resolve, and judges IPv6 addresses by their bytes, so IPv4-mapped, NAT64 and 6to4 forms of local addresses are refused however they are written; CSV exports also guard a formula character after ';' or a line break inside a cell; the hub's requests send only «Noxpress-Hub/<version>» as User-Agent, without the site's address.

= 1.0.5 =
* Security hardening: the sent log's total count always runs through $wpdb->prepare(), also when no filter is set. No change in behaviour.

= 1.0.4 =
* Suggested privacy policy text for the sent log and the optional email content (Settings → Privacy → Policy guide).

= 1.0.3 =
* Support links (the footer pill and the Donate link) point to noxpress.tech/support/ instead of Ko-fi, with the label «♡ Support Noxpress». Noxpress Core 1.6.0: the same link in the hub, and Visitor Language in the suite catalogue.

= 1.0.2 =
* Noxpress Core 1.5.0: a short «Noxpress» menu with your favourites (★) or your 5 most recent plugins, one row per plugin with tabs for its other pages, hub categories and search, every suite page in the command palette (Ctrl/Cmd+K) and a «Full menu» switch per user.

= 1.0.1 =
* Noxpress Core 1.4.16: every text cell of a CSV export is enclosed in quotes, so a spreadsheet that splits on another list separator (such as ';' in Greek Excel) keeps each cell whole.

= 1.0.0 =
* First release (beta): SMTP with presets (Proton Mail, Gmail, Microsoft 365, hosting mail), Brevo, Mailgun, SendGrid, Postmark and Amazon SES, backup connection, sent log with source, sealed content for 7 days (off by default, never for sensitive mails), resend, CSV, privacy exporter and eraser, failure banner and hourly summary, staging guard, SPF / DKIM / DMARC check, import from FluentSMTP, settings backup without secrets, Site Bridge abilities.
