# Plan: Manual Purchase Add + Sale (line-item) Module

Based on this project's own code only (not salepro).

## Where we are today

| Area | Current state |
|---|---|
| Purchase | Only via `PurchaseImport` — upload a supplier invoice, Gemini extracts items, user edits, `confirm()` creates products/variants and `increment('stock')`. No way to add a purchase by hand or scan items in. |
| Purchase money | `PurchaseCost` (landed costs), `PurchasePayment` + allocations, `CashLedgerService` already exist. |
| Sale | `Invoice` is a courier/order slip: name, phone, address, `total`, `cod`, free-text `instruction`. Items are *parsed from text* (`ParseInstructionService`). **No line items, no link to `ProductVariant`, no stock deduction.** |
| Scanner | `BarcodeScanner.vue` (new engine, `continuous` mode ready). Used only in `ProductPicker` and `PurchaseImport/Show`. |

The big gap: **sales never touch stock**, so stock/inventory value on the dashboard only ever goes up.

---

## Part 1 — Purchase add (manual)

Goal: create a purchase without a PDF, scan/search items in, receive stock.

### Data
Reuse `purchase_imports` + `purchase_import_items` (already have supplier, invoice no, date, totals, paid/due, costs, payments). Add:
- `purchase_imports.source` enum `import|manual` (default `import`)
- `purchase_imports.status`: add `draft` (draft → confirmed; confirmed already means stock received)
- `purchase_imports.notes`
No new tables; payments/landed costs/ledger keep working unchanged.

### Backend
- `PurchaseController@create/store` (or new methods on `PurchaseImportController`): validate header + `items[]` (`product_variant_id` required for existing, or new-product fields), save as `draft`.
- Extract the stock logic out of `confirm()` into `PurchaseReceivingService::receive(PurchaseImport)` (find/create product+variant, increment stock, apply landed costs). Both the import flow and the manual flow call it — removes the duplicate in `API/Mobile/PurchaseImportApiController`.
- Endpoint `GET products/lookup?code=` → variant by SKU/barcode (exact), used by scanner.
- Weighted-average cost update on receive (optional, decide below).

### Frontend (`pages/PurchaseImport/Create.vue` → add "Manual" tab, or `Purchase/Add.vue`)
1. Header: supplier (existing `suppliers` picker), date, invoice no.
2. Line table: `ProductPicker` + **continuous scan** button. Scan → lookup → add line or +1 qty if already present; unknown code → "Create new product with this barcode" inline.
3. Extra costs + payment (reuse existing cost/payment components).
4. Save draft / Confirm & receive.

### Edge cases
Duplicate scan of same code (+1 qty, handled by scanner dedupe), unknown barcode, variant with no cost, editing a confirmed purchase (block; use stock adjustment), supplier due recalculation.

---

## Part 2 — Sale module (line items + stock)

Goal: sales that know what was sold, deduct stock, record profit — without breaking the courier flow.

### Data (new)
- `invoice_items`: `invoice_id`, `product_id`, `product_variant_id`, `name`, `sku`, `qty`, `unit_price`, `unit_cost` (snapshot for profit), `discount`, `line_total`.
- `invoices`: add `subtotal`, `discount`, `delivery_charge`, `stock_deducted_at` (nullable).
- Backfill: none — old invoices keep text `instruction`; screens fall back to it when `items` is empty.

### Backend
- `SaleStockService`:
  - `deduct(Invoice)` on create (walk-in) / on courier booking (delivery) — pick one trigger, see decisions.
  - `restore(Invoice)` on cancel/return/delete; idempotent via `stock_deducted_at`.
  - Write a `StockAdjustment` row (existing model) for every movement for auditability.
- `InvoiceController@store/update`: accept `items[]`, compute totals server-side (never trust client), run in a DB transaction, reject if stock is insufficient (setting: allow negative stock yes/no).
- Keep `instruction` generated from items so existing print/courier/WhatsApp code that reads it keeps working.
- `OrderNoteController@convert` and `WholesaleController` orders: map lines into `invoice_items` when converting.

### Frontend
- `InvoiceForm.vue`: add an items section above the totals — `ProductPicker` + **continuous scanner** (scan = add/+1, flash + beep), editable qty/price/discount, live subtotal; `total`/`cod` auto-filled but overridable.
- `invoices/Show.vue` + print PDFs (`packaging-slip*`): list items from `invoice_items` (fallback to parsed text).
- Mobile (`mobile/src`): same lookup endpoint; add a scan button on order creation (separate follow-up).

### Reporting
Dashboard: real COGS/profit from `unit_cost` snapshot, stock now decreases; low-stock counts become meaningful.

---

## Part 3 — Barcode integration (shared)

1. `GET /products/lookup?code=` + API twin for mobile: match `product_variants.sku`/barcode, return variant + price + stock.
2. `useBarcodeLookup()` composable: `scan(code) → variant | null`, handles unknown-code UX.
3. Wire `BarcodeScanner continuous` into Purchase add and Invoice form; keep single-shot in `ProductPicker`.
4. Hardware USB/Bluetooth scanner support (keyboard-wedge): global listener that detects fast keystroke bursts ending in Enter and routes to the same handler. (Cheap and very useful at a counter.)

---

## Suggested phases

1. **Foundations**: lookup endpoint, `PurchaseReceivingService` refactor (no behavior change), tests.
2. **Manual purchase** UI + draft/confirm.
3. **`invoice_items` + totals + form UI** (no stock change yet, feature-flagged).
4. **Stock deduction/restore** + adjustments + dashboard numbers.
5. Print/PDF/mobile updates, hardware scanner listener.

## Decisions I need from you

1. **When should sales deduct stock?** At invoice creation (simple), or at courier booking/shipment (more accurate for COD, with a "reserved" state in between)?
2. **Allow selling below zero stock?** Block, warn, or allow?
3. **Cost method:** keep last cost per variant, or weighted-average on each purchase?
4. **Old invoices:** leave text-only (recommended), or try to auto-match parsed text to variants?
5. Do you want a separate fast **POS screen** (scan → pay → print) for walk-in sales, or is extending the existing invoice form enough?
