=== 5pixel COD for WooCommerce ===
Contributors: 5pixel
Tags: cash on delivery, cod fee, payment restrictions, uncollected parcels, email verification
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cash on delivery fee per shipping method, rules for when to offer it, email codes and a memory of customers who never picked up their parcel.

== Description ==

In Central Europe many shoppers still pay the courier at the door, and every parcel that nobody picks up costs the shop postage twice. WooCommerce has a cash on delivery method built in, but it has no fee and no rules. This plugin adds both.

It works on top of the built-in "Cash on delivery" method instead of replacing it. Your payment title, instructions, invoices and carrier plugins stay as they are.

= Fees =

The quickest start is one table on the Fees tab: every shipping method on one row, where you switch cash on delivery on or off and type the fee, for example 1.90 for the courier and 1.50 for a pickup point. Above a set order total it can be free.

When one amount is not enough, add fee rules:

* a fixed amount, a percentage of the cart, or both, with a minimum, a maximum and rounding;
* an extra amount for every started kilogram or every item;
* an own fee name, tax status and tax class, and a note next to every amount saying whether it includes tax;
* a separate amount for each currency, or conversion through your multi-currency plugin.

The fee is a normal order fee, so invoices, packing slips and carrier exports see it. When you edit an order in the admin, the "Recalculate" button adds, updates or removes it.

= When not to offer cash on delivery =

Restriction rules hide cash on delivery, or keep it visible and greyed out with your own message. Each rule can combine conditions such as:

* country, postcode (wildcards and ranges), city, a billing address that differs from the delivery address;
* shipping method or zone;
* cart total, quantity and weight;
* products, categories, tags, brands, shipping classes, or products that are virtual, downloadable, subscriptions, bookings, gift vouchers or on backorder;
* guest or logged-in customer, user role, number of previous orders, total spent, and how many cash on delivery orders the customer already has open;
* coupon, currency, language, date, day of the week and time of day.

On first activation one rule is already there: no cash on delivery for subscriptions, vouchers and downloads. Single products can be marked "Without cash on delivery" in the product editor or in bulk.

= Email verification =

Before a cash on delivery order the customer types a code sent to their email. It works for guests, in the classic and the block checkout. The verification is remembered for as many days as you choose, in the customer account and the browser, only in the browser, or for that email on any device.

= Customers who do not pick up parcels =

Mark a returned parcel with the new order status "Uncollected COD", one order at a time or in bulk. If your carrier plugin sets its own status for returned parcels, choose it in the settings and the order switches automatically. The products go back to stock.

The plugin keeps a delivery history for each email, phone and delivery address, so it still recognises a customer who comes back with a new email. Only hashes are stored. After the number of uncollected parcels you set, the customer either does not see cash on delivery or has to verify their email first. Customers with a good record keep it.

You can also block emails, whole domains, phone numbers and postcodes, add a customer to the block list straight from the order, and get an email when a blocked customer tries to order.

= Decision log and statistics =

The log shows for every checkout whether cash on delivery was offered, which rule decided it and which fee was used. The statistics show the share of cash on delivery orders, uncollected parcels, collected fees and refused attempts by month.

= Works with =

* Classic checkout, Cart and Checkout blocks, and the "Pay for order" page.
* HPOS (High-Performance Order Storage).
* Polylang, WPML and TranslatePress for the texts.
* WPML WooCommerce Multilingual, WOOCS, CURCY, Aelia and Price Based on Country for currencies.
* WooCommerce Subscriptions, LatePoint, gift card plugins, Dokan and WCFM.
* Elementor widget, block and the shortcode [wdob_info] that tell customers on the product page whether cash on delivery is available and what it costs.
* WP Rocket and LiteSpeed Cache: the checkout scripts are excluded from delay and combining.

= Moving from Smart COD =

If the plugin finds Smart COD settings, it offers to import the fees, restrictions and message with one click. Deactivate Smart COD afterwards so the fee is not added twice.

= Privacy =

Everything runs on your website and no data is sent anywhere. The plugin adds a suggested text for your privacy policy and connects the delivery history to the WordPress personal data export and erasure tools.

= Languages =

The plugin is in English and ready for translation. Translations into Slovak, Czech, German, Hungarian, Polish, Ukrainian, Romanian, Croatian, Slovenian, French, Italian and Spanish are delivered through translate.wordpress.org.

= Credits =

The admin screens use the fonts Figtree and JetBrains Mono (SIL Open Font License 1.1). Both are bundled, no font CDN is used.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. In WooCommerce → Settings → Payments, turn on "Cash on delivery".
3. Open 5pixel → Cash on delivery. On the Fees tab, fill in the table "Cash on delivery by shipping method". Add rules later if you need them.

== Frequently Asked Questions ==

= Does it add a new payment method? =

No. It extends the "Cash on delivery" method that comes with WooCommerce. You keep setting its title and instructions in WooCommerce.

= Can the courier and a pickup point have different fees? =

Yes. The table on the Fees tab lists every shipping method, so each one gets its own amount, or no cash on delivery at all.

= Does it work with the block checkout? =

Yes. Fees, hiding with a reason and email verification work in the classic checkout, the block checkout and on the "Pay for order" page.

= How does the plugin know who did not pick up a parcel? =

You mark the order as "Uncollected COD", or your carrier plugin's return status does it for you. The plugin then remembers the customer's email, phone and address as hashes in your own database.

= Does the plugin contact any external server? =

No. The delivery history stays in your database and the emails are sent by your website.

= Is there a guide? =

Yes. A PDF guide in all 13 languages of the plugin is included. The Documentation link at the top of the settings opens it in the language of your WordPress user profile (English when your language is not available).

= Where do I get support? =

In the 5pixel client zone: https://5pixel.sk/klientska-zona/poziadavky

= What happens to my data when I delete the plugin? =

Settings, history and log stay unless you turn on "Delete data when the plugin is deleted" on the Tools tab. Orders and their fees are never deleted.

== Screenshots ==

1. Cash on delivery fee for each shipping method.
2. Fee rules.
3. Restriction rules with conditions.
4. Email verification with a one-time code.
5. Protection against uncollected parcels.
6. Decision log.
7. Statistics.
8. Settings button in the WooCommerce payment settings.

== Changelog ==

= 1.0.1 =
* New: the PDF guide is included in all 13 languages of the plugin (English, Slovak, Czech, German, Hungarian, Polish, Ukrainian, Romanian, Croatian, Slovenian, French, Italian, Spanish).
* The Documentation link opens the guide in the language of the admin user profile, English otherwise.
* Fixed: the name of the Smart COD for WooCommerce plugin in the import notice.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
The user guide is now included in all 13 languages of the plugin.

= 1.0.0 =
First release.
