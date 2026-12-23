=== AisleBell – Back in Stock Alerts for WooCommerce ===
Contributors: cleverhooks
Tags: woocommerce, back in stock, waitlist, restock, out of stock
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Back-in-stock waitlist emails for WooCommerce, with restock detection, fair sending waves, delivery receipts and a cache-friendly signup form.

== Description ==

AisleBell adds a waitlist form to sold-out WooCommerce products. Shoppers leave their email address, and the plugin sends them one message when the item is back in stock.

= Restock detection =

Stock can change from the product screen, a CSV import, the REST API, an inventory or ERP sync, or a WP-CLI script. AisleBell listens to WooCommerce stock-status changes, quantity updates and product saves. An hourly **self-healing check** also looks at the products people are waiting for, so a restock that never notified WordPress (for example, a direct database update) is still picked up and the waitlist is emailed. Sends are claimed atomically, so two overlapping jobs cannot email the same shopper twice.

= Delivery receipts =

Every product has **delivery receipts**: what detected the restock (admin edit, REST API, import, self-healing check), how many shoppers were emailed, and any failures with the mail server's actual reason. A **Send me a test** button sends the real email for that product to you, and logs the result. A health line warns when WooCommerce background jobs are overdue (usually WP-Cron switched off). The log stores counts and reasons, never email addresses.

= Fair waves =

When fewer units come back than people waiting, **fair waves** email the longest-waiting shoppers first, in a wave sized to the stock that came back (2 shoppers per unit by default). If stock is still left after a few hours, the next wave goes out. Nobody is dropped: anyone not reached stays on the list for the next restock. Products that do not track stock quantity simply email everyone. Waves can be switched off if you prefer to email the whole list at once.

= Signup form and consent =

The signup form contains no nonce or per-visitor data, so it keeps working on fully cached pages (page-cache plugins, LiteSpeed, Cloudflare and similar). When a shopper starts using the form it fetches a short-lived signed token from an uncached REST route. Bots are stopped by a hidden trap field and a per-visitor rate limit, without CAPTCHA keys or outside services. The form always shows the same thank-you message after an accepted signup, including when the address is already on the waitlist.

Every signup stores a **consent receipt**: the exact wording that was shown (versioned, so editing the text later does not rewrite history), when it was accepted and, with double opt-in, when it was confirmed. Receipts appear in the product's waitlist and in the CSV export. Waitlist data is included in WordPress's **Export Personal Data** and **Erase Personal Data** tools, suggested policy text is added to the Privacy settings page, and a daily clean-up removes finished and stale requests after the number of days you choose.

= Also included =

* Simple and variable products (the form appears when a sold-out option is picked; no extra database queries per variation).
* Optional double opt-in.
* Optional minimum stock before anyone is emailed.
* Emails sent through the WooCommerce mailer, one recipient per message, editable under WooCommerce > Settings > Emails.
* Leave-waitlist link in every email (this product, or every waitlist for that address).
* `[aislebell_form product_id="123"]` shortcode.
* HPOS compatible. Translation ready. Clean uninstall (optional).
* Developer hooks, including `aislebell_wave_size`, `aislebell_batch_recipients`, `aislebell_form_fields` and `aislebell_send_channel_notification`.

= Privacy =

AisleBell does not phone home, track usage, load remote assets or send data to third-party services. Waitlist rows are stored in your WordPress database (`{prefix}aislebell_waitlist`). The delivery log (`{prefix}aislebell_log`) holds counts and reasons only. The rate limiter keeps a salted hash of the visitor's IP for 10 minutes and never stores the IP itself.

= Pro add-on =

An optional paid add-on, AisleBell Pro, is sold separately at cleverhooks.com. It adds a store-wide dashboard, extra queue controls and other channels. This plugin is complete on its own and has no locked features.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the `aisle-bell` folder to `/wp-content/plugins/`, or use Plugins > Add New > Upload Plugin.
3. Activate AisleBell.
4. Go to WooCommerce > AisleBell to review the form text, consent wording, fair waves and data retention.
5. Make sure out-of-stock products are visible (WooCommerce > Settings > Products > Inventory) so the form can appear.
6. Open any product and use **Send me a test** in the AisleBell panel to check that email delivery works.

== Frequently Asked Questions ==

= Does it work with page caching? =

Yes. The form's HTML is the same for every visitor, and the security token is fetched on demand from an uncached REST route. You do not need to exclude product pages from your cache.

= What if my stock is updated by an import or a sync tool? =

Imports, the REST API and anything that uses WooCommerce's product functions are detected straight away. Tools that write to the database directly are picked up by the hourly self-healing check. You can see which path detected each restock in the product's delivery receipts.

= How do fair waves work? =

With 3 units back, 200 people waiting and the default of 2 shoppers per unit, the 6 longest-waiting shoppers are emailed first. If stock is still available after the wave gap (6 hours by default), the next 6 are emailed, and so on. You can switch waves off to email everyone at once.

= Can a shopper get two emails for the same restock? =

No. Each send claims the shopper's row in one database update before mailing, so overlapping jobs cannot pick the same person.

= Where can I see whether emails went out? =

In the AisleBell panel on the product edit screen: delivery receipts list each restock, wave, send and failure, with the reason a send failed.

= Is it GDPR friendly? =

It is built to help: a consent checkbox with versioned receipts, optional double opt-in, export and erase through the WordPress privacy tools, automatic deletion of old requests, and no third-party services. Whether your store complies depends on your own policies.

= Does it send SMS or WhatsApp? =

No. The free plugin sends email through WooCommerce. Add-ons can register other channels through the `aislebell_notification_channels` filter.

== Screenshots ==

1. Sold-out product page with the AisleBell form and consent checkbox.
2. Product edit screen: waitlist with consent receipts, delivery receipts and the Send me a test button.
3. Settings: fair waves, consent and data retention.
4. Send me a test: the result and every restock, wave and send in the delivery receipts.
5. Personal data export including the consent wording.

== Changelog ==

= 1.2.0 =
* Renamed to AisleBell – Back in Stock Alerts for WooCommerce (slug aisle-bell).
* Storefront form HTML is passed through wp_kses after the form filter.
* The public subscribe endpoint returns the same success message for new, duplicate and resubscribed signups.
* readme.txt describes the plugin without comparing other back-in-stock plugins.



= 1.1.0 =
* New: restock detection across stock-status, stock-quantity and product-save paths (admin, REST API, CSV import, WP-CLI, syncs), plus an hourly self-healing check.
* New: atomic send claims, so no shopper is emailed twice; up to 3 attempts per failed send.
* New: fair waves sized to the restocked quantity (shoppers per unit and hours between waves). Selling out ends the current run of waves, so the next restock starts straight away.
* New: per-product delivery receipts, a Send me a test button and a background-job health line.
* New: cache-proof signup over REST with an on-demand signed token, spam-trap field and rate limit (no nonce in page HTML).
* New: versioned consent receipts, WordPress personal data export/erase, suggested privacy text and scheduled data retention.
* Changed: code reorganised into namespaced modules; 1.0 class names remain available for add-ons.
* Changed: rewritten storefront, admin and email wording. On upgrade, form text still set to the 1.0 defaults switches to the new wording; text you edited is kept.
* Requires WordPress 6.5+.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.0 =
Adds self-healing restock detection, fair waves, delivery receipts, a cache-proof form and consent receipts. Database tables are upgraded automatically.
