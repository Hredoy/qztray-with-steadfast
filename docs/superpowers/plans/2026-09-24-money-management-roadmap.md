# Retail Business Software Roadmap: Product, Purchase & Money Management

> **For agentic workers:** This is a multi-phase roadmap, not a single execution plan. When you start work on a phase, turn that phase's section into its own detailed plan (write failing tests first) using `superpowers:subagent-driven-development` or `superpowers:executing-plans` — follow the style of `docs/superpowers/plans/2026-06-05-customer-order-notes.md` as a reference. Do not attempt to execute this whole document as one plan.

**Owner's business model:** Products are stocked from a supplier (MoveOn, sourced via China) and resold under the owner's own store branding, combined with local/walk-in retail sales. More capital is about to be invested into the business, so purchasing, expenses, assets, and cash all need to be trackable before that happens.

**Tech stack:** Laravel 12, Eloquent, Inertia, Vue 3, TypeScript, Ziggy routes, PHPUnit feature tests, Expo/React Native mobile app.

---

## Business Context & Pain Points

1. Products are added ad hoc (no manual CRUD UI exists — see audit below), making them hard to find and prone to duplication.
2. Local/walk-in sales have no dedicated, reliable tracking path distinct from courier-shipped sales.
3. Purchases, investment, expenses, and assets are not managed anywhere in the system today.
4. The supplier relationship is messy in a specific way: a shipment's true cost has three legs — China local cost, China→Bangladesh freight, Bangladesh warehouse→owner's location delivery — none of which are captured today (only one blended `unit_cost`).
5. The supplier often bundles multiple invoices and gets paid in one lump sum; there is currently no way to apply one payment across several purchase invoices.
6. All historical purchase invoices are available and can be backfilled — the plan does not need to rely on rough opening-balance guesses for purchases specifically (it still does for stock count and total capital invested, since those aren't invoice-documented).

## Current System Audit

*(As found in the codebase at planning time — verify against current code before implementing, since Phase 0 work is in flight.)*

| Area | What exists today | Gap |
|---|---|---|
| Inventory | `Product` + `ProductVariant` (`cost_price`, `sale_price`, `stock`) | No manual add/edit UI — products only created via AI-extracted supplier invoice import (`PurchaseImportController`). No categories, images, or duplicate detection. |
| Purchasing | `PurchaseImport` + `PurchaseImportItem` capture supplier invoices via AI extraction (Gemini) | Supplier is a free-text string (`purchase_imports.supplier`), not an entity. No paid/due tracking. Only one blended `unit_cost` per item — no freight/local-cost breakdown. |
| Retail Sales | `Invoice` model: courier booking (Steadfast/Pathao/Carrybee), COD, printing, delivery tracking, mobile app support | Actively being stabilized right now (Phase 0). No cash/local payment-method field; no explicit walk-in sale flow. |
| Dropship / Wholesale | `WholesaleOrder` model exists (`movedrop_order_id` etc. — MoveOn dropship orders, not stocked by the owner) | **Parked** — explicitly deprioritized by the owner; will be rebuilt later as its own scoped feature. Do not touch in this roadmap. |
| Dashboard | `DashboardController`: revenue, COD status, low stock, courier breakdown | No profit, expenses, payables, or cash position visibility. |
| Money management | Nothing | No `Expense`, `Asset`, `Investment/Capital`, `Supplier`, or `Cash Account` models exist at all. |

## Decisions Locked In

- **Priority:** Correct and stabilize the retail sale (`Invoice`) flow first, before building anything new.
- **WholesaleOrder:** Parked — not touched by this roadmap, rebuilt later as its own project.
- **Accounting style:** Simple cash-basis tracking (money in/out, payables, cash position) — not full double-entry bookkeeping.
- **Purchase history:** Full historical purchase invoices are available and get backfilled through the existing AI-extraction import flow, not approximated.
- **Stock & capital history:** Not invoice-documented, so these use a one-time cutover snapshot instead (see Phase 1 and Phase 6).

---

## Phase 0 — Stabilize Retail Sale (current focus, in progress)

**Goal:** Get the core retail flow fully correct and reliable end-to-end — create sale → print → courier booking → delivery status sync — on both web and mobile, before layering anything new on top.

**In-flight files** (already modified at planning time): `app/Http/Controllers/InvoiceController.php`, `app/Http/Controllers/API/Mobile/InvoiceApiController.php`, `app/Models/Invoice.php`, `app/Services/InvoicePrintPdfService.php`, `app/Console/Commands/SyncInvoiceDeliveryStatuses.php`, `app/Support/MobileData.php`, `mobile/src/screens/HomeScreen.tsx`, `mobile/src/components.tsx`, `mobile/src/types.ts`, `resources/js/pages/Dashboard.vue`, `resources/js/pages/invoices/Index.vue`, `resources/views/prints/invoices/packaging-slip-pdf.blade.php`, `routes/api.php`, `routes/web.php`.

**Also close this gap while here:** add a `payment_method` field to `Invoice` (cash / bKash / Nagad / bank / COD) and a lightweight walk-in "local sale" entry mode, so in-person sales get recorded through the same system instead of living outside it. This directly answers pain point #2 above.

**Acceptance:** A sale can be created, printed, booked with a courier, and its delivery status synced correctly on both web and mobile, with no regressions in COD handling. A local/walk-in sale can be recorded without needing a courier.

---

## Phase 1 — Fix Product Findability & Stock Accuracy

**Goal:** Products are easy to find, hard to duplicate, and stock numbers are trustworthy.

**Data model:**
- `ProductController`: add `store`/`update` (currently only `index`/`search` exist) + Vue pages for create/edit.
- `products`: add `category_id` (new `categories` table: id, name) and `image_path` (nullable string).
- New `stock_adjustments` table: `product_variant_id`, `previous_stock`, `new_stock`, `difference`, `reason`, `user_id`, timestamps.

**Key behavior:**
- Duplicate-check on save: fuzzy match new product name/SKU against existing ones (e.g. Laravel's `similar_text`/Levenshtein, or a trigram-style `LIKE` check) and warn before creating a likely duplicate.
- **Stock reconciliation (cutover step):** do one physical count of what's actually on the shelf, use the new stock-adjustment tool to correct `ProductVariant.stock` to match reality, with the count logged as the reason. From that point on, inventory value is simply `stock × cost_price` — no need to reconstruct stock history further back.

**Acceptance:** A product can be created/edited manually with a category and image. Saving a near-duplicate name/SKU triggers a warning. A stock count can be entered and the system logs the before/after/reason.

---

## Phase 2 — Purchases & Landed Cost

**Goal:** Know the *true* cost of stock, not just the supplier's invoice price.

**Data model:**
- New `suppliers` table: `name`, `phone`, `address`, `notes`. Migrate `purchase_imports.supplier` (string) → `purchase_imports.supplier_id` (FK), backfilling existing rows into `Supplier` records by matching the string value.
- New `purchase_costs` table: `purchase_import_id`, `type` (enum: `china_local`, `china_to_bd_freight`, `bd_to_local_delivery`, `customs`, `other` — kept as an enum/string so more types can be added later without a schema change), `amount`, `notes`.

**Key behavior:**
- Landed unit cost per item = `item.unit_cost` + (`item.total_cost` / shipment's total item cost) × sum of that shipment's `purchase_costs`. Allocation is by value share (weight isn't tracked per purchase item today — revisit if that changes).
- On confirming a purchase import, the computed landed unit cost updates `ProductVariant.cost_price`, so later margin reporting (Phase 7) reflects real cost, not sticker price.
- **Historical backfill:** since all past purchase invoices are available, run them through the existing `PurchaseImportController::extract` AI-extraction flow (or manual entry where extraction doesn't apply) to build accurate historical cost data — this phase does not rely on an opening-balance guess.

**Acceptance:** A purchase import can have China local cost, China→BD freight, and BD→local delivery entered per shipment, and each item's landed cost is computed and reflected in `ProductVariant.cost_price` on confirmation.

---

## Phase 3 — Supplier Payables & Bulk Payments

**Goal:** Always know what's owed to each supplier, and support paying several invoices with one lump sum the way the owner actually pays.

**Data model:**
- `purchase_imports`: add `amount_paid` (decimal, default 0) and `due` (decimal, derived or stored).
- New `purchase_payments` table: `supplier_id`, `amount`, `method`, `paid_at`, `notes`.
- New `purchase_payment_allocations` pivot table: `purchase_payment_id`, `purchase_import_id`, `allocated_amount` — a single payment can touch multiple invoices.

**Key behavior:**
- Bulk payment flow: select multiple `purchase_imports` for a supplier with `due > 0` (the ones the supplier bundled together), enter the one total actually paid, and the system **auto-allocates oldest-invoice-first** (by `invoice_date`) until the amount is exhausted — no manual splitting.
- If the total doesn't exactly match the sum of what was due (discount, rounding, adjustment), the leftover or shortfall is recorded explicitly against the last invoice touched rather than silently absorbed.
- Each `PurchaseImport.amount_paid`/`due` updates from its allocation rows; the `PurchasePayment` + allocation rows are the audit trail.

**Acceptance:** Selecting 3 unpaid invoices from the same supplier and entering one payment amount correctly reduces each invoice's due balance oldest-first, and any mismatch is visible rather than silently dropped.

---

## Phase 4 — Expenses

**Goal:** Capture recurring and one-off business costs outside of inventory purchases.

**Data model:**
- New `expenses` table: `category` (rent, ads, salaries, packaging, own courier cost, utilities, misc), `amount`, `date`, `description`, `is_recurring` (bool), `recurrence_interval` (nullable), `cash_account_id` (FK — added in Phase 6).

**Acceptance:** An expense can be logged with a category, amount, and date; recurring expenses are flagged.

---

## Phase 5 — Assets

**Goal:** Keep a simple register of things the business owns.

**Data model:**
- New `assets` table: `name`, `category`, `cost`, `purchase_date`, `status` (enum: `in_use`, `sold`, `disposed`), `notes`.

**Acceptance:** An asset can be added, and its status updated over time. No depreciation schedules needed at this scale.

---

## Phase 6 — Investment & Cash Position

**Goal:** Answer "how much cash do I actually have" and "how much have I put into this business" at any time, without needing full accounting knowledge.

**Data model:**
- New `cash_accounts` table: `name`, `type` (enum: `cash_in_hand`, `bank`, `mobile_banking`), `opening_balance`, `current_balance` (denormalized running total).
- New `capital_transactions` table: `cash_account_id`, `type` (`deposit`/`withdrawal`), `amount`, `date`, `notes`.
- New `cash_ledger_entries` table: `cash_account_id`, `source_type` (`sale`, `purchase_payment`, `expense`, `asset_purchase`, `capital`), `source_id`, `amount` (signed), `balance_after`, timestamps — every money-moving action from other phases posts one row here.

**Key behavior:**
- **Opening Capital (cutover step):** the very first `capital_transactions` row is a single "Opening Capital" entry — the owner's best estimate of total money invested in the business to date, logged as of the day this system starts being used. No need to reconstruct every past transaction before that date.
- From the cutover date forward, every local sale (Phase 0), purchase payment (Phase 3), expense (Phase 4), and asset purchase (Phase 5) posts a precise entry against a cash account.

**Acceptance:** Cash account balances update correctly as sales/payments/expenses/asset purchases happen, and the running balance always matches the sum of its ledger entries.

---

## Phase 7 — Reporting

**Goal:** Turn all of the above into decisions the owner can act on.

**Additions to `DashboardController`:**
- Real profit & loss: revenue (from `Invoice`) minus COGS (from `ProductVariant.cost_price` at time of sale) minus expenses, over a selectable period.
- Inventory valuation: `Σ(stock × cost_price)` across all variants.
- Supplier payables aging: group outstanding `purchase_imports.due` into 0–30 / 31–60 / 60+ day buckets.
- Per-product margin: `(sale_price − cost_price) / sale_price`, surfaced per product/variant.
- Cash flow: money in vs. out over time, reusing the existing `buildSalesSeries` pattern already in `DashboardController`.

**Acceptance:** The dashboard shows a period P&L figure, current inventory value, an aging payables summary, and a cash-in/cash-out trend, all computed from live data (no manual entry).

---

## Parked for Later

**WholesaleOrder / MoveOn dropship & local-sales unification** — to be rebuilt as its own scoped project once the retail flow (Phase 0) and the financial backbone (Phases 1–7) are solid. Not touched by this roadmap.

---

## Implementation Notes

- Every phase is additive to the existing schema — no rewrite of `Invoice`, `Product`, `ProductVariant`, `PurchaseImport`, or `PurchaseImportItem` is required.
- Suggested build order matches phase order above; Phase 2 and 3 both touch `PurchaseImport`/suppliers and can be built close together if convenient, but payables (3) depends on landed cost (2) being in place first so `cost_price` is trustworthy before margin numbers are shown anywhere.
- Phase 6 (cash accounts) is the first phase that other phases start writing to (purchase payments, expenses, asset purchases, local sales) — build its `CashAccount`/ledger primitives before wiring those write paths, even if the Phase 6 UI itself ships last.
