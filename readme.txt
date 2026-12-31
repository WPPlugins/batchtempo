=== BatchTempo – Production & Shipping Scheduler for WooCommerce ===
Contributors: albgonzalez13
Tags: woocommerce, production schedule, delivery date, batch, order cutoff
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.1.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Plan production and dispatch in recurring batches. Shoppers see the next planned date, and each order line keeps its batch and dates.

== Description ==

**Every batch. Right on time.**

Do you bake on Thursdays, print every two weeks or buy from your supplier once a week? Then "ships in 24 hours" is not true for your store, and keeping the dates in a spreadsheet takes time.

You set one recurring calendar. BatchTempo works out which batch each order belongs to, shows the date to the shopper before they pay, and tells you how many units of each product to make.

= How it works =

1. **You choose the pace.** Every week or every two weeks, with a cutoff day and time, and the days you need for production and dispatch.
2. **The shopper sees the date.** On the product page, in the cart, at checkout, in emails and in their account.
3. **You make the batch.** Open it, see the units per product and move it from open to dispatched.

= Who it is for =

* Bakeries, pastry shops and food producers with fixed baking or packing days.
* Workshops that print, sew, engrave or make to order.
* Small manufacturers that group orders before starting production.
* Shops that place one grouped purchase with their supplier.

= What it does =

* Weekly or two-week calendar with a cutoff day and time, and days for production, dispatch and, if you want, planned delivery.
* Preview of the next four batches before you use them.
* Date on the product page, in the cart and at checkout, both classic and block-based.
* If the cutoff passes while someone is checking out, the store shows the new date and asks for confirmation before it creates the order.
* Date stored in each order line. Later calendar changes do not alter it. It also appears in emails and in the customer account.
* List of batches with units per product and order.
* Batch statuses, from open to dispatched, separate from order statuses.
* Change of batch for an order line, with a history of who changed what.
* Cancellations and refunds update the units. Once production has started, you decide.
* Block, shortcode `[batchtempo_next_date]` and REST API.

= What it does not do =

* It does not track parcels or guarantee delivery. Dates are the ones you plan.
* It does not split orders or change prices, taxes or shipping rates.
* It does not manage ingredients or replace WooCommerce stock.

= Free and Pro =

Everything described above is free, with no limits on products, orders or batches. A separate paid add-on, BatchTempo Pro, is for stores that need several calendars, capacity per batch or holidays. The plugin mentions it on its own admin pages only.

= Privacy =

BatchTempo does not contact any external service and does not track anyone. It stores order numbers, order line numbers and the ID of the staff member who makes each change. It does not store customer names, addresses or payment details in its tables.

== Installation ==

1. Install and activate WooCommerce 10.0 or later.
2. Install and activate BatchTempo.
3. Go to WooCommerce > BatchTempo > Calendar, choose your cutoff and days, check the preview and save.

== Frequently Asked Questions ==

= What happens to an order placed exactly at the cutoff? =

It goes to the next batch. An order placed one second earlier stays in the current one.

= What is the difference between "every two weeks" and "at least two weeks later"? =

"Every two weeks" repeats from the first cutoff date you choose. The minimum lead time is different: it makes sure an order is dispatched at least that many days after it was placed. You can use both.

= Does changing the calendar affect existing orders? =

No. Orders keep the date they were given. You can move a line to another batch yourself from the order.

= Which products use batches? =

Physical ones. Virtual and downloadable products do not. You can exclude any product in its Shipping tab.

= Are orders created by hand assigned to a batch? =

Not automatically. Open the order and choose "Change dates" to see the available batches and confirm one. Orders created through the WooCommerce REST API are assigned automatically.

= What happens to my data if I remove the plugin? =

It is kept, unless you choose otherwise in the settings. Dates stored in orders always stay there.

= Do I need BatchTempo Pro? =

No. The free plugin works on its own and nothing in it expires.

= Does it work on a multisite network? =

Activate it on each site. Network activation is not supported.

== Screenshots ==

1. Calendar with a preview of the next batches.
2. List of batches and the next batch.
3. Orders in a batch, with a cancellation waiting for a decision.
4. Planned date on the product page.
5. Planned dates in the checkout block.

== Changelog ==

= 1.1.2 =
* Changed: translations now come from translate.wordpress.org instead of the plugin package.

= 1.1.1 =
* Changed: the texts about BatchTempo Pro, now that it is finished.

= 1.1.0 =
* New: extension points for add-ons.
* Changed: all the units of an order that share a calendar go to the same batch.

= 1.0.0 =
* First release: weekly or two-week calendar, planned dates in the store, batches with units per product, date changes with history, block, shortcode and REST API.
