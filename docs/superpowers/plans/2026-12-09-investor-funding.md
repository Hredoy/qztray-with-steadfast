# Investor Funding and Separate Profit Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Track which funder (owner or any investor) paid for each unit of stock, report sales/profit per funder, and record what each investor is owed and paid.

**Architecture:** Stock lots (one per purchase receipt per funder) are created and consumed FIFO inside `InventoryService::apply`, the single writer of stock, so no caller (sales, returns, stock-take, preorder) changes. Per-funder numbers come from signed lot allocations. A settlement service posts investor payouts through the existing `CashLedgerService`.

**Tech Stack:** Laravel (PHP, PHPUnit via `php artisan test`), Inertia + Vue pages under `resources/js/pages`, MySQL.

**Spec:** `docs/superpowers/specs/2026-12-09-investor-funding-design.md`

## Global Constraints
- The cash pool stays one pool; no per-investor cash accounts.
- Existing invoice, stock and profit numbers must not change; a sale must never fail because of lot tracking (shortfall goes to an owner lot with negative `qty_remaining`).
- `InventoryService` stays the only writer of stock; lot code is called from it, not from callers.
- Profit revenue = `invoice_items.line_total - tax_amount` (after discount, no tax or shipping); eligible invoices use the same rules as `app/Services/Reports/Profit/ProfitReport.php:34-36`.
- Permission for all new screens/routes: `finance.manage`.
- Deal terms: `return_capital` (bool) and `profit_share_pct` (0–100) on the funder, edited on the funder, applied to everything not yet paid out. Funding is set per purchase, not per line.
- Web only; mobile is out of scope.

## Review Focus
- Same variant restocked by two funders, then sold across both lots: profit splits per lot cost (Task 2 test).
- Invoice line edit / cancel / return after shipping restores units to the lots they came from, not to FIFO-first (Task 2 test).
- Selling more than the lots hold (legacy negative stock) does not throw and keeps `SUM(qty_remaining) = on_hand` (Task 2 test).
- Investor with a net loss: `profit_due` clamps at 0, never negative (Task 4 test).
- A 3-way split of 10 units (e.g. 33.33/33.33/33.34) allocates exactly 10 units (Task 2 test).
- Paying more than owed is rejected (Task 5 test).

---

### Task 1: Schema, models, owner + opening lots

**Files:**
- Create: migration `database/migrations/2026_12_10_100001_create_funding_tables.php`
- Create: models `app/Models/{Funder,PurchaseImportFunder,StockLot,StockLotAllocation,FunderLedgerEntry}.php`, `database/factories/FunderFactory.php`
- Modify: `app/Models/CapitalTransaction.php` (fillable/relation `funder`)
- Test: `tests/Feature/Funding/FundingSchemaTest.php`

**Interfaces:**
- Produces: tables `funders(id,name,is_owner,return_capital,profit_share_pct decimal 5,2,is_active,notes)`, `purchase_import_funders(purchase_import_id,funder_id,share_pct decimal 5,2)`, `stock_lots(id,product_variant_id,warehouse_id,funder_id,purchase_import_id null,source string 'purchase'|'opening'|'shortfall',qty_received int,qty_remaining int,unit_cost decimal 14,2,received_at)`, `stock_lot_allocations(id,stock_lot_id,stock_movement_id,qty int signed (+consumed, −restored))`, `funder_ledger_entries(id,funder_id,type 'capital_in'|'capital_returned'|'profit_paid'|'adjustment',amount,date,cash_account_id null,notes)`, nullable `capital_transactions.funder_id`.
- Produces: `Funder::owner(): Funder`, `Funder::oldInvestor(): Funder` (name "Investor 1", seeded by the migration), relations `lots()`, `ledger()`.

- [ ] **Step 1: Write the failing test** `test_migration_seeds_owner_and_opening_lots`: create a variant with `StockLevel` on_hand 7 and cost 5 *before* running the data step is awkward, so test the seeding method directly: extract the data step to `App\Support\FundingBackfill::run(): void` and assert after `run()` that `Funder::owner()` exists with `is_owner=true, profit_share_pct=100, return_capital=false`; `Funder::oldInvestor()` exists; one lot `source='opening'`, funder = old investor, `qty_received=7, qty_remaining=7, unit_cost=5` exists for that variant (cost = `avg_cost ?? last_cost ?? cost_price ?? 0`); running `run()` twice creates no duplicates.
- [ ] **Step 2: Run** `php artisan test --filter=FundingSchemaTest` — Expected: FAIL (class not found).
- [ ] **Step 3: Implement** the migration (it calls `FundingBackfill::run()` in `up()`), models (guarded = [], casts for bools/decimals), factory, and `FundingBackfill` (idempotent: skip variants/warehouses that already have an opening lot; only `on_hand > 0` rows).
- [ ] **Step 4: Run** the test — Expected: PASS. Also run `php artisan test` to confirm nothing else broke.
- [ ] **Step 5: Commit** `feat(funding): funder, lot and ledger tables with opening-lot backfill`.

### Task 2: Lot engine hooked into InventoryService

**Files:**
- Create: `app/Services/Funding/LotService.php`
- Modify: `app/Services/InventoryService.php` (`apply()`, after the movement is created)
- Test: `tests/Feature/Funding/LotServiceTest.php`

**Interfaces:**
- Consumes: Task 1 tables/models.
- Produces: `LotService::onMovement(StockMovement $m, ProductVariant $v, ?float $unitCost): void` (no-op when `$m->qty === 0`). Rules by `$m->qty` sign and `ref_type`:
  - `qty > 0`, `ref_type='purchase'`: create one lot per `purchase_import_funders` row of that purchase (owner 100% when none), quantities split by `share_pct` with the last share taking the remainder so the sum equals `qty`; `unit_cost = $unitCost`.
  - `qty > 0`, any other type (`sale_return`, `adjust`, stock-take gain): `restore()` — put units back onto lots allocated to the originating invoice (resolved by `invoiceIdForRef`, via allocations of that invoice's sale movements for this variant, newest allocation first, never exceeding what was consumed); any remainder goes to a new lot of the owner funder at `$unitCost ?? variant last_cost ?? 0`.
  - `qty < 0`: `consume()` FIFO (`received_at`, `id` ascending, `qty_remaining > 0`); for `ref_type='purchase_return'` prefer lots of that purchase (`PurchaseReturn::purchase_import_id`) first. Shortfall: create/extend an owner `source='shortfall'` lot with negative `qty_remaining` so `SUM(qty_remaining) = on_hand` still holds.
  - Every consume/restore writes `stock_lot_allocations` (signed qty) and updates `qty_remaining`.
- Produces: `LotService::invoiceIdForRef(?string $type, ?int $id): ?int` (`'invoice'` → id; `'sale_return'` → `SaleReturn::invoice_id`; else null).

- [ ] **Step 1: Write failing tests** in `LotServiceTest` (use `InventoryService::move/deduct`, `Funder::factory()`): `test_purchase_creates_lot_per_funder_split` (60/40 of 10 → 6 and 4); `test_three_way_split_allocates_exactly_all_units` (33.33/33.33/33.34 of 10 sums to 10); `test_sale_consumes_oldest_lot_first_and_records_allocations`; `test_sale_spanning_two_funders_allocates_each_at_its_lot_cost`; `test_return_restores_to_original_lot_not_fifo_first`; `test_invoice_edit_restock_then_rededuct_keeps_invariant`; `test_oversell_does_not_throw_and_keeps_sum_equal_on_hand` (stock 2, deduct 5 via `move('adjust', -5)` path used by legacy data; assert no exception and `SUM(qty_remaining)==StockLevel on_hand`); `test_purchase_return_prefers_that_purchases_lots`.
- [ ] **Step 2: Run** `php artisan test --filter=LotServiceTest` — Expected: FAIL.
- [ ] **Step 3: Implement** `LotService`; in `InventoryService::apply` call `app(LotService::class)->onMovement($movement, $v, $unitCost)` inside the existing transaction after `StockMovement::create` (capture it in a variable first). Wrap nothing in try/catch: failures should roll back loudly in tests.
- [ ] **Step 4: Run** `php artisan test --filter=LotServiceTest` then `php artisan test tests/Feature/Inventory tests/Feature/Sales tests/Feature/Preorder tests/Feature/Purchasing` — Expected: all PASS (existing behavior unchanged).
- [ ] **Step 5: Commit** `feat(funding): FIFO stock lots hooked into InventoryService`.

### Task 3: Funder choice on purchases

**Files:**
- Modify: `app/Http/Controllers/PurchaseController.php` (store/update validation + persistence), `app/Models/PurchaseImport.php` (`funders()` hasMany `PurchaseImportFunder`), `resources/js/pages/Purchases/Form.vue`, `resources/js/pages/Purchases/Show.vue` (display split)
- Test: `tests/Feature/Funding/PurchaseFundingTest.php`

**Interfaces:**
- Consumes: `PurchaseImportFunder`, `Funder::owner()`.
- Produces: request field `funders: [{funder_id:int, share_pct:numeric}]`; validation: shares sum to exactly 100 (2 dp), funders active; empty/omitted → one row owner 100. Splits are editable only before the purchase has any received quantity.

- [ ] **Step 1: Write failing tests**: `test_purchase_defaults_to_owner_100`; `test_split_must_sum_to_100` (422/session error for 60+30); `test_saved_split_flows_into_lots_on_receive` (create purchase with 60/40, receive via the existing receive route, assert two lots 6/4); `test_split_locked_after_receiving`.
- [ ] **Step 2: Run** `php artisan test --filter=PurchaseFundingTest` — Expected: FAIL.
- [ ] **Step 3: Implement** controller changes and the Vue funder split rows (select funder + % input, "add funder" button, shows running total, defaults to owner 100%). Pass active funders to the form as an Inertia prop `funders`.
- [ ] **Step 4: Run** the test and `php artisan test tests/Feature/Purchasing` — Expected: PASS.
- [ ] **Step 5: Commit** `feat(funding): choose funder split on purchases`.

### Task 4: Funder report service

**Files:**
- Create: `app/Services/Funding/FunderReport.php`
- Modify: `app/Services/Reports/Profit/ProfitReport.php` (extract the eligibility filter at lines 34-36 into a public static `ProfitReport::eligible(Builder $q): Builder`, and call it from `lines()`; behavior unchanged)
- Test: `tests/Feature/Funding/FunderReportTest.php`

**Interfaces:**
- Consumes: allocations, lots, `ProfitReport::eligible`.
- Produces: `FunderReport::summary(?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection` — one row per funder (array keys: `funder_id, name, is_owner, contributed, in_stock_cost, sold_qty, revenue, cost, profit, capital_due, profit_due, paid, owed`); `FunderReport::products(Funder $f, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection` (per product: qty, revenue, cost, profit).
- Rules: per allocation, `cost = qty × lot.unit_cost`; `revenue = qty × unit revenue`, where unit revenue = `SUM(line_total - tax_amount) / SUM(qty)` over that invoice's items of that variant; sign of qty carries through so returns net out; only invoices passing `ProfitReport::eligible`. `in_stock_cost = SUM(qty_remaining × unit_cost)` for lots with `qty_remaining > 0`. `capital_due = return_capital ? cost : 0`; `profit_due = max(0, profit) × profit_share_pct/100`; `paid = SUM(capital_returned + profit_paid)` ledger; `owed = capital_due + profit_due − paid + SUM(adjustment)`; owner row has `owed = 0`. `contributed = SUM(capital_in)`.

- [ ] **Step 1: Write failing tests**: `test_two_funders_profit_is_separate` (funder A lot cost 10, funder B lot cost 6, sell 1 of each at 20 → A profit 10, B profit 14); `test_cancelled_and_returned_invoices_excluded` (matches `ProfitReport`); `test_partial_return_nets_out`; `test_capital_only_terms_owed_equals_cost_recovered`; `test_profit_only_terms_owed_equals_share_of_profit`; `test_both_terms_sum`; `test_net_loss_clamps_profit_due_to_zero`; `test_total_profit_across_funders_equals_profit_report_total` (guards the "existing numbers unchanged" constraint).
- [ ] **Step 2: Run** `php artisan test --filter=FunderReportTest` — Expected: FAIL.
- [ ] **Step 3: Implement** the extraction in `ProfitReport` and `FunderReport` (single grouped queries, not per-funder loops).
- [ ] **Step 4: Run** `php artisan test --filter=FunderReportTest` and `php artisan test tests/Feature/Reports` — Expected: PASS.
- [ ] **Step 5: Commit** `feat(funding): per-funder sales, profit and amount-owed report`.

### Task 5: Settlements and capital in

**Files:**
- Create: `app/Services/Funding/FunderSettlementService.php`
- Modify: `app/Models/CapitalTransaction.php` (already in Task 1)
- Test: `tests/Feature/Funding/FunderSettlementTest.php`

**Interfaces:**
- Consumes: `FunderReport::summary`, `CashLedgerService::post(CashAccount $account, string $sourceType, int $sourceId, float $amount)`.
- Produces: `FunderSettlementService::pay(Funder $f, string $type, float $amount, CashAccount $account, string $date, ?string $notes = null): FunderLedgerEntry` — `$type` in `capital_returned|profit_paid`; throws `\InvalidArgumentException` for the owner funder, for `$amount <= 0`, or when `$amount` exceeds the current `owed`; writes the ledger entry then `post($account, 'funder_payment', $entry->id, -$amount)`. `FunderSettlementService::recordCapitalIn(Funder $f, float $amount, CashAccount $account, string $date, ?string $notes = null): FunderLedgerEntry` — creates a `CapitalTransaction` deposit with `funder_id`, posts `+amount` via `CashLedgerService` the same way `CashAccountController::storeCapitalTransaction` does, and a `capital_in` ledger entry.

- [ ] **Step 1: Write failing tests**: `test_pay_reduces_owed_and_cash_balance`; `test_overpay_rejected`; `test_owner_cannot_be_paid`; `test_capital_in_increases_cash_and_contributed`; `test_pay_is_atomic_when_cash_post_fails` (ledger entry not left behind).
- [ ] **Step 2: Run** `php artisan test --filter=FunderSettlementTest` — Expected: FAIL.
- [ ] **Step 3: Implement** both methods inside one `DB::transaction` each.
- [ ] **Step 4: Run** the test — Expected: PASS.
- [ ] **Step 5: Commit** `feat(funding): investor payouts and capital-in recording`.

### Task 6: Screens, routes, dashboard free cash

**Files:**
- Create: `app/Http/Controllers/FunderController.php`, pages `resources/js/pages/funders/{Index,Form,Show,OpeningAssignment}.vue`
- Modify: `routes/web.php` (inside the auth group near line 194, middleware `can:finance.manage`), `app/Http/Controllers/DashboardController.php` (`buildMoneySummary`, add `freeCash = SUM(cash_accounts.current_balance) − SUM(owed)`), `resources/js/pages/Dashboard.vue` (card), sidebar nav entry next to cash accounts
- Test: `tests/Feature/Funding/FunderPagesTest.php`

**Interfaces:**
- Consumes: Tasks 1–5.
- Produces routes: `funders.index` (GET `funders`, summary table from `FunderReport::summary`), `funders.create|store|edit|update` (name, `return_capital`, `profit_share_pct`, active, notes; owner row not deletable and terms locked), `funders.show` (GET `funders/{funder}`: totals, `products()` breakdown, ledger, forms for pay / capital-in), `funders.pay` (POST), `funders.capital-in` (POST), `funders.opening` (GET) and `funders.opening.assign` (POST `{product_ids:[], funder_id}`) which reassigns `source='opening'` lots of those products' variants.

- [ ] **Step 1: Write failing tests**: `test_requires_finance_manage` (403 without); `test_index_lists_funders_with_totals`; `test_create_update_funder_terms`; `test_owner_not_deletable_terms_locked`; `test_pay_and_capital_in_endpoints`; `test_opening_assign_moves_only_opening_lots_of_selected_products`; `test_dashboard_shows_free_cash` (cash 1000, owed 300 → 700).
- [ ] **Step 2: Run** `php artisan test --filter=FunderPagesTest` — Expected: FAIL.
- [ ] **Step 3: Implement** controller, routes and Vue pages following `CashAccountController` + `resources/js/pages/cash-accounts/Index.vue` patterns. The opening-assignment page is a product list with checkboxes and a funder select, with a note that sales made before this feature went live are not attributed.
- [ ] **Step 4: Run** `php artisan test --filter=FunderPagesTest`, `php artisan test tests/Feature/DashboardTest.php`, `npm run build` — Expected: PASS, build succeeds.
- [ ] **Step 5: Commit** `feat(funding): funder pages, settlement forms and free-cash dashboard card`.

### Task 7: Invariant check and graph update

**Files:**
- Create: `app/Console/Commands/FundingCheck.php` (`funding:check`), test `tests/Feature/Funding/FundingCheckTest.php`

**Interfaces:**
- Produces: `php artisan funding:check` — for each variant+warehouse compares `SUM(stock_lots.qty_remaining)` with `stock_levels.on_hand`, prints mismatches, exits non-zero when any exist.

- [ ] **Step 1: Write failing tests**: `test_check_passes_after_normal_flow`; `test_check_fails_when_lot_and_stock_diverge`.
- [ ] **Step 2: Run** `php artisan test --filter=FundingCheckTest` — Expected: FAIL.
- [ ] **Step 3: Implement** the command.
- [ ] **Step 4: Run** `php artisan test` (full suite) — Expected: PASS; then run `graphify update .` per `CLAUDE.md`.
- [ ] **Step 5: Commit** `feat(funding): funding:check invariant command`.

---

## Self-review notes
- Spec coverage: funders and terms (T1, T6), purchase splits (T3), lots/FIFO/returns/losses/purchase returns (T2), per-funder report and owed (T4), payouts and capital-in (T5), free cash and screens and opening assignment (T6), invariant (T7).
- Known limit, stated in the UI: sales before go-live have no allocations, so per-funder reports start at cutover.
- Open call to confirm during Task 4: unit revenue is averaged per invoice+variant because `InventoryService::deduct` does not receive the invoice item id.
