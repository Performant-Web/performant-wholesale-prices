# Rolling back Performant Wholesale Prices for WooCommerce

Version 0.1.0 is the first release, so there is no earlier plugin zip to go back to. Rolling back means
one of two things: deactivating the plugin, or deleting it and reinstalling an older zip once one exists.
Every claim below is checked against `uninstall.php`, `src/Lifecycle.php` and the code that writes data.

## Deactivating

- The plugin has no activation or deactivation hook and no scheduled (cron) events. Deactivating stops its
  filters and hooks, so every customer pays the store's own prices and sees what they saw before install.
- Nothing is deleted. The settings, role prices, quantity breaks, list prices and cached price ranges stay in
  the database, and so does the Dealer role and the roles users hold.
- Cached price ranges are transients with a one-day lifetime, so they expire on their own.
- Existing orders are never changed (SPEC §14). Orders keep the price that was charged.

## Reinstalling after deactivation

Reactivating the plugin brings back the same settings and prices, because nothing was removed. Meta keys do not
change name between versions (SPEC §14), so a later version reads what 0.1.0 wrote.

## Deleting the plugin

Deleting the plugin runs `uninstall.php`, which removes what the plugin stored, unless "Keep data on uninstall"
was ticked on WooCommerce → Wholesale Prices:

| Where | What is removed |
| --- | --- |
| Options | `perfwhole_roles`, `perfwhole_visibility`, `perfwhole_visibility_roles`, `perfwhole_login_text`, `perfwhole_denied_text`, `perfwhole_dealer_coupons` |
| Product and variation meta | `_perfwhole_prices` (role prices), `_perfwhole_breaks` (quantity breaks), `_perfwhole_list_price` (list prices) |
| Transients | every `perfwhole_vp_` price-range transient and its timeout |
| Always | the `perfwhole_keep_data` option itself |

With "Keep data" ticked, only the `perfwhole_keep_data` option is removed; everything above stays.

What is never removed: products, orders, WooCommerce's own prices (`_price`, `_regular_price`, `_sale_price`), and
the Dealer role. The role is kept because users may hold it. On a multisite network, each site follows its own
"Keep data" box.

**Removing data is not reversible.** Take a database backup before deleting the plugin without "Keep data" ticked.
The plugin keeps no copy of what it removed.

## After a rollback

- To stop dealer prices without deleting data: deactivate the plugin.
- To remove the plugin's data: tick nothing, then delete the plugin.
- To keep the data for a later reinstall: tick "Keep data on uninstall" before deleting.
