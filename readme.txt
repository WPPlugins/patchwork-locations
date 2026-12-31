=== Patchwork Locations – Multi-Location Inventory for WooCommerce ===
Contributors: patchworkstudio
Tags: multi location, inventory management, stock management, warehouse, store locations
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 8.0
WC tested up to: 11.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Multi-location inventory for WooCommerce: stock per store or warehouse, location choice at checkout, and orders that take stock from the right place.

== Description ==

When you sell from more than one place (shops, a warehouse, a back room), one stock number per product isn't enough. Patchwork Locations keeps stock per location, lets customers choose their location at checkout, and makes sure every order takes stock from the right place.

= Stock per location =

Each product and variation that tracks stock gets a quantity per location, right on the product's Inventory tab. WooCommerce's own stock quantity becomes the **total** across your locations, so your theme, feeds, reports and other plugins keep working exactly as before.

= Stock that comes off the right location =

This is the part that has to be right, so it's built around one rule: **your locations always add up to WooCommerce's stock**. Whenever WooCommerce changes a product's stock, the change lands at the order's location:

* **Payment:** stock comes off the location the customer chose.
* **Cancellation:** it goes back to that location.
* **Refunds:** restocked items go back to that location.
* **Editing an order in admin:** changing a quantity or removing an item adjusts that location.
* **Changing an order's location:** stock already taken moves from the old location to the new one.
* **Anything else** (Quick Edit, imports, the REST API, other plugins): the change goes to your default location, so the numbers still add up.

Nothing is counted twice, and products you haven't put in a location are left completely alone.

= A location choice at checkout =

Customers choose their location at checkout, as a required or optional field, with your own label ("Pickup store", "Ship from", …). It works with both the **block checkout** and the **classic checkout**, and it's shown on the order and in the order emails. Locations that don't serve customers, such as a warehouse, can hold stock without appearing at checkout. With only one location open to customers, it's assigned without asking.

= Orders by location =

Each order shows its location on the orders list, with a filter to see one location's orders, or the orders that are "Not assigned" yet. On the order screen, the Patchwork box shows where it's from and lets you change it, says which locations don't have enough stock for it, and each product shows its stock at every location.

Give each location its own **colour** and you can tell them apart at a glance: on the orders list, on each order, and next to the stock figures on your products. (Colours are only shown in your admin, never to customers.)

= One dashboard =

Patchwork Locations lives in the **Patchwork** menu, with your locations, settings and an activity log. It works with WooCommerce High-Performance Order Storage (HPOS) and classic order storage.

= Works with Patchwork Split =

With [Patchwork Split](https://wordpress.org/plugins/patchwork-order-split/), split orders keep their location, items you can't supply go back to the right location, and merging (Split Pro) only combines orders from the same location.

= More from Patchwork =

Patchwork builds practical WordPress plugins and custom fixes.

* [Our plugins](https://patchwork.guru/plugins/)
* [Need something custom for your store or site?](https://patchwork.guru/services/)
* [Support](https://patchwork.guru/support/)

== Installation ==

1. Install from **Plugins → Add New** (search for "Patchwork Locations"), or upload the `patchwork-locations` folder to `/wp-content/plugins/`.
2. Activate it. WooCommerce must be active.
3. Go to **Patchwork → Locations** and click **Add location** for each shop, warehouse or store room.
4. On the same page, choose your default location, and tick "Put the stock … into the default location" to split your existing products by location in one go.
5. Move stock between locations on each product's **Inventory** tab.

== Frequently Asked Questions ==

= How do I manage stock for multiple locations in WooCommerce? =

Add your locations under **Patchwork → Locations**, then enter each location's quantity on the product's Inventory tab. WooCommerce's stock quantity becomes the total of your locations, and orders take stock from their own location.

= What happens to WooCommerce's own stock quantity? =

It stays, as the total across all locations. That's what keeps themes, product feeds, reports and other plugins working. On a product that's split by location, the total is set from the location fields.

= Which location does an order take stock from? =

The location the customer chose at checkout, or the one you set on the order. An order with no location is "Not assigned": its stock comes from your default location, and it keeps coming from there even if you change the default later. To assign orders by hand, filter the orders list by "Not assigned".

= What happens when an order is cancelled or refunded? =

The stock goes back to the order's location: all of it on cancellation, and the restocked items on a refund.

= Can customers choose a pickup store at checkout? =

Yes. Customers choose a location at checkout, and you can call the field "Pickup store". Note that the location is recorded on the order; it doesn't add a shipping method. For a free pickup option at checkout, use WooCommerce's own Local pickup alongside it.

= Does it work with the WooCommerce block checkout? =

Yes, and with the classic checkout.

= What if stock is changed by an import or another plugin? =

The difference goes to your default location, so your locations always add up to WooCommerce's stock. That includes Quick Edit on the products list, CSV imports and the REST API. You can then move it to the right location on the product screen.

= What happens if I delete a location? =

Its stock moves to your default location (or, if you delete the default, to the next location), so nothing is lost.

= Do I have to split every product by location? =

No. Products you haven't put in a location work exactly as they do without the plugin. A one-click option in the settings puts all of them in your default location at once.

= Does it stop customers ordering something their location doesn't have? =

Not in this version. Customers can order anything WooCommerce lets them order, and a location can go below zero, like WooCommerce's stock does with backorders.

= Can I move stock between locations? =

Yes: change the quantities on the product's Inventory tab. The total stays the same when you move stock from one location to another.

= Does it work with HPOS? =

Yes. High-Performance Order Storage and classic (posts) storage are both supported.

= Does it work with variable products? =

Yes, both variations with their own stock and variable products that manage stock for all their variations.

== External services ==

This plugin uses **Freemius** (freemius.com) for optional usage data and updates.

* On first use you're asked whether to connect to Freemius to receive security and feature updates. If you choose **Allow & Continue**, Freemius receives your name and admin email address, your site URL, WordPress and PHP versions, the plugin's version and status, and plugin events such as activation, deactivation and uninstall. Nothing is sent if you skip, and you can opt out later at any time.
* No order, customer, product or stock data is ever sent.

Freemius [Terms of Service](https://freemius.com/terms/) and [Privacy Policy](https://freemius.com/privacy/).

**Support requests:** the **Patchwork → Support** form emails your message to support@patchwork.guru from your own site, only when you click **Send**. It includes the plugin you chose, your subject and message, your reply-to email address, any files you attach, and, only if you leave "Include system info" ticked, your site URL and the WordPress, WooCommerce, PHP, theme and Patchwork plugin versions (you can see the full list before sending). Support emails are used only to answer your request.

== Screenshots ==

1. Stock per location on the product's Inventory tab. WooCommerce's quantity is the total.
2. Customers choose their location at checkout (block checkout).
3. The orders list: each order's location in its own colour, and a filter by location.
4. An order's location in the Patchwork box: change it and the order's stock moves with it.
5. Patchwork → Locations: your locations and their colours, the default location, splitting existing products, and the checkout field.

== Changelog ==

= 1.0.5 =
* Fixed: saving an order page that was opened before someone else changed the order's location moved it back. The location now changes only if you changed it on that page.
* Fixed: splitting a product by location for the first time while an order came in put the sold stock back. The units sold since the page opened now come off the default location.

= 1.0.4 =
* Fixed: saving a product page that was opened before an order came in put that order's stock back (and undid an order moved between locations while the page was open). Saving now applies only the figures you changed on the page.
* Fixed: an order moved to two different locations at the same moment could keep the first location on record, so a cancellation gave its stock back there.

= 1.0.3 =
* Fixed: stock changed with Quick Edit, the REST API or a CSV import wasn't added to any location, and saving the product afterwards undid the change. It now goes to the default location, as intended.
* Fixed: an order with no location gave its stock back to, or moved it from, the current default location rather than the one it was taken from, if the default had changed since.
* Orders with no location say "Not assigned" on the orders list and the order screen, with a "Not assigned" filter to find the orders still to assign.
* The order screen says which locations don't have enough stock for the order, and the order note says so if you move it to one anyway.
* Two saves of the same order at the same moment can't move its stock twice.
* Tested with WooCommerce 11.4.

= 1.0.2 =
* The order screen's Patchwork bar script now loads as a regular WordPress script (Patchwork Core 0.7.2).

= 1.0.1 =
* Clearer wording: products not yet in a location are explained in plain terms, with a "Fix this" button on the Patchwork dashboard that goes straight to the setting.
* Order screen: the order's location now sits in the shared Patchwork box, and each product shows its stock at every location.
* Patchwork dashboard: a link back to all Patchwork plugins and an "Add location" shortcut.
* Fix: after an update, browsers now always load the new scripts and styles.

= 1.0.0 =
* First public release.
