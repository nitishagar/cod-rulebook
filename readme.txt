=== COD Rulebook for WooCommerce ===
Contributors: nitishagar
Tags: cod, cash-on-delivery, woocommerce-fee, payment-rules, hide-payment-method
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Charge a cash-on-delivery fee and hide COD for risky carts, places, or customers — free, no code, both checkouts.

== Description ==

COD orders cost more to handle and get refused more often. COD Rulebook lets you charge for cash on delivery and switch it off for risky carts, places, or customers — without code.

**COD fee**

* Fixed amount, percentage of the cart, or both, with a minimum and maximum.
* Custom label, taxable or not, with optional per-shipping-zone overrides.
* The fee updates the moment the customer switches payment method.

**Rules that hide COD**, combined with AND or OR:

* Cart total above or below an amount (always measured before the fee, so the fee can never flip its own rule).
* Products or categories included or excluded.
* Shipping zone, shipping method, or postcode — exact lists, numeric ranges (`302001-302020`), and wildcards (`1234*`), so Indian pincodes work.
* User role, guest or logged in, first order or returning customer.
* Virtual or downloadable items in the cart.

**Built for real stores**

* Works with the classic checkout and Checkout Blocks; the fee and the COD option stay in sync on both.
* Compatible with High-Performance Order Storage (HPOS).
* Every COD order placed at checkout records which fee and rules applied, so you can see why.
* One-click import copies the fee and rules a store saved in the free edition of Smart COD, where they are still in the database — or from a Smart COD JSON backup.
* No calls to outside servers. No locked features, trials, or nag screens.

Manage everything under WooCommerce > COD Rulebook.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/cod-rulebook` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the Plugins screen in WordPress.
3. Make sure cash on delivery is enabled under WooCommerce > Settings > Payments > Cash on delivery.
4. Open WooCommerce > COD Rulebook to set the fee and hide rules.

== Frequently Asked Questions ==

= Does this work with Checkout Blocks and the classic checkout? =

Yes, both. One rule engine serves both checkouts, and a small script asks the cart to recalculate as soon as the customer switches payment method, so the fee line is never stale.

= How do I move from Smart COD's free edition? =

Open WooCommerce > COD Rulebook and press "Preview Smart COD import". The plugin looks for the settings Smart COD saved in your database and shows exactly what will change before anything is imported. If the settings are gone, you can upload a Smart COD JSON backup instead. Nothing changes until you press Apply.

= How do hide rules combine? =

With one operator you choose: OR hides COD when any rule matches; AND hides it only when every rule matches. With no rules at all, COD is always offered.

= Why is there no fee on my order? =

The fee only applies when cash on delivery is the selected payment method. If the fee is disabled, if every amount is empty, or if the clamped amount is zero, no fee line is added. Each COD order carries a note naming the fee and rules that applied.

= Does this call any outside service? =

No. Everything runs on your own store. There are no locked features, trials, or nag screens.

== Screenshots ==

1. The COD Rulebook settings screen: fee, per-zone overrides, and the rule builder.
2. Classic checkout with the COD fee line applied.
3. Checkout Blocks with COD hidden for a blocked postcode.
4. The Smart COD import preview: every change shown before anything is applied.

== Changelog ==

= 1.0.4 =

* Fix: on older WooCommerce versions the Cash on delivery settings screen could stop with an error once hide rules or per-zone fees were saved. They are now edited only under WooCommerce > COD Rulebook.
* Fix: when the minimum fee is above the maximum fee on a first save, both are cleared instead of keeping the bad pair; Smart COD import now skips both values too and says so on the result notice.
* Fix: the fee tax class can now be set to classes with capitals or spaces in their names, such as Reduced rate and Zero rate.
* Fix: renaming the fee label no longer breaks hide rules on the pay-for-order page.
* The order-notes line now says every COD order placed at checkout records the fee and rules.

= 1.0.3 =

* Fix: the COD settings and checkout pages no longer write "Undefined array key" warnings to the PHP log.

= 1.0.2 =

* Pre-submission audit fixes: guest order-history lookup uses WooCommerce's billing-email order query, block recalculation source ships with the plugin, and uninstall removes only COD Rulebook settings.

= 1.0.1 =

* WordPress.org review fixes: admin notices and import preview now use enqueued assets and a registered admin page, inputs are sanitized at entry, and Smart COD import only reads an explicit option allowlist.

= 1.0.0 =

* First release: COD fee (fixed, percent, min/max, per-zone overrides), hide-COD rules with AND/OR, classic + Blocks checkouts, HPOS support, order notes, and Smart COD import.
