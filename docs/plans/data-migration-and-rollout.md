# Data Migration & Rollout Plan (no data loss)

Companion to `erp-master-plan.md`. Based on a read-only analysis of the live `happy` database (2026-10-09). Nothing was modified.

## 1. Confirmed decisions

| # | Decision |
|---|---|
| Shipping | Invoice **Action dropdown → Move to Fulfillment → Ship**; on Ship a courier chooser appears (Steadfast / Pathao / Carrybee / future) and the user picks one per shipment. |
| Reservation | Creating a sale invoice **reserves** stock. Fulfillment/ship converts reservation → deducted. Cancel releases. |
| No-stock rule | Cannot sell a variant that does not exist or has `available ≤ 0`. Flow is: add product → create purchase → **receive** → sell. No negative stock, ever. |
| Costing | Variant keeps `last_cost` (shown **read-only** on sale/purchase forms). On a new purchase the user enters the cost: pick *"use existing"* or *"set new"*; setting new updates `last_cost`. Every cost change is stored in `variant_cost_history`. |
| Warehouse | Schema is multi-warehouse/multi-store; **one default warehouse + one default store** seeded; UI hides the selector until a 2nd exists. |
| Tax | Tax rates table; default rate per product; **editable per invoice line** (and per invoice) at sale time, stored as snapshot. |
| Products | **All** existing products move to the new product system (options + variants + price lists). |
| Loyalty | In scope (points earn/redeem). |
| Roles | Today only super admin; build roles/permissions/departments/designations tables now so adding staff later needs no refactor. |
| Order | Serial phases, each safe on live data (below). |

## 2. What the current data actually looks like

| Fact (from DB) | Consequence |
|---|---|
| 22 products / 52 variants, 20 purchases (all `confirmed`), 61 purchase lines, 2 suppliers, 19 customers (1 duplicate phone), 22 order notes | Small — full migration can be verified row-by-row. |
| **Stock = purchased quantity** for 50/52 variants (2 are higher: manual additions). No sale ever deducted stock, `stock_adjustments` is empty | **System stock is overstated.** 82 invoices exist (77 delivered, 4 cancelled, 1 in transit) but their items aren't linked to variants. |
| Only **21 of 82 invoices** have item text in `instruction`; the rest have none | Past sold quantities **cannot be reconstructed reliably** from invoices. |
| All 52 variants have `sale_price = 0` | Prices must be entered/imported; invoices carry manual `total`. |
| Variant names are free text like `Color number: 06`, `Net content: 10g Color classification: 02 # Natural color`, `6#Autumn has arrived`, 2 variants with `NULL` name | Parse `Key: value` pairs into options where possible; otherwise single option "Variant". |
| 5 purchase lines unlinked: 3 are **non-product charges** (Local Delivery Charge ×2, Shipping Price) and 1 Carton, 1 real product | Charges → `purchase_costs` (landed cost); only real products need linking. |
| 0 cash accounts, 0 ledger entries, 0 expenses, 0 purchase payments, `amount_paid = 0` on all purchases though ৳20,281 purchased | Money side is blank — opening balances needed. |
| 79 invoices Steadfast, 1 Pathao, 2 Carrybee; `delivery_type = 2` everywhere; `status` null; real state is in `delivery_status` | Map `delivery_status` → new fulfillment/shipment status. |
| Stock value at cost today: ≈ ৳11,286 | Will change after physical count. |

## 3. How I will handle inventory (the key risk)

Because past sales never reduced stock, I can't trust `stock`. Approach — **freeze, count, then open**:

1. **Snapshot** (before any change): `mysqldump` of the whole `happy` schema + CSV export of products/variants/stock into `storage/app/migration-backups/<date>/`. Restorable at any time.
2. Create `stock_movements` and import **history we can prove**:
   - each confirmed purchase line → a `purchase` movement dated at the purchase date (reconstructed ledger).
   - the 2 variants with stock above purchased qty → `adjustment` movement (reason: "pre-system manual add").
3. **Sales we can prove** (the 21 invoices with item text): offer a review screen that proposes variant matches from the text (fuzzy by name); user confirms; confirmed ones create `sale` movements. Unmatched ones are left untouched.
4. **Reconciliation screen** ("Opening Stock Count"): lists every variant with *system qty* and an input for *physical qty* (scanner-friendly via the new continuous scanner). Applying it writes one `adjustment` movement per variant (`reason = opening count`) so `on_hand` equals reality and the ledger explains how we got there. Until it's applied, a banner warns that stock is unverified.
5. Only after the count is applied do we **turn on** sale-time reservation/deduction (feature flag `inventory.enforce`). Before that, behaviour is unchanged.
6. `product_variants.stock` stays as a cached mirror of `stock_levels.on_hand` for old code/mobile until those are migrated, then dropped in a later release.

Result: no data deleted, the ledger always sums to `on_hand`, and the unverifiable past is closed out by a single auditable count.

## 4. Product/variant migration

1. Add new columns/tables (additive only; no drops): options, option values, brands, units, tax, `barcode`, `last_cost`, `avg_cost`, price lists, etc.
2. For each existing product → `type = variable` if >1 variant else `simple`.
3. Variant name parsing, in order: split on `;`/newline; `Key: value` → option `Key`=`value`; `N#Text` → option `Style`; else option `Variant`=full text; NULL → default variant. **Original `variant_name` is preserved** in `legacy_variant_name` and the displayed name is regenerated from options — IDs never change, so purchase lines, invoices, mobile app, and barcodes keep pointing at the same rows.
4. Prices: create `Retail` (default) and `Wholesale` price lists; move `sale_price` into Retail (all 0 now → flagged "needs price" in a bulk price editor with CSV import). `cost_price` → `last_cost` + first row in `variant_cost_history` per purchase line (we have 61 real historical costs → full history for free).
5. SKU/barcode: keep SKUs; generate EAN-13 barcodes only for variants lacking one (existing Barcodes page).
6. Dry-run command `php artisan erp:migrate-products --dry-run` prints the proposed option parse for all 52 variants so you can approve before it writes.

## 5. Purchases, suppliers, money

- Purchase lines → keep as is; link the 1 real unlinked product (manual pick), turn the 3 delivery/shipping lines and carton into `purchase_costs`/note, so landed cost reflects reality (careful: `applyLandedCosts` then recalculates; run in dry-run first to show before/after cost per variant).
- Purchases get `status` mapped: `confirmed` → `received`; new statuses added alongside.
- `amount_paid = 0` on all 20 purchases (৳20,281.60): ask you whether they were paid. If yes, create a one-time **Opening payment** per supplier from a new cash account so supplier due is correct; otherwise leave as due.
- Create cash accounts (Cash, bKash, Bank) with **opening balance** entries as `capital`/`opening` so the ledger starts true.

## 6. Sales, customers, shipping

- Invoices: add `invoice_items`, totals, payment, stock_state columns (nullable). Old invoices keep `instruction`; they get `stock_state = legacy` (never re-deducted) and `fulfillment_status`/`shipment` rows created from `delivery_status`:
  `delivered → fulfilled+delivered`, `cancelled → cancelled`, `on_the_way… → shipped`.
- New `shipments` table (invoice_id, courier, consignment id, tracking, status, cost, cod, booked_at, payload). Existing columns `stead_fast_id`, `pathao_consignment_id`, `carrybee_*` are **copied** into shipments (old columns kept until the new flow is proven, then deprecated). Courier list becomes a registry (`couriers` table + driver class) so Steadfast/Pathao/Carrybee are drivers and new couriers are drop-ins.
- Invoice Action dropdown: *Confirm → Move to Fulfillment (pick/pack, reservation confirmed) → Ship (courier chooser) → Mark delivered / Return / Cancel*. Each transition is a service call that writes movements and an `invoice_events` audit row.
- Customers: add code/type/group/credit/loyalty/balance columns; merge the 1 duplicate phone (manual confirm); backfill `total_orders`, `total_spent`, `last_order_at` from the 82 invoices; opening loyalty points = 0 (or optional points-for-history rule you choose).
- Wholesale/order-notes: unchanged until converted; conversion will create `invoice_items`.

## 7. Roles & future-proofing (now, cheaply)

Tables: `roles`, `permissions`, `role_user`, `departments`, `designations`, `users.department_id/designation_id`. Seed `super_admin` with all permissions and assign the current user. All new controllers use `Gate`/policies from day one (super admin passes everything), so adding roles later is configuration, not refactoring.
Warehouse/store: `warehouses`, `stores` with a seeded default of each; every stock/sale/purchase row carries `warehouse_id`/`store_id` defaulting to it.

## 8. Phase order (serial, each independently safe)

| # | Phase | Data impact | Rollback |
|---|---|---|---|
| 0 | Backup + dry-run reports (this plan's numbers as a command) | none | n/a |
| 1 | Foundations: warehouses/stores, roles seed, `InventoryService`, `stock_movements`, `stock_levels`; import purchase ledger; Opening Stock Count screen | additive tables; `stock` mirrored | drop new tables |
| 2 | Opening count applied → verified stock; flag `inventory.enforce` still off | writes adjustments only | reverse adjustments |
| 3 | Product system v2: options, brands/units/tax, barcode, cost history, variant-name parse | additive + `legacy_variant_name` | restore from backup / legacy name |
| 4 | Price lists + bulk price entry (fix the 52 zero prices) | additive | n/a |
| 5 | Purchase v2: manual purchase, receive, last-cost UX, charges as costs, supplier opening payments | additive | per-record |
| 6 | Sales v2: `invoice_items`, tax, reservation, no-stock rule, Action dropdown, `shipments` + courier chooser (turn on `inventory.enforce`) | new columns; legacy invoices flagged | feature flag off |
| 7 | Discounts & promotions | additive | n/a |
| 8 | Customers v2 + loyalty | additive columns + cached stats | n/a |
| 9 | POS screen | none | n/a |
| 10 | Reports + dashboard on new ledger | read-only | n/a |
| 11 | Roles/permissions UI, departments, mobile parity, retire legacy columns | cleanup last | — |

Every phase ends with: migration tests, row-count/stock-sum checks (`Σ movements = on_hand = stock` per variant; invoice totals unchanged; purchase totals unchanged), and a restore point.

## 9. Things I need from you before Phase 1

1. Are the 20 purchases (৳20,281.60) **paid**? From which account/method? (affects supplier due and cash opening balances)
2. Opening cash/bKash/bank balances today (or start from zero).
3. Can you do a **physical stock count** of the 52 variants (needed for Phase 2)? I can generate a printable/scan sheet.
4. For the 21 invoices with item text: want me to build the match-review screen, or skip and rely on the count only? (Count alone is enough; matching is optional.)
5. Default tax rate (e.g. VAT 0% / 5% / 7.5%) and whether prices are tax-inclusive.
6. Loyalty rule: points per ৳ (e.g. 1 point per ৳100) and ৳ value per point; credit past 82 orders or start fresh?
7. Should "Giveaway gift" / "Shipment" style invoices (non-sale lines) be a separate invoice type that doesn't need stock?
