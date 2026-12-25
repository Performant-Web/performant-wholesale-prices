# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, `Roles\RoleList`, `Prices\Store`, `Admin\ProductFields` and `Admin\Settings`: a role price can be saved and read. Milestone 2: `Prices\Resolver`, `Prices\Display`, `Prices\CartPricing`, `Prices\Cache` with the worked examples of §8 and the leak tests of §12 that touch a price; the leak tests land with the component they guard. Milestone 3: `Storefront\BreakTable` and quantity breaks. Milestone 4: `Visibility\Gate`, `Visibility\Storefront`, `Visibility\Api`, `Visibility\Schema` (hide prices until login) with the remaining leak tests. Milestone 5: the list price for dealers, `Coupons\DealerSwitch`, `Admin\PriceCheck`, `Admin\Warnings`. Milestone 6: Site Health, Copy diagnostics, the multisite and uninstall suites (§14).

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
