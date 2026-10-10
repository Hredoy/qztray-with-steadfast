# ERP v3 + Pre-order — Design Spec

Status: design approved in conversation 2026-10-09; awaiting written-spec review.
Supersedes the exploratory notes in `docs/plans/` (`erp-master-plan.md`, `data-migration-and-rollout.md`, `purchase-add-and-sale-module.md`), which remain as background. This spec is the decision record. Each phase below gets its own implementation plan.

## 1. Goal & success criteria

One consistent system for: products with variants → purchasing (incl. quotations) → inventory (ledger) → sales (quotation → sale → fulfillment → shipment) → pre-orders → customers/loyalty → reports/dashboard, with the existing Laravel + Inertia/Vue app and mobile app.

Success = (a) stock and money are always explainable from ledgers; (b) nothing can be sold without stock except a pre-order; (c) all existing data (22 products / 52 variants / 20 purchases / 82 invoices / 19 customers) survives with IDs intact; (d) super admin works today, roles/warehouses/stores can be added later without refactor.

## 2. Confirmed decisions (user's words, consolidated)

**Shipping.** Invoice Action dropdown: *Move to Fulfillment → Ship*. On Ship a courier chooser (Steadfast / Pathao / Carrybee / future) appears and the user picks one per shipment.
**Stock.** Creating a sale invoice **reserves** stock. No sale if variant missing or `available ≤ 0` (flow: add product → purchase → receive → sell). Only `sale_type=preorder` may exceed available.
**Costing.** Variant shows `last_cost` read-only; on purchase the user chooses *use existing* or *set new cost*; new cost updates `last_cost`. Full `variant_cost_history` kept.
**Warehouse/store.** Multi-capable schema, one default warehouse + one default store seeded; selectors hidden until a second exists.
**Tax.** Tax rates managed in **Tax Management**; default rate set there; per product default; **editable per invoice line/invoice** at sale time; snapshotted.
**Products.** All existing products move to the new product system (options, variants, price lists).
**Loyalty.** In scope; rules (earn rate, redeem value, tiers, whether history earns) configured in **Loyalty Management** (settings UI, not hard-coded).
**Roles.** Super admin only today; tables for roles, permissions, departments, designations built now.
**Sequence.** Serial phases, no data loss, analyze & migrate current data first.

**Data answers.**
1. The 20 historical purchases (৳20,281.60) were **paid by bank to "moveon"** → create a Bank cash account and 20 purchase payments (one per purchase, bank, supplier "moveon"); supplier due becomes 0.
2. Opening money: **৳30,000 invested by others (day-to-day demands)** plus **business cash added to place the orders** → recorded as `capital_transactions` (investor capital) and an opening cash/business-cash entry. Amounts/dates/account entered through the Opening Balances form (§9), not hard-coded.
3. Physical stock count done **manually when needed**, via a **form and Excel import/export** (§9).
4. Matching the 21 invoices' item text to variants is **skipped**.
7. All past invoices affected stock but there are **no stock records**; legacy invoices never deduct (`stock_state=legacy`); real stock is established by the manual opening count.

**Pre-order decisions.**
- Model: **deposit first, then buy per demand** (customer pays deposit/full → demand pool → quotation → purchase → receive → allocate → balance → ship).
- Source: **staff on behalf of customer** — web invoice form, new invoice screen, and **mobile app (staff)**.
- Price: **locked at order time**; expected margin shown until real landed cost known.
- Cancellation: **staff chooses per case** (refund / keep as customer credit / transfer to another pre-order); defaults in settings, override requires a reason.
- Purchase quotation: **single supplier quote record** (no side-by-side compare).
- Allocation: **first paid, first served** by deposit date; staff can override.

**Menu/flow changes.**
- **Order Notes are deprecated** and merge into **Sale Quotation**; a sale quotation converts to a sale (invoice) — the existing `order-notes/{id}/convert` behaviour becomes quotation → sale.
- **Wholesale Products are deprecated** (wholesale becomes a price list + customer group on the normal sale flow). Wholesale routes/pages and `wholesale_orders` are frozen read-only, then removed after migration of any open orders (currently 0 rows).
- Sidebar is restructured (§10).

## 3. Principles

1. Ledger-first inventory: `stock_movements` is the truth; `stock_levels` and legacy `product_variants.stock` are caches.
2. Documents snapshot name/price/cost/tax/discount; history never changes.
3. Server computes money (price, promotion, tax, totals); client previews only.
4. Additive migrations; old columns kept until the new path is proven.
5. One writer per concern: `InventoryService`, `PriceResolver`, `PromotionEngine`, `PurchaseReceivingService`, `PreorderAllocator`, `CashLedgerService`.
6. Feature flags (`inventory.enforce`, `preorder.enabled`) gate behaviour changes; each phase reversible.

## 4. Domain model (additive)

**Catalog:** `brands`, `units`, `taxes`, `product_options`, `product_option_values`, `products(+type, brand_id, unit_id, tax_id, status incl. preorder_only, track_stock)`, `product_variants(+barcode unique, option_values, last_cost, avg_cost, legacy_variant_name, reorder_level)`, `variant_cost_history`, `price_lists`, `variant_prices(price_list_id, min_qty)`, `customer_groups`, `collections`, `promotions`, `promotion_redemptions`.
**Inventory:** `warehouses`, `stores`, `stock_levels(variant, warehouse, on_hand, reserved, damaged)`, `stock_movements` (append-only), `stock_transfers`, `stock_takes`.
**Purchase:** `purchase_imports(+source, status draft|ordered|partial|received|cancelled, warehouse_id)`, `purchase_receipts`, `purchase_returns`, **`purchase_quotations` + `purchase_quotation_items`**, `purchase_costs`/`payments` (existing).
**Sales:** `invoices(+sale_type pos|order|wholesale|preorder|quotation→separate, subtotal, discount_total, tax_total, grand_total, paid_amount, payment_status, stock_state, fulfillment_status, price_list_id, warehouse_id, store_id)`, `invoice_items`, `invoice_payments(+type deposit|payment|refund)`, `sale_returns`, `invoice_events`, **`sale_quotations` + items** (replaces `order_notes`), **`shipments`**, `couriers`.
**Pre-order:** `preorder_demands(id, invoice_item_id, variant_id, customer_id, qty, qty_allocated, deposit_at, status open|quoted|ordered|partial|allocated|cancelled, purchase_quotation_item_id?, purchase_item_id?)`, `preorder_allocations(demand_id, purchase_receipt_item_id, qty, overridden_by?)`.
**Customers:** `customers(+code,type,group_id,credit_limit,balance,loyalty_points,cached stats)`, `customer_ledger`, `customer_segments`, `loyalty_rules`, `loyalty_transactions`.
**Access:** `roles`, `permissions`, `role_user`, `departments`, `designations`.

## 5. Pre-order subsystem

**Creation.** On an invoice (web, mobile, new invoice form) staff toggle *Pre-order*. Each line is an existing variant or an **inline new product** (name, options, optional image, expected cost) → creates `products.status=preorder_only` + variant(s) with zero stock; becomes `active` on first receipt. Prices locked; deposit entered as `invoice_payments.type=deposit`.

**Statuses** (`invoices.fulfillment_status` for `sale_type=preorder`): `pre_ordered → in_procurement → partially_arrived → ready → fulfilling → shipped → delivered`, plus `cancelled`. Pre-order lines never reserve on-hand stock at creation; demand rows are created instead. Revenue/profit recognised at **delivery**; deposits shown as customer liability.

**Demand pool.** Screen grouped by variant: demanded, covered by open quotations/purchases, still-to-buy. Select rows → *Request quotation*.

**Purchase quotation (single supplier).** `draft → sent → quoted → accepted | rejected | expired`; fields: supplier, validity, per line quoted price/MOQ/lead time, optional extra "free stock" quantity; PDF/WhatsApp share; *Accept* creates a purchase in `ordered` state keeping demand links.

**Receive & allocate.** `PurchaseReceivingService` receives (movements, cost history, landed cost); then `PreorderAllocator` allocates received qty per variant to open demands ordered by `deposit_at` (first paid, first served), reserving stock. Staff can reorder/force/skip. Over-receipt → free stock; shortfall → demand stays `partial`. When an invoice's lines are fully allocated and balance is settled (or COD), *Move to Fulfillment* is enabled.

**Cancellation.** Action → Cancel (reason) → choose refund (cash account) / customer credit / transfer deposit to another pre-order. Setting provides defaults (e.g. non-refundable after quotation accepted); override logs reason in `invoice_events`. *Supplier failed* action bulk-cancels demands and prompts per-customer refund choice.

**Surfaces.** Web: Demand pool, Purchase Quotations, pre-order tab on Invoices. Mobile (staff): create pre-order, add deposit, status; quotations web-only. Dashboard/reports: deposits held, awaiting purchase, awaiting arrival, ready to ship, oldest age, supplier lead-time accuracy.

## 6. Sales flow (all channels)

`Sale Quotation (draft/sent/accepted/expired) → Sale (confirmed, stock reserved) → Move to Fulfillment (pick/pack) → Ship (courier chooser → shipment) → Delivered | Returned | Cancelled`. Walk-in/POS may confirm+fulfill+deliver in one action. Totals = lines − line discount − promotions + tax + delivery; tax defaults from Tax Management and is overridable per line/invoice; customer group price list drives unit price. Returns restock or damage. Courier drivers behind `couriers` registry; old `stead_fast_id`, `pathao_*`, `carrybee_*` copied into `shipments`.

## 7. Inventory

All movements through `InventoryService::move()` (transaction + row lock): `purchase`, `purchase_return`, `sale`, `sale_return`, `reserve`, `release`, `transfer_in/out`, `adjustment`, `damage`, `opening`. `available = on_hand − reserved`. Alerts: low/out/dead/overstock → one-click draft purchase. Optional batch/expiry/serial per product (off by default). Stock take via scanner (continuous mode of `BarcodeScanner.vue`, already ported).

## 8. Reports & dashboard

Report suite (sales, profit, purchase, inventory, customer, finance, courier, pre-order) on a shared `ReportQuery` + one `ReportTable` with filters and CSV/PDF export. Role-aware dashboard with period comparison and action lists, backed by cached `daily_summaries`. Customer deposits and supplier dues shown separately from revenue.

## 9. Data migration (no loss)

Order: backup → additive schema → ledger import → opening forms → enforcement on.
1. Dump DB + CSV snapshot to `storage/app/migration-backups/<date>/`.
2. Build `stock_movements` from the 20 confirmed purchases (+ `adjustment` for the 2 variants above purchased qty). Legacy stock is **untrusted** until opening count; banner shown.
3. **Opening Balances form** (web + Excel import): cash accounts (Bank, Cash, bKash…), investor capital (the ৳30k and business-cash entries), supplier payments (20 purchases paid by bank to moveon). Writes `capital_transactions`, `purchase_payments`, `cash_ledger_entries` so the ledger starts true.
4. **Stock Count form + Excel** (export template → fill physical qty → import preview with diff → apply): one `opening`/`adjustment` movement per variant; reusable any time later as a normal Stock Take.
5. Variant parse: `Key: value` → options; `N#Text` → option "Style"; else "Variant"; NULL → default variant; original text kept in `legacy_variant_name`; dry-run command prints proposals for approval. IDs never change.
6. Prices: Retail + Wholesale lists created; the 52 zero-price variants flagged in a bulk price editor with Excel import. Historical purchase costs (61 lines) seed `variant_cost_history`.
7. Purchase lines: 3 delivery/shipping lines + carton → `purchase_costs`; 1 real unlinked product linked manually; show cost before/after of `applyLandedCosts` in dry-run.
8. Invoices: legacy (82) keep `instruction`, `stock_state=legacy`, `shipments` rows from `delivery_status` (77 delivered, 4 cancelled, 1 in transit). Customers: merge 1 duplicate phone with confirmation, backfill cached stats. Loyalty starts per Loyalty Management setting (user decides whether history earns).
9. Order notes (22) migrated into `sale_quotations` (status mapped; converted ones link to their invoice); old table kept read-only until verified, then retired. `wholesale_orders` empty — drop routes/UI.
10. Invariants checked at each phase: Σ movements = on_hand per variant; purchase and invoice totals unchanged; row counts equal; restore point recorded.

## 10. Navigation (sidebar) — new structure

- **Dashboard**
- **Sales**: Sale Quotations (replaces Order Notes), Invoices / Sales, Pre-orders, Fulfillment & Shipments, Returns, POS *(later)*
- **Customers**: Customers, Groups, Receivables, Loyalty
- **Catalog**: Products, Categories, Brands, Units, Price Lists, Promotions, Barcode Labels
- **Purchasing**: Purchases (replaces "Purchase Imports"; AI import is a tab), Purchase Quotations, Demand Pool, Suppliers
- **Inventory**: Stock Overview, Movements, Stock Count (form + Excel), Transfers *(when 2nd warehouse)*, Alerts
- **Finance**: Cash Accounts, Expenses, Assets, Capital, Opening Balances
- **Reports**
- **Settings**: Business (WhatsApp, couriers), Tax Management, Loyalty Management, Pre-order & Refund Policy, Numbering, Warehouses/Stores, Users/Roles *(later)*
Removed: **Order Notes**, **Wholesale Products**. Mobile app navigation updated in the same phases (create sale quotation / sale / pre-order, scan lookup).

## 11. Phases (serial; each ends with invariant checks + restore point)

0. Backup + dry-run report command.
1. Foundations: warehouses/stores seed, roles seed (super admin), `InventoryService`, ledger import, Opening Balances form, Stock Count form + Excel, banner.
2. Verified opening stock applied (user does count); `inventory.enforce` still off.
3. Products v2: options/variants, brands/units/tax (Tax Management UI), barcode, cost history, variant parse, product tabs UI.
4. Price lists, customer groups, bulk price editor + Excel.
5. Purchase v2: manual purchase, partial receive, returns, last-cost UX, charges as landed costs, supplier payment backfill.
6. Sales v2: `invoice_items`, tax, reservation, no-stock rule, sale quotations (order-notes merge), Action dropdown, shipments + courier chooser; enable `inventory.enforce`; sidebar restructure; wholesale deprecation.
7. Pre-order: demand pool, purchase quotations, allocator, deposit/refund flows, mobile support.
8. Promotions & discounts.
9. Customers v2 + Loyalty Management.
10. POS.
11. Reports + dashboard.
12. Roles/permissions UI, departments/designations, mobile parity, legacy column retirement.

## 12. Testing strategy

Service-level tests (no UI) for `InventoryService`, `PriceResolver`, `PromotionEngine`, tax/total math, `PurchaseReceivingService`, `PreorderAllocator` (partial, over-receive, override, mid-way cancel, refund variants), reservation/release state machine, no-stock guard, revenue-recognition-at-delivery, migration scripts on a copy of production data (row counts, Σ checks).

## 13. Out of scope (for now)

Multi-supplier quotation comparison, public pre-order storefront, customer self-service portal, multi-currency, batch/serial enabled by default, automated reconciliation with courier COD payouts.

## 14. Open items (non-blocking)

- Exact investor capital / business-cash amounts and dates → entered via Opening Balances form.
- Loyalty earn/redeem values → Loyalty Management.
- Default tax % and inclusive/exclusive → Tax Management.
- Pre-order refund default policy → settings.
