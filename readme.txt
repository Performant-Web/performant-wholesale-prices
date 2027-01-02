=== Performant Wholesale Prices for WooCommerce ===
Contributors: performantweb
Tags: wholesale, role based pricing, tiered pricing, woocommerce, b2b
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 11.2
WC tested up to: 11.4.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A price for each customer role and quantity price breaks, with the regular price never touched; optionally hide prices until login.

== Description ==

Performant Wholesale Prices for WooCommerce is in development and not yet released.

= How prices combine =

For a customer with a dealer role, the price per unit is worked out this way:

1. A role price replaces the regular price for customers with that role.
2. If the store's sale price is lower, the lower price applies.
3. From its quantity, a quantity break replaces the role price, per cart line.
4. A customer is never charged more than the store's current price: a role price above it is ignored.
5. A customer with several dealer roles gets the lowest price.
6. Coupons apply afterwards.

Example: regular price 100, sale price 85, Wholesale price 80, Wholesale break from 12: 72. A visitor pays 85; a Wholesale customer pays 80, or 72 from 12 units; if the sale price is changed to 70, the Wholesale customer pays 70; a Wholesale role price of 120 is above the store's price of 85, so it is ignored.

= Product types =

Simple and variable products, and their variations, get role prices. Grouped products are priced through their simple children. Bundles, subscriptions and other product types keep their own prices.

= Page caching =

A dealer's front-end page is sent with the header `Cache-Control: private, no-store, max-age=0` and the `DONOTCACHEPAGE` constant is defined, so a page cache that respects either one does not store it. A visitor's page never holds a dealer price, because it is never built with one.

What was tested: a page cache that keys pages by URL and ignores cookies, so it would serve a stored page to anyone. A visitor who opens a product page after a dealer has loaded it sees the visitor's price. No third-party cache plugin was tested, so none is named here. A cache that ignores both signals and serves stored pages to logged-in users is not supported.

== Changelog ==

= 0.3.0 =
* Category and global percent prices per role: a percent off the store's current price, on a product category or on every product. A role price or a break comes first, then the category, then the global percent; never above the store's price. The Price check screen shows each step. The settings screen has a "Percent off for every product" field for each dealer role, and the product category screens have a "Wholesale percent off" field for each.
* Prices for dealers now refresh when a percent or a category percent changes, and the product editor warns when a quantity break is not below the category or global percent price.
* WP-CLI: `wp performant-wholesale export` writes role prices and quantity breaks as a CSV file (one row per product or variation and dealer role).
* WooCommerce → Wholesale import and export: download the CSV, upload an edited file and read the per-row report; nothing changes until you press Import. Files over 5,000 rows need WP-CLI.
* Uninstall also removes the percent rules and any unfinished import, unless "Keep data on uninstall" is ticked; categories are kept. Copy diagnostics counts the roles with a percent for every product and the categories with a percent, without any percent or category name.

= 0.1.0 =
* WP-CLI: `wp performant-wholesale import <file> [--dry-run]` reads that file back. Every row is checked first (role, price, breaks, product); if any row has an error nothing is written. The report lists each row's change.
* In development.
* Block editor: a "Wholesale break table" block places the dealer's quantity prices and margin where you want them (for example in a block theme's single-product template). Dealers see it; everyone else sees nothing, and the automatic table is not printed a second time.
* A dealer never sees a struck-through list price, even when the store's own sale is lower than their price; the role-price warning on the product screen reads the stored regular price.
* The mini-cart shows a dealer's break price for each line's quantity, the same as the cart.
* Uninstall removes the plugin's options, role prices, quantity breaks, list prices and cached price ranges (unless "Keep data" is ticked); products, orders and the Dealer role are kept.
* Plugin does nothing and shows a notice on the Plugins screen when WooCommerce is missing or older than 11.2; activation stores nothing.
* Settings screen under WooCommerce → Wholesale Prices: choose which roles are dealer roles, or add one Dealer role with a button.
* Product screen: a price and up to 10 quantity breaks for each dealer role on simple and variable products, with a message for each value that is not saved.
* Product and variation screens: a "List price" field for the suggested retail price; dealers see it as "Suggested retail price" with "Your price" and "Your margin" on the product page (and a margin column in the break table); nobody else sees it, with a message when a value is not saved.
* Request a Quote: a product it marks quote-only gets no role price, break table, margin lines or login line from this plugin.
* A dealer role with no price of its own on a product sees the store's price only: no suggested retail price or margin lines.
* Cart, checkout and the Cart and Checkout blocks: each line is priced by its own quantity (a dealer's break applies per line), and re-priced when the shopper logs in or out.
* Settings: "Allow coupons for dealer roles" (on by default); when off, a dealer's coupons are refused in the cart, the blocks and the Store API, and removed from a cart they bring with them.
* Product page: a dealer sees a "Buy more, pay less" table of their own quantity prices, on a simple product and on each variation of a variable one (it changes when a variation is chosen); visitors and other roles see nothing.
* Who sees prices: when prices are hidden, a visitor sees "Log in to see prices" (linking to My Account and back to the product) instead of the price and the add to cart button; adding by link is refused with "Log in to buy". A cart made before the setting changed keeps its lines until checkout, when a visitor's Store API checkout removes the hidden products first (see below).
* WooCommerce → Wholesale price check: pick a product or variation, a role or "Visitor" and a quantity to see the price and every step behind it; read-only, for shop managers.
* Copy diagnostics: a plain-text block in Site Health → Info (so "Copy site info" includes it) and on the WooCommerce → Wholesale Prices screen, with versions, settings and counts for a support request; it holds no product names, customers, prices or texts and nothing is sent anywhere.
* Product and variation screens: after saving, a warning for a role price above the regular price, a quantity break that is not below the price before it or that Quantity Rules does not allow, and a list price not above a dealer price; values are kept as typed.
* Uninstall: deleting the plugin removes its settings, role prices, breaks, list prices, percent rules, cached price ranges and unfinished imports, on every site of a network; tick "Keep data on uninstall" on WooCommerce → Wholesale Prices to keep them. Products, categories, orders, the store's prices and the Dealer role are never removed.
* Tools → Site Health: a test lists up to 20 products with a price warning, each with a link, and a second test warns when a currency switcher is active, because role prices are in the base currency.
* Dealers never see a list price struck through: on the product page and in a variable product's variation data, their own price is the regular price, so no "Was" price is shown.
* A visitor's Store API checkout when prices are hidden is refused, and the hidden products are removed from their cart first, so a cart made before the setting changed is never ordered.
* Settings screen: a "How prices combine" section with the rules, the worked example and the product types that get role prices; the readme says the same.
