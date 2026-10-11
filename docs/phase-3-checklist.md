# Phase 3 manual browser checks

Enable in `.env`, then `php artisan config:clear` (check on a dev copy first, run `php artisan migrate` once):

- `FEATURE_CATALOG=true` — shows Catalog > Price Lists (`/prices`).
- `FEATURE_CUSTOMERS_GROUPS=true` — shows Customers > Customer Groups (`/customer-groups`, flag `customers.groups`).

Permissions: the migration adds `prices.view` / `prices.edit` and a `pricing_manager` role holding both. Super admins pass automatically. Give other users the role before testing as them.

- [ ] Super admin: Catalog > Price Lists loads; inline edit saves; a Retail edit also changes the variant's sale price (product list / invoice picker).
- [ ] Price Lists: copy list A to B with +10% and rounding shows the confirm dialog; export downloads xlsx; import preview shows errors with nothing written, apply writes.
- [ ] Zero / missing price chip filters rows; the 52 zero prices are fixed.
- [ ] Price history (`/prices/history`, or the "History" link on a row): filter by variant, list, source, date; user names and old/new prices shown; Bangla locale labels fine.
- [ ] Products > edit > Pricing tab: variant x list table (read only), per-variant History link, link to the price editor.
- [ ] User with no pricing role: `/prices` and `/prices/history` return 403; Pricing tab shows the placeholder text.
- [ ] User with only `prices.view`: `/prices` shows read-only values, no copy/import panels, no inputs; POSTs return 403.
- [ ] `pricing_manager` user: full edit works.
- [ ] Customer Groups: create group (default list, discount %, credit limit, terms); assign on the customer form; menu item hidden when `FEATURE_CUSTOMERS_GROUPS=false`.
- [ ] 360px width: prices grid and history table scroll inside their container, page does not.
- [ ] Existing screens still fine: invoice create (price from picker), mobile product search, dashboard top-margin card, barcode labels, purchase import creating new variants.
