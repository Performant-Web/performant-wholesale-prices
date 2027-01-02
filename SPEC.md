# SPEC: Performant Wholesale Prices for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-wholesale-prices-for-woocommerce` (free on WordPress.org: the plugins API said "Plugin not found" on 2026-12-25; recheck before submission). The repository is `performant-wholesale-prices` |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-wholesale-prices.md`, `research/performant-catalog-mode.md` and `research/performant-list-price.md` (figures of 2026-12-25) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfwhole_` (options, hooks, meta, transients); REST: none of our own in v0.1; Store API extension namespace `performant-wholesale`; PHP namespace `Performant\WholesalePrices`; text domain `performant-wholesale-prices-for-woocommerce`; CLI `wp performant-wholesale` |

## 1. One-liner

A price for each customer role and quantity price breaks, with the regular price never touched; optionally hide prices until login.

(133 characters.)

## 2. The problem and who has it

A business that sells to the trade (a manufacturer, an importer, a distributor) charges dealers and contractors less than the public, and less again for larger quantities. WooCommerce has one price per product. The owner either runs two shops, edits prices by hand, or installs a wholesale suite that also brings registration forms, order forms and lead capture they did not ask for. Worse, a price meant for dealers that reaches a visitor (through a cached page, a feed or a URL) costs margin and trust.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner (manufacturer, importer, distributor) | Charge each kind of customer the right price, and show the public price to everyone else | The dealer pays the dealer price in the cart, the blocks and the order; a visitor never sees or gets it; the owner can check any product and role on one screen |
| Dealer or contractor (a logged-in customer) | See their own price, the suggested retail price and their margin, and the discount for buying more | The price on the page is the price in the cart; the break table is clear |
| Agency or developer | Add trade prices to a client's store without breaking tax, variations or the block cart | Reads prices through WooCommerce's own price functions; never writes to `_price` or `_regular_price`; testable leak paths |

## 3. Evidence: the pains we fix

From the 1–2★ review titles of the plugins in §4 (review pages read 2026-12-25; titles only, no names) and from the plugin pages.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | It breaks the site or does not work after an update: "Critical Errors Right After Activation", "Lots of issues at the moment" | [reviews of woocommerce-wholesale-prices, 1★](https://wordpress.org/support/plugin/woocommerce-wholesale-prices/reviews/?filter=1); [2★](https://wordpress.org/support/plugin/woocommerce-wholesale-prices/reviews/?filter=2) | Small, single-purpose, core hooks only; every leak and price path has a test, run against the current and previous WooCommerce (§12) |
| P2 | Poor support: "Disastrous support", "Extremely Poor Support, Beware", "Unfortunately Poor Support" | [reviews of woocommerce-wholesale-prices, 1★](https://wordpress.org/support/plugin/woocommerce-wholesale-prices/reviews/?filter=1) | The owner's "price check" screen explains any price (F11), and "Copy diagnostics" gives support the settings without product or customer names (F12) |
| P3 | Prices wrong with tax plugins and displays: "Does not work with EU VAT Compliance plugin"; unit prices not shown for the German market | [reviews of woocommerce-wholesale-prices, 2★](https://wordpress.org/support/plugin/woocommerce-wholesale-prices/reviews/?filter=2); [1★](https://wordpress.org/support/plugin/woocommerce-wholesale-prices/reviews/?filter=1) | The role price is entered like the regular price and shown through WooCommerce's own tax-aware display functions; tests for prices entered with and without tax, shown with and without tax (F5) |
| P4 | Odd product types: "Bundled and Subscription Products" | [reviews of woocommerce-wholesale-prices, 2★](https://wordpress.org/support/plugin/woocommerce-wholesale-prices/reviews/?filter=2) | Simple and variable products (and their variations) only; any other type is left on its normal price, and the readme says so (§7) |
| P5 | Slow: "Performance issues", "poorly optimized" | [reviews of tier-pricing-table](https://wordpress.org/support/plugin/tier-pricing-table/reviews/?filter=1); [reviews of woocommerce-wholesale-prices](https://wordpress.org/support/plugin/woocommerce-wholesale-prices/reviews/?filter=1) | Numeric budgets (§10) |
| P6 | A free version that holds back the point: "The free version is useless!", "time-wasting and false advertising"; quantity-based pricing, category pricing and several tiers listed as paid in the leader's readme | [reviews of tier-pricing-table](https://wordpress.org/support/plugin/tier-pricing-table/reviews/?filter=1); [plugin page](https://wordpress.org/plugins/woocommerce-wholesale-prices/) | Quantity breaks and several tiers (one role each) are in the free plugin (F2 to F4) |
| P7 | Hiding the price does not hide it, or breaks after an update: "free mode does not remove prices", "Broken with … version of WooCommerce", "Not working with any theme" | [reviews of yith-woocommerce-catalog-mode](https://wordpress.org/support/plugin/yith-woocommerce-catalog-mode/reviews/?filter=2); [reviews of hide-price-until-login](https://wordpress.org/support/plugin/hide-price-until-login/reviews/?filter=1) | The hidden price leaves every path listed in §9 "Leak paths", each with its own test (F9, F13) |

## 4. Competitors and our angle

Read on 2026-12-25 from the WordPress.org plugin API and plugin pages; no plugin was installed.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Wholesale Suite](https://wordpress.org/plugins/woocommerce-wholesale-prices/) | 20,000+ | 2026-11-30 | 4.8/5 (549) | Free: a wholesale customer role, a price per product and variation, hide retail price, a private-store mode, disable coupons for wholesale | Its readme lists quantity-based pricing, category and global percent pricing, tax controls, several tiers and product visibility as Premium; 24 one- and two-star reviews |
| [B2BKing](https://wordpress.org/plugins/b2bking-wholesale-for-woocommerce/) | 10,000+ | 2026-12-24 | 4.9/5 (113) | Highly rated | Not read in detail (§15) |
| [Tiered Pricing Table](https://wordpress.org/plugins/tier-pricing-table/) | 10,000+ | 2026-12-06 | 4.7/5 (105) | Quantity price tiers | Review titles: "The free version is useless!", "Performance issues" |
| [Whols](https://wordpress.org/plugins/whols/) | 3,000+ | 2026-12-20 | 5.0/5 (14) | Highly rated | Not read in detail |
| [WholesaleX](https://wordpress.org/plugins/wholesalex/) | 2,000+ | 2026-12-14 | 5.0/5 (70) | Highly rated | Not read in detail |
| [ELEX Role Based Pricing](https://wordpress.org/plugins/elex-woocommerce-role-based-pricing-plugin-basic/) | 2,000+ | 2026-12-23 | 4.1/5 (14) | Role based pricing | 3 of 14 reviews are one or two stars |
| [Role Based Pricing](https://wordpress.org/plugins/role-and-customer-based-pricing-for-woocommerce/) | 2,000+ | 2026-10-08 | 4.2/5 (5) | Role and customer prices | 1 of 5 reviews is one or two stars |
| [YITH WooCommerce Catalog Mode](https://wordpress.org/plugins/yith-woocommerce-catalog-mode/) (hiding prices) | 60,000+ | 2026-12-01 | 3.7/5 (45) | Hides price and add to cart | 15 of 45 reviews are one or two stars; a review says the free mode does not remove prices |
| [Hide Price Until Login](https://wordpress.org/plugins/hide-price-until-login/) | 1,000+ | 2026-10-26 | 3.5/5 (24) | Named for the job | 9 of 24 reviews are one or two stars; several say it broke on a WooCommerce update |
| [RRP (MSRP) for WooCommerce](https://wordpress.org/plugins/woocommerce-rrp/) | 1,000+ | 2026-09-30 | 4.9/5 (9) | Text before the regular and sale price | Has no separate list-price field and no margin line |

**Our angle in one sentence:** a small wholesale plugin where role prices, quantity breaks, "log in to see prices" and the dealer's margin are all free, and where every way a dealer price could leak has a test and an owner screen that explains any price.

**Parity with the closest competitor's free version** (Wholesale Suite, readme as summarised in the research of 2026-12-25).

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| A "Wholesale Customer" role | v0.1: the owner picks existing roles; an optional button adds one "Dealer" role; none is created by default | F1 |
| A price per product and per variation | v0.1, per role | F2, F3 |
| Hide the retail price from wholesale customers | v0.1: dealers see their price, not the regular price | F5 |
| A private-store mode (price and add to cart hidden until login) | v0.1: "Who sees prices" | F8, F9 |
| Disable coupons for wholesale customers | v0.1: an owner switch | F7 |
| *Listed as paid:* quantity-based pricing | v0.1, free | F4 |
| *Listed as paid:* several wholesale tiers | v0.1, free: one role per tier | F1 |
| *Listed as paid:* category and global percent pricing | v0.3, free: a percent off the store's price per role, on a category and once globally | §7, §8 F5 |
| *Listed as paid:* tax controls | not doing: prices follow the store's tax settings; per-customer tax exemption is for a tax plugin | §7 |
| *Listed as paid:* shipping and payment restrictions | not doing: another job | §7 |
| *Listed as paid:* minimum order amounts | not doing: another job, for a separate checkout-rules plugin | §7 |
| *Listed as paid:* advanced product visibility | later (not in v0.3): hiding a product reaches search, sitemaps, REST, related products and feeds, a larger leak surface than F13; revisit after user feedback | §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Wholesale Prices for WooCommerce |
| Tags (up to 5) | wholesale, role based pricing, tiered pricing, woocommerce, b2b |
| Other phrases for the readme | woocommerce wholesale prices; woocommerce role based pricing; woocommerce quantity discount table; hide price until login; dealer price; suggested retail price |

How these were chosen: competitors are named "Wholesale", "Role Based Pricing" and "Tiered Pricing". Search volumes were not measured (factory `research/METHOD.md`, known limits). `woocommerce` names a product we work with (NAMING rule 4).

## 6. Must never

On top of STANDARDS §1. Checked against §4: the closest competitor's free version also replaces the price per role and hides prices; none of these rules is stricter than that.

1. **Change `_price` or `_regular_price`** (or `_sale_price`) of any product or variation, on save, on display or on cart. Role prices live in our own meta and are applied in memory only (F5, §12).
2. **Create accounts or a login form.** The "Log in to see prices" line links to WooCommerce's own My Account page. No registration, no approval queue (F8).
3. **Let a role price, a break table or a hidden price reach someone who is not entitled to it:** through the product page, a cached page, the mini-cart, variation data, the Store API, the REST API, structured data, the add-to-cart URL or a feed we or WooCommerce write (§9 "Leak paths", F13).
4. **Charge a customer more than the store's current price** because of a role price. A role price above the current store price is ignored for the buyer and warned about in the editor (F5, F12).
5. **Show a list price as a "Was" price,** or strike it through (F10).
6. **Send data anywhere.** No outside request (§13).
7. **Touch payments, shipping or tax settings.**
8. **Load on a page that shows no price,** or for a visitor with no entitlement: no script, style or query of ours (§10).
9. **Rewrite an order.** Orders keep the prices charged; changing roles, prices or deactivating changes no existing order (§14).

## 7. Scope

What v0.1 does, all of it free.

| Capability | In v0.1 |
| --- | --- |
| A role list in settings: the owner picks existing roles; an optional button adds one "Dealer" role | yes (F1) |
| A fixed price per role, per product and per variation | yes (F2, F3) |
| A quantity-break table per role (from quantity, price), shown on the product | yes (F4) |
| The role price read at display time; never written to the regular price | yes (F5) |
| The same price in the shop, the product page, the classic cart and checkout, the Cart and Checkout blocks, the mini-cart | yes (F5, F6) |
| A statement of how prices combine, with an example, in the plugin's own screen and the readme | yes (F5) |
| An owner switch to turn coupons off for the listed roles | yes (F7) |
| "Who sees prices": everyone / logged-in customers / chosen roles, with a "Log in to see prices" line; price and add to cart hidden and the add blocked | yes (F8, F9) |
| A "List price" field shown to dealers as "Suggested retail price", "Your price" and "Your margin" | yes (F10) |
| An owner "Price check" screen: a product, a role, the price and why | yes (F11) |
| Editor warnings (role price above the regular price, break not below the role price, break the quantity step does not allow) and a Site Health test | yes (F12) |
| Copy diagnostics | yes (F12) |
| Developer function and filters | yes (§9) |

**Not doing (v1), and why:**
- **Category and global percent rules** (for example "10% off everything for dealers"): not in v0.1, which states a price per product; planned free for v0.3 (decided 2026-12-30, issue #158). A percent off the store's current price per role, set on a product category and once globally in settings. Precedence: a product or variation role price beats a category percent, which beats the global percent; of several categories the lowest result wins (the rule for two dealer roles); a break replaces any of them from its quantity; the result is never above the store's current price (Must never 4). The resolver gains one step per rule and the Price check screen shows it (F11). Worked example to be added to F5 with the build issue.
- **A price per customer** (not per role): later, after first users' feedback. It needs its own data model and a precedence rule against role prices, and no pain in §3 asks for it. Not built in v0.3.
- **Product and category visibility by role:** later, not in v0.3; revisit after feedback. Hiding a product also means search, sitemaps, REST and related-product lists.
- **A minimum order amount, shipping or payment restrictions:** other jobs, for a separate checkout-rules plugin. Not in this plugin.
- **Per-customer tax exemption:** WooCommerce and tax plugins own it.
- **Percent-off role prices on a product or variation:** not doing: a product's role price is an amount, so what the owner types is what the dealer pays. Percent applies only to the category and global rules above (v0.3).
- **Product types other than simple and variable:** bundles, subscriptions and others keep their own prices; the readme lists what was tested. Grouped products work through their simple children.
- **Registration forms, application and approval, order forms:** the owner gives a customer a role in the normal Users screen.
- **Multi-currency:** a price per currency is not in v0.1; with a currency plugin active the owner is warned (§11).
- **Orders created in the admin, imports and renewals:** the owner is trusted there (§11).
- **Editing the break table or prices by CSV:** planned free for v0.3 (decided 2026-12-30, issue #158), export and import: WP-CLI `wp performant-wholesale export|import` and one screen. Import validates every row through `Prices\Store` (the F2 and F4 rules), offers a dry run with a per-row report first, and writes only our own meta (Must never 1). Not in v0.1.
- **CSV export and import (flow):** columns `product_id`, `parent_id`, `sku`, `name`, `role`, `price`, `breaks` (`12:72;48:65`); one row per item and listed role, items by ID then role order; UTF-8 with BOM; simple, variable (own amount) and variation items, every status but trash and auto-draft; text cells starting `=`, `+`, `-`, `@`, tab or CR get a leading `'`; list prices are not exported. Export (`wp performant-wholesale export [--file=<path>] [--force]`) is built first; import and the screen follow.
- **CSV import (flow):** `wp performant-wholesale import <file> [--dry-run]`. A UTF-8 BOM is stripped; a header row is required and columns are matched by name (extra columns, `parent_id` and `name` ignored); a missing `role`, `price` or `breaks` column, or both `product_id` and `sku` missing, fails the whole file ("Missing column: role"). A leading `'` on `sku` is removed. The item is `product_id` when set, else the `sku`; both set and naming different items is a row error; it must be a simple product, a variable product or a variation. `role` must be a listed dealer role; `price` follows F2 and `breaks` (`qty:price;…`) F4, with their messages; the same item and role twice is an error on the second ("Duplicate of row N"). A blank `price` removes that role's price, a blank `breaks` its breaks (provisional, 2026-12-30: the same as the product form, so an exported file imported unchanged changes nothing). A real run validates every row first and writes nothing if any row has an error. The report (dry run and real run) lists each row (file line, header = 1), item ID, role and "unchanged", "set price 80 (was 85)", "cleared price", "set 2 breaks", "cleared breaks" or the error, then "N rows: X changes, Y unchanged, Z errors."; exit 1 on any error. Writes only through `Store::save_prices()` and `Store::save_breaks()`, then `wc_delete_product_transients()` for each changed item; no order is touched.

## 8. User flows and acceptance criteria

Terms. A **dealer role** is a role the owner listed in settings. A **role price** is the fixed price set for one role on a product or variation. A **break** is "from quantity N, this price". A user with several dealer roles gets the lowest price that applies.

1. **F1: Choose the roles.** Settings (one screen under WooCommerce): a checklist of the site's existing roles, and a button "Add a Dealer role".
   - [ ] Given a fresh install, then no role is listed as a dealer role and no role has been created; the settings say so.
   - [ ] Given the owner ticks "Wholesale" and "Contractor" and saves, then both appear on every product's price fields and nothing else changes for any user.
   - [ ] Given the owner presses "Add a Dealer role", then one role `perfwhole_dealer` is created, listed and ticked; pressing it again creates no second role.
   - [ ] Given a role is un-ticked, then its prices and breaks stay stored but are not applied, and the product fields stop showing them (§14).
   - [ ] Given a user without `manage_woocommerce`, when posting the settings or pressing the button, then nothing changes (nonce and capability).
2. **F2: Set role prices on a product.** Product data → General: one price field per dealer role under the regular price. Blank means no role price: the role pays the store price.
   - [ ] Given a simple product with regular price 100 and the role "Wholesale" set to 80, then the field is stored in `_perfwhole_prices` and `_regular_price` is still 100.
   - [ ] Given a value that is negative, text or has more decimals than the store allows, when saving, then it is rejected with a message and nothing is stored.
   - [ ] Given a role price of 0, then it is stored, a warning shows (a free product), and it is applied.
   - [ ] Given a user without `edit_products`, when posting the fields, then nothing is saved.
3. **F3: Set role prices on a variation.** Each variation has the same fields; a blank field inherits the product's price field for that role (a fixed amount for every variation).
   - [ ] Given a variable product with a Wholesale price of 80 on variation A and blank on variation B, then a Wholesale customer sees 80 for A and the regular price for B (a blank variation does not inherit a product-level amount unless the owner set one; §15 item 2).
   - [ ] Given the owner sets a product-level amount for the role, then a variation with a blank field inherits it.
   - [ ] Given the variable product's price range, then a Wholesale customer's range is made from their variation prices; a visitor's range is made from the regular and sale prices.
4. **F4: Quantity breaks.** Below the role price: a small table of rows "from quantity, price" per role (up to 10 rows). It is shown on the product page to the entitled role as a table "Buy more, pay less".
   - [ ] Given Wholesale breaks "from 12: 72" and "from 48: 65" and a Wholesale customer, then the product page shows the table with the base row "from 1: 80", and no visitor or other role sees it.
   - [ ] Given breaks with a quantity of 0, a duplicate quantity, a price above the one before, or text, when saving, then the row is rejected with a message naming the problem.
   - [ ] Given a variable product, when the shopper picks a variation, then the table shows that variation's breaks (inheriting the product's), without a page reload.
   - [ ] Given the cart line has 12 of the product, then the unit price in the cart is 72, and with 11 it is 80; a line of 6 plus another line of 6 of the same product is two lines of 6 (a break counts per cart line; §15 item 3).
   - [ ] Given the Quantity Rules plugin sets a step of 10 and a break starts at 12, then the editor warns that 12 cannot be bought (F12).
5. **F5: The price a dealer sees and pays.** At display time the price is worked out from the store's own price and the role price. It replaces the regular price; if the current sale price is lower, the lower applies; a break replaces the role price from its quantity; the result is never above the store's current price (Must never 4).

   Worked example, prices entered without tax, shown without tax. Regular 100, sale 85, Wholesale price 80, Wholesale break "from 12: 72".

   | Who | Quantity | Price per unit | Why |
   | --- | --- | --- | --- |
   | Visitor | 1 | 85 | The sale price is the store's current price |
   | Wholesale customer | 1 | 80 | The role price is below the sale price |
   | Wholesale customer | 12 | 72 | The break replaces the role price |
   | Wholesale customer, sale price changed to 70 | 1 | 70 | The sale price is lower than the role price: the lower applies |
   | Wholesale customer, sale price 70 | 12 | 70 | The sale price is lower than the break: the lower applies |
   | Wholesale customer, role price set to 120 | 1 | 85 | A role price above the store's current price is ignored (Must never 4) |

   Category and global percents (v0.3, §7). The order per role: a break reached at the quantity, then the product or variation role price, then the category percent, then the global percent; a break or role price above the store's current price is ignored as if blank and the next rule is tried. A percent is taken off the store's current price (a running sale is the base) and rounded half up to the store's price decimals, as WooCommerce rounds (filter `perfwhole_percent_price_rounded`). A variation uses its parent's categories; a percent on a category applies to products in its subcategories; of several matching categories the lowest result wins. A category percent beats the global percent even when the global would be lower.

   Worked example: regular 100, sale 85, Wholesale global 5%, category "Tools" Wholesale 10%, Wholesale break "from 12: 72", product in Tools, no role price.

   | Who | Quantity | Price per unit | Why |
   | --- | --- | --- | --- |
   | Wholesale customer | 1 | 76.50 | 10% off the store's current price 85 (category beats global) |
   | Wholesale customer | 12 | 72 | The break replaces the percent |
   | Wholesale customer, product not in Tools | 1 | 80.75 | 5% off 85 (global) |
   | Wholesale customer, role price 80 on the product | 1 | 80 | A role price beats a category percent |
   | Wholesale customer, sale price 70 | 1 | 63 | 10% off 70 |
   | Visitor | 1 | 85 | No rule applies |

   Coupons apply to this price afterwards (F7).
   - [ ] Given the table above, when each row is run in PHPUnit and in the browser, then the shop price, product page price, cart price, order line price and the displayed total agree with it.
   - [ ] Given the scheduled change of a regular or sale price (for example by Scheduled Prices), when the date passes, then the next page load uses the new store price: no copy of a store price is stored by this plugin.
   - [ ] Given the store's prices are entered with tax and shown without tax (and the reverse; and shown with tax in the cart and without in the shop), then the dealer's displayed price is the role price converted the way WooCommerce converts the regular price, in the shop, cart, checkout and mini-cart.
   - [ ] Given a customer of a dealer role in a country where the base rate differs, then the tax on the line is calculated on the role price by WooCommerce.
   - [ ] Given a dealer, then the regular price is not shown to them as a price; if a list price is set it is shown as in F10.
   - [ ] Given any of these, then `_price`, `_regular_price` and `_sale_price` in the database are unchanged after the page loads, a cart is built and an order is placed.
6. **F6: Cart, checkout and the blocks.** The same price on every path.
   - [ ] Given a dealer adds 12 on the product page, then the classic cart, the Cart block, the classic checkout, the Checkout block, the mini-cart and the order confirmation all show 72 per unit.
   - [ ] Given the dealer changes the quantity from 12 to 11 in the Cart block, then the unit price becomes 80 without a reload.
   - [ ] Given a dealer who logs out with items in the cart, then the cart is re-priced as a visitor's on the next request.
   - [ ] Given a visitor's cart, when they log in as a dealer, then the cart is re-priced as the dealer's.
   - [ ] Given an order placed, then the order line holds the price charged, and a later change of any price changes no order.
7. **F7: Coupons.** A setting "Allow coupons for dealer roles", on by default. Coupons apply after the role price.
   - [ ] Given a 10% coupon, a dealer at 80 pays 72; and the coupon's own "exclude sale items" rule follows WooCommerce's sale test (the product's sale price), unchanged by this plugin.
   - [ ] Given the setting is off, when a dealer applies any coupon, then it is refused with "Coupons are not available for your account", on the classic cart, the blocks and by a direct Store API request.
   - [ ] Given the setting is off and a visitor, then their coupons work as before.
   - [ ] Given a coupon already in a visitor's cart when they log in as a dealer and the setting is off, then the coupon is removed and a notice says so.
8. **F8: Who sees prices.** A setting "Show prices to": everyone (default), logged-in customers, or chosen roles. A text for the line shown instead (default "Log in to see prices"), with a link to the My Account page.
   - [ ] Given "everyone", then no price or button is changed by this setting.
   - [ ] Given "logged-in customers" and a visitor, then in the shop, product page, related products, widgets, the mini-cart and search results the price is replaced by the line and there is no add to cart button; the line links to the My Account page (and back to the product after login, using WooCommerce's redirect).
   - [ ] Given "chosen roles" and a logged-in user whose roles are not chosen, then they see the line too (the text for that case is "Prices are not available for your account").
   - [ ] Given an entitled user, then prices and buttons are as in F5.
   - [ ] Given any setting, then the plugin has created no user, role or login form (the optional role of F1 is created only on that button).
   - [ ] Given a product marked quote-only by Request a Quote, then that plugin's display wins and this one adds nothing.
9. **F9: Hiding is blocking.** A hidden price also blocks the sale.
   - [ ] Given prices hidden and a visitor, when the URL `?add-to-cart=ID` (or the variation form of it) is requested, then nothing is added and a notice says "Log in to buy".
   - [ ] Given the same, when a Store API request adds the item to the cart, then it is refused with a clear error and the cart is unchanged.
   - [ ] Given the same, when an existing cart (made before the setting changed) is shown, then the items are removed with a notice.
   - [ ] Given the same, when a visitor requests the product through the Store API or the REST product routes, then the price fields in the response carry no price (§9 "Leak paths"), and an authenticated request by an administrator or a shop manager carries all of them.
10. **F10: List price and margin.** A "List price" field on a product and on a variation, for display only. Shown to dealers as "Suggested retail price", "Your price" and "Your margin": the list price minus the dealer's price, and as a percent of the list price.
    - [ ] Given a list price of 120 and a Wholesale price of 80, then a Wholesale customer sees "Suggested retail price 120", "Your price 80", "Your margin 40 (33%)".
    - [ ] Given the list price is blank, then the store's regular price is used as the list price.
    - [ ] Given a list price at or below the dealer's price, then the margin line is not shown, and the editor warns the owner.
    - [ ] Given any user, then the label "Was" and a strike-through are never used for the list price.
    - [ ] Given a visitor or a user who is not a dealer, then the list price is not shown anywhere in the page, the Store API or the REST responses (the list price is not public in v0.1).
    - [ ] Given a customer of a dealer role with no role price or break on a product, then the page shows the store's price and no suggested retail price, price or margin lines (#100, #113).
    - [ ] Given a break applies (12 for 72), then the margin line follows the unit price for the quantity chosen.
11. **F11: Price check.** WooCommerce → Wholesale price check: search a product (and pick a variation), pick a role or "Visitor", enter a quantity. The screen shows the result and the steps.
    - [ ] Given Wholesale and quantity 12 for the example in F5, then the screen shows: store price 85 (regular 100, sale 85), role price 80, break 72, result 72, displayed price with the store's tax setting, and a line for each rule that applied or was ignored.
    - [ ] Given a role price above the store price, then the screen says it is ignored and why.
    - [ ] Given the owner picks "Visitor" with prices hidden, then the screen shows "No price shown: Log in to see prices".
    - [ ] Given a user without `manage_woocommerce`, then the screen is not reachable.
    - [ ] Given the screen is used, then no user is switched and no cart or session is touched; the price is computed by the same function the storefront uses.
12. **F12: Editor warnings and diagnostics.**
    - [ ] Given a role price above the regular price, when saving, then the editor shows a warning naming the product, variation and role; the value is kept as typed.
    - [ ] Given a break price at or above the role price (or the one before), or a break at a quantity another plugin's step does not allow, then the editor warns.
    - [ ] Given a list price at or below a role price, then the editor warns.
    - [ ] Given a multi-currency plugin is active (§11), then Site Health reports "Role prices are in the store's base currency".
    - [ ] Given Site Health, then one test lists the products with a warning, up to 20, with a link to each.
    - [ ] Given "Copy diagnostics", then the text holds versions, settings and counts (v0.3: "Percent for every product: set for N roles", "Categories with a percent: N"), and no product, customer, category name, price or percent.
13. **F13: Leak paths.** Each path in §9 "Leak paths" has one test that fetches it as a visitor and as a customer of another role, with a dealer price and a hidden price set, and asserts the strings are absent.
    - [ ] Given each path in §9, when requested as a visitor, then no dealer price, break table, list price or hidden price appears in the response.
    - [ ] Given a page cache in front of the site (the CI fixture uses a page-caching drop-in), when a dealer opens a product page and then a visitor opens it, then the visitor's page shows the visitor's price.
    - [ ] Given a dealer's page, then it is sent with headers that forbid shared caches (`Cache-Control: private, no-store` or the equivalent WooCommerce uses for logged-in pages) and `DONOTCACHEPAGE` is defined.
14. **F14: Orders made by the owner.**
    - [ ] Given the owner creates an order in the admin for a dealer, then the lines use WooCommerce's normal price, as the owner types them; no role price is applied.

## 9. Design

**Components** (one job each):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `Roles\RoleList` | The listed dealer roles; the optional Dealer role button; which listed roles a user has | WordPress |
| 2 | `Prices\Store` | Reads and writes role prices, breaks and list price (post meta on products and variations) | WordPress |
| 3 | `Prices\Resolver` | The one function that works out a unit price: store price, break, role price, category and global percent, sale, cap (F5) and the steps that explain it | 1, 2, 22 |
| 4 | `Prices\Display` | Applies the resolver to WooCommerce's price filters for products, variations, ranges and price HTML | 3 |
| 5 | `Prices\CartPricing` | Prices cart lines by quantity in memory (`set_price` on the cart's product object), on the classic cart and the Store API | 3 |
| 6 | `Prices\Cache` | Cache-busting for variable prices and the headers and constant for dealer pages | 1, 4 |
| 7 | `Visibility\Gate` | "Who sees prices": decides if the viewer may see a price and buy | 1 |
| 8 | `Visibility\Storefront` | Replaces the price and button with the line; blocks add to cart by URL and by form; removes unentitled cart items | 7 |
| 9 | `Visibility\Api` | Strips prices from Store API and REST product responses and refuses Store API adds | 7 |
| 10 | `Visibility\Schema` | Removes prices from structured data and feeds WooCommerce writes, when hidden | 7 |
| 11 | `Coupons\DealerSwitch` | Refuses coupons for dealer roles when the switch is off | 1 |
| 12 | `Storefront\BreakTable` | The "Buy more, pay less" table and the margin lines; the variation script; no automatic table where the block is placed | 3 |
| 13 | `Admin\ProductFields` (with `Admin\VariationFields` for each variation and `Admin\FieldMessages`, the rejection texts) | The role, break and list price fields on the product and on each variation, saved with nonce and capability | 2 |
| 14 | `Admin\Settings` | The one settings screen (with `Admin\SettingsHelp`, the how-prices-combine text, and `Admin\GlobalPercentFields`, the "Percent off for every product" field per listed dealer role, v0.3: saved through the same form; a bad value keeps the saved one and names the role) | 1 |
| 15 | `Admin\PriceCheck` (with `Admin\PriceCheckText`, the step texts) | The price check screen | 3 |
| 16 | `Admin\Warnings` (with `Admin\BreakWarnings`, v0.3: a break at or above the category or global percent price) | Editor warnings and the two Site Health tests (price warnings; a currency switcher is active: registered only when `woocommerce_currency` has a callback) | 2, 3 |
| 17 | `Api` | `perfwhole_get_price()` and the filters below | 3 |
| 18 | `Lifecycle` | Requirement check, activation, uninstall, diagnostics | WordPress |
| 19 | `Transfer\Csv`, `Transfer\Exporter`, `Transfer\Importer` (with `Transfer\ImportRow`, one row's item and changes), `Transfer\Command` | CSV export and import of role prices and breaks (v0.3): the columns and escaping; the rows, read 200 IDs at a time; import read row by row, every row validated through `Prices\Store`, all or nothing; `wp performant-wholesale export [--file=<path>] [--force]` and `wp performant-wholesale import <file> [--dry-run] [--format=table\|csv\|json]`, registered only in WP-CLI | 1, 2 |
| 20 | `Admin\Transfer` (with `Admin\TransferView`, the markup) | The WooCommerce → Wholesale import and export screen (v0.3, `manage_woocommerce`): a nonce-checked CSV download (`admin-post.php?action=perfwhole_export`); upload, dry-run report (files over 5,000 data rows refused, the upload read from PHP's temporary file and never stored in uploads), then "Import N changes" written from the transient `perfwhole_import_{user_id}` (one hour), which Cancel and a finished import delete (`admin-post.php?action=perfwhole_import`, step check, confirm or cancel) | 1, 2 |
| 21 | `Storefront\BreakTableBlock` | The dynamic block `performant-wholesale/break-table` (v0.3): renders the same table and margin lines for the entitled viewer only; the editor shows a static placeholder | 12, 7 |
| 22 | `Prices\Rules` | Reads, validates and writes the category and global percents per role (v0.3) and works out the percent price for a product and role | WordPress |
| 23 | `Admin\CategoryFields` | The "Wholesale percent off" field per listed dealer role on the product category add and edit screens (v0.3): registered on the admin side only; own nonce, `manage_product_terms`; blank removes a role, a bad value keeps the stored one and the message shows on the next load of the category screen; unlisted roles stay stored | 1, 22 |

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Dealer roles | option `perfwhole_roles` (list of role slugs) | empty | Yes, unless "Keep data" is ticked |
| Show prices to | option `perfwhole_visibility` (`everyone`, `logged_in`, `roles`) and `perfwhole_visibility_roles` | `everyone` | Same |
| The line shown instead of a price | options `perfwhole_login_text`, `perfwhole_denied_text` | "Log in to see prices"; "Prices are not available for your account" | Same |
| Allow coupons for dealer roles | option `perfwhole_dealer_coupons` | on | Same |
| Role prices | post meta `_perfwhole_prices` (role → price) on products and variations | none | Same |
| Quantity breaks | post meta `_perfwhole_breaks` (role → list of quantity and price) | none | Same |
| List price | post meta `_perfwhole_list_price` | none | Same |
| Global percent per role (v0.3) | option `perfwhole_global_percent` (role → percent), autoloaded | not set | Same |
| Category percent per role (v0.3) | term meta `_perfwhole_cat_percent` on `product_cat` terms (role → percent), with the autoloaded option `perfwhole_cat_percent_terms` listing those terms, so a store without category percents reads no categories | none | Same |
| Import in progress (v0.3) | transient `perfwhole_import_{user_id}`, one hour | none | Same |
| The Dealer role | a WordPress role `perfwhole_dealer`, created only by the button | not created | **No:** users may hold it; the owner deletes it in their role tool (§14) |
| Keep data on uninstall | option `perfwhole_keep_data` | off | Yes |

No custom tables and no cron. A transient `perfwhole_vp_{hash}` per variable product and role caches the price range; it is deleted on a price, role-list or setting change.

**Leak paths** (each is tested, F13). Every path where a price can leave the site; "dealer price" means a role price, break or list price; "hidden" means prices hidden by F8:

| # | Path | Rule |
| --- | --- | --- |
| L1 | A cached product, shop or category page | Dealer pages are sent as private and not cached; a visitor page never contains a dealer price because it is never built with one |
| L2 | The product page and the shop loop HTML | The resolver is used with the viewer's roles only |
| L3 | Variation data (`data-product_variations`, `get_available_variation`) | Built per viewer; no other role's price in it |
| L4 | The mini-cart and cart fragments | Fragments are per session; re-priced on login and logout |
| L5 | The Store API products route and the cart and checkout routes | Price fields stripped for an unentitled viewer; dealer prices only for the viewer's own roles |
| L6 | The REST API (`wc/v3/products`, variations) | Role prices are in our meta and are not registered for REST; the price fields of an unentitled viewer's reads are empty when hidden; `_price` is never changed |
| L7 | Structured data (JSON-LD `offers`) and Open Graph product tags | Removed when hidden; the visitor price when not |
| L8 | The WooCommerce product feed and sitemap, and the price filter's lookup table | We write none; the lookup table (`wc_product_meta_lookup`) holds only store prices and is never written by us; when hidden, the price filter widget and price sorting are hidden (§15 item 4) |
| L9 | The add-to-cart URL and the form post | Refused server-side when hidden (F9) |
| L10 | Emails and the order | Hold the price charged to that customer only |
| L11 | Search results and widgets (product lists, recently viewed) | Use the same price function |
| L12 | Transients and object cache | Keyed by role set; deleted on change |

**Hooks and REST:** no REST routes of ours. WooCommerce hooks to verify against the current release before use (§15 item 1): `woocommerce_product_get_price`, `woocommerce_product_variation_get_price`, `woocommerce_variation_prices_price` and `woocommerce_get_variation_prices_hash`, `woocommerce_get_price_html`, `woocommerce_available_variation`, `woocommerce_before_calculate_totals`, `woocommerce_add_to_cart_validation`, `woocommerce_coupon_is_valid`, `woocommerce_structured_data_product_offer`, `woocommerce_rest_prepare_product_object`, and the Store API's own filters and `woocommerce_store_api_add_to_cart_data` (§15 item 1).

For developers: function `perfwhole_get_price( $product, $user_id = null, $quantity = 1 )` returning the unit price and the steps; filters `perfwhole_user_roles` (the dealer roles of a user; Purchase Orders or another plugin may add), `perfwhole_can_see_prices` (bool, user), `perfwhole_price` (the result), `perfwhole_percent_price_rounded` (a category or global percent price after rounding), `perfwhole_message` (the displayed texts).

**Admin UI:** the settings, the "Price check" and the "Wholesale import and export" screens, all submenus of WooCommerce; fields in Product data (General tab and each variation); one Site Health test; editor warnings. Empty state of the settings: "No roles chosen. Prices are the store's own for everyone." No notices outside these screens.

**Component → flows map** (QUALITY.md §8, item 6):

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Roles/RoleList`, `src/Admin/Settings` | F1, F7, F8 | administrator |
| `src/Prices/Store`, `src/Admin/ProductFields`, `src/Admin/VariationFields` | F2, F3, F4, F10 | administrator, shop_manager |
| `src/Admin/CategoryFields` | F5 | administrator, shop_manager |
| `src/Prices/Resolver`, `src/Prices/Rules`, `src/Api` | F5, F11 | administrator, shop_manager, dealer |
| `src/Prices/Display`, `src/Storefront/BreakTable` | F3, F4, F5, F10 | guest, dealer |
| `src/Prices/CartPricing` | F4, F6 | guest, dealer |
| `src/Prices/Cache` | F13 | guest, dealer |
| `src/Visibility/Gate`, `Storefront` | F8, F9 | guest, customer, dealer |
| `src/Visibility/Api`, `Schema` | F9, F13 | guest, dealer |
| `src/Coupons/DealerSwitch` | F7 | guest, dealer |
| `src/Admin/PriceCheck` | F11 | administrator, shop_manager |
| `src/Admin/Warnings` | F12 | administrator, shop_manager |
| `src/Lifecycle` | F1, F12, §14 | administrator |
| `src/Transfer/Csv`, `Exporter`, `Command` | CSV export and import (§7) | shell user (WP-CLI) |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no price (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Page with prices, viewer without a dealer role, prices not hidden | +0 queries, 0 bytes of our code | a test counting queries and assets |
| Product page, shop page of 24 products, dealer | ≤ +2 queries (role prices of the page's products in one query, cold cache), +0 with a persistent object cache; script under 2 KB, loaded only on a variable product with a break table | a test counting queries; time judged nightly |
| Variable product with 30 variations, dealer, cold cache | ≤ +2 queries over the same page for a visitor | a test |
| Cart and checkout, cart of 20 lines | ≤ +3 queries total (not per line), ≤ +20 ms | a test on that request; time judged nightly |
| Product save | ≤ +2 queries | a test on the save |
| Price check screen | ≤ 15 queries, one product | a test |
| Any other admin screen, logged in | ≤ +1 query: the one `get_option` on `admin_init` that keeps the visibility setting autoloaded, and only while that setting was never saved (§9 L8, issue #44) | the org pain suite's frontend-zero spec |
| Background work | none | |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: WooCommerce with a classic theme and a block theme, Elementor, a page cache (§9 L1), and the sibling plugins below.
- Multisite: supported per site; network activation behaves as activation on each site; roles and settings are per site.
- Block editor, classic editor: the product editor is WooCommerce's; the Cart and Checkout blocks and the classic cart and checkout are supported. Shortcodes of our own: none. A block for the break table: planned free for v0.3 (decided 2026-12-30, issue #158): a dynamic block `performant-wholesale/break-table` that renders the same table and margin lines as F4 and F10 for the entitled viewer only and nothing for anyone else; the automatic table is skipped on a page whose template or content holds the block.
- WooCommerce: HPOS and the block checkout are declared compatible. Prices are read through the product object.
- **Request a Quote:** a product it marks quote-only is not priced or sold by this plugin.
- **Quantity Rules:** a break needs a quantity the step allows (F4, F12); this plugin reads the step through that plugin's own function if it is active.
- **Scheduled Prices:** the store's price on the day is the input (F5); no copy is kept.
- **Purchase Orders:** its approved roles and this plugin's dealer roles are separate lists in v0.1; both can read the other's through the filter `perfwhole_user_roles`.
- **Multi-currency plugins:** not supported in v0.1; the plugin warns (F12) and the role price is in the base currency.
- **Where role prices do not apply:** orders created in the admin, imports, REST-created orders, subscription renewals and other plugins' own order creation (F14).

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, P4 | PHPUnit `ProductTypesTest`; CI against the current and previous WooCommerce | Simple, variable, grouped children, and one unsupported type (a bundle fixture) priced as stated; no fatal on activation with the plugin set in the conflict list |
| P3, F5 | PHPUnit `ResolverTest` (the table in F5); `TaxDisplayTest` for the four combinations of entered and displayed tax | Every row of the example; displayed prices match WooCommerce's conversion |
| P5 | PHPUnit `BudgetTest` | §10 numbers |
| P6, F4 | PHPUnit `BreaksTest`; Playwright `break-table.spec` | Breaks stored, validated and applied; variable product table follows the variation; no paid gate (`NoPaidGateTest`: all of this works with no key or account) |
| P7, F9, F13 | PHPUnit `LeakPathsTest` (one case per path L1 to L12); Playwright `hidden-prices.spec` | Each path as visitor and as another role has no dealer or hidden price in the response; add by URL and by Store API refused |
| P2, F11 | Playwright `price-check.spec`; PHPUnit `PriceCheckTest` | Steps match the storefront's price for the same input, and no session is touched |
| F1 | PHPUnit `RoleListTest` | No role is created on install; the button creates one and only one; capability and nonce enforced |
| F2, F3 | PHPUnit `ProductFieldsTest` | Valid values saved; bad values rejected; inheritance as stated; `_price` unchanged |
| F5, Must never 1 | PHPUnit `NoWriteTest` | After display, cart, order and save, `_price`, `_regular_price` and `_sale_price` of every fixture product equal their values before |
| F6 | Playwright `classic-cart.spec`, `block-cart.spec`, `block-checkout.spec`, `login-logout.spec` | Same unit price in each place; re-pricing on login and logout; order line holds charged price |
| F7 | PHPUnit `CouponsTest`; Playwright `coupon-block.spec` | Coupon after price; refusal on all paths when off |
| F8 | PHPUnit `VisibilityTest`, `VisibilityStorefrontTest`; Playwright `hidden-prices.spec` | Line shown, link to My Account, no account or role created by this setting |
| F10 | PHPUnit `ListPriceTest` | Margin math, rounding, hidden when not above; never "Was"; absent for non-dealers |
| F12 | PHPUnit `WarningsTest`; Playwright `site-health.spec` | Warnings and the Site Health list; diagnostics hold no prices or names |
| F13 | Playwright `page-cache.spec` with a caching drop-in | Visitor gets the visitor price after a dealer's load |
| F14 | PHPUnit `AdminOrderTest` | Admin order lines are not re-priced |
| §14 | PHPUnit `LifecycleTest` | Deactivate keeps data; uninstall removes it, or keeps it with the box ticked; the Dealer role is kept |

Edge cases to test: a user with two dealer roles (lowest price wins); a role un-ticked after prices were set; a variation with a role price and a product with none; a break at quantity 1; a price with more decimals than the store's setting; a product with the sale price scheduled to start tomorrow; a dealer with an empty cart who logs out; a coupon with a minimum spend; a guest checkout when prices are hidden; a product with no regular price; a variable product with one variation out of stock; a huge break table (10 rows, 30 variations); a role price on a product that becomes a different type; multisite with the same user on two sites.

## 13. Privacy, security and outside connections

- **External requests:** none. No telemetry.
- **Personal data:** none stored by this plugin. It reads a user's roles from WordPress and never records who saw what. No exporter or eraser is needed.
- **Security:** settings and fields saved only with a nonce and `manage_woocommerce` (settings, price check) or `edit_products` (product fields); amounts cast and validated against the store's decimals; texts escaped on output; roles in the settings are checked against the existing role list; the price check is read-only. Hidden-price and add-to-cart checks run on the server, never only in CSS or JavaScript.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** a requirement check that shows a notice on the Plugins screen, and does nothing else, when WooCommerce is missing or too old. No role is chosen or created; prices are the store's for everyone until the owner chooses.
- **Upgrade:** meta keys never change name; a later version adds, never renames. No upgrade is needed from 0.1.
- **Deactivate:** keeps all data and the Dealer role; everyone pays the store's prices and sees what they saw before install. Existing orders are unchanged.
- **Uninstall:** removes the options, prices, breaks, list prices, percent rules (the global option, the category term meta and its list) and transients (price ranges and imports), unless "Keep data on uninstall" was ticked; products, categories and orders are never touched; the Dealer role is not removed, because users may hold it. The box is "Keep data on uninstall" on WooCommerce → Wholesale Prices, off by default; with it ticked only the box's own option is removed. On a network, each site follows its own box.

## 15. Open questions

1. The developer verifies each hook in §9 against the current WooCommerce release, and which a Cart or Checkout block request and an AJAX add to cart pass through, with a test per hook; also the Store API's filters for removing a price field from a product response for an unentitled viewer. Resolved by the developer in the first PR.
2. Whether a variation's blank field should inherit a product-level amount (F3 says yes, for amounts the owner typed on the product). The developer confirms it is understandable on the screen and records it in the issue's Decisions block.
3. Whether a break counts per cart line or across lines of the same product (F4 says per line). The developer checks how the block cart merges identical items and records the result.
4. Whether to hide the price filter widget and "sort by price" when prices are hidden. The developer decides how the lookup table is read and records it.
5. Where the "Keep data on uninstall" box lives. Resolved (#63, provisional): on the settings screen, WooCommerce → Wholesale Prices.
6. Which page-cache plugins' headers are respected (`DONOTCACHEPAGE` and `Cache-Control`); the readme lists those tested. Resolved (#123): dealer pages send `Cache-Control: private, no-store, max-age=0` and define `DONOTCACHEPAGE`; the readme lists what was tested (the CI page-cache fixture) and names no plugin not tested.

## 16. Sources

- Factory `research/performant-wholesale-prices.md`, `performant-catalog-mode.md` and `performant-list-price.md`: plugin API data and review pages (`/support/plugin/<slug>/reviews/?filter=1` and `filter=2`), 2026-12-25.
- [Wholesale Suite readme](https://wordpress.org/plugins/woocommerce-wholesale-prices/): feature list (free and Premium), read 2026-12-25 as summarised in the research.
- [Tiered Pricing Table](https://wordpress.org/plugins/tier-pricing-table/), [YITH WooCommerce Catalog Mode](https://wordpress.org/plugins/yith-woocommerce-catalog-mode/), [Hide Price Until Login](https://wordpress.org/plugins/hide-price-until-login/), [RRP (MSRP) for WooCommerce](https://wordpress.org/plugins/woocommerce-rrp/): plugin pages and review titles, 2026-12-25.
- Factory specs of the sibling plugins (Request a Quote, Purchase Orders, Quantity Rules, Scheduled Prices), read 2026-12-25 for the overlaps in §11.
