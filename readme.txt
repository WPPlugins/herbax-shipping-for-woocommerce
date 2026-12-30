=== Herbax Shipping for WooCommerce ===
Contributors: santoshsuryavanshi
Tags: woocommerce, shipping, courier, cod, order tracking
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Delivery charge, delivery date and COD by pincode at checkout, parcel tracking for customers, and courier booking from the order page. For India.

== Description ==

This plugin connects your WooCommerce store to Herbax, a courier booking service for sellers in India. **You need a Herbax shipping account.** The plugin and the account are free. Parcels are paid from a prepaid wallet in your account.

= What it does =

* Shows the delivery charge and expected delivery date at checkout, by pincode
* Offers Cash on delivery only where the courier collects cash
* Shows parcel tracking on the customer's order page
* Lets you book parcels, print labels and cancel parcels from WooCommerce orders, one by one or up to 50 at once

Everything your customers can see starts switched off. Booking from WordPress has its own permission, which you give in Herbax.

It works with the classic checkout and the block checkout, and with both kinds of WooCommerce order storage.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active, and your website must use https.
2. Open WooCommerce > Herbax Shipping and press Connect to Herbax.
3. Sign in to Herbax, or open an account there, and allow the connection. A new account must be approved first.
4. Back in WordPress, enter a pincode under Try a pincode to see what the courier answers.
5. Switch on what your customers should see, and save.

Give your products a weight. For products without one, set a weight in Herbax under Connected stores.

== External services ==

This plugin uses the Herbax service (seller.herbax.in and api.herbax.in). Nothing is sent before you press Connect to Herbax.

What is sent, and when:

* When you connect: the address of your website, the plugin version, and a WooCommerce REST API key that the plugin creates. With this key Herbax reads the orders to ship, including the customer's name, address, phone number, products and amount, and writes tracking numbers back to the order.
* At checkout, if you switched on the delivery charge or the COD check: the customer's pincode and the weight and size of the parcel.
* When a customer opens an order, if you switched on tracking: the order number, to get the tracking status.
* When you open, book, cancel or print an order in WordPress: the order number and the courier you chose.

Every request also carries the address of your website and the plugin version. To deliver a parcel, Herbax shares its address and contents with the courier you book.

[Terms](https://herbax.in/terms-and-conditions), [Privacy policy](https://herbax.in/privacy-policy)

== Frequently Asked Questions ==

= Does it work outside India? =

No. Parcels are picked up and delivered in India, and the store currency must be the Indian rupee.

= What happens at checkout if the courier does not answer? =

The customer sees the charge you set for such moments, and COD stays available. Checkout never stops.

= How do I stop sharing my orders? =

Disconnect the store in Herbax under Connected stores. You can also delete the key named Herbax Shipping in WooCommerce > Settings > Advanced > REST API. Removing the plugin alone does not stop it.

== Screenshots ==

1. Parcel status and tracking number for each order, in your order list.
2. See the courier price and book the parcel from the order page.
3. Print the label or cancel the parcel before pickup.
4. Book parcels for many orders at once.
5. Your customer sees the delivery charge and expected date at checkout.
6. Your customer follows the parcel in their account.
7. Choose what customers pay and what they see.

== Changelog ==

= 1.0.0 =
* First version.
