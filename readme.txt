=== Performant Wholesale Prices for WooCommerce ===
Tags: wholesale, role based pricing, tiered pricing, woocommerce, b2b
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A price for each customer role and quantity price breaks, with the regular price never touched; optionally hide prices until login.

== Description ==

Performant Wholesale Prices for WooCommerce is in development and not yet released.

== Changelog ==

= 0.1.0 =
* In development.
* Plugin does nothing and shows a notice on the Plugins screen when WooCommerce is missing or older than 11.2; activation stores nothing.
* Settings screen under WooCommerce → Wholesale Prices: choose which roles are dealer roles, or add one Dealer role with a button.
* Product screen: a price and up to 10 quantity breaks for each dealer role on simple and variable products, with a message for each value that is not saved.
* Product and variation screens: a "List price" field for the suggested retail price; dealers see it as "Suggested retail price" with "Your price" and "Your margin" on the product page (and a margin column in the break table); nobody else sees it, with a message when a value is not saved.
* Cart, checkout and the Cart and Checkout blocks: each line is priced by its own quantity (a dealer's break applies per line), and re-priced when the shopper logs in or out.
* Settings: "Allow coupons for dealer roles" (on by default); when off, a dealer's coupons are refused in the cart, the blocks and the Store API, and removed from a cart they bring with them.
* Product page: a dealer sees a "Buy more, pay less" table of their own quantity prices, on a simple product and on each variation of a variable one (it changes when a variation is chosen); visitors and other roles see nothing.
* Who sees prices: when prices are hidden, a visitor sees "Log in to see prices" (linking to My Account and back to the product) instead of the price and the add to cart button; adding by link is refused with "Log in to buy", and a cart made before the setting changed is emptied.
* WooCommerce → Wholesale price check: pick a product or variation, a role or "Visitor" and a quantity to see the price and every step behind it; read-only, for shop managers.
* Copy diagnostics: a plain-text block in Site Health → Info (so "Copy site info" includes it) and on the WooCommerce → Wholesale Prices screen, with versions, settings and counts for a support request; it holds no product names, customers, prices or texts and nothing is sent anywhere.
* Product and variation screens: after saving, a warning for a role price above the regular price, a quantity break that is not below the price before it or that Quantity Rules does not allow, and a list price not above a dealer price; values are kept as typed.
* Uninstall: deleting the plugin removes its settings, role prices, breaks, list prices and cached price ranges, on every site of a network; tick "Keep data on uninstall" on WooCommerce → Wholesale Prices to keep them. Products, orders, the store's prices and the Dealer role are never removed.
* Tools → Site Health: a test lists up to 20 products with a price warning, each with a link, and a second test warns when a currency switcher is active, because role prices are in the base currency.
* Dealers never see a list price struck through: on the product page and in a variable product's variation data, their own price is the regular price, so no "Was" price is shown.
