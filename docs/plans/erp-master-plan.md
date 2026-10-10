# Happy ERP — Master Plan

Scope: product & variants, multi-price, discounts, promotions, purchase, sale/POS, inventory, customers, reports, dashboard.
Designed from this project's own code; kcom's price-tier / discount / stock-ledger ideas are borrowed, its gaps (no real variants, no currency, no customer-group price lists, no reservations) are fixed here.

## 0. Starting point (what exists)

| Area | Today | Gap |
|---|---|---|
| Product | `products` + `product_variants` (`variant_name` free text, one `cost_price`, one `sale_price`, one `stock`) | No options (Size/Color), no barcode column separate from sku, one price only |
| Stock | `product_variants.stock` integer, `stock_adjustments` (manual only) | No ledger of movements, no locations, no reservation |
| Purchase | `purchase_imports` (AI-import only) + costs + payments + supplier + cash ledger | No manual purchase, no returns, no PO |
| Sale | `invoices` = courier slip, items as text | No line items, no stock deduction, no discounts/tax, no returns |
| Customer | `customers` (name, phone) + addresses | No type/group, credit, loyalty, history stats |
| Promo | none | everything |
| Dashboard | sales series, money summary, stock counts | Stock/profit numbers are wrong until sales deduct stock |
| Money | cash accounts, ledger, expenses, assets, capital | Good base — reuse |

Principles: (1) **ledger-first inventory** — `stock` becomes a cached number derived from movements; (2) **snapshot on documents** — lines copy name/price/cost/discount so history never changes; (3) **server computes money** — totals, discounts, tax never trusted from client; (4) **old data keeps working** — text `instruction` and `variant_name` stay as fallbacks; (5) every phase shippable on its own.

---

## 1. Product & variant management

### Data model
```
products            (existing) + brand_id, unit_id, type(simple|variable), status(active|draft|archived),
                    tax_id, track_stock(bool), slug, tags json, weight_g
product_options     id, product_id, name (Size, Color), position
product_option_values id, option_id, value, position, swatch (hex/image)
product_variants    (existing) + barcode (unique, nullable), option_values json (ordered ids),
                    weight_g, status, image_path, reorder_level, reorder_qty, is_default
brands, units       simple lookup tables (name, short_name, allow_decimal)
product_images      product_id, variant_id?, path, position
```
- Variants are generated from option combinations (cartesian product with a "generate / disable combos" UI); `variant_name` is derived ("M / Red") so existing screens, prints and the mobile app keep working.
- **Migration**: every existing product becomes `type=simple` with one default variant (already true) or keeps its multiple free-text variants as-is (flag `legacy_variant`); options can be attached later through a "convert to options" helper.
- SKU auto-generator + EAN-13 barcode auto-generator (already have Barcodes page); barcode must be unique across variants (lookup endpoint depends on it).
- Smart collections (from kcom): `collections` with rule JSON (category/brand/tag/price/stock) — used by promotions and storefront/wholesale catalog.

### UI
Product create/edit becomes tabs: **Basics · Options & Variants (grid editor: bulk set price/cost/stock/barcode) · Pricing · Inventory · Images**. Bulk edit in the list (price %, status, category).

---

## 2. Multi-price management

```
price_lists         id, name, code, type(retail|wholesale|distributor|custom), currency(BDT default),
                    is_default, includes_tax, starts_at/ends_at?, status
variant_prices      id, variant_id, price_list_id, price, compare_at_price?, min_qty (default 1)
                    UNIQUE(variant_id, price_list_id, min_qty)         -- quantity tiers
customer_groups     id, name, price_list_id?, default_discount_pct?, credit_limit?, payment_terms_days?
```
- `product_variants.sale_price` stays as the **default retail price** (kept in sync with the default list) → nothing existing breaks.
- Price resolution (single service `PriceResolver`): `customer.group.price_list → default list`; then best `min_qty ≤ qty` tier; then promotions (§3). Returns `{unit_price, compare_at, source, applied_discounts[]}`; used by invoice form, POS, API, wholesale catalog.
- Cost: `cost_price` = latest; add `avg_cost` (weighted average updated on every receive) and snapshot cost on every sale line for true profit. (Decision D3.)
- UI: price grid (variants × price lists), CSV import/export, "copy list A to B with +x%", price history table `price_changes` (who/when/old/new).
- Currency: single currency now; `currency` column reserved so it isn't a migration later.

---

## 3. Discounts & promotions

```
promotions          id, name, code (nullable → automatic), kind, value_type(percent|fixed|free), value,
                    applies_to(all|products|variants|categories|brands|collections), applies_ids json,
                    min_order_amount, min_qty, buy_qty/get_qty/get_target (BOGO), 
                    customer_scope(all|groups|customers|new), customer_ids json,
                    channels json(web|pos|wholesale|mobile), starts_at, ends_at,
                    usage_limit_total, usage_limit_per_customer, stackable(bool), priority int, status
promotion_redemptions id, promotion_id, invoice_id, customer_id, amount, created_at
coupons             (optional later) bulk-generated unique codes → promotion_id, used_at
```
Kinds: **product/variant discount**, **order discount**, **buy X get Y**, **free delivery**, **flash sale** (scheduled), **bundle price**, **tiered (spend ৳X get Y%)**, **first-order**, **customer-birthday** (loyalty phase).

Engine (`PromotionEngine::evaluate(cart, customer, channel)`): load active promos in window → filter by scope/limits → apply by priority; non-stackable = best single wins, stackable combine; returns per-line and order-level discounts with reasons. Same code runs in preview (UI) and final (store) so numbers always match.

Manual discounts: line discount (% or ৳) and order discount, permission-gated with max % per role + reason required above threshold.

UI: Promotions list with status chips (Scheduled/Active/Expired), create wizard, redemption report, "which promo applied" shown on invoice.

---

## 4. Inventory management

```
warehouses          id, name, code, address, is_default, type(store|warehouse|van), status
stock_levels        variant_id, warehouse_id, on_hand, reserved, damaged, reorder_level  (PK pair)
stock_movements     id, variant_id, warehouse_id, type, qty (+/-), balance_after, unit_cost,
                    ref_type, ref_id, reason, user_id, created_at          -- append-only ledger
stock_transfers     + items   (from/to warehouse, status draft→in_transit→received)
stock_takes         + items   (counted vs system, approve → creates adjustment movements)
```
Movement types: `purchase`, `purchase_return`, `sale`, `sale_return`, `transfer_in/out`, `adjustment`, `damage`, `opening`, `reserve/release`.

- **One writer**: `InventoryService::move()` inside a DB transaction with row lock; nothing else touches stock. `product_variants.stock` = sum of `on_hand` (kept in sync for old code, then retired).
- Available = on_hand − reserved. Reservation when a courier order is created but not yet shipped (Decision D1 decides the deduct point).
- Existing `stock_adjustments` data imported as `adjustment` movements; opening balance = current `stock` as `opening` movement at default warehouse.
- Alerts: low-stock / out-of-stock / dead-stock (no sale N days) / overstock; reorder suggestions → one-click draft purchase.
- Optional (flagged per product): batch + expiry (FEFO), serial/IMEI. Off by default.
- Barcode tools: scan-to-count in stock take (uses the new continuous `BarcodeScanner`), label printing exists.
- Valuation: FIFO-lite via `avg_cost`; report of inventory value by warehouse/category.

---

## 5. Purchase management

Reuse `purchase_imports` (rename concept to "Purchases"; table rename is optional, keep model alias) — adds:
- `source (import|manual)`, `status (draft|ordered|partial|received|cancelled)`, `warehouse_id`, `expected_at`, `notes`, discount/tax fields.
- `purchase_orders` stage is just status `ordered` on the same record (no separate doc until needed). Partial receiving via `purchase_receipts` (items received per date) → `InventoryService`.
- `purchase_returns` + items (debit supplier balance, stock out).
- `PurchaseReceivingService::receive()` — single place for product find/create, cost update (avg), landed costs (`applyLandedCosts` exists), movements. Both AI-import and manual flows call it; mobile API too.
- Manual UI: supplier → scan/search lines (continuous scan, unknown barcode → quick-create product) → costs → payment (existing payment/allocations + cash ledger) → save draft / receive.
- Supplier management: balance, aging (already in dashboard), statement PDF, price history per variant per supplier, last/lowest cost hint on the line.

---

## 6. Sale management (invoice + POS)

```
invoices        (existing) + subtotal, discount_total, tax_total, delivery_charge, grand_total,
                paid_amount, due_amount, payment_status, sale_type(pos|order|wholesale), channel,
                warehouse_id, price_list_id, stock_state(none|reserved|deducted), promotion snapshot json
invoice_items   id, invoice_id, variant_id, name, sku, qty, unit_price, compare_at, discount, tax,
                line_total, unit_cost (snapshot), returned_qty
invoice_payments id, invoice_id, cash_account_id, method, amount, reference, created_at   -- split payments
sale_returns    + items (restock yes/no, refund method, credit note)
```
- `InvoiceController` keeps courier flow; `store/update` accept `items[]`, call `PriceResolver` + `PromotionEngine`, compute totals server-side, write payments, call `InventoryService`, post to `CashLedgerService` (exists).
- Old invoices: no backfill; `instruction` text shown when no items.
- **POS screen** (`/pos`): full-screen, scan-first (continuous scanner + USB/BT wedge listener), customer quick-pick/create, hold/resume cart, split payment, change due, receipt print (existing print job/QZ pipeline), end-of-day cash close (open/close register against a cash account).
- Order channel: existing order-notes/wholesale orders convert into invoices with lines.
- Statuses: draft → confirmed → (shipped via courier) → delivered / returned / cancelled; stock effect tied to transitions.
- Returns/exchanges: partial qty, restock or damage bin, refund via cash account or customer credit.
- Documents: A4 invoice, 80mm receipt, packing slip (exists), credit note, quotation (status `quote`, convert to invoice).

---

## 7. Customer management

```
customers (existing) + code, email, type(retail|wholesale|business), group_id, price_list_id?, birthday,
                       tags json, notes, credit_limit, balance, loyalty_points, status(active|blocked),
                       first_order_at, last_order_at, total_orders, total_spent (cached)
customer_addresses (existing)
customer_ledger     customer_id, type(invoice|payment|return|opening|adjustment), amount(+/-), balance_after, ref
customer_segments   name, rules json  (e.g. spent>10k & last order<60d) — smart lists
customer_notes / follow_ups (optional)
loyalty_transactions customer_id, points(+/-), reason, invoice_id
```
- Profile page: orders, due, ledger, returns, fraud-check result (feature exists), RFM badges (New / Loyal / At-risk / Lost), lifetime value, preferred products.
- Receivables: due invoices list, collect payment (allocates to oldest invoice), customer statement PDF, credit-limit block/warn at sale time, reminders via WhatsApp (service exists).
- Loyalty: earn X points per ৳, redeem as payment, tiers tied to groups; birthday / win-back promos use segments.
- Duplicate merge (same phone), blocklist, import/export CSV.

---

## 8. Reports (all exportable CSV/PDF, date + warehouse + channel filters)

- **Sales**: by day/product/variant/category/brand/customer/user/channel/payment method; discount & promo performance; returns; top/bottom sellers; hourly heatmap (POS).
- **Profit**: gross profit by invoice/product/category using snapshot cost; expenses → net profit (expenses module exists); margin by price list.
- **Purchase**: by supplier/product, price variance, landed-cost summary, supplier due & aging, returns.
- **Inventory**: stock on hand/valuation, stock movement ledger (per variant), low/out/dead/overstock, ABC analysis, stock-take variances, transfers in transit, expiry (if enabled).
- **Customer**: receivable aging, top customers, new vs repeat, RFM, loyalty liability, segment sizes.
- **Finance**: cash book per account (ledger exists), daily closing, P&L, balance sheet-lite (cash + stock value + receivable + assets − payable − capital).
- **Courier**: delivery success rate, COD pending, returns by courier (data already in invoices).
Build with a shared `ReportQuery` base + one Vue `ReportTable` with filters/export so each report is ~1 query class.

---

## 9. Dashboard

- Role-aware: owner (money), sales (today/pipeline), inventory (alerts), accountant (receivables/payables).
- KPI row with period compare (today/7d/30d/custom vs previous): revenue, orders, AOV, gross profit, expenses, net, cash balance, receivable, payable, stock value.
- Charts: sales vs purchase series (exists), profit trend, sales by channel/payment, category share, top products, stock health donut.
- Action lists: low stock → "create purchase", overdue customer dues, pending COD, orders to ship, expiring promos, unpaid supplier bills.
- Fast: cached aggregates (`daily_sales_summary` table updated on invoice events + nightly rebuild) so dashboard is O(days), not O(invoices).

---

## 10. Cross-cutting

- **Roles & permissions** (spatie-style or simple policy table): owner, manager, cashier, warehouse, accountant; per-feature gates (discount limit, price edit, cost visibility, delete).
- **Audit log** on prices, stock, discounts, deletes. **Settings**: tax rules, rounding, invoice numbering (exists), allow-negative-stock, deduct point, receipt template.
- **API/mobile**: lookup, cart pricing, invoices, stock, customers — one service layer shared by web & mobile controllers (avoid the current duplication in `API/Mobile/*`).
- **Testing**: service-level tests for `InventoryService`, `PriceResolver`, `PromotionEngine`, totals math; these three are the risk.
- **Performance**: indexes on `stock_movements(variant_id, created_at)`, `invoice_items(variant_id)`, `invoices(customer_id, created_at)`; queue heavy reports/exports.

---

## 11. Phases (each shippable)

| # | Phase | Delivers |
|---|---|---|
| 1 | Foundations | `InventoryService` + `stock_movements` + opening balances, warehouses (single default), `PurchaseReceivingService` refactor, barcode lookup endpoint, tests |
| 2 | Products v2 | brands/units, options + variant generator, barcode column, product tabs UI, images |
| 3 | Pricing | price lists, tiers, groups, `PriceResolver`, price grid + history |
| 4 | Sales core | `invoice_items`, totals, split payments, stock deduct/restore, invoice form with scanner, return flow, customer ledger |
| 5 | Purchase v2 | manual purchase, partial receive, returns, supplier history |
| 6 | Promotions | engine, manual discounts + limits, promo UI, redemptions |
| 7 | POS | scan-first screen, hold, receipt, register open/close, wedge scanner |
| 8 | Customers v2 | groups, credit, receivables, loyalty, segments, profile/RFM |
| 9 | Inventory v2 | transfers, stock take (scanner), alerts, reorder → purchase, batch/expiry (opt) |
| 10 | Reports + Dashboard | report suite, summary tables, role dashboards |
| 11 | Roles/audit/mobile | permissions, audit log, mobile parity |

Rough order of risk: 1 and 4 (they change how money and stock move) — ship behind a setting and run old+new side by side on staging first.

## 12. Decisions needed

1. **Stock deduct point** for courier orders: on create (simple) / reserve then deduct on shipment (accurate, recommended)?
2. **Negative stock**: block / warn / allow?
3. **Costing**: weighted average (recommended) or last-cost?
4. **Multi-warehouse now** or single default warehouse with schema ready?
5. **Tax/VAT** needed on invoices? (affects every total)
6. **Variants**: convert existing products to option-based, or only apply to new products?
7. **Loyalty points** in scope for first release, or later?
8. **Roles**: how many staff types do you actually have today?
9. Which phase first? (My suggestion: 1 → 4 → 2/3 in parallel, since sales not deducting stock is the biggest correctness hole.)
