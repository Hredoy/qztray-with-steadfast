# ERP v3 + Pre-order — Day-by-Day Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax. The owner implements one *Day* at a time; every Day is independently shippable and ends green.

**Goal:** Deliver the ERP v3 spec in ~75 small working days without data loss: modern bilingual UI, product/variant/price management, purchase + quotation, ledger-based inventory, sales (quotation → sale → fulfillment → shipment), pre-orders, customers + loyalty, promotions, reports, dashboard, roles.

**Architecture:** Additive migrations + one-writer services (`InventoryService`, `PriceResolver`, `PromotionEngine`, `PurchaseReceivingService`, `PreorderAllocator`, `CashLedgerService`) behind feature flags (`inventory.enforce`, `preorder.enabled`, `features.*` for menu). Ledgers are the truth; legacy columns are mirrored until retired. UI uses the design system in `2026-10-09-ui-design-system.md`.

**Tech Stack:** Laravel (PHP), MySQL 8, Inertia 2 + Vue 3.5 + TS, Tailwind 4, reka-ui, vue-i18n, PHPUnit, Vitest, Expo mobile app in `mobile/`.

**Spec:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md`
**UI plan:** `docs/superpowers/plans/2026-10-09-ui-design-system.md` (referenced as **UI-n** for its Task n)
**Background:** `docs/plans/data-migration-and-rollout.md` (data facts), `docs/plans/erp-master-plan.md`.

## Global Constraints

- Data facts to preserve (counts on 2026-10-09): 22 products, 52 variants, 20 purchases (61 lines, ৳20,281.60), 2 suppliers, 82 invoices (77 delivered / 4 cancelled / 1 in transit), 19 customers (1 duplicate phone), 22 order notes, 0 wholesale orders. **IDs of existing rows never change.**
- Cannot sell without stock (`available = on_hand − reserved ≤ 0`) except `sale_type=preorder`. No negative stock, ever.
- `last_cost` is read-only on forms; new cost chosen explicitly (*use existing* / *set new*); every change written to `variant_cost_history`.
- Tax: default from Tax Management; editable per line/invoice; snapshotted. Loyalty values come from Loyalty Management settings. Refund policy defaults from settings.
- Shipping: Action dropdown *Move to Fulfillment → Ship* with courier chooser; one shipment per courier pick.
- Order Notes deprecated → Sale Quotations; Wholesale Products deprecated. Legacy tables read-only after migration, dropped only in Day 75.
- Every product search/select = `ProductSelect`; every barcode/SKU field = `BarcodeInput` (scanner optional). Every new string via `t()`, with `en` + `bn`.
- Money columns `decimal(14,2)`; quantities `integer` (decimal units out of scope).
- Each Day: failing test first where logic exists → implement → `php artisan test` + `npm run build` green → commit. Before each phase's first migration: DB dump to `storage/app/migration-backups/`.
- Run `php artisan test` on a **separate test DB**, never the `happy` DB.

## Review Focus

- Two sales reserving the last unit concurrently → exactly one succeeds (row lock in `InventoryService::reserve`).
- Receiving the same purchase twice (double click / retry) must not double stock (idempotent via `received_at`/receipt rows).
- Σ `stock_movements` ≠ `stock_levels.on_hand` ≠ legacy `product_variants.stock` (invariant check command must catch any drift).
- Cancelling a pre-order after partial allocation: reserved units return to pool, deposit handled per chosen option, no orphan demand row.
- Editing a confirmed invoice/purchase after stock moved (must be blocked or produce compensating movements, never silent changes).
- Excel import with wrong headers, duplicate SKUs, blank qty, decimals, 5k rows, Bangla text; preview must show errors without partial writes.
- Revenue recognised at delivery only; deposits must not inflate revenue/profit on dashboard.
- Tax-inclusive vs exclusive rounding differences between preview (client) and stored (server).

## Conventions

- Branch per phase: `phase-N-name`; commit after each Day. Feature flags live in `config/features.php`, read through `Feature::on('x')`.
- Service tests live in `tests/Feature/<Area>/…Test.php` using `RefreshDatabase`.
- Each Day lists **Do**, **Files**, **Check** (acceptance). Steps inside a Day follow *test → fail → code → pass → commit*; exact code is given only where the Day is a design risk (marked ⚙). For other Days a code-level plan is generated at the start of that phase (`writing-plans` on that phase) so it reflects the code as it is then.

---

# PHASE 0 — Safety net & foundations (Days 1–6)

### Day 1 — Backup, branch, baseline
- **Do:** create branch `phase-0-foundations`; add `php artisan erp:backup` (mysqldump + CSV of products/variants/purchases/invoices/customers into `storage/app/migration-backups/<ts>/`); run it; record baseline row counts in `docs/plans/baseline-2026-10-09.md`. Commit current uncommitted work first (separate commit) so history is clean.
- **Files:** `app/Console/Commands/ErpBackup.php`, test `tests/Feature/Erp/BackupCommandTest.php`.
- **Check:** backup folder exists and is restorable on a scratch DB.

### Day 2 — Dry-run report command
- **Do:** `php artisan erp:dry-run` prints: variant-name parse proposals (52), unlinked purchase lines (5), stock vs purchased diff (2 variants), duplicate customer phones, invoices by delivery_status, prices = 0. Output also saved as CSV for review.
- **Files:** `app/Console/Commands/ErpDryRun.php`, `app/Support/Erp/VariantNameParser.php` (+ unit test with the real names: `Color number: 06`, `Net content: 10g Color classification: 02 # Natural color`, `6#Autumn has arrived`, `NULL`).
- **Check:** parser tests green; you approve the proposed options CSV.

### Day 3 — UI-1: tokens, fonts, no-flash theme
- **Do:** UI plan Task 1. **Check:** build green; no flash; dark/light correct.

### Day 4 — UI-2 + UI-3: ThemeSwitch + i18n core
- **Do:** UI plan Tasks 2–3 (migration `users.locale`, `LocaleController`, `SetLocale` middleware, vue-i18n, `useLocale`, `LanguageSwitch`). `LocaleTest` first.
- **Check:** switch EN↔বাংলা persists after reload; missing key falls back to English.

### Day 5 — UI-4: shell, sidebar (flagged), command palette
- **Do:** UI plan Task 4. `config/features.php` with all new menu flags `false`; sidebar shows current items + Settings group scaffold. Translate nav/auth/common to `bn`.
- **Check:** 360px mobile sidebar sheet; ⌘K opens palette.

### Day 6 — UI-5: core components + `/dev/ui` gallery
- **Do:** UI plan Task 5. Fix existing `route` TS errors in `Products/Barcodes.vue`.
- **Check:** gallery renders in 2 themes × 2 languages.

---

# PHASE 1 — Inventory ledger, opening balances, stock count (Days 7–16)

### Day 7 ⚙ — Warehouses/stores, stock tables
- **Do:** migrations `warehouses`, `stores`, `stock_levels (variant_id, warehouse_id, on_hand, reserved, damaged; PK pair)`, `stock_movements`; seed default warehouse + store (`is_default`); helper `Warehouse::default()`.
- **Files:** `database/migrations/*_create_warehouses_stores_table.php`, `*_create_stock_levels_table.php`, `*_create_stock_movements_table.php`, `app/Models/{Warehouse,Store,StockLevel,StockMovement}.php`.
```php
// stock_movements
$t->id();
$t->foreignId('product_variant_id')->constrained();
$t->foreignId('warehouse_id')->constrained();
$t->string('type', 24);            // purchase, sale, reserve, release, adjustment, opening, ...
$t->integer('qty');                // signed effect on on_hand (0 for reserve/release)
$t->integer('reserved_delta')->default(0);
$t->integer('on_hand_after'); $t->integer('reserved_after');
$t->decimal('unit_cost', 14, 2)->nullable();
$t->string('ref_type', 40)->nullable(); $t->unsignedBigInteger('ref_id')->nullable();
$t->string('reason')->nullable();
$t->foreignId('user_id')->nullable()->constrained();
$t->timestamp('created_at')->useCurrent();
$t->index(['product_variant_id', 'created_at']); $t->index(['ref_type', 'ref_id']);
```
- **Check:** `migrate:fresh --seed` creates default warehouse/store.

### Day 8 ⚙ — `InventoryService` (the core)
- **Do (TDD):**
```php
// tests/Feature/Inventory/InventoryServiceTest.php
public function test_receive_increases_on_hand_and_writes_movement(): void
{
    $v = ProductVariant::factory()->create();
    app(InventoryService::class)->move($v, 'purchase', +10, ref: ['purchase', 1], unitCost: 5);
    $this->assertSame(10, StockLevel::forVariant($v)->on_hand);
    $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $v->id, 'type' => 'purchase', 'qty' => 10, 'on_hand_after' => 10]);
}
public function test_cannot_reserve_more_than_available(): void
{
    $v = $this->variantWithStock(3);
    $this->expectException(InsufficientStock::class);
    app(InventoryService::class)->reserve($v, 4, ref: ['invoice', 1]);
}
public function test_reserve_then_release_restores_available(): void { /* reserve 2 of 5 → available 3 → release → 5 */ }
public function test_deduct_converts_reservation_to_sale(): void { /* reserve 2, deduct 2 → on_hand 3, reserved 0 */ }
public function test_legacy_stock_column_mirrors_on_hand(): void { /* product_variants.stock == on_hand after every move */ }
public function test_on_hand_never_negative(): void { /* move -1 from 0 throws */ }
```
```php
final class InventoryService
{
    public function move(ProductVariant $v, string $type, int $qty, array $ref = [], ?float $unitCost = null, ?string $reason = null, ?Warehouse $wh = null): StockMovement
    {
        return DB::transaction(function () use (...) {
            $wh ??= Warehouse::default();
            $lvl = StockLevel::lockFor($v->id, $wh->id);          // SELECT … FOR UPDATE, firstOrCreate
            if ($lvl->on_hand + $qty < 0) throw new InsufficientStock($v, $qty);
            $lvl->on_hand += $qty; $lvl->save();
            $v->forceFill(['stock' => StockLevel::totalOnHand($v->id)])->saveQuietly();   // legacy mirror
            return StockMovement::create([...]);
        });
    }
    public function reserve(ProductVariant $v, int $qty, array $ref, ?Warehouse $wh = null): StockMovement { /* lock; available = on_hand - reserved; throw if < qty; reserved += qty */ }
    public function release(...): StockMovement { /* reserved -= qty (never below 0) */ }
    public function deduct(...): StockMovement { /* reserved -= qty; on_hand -= qty; type 'sale' */ }
}
```
- **Check:** all tests green, including a concurrency test using two DB connections (or `lockForUpdate` assertion).

### Day 9 — Invariant checker + ledger import
- **Do:** `php artisan erp:check-invariants` (Σ movements = on_hand = legacy `stock`; reserved ≥ 0). `php artisan erp:import-ledger` builds `purchase` movements from 20 confirmed purchases (dated by purchase date) and `adjustment` for the 2 over-stock variants; sets `stock_levels`. Idempotent (skips if `ref` exists). Behind `--dry-run`.
- **Check:** after import, invariants pass; `stock` unchanged for all 52.

### Day 10 — Roles/permissions tables + super admin
- **Do:** migrations `roles, permissions, role_user, permission_role, departments, designations`, `users.department_id/designation_id`; seed `super_admin` with `*`; `Gate::before` grants super admin; `User::isSuperAdmin()`. No UI yet.
- **Check:** current user is super admin; policy tests pass.

### Day 11 — Opening Balances: backend
- **Do:** model/UI-less service `OpeningBalanceService`: create cash accounts (Bank, Cash, bKash…), `capital_transactions` (investor), `cash_ledger_entries` (opening), supplier payments for purchases (bank → "moveon", 20 purchases) using existing `PurchasePaymentService`. Idempotent per `opening_batch_id`.
- **Check:** after run: supplier due = 0, bank ledger = −৳20,281.60 net of capital entered; test with fixtures.

### Day 12 — Opening Balances: form + Excel
- **Do:** page `finance/OpeningBalances.vue` (accounts, capital rows, supplier payment rows) + Excel template download/upload (`maatwebsite/excel` or `openspout`) with preview → apply. Uses `MoneyText`, `DataTable`, i18n.
- **Check:** entering ৳30k investor capital + business cash + 20 payments via form works; Excel with a bad row shows error and writes nothing.

### Day 13 — Stock Count: backend
- **Do:** `stock_takes`, `stock_take_items` (variant, system_qty, counted_qty, diff); `StockTakeService::apply()` → one `adjustment` (or `opening` for the first) movement per diff, in one transaction; draft → applied; cannot apply twice.
- **Check:** tests for diff signs, idempotence, invariants.

### Day 14 — Stock Count: form + scanner + Excel
- **Do:** page `inventory/StockCount.vue`: table of all variants with counted input; **`BarcodeInput`/`ProductSelect continuous-scan`** increments counted by 1 per scan; export template (system qty hidden option), import filled sheet with preview diff; "Apply count" confirm dialog.
- **Prereq:** UI-6/UI-7 components (do them now if not done: build `BarcodeInput`, `ProductSelect`, `useBarcodeWedge`, `/products/lookup` + tests).
- **Check:** scan 3 items → counted 3; Excel round-trip works.

### Day 15 — Product lookup everywhere (UI-6/UI-7 completion)
- **Do:** swap `ProductPicker.vue` usages (`InvoiceForm.vue`, `PurchaseImport/Show.vue`) to `ProductSelect`; swap barcode/SKU fields in `Products/Create|Edit` to `BarcodeInput`; delete `ProductPicker.vue`. Mobile API twin `GET /api/mobile/products/lookup`.
- **Check:** grep finds no remaining `ProductPicker`; wedge-scan test passes.

### Day 16 — Phase 1 wrap
- **Do:** unverified-stock banner (until a stock take is applied), Inventory sidebar entries (Stock Overview, Movements, Stock Count) turned on via flags, `bn` strings, invariants command in CI/readme. **You perform the physical count now (or later); `inventory.enforce` stays off.**
- **Check:** `erp:check-invariants` green; merge `phase-1`.

---

# PHASE 2 — Products v2 (Days 17–26)

### Day 17 — Catalog lookups: brands, units, taxes, Tax Management UI
- **Do:** tables + CRUD pages (`settings/Tax.vue` with default rate + inclusive/exclusive switch stored in `business_settings`); `products.tax_id, brand_id, unit_id`. Seed units (pcs, box, set).
- **Check:** default tax saved & read via `TaxSettings::default()`.

### Day 18 — Options & variant schema
- **Do:** `product_options`, `product_option_values`; `products.type (simple|variable), status`, `product_variants.barcode (unique nullable), option_values json, legacy_variant_name, reorder_level, last_cost, avg_cost, is_default`; `variant_cost_history`.
- **Check:** migration additive; `migrate:rollback` works.

### Day 19 — Migrate existing variants (dry-run → apply)
- **Do:** `erp:migrate-products --dry-run` (uses `VariantNameParser`) → review CSV (Day 2) → `--apply` in transaction: create options/values, set `legacy_variant_name`, regenerate display `variant_name`, set `last_cost` from `cost_price`, seed `variant_cost_history` from 61 purchase lines. Set `type`.
- **Check:** all 52 variant IDs unchanged; purchase lines/invoices unaffected; invariants green.

### Day 20 — Product edit page (tabs): Basics & Options/Variants
- **Do:** new `Products/Edit.vue` tabs: Basics · Options & Variants (option editor, generate combos, enable/disable, bulk set) · Pricing (placeholder) · Inventory (read-only levels + movements) · Images. i18n.
- **Check:** create a product with Size×Color → 6 variants generated; editing preserves IDs.

### Day 21 — Barcode generation & uniqueness
- **Do:** SKU/EAN-13 generator service (check digit via `lib/barcode.ts` logic mirrored in PHP), `BarcodeInput generate` button, uniqueness validation across variants, Barcode Labels page uses new column.
- **Check:** duplicate barcode rejected with message; EAN check digit tests.

### Day 22 — Product list v2
- **Do:** `Products/Index.vue` with `DataTable`, filters (category, brand, status, stock state), stock/price columns per variant expand, bulk actions (status, category).
- **Check:** 360px card mode; bn labels.

### Day 23 — Categories & collections
- **Do:** category tree CRUD (existing `categories` table), smart `collections` (rules JSON) with preview count.
- **Check:** collection rule "brand=X & stock>0" returns expected products (test).

### Day 24 — Cost history UX
- **Do:** `variant_cost_history` viewer on product Inventory tab; `CostService::setLastCost(variant, cost, source)` used by purchases later; read-only `last_cost` field component `CostField` (shows last cost; toggle *use existing / set new*).
- **Check:** unit tests for history rows and avg-cost update.

### Day 25 — Product images & import/export
- **Do:** multi-image upload with variant mapping; product Excel import/export (create/update by SKU, preview).
- **Check:** bad-row import writes nothing.

### Day 26 — Phase 2 wrap
- **Do:** regression of all existing screens that read `variant_name`/`cost_price` (prints, mobile, wholesale); menu flag `catalog` on. Merge.

---

# PHASE 3 — Pricing (Days 27–31)

### Day 27 — Price lists schema + seed
- **Do:** `price_lists`, `variant_prices (variant, list, price, compare_at, min_qty)`, `customer_groups (price_list_id)`; seed Retail (default) + Wholesale; mirror `product_variants.sale_price` ⇄ Retail default.
### Day 28 ⚙ — `PriceResolver`
- **Do (TDD):** `resolve(variant, qty, customer?)` → `{unit_price, compare_at, list, source}`; tests: group list overrides default, quantity tier, fallback to retail, missing price throws `NoPriceDefined`.
### Day 29 — Bulk price editor + Excel
- **Do:** grid (variants × lists) with inline edit, "copy list A→B ±%", Excel import/export; fix the 52 zero prices; `price_changes` audit rows.
### Day 30 — Customer groups UI
- **Do:** groups CRUD (default list, default discount %, credit limit, terms days); assign on customer form.
### Day 31 — Phase 3 wrap + tests
- **Do:** price history viewer, permissions gates (`prices.edit`), menu flag; merge.

---

# PHASE 4 — Purchase v2 & quotations (Days 32–42)

### Day 32 ⚙ — `PurchaseReceivingService` refactor (no behaviour change)
- **Do:** extract `confirm()` logic (find/create product+variant, increment stock, landed cost) from `PurchaseImportController` and `API/Mobile/PurchaseImportApiController` into the service; route stock through `InventoryService`; tests replicate current behaviour first (characterisation), then refactor. Idempotent via `received_at`.
- **Check:** both controllers call the service; characterisation tests pass.
### Day 33 — Purchase schema v2
- **Do:** `purchase_imports.source, status (draft|ordered|partial|received|cancelled), warehouse_id, expected_at, notes, discount, tax`; `purchase_receipts`+items; map `confirmed→received`; rename UI to **Purchases**.
### Day 34 — Manual purchase form
- **Do:** `Purchases/Create.vue`: supplier, date, ref; lines via `ProductSelect mode=purchase` (+ create-new-product-with-barcode inline); `CostField` (*last cost shown, choose existing/new*); extra costs; payment; save draft.
### Day 35 — Receive (full & partial)
- **Do:** receive action → `PurchaseReceivingService::receive($purchase, $lines)`; status transitions; cost history + `last_cost` updated; stock movements; double-receive guard test.
### Day 36 — Purchase payments & supplier ledger
- **Do:** payment form (cash account), allocations (existing services), supplier statement page + PDF; aging unchanged.
### Day 37 — Unlinked lines & landed charges cleanup
- **Do:** admin tool to convert the 3 delivery/shipping lines + carton into `purchase_costs`; link the 1 real product; before/after landed cost preview then apply.
### Day 38 — Purchase returns
- **Do:** `purchase_returns` + items → `purchase_return` movements (blocked if stock insufficient), supplier balance credit.
### Day 39 ⚙ — Purchase quotation: schema & CRUD
- **Do:** `purchase_quotations (supplier_id, status draft|sent|quoted|accepted|rejected|expired, valid_until, notes)`, items (variant_id nullable for new product draft, qty, quoted_price, moq, lead_time_days, demand_id nullable, is_free_stock); numbering via `IdGenerateService`.
### Day 40 — Quotation UI + share
- **Do:** list/create/edit pages; PDF + WhatsApp text share (existing WhatsApp service); status actions.
### Day 41 — Accept → purchase
- **Do:** `AcceptQuotation` action creates purchase `ordered` copying lines, preserving `demand_id` links; quotation locked.
### Day 42 — Phase 4 wrap
- **Do:** mobile purchase API parity (list/create/receive with scan), menu flag `purchasing`, `bn` strings; invariants; merge.

---

# PHASE 5 — Sales v2 (Days 43–56)

### Day 43 — Sales schema
- **Do:** `invoices` + `subtotal, discount_total, tax_total, delivery_charge, grand_total, paid_amount, due_amount, payment_status, sale_type, stock_state (none|reserved|deducted|legacy), fulfillment_status, price_list_id, warehouse_id, store_id`; `invoice_items`; `invoice_payments(type)`; `invoice_events`. Mark all 82 existing invoices `stock_state=legacy`.
### Day 44 ⚙ — `SaleTotalsCalculator`
- **Do (TDD):** lines → price (PriceResolver) → line discount → tax (inclusive/exclusive, per-line override) → order discount → delivery → rounding (2 dp, half-up). Property-style tests: preview == stored; inclusive vs exclusive equal totals when inverse.
### Day 45 — Sale create: backend
- **Do:** `InvoiceController@store` accepts `items[]`; validate stock via `InventoryService::reserve` (transaction); sets `stock_state=reserved`; writes `invoice_events`; payments + `CashLedgerService`; keep `instruction` generated from lines. Tests: out-of-stock blocked; concurrent last unit; walk-in vs delivery.
### Day 46 — Sale create: form UI
- **Do:** rewrite `InvoiceForm.vue`: customer, lines (`ProductSelect mode=sale`, continuous scan toggle), price/discount/tax editors, totals sidebar, payments. Out-of-stock rows disabled with explanation.
### Day 47 — Sale quotations (replaces Order Notes)
- **Do:** `sale_quotations`+items; migrate 22 `order_notes` (status map; converted ones link invoice); pages; **Convert to sale** action (reserve stock, copy lines). Flag `sales.quotations` replaces Order Notes menu entry; old route redirects.
### Day 48 — Couriers registry & shipments schema
- **Do:** `couriers (code, name, driver, active)`, `shipments (invoice_id, courier_id, consignment_id, tracking_code, status, cod_amount, cost, payload json, booked_at)`; backfill from `stead_fast_id`, `pathao_*`, `carrybee_*`, `delivery_status` (77/4/1); drivers wrap existing booking code (`bookSteadfast/Pathao/Carrybee`).
### Day 49 ⚙ — Fulfillment state machine
- **Do:** `InvoiceFulfillment` service: `confirm → fulfilling → shipped → delivered | returned | cancelled`; each transition validates state, writes event, calls `InventoryService` (reserve→deduct at ship; release on cancel; restock on return); tests for every legal/illegal transition.
### Day 50 — Action dropdown + courier chooser UI
- **Do:** `invoices/Show.vue` Action dropdown (Move to Fulfillment, Ship → dialog listing active couriers with rates/COD, Mark delivered, Return, Cancel w/ reason); shipments tab; refresh tracking.
### Day 51 — Returns & exchanges
- **Do:** `sale_returns`+items (restock vs damaged), refund via cash account or customer credit, credit note PDF.
### Day 52 — Documents & prints
- **Do:** invoice A4/80mm, packing slip (`prints/invoices/*`), show lines (fallback to parsed text for legacy), `bn` capable fonts in PDF; quotation PDF.
### Day 53 — Invoice list v2 + mobile API
- **Do:** list with status chips, filters, bulk actions; mobile API for sale quotations/sales with scan lookup.
### Day 54 — Customer ledger & receivables (basic)
- **Do:** `customer_ledger`, collect payment allocation oldest-first, due list; credit-limit warn/block setting.
### Day 55 — Enforce flag rehearsal
- **Do:** with verified stock (Day 16 count done) turn `inventory.enforce` on in staging: run scripted scenarios (sell, cancel, ship, return); invariants.
### Day 56 — Phase 5 wrap
- **Do:** flip flags in production after backup; deprecate Wholesale Products menu/routes (read-only redirect), remove `Order Notes` menu; merge.

---

# PHASE 6 — Pre-order (Days 57–64)

### Day 57 — Pre-order schema & settings
- **Do:** `preorder_demands`, `preorder_allocations`, `invoice_payments.type=deposit`, `products.status=preorder_only`, settings page *Pre-order & Refund Policy* (default refund rule, deposit minimum %). Flag `preorder.enabled`.
### Day 58 — Create pre-order (backend)
- **Do:** `sale_type=preorder` path: no stock check; creates demand rows; inline new-product creation (`preorder_only` + variants, zero stock); deposit payment recorded; statuses `pre_ordered…`. Tests: guard still blocks normal sale at zero stock.
### Day 59 — Pre-order UI (web + new invoice form)
- **Do:** *Pre-order* toggle in sale form; inline "new product" mini-form (name, options, expected cost, price); deposit field; expected margin badge; Pre-orders list tab.
### Day 60 — Demand pool
- **Do:** page grouping open demand by variant (demanded / quoted / ordered / to-buy); select rows → "Request quotation" (creates draft `purchase_quotation` with `demand_id` links).
### Day 61 ⚙ — `PreorderAllocator`
- **Do (TDD):** on receipt, allocate by `deposit_at` asc; reserve via `InventoryService`; statuses `partial/allocated`; staff overrides (reorder/force/skip) stored with user; over-receipt → free stock; shortfall remains. Tests: exact, short, over, override, cancel mid-way.
### Day 62 — Hook receiving → allocation → readiness
- **Do:** `PurchaseReceivingService` calls allocator; invoice becomes `ready` when all lines allocated; *Move to Fulfillment* enabled only when allocated and (paid or COD); notify staff.
### Day 63 — Cancellation & refunds
- **Do:** cancel dialog: refund (account) / customer credit / transfer deposit; settings defaults + reason override; *Supplier failed* bulk action; events logged; ledger entries correct.
### Day 64 — Mobile + dashboard widgets + wrap
- **Do:** mobile: create pre-order, add deposit, status list; dashboard `PreorderCard`; reports stub; revenue-at-delivery test; merge.

---

# PHASE 7 — Promotions & discounts (Days 65–68)

### Day 65 — Schema & `PromotionEngine` core (percent/fixed, product/category/brand scope, schedule, limits) — TDD.
### Day 66 — Buy-X-get-Y, order-level, free delivery, stacking & priority — TDD.
### Day 67 — Promotions UI (list, wizard, status chips) + coupon codes + redemptions log; `ProductSelect multi` for targeting.
### Day 68 — Integrate with sale form & totals (preview/store parity), manual discount limits by role setting.

---

# PHASE 8 — Customers v2 & Loyalty (Days 69–72)

### Day 69 — Customer schema & profile (code, type, group, credit, cached stats, segments basics); merge duplicate phone; backfill stats.
### Day 70 — Customer page v2: orders, ledger, returns, fraud-check result, RFM badge, statement PDF.
### Day 71 — **Loyalty Management** settings (earn rate, redeem value, tiers, history-earn toggle) + `LoyaltyService` (earn on delivery, redeem as payment) — TDD.
### Day 72 — Segments (smart lists) + WhatsApp reminders for dues; permissions.

---

# PHASE 9 — Reports, dashboard, POS (Days 73–82)

### Day 73 — `ReportQuery` base + `ReportTable` + export; Sales reports.
### Day 74 — Profit (using cost snapshot), Purchase, Supplier aging reports.
### Day 75 — Inventory reports (valuation, movement ledger, low/dead/ABC) + alerts → "create purchase".
### Day 76 — Customer, Finance (cash book, P&L-lite), Courier, Pre-order reports.
### Day 77 — `daily_summaries` table + nightly job + event updates (invoice delivered, purchase received).
### Day 78 — UI-9 dashboard redesign (step a: new layout on existing data).
### Day 79 — Dashboard step b: swap to `DashboardSummaryService`; role-aware widget registry.
### Day 80 — POS screen: scan-first, hold/resume, split payment, receipt print, register open/close.
### Day 81 — Roles & permissions UI (roles, departments, designations, user assignment); gate audit across controllers.
### Day 82 — Cleanup: drop deprecated columns/tables (`order_notes`, `wholesale_orders`, legacy courier columns), retire `product_variants.stock` mirror after one clean release, final regression, mobile parity checklist, docs.

---

## Self-review against the spec

| Spec section | Covered by |
|---|---|
| §2 decisions (shipping, reserve, no-stock, costing, warehouse, tax, loyalty, roles) | Days 7–8, 17, 24, 34–35, 45–50, 71, 81 |
| §3 principles / services | Days 8, 28, 32, 44, 61, 65 |
| §4 data model | Days 7, 17–18, 27, 33, 39, 43, 48, 57, 65, 69 |
| §5 pre-order | Days 57–64 |
| §6 sales flow | Days 43–56 |
| §7 inventory | Days 7–16, 75 |
| §8 reports/dashboard | Days 73–79 |
| §9 migration | Days 1–2, 9, 11–14, 19, 37, 43, 47–48, 56, 69, 82 |
| §10 navigation | Days 5, 16, 26, 42, 47, 56 + UI-4 |
| UI/dark/i18n/scanner requirement | UI plan Tasks 1–10; Days 3–6, 14–15, 20, 34, 46 |

Known soft spots to revisit at phase start: Excel library choice (Day 12), chart library (UI-9), PDF Bangla font embedding (Day 52), and whether to keep `product_variants.stock` mirror longer than Day 82 if mobile app releases lag.
