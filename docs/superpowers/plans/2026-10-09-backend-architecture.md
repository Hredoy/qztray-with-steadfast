# ERP v3 — Backend Architecture Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. This document is the backend reference that the day-by-day plan (`2026-10-09-erp-v3-day-by-day.md`) builds against; each Day cites the section it implements.

**Goal:** Define how the Laravel backend is structured so stock, money, pricing and documents stay correct, auditable and easy to extend (multi-warehouse, roles, new couriers) without rewriting.

**Architecture:** Thin controllers → Form Requests → Action/Service classes (one writer per concern) → Eloquent models. Domain events for side effects (loyalty, summaries, notifications). Ledgers (stock, cash, customer, loyalty) are append-only. API for web (Inertia) and mobile share the same services; only transport differs.

**Tech Stack:** Laravel (current project version), MySQL 8, queue (database driver → Redis later), scheduler, PHPUnit, Spatie-free custom RBAC (small tables), `openspout`/`maatwebsite/excel` for Excel, DomPDF/existing PDF service for documents.

**Spec:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md`

## Global Constraints

- Money `decimal(14,2)`, quantities `unsigned/ signed integer`; all arithmetic in PHP via `bcmath`/integer-cents helper `Money` (no floats).
- Every write that touches stock or money runs inside `DB::transaction` and locks the rows it reads (`lockForUpdate`).
- **One writer per concern:** only `InventoryService` writes `stock_levels`/`stock_movements`; only `CashLedgerService` writes `cash_ledger_entries`; only `CustomerLedgerService` writes `customer_ledger`; only `LoyaltyService` writes `loyalty_transactions`.
- Controllers never compute totals/tax/discount/price; they call `SaleTotalsCalculator`, `PriceResolver`, `PromotionEngine`.
- Existing IDs, routes used by the mobile app and courier webhooks stay stable until the deprecation day in the day plan.
- Every state change on invoices/purchases/pre-orders/quotations writes an `*_events` audit row (who, from, to, reason, payload).
- All user-visible server messages via `__()`; `lang/en` + `lang/bn`.
- Super admin passes all gates; every controller action is still declared with a permission string for future roles.

## Review Focus

- Double-submit / retry safety on: receive purchase, confirm sale, record payment, apply stock count, accept quotation (idempotency keys or state guards).
- Mobile app sending old payload shapes (no `items[]`, old `variant_name`) to updated endpoints → must keep working or return a clear versioned error.
- Courier webhook arriving for an invoice already marked delivered/cancelled (out-of-order events) must not corrupt stock or status.
- Queue job failure mid-way (e.g. summaries rebuild, WhatsApp send) must be retry-safe and never double-post ledger entries.
- Time zones: all timestamps UTC in DB, rendered `Asia/Dhaka`; "today" boundaries in reports use Dhaka midnight.
- Large lists (5k+ invoices, 50k movements) must paginate server-side with indexed filters.

---

## 1. Layering & conventions

```
app/
  Actions/            single-purpose, invokable: AcceptPurchaseQuotation, ConvertQuotationToSale, ShipInvoice …
  Services/           stateful domain engines (below)
  Domain/             value objects & enums: Money, Qty, enums (InvoiceStatus, StockMovementType, …)
  Http/Controllers/   thin; Inertia + JSON
  Http/Requests/      validation + authorize()
  Http/Resources/     API shapes (mobile + lookup)
  Models/             relations, scopes, casts only (no business rules)
  Events/ Listeners/  side effects
  Jobs/               queued work
  Policies/           permission checks
  Support/Erp/        parsers, number formatters, importers
```
- **Enums** (PHP 8.1 backed) for every status/type; cast on models; never raw strings in logic.
- **Form Requests** own validation and `authorize()` (permission string). **Actions** return DTO/array and throw domain exceptions (`InsufficientStock`, `InvalidTransition`, `NoPriceDefined`, `CreditLimitExceeded`) mapped to 422 with translated messages in one exception handler.
- **Numbering:** extend `IdGenerateService` with `nextFor('sale'|'quotation'|'purchase'|'purchase_quotation'|'preorder'|'return'|'receipt')`, prefix/format from settings, gap-tolerant, generated inside the creating transaction with a lock on a `sequences` row.

## 2. Domain services (contracts)

| Service | Responsibility | Key methods |
|---|---|---|
| `InventoryService` | The only stock writer | `move`, `reserve`, `release`, `deduct`, `transfer`, `available(variant, wh)` |
| `PriceResolver` | Unit price for variant/qty/customer | `resolve(variant, qty, ?customer): ResolvedPrice` |
| `PromotionEngine` | Applicable promotions → discounts | `evaluate(Cart, ?Customer, channel): PromotionResult` |
| `TaxService` | Rate lookup & compute | `rateFor(variant, ?override)`, `compute(amount, rate, inclusive)` |
| `SaleTotalsCalculator` | Single source of totals | `calculate(Cart): Totals` (same code for preview & store) |
| `PurchaseReceivingService` | Receive purchases | `receive(purchase, lines)` (idempotent) |
| `CostService` | last/avg cost + history | `setLastCost(variant, cost, source)` |
| `PreorderAllocator` | First-paid-first-served allocation | `allocate(receiptItems)`, `override(...)`, `releaseFor(invoice)` |
| `InvoiceFulfillment` | State machine | `confirm`, `startFulfillment`, `ship(courier)`, `deliver`, `return`, `cancel` |
| `CashLedgerService` (exists) | Money in/out per account | `post(account, source, ref, amount)` |
| `CustomerLedgerService` | Customer balance & allocation | `charge`, `receive`, `allocateOldestFirst` |
| `LoyaltyService` | Earn/redeem | `earnForInvoice`, `redeem`, `balance` |
| `StockTakeService` | Counts → adjustments | `apply(stockTake)` |
| `OpeningBalanceService` | Initial accounts/capital/payments | `apply(batch)` |
| `CourierManager` | Resolve driver by code | `driver('steadfast'|'pathao'|'carrybee')->book/track/cancel` |
| `ReportQuery` (base) | Filtered, exportable queries | per-report subclasses |
| `DashboardSummaryService` | KPIs from `daily_summaries` | `kpis(range, compare)` |

**Transition table (InvoiceFulfillment):**
`draft→confirmed (reserve)` · `confirmed→fulfilling` · `fulfilling→shipped (deduct)` · `shipped→delivered (revenue recognised, loyalty earned)` · `shipped→returned (restock)` · `any pre-ship→cancelled (release)`. Pre-order: `pre_ordered→in_procurement→partially_arrived→ready→fulfilling…`. Illegal transitions throw `InvalidTransition`.

## 3. Database plan (additive, by migration group)

Migration naming: `YYYY_MM_DD_NNNNNN_<verb>_<table>`; each group is reversible; never edit shipped migrations.

| Group (Day) | Tables / changes |
|---|---|
| A Foundations (7,10) | `warehouses, stores, stock_levels, stock_movements, roles, permissions, role_user, permission_role, departments, designations`, `users.department_id/designation_id/locale`, `sequences` |
| B Catalog (17,18,27) | `brands, units, taxes, product_options, product_option_values, price_lists, variant_prices, customer_groups, collections, variant_cost_history, price_changes`; columns on `products` and `product_variants` (type, status, barcode unique, option_values json, legacy_variant_name, last_cost, avg_cost, reorder_level, tax_id, brand_id, unit_id) |
| C Purchase (33,39) | `purchase_imports` + `source,status,warehouse_id,expected_at,discount,tax,notes`; `purchase_receipts(+items)`, `purchase_returns(+items)`, `purchase_quotations(+items)` |
| D Sales (43,47,48) | `invoices` extra columns, `invoice_items`, `invoice_payments`, `invoice_events`, `sale_quotations(+items)`, `sale_returns(+items)`, `couriers`, `shipments`, `customer_ledger` |
| E Pre-order (57) | `preorder_demands`, `preorder_allocations`, settings keys |
| F Customers/Loyalty (69,71) | `customers` extra columns, `customer_segments`, `loyalty_rules`, `loyalty_transactions` |
| G Promotions (65) | `promotions, promotion_redemptions, coupons` |
| H Reporting (77) | `daily_summaries` (date, warehouse, revenue, orders, cogs, profit, purchases, expenses, deposits, …) |

**Indexes (must have):** `stock_movements(product_variant_id, created_at)`, `(ref_type, ref_id)`; `invoice_items(product_variant_id)`; `invoices(customer_id, created_at)`, `(fulfillment_status, created_at)`; `product_variants(barcode)` unique, `(sku)`; `preorder_demands(product_variant_id, status, deposit_at)`; `customer_ledger(customer_id, created_at)`; `variant_prices(variant_id, price_list_id, min_qty)` unique.
**Constraints:** FK with `restrictOnDelete` for ledgers/documents; soft deletes only on catalog/customers; documents are cancelled, never deleted.

## 4. HTTP & API surface

Web (Inertia) keeps resource-style routes grouped by module with permission middleware `can:`. New/changed endpoint groups:

| Group | Endpoints (summary) |
|---|---|
| Lookup | `GET /products/lookup?q=|code=` (also `GET /api/mobile/products/lookup`) |
| Products | resource + `POST products/{p}/variants/generate`, `POST products/import`, `GET products/export`, `POST barcodes/generate` |
| Pricing | `GET/PUT price-lists/{id}/prices`, `POST prices/import`, `POST prices/copy` |
| Purchases | resource + `POST purchases/{id}/receive`, `/returns`, `/payments`; quotations: resource + `POST /accept`, `/send` |
| Sales | `sales` (invoices) resource; `sale-quotations` resource + `POST /convert`; `POST invoices/{id}/transition` (`action`, `courier_id?`, `reason?`); shipments `POST invoices/{id}/shipments`, `POST shipments/{id}/refresh` |
| Pre-order | `GET demands`, `POST demands/quotation`, `POST invoices/{id}/allocation/override`, `POST invoices/{id}/cancel-preorder` |
| Inventory | `GET stock`, `GET movements`, stock-take resource + `POST /apply`, `GET stock-take/template`, `POST stock-take/import` |
| Finance | cash-accounts (exists), `opening-balances` + import, expenses/assets (exist) |
| Customers | resource + `POST customers/{id}/payments`, `GET customers/{id}/statement`, loyalty adjust |
| Reports | `GET reports/{name}` (JSON for table) + `GET reports/{name}/export?format=csv|pdf` |
| Settings | tax, loyalty, preorder-policy, numbering, couriers |
| Locale | `POST /locale` |
| Webhooks | courier status webhooks keep their URLs → `CourierManager` → `InvoiceFulfillment` (idempotent by consignment+status+timestamp) |

**Mobile API:** version header `X-Api-Version`; v1 shapes frozen (old payloads still accepted: sale without `items[]` creates a legacy-style invoice flagged `legacy_payload`); v2 adds items/scan lookup/pre-order. Token auth stays (`api_tokens`). Pagination `?page&per_page`, errors `{message, code, errors}`.

## 5. Authorization (RBAC now, roles later)

- Permission strings `module.action` (e.g. `sales.create`, `prices.edit`, `cost.view`, `inventory.adjust`, `preorder.refund`, `settings.tax`). Seeded list in `database/seeders/PermissionSeeder.php` (single source; UI later reads it).
- `Gate::before`: super admin → true. Policies per model call `$user->can('module.action')`.
- Inertia shares `auth.permissions` (array) for UI hiding; **server always re-checks**.
- Field-level: `cost_price/last_cost` hidden unless `cost.view`.

## 6. Events, jobs, scheduler

| Event | Listeners |
|---|---|
| `InvoiceConfirmed` | reserve (in service, not listener), customer ledger charge |
| `InvoiceDelivered` | revenue summary, `LoyaltyService::earn`, customer stats update, shipment close |
| `InvoiceCancelled/Returned` | release/restock (service), reverse loyalty, ledger reversal |
| `PurchaseReceived` | `PreorderAllocator`, cost history, summary update, low-stock recheck |
| `StockLow` | notification record (dashboard action list) |
| `PromotionRedeemed` | redemption row, usage counters |

Jobs (queue `default`, retries 3, backoff): `SendWhatsAppMessage`, `RefreshCourierTracking` (replaces `SyncInvoiceDeliveryStatuses` command body), `RebuildDailySummary(date)`, `ExpireQuotations`, `SendDueReminders`, `ImportExcel`. Scheduler: nightly `erp:check-invariants` (alert on drift), `RebuildDailySummary(yesterday)`, hourly courier sync, quotation expiry, daily DB backup. All jobs idempotent (keyed by date/ref).

## 7. Imports/exports

Shared `ExcelImport` base: parse → validate every row → **preview payload** (valid rows, errors per row) → apply only on confirm in one transaction. Templates for: opening balances, stock count, products/variants, prices, customers. Exports stream (chunked) with Bangla-safe UTF-8 BOM for CSV. Max rows guard (10k), max size (5MB).

## 8. Documents (PDF / print)

Blade templates for invoice A4, 80mm receipt, packing slip, quotation, purchase order/quotation, credit note, supplier & customer statements. Fonts: embed Noto Sans Bengali + Inter for DomPDF (test Bangla shaping early — Day 52). Locale chosen per document (customer language) with fallback to app locale.

## 9. Audit, logging, observability

- `invoice_events`, `purchase_events`, `stock_movements`, `price_changes`, `variant_cost_history` are the audit trail; generic `audit_logs` (model, id, user, action, old/new json) for settings, roles, customers, products.
- Structured logs with request id; Courier API calls logged (`*_logs` tables exist for Pathao/Carrybee; add Steadfast parity).
- `erp:check-invariants` output stored in `health_checks` and shown on dashboard (admin).

## 10. Error handling & concurrency

- Domain exceptions → JSON/Inertia validation errors with translated messages.
- Optimistic UI protection: documents carry `version`/`updated_at` check on update (409 if stale).
- Locks: `StockLevel::lockFor` (row), `sequences` row lock, per-invoice lock when transitioning.
- Idempotency: `Idempotency-Key` header for mobile POSTs that create documents; stored 24h.

## 11. Performance

Server-side pagination everywhere; eager loading rules enforced by `Model::preventLazyLoading()` in non-production; summary table for dashboard; `stock_levels` for reads (not movement sums); cache (`Cache::remember`) for settings, tax, price lists (invalidate on update); queue heavy exports.

## 12. Security

Validate all IDs belong to allowed warehouse/store (future); mass-assignment guarded via explicit `$fillable`; file uploads (images, Excel) type/size checked and stored outside public for Excel; rate limit lookup (60/min) and login; CSRF for web, token abilities for mobile; secrets only in `.env`; webhook signatures verified; PII (phones) never logged.

## 13. Testing strategy

| Layer | What | Where |
|---|---|---|
| Unit | Money, parsers, tax/total math, enums, barcode check digit | `tests/Unit` |
| Service | `InventoryService`, `PriceResolver`, `PromotionEngine`, `PreorderAllocator`, `InvoiceFulfillment`, `PurchaseReceivingService`, `LoyaltyService` | `tests/Feature/<Area>` (RefreshDatabase) |
| Feature | controllers + permissions + Inertia props + mobile API contracts | `tests/Feature` |
| Migration | run data migrations on a dump copy; assert counts/Σ invariants | `tests/Feature/Erp/MigrationTest.php` (uses fixture seeder mirroring real shapes) |
| Concurrency | last-unit double reserve | service test with two connections |
| Contract | mobile v1 payloads still accepted | `tests/Feature/Mobile` |

Factories for every new model; a `ScenarioSeeder` building: product with 3 variants, supplier, purchase received, customer groups, price lists, a pre-order with partial allocation.
CI: `php artisan test`, `vendor/bin/pint --test`, `npm run build`, `vue-tsc`, `npm run i18n:check`.

## 14. Deployment & rollout

Docker setup exists (`Dockerfile`, `docker-compose.yml`). Per phase: backup → `php artisan migrate --force` → run data command (`erp:*`) → `erp:check-invariants` → flip feature flag. Queue worker + scheduler containers required (`php artisan queue:work`, `schedule:work`). Rollback = flag off + restore point; destructive cleanup only Day 82.

## 15. Mapping to the day plan

| Backend section | Days |
|---|---|
| §1 layering, numbering | 7–8, 33, 43 |
| §2 InventoryService/Receiving/Price/Totals/Allocator/Fulfillment | 8, 32, 28, 44, 61, 49 |
| §3 migrations A–H | 7–10, 17–18, 27, 33, 39, 43–48, 57, 65, 69–71, 77 |
| §4 API/webhooks/mobile | 15, 53, 64, 81 |
| §5 RBAC | 10, 81 |
| §6 events/jobs | 49, 62, 71, 77 |
| §7 Excel | 12, 14, 25, 29 |
| §8 PDFs | 52 |
| §9–12 audit/perf/security | continuous; checklist at each phase wrap |
