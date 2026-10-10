# ERP v3 — ব্যাকএন্ড আর্কিটেকচার পরিকল্পনা

> **এজেন্টিক ওয়ার্কারদের জন্য:** আবশ্যক সাব-স্কিল: superpowers:subagent-driven-development (প্রস্তাবিত) অথবা superpowers:executing-plans ব্যবহার করুন। এই ডকুমেন্টটি ব্যাকএন্ডের রেফারেন্স, যার উপর ভিত্তি করে দিন-ভিত্তিক পরিকল্পনা (`2026-10-09-erp-v3-day-by-day.md`) তৈরি; প্রতিটি Day যে সেকশনটি বাস্তবায়ন করে সেটির উল্লেখ করে।

**লক্ষ্য:** Laravel ব্যাকএন্ড কীভাবে সাজানো হবে তা নির্ধারণ করা, যাতে স্টক, টাকা-পয়সা, মূল্য নির্ধারণ ও ডকুমেন্ট সবসময় সঠিক, অডিটযোগ্য এবং পুনরায় না লিখেই সহজে সম্প্রসারণযোগ্য (মাল্টি-ওয়্যারহাউস, রোল, নতুন কুরিয়ার) থাকে।

**আর্কিটেকচার:** পাতলা কন্ট্রোলার → Form Request → Action/Service ক্লাস (প্রতিটি বিষয়ের জন্য একজন লেখক) → Eloquent মডেল। পার্শ্ব-প্রতিক্রিয়ার (লয়্যালটি, সামারি, নোটিফিকেশন) জন্য ডোমেইন ইভেন্ট। লেজারগুলো (স্টক, ক্যাশ, কাস্টমার, লয়্যালটি) শুধু যোগ করা যায় (append-only)। ওয়েব (Inertia) ও মোবাইলের API একই সার্ভিস ব্যবহার করে; শুধু ট্রান্সপোর্ট আলাদা।

**টেক স্ট্যাক:** Laravel (প্রজেক্টের বর্তমান সংস্করণ), MySQL 8, queue (database driver → পরে Redis), scheduler, PHPUnit, Spatie-ছাড়া নিজস্ব RBAC (ছোট টেবিল), Excel-এর জন্য `openspout`/`maatwebsite/excel`, ডকুমেন্টের জন্য DomPDF/বিদ্যমান PDF সার্ভিস।

**স্পেক:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md`

## Global Constraints (সার্বজনীন বাধ্যবাধকতা)

- টাকার অঙ্ক `decimal(14,2)`, পরিমাণ `unsigned/ signed integer`; সব হিসাব PHP-তে `bcmath`/integer-cents হেল্পার `Money` দিয়ে (কোনো float নয়)।
- স্টক বা টাকা স্পর্শ করে এমন প্রতিটি লেখা `DB::transaction`-এর ভেতরে চলে এবং যে সারিগুলো পড়ে সেগুলো লক করে (`lockForUpdate`)।
- **প্রতিটি বিষয়ে একজন লেখক:** শুধু `InventoryService` `stock_levels`/`stock_movements` লেখে; শুধু `CashLedgerService` `cash_ledger_entries` লেখে; শুধু `CustomerLedgerService` `customer_ledger` লেখে; শুধু `LoyaltyService` `loyalty_transactions` লেখে।
- কন্ট্রোলার কখনো মোট অঙ্ক/ট্যাক্স/ডিসকাউন্ট/মূল্য হিসাব করে না; তারা `SaleTotalsCalculator`, `PriceResolver`, `PromotionEngine` কল করে।
- মোবাইল অ্যাপ ও কুরিয়ার ওয়েবহুকে ব্যবহৃত বিদ্যমান ID ও রুট ডে-প্ল্যানের ডিপ্রিকেশন দিন পর্যন্ত অপরিবর্তিত থাকবে।
- invoice/purchase/pre-order/quotation-এর প্রতিটি অবস্থা পরিবর্তনে একটি `*_events` অডিট সারি লেখা হয় (কে, কোথা থেকে, কোথায়, কারণ, payload)।
- ব্যবহারকারীকে দেখানো সব সার্ভার বার্তা `__()` দিয়ে; `lang/en` + `lang/bn`।
- Super admin সব gate পার করে; তবু ভবিষ্যৎ রোলের জন্য প্রতিটি কন্ট্রোলার অ্যাকশন একটি permission string দিয়ে ঘোষিত থাকে।

## Review Focus (রিভিউয়ের মূল বিষয়)

- ডাবল-সাবমিট / রিট্রাই নিরাপত্তা এগুলোতে: purchase receive, sale confirm, payment record, stock count apply, quotation accept (idempotency key বা state guard)।
- মোবাইল অ্যাপ আপডেট করা endpoint-এ পুরনো payload আকার (`items[]` ছাড়া, পুরনো `variant_name`) পাঠালে সেটি অবশ্যই কাজ করতে হবে অথবা স্পষ্ট ভার্সনযুক্ত এরর ফেরত দিতে হবে।
- ইতিমধ্যে delivered/cancelled হিসেবে চিহ্নিত invoice-এর জন্য কুরিয়ার ওয়েবহুক এলে (ক্রমহীন ইভেন্ট) স্টক বা স্ট্যাটাস নষ্ট হওয়া চলবে না।
- কিউ জব মাঝপথে ব্যর্থ হলে (যেমন summaries rebuild, WhatsApp send) তা রিট্রাই-নিরাপদ হতে হবে এবং কখনো লেজার এন্ট্রি দুইবার পোস্ট করবে না।
- টাইম জোন: DB-তে সব টাইমস্ট্যাম্প UTC, প্রদর্শন `Asia/Dhaka`-তে; রিপোর্টে "আজ"-এর সীমানা ঢাকার মধ্যরাত।
- বড় তালিকা (৫ হাজার+ invoice, ৫০ হাজার movement) ইনডেক্সড ফিল্টারসহ সার্ভার-সাইডে পেজিনেট করতে হবে।

---

## 1. Layering & conventions (স্তরবিন্যাস ও রীতিনীতি)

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
- **Enums** (PHP 8.1 backed) প্রতিটি status/type-এর জন্য; মডেলে cast করা; লজিকে কখনো raw string নয়।
- **Form Requests** ভ্যালিডেশন ও `authorize()` (permission string) নিয়ন্ত্রণ করে। **Actions** DTO/array ফেরত দেয় এবং ডোমেইন exception (`InsufficientStock`, `InvalidTransition`, `NoPriceDefined`, `CreditLimitExceeded`) ছোড়ে, যা একটি exception handler-এ অনূদিত বার্তাসহ 422-এ ম্যাপ করা হয়।
- **নম্বরিং:** `IdGenerateService` প্রসারিত করে `nextFor('sale'|'quotation'|'purchase'|'purchase_quotation'|'preorder'|'return'|'receipt')`, prefix/ফরম্যাট settings থেকে, গ্যাপ-সহনশীল, `sequences` সারিতে লক রেখে তৈরির transaction-এর ভেতরেই জেনারেট হয়।

## 2. Domain services (contracts) (ডোমেইন সার্ভিস ও চুক্তি)

| Service | দায়িত্ব | প্রধান মেথড |
|---|---|---|
| `InventoryService` | একমাত্র স্টক লেখক | `move`, `reserve`, `release`, `deduct`, `transfer`, `available(variant, wh)` |
| `PriceResolver` | variant/পরিমাণ/কাস্টমার অনুযায়ী ইউনিট মূল্য | `resolve(variant, qty, ?customer): ResolvedPrice` |
| `PromotionEngine` | প্রযোজ্য প্রমোশন → ডিসকাউন্ট | `evaluate(Cart, ?Customer, channel): PromotionResult` |
| `TaxService` | রেট খোঁজা ও হিসাব | `rateFor(variant, ?override)`, `compute(amount, rate, inclusive)` |
| `SaleTotalsCalculator` | মোট অঙ্কের একক উৎস | `calculate(Cart): Totals` (প্রিভিউ ও স্টোর উভয়ে একই কোড) |
| `PurchaseReceivingService` | purchase গ্রহণ | `receive(purchase, lines)` (idempotent) |
| `CostService` | last/avg cost + ইতিহাস | `setLastCost(variant, cost, source)` |
| `PreorderAllocator` | আগে-পেমেন্ট-আগে-সেবা ভিত্তিতে বরাদ্দ | `allocate(receiptItems)`, `override(...)`, `releaseFor(invoice)` |
| `InvoiceFulfillment` | স্টেট মেশিন | `confirm`, `startFulfillment`, `ship(courier)`, `deliver`, `return`, `cancel` |
| `CashLedgerService` (আছে) | অ্যাকাউন্ট অনুযায়ী টাকা ঢোকা/বেরোনো | `post(account, source, ref, amount)` |
| `CustomerLedgerService` | কাস্টমারের ব্যালেন্স ও বরাদ্দ | `charge`, `receive`, `allocateOldestFirst` |
| `LoyaltyService` | অর্জন/রিডিম | `earnForInvoice`, `redeem`, `balance` |
| `StockTakeService` | গণনা → সমন্বয় | `apply(stockTake)` |
| `OpeningBalanceService` | প্রারম্ভিক অ্যাকাউন্ট/মূলধন/পেমেন্ট | `apply(batch)` |
| `CourierManager` | কোড দিয়ে ড্রাইভার নির্ধারণ | `driver('steadfast'|'pathao'|'carrybee')->book/track/cancel` |
| `ReportQuery` (বেস) | ফিল্টারযোগ্য, এক্সপোর্টযোগ্য কুয়েরি | প্রতিটি রিপোর্টের জন্য সাবক্লাস |
| `DashboardSummaryService` | `daily_summaries` থেকে KPI | `kpis(range, compare)` |

**ট্রানজিশন টেবিল (InvoiceFulfillment):**
`draft→confirmed (reserve)` · `confirmed→fulfilling` · `fulfilling→shipped (deduct)` · `shipped→delivered (রাজস্ব স্বীকৃত, লয়্যালটি অর্জিত)` · `shipped→returned (restock)` · `any pre-ship→cancelled (release)`। Pre-order: `pre_ordered→in_procurement→partially_arrived→ready→fulfilling…`। অবৈধ ট্রানজিশন `InvalidTransition` ছোড়ে।

## 3. Database plan (additive, by migration group) (ডাটাবেস পরিকল্পনা, শুধু সংযোজন, মাইগ্রেশন গ্রুপ অনুযায়ী)

মাইগ্রেশনের নামকরণ: `YYYY_MM_DD_NNNNNN_<verb>_<table>`; প্রতিটি গ্রুপ রিভার্সিবল; পাঠানো (shipped) মাইগ্রেশন কখনো এডিট করা যাবে না।

| গ্রুপ (Day) | টেবিল / পরিবর্তন |
|---|---|
| A Foundations (7,10) | `warehouses, stores, stock_levels, stock_movements, roles, permissions, role_user, permission_role, departments, designations`, `users.department_id/designation_id/locale`, `sequences` |
| B Catalog (17,18,27) | `brands, units, taxes, product_options, product_option_values, price_lists, variant_prices, customer_groups, collections, variant_cost_history, price_changes`; `products` ও `product_variants`-এর কলাম (type, status, barcode unique, option_values json, legacy_variant_name, last_cost, avg_cost, reorder_level, tax_id, brand_id, unit_id) |
| C Purchase (33,39) | `purchase_imports` + `source,status,warehouse_id,expected_at,discount,tax,notes`; `purchase_receipts(+items)`, `purchase_returns(+items)`, `purchase_quotations(+items)` |
| D Sales (43,47,48) | `invoices`-এর অতিরিক্ত কলাম, `invoice_items`, `invoice_payments`, `invoice_events`, `sale_quotations(+items)`, `sale_returns(+items)`, `couriers`, `shipments`, `customer_ledger` |
| E Pre-order (57) | `preorder_demands`, `preorder_allocations`, settings key |
| F Customers/Loyalty (69,71) | `customers`-এর অতিরিক্ত কলাম, `customer_segments`, `loyalty_rules`, `loyalty_transactions` |
| G Promotions (65) | `promotions, promotion_redemptions, coupons` |
| H Reporting (77) | `daily_summaries` (date, warehouse, revenue, orders, cogs, profit, purchases, expenses, deposits, …) |

**ইনডেক্স (অবশ্যই থাকতে হবে):** `stock_movements(product_variant_id, created_at)`, `(ref_type, ref_id)`; `invoice_items(product_variant_id)`; `invoices(customer_id, created_at)`, `(fulfillment_status, created_at)`; `product_variants(barcode)` unique, `(sku)`; `preorder_demands(product_variant_id, status, deposit_at)`; `customer_ledger(customer_id, created_at)`; `variant_prices(variant_id, price_list_id, min_qty)` unique।
**Constraints:** লেজার/ডকুমেন্টের জন্য `restrictOnDelete` সহ FK; soft delete শুধু catalog/customers-এ; ডকুমেন্ট বাতিল (cancel) করা হয়, কখনো মোছা হয় না।

## 4. HTTP & API surface (HTTP ও API সারফেস)

ওয়েব (Inertia) মডিউল অনুযায়ী গ্রুপ করা resource-স্টাইল রুট রাখে, সাথে `can:` permission middleware। নতুন/পরিবর্তিত endpoint গ্রুপ:

| গ্রুপ | Endpoint (সারসংক্ষেপ) |
|---|---|
| Lookup | `GET /products/lookup?q=|code=` (সাথে `GET /api/mobile/products/lookup`) |
| Products | resource + `POST products/{p}/variants/generate`, `POST products/import`, `GET products/export`, `POST barcodes/generate` |
| Pricing | `GET/PUT price-lists/{id}/prices`, `POST prices/import`, `POST prices/copy` |
| Purchases | resource + `POST purchases/{id}/receive`, `/returns`, `/payments`; quotations: resource + `POST /accept`, `/send` |
| Sales | `sales` (invoices) resource; `sale-quotations` resource + `POST /convert`; `POST invoices/{id}/transition` (`action`, `courier_id?`, `reason?`); shipments `POST invoices/{id}/shipments`, `POST shipments/{id}/refresh` |
| Pre-order | `GET demands`, `POST demands/quotation`, `POST invoices/{id}/allocation/override`, `POST invoices/{id}/cancel-preorder` |
| Inventory | `GET stock`, `GET movements`, stock-take resource + `POST /apply`, `GET stock-take/template`, `POST stock-take/import` |
| Finance | cash-accounts (আছে), `opening-balances` + import, expenses/assets (আছে) |
| Customers | resource + `POST customers/{id}/payments`, `GET customers/{id}/statement`, loyalty adjust |
| Reports | `GET reports/{name}` (টেবিলের জন্য JSON) + `GET reports/{name}/export?format=csv|pdf` |
| Settings | tax, loyalty, preorder-policy, numbering, couriers |
| Locale | `POST /locale` |
| Webhooks | কুরিয়ার স্ট্যাটাস ওয়েবহুক তাদের URL ধরে রাখে → `CourierManager` → `InvoiceFulfillment` (consignment+status+timestamp দিয়ে idempotent) |

**Mobile API:** ভার্সন হেডার `X-Api-Version`; v1 আকার ফ্রিজ করা (পুরনো payload এখনও গৃহীত: `items[]` ছাড়া sale একটি legacy-স্টাইল invoice তৈরি করে যা `legacy_payload` দিয়ে চিহ্নিত); v2 যোগ করে items/scan lookup/pre-order। টোকেন auth থাকে (`api_tokens`)। Pagination `?page&per_page`, এরর `{message, code, errors}`।

## 5. Authorization (RBAC now, roles later) (অথরাইজেশন: এখন RBAC, রোল পরে)

- Permission string `module.action` আকারে (যেমন `sales.create`, `prices.edit`, `cost.view`, `inventory.adjust`, `preorder.refund`, `settings.tax`)। তালিকাটি `database/seeders/PermissionSeeder.php`-এ seed করা (একক উৎস; UI পরে এটি পড়বে)।
- `Gate::before`: super admin → true। প্রতিটি মডেলের Policy `$user->can('module.action')` কল করে।
- Inertia UI লুকানোর জন্য `auth.permissions` (array) শেয়ার করে; **সার্ভার সবসময় আবার যাচাই করে**।
- ফিল্ড-লেভেল: `cost.view` না থাকলে `cost_price/last_cost` লুকানো থাকে।

## 6. Events, jobs, scheduler (ইভেন্ট, জব, শিডিউলার)

| Event | Listener |
|---|---|
| `InvoiceConfirmed` | reserve (service-এর ভেতরে, listener-এ নয়), customer ledger charge |
| `InvoiceDelivered` | revenue summary, `LoyaltyService::earn`, customer stats আপডেট, shipment বন্ধ |
| `InvoiceCancelled/Returned` | release/restock (service), loyalty বিপরীত, ledger reversal |
| `PurchaseReceived` | `PreorderAllocator`, cost history, summary আপডেট, low-stock পুনঃযাচাই |
| `StockLow` | নোটিফিকেশন রেকর্ড (ড্যাশবোর্ড অ্যাকশন তালিকা) |
| `PromotionRedeemed` | redemption সারি, ব্যবহার কাউন্টার |

জব (queue `default`, retry ৩, backoff): `SendWhatsAppMessage`, `RefreshCourierTracking` (`SyncInvoiceDeliveryStatuses` কমান্ডের বডির স্থলাভিষিক্ত), `RebuildDailySummary(date)`, `ExpireQuotations`, `SendDueReminders`, `ImportExcel`। Scheduler: রাতে `erp:check-invariants` (drift হলে সতর্কতা), `RebuildDailySummary(yesterday)`, ঘণ্টায় কুরিয়ার sync, quotation মেয়াদোত্তীর্ণ করা, দৈনিক DB ব্যাকআপ। সব জব idempotent (তারিখ/ref দিয়ে কী করা)।

## 7. Imports/exports (ইমপোর্ট ও এক্সপোর্ট)

সবার জন্য সাধারণ `ExcelImport` বেস: parse → প্রতিটি সারি validate → **প্রিভিউ payload** (বৈধ সারি, সারি অনুযায়ী এরর) → শুধু confirm করলে একটি transaction-এ apply। টেমপ্লেট আছে: opening balances, stock count, products/variants, prices, customers-এর জন্য। এক্সপোর্ট স্ট্রিম হয় (chunked) এবং CSV-র জন্য বাংলা-নিরাপদ UTF-8 BOM সহ। সর্বোচ্চ সারি সীমা (১০ হাজার), সর্বোচ্চ সাইজ (৫MB)।

## 8. Documents (PDF / print) (ডকুমেন্ট: PDF ও প্রিন্ট)

Blade টেমপ্লেট: invoice A4, 80mm রসিদ, packing slip, quotation, purchase order/quotation, credit note, সরবরাহকারী ও কাস্টমার স্টেটমেন্ট। ফন্ট: DomPDF-এর জন্য Noto Sans Bengali + Inter এমবেড করা (বাংলা shaping আগেভাগে পরীক্ষা করুন — Day 52)। প্রতিটি ডকুমেন্টের ভাষা নির্ধারিত হয় (কাস্টমারের ভাষা অনুযায়ী), না পেলে অ্যাপের locale-এ ফলব্যাক।

## 9. Audit, logging, observability (অডিট, লগিং, পর্যবেক্ষণ)

- `invoice_events`, `purchase_events`, `stock_movements`, `price_changes`, `variant_cost_history` হলো অডিট ট্রেইল; settings, roles, customers, products-এর জন্য সাধারণ `audit_logs` (model, id, user, action, old/new json)।
- request id সহ স্ট্রাকচার্ড লগ; কুরিয়ার API কল লগ করা হয় (Pathao/Carrybee-র জন্য `*_logs` টেবিল আছে; Steadfast-এর জন্য সমতা যোগ করুন)।
- `erp:check-invariants`-এর আউটপুট `health_checks`-এ সংরক্ষিত হয় এবং ড্যাশবোর্ডে (অ্যাডমিনের জন্য) দেখানো হয়।

## 10. Error handling & concurrency (এরর হ্যান্ডলিং ও কনকারেন্সি)

- ডোমেইন exception → অনূদিত বার্তাসহ JSON/Inertia validation এরর।
- Optimistic UI সুরক্ষা: আপডেটের সময় ডকুমেন্ট `version`/`updated_at` যাচাই করে (পুরনো হলে 409)।
- লক: `StockLevel::lockFor` (সারি), `sequences` সারি লক, ট্রানজিশনের সময় প্রতি-invoice লক।
- Idempotency: ডকুমেন্ট তৈরি করে এমন মোবাইল POST-এর জন্য `Idempotency-Key` হেডার; ২৪ ঘণ্টা সংরক্ষিত।

## 11. Performance (পারফরম্যান্স)

সর্বত্র সার্ভার-সাইড পেজিনেশন; non-production-এ `Model::preventLazyLoading()` দিয়ে eager loading নিয়ম বাধ্যতামূলক; ড্যাশবোর্ডের জন্য summary টেবিল; পড়ার জন্য `stock_levels` (movement-এর যোগফল নয়); settings, tax, price lists-এর জন্য cache (`Cache::remember`) (আপডেটে invalidate); ভারী এক্সপোর্ট queue-তে।

## 12. Security (নিরাপত্তা)

সব ID অনুমোদিত warehouse/store-এর অন্তর্ভুক্ত কিনা যাচাই (ভবিষ্যতে); স্পষ্ট `$fillable` দিয়ে mass-assignment সুরক্ষিত; ফাইল আপলোড (ছবি, Excel) টাইপ/সাইজ যাচাই এবং Excel public-এর বাইরে সংরক্ষিত; lookup (60/মিনিট) ও login-এ rate limit; ওয়েবে CSRF, মোবাইলে টোকেন abilities; secret শুধু `.env`-এ; ওয়েবহুক signature যাচাই; PII (ফোন নম্বর) কখনো লগ করা হয় না।

## 13. Testing strategy (টেস্টিং কৌশল)

| স্তর | কী | কোথায় |
|---|---|---|
| Unit | Money, parser, tax/total গণিত, enum, barcode check digit | `tests/Unit` |
| Service | `InventoryService`, `PriceResolver`, `PromotionEngine`, `PreorderAllocator`, `InvoiceFulfillment`, `PurchaseReceivingService`, `LoyaltyService` | `tests/Feature/<Area>` (RefreshDatabase) |
| Feature | কন্ট্রোলার + permission + Inertia props + মোবাইল API চুক্তি | `tests/Feature` |
| Migration | ডাম্প কপিতে data migration চালানো; গণনা/Σ invariant যাচাই | `tests/Feature/Erp/MigrationTest.php` (বাস্তব আকার অনুকরণকারী fixture seeder ব্যবহার করে) |
| Concurrency | শেষ ইউনিটে ডাবল reserve | দুটি কানেকশনসহ service টেস্ট |
| Contract | মোবাইল v1 payload এখনও গৃহীত | `tests/Feature/Mobile` |

প্রতিটি নতুন মডেলের জন্য Factory; একটি `ScenarioSeeder` যা তৈরি করে: ৩টি variant-সহ product, সরবরাহকারী, গৃহীত purchase, customer group, price list, আংশিক বরাদ্দসহ একটি pre-order।
CI: `php artisan test`, `vendor/bin/pint --test`, `npm run build`, `vue-tsc`, `npm run i18n:check`।

## 14. Deployment & rollout (ডেপ্লয়মেন্ট ও রোলআউট)

Docker সেটআপ আছে (`Dockerfile`, `docker-compose.yml`)। প্রতিটি ফেজে: backup → `php artisan migrate --force` → data কমান্ড চালান (`erp:*`) → `erp:check-invariants` → feature flag চালু করুন। Queue worker + scheduler কন্টেইনার প্রয়োজন (`php artisan queue:work`, `schedule:work`)। Rollback = flag বন্ধ + restore point; ধ্বংসাত্মক পরিষ্কার শুধু Day 82-তে।

## 15. Mapping to the day plan (দিন-ভিত্তিক পরিকল্পনার সাথে ম্যাপিং)

| ব্যাকএন্ড সেকশন | Days |
|---|---|
| §1 layering, numbering | 7–8, 33, 43 |
| §2 InventoryService/Receiving/Price/Totals/Allocator/Fulfillment | 8, 32, 28, 44, 61, 49 |
| §3 migrations A–H | 7–10, 17–18, 27, 33, 39, 43–48, 57, 65, 69–71, 77 |
| §4 API/webhooks/mobile | 15, 53, 64, 81 |
| §5 RBAC | 10, 81 |
| §6 events/jobs | 49, 62, 71, 77 |
| §7 Excel | 12, 14, 25, 29 |
| §8 PDFs | 52 |
| §9–12 audit/perf/security | ধারাবাহিক; প্রতিটি ফেজ শেষে চেকলিস্ট |
