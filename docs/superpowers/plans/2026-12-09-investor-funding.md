# Investor Funding (product tag) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tag products with a funder, snapshot the funder on every sale line, and report sales, profit and amount owed per funder, with payouts through existing cash accounts.

**Architecture:** `funders` table; `funder_id` on products, purchases and invoice items. An `InvoiceItem::creating` hook snapshots the funder, so no sales code changes. A report service groups eligible invoice items by `funder_id`; a settlement service posts payouts through `CashLedgerService`.

**Tech Stack:** Laravel (PHPUnit via `php artisan test`, sqlite in-memory), Inertia + Vue pages in `resources/js/pages`.

**Spec:** `docs/superpowers/specs/2026-12-09-investor-funding-design.md`

## Global Constraints
- One cash pool; no per-investor cash accounts.
- Existing invoice, stock and profit numbers must not change; saving a sale must never fail because of tagging.
- Revenue = `invoice_items.line_total - tax_amount`; cost = `qty * cost_snapshot`; eligible invoices use the same rules as `app/Services/Reports/Profit/ProfitReport.php:34-36`.
- Permission for all new routes/screens: `finance.manage`.
- Terms: `return_capital` (bool), `profit_share_pct` (0–100) on the funder; one funder per purchase; tag on the product (not variant).
- Web only; migrations must run on sqlite and MySQL.

## Review Focus
- Invoice item created with no variant or a product without funder falls back to owner and never throws (Task 2 test).
- Re-tagging a product with "update past sales" changes only that product's past lines; without it, past lines keep their funder (Task 2 test).
- Receiving a purchase retags only the products on that purchase (Task 2 test).
- Investor with net loss: `profit_due` is 0, never negative (Task 4 test).
- Paying more than owed, or paying the owner, is rejected (Task 5 test).
- Sum of per-funder profit equals the existing Profit report total (Task 4 test).

---

### Task 1: Schema, models, backfill

**Files:**
- Create: migration `database/migrations/2026_12_10_100001_create_funding_tables.php`, models `app/Models/{Funder,FunderLedgerEntry}.php`, `database/factories/FunderFactory.php`, `app/Support/FundingBackfill.php`
- Modify: `app/Models/{Product,PurchaseImport,InvoiceItem,CapitalTransaction}.php` (fillable + `funder()` belongsTo)
- Test: `tests/Feature/Funding/FundingSchemaTest.php`

**Interfaces:**
- Produces: tables `funders(id,name,is_owner,return_capital,profit_share_pct decimal 5,2,is_active,notes)`, `funder_ledger_entries(id,funder_id,type 'capital_in'|'capital_returned'|'profit_paid'|'adjustment',amount decimal 14,2,date,cash_account_id null,notes)`; columns `products.funder_id`, `purchase_imports.funder_id`, `invoice_items.funder_id`, `capital_transactions.funder_id` (all nullable FKs).
- Produces: `Funder::owner(): Funder` (the `is_owner` row), `Funder::oldInvestor(): Funder` (name "Investor 1"), `FundingBackfill::run(): void` (idempotent).

- [ ] **Step 1: Write failing test** `test_backfill_creates_owner_investor_and_tags_existing_rows`: with a product, an invoice item for that product's variant, and an invoice item with no variant, call `FundingBackfill::run()`; assert owner row (`is_owner=true, profit_share_pct=100, return_capital=false`) and "Investor 1" exist, the product's `funder_id` = Investor 1, the first item's `funder_id` = Investor 1, the variantless item's = owner; purchases with null funder get owner; second `run()` creates no duplicates.
- [ ] **Step 2: Run** `php artisan test --filter=FundingSchemaTest` — Expected: FAIL.
- [ ] **Step 3: Implement** migration (calls `FundingBackfill::run()` at the end of `up()`), models, factory (`is_owner=false`), `FundingBackfill`.
- [ ] **Step 4: Run** the test, then `php artisan test` — Expected: all PASS.
- [ ] **Step 5: Commit** `feat(funding): funders table, tags on products/purchases/invoice items, backfill`.

### Task 2: Tagging behaviour

**Files:**
- Create: `app/Services/Funding/FunderTagging.php`
- Modify: `app/Models/InvoiceItem.php` (`booted()` creating hook), `app/Services/PurchaseReceivingService.php` (after receive/receiveLines, retag), `app/Models/Product.php` if needed
- Test: `tests/Feature/Funding/FunderTaggingTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: `FunderTagging::assignProducts(array $productIds, int $funderId, bool $updatePastSales): int` (returns products changed; when `$updatePastSales`, sets `invoice_items.funder_id` for lines whose variant belongs to those products); `FunderTagging::tagFromPurchase(PurchaseImport $purchase): void` (sets `products.funder_id = $purchase->funder_id ?? Funder::owner()->id` for products on the purchase's items); `InvoiceItem` creating hook sets `funder_id` when null from the variant's product, else `Funder::owner()`, never throwing.

- [ ] **Step 1: Write failing tests**: `test_invoice_item_snapshots_product_funder`; `test_invoice_item_without_variant_falls_back_to_owner`; `test_retag_without_update_keeps_past_lines`; `test_retag_with_update_changes_only_that_products_past_lines`; `test_receiving_purchase_retags_only_its_products` (use the existing receive path in `PurchaseReceivingService`, assert a product not on the purchase is unchanged).
- [ ] **Step 2: Run** `php artisan test --filter=FunderTaggingTest` — Expected: FAIL.
- [ ] **Step 3: Implement** the service and hooks; call `tagFromPurchase` from both `receive()` and `receiveLines()` inside their transactions.
- [ ] **Step 4: Run** the test, then `php artisan test tests/Feature/Sales tests/Feature/Purchasing tests/Feature/Preorder tests/Feature/Pos` — Expected: PASS.
- [ ] **Step 5: Commit** `feat(funding): snapshot funder on sale lines, retag products from purchases`.

### Task 3: Funder choice on purchase and product forms

**Files:**
- Modify: `app/Http/Controllers/PurchaseController.php` (store/update: validated `funder_id` nullable exists in funders, active), the product controller that handles product create/update (find via routes; validate `funder_id`), `resources/js/pages/Purchases/Form.vue`, `resources/js/pages/Purchases/Show.vue`, the product form component `resources/js/components/app/ProductForm.vue`
- Test: `tests/Feature/Funding/FunderFormsTest.php`

**Interfaces:**
- Consumes: Task 1–2. Produces: Inertia prop `funders` (active funders, `id,name,is_owner`) on the purchase and product form pages; request field `funder_id`.

- [ ] **Step 1: Write failing tests**: `test_purchase_saves_funder_and_defaults_to_owner`; `test_purchase_rejects_inactive_or_unknown_funder`; `test_product_update_saves_funder`.
- [ ] **Step 2: Run** `php artisan test --filter=FunderFormsTest` — Expected: FAIL.
- [ ] **Step 3: Implement** controller validation/persistence and the funder select in both Vue forms (default owner on purchase).
- [ ] **Step 4: Run** the test and `php artisan test tests/Feature/Purchasing tests/Feature/Catalog` — Expected: PASS.
- [ ] **Step 5: Commit** `feat(funding): funder select on purchase and product forms`.

### Task 4: Funder report service

**Files:**
- Create: `app/Services/Funding/FunderReport.php`
- Modify: `app/Services/Reports/Profit/ProfitReport.php` (extract the eligibility filter at lines 34-36 into `public static function eligible(Builder $q): Builder`, used by `lines()`; behavior unchanged)
- Test: `tests/Feature/Funding/FunderReportTest.php`

**Interfaces:**
- Produces: `FunderReport::summary(?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection` — one row per funder with keys `funder_id, name, is_owner, invested, in_stock_cost, sold_qty, revenue, cost, profit, capital_due, profit_due, contributed, paid, owed`; `FunderReport::products(Funder $f, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection` (per product: qty, revenue, cost, profit). Formulas exactly as in the spec: `capital_due = return_capital ? cost : 0`, `profit_due = max(0, profit) * profit_share_pct/100`, `paid = Σ(capital_returned + profit_paid)`, `owed = capital_due + profit_due − paid + Σadjustment` (owner row `owed = 0`), `contributed = Σcapital_in`, `invested = Σ received purchase cost of purchases tagged to the funder`, `in_stock_cost = Σ on_hand × (avg_cost ?? last_cost ?? cost_price)` over the funder's products' variants.

- [ ] **Step 1: Write failing tests**: `test_two_funders_profit_is_separate`; `test_cancelled_and_returned_invoices_excluded`; `test_capital_only_terms`; `test_profit_only_terms`; `test_both_terms`; `test_net_loss_clamps_profit_due_to_zero`; `test_total_profit_across_funders_equals_profit_report_total`; `test_retag_after_sale_does_not_move_past_profit`.
- [ ] **Step 2: Run** `php artisan test --filter=FunderReportTest` — Expected: FAIL.
- [ ] **Step 3: Implement** extraction and `FunderReport` with grouped queries (no per-funder loops).
- [ ] **Step 4: Run** the test and `php artisan test tests/Feature/Reports` — Expected: PASS.
- [ ] **Step 5: Commit** `feat(funding): per-funder sales, profit and amount-owed report`.

### Task 5: Settlements and capital in

**Files:**
- Create: `app/Services/Funding/FunderSettlementService.php`
- Test: `tests/Feature/Funding/FunderSettlementTest.php`

**Interfaces:**
- Consumes: `FunderReport::summary`, `CashLedgerService::post(CashAccount $account, string $sourceType, int $sourceId, float $amount)`.
- Produces: `FunderSettlementService::pay(Funder $f, string $type, float $amount, CashAccount $account, string $date, ?string $notes = null): FunderLedgerEntry` (`$type` in `capital_returned|profit_paid`; throws `\InvalidArgumentException` for the owner, amount ≤ 0, or amount above current `owed`; posts `-amount` via `post($account,'funder_payment',$entry->id,...)`); `recordCapitalIn(Funder $f, float $amount, CashAccount $account, string $date, ?string $notes = null): FunderLedgerEntry` (creates a `CapitalTransaction` deposit with `funder_id`, posts `+amount` the way `CashAccountController::storeCapitalTransaction` does, and a `capital_in` ledger entry). Each is one `DB::transaction`.

- [ ] **Step 1: Write failing tests**: `test_pay_reduces_owed_and_cash_balance`; `test_overpay_rejected`; `test_owner_cannot_be_paid`; `test_capital_in_increases_cash_and_contributed`; `test_failed_cash_post_leaves_no_ledger_entry`.
- [ ] **Step 2: Run** `php artisan test --filter=FunderSettlementTest` — Expected: FAIL.
- [ ] **Step 3: Implement** both methods.
- [ ] **Step 4: Run** the test — Expected: PASS.
- [ ] **Step 5: Commit** `feat(funding): investor payouts and capital-in recording`.

### Task 6: Screens, routes, dashboard free cash

**Files:**
- Create: `app/Http/Controllers/FunderController.php`, pages `resources/js/pages/funders/{Index,Form,Show,AssignProducts}.vue`
- Modify: `routes/web.php` (auth group near the cash-accounts routes, `can:finance.manage`), `app/Http/Controllers/DashboardController.php` (`buildMoneySummary`: `freeCash = Σ cash_accounts.current_balance − Σ owed`), `resources/js/pages/Dashboard.vue`, sidebar nav next to cash accounts
- Test: `tests/Feature/Funding/FunderPagesTest.php`

**Interfaces:**
- Produces routes: `funders.index` (summary table), `funders.create|store|edit|update` (owner row not deletable, terms locked), `funders.show` (report totals, `products()` breakdown, ledger, pay and capital-in forms), `funders.pay`, `funders.capital-in`, `funders.assign` (GET page) and `funders.assign.store` (POST `{product_ids:[], funder_id, update_past_sales:bool}` → `FunderTagging::assignProducts`).

- [ ] **Step 1: Write failing tests**: `test_requires_finance_manage`; `test_index_lists_funders_with_totals`; `test_create_and_update_terms`; `test_owner_terms_locked`; `test_pay_and_capital_in_endpoints`; `test_assign_products_with_and_without_past_sales`; `test_dashboard_shows_free_cash` (cash 1000, owed 300 → 700).
- [ ] **Step 2: Run** `php artisan test --filter=FunderPagesTest` — Expected: FAIL.
- [ ] **Step 3: Implement** following `CashAccountController` and `resources/js/pages/cash-accounts/Index.vue`.
- [ ] **Step 4: Run** the test, `php artisan test tests/Feature/DashboardTest.php`, and `npm run build` — Expected: PASS and build succeeds.
- [ ] **Step 5: Run** `php artisan test` (full suite) and `graphify update .`, then commit `feat(funding): funder pages, assign screen, free-cash card`.

## Self-review notes
- Spec coverage: tags and backfill (T1), snapshot and purchase retag and bulk assign (T2), forms (T3), report and terms (T4), payouts and capital-in (T5), screens, assign screen, free cash (T6).
- Past sales get the product's tag at migration (Investor 1 for all existing products); the assign screen with "update past sales" fixes history for products that belong to the new investor.
