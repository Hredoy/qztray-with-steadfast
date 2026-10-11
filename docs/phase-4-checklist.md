# Phase 4 (Purchasing) manual browser checks

Enable in `.env`, then `php artisan config:clear` (check on a dev copy first, run `php artisan migrate` once):

- `FEATURE_PURCHASING=true` — menu flag `purchasing` (`config/features.php`, read via `Feature::on('purchasing')`): shows Purchases, Purchase Quotations, Purchase Returns, Suppliers statement.

## Bengali PDFs

dompdf cannot read woff/woff2, so the bundled web fonts do not help. Quotation and supplier-statement PDFs use a Bengali font only when a TrueType file exists:

- Add `storage/fonts/NotoSansBengali-Regular.ttf` (or `storage/fonts/Kalpurush.ttf`). No file in the repo or vendor today; PDFs fall back to DejaVu Sans (Bengali shows as boxes).
- Known limit: dompdf does no complex-script shaping, so conjuncts/vowel marks may render imperfectly even with the font. Verify visually.

## Checks

- [ ] Quotation: create (variant + new-product draft line), mark sent, mark quoted, **Accept and create purchase** redirects to an `ordered` purchase with quoted prices as unit costs; quotation shows locked and a "View purchase" link; double click creates one purchase.
- [ ] Accept is only offered when status is `quoted`.
- [ ] Receive the accepted purchase partially then fully: draft line creates the new product; cost updates (set cost); statuses go partial -> received.
- [ ] Manual purchase form, receive, return (only on fully received), supplier statement, payment allocation.
- [ ] Mobile: `POST /api/mobile/purchase-imports/manual`, `POST .../{id}/receive` (send `idempotency_key`; retry returns same result), scan via `GET /api/mobile/products/lookup`; old confirm flow and `pending/confirmed` statuses still work.
- [ ] Bangla locale: quotation, purchase, return pages have no raw keys (`npm run i18n:check` is green).
- [ ] `php artisan erp:check-invariants` exits 0 after the above.
- [ ] 360px width: tables scroll inside their container.
