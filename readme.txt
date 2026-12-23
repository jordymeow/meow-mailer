=== Meow Mailer - Free SMTP, Everything Included ===
Contributors: TigrouMeow
Tags: smtp, email, mailer, email log, deliverability
Donate link: https://www.patreon.com/meowapps
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Reliable WordPress email through your provider, with a real email log, failure alerts and a one click import from WP Mail SMTP. All free.

== Description ==

For years, almost every WordPress site I ran ended up with a different plugin just to send email. I never really chose them. I installed whatever looked fine at the time, because honestly there is no clear winner. Most of them advertise features I don't need, or hide the basics behind a paywall. At one point I simply wanted to see the emails my site had sent, or failed to send, and even that asked me to upgrade. That felt wrong.

So I decided to build the simplest and most honest email plugin I could for WordPress. You pick one provider, set it up once, and every email your site sends goes through it. Everything is logged, so you always know what happened. No upsell maze, no ads, nothing basic locked away.

https://youtu.be/IYhA0Ph-sUw

That is Meow Mailer, and all of this is free:

* **One provider, set up once.** Pick the one you use and forget about it. Need your newsletters on a bulk provider? One simple rule sends the emails from that address through it, no routing maze.
* **Import from your current SMTP plugin.** Already set up with WP Mail SMTP, Easy WP SMTP or the official Mailgun plugin? Meow Mailer notices and copies the provider, credentials and sender over in one click, so switching never means digging out your API keys again.
* **A fallback for when it breaks, free.** Name a second provider (or plain WordPress, which needs no setup) and it steps in only when the first one refuses an email. Your mail still goes out, the log tells you exactly who failed and why, and an alert lets you know your main provider needs a look.
* **A real email log, free.** Every email in a clean table with recipient, subject, provider and status (sent, failed, offline, pending). Click any row to read the full message, see the error, and resend it. Many plugins charge for this. Here it is free.
* **Stays out of the way.** Until you pick a provider, Meow Mailer doesn't change how your email is sent, so activating it never breaks what already works. It still logs everything WordPress sends on its own, so you get the log from the moment you activate it.
* **Never miss a failure.** A dashboard warning appears when emails fail, so silent problems don't go unnoticed. Dismiss it once you have had a look and it stays away until a new email fails.
* **Failure alerts by email, free.** Get told when your site stops being able to send, instead of finding out from a customer. The alert is sent by WordPress itself rather than your provider, so it still reaches you when the provider is the thing that broke. One alert per hour at most, however many emails fail.
* **Alerts on Slack, Discord or Teams, free.** Paste a webhook URL and the alerts and the weekly summary are posted to your chat as well, so finding out that email is broken never depends on email. Handy when you look after a lot of sites. Individual emails are never posted anywhere: this tells you about your site, not about the people it writes to.
* **Weekly summary, free.** A short email with what was sent, what failed, and the most common errors. Nothing is sent on a quiet week.
* **Control WordPress's own emails.** Switch off the notifications WordPress sends by itself: new user registrations, password and email change confirmations, comment moderation, automatic update reports. Password resets are never affected, so nobody gets locked out.
* **Background sending.** Email goes out after the page has loaded, so your visitors never wait on the mail server.
* **Offline mode.** Capture every email in the log without sending. Perfect for staging and development.
* **Filters and export.** Filter by status and provider, search by subject or recipient, and export to CSV.
* **Test and resend.** Check your setup with an HTML or plain text test, and resend any logged message in one click.
* **Auto prune.** Keep logs forever, or delete anything older than 7, 30 or 90 days.
* **Multisite ready.** Set your provider up once on the main site and let every site of the network use it, or leave each site to configure its own. Email logs always stay per site.
* **Know when an email bounced.** With Mailgun, Brevo or Emailit, paste one webhook URL into your provider and the log tells you which emails were delivered, which bounced, and which were marked as spam. It can also mark those contacts in FluentCRM, so your next campaign skips them.
* **Light and private.** No bloat, no tracking. Your credentials can live in `wp-config.php` instead of the database.

= What Meow Mailer will never do =

**No open or click tracking.** Other email plugins advertise it as a premium feature. It works by putting an invisible pixel in every message and rewriting every link to pass through a redirect, which means logging when your recipients read their mail and what they clicked. That is surveillance of the people your site writes to, it is personal data you then have to account for under the GDPR, and rewritten links make your email look more like spam, not less. Meow Mailer does not do it, and that is not a gap waiting to be filled in a Pro version. There is no Pro version.

= Supported providers =

Generic SMTP, Mailgun, Brevo, SendGrid, Amazon SES, Postmark, SMTP2GO, Mailjet, Resend, Emailit, MailerSend, Maileroo, Gmail / Google Workspace (OAuth 2.0), Microsoft 365 / Outlook (OAuth 2.0), Microsoft 365 App-only (Entra app registration, certificate or client secret), Zoho Mail (OAuth 2.0), and ZeptoMail / Zoho CPaaS (API).

= About Meow Apps =

Meow Mailer is part of the Meow Apps family of plugins, focused on doing one thing well with a clean, modern interface.

== Installation ==

1. Upload the `meow-mailer` folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate the plugin.
3. Go to **Meow Apps > Meow Mailer**, open the **Settings** tab, choose your provider and enter its credentials.
4. Send a test email to confirm everything works. Watch the **Logs** tab.

On a Multisite network, you can also network activate the plugin, then turn on **Shared Settings** on the main site to configure the provider once for every site.

== External services ==

Meow Mailer contacts an external service only after you choose and configure an email provider. Until then (the default "None") and in "Offline" mode, it sends nothing anywhere.

When you pick a provider, your outgoing email (recipients, subject, body, headers and attachments) and the credentials you entered are sent to that provider so it can be delivered, and only when your site actually sends an email. For Gmail, Microsoft 365 and Zoho Mail, Meow Mailer also contacts their OAuth servers when you connect and refresh your account. Nothing else is ever sent.

You choose a single provider. Generic SMTP talks only to the server you configure. For the others, please review their terms and privacy policy: Mailgun ([terms](https://www.mailgun.com/legal/terms/), [privacy](https://www.mailgun.com/legal/privacy-policy/)), Brevo ([terms](https://www.brevo.com/legal/termsofuse/), [privacy](https://www.brevo.com/legal/privacypolicy/)), SendGrid ([terms](https://www.twilio.com/en-us/legal/tos), [privacy](https://www.twilio.com/en-us/legal/privacy)), Amazon SES ([terms](https://aws.amazon.com/service-terms/), [privacy](https://aws.amazon.com/privacy/)), Postmark ([terms](https://postmarkapp.com/terms-of-service), [privacy](https://postmarkapp.com/privacy-policy)), SMTP2GO ([terms](https://www.smtp2go.com/terms/), [privacy](https://www.smtp2go.com/privacy/)), Mailjet ([terms](https://www.mailjet.com/legal/terms/), [privacy](https://www.mailjet.com/legal/privacy-policy/)), Resend ([terms](https://resend.com/legal/terms-of-service), [privacy](https://resend.com/legal/privacy-policy)), Emailit ([terms](https://emailit.com/terms-of-service/), [privacy](https://emailit.com/privacy-policy/)), MailerSend ([terms and privacy](https://www.mailersend.com/legal)), Maileroo ([terms](https://maileroo.com/terms-conditions), [privacy](https://maileroo.com/privacy-policy)), Gmail ([terms](https://policies.google.com/terms), [privacy](https://policies.google.com/privacy)), Microsoft 365 ([terms](https://www.microsoft.com/en-us/servicesagreement), [privacy](https://privacy.microsoft.com/en-us/privacystatement)), Zoho Mail ([terms](https://www.zoho.com/terms.html), [privacy](https://www.zoho.com/privacy.html)), and ZeptoMail / Zoho CPaaS ([terms](https://www.zoho.com/zeptomail/terms.html), [privacy](https://www.zoho.com/privacy.html)).

== Frequently Asked Questions ==

= Can I use more than one provider at a time? =

Yes, in two simple ways. Routing sends the emails from chosen addresses through a second provider, so a newsletter address can go through a bulk provider while password resets and receipts stay on your main one. Those emails keep their own From address, even with Force From on. And a fallback never touches your email until the main provider refuses one, so nothing is lost to a bad afternoon. That's all on purpose: no rule builder, nothing to untangle later.

= Can I switch from WP Mail SMTP, Easy WP SMTP or FluentSMTP? =

Yes. When WP Mail SMTP, Easy WP SMTP or the official Mailgun plugin is set up on your site, Meow Mailer notices it and offers to copy the provider, credentials and sender over in one click. That works for SMTP, Mailgun, SendGrid, Brevo, Postmark, Amazon SES, SMTP2GO, Mailjet, Resend and MailerSend. For Gmail, Microsoft 365 and Zoho, the app credentials come along, but you connect the account again, since the connection itself belongs to the other plugin. FluentSMTP is not imported yet: pick the same provider in Meow Mailer and paste your API key, it takes a minute. Your old email log stays in the old plugin.

= What should I pick as a fallback? =

If you have a second provider account, use that. If you don't, pick WordPress: it hands the email to your own server, which is nobody's idea of good deliverability, but it is always there and it needs no setup at all. Delivered imperfectly beats not delivered when it's a password reset.

If you do use a second provider, publish its SPF and DKIM records for your domain, exactly like your main one. Otherwise the rescued email is accepted, delivered, and quietly filed as spam, which is harder to notice than a plain failure. Test it with the **Test Fallback** button rather than waiting to find out during an outage.

= Can I send bounces to a different address? =

Yes. Set a **Return Path** in Settings and non-delivery reports go there instead of to your From address, which is left exactly as recipients see it. Leave it empty and bounces follow the From address, as they always have.

This is the SMTP envelope sender, so it applies to Generic SMTP. The API providers put their own envelope around your message and handle bounces on their own side, so the field does nothing there. If you need a different bounce address per email, filter `mwmail_return_path`, which receives the address and the message it belongs to.

= Does it store my email password? =

For SMTP and API providers, credentials are stored in the WordPress database. You can instead define them as PHP constants in `wp-config.php` (e.g. `MWMAIL_SMTP_PASSWORD`) to keep them out of the database. Gmail, Microsoft 365 and Zoho Mail use OAuth 2.0, so no password is ever stored. Microsoft 365 App-only stores its certificate or client secret like any other credential, and `MWMAIL_MICROSOFT_CERTIFICATE` can also be the path to a PEM file outside your web root.

= Can the stored credentials be encrypted? =

Yes. The Security section of the settings has an Enable Encryption button. Once on, every password, API key and OAuth token is stored encrypted, using the security keys in your `wp-config.php`. This protects against a copy of the database being read (a backup, a dump, a staging clone). It does not protect against someone who can read your files, since the keys are there too.

It is off by default for one reason: if those security keys change (a migration, a restore onto another site, a security plugin rotating them), the stored credentials cannot be read anymore and email stops until you enter them again. The plugin tells you when that happens, in the settings and with an admin notice, rather than failing quietly. Export your settings before moving a site, or define `MWMAIL_ENCRYPTION_KEY` in `wp-config.php` to pin a key that survives rotation.

= What does Offline Mode do? =

When enabled, no email is sent. Every message WordPress tries to send is recorded in the log instead. Ideal for staging sites where you don't want real emails going out.

= Does it work on Multisite? =

Yes, and you can set it up once for the whole network. Activate it as usual (network activate works too), then on the main site turn on **Shared Settings**: every site of the network will send through the same provider, configured once from the main site. Subsites see that section as managed elsewhere and cannot change it, so nobody can reconfigure the network by accident.

You decide how far the sharing goes. The provider is always shared once the option is on. The sender details (From address, name, Reply-To) and the delivery options (background send, logging, retention) are each optional, so you can share the mail account but let every site keep its own From address, which is usually what you want since each site has its own domain.

Email logs are never shared. Each site keeps its own log and only ever sees its own emails.

Leave **Shared Settings** off and nothing changes: every site configures itself, exactly like a standalone install.

= Will it work with WooCommerce / contact form plugins? =

Yes. Meow Mailer intercepts WordPress's standard `wp_mail()`, which is what those plugins use.

= What does Background Send do? =

When enabled, the page is returned to your visitor immediately and the email is sent a moment later in the background, so a slow mail server never slows down your site. The email shows as "Pending" in the log, then updates to Sent or Failed.

= How do I connect Gmail or Microsoft 365? =

Both use OAuth 2.0, so no password is stored. Create an OAuth app (Google Cloud Console for Gmail, Azure Portal for Microsoft 365), paste the Client ID and Secret into the provider settings, add the shown redirect URI to your OAuth app, then click Connect.

If you would rather nobody signs in, for example when you build a site for a client, pick **Microsoft 365 (App-only)** instead. In Entra ID, give your app registration the Microsoft Graph Mail.Send application permission with admin consent, and upload a certificate or create a client secret. Then enter the tenant, client ID, credential and the mailbox to send from. A shared mailbox works and needs no license.

== Screenshots ==

1. The dashboard: how much was sent, how much failed, the volume day by day, and every email beside it. Search, filter by status or provider, and export to CSV.
2. Settings: pick one provider and set it up once, with sender options, delivery controls, failure alerts, and a test email.
3. Any logged email opens in full, with its status, its error if it failed, and a one-click resend.
4. When an email fails, the log explains why in plain language and what to do about it, with the provider's own message underneath.

== Development ==

Meow Mailer is open source. The full source, including the React code used to build the admin interface, lives [on GitHub](https://github.com/jordymeow/meow-mailer).

== Changelog ==

= 1.0.3 (2026/12/23) =
* Add: Logs: emails sent without their custom headers, and newsletters rescued by the fallback, are now logged (thanks to Brandon).
* Update: Settings: clearer explanation of when Background Send applies, and that newsletters skip it (thanks to lbdesign).
* Update: Events: better handling of delivery events from Mailgun and Emailit (thanks to Brandon).
* Fix: Addresses: recipients mixed up by stray quotes in names, and From addresses followed by extra characters (thanks to Brandon).

= 1.0.2 (2026/12/22) =
* Fix: Newsletters: Emails are no longer lost when Background Send is enabled (thanks to lbdesign).

= 1.0.1 (2026/12/18) =
* Update: Export: Names and emails are now split into separate columns in the CSV export (thanks to lbdesign).
* Fix: Mailer: Sending Speed is now respected across simultaneous requests (thanks to lbdesign).

= 1.0.0 (2026/12/14) =
* Add: Delivery events (delivered, bounced and spam complaints) from Mailgun, Brevo and Emailit, visible in the log and sent to FluentCRM.
* Update: Refreshed the shared dashboard with its health, status and errors screens.

= 0.3.9 (2026/12/10) =
* Update: Marked as tested with WordPress 7.2.
* Fix: Moved the address helpers into their own class so a half-cached update can't break sending.

= 0.3.8 (2026/12/06) =
* Add: Routing by From address, so some emails can go through a second provider.
* Add: Log Newsletters switch to keep bulk campaigns out of the log.
* Add: Sending Speed setting, with a retry when the provider reports it is too busy.

= 0.3.7 (2026/12/06) =
* Add: Mailers: Custom headers like List-Unsubscribe are now sent to the API providers.
* Fix: Mailers: Emails refused by a provider are resent without their custom headers.
* Fix: Sending: Stray quotes and array recipients in addresses are handled, and Background Send is sturdier.

= 0.3.6 (2026/12/06) =
* Add: Importer: four more email providers supported.
* Fix: Mailer: Force From is no longer overridden by wp_mail_from filters, and display names containing a comma no longer break To, Reply-To, Cc and Bcc.
* Fix: Logs: emails no longer stay stuck as Pending.
* Fix: SMTP2GO: silent refusals are now reported as errors.

= 0.3.5 (2026/11/10) =
* Add: Emailit as a mail provider, sending through its API.
* Update: Admin screens now load their styles faster.

= 0.3.4 (2026/11/01) =
* Add: Optional Backup From address so the fallback mailer can send from its own authenticated address and keep the original sender as Reply-To.
* Fix: Importing settings from WP Mail SMTP and Easy WP SMTP copied the encrypted SMTP password instead of the actual password.
* 🎵 Discuss with others about Meow Mailer on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/meow-mailer/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 0.3.3 (2026/10/27) =
* Add: WordPress (Server Mail) as a provider, which sends like WordPress but uses your Sender settings, the log, the fallback and test emails.
* Add: Short subtitles under the Email Provider and Sender settings blocks.
* Update: New Meow Apps dashboard in the shared common code.
* Update: Clearer License tab that explains Pro to free users and invites Pro buyers to activate.
* Update: All admin screen texts are now translatable on translate.wordpress.org.
* Update: The empty chart and success rate on the dashboard now say that nothing matches the filters, instead of that nothing was ever sent.
* Update: Close is now a secondary button in the email details, so Resend is the single main action.
* Fix: A host's own mail relay keeps working when an email goes out through the WordPress route.
* Fix: The log pager is hidden when there are no results.
* Fix: The busiest day shown under the chart is the real one, instead of the top of its scale.
* Fix: The None provider card no longer says nothing is logged, since WordPress's own emails are still logged.

= 0.3.2 (2026/10/13) =
* Update: Meow Mailer now works alongside WordPress Mail Queue, keeping its sending pace while each email still goes out through your provider.

= 0.3.1 (2026/10/11) =
* Add: {site_name} and {admin_email} placeholders for the From Name, Reply-To and Return Path settings.
* Update: Provider fields defined in wp-config.php now show as set instead of appearing empty with the provider listed as not configured.

= 0.3.0 (2026/10/10) =
* Add: ZeptoMail (Zoho CPaaS) as a new mailer, connected through its API.

= 0.2.9 (2026/10/02) =
* Add: A second Generic SMTP server you can set up and use as the fallback mailer.

= 0.2.8 (2026/09/30) =
* Fix: Cc, Bcc and Reply-To addresses are no longer dropped on emails sent by Gravity Forms.

= 0.2.7 (2026/09/28) =
* Add: Microsoft 365 App-only sending through an Entra app registration, using a certificate or a client secret, with no sign-in required.
* Add: Option to store attachments with the log, so resending an email carries the files it was sent with.
* Update: The test email now names the provider that delivered it, and Send Test waits for a credential that is still being saved.
* Fix: Emails built by other plugins through phpmailer_init, such as generated invoices, now keep their attachments whichever provider sends them.
* Fix: Provider errors are written to the log as plain sentences instead of raw JSON.
* Fix: The log keeps recording entries on databases where the attachments column cannot be added.

= 0.2.6 (2026/09/11) =
* Fix: The Send Test button now reports the provider's error when the fallback handles the test, instead of showing success.

= 0.2.5 (2026/09/11) =
* Add: Optional encryption for stored credentials.
* Add: Security section explaining the trade-off of enabling encryption.
* Add: Clear failure state when your site's security keys change.

= 0.2.4 (2026/09/02) =
* Add: Mailgun support to the settings importer, including its wp-config constants.
* Add: Warning when another plugin has taken over wp_mail and bypasses this plugin.
* Add: Warning when the From address uses a different domain.
* Update: The server-mail test no longer reports that delivery succeeded.
* Update: Synced the shared common library with the updated dashboard, and tested up to WordPress 7.1.
* 🎵 Discuss with others about Meow Mailer on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/meow-mailer/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 0.2.3 (2026/08/16) =
* Update: Delivery status now displays as a full-width strip in the header.
* Update: Renamed the "Sending" delivery state to "Active".
* Update: Meow Apps menu shows the full plugin name.
* Update: Tidied up various strings.

= 0.2.2 (2026/08/16) =
* Add: One-click importer that detects WP Mail SMTP or Easy WP SMTP settings and copies them over.

= 0.2.1 (2026/08/13) =
* Add: Webhook support for sending failure alerts and the weekly summary to Slack, Discord or Teams.
* Update: Shared dashboard now includes the merged Health tab and AI site analysis.

= 0.2.0 (2026/08/03) =
* Add: Return Path setting so bounces go to their own mailbox, settable per message via the `mwmail_return_path` filter.
* Add: Fallback provider that takes over when the main provider refuses an email, with WordPress itself as the zero-setup option.
* Add: Maintenance section in the settings with settings export, import and reset, plus log emptying moved over from the dashboard.
* Update: Dashboard filters now apply to the log, statistics, chart and error ranking together.
* Update: Saved credentials now use an eye toggle that fetches and shows the stored value instead of a padlock.
* Update: Renamed Clear All to Delete All and made it red, and tidied the dashboard headings, filter bar and Refresh placement.
* Fix: Volume chart no longer shifts down when a bar is hovered.

= 0.1.9 (2026/08/02) =
* Fix: Log table no longer goes missing on databases with capital letters in the table prefix.

= 0.1.8 (2026/07/31) =
* Add: New Dashboard with delivery statistics, a daily volume chart and the top reasons emails failed.
* Add: Emails sent by WordPress itself are now logged when no provider is chosen.
* Update: Email logs are merged into the Dashboard and displayed beside the statistics as coloured cards, with the status shown as an icon on each row.
* Fix: Password fields no longer offer to reveal a secret they don't have.
* Fix: Zoho no longer rejects emails whose Reply-To is not one of the account's own addresses.
* Fix: Blank Meow Apps dashboard when Meow Mailer is the only Meow plugin active.

= 0.1.7 (2026/07/30) =
* Add: Zoho Mail as an OAuth provider.
* Add: Failure alerts, a weekly summary, and toggles for WordPress's own emails.
* Fix: Outlook always showing as not configured.
* Update: Plugin renamed to include SMTP.
* Update: Removed the X-Mailer header from SMTP sends.

= 0.1.6 (2026/07/28) =
* Add: Cc, Bcc and Reply-To details in the email logs.
* Add: Warning when a form plugin can override the sender address.
* Update: Readme now describes the third screenshot.

= 0.1.5 (2026/07/28) =
* Add: Maileroo as an email provider via its API.
* Add: Support for inline images, with attachments keeping the filename given by the caller.
* Fix: The wp_mail filter running twice, which duplicated changes other plugins made to emails.
* Fix: Brevo rejecting emails with "name is missing in to" when a recipient had no display name.
* Update: The failed emails notice is now dismissible and stays hidden until a new email fails.
* Update: Resend is no longer offered when the email content was not stored, and resends are counted on the original entry.

= 0.1.4 (2026/07/27) =
* Add: Shared settings for multisite, letting one provider serve the whole network.
* Update: Redesigned admin interface with Logs and Settings in the header and a status bar showing email activity.
* Update: Documented multisite support in the readme.
* Fix: Corrected the minimum WordPress version in the plugin header to match the readme.

= 0.1.3 (2026/07/02) =
* Update: Renamed the menu item to "Mailer".
* Add: Dismissable message inviting users to provide feedback on the forums.

= 0.1.2 (2026/07/02) =
* Add: Integrated Meow Mailer into the Meow Apps menu alongside other Meow plugins.
* 🎵 Discuss with others about Meow Mailer on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/meow-mailer/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 0.1.1 =
* Made Meow Mailer fully self contained and lighter.
* Rewrote the readme and published the source on GitHub.

= 0.1.0 =
* First release.
* Providers: Generic SMTP, Mailgun, Brevo, SendGrid, Amazon SES, Postmark, SMTP2GO, Mailjet, Resend, MailerSend, Gmail (OAuth), Microsoft 365 / Outlook (OAuth).
* Email log with content preview, status, filters, search, CSV export, and one-click resend.
* Offline mode, background sending, dashboard failure warnings, HTML/plain test emails, and automatic log pruning.
