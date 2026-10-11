# Phase 2 manual browser checks

Set `FEATURE_CATALOG=true` in `.env`, then `php artisan config:clear`. Check on a dev copy first.

- [ ] Catalog menu group appears with Categories, Collections, Brands, Units, Price Lists, Promotions, Barcode Labels, Import / Export.
- [ ] Products > edit: all tabs (General, Variants, Pricing, Images, ...) open; tabs keep their state when switching; save works.
- [ ] Variable product: add options, matrix is generated, existing variants keep their IDs/stock; disabling a variant hides it from the invoice picker and `/products/lookup` (unless it has stock).
- [ ] Products > Import / Export: export downloads xlsx; re-uploading it previews "0 create / N update"; a bad file is rejected with nothing written; a changed cost_price shows up in the variant's cost history (source "import").
- [ ] Products list at 360px width: no horizontal scroll, rows readable, header buttons wrap.
- [ ] Products list bulk bar: select rows, set Active / Inactive / Category, confirm dialog, result is correct.
- [ ] Barcode generate: generate missing barcodes, open Barcode Labels, print a label with the new barcode; scanning it in the invoice picker finds the variant.
- [ ] Purchase import confirm: stock increases, variant cost history gets a "purchase" row, landed costs update the cost.
- [ ] Existing screens still fine: invoice create/print, packaging slip, dashboard stock cards, mobile app product search.
