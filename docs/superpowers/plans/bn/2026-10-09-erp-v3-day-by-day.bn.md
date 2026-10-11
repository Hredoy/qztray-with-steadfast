# ERP v3 + প্রি-অর্ডার — দিন-ভিত্তিক বাস্তবায়ন পরিকল্পনা

> **এজেন্টিক ওয়ার্কারদের জন্য:** আবশ্যিক সাব-স্কিল: superpowers:subagent-driven-development (প্রস্তাবিত) অথবা superpowers:executing-plans ব্যবহার করুন। ধাপগুলো চেকবক্স (`- [ ]`) সিনট্যাক্সে লেখা। মালিক একবারে একটি *Day* বাস্তবায়ন করেন; প্রতিটি Day স্বাধীনভাবে শিপযোগ্য এবং শেষে সব টেস্ট পাস (green) থাকে।

**লক্ষ্য:** ডেটা হারানো ছাড়া প্রায় ৭৫টি ছোট কার্যদিবসে ERP v3 স্পেক সম্পূর্ণ করা: আধুনিক দ্বিভাষিক UI, পণ্য/ভ্যারিয়েন্ট/মূল্য ব্যবস্থাপনা, ক্রয় + কোটেশন, লেজার-ভিত্তিক ইনভেন্টরি, বিক্রয় (কোটেশন → বিক্রয় → ফুলফিলমেন্ট → শিপমেন্ট), প্রি-অর্ডার, কাস্টমার + লয়ালটি, প্রমোশন, রিপোর্ট, ড্যাশবোর্ড, রোল।

**আর্কিটেকচার:** ফিচার ফ্ল্যাগের (`inventory.enforce`, `preorder.enabled`, মেনুর জন্য `features.*`) পেছনে অ্যাডিটিভ মাইগ্রেশন (migration) + এক-লেখক সার্ভিস (`InventoryService`, `PriceResolver`, `PromotionEngine`, `PurchaseReceivingService`, `PreorderAllocator`, `CashLedgerService`)। লেজারই সত্যের উৎস; পুরনো কলামগুলো বন্ধ করার আগ পর্যন্ত মিরর করা হয়। UI `2026-10-09-ui-design-system.md`-এর ডিজাইন সিস্টেম ব্যবহার করে।

**টেক স্ট্যাক:** Laravel (PHP), MySQL 8, Inertia 2 + Vue 3.5 + TS, Tailwind 4, reka-ui, vue-i18n, PHPUnit, Vitest, `mobile/`-এ Expo মোবাইল অ্যাপ।

**স্পেক:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md`
**UI পরিকল্পনা:** `docs/superpowers/plans/2026-10-09-ui-design-system.md` (এর Task n কে **UI-n** হিসেবে উল্লেখ করা হয়েছে)
**পটভূমি:** `docs/plans/data-migration-and-rollout.md` (ডেটার তথ্য), `docs/plans/erp-master-plan.md`।

## গ্লোবাল সীমাবদ্ধতা

- সংরক্ষণযোগ্য ডেটার তথ্য (২০২৬-১০-০৯ তারিখের সংখ্যা): ২২টি পণ্য, ৫২টি ভ্যারিয়েন্ট, ২০টি ক্রয় (৬১ লাইন, ৳20,281.60), ২ জন সরবরাহকারী, ৮২টি ইনভয়েস (৭৭ ডেলিভারড / ৪ বাতিল / ১ ট্রানজিটে), ১৯ জন কাস্টমার (১টি ডুপ্লিকেট ফোন), ২২টি অর্ডার নোট, ০টি পাইকারি অর্ডার। **বিদ্যমান সারির ID কখনও বদলাবে না।**
- স্টক ছাড়া বিক্রি করা যাবে না (`available = on_hand − reserved ≤ 0`), শুধু `sale_type=preorder` ছাড়া। কখনোই নেগেটিভ স্টক নয়।
- ফর্মে `last_cost` শুধু-পঠনযোগ্য (read-only); নতুন কস্ট স্পষ্টভাবে বেছে নিতে হবে (*বিদ্যমানটি ব্যবহার* / *নতুন সেট*); প্রতিটি পরিবর্তন `variant_cost_history`-তে লেখা হবে।
- ট্যাক্স: ডিফল্ট আসে Tax Management থেকে; প্রতি লাইন/ইনভয়েসে সম্পাদনাযোগ্য; স্ন্যাপশট করা হয়। লয়ালটির মান আসে Loyalty Management সেটিংস থেকে। রিফান্ড নীতির ডিফল্ট আসে সেটিংস থেকে।
- শিপিং: কুরিয়ার বাছাইসহ Action ড্রপডাউন *Move to Fulfillment → Ship*; প্রতি কুরিয়ার বাছাইয়ে একটি শিপমেন্ট।
- Order Notes বাতিলযোগ্য (deprecated) → Sale Quotations; Wholesale Products বাতিলযোগ্য। মাইগ্রেশনের পর পুরনো টেবিল শুধু-পঠনযোগ্য, শুধু Day 75-এ ড্রপ করা হবে।
- প্রতিটি পণ্য সার্চ/সিলেক্ট = `ProductSelect`; প্রতিটি বারকোড/SKU ফিল্ড = `BarcodeInput` (স্ক্যানার ঐচ্ছিক)। প্রতিটি নতুন স্ট্রিং `t()` দিয়ে, `en` + `bn` উভয়সহ।
- অর্থের কলাম `decimal(14,2)`; পরিমাণ `integer` (দশমিক একক পরিধির বাইরে)।
- প্রতিটি Day: যেখানে লজিক আছে সেখানে আগে ফেইলিং টেস্ট → বাস্তবায়ন → `php artisan test` + `npm run build` সবুজ → কমিট। প্রতিটি ফেজের প্রথম মাইগ্রেশনের আগে: `storage/app/migration-backups/`-এ DB ডাম্প।
- `php artisan test` চালাতে হবে **আলাদা টেস্ট DB-তে**, কখনও `happy` DB-তে নয়।

## রিভিউয়ের ফোকাস

- দুটি বিক্রয় একই সময়ে শেষ ইউনিটটি রিজার্ভ করলে → ঠিক একটি সফল হবে (`InventoryService::reserve`-এ row lock)।
- একই ক্রয় দুইবার রিসিভ করলে (ডাবল ক্লিক / রিট্রাই) স্টক দ্বিগুণ হওয়া চলবে না (`received_at`/রিসিপ্ট সারির মাধ্যমে idempotent)।
- Σ `stock_movements` ≠ `stock_levels.on_hand` ≠ পুরনো `product_variants.stock` (invariant check কমান্ডকে যেকোনো drift ধরতে হবে)।
- আংশিক অ্যালোকেশনের পর প্রি-অর্ডার বাতিল: রিজার্ভ করা ইউনিট পুলে ফিরে আসবে, নির্বাচিত অপশন অনুযায়ী ডিপোজিট সামলানো হবে, কোনো অনাথ (orphan) demand সারি থাকবে না।
- স্টক সরে যাওয়ার পর নিশ্চিত (confirmed) ইনভয়েস/ক্রয় সম্পাদনা (অবশ্যই ব্লক করতে হবে অথবা ক্ষতিপূরণমূলক movement তৈরি করতে হবে, কখনও নীরব পরিবর্তন নয়)।
- ভুল হেডার, ডুপ্লিকেট SKU, ফাঁকা qty, দশমিক, ৫ হাজার সারি, বাংলা টেক্সটসহ Excel ইমপোর্ট; প্রিভিউতে আংশিক রাইট ছাড়াই ত্রুটি দেখাতে হবে।
- রাজস্ব স্বীকৃত হবে শুধু ডেলিভারিতে; ডিপোজিট ড্যাশবোর্ডে রাজস্ব/মুনাফা ফোলাতে পারবে না।
- প্রিভিউ (ক্লায়েন্ট) ও সংরক্ষিত (সার্ভার) মানের মধ্যে ট্যাক্স-সহ বনাম ট্যাক্স-ছাড়া রাউন্ডিংয়ের পার্থক্য।

## নিয়মাবলী

- প্রতি ফেজে একটি ব্রাঞ্চ: `phase-N-name`; প্রতিটি Day-র পর কমিট। ফিচার ফ্ল্যাগ থাকে `config/features.php`-এ, পড়া হয় `Feature::on('x')` দিয়ে।
- সার্ভিস টেস্ট থাকে `tests/Feature/<Area>/…Test.php`-এ, `RefreshDatabase` ব্যবহার করে।
- প্রতিটি Day-তে থাকে **Do**, **Files**, **Check** (গ্রহণযোগ্যতা)। Day-র ভেতরের ধাপগুলো *test → fail → code → pass → commit* অনুসরণ করে; সুনির্দিষ্ট কোড দেওয়া হয়েছে শুধু যেখানে Day-টি ডিজাইন-ঝুঁকিপূর্ণ (⚙ চিহ্নিত)। অন্য Day-গুলোর জন্য ওই ফেজের শুরুতে কোড-স্তরের পরিকল্পনা তৈরি করা হবে (সেই ফেজে `writing-plans`), যাতে তখনকার কোডের বাস্তব অবস্থা প্রতিফলিত হয়।

---

# ফেজ ০ — সুরক্ষা জাল ও ভিত্তি (Days 1–6)

### Day 1 — ব্যাকআপ, ব্রাঞ্চ, বেসলাইন
- **Do:** `phase-0-foundations` ব্রাঞ্চ তৈরি করুন; `php artisan erp:backup` যোগ করুন (mysqldump + products/variants/purchases/invoices/customers-এর CSV, `storage/app/migration-backups/<ts>/`-এ); চালান; বেসলাইন সারি-সংখ্যা `docs/plans/baseline-2026-10-09.md`-এ লিপিবদ্ধ করুন। ইতিহাস পরিষ্কার রাখতে আগে বর্তমান uncommitted কাজ আলাদা কমিটে কমিট করুন।
- **Files:** `app/Console/Commands/ErpBackup.php`, টেস্ট `tests/Feature/Erp/BackupCommandTest.php`।
- **Check:** ব্যাকআপ ফোল্ডার আছে এবং স্ক্র্যাচ DB-তে রিস্টোর করা যায়।

### Day 2 — ড্রাই-রান রিপোর্ট কমান্ড
- **Do:** `php artisan erp:dry-run` প্রিন্ট করবে: ভ্যারিয়েন্ট-নাম পার্স প্রস্তাব (৫২), অলিংকড ক্রয় লাইন (৫), স্টক বনাম ক্রয়ের পার্থক্য (২টি ভ্যারিয়েন্ট), ডুপ্লিকেট কাস্টমার ফোন, delivery_status অনুযায়ী ইনভয়েস, মূল্য = 0। আউটপুট রিভিউয়ের জন্য CSV হিসেবেও সংরক্ষিত হবে।
- **Files:** `app/Console/Commands/ErpDryRun.php`, `app/Support/Erp/VariantNameParser.php` (+ আসল নামসহ ইউনিট টেস্ট: `Color number: 06`, `Net content: 10g Color classification: 02 # Natural color`, `6#Autumn has arrived`, `NULL`)।
- **Check:** পার্সার টেস্ট সবুজ; আপনি প্রস্তাবিত অপশন CSV অনুমোদন করেছেন।

### Day 3 — UI-1: টোকেন, ফন্ট, ফ্ল্যাশ-বিহীন থিম
- **Do:** UI পরিকল্পনার Task 1। **Check:** বিল্ড সবুজ; কোনো ফ্ল্যাশ নেই; ডার্ক/লাইট সঠিক।

### Day 4 — UI-2 + UI-3: ThemeSwitch + i18n কোর
- **Do:** UI পরিকল্পনার Task 2–3 (মাইগ্রেশন `users.locale`, `LocaleController`, `SetLocale` middleware, vue-i18n, `useLocale`, `LanguageSwitch`)। আগে `LocaleTest`।
- **Check:** EN↔বাংলা পরিবর্তন রিলোডের পরও থেকে যায়; অনুপস্থিত কী ইংরেজিতে ফলব্যাক করে।

### Day 5 — UI-4: শেল, সাইডবার (ফ্ল্যাগযুক্ত), কমান্ড প্যালেট
- **Do:** UI পরিকল্পনার Task 4। `config/features.php`-এ সব নতুন মেনু ফ্ল্যাগ `false`; সাইডবারে বর্তমান আইটেম + Settings গ্রুপের কাঠামো দেখায়। nav/auth/common `bn`-এ অনুবাদ করুন।
- **Check:** 360px মোবাইল সাইডবার শিট; ⌘K প্যালেট খোলে।

### Day 6 — UI-5: কোর কম্পোনেন্ট + `/dev/ui` গ্যালারি
- **Do:** UI পরিকল্পনার Task 5। `Products/Barcodes.vue`-এর বিদ্যমান `route` TS ত্রুটি ঠিক করুন।
- **Check:** গ্যালারি ২টি থিম × ২টি ভাষায় রেন্ডার হয়।

---

# ফেজ ১ — ইনভেন্টরি লেজার, ওপেনিং ব্যালেন্স, স্টক কাউন্ট (Days 7–16)

### Day 7 ⚙ — ওয়্যারহাউস/স্টোর, স্টক টেবিল
- **Do:** মাইগ্রেশন `warehouses`, `stores`, `stock_levels (variant_id, warehouse_id, on_hand, reserved, damaged; PK pair)`, `stock_movements`; ডিফল্ট ওয়্যারহাউস + স্টোর সিড করুন (`is_default`); হেল্পার `Warehouse::default()`।
- **Files:** `database/migrations/*_create_warehouses_stores_table.php`, `*_create_stock_levels_table.php`, `*_create_stock_movements_table.php`, `app/Models/{Warehouse,Store,StockLevel,StockMovement}.php`।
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
- **Check:** `migrate:fresh --seed` ডিফল্ট ওয়্যারহাউস/স্টোর তৈরি করে।

### Day 8 ⚙ — `InventoryService` (মূল অংশ)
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
- **Check:** সব টেস্ট সবুজ, দুটি DB কানেকশন ব্যবহার করে একটি concurrency টেস্টসহ (অথবা `lockForUpdate` অ্যাসার্শন)।

### Day 9 — Invariant চেকার + লেজার ইমপোর্ট
- **Do:** `php artisan erp:check-invariants` (Σ movements = on_hand = পুরনো `stock`; reserved ≥ 0)। `php artisan erp:import-ledger` ২০টি নিশ্চিত ক্রয় থেকে `purchase` movement তৈরি করে (ক্রয়ের তারিখ অনুযায়ী) এবং ২টি অতিরিক্ত-স্টক ভ্যারিয়েন্টের জন্য `adjustment` তৈরি করে; `stock_levels` সেট করে। Idempotent (`ref` থাকলে এড়িয়ে যায়)। `--dry-run`-এর পেছনে।
- **Check:** ইমপোর্টের পর invariants পাস করে; ৫২টির সবকটির `stock` অপরিবর্তিত।

### Day 10 — রোল/পারমিশন টেবিল + সুপার অ্যাডমিন
- **Do:** মাইগ্রেশন `roles, permissions, role_user, permission_role, departments, designations`, `users.department_id/designation_id`; `*` সহ `super_admin` সিড করুন; `Gate::before` সুপার অ্যাডমিনকে অনুমতি দেয়; `User::isSuperAdmin()`। এখনও কোনো UI নেই।
- **Check:** বর্তমান ইউজার সুপার অ্যাডমিন; policy টেস্ট পাস করে।

### Day 11 — Opening Balances: ব্যাকএন্ড
- **Do:** মডেল/UI-বিহীন সার্ভিস `OpeningBalanceService`: ক্যাশ অ্যাকাউন্ট তৈরি (Bank, Cash, bKash…), `capital_transactions` (বিনিয়োগকারী), `cash_ledger_entries` (opening), ক্রয়ের জন্য সরবরাহকারী পেমেন্ট (bank → "moveon", ২০টি ক্রয়) বিদ্যমান `PurchasePaymentService` ব্যবহার করে। প্রতি `opening_batch_id`-তে idempotent।
- **Check:** রান করার পর: সরবরাহকারীর বকেয়া = 0, ব্যাংক লেজার = −৳20,281.60 (প্রবেশ করানো মূলধন বাদে নিট); ফিক্সচার দিয়ে টেস্ট।

### Day 12 — Opening Balances: ফর্ম + Excel
- **Do:** পেজ `finance/OpeningBalances.vue` (অ্যাকাউন্ট, মূলধন সারি, সরবরাহকারী পেমেন্ট সারি) + Excel টেমপ্লেট ডাউনলোড/আপলোড (`maatwebsite/excel` বা `openspout`), প্রিভিউ → অ্যাপ্লাই সহ। `MoneyText`, `DataTable`, i18n ব্যবহার করে।
- **Check:** ফর্মের মাধ্যমে ৳30k বিনিয়োগকারী মূলধন + ব্যবসার ক্যাশ + ২০টি পেমেন্ট এন্ট্রি কাজ করে; খারাপ সারিসহ Excel ত্রুটি দেখায় এবং কিছুই লেখে না।

### Day 13 — Stock Count: ব্যাকএন্ড
- **Do:** `stock_takes`, `stock_take_items` (variant, system_qty, counted_qty, diff); `StockTakeService::apply()` → প্রতিটি diff-এর জন্য একটি `adjustment` (প্রথমবারের জন্য `opening`) movement, একটি transaction-এ; draft → applied; দুইবার apply করা যাবে না।
- **Check:** diff-এর চিহ্ন, idempotence, invariants-এর টেস্ট।

### Day 14 — Stock Count: ফর্ম + স্ক্যানার + Excel
- **Do:** পেজ `inventory/StockCount.vue`: সব ভ্যারিয়েন্টের টেবিল, counted ইনপুটসহ; **`BarcodeInput`/`ProductSelect continuous-scan`** প্রতি স্ক্যানে counted ১ করে বাড়ায়; টেমপ্লেট এক্সপোর্ট (system qty লুকানোর অপশনসহ), পূরণ করা শিট ইমপোর্ট ও প্রিভিউ diff; "Apply count" নিশ্চিতকরণ ডায়ালগ।
- **পূর্বশর্ত:** UI-6/UI-7 কম্পোনেন্ট (না হয়ে থাকলে এখনই করুন: `BarcodeInput`, `ProductSelect`, `useBarcodeWedge`, `/products/lookup` + টেস্ট তৈরি করুন)।
- **Check:** ৩টি আইটেম স্ক্যান করলে counted ৩; Excel round-trip কাজ করে।

### Day 15 — সর্বত্র পণ্য লুকআপ (UI-6/UI-7 সম্পূর্ণকরণ)
- **Do:** `ProductPicker.vue`-এর ব্যবহার (`InvoiceForm.vue`, `PurchaseImport/Show.vue`) `ProductSelect`-এ বদলান; `Products/Create|Edit`-এর বারকোড/SKU ফিল্ড `BarcodeInput`-এ বদলান; `ProductPicker.vue` মুছে ফেলুন। মোবাইল API জুড়ি `GET /api/mobile/products/lookup`।
- **Check:** grep-এ `ProductPicker` আর পাওয়া যায় না; wedge-scan টেস্ট পাস করে।

### Day 16 — ফেজ ১ সমাপ্তি
- **Do:** অযাচাইকৃত-স্টক ব্যানার (স্টক টেক apply না হওয়া পর্যন্ত), ফ্ল্যাগের মাধ্যমে Inventory সাইডবার এন্ট্রি (Stock Overview, Movements, Stock Count) চালু, `bn` স্ট্রিং, CI/readme-তে invariants কমান্ড। **আপনি এখন (বা পরে) বাস্তব গণনা করবেন; `inventory.enforce` বন্ধ থাকবে।**
- **Check:** `erp:check-invariants` সবুজ; `phase-1` মার্জ করুন।

---

# ফেজ ২ — Products v2 (Days 17–26)

### Day 17 — ক্যাটালগ লুকআপ: ব্র্যান্ড, ইউনিট, ট্যাক্স, Tax Management UI
- **Do:** টেবিল + CRUD পেজ (`settings/Tax.vue`, ডিফল্ট রেট + inclusive/exclusive সুইচসহ, `business_settings`-এ সংরক্ষিত); `products.tax_id, brand_id, unit_id`। ইউনিট সিড করুন (pcs, box, set)।
- **Check:** ডিফল্ট ট্যাক্স সংরক্ষিত ও `TaxSettings::default()` দিয়ে পড়া যায়।

### Day 18 — অপশন ও ভ্যারিয়েন্ট স্কিমা
- **Do:** `product_options`, `product_option_values`; `products.type (simple|variable), status`, `product_variants.barcode (unique nullable), option_values json, legacy_variant_name, reorder_level, last_cost, avg_cost, is_default`; `variant_cost_history`।
- **Check:** মাইগ্রেশন অ্যাডিটিভ; `migrate:rollback` কাজ করে।

### Day 19 — বিদ্যমান ভ্যারিয়েন্ট মাইগ্রেট (dry-run → apply)
- **Do:** `erp:migrate-products --dry-run` (`VariantNameParser` ব্যবহার করে) → CSV রিভিউ (Day 2) → transaction-এ `--apply`: অপশন/মান তৈরি, `legacy_variant_name` সেট, প্রদর্শনের `variant_name` পুনরায় তৈরি, `cost_price` থেকে `last_cost` সেট, ৬১টি ক্রয় লাইন থেকে `variant_cost_history` সিড। `type` সেট করুন।
- **Check:** ৫২টি ভ্যারিয়েন্ট ID অপরিবর্তিত; ক্রয় লাইন/ইনভয়েস প্রভাবিত নয়; invariants সবুজ।

### Day 20 — পণ্য এডিট পেজ (ট্যাব): Basics ও Options/Variants
- **Do:** নতুন `Products/Edit.vue` ট্যাব: Basics · Options & Variants (অপশন এডিটর, কম্বিনেশন তৈরি, চালু/বন্ধ, বাল্ক সেট) · Pricing (প্লেসহোল্ডার) · Inventory (শুধু-পঠনযোগ্য লেভেল + movements) · Images। i18n।
- **Check:** Size×Color দিয়ে পণ্য তৈরি করলে ৬টি ভ্যারিয়েন্ট তৈরি হয়; এডিটে ID অক্ষুণ্ণ থাকে।

### Day 21 — বারকোড জেনারেশন ও অনন্যতা
- **Do:** SKU/EAN-13 জেনারেটর সার্ভিস (চেক ডিজিট `lib/barcode.ts`-এর লজিক PHP-তে মিরর করে), `BarcodeInput generate` বাটন, ভ্যারিয়েন্ট জুড়ে অনন্যতা যাচাই, Barcode Labels পেজ নতুন কলাম ব্যবহার করে।
- **Check:** ডুপ্লিকেট বারকোড বার্তাসহ প্রত্যাখ্যাত; EAN চেক ডিজিট টেস্ট।

### Day 22 — পণ্য তালিকা v2
- **Do:** `DataTable` সহ `Products/Index.vue`, ফিল্টার (ক্যাটাগরি, ব্র্যান্ড, স্ট্যাটাস, স্টকের অবস্থা), ভ্যারিয়েন্ট অনুযায়ী স্টক/মূল্য কলাম (এক্সপ্যান্ড করে), বাল্ক অ্যাকশন (স্ট্যাটাস, ক্যাটাগরি)।
- **Check:** 360px কার্ড মোড; bn লেবেল।

### Day 23 — ক্যাটাগরি ও কালেকশন
- **Do:** ক্যাটাগরি ট্রি CRUD (বিদ্যমান `categories` টেবিল), স্মার্ট `collections` (rules JSON) প্রিভিউ কাউন্টসহ।
- **Check:** কালেকশন রুল "brand=X & stock>0" প্রত্যাশিত পণ্য ফেরত দেয় (টেস্ট)।

### Day 24 — কস্ট হিস্ট্রি UX
- **Do:** পণ্যের Inventory ট্যাবে `variant_cost_history` ভিউয়ার; `CostService::setLastCost(variant, cost, source)`, পরে ক্রয়ে ব্যবহৃত হবে; শুধু-পঠনযোগ্য `last_cost` ফিল্ড কম্পোনেন্ট `CostField` (শেষ কস্ট দেখায়; টগল *use existing / set new*)।
- **Check:** হিস্ট্রি সারি ও গড়-কস্ট আপডেটের ইউনিট টেস্ট।

### Day 25 — পণ্যের ছবি ও ইমপোর্ট/এক্সপোর্ট
- **Do:** ভ্যারিয়েন্ট ম্যাপিংসহ মাল্টি-ইমেজ আপলোড; পণ্য Excel ইমপোর্ট/এক্সপোর্ট (SKU দিয়ে তৈরি/আপডেট, প্রিভিউ)।
- **Check:** খারাপ সারির ইমপোর্ট কিছুই লেখে না।

### Day 26 — ফেজ ২ সমাপ্তি
- **Do:** `variant_name`/`cost_price` পড়ে এমন সব বিদ্যমান স্ক্রিনের রিগ্রেশন (প্রিন্ট, মোবাইল, পাইকারি); মেনু ফ্ল্যাগ `catalog` চালু। মার্জ।

---

# ফেজ ৩ — মূল্য নির্ধারণ (Days 27–31)

### Day 27 — প্রাইস লিস্ট স্কিমা + সিড
- **Do:** `price_lists`, `variant_prices (variant, list, price, compare_at, min_qty)`, `customer_groups (price_list_id)`; Retail (ডিফল্ট) + Wholesale সিড; `product_variants.sale_price` ⇄ Retail ডিফল্ট মিরর।
### Day 28 ⚙ — `PriceResolver`
- **Do (TDD):** `resolve(variant, qty, customer?)` → `{unit_price, compare_at, list, source}`; টেস্ট: গ্রুপ লিস্ট ডিফল্টকে ওভাররাইড করে, পরিমাণ টিয়ার, retail-এ ফলব্যাক, মূল্য অনুপস্থিত হলে `NoPriceDefined` থ্রো।
### Day 29 — বাল্ক প্রাইস এডিটর + Excel
- **Do:** গ্রিড (ভ্যারিয়েন্ট × লিস্ট) ইনলাইন এডিটসহ, "copy list A→B ±%", Excel ইমপোর্ট/এক্সপোর্ট; ৫২টি শূন্য মূল্য ঠিক করুন; `price_changes` অডিট সারি।
### Day 30 — কাস্টমার গ্রুপ UI
- **Do:** গ্রুপ CRUD (ডিফল্ট লিস্ট, ডিফল্ট ডিসকাউন্ট %, ক্রেডিট লিমিট, টার্মস দিন); কাস্টমার ফর্মে অ্যাসাইন করুন।
### Day 31 — ফেজ ৩ সমাপ্তি + টেস্ট
- **Do:** প্রাইস হিস্ট্রি ভিউয়ার, পারমিশন গেট (`prices.edit`), মেনু ফ্ল্যাগ; মার্জ।

---

# ফেজ ৪ — Purchase v2 ও কোটেশন (Days 32–42)

### Day 32 ⚙ — `PurchaseReceivingService` রিফ্যাক্টর (আচরণে কোনো পরিবর্তন নেই)
- **Do:** `PurchaseImportController` ও `API/Mobile/PurchaseImportApiController` থেকে `confirm()` লজিক (পণ্য+ভ্যারিয়েন্ট খোঁজা/তৈরি, স্টক বাড়ানো, landed cost) সার্ভিসে সরান; স্টক `InventoryService`-এর মাধ্যমে চালান; টেস্ট প্রথমে বর্তমান আচরণ হুবহু প্রতিলিপি করবে (characterisation), তারপর রিফ্যাক্টর। `received_at` দিয়ে idempotent।
- **Check:** দুটি কন্ট্রোলারই সার্ভিস কল করে; characterisation টেস্ট পাস করে।
### Day 33 — Purchase স্কিমা v2
- **Do:** `purchase_imports.source, status (draft|ordered|partial|received|cancelled), warehouse_id, expected_at, notes, discount, tax`; `purchase_receipts`+items; `confirmed→received` ম্যাপ করুন; UI-র নাম বদলে **Purchases** করুন।
### Day 34 — ম্যানুয়াল ক্রয় ফর্ম
- **Do:** `Purchases/Create.vue`: সরবরাহকারী, তারিখ, রেফ; লাইন `ProductSelect mode=purchase` দিয়ে (+ ইনলাইনে বারকোডসহ নতুন-পণ্য তৈরি); `CostField` (*শেষ কস্ট দেখানো, বিদ্যমান/নতুন বাছাই*); অতিরিক্ত খরচ; পেমেন্ট; ড্রাফট সংরক্ষণ।
### Day 35 — রিসিভ (পূর্ণ ও আংশিক)
- **Do:** receive অ্যাকশন → `PurchaseReceivingService::receive($purchase, $lines)`; স্ট্যাটাস ট্রানজিশন; কস্ট হিস্ট্রি + `last_cost` আপডেট; স্টক movements; ডাবল-রিসিভ গার্ড টেস্ট।
### Day 36 — ক্রয় পেমেন্ট ও সরবরাহকারী লেজার
- **Do:** পেমেন্ট ফর্ম (ক্যাশ অ্যাকাউন্ট), অ্যালোকেশন (বিদ্যমান সার্ভিস), সরবরাহকারী স্টেটমেন্ট পেজ + PDF; aging অপরিবর্তিত।
### Day 37 — অলিংকড লাইন ও landed charge পরিষ্কার
- **Do:** ৩টি ডেলিভারি/শিপিং লাইন + কার্টনকে `purchase_costs`-এ রূপান্তরের অ্যাডমিন টুল; ১টি আসল পণ্য লিংক করুন; আগে/পরে landed cost প্রিভিউ, তারপর অ্যাপ্লাই।
### Day 38 — ক্রয় রিটার্ন
- **Do:** `purchase_returns` + items → `purchase_return` movements (স্টক অপর্যাপ্ত হলে ব্লক), সরবরাহকারীর ব্যালেন্সে ক্রেডিট।
### Day 39 ⚙ — ক্রয় কোটেশন: স্কিমা ও CRUD
- **Do:** `purchase_quotations (supplier_id, status draft|sent|quoted|accepted|rejected|expired, valid_until, notes)`, items (নতুন পণ্যের ড্রাফটের জন্য variant_id nullable, qty, quoted_price, moq, lead_time_days, demand_id nullable, is_free_stock); নম্বরিং `IdGenerateService` দিয়ে।
### Day 40 — কোটেশন UI + শেয়ার
- **Do:** লিস্ট/তৈরি/এডিট পেজ; PDF + WhatsApp টেক্সট শেয়ার (বিদ্যমান WhatsApp সার্ভিস); স্ট্যাটাস অ্যাকশন।
### Day 41 — Accept → ক্রয়
- **Do:** `AcceptQuotation` অ্যাকশন লাইন কপি করে `ordered` ক্রয় তৈরি করে, `demand_id` লিংক বজায় রাখে; কোটেশন লক হয়ে যায়।
### Day 42 — ফেজ ৪ সমাপ্তি
- **Do:** মোবাইল ক্রয় API সমতা (স্ক্যানসহ list/create/receive), মেনু ফ্ল্যাগ `purchasing`, `bn` স্ট্রিং; invariants; মার্জ।

---

# ফেজ ৫ — Sales v2 (Days 43–56)

### Day 43 — বিক্রয় স্কিমা
- **Do:** `invoices` + `subtotal, discount_total, tax_total, delivery_charge, grand_total, paid_amount, due_amount, payment_status, sale_type, stock_state (none|reserved|deducted|legacy), fulfillment_status, price_list_id, warehouse_id, store_id`; `invoice_items`; `invoice_payments(type)`; `invoice_events`। বিদ্যমান ৮২টি ইনভয়েসকে `stock_state=legacy` চিহ্নিত করুন।
### Day 44 ⚙ — `SaleTotalsCalculator`
- **Do (TDD):** লাইন → মূল্য (PriceResolver) → লাইন ডিসকাউন্ট → ট্যাক্স (inclusive/exclusive, প্রতি লাইনে ওভাররাইড) → অর্ডার ডিসকাউন্ট → ডেলিভারি → রাউন্ডিং (২ দশমিক, half-up)। Property-স্টাইল টেস্ট: preview == stored; inclusive বনাম exclusive বিপরীত হলে মোট সমান।
### Day 45 — বিক্রয় তৈরি: ব্যাকএন্ড
- **Do:** `InvoiceController@store` `items[]` গ্রহণ করে; `InventoryService::reserve` দিয়ে স্টক যাচাই (transaction); `stock_state=reserved` সেট করে; `invoice_events` লেখে; পেমেন্ট + `CashLedgerService`; লাইন থেকে `instruction` তৈরি বজায় রাখুন। টেস্ট: স্টক-আউট ব্লক; একযোগে শেষ ইউনিট; walk-in বনাম ডেলিভারি।
### Day 46 — বিক্রয় তৈরি: ফর্ম UI
- **Do:** `InvoiceForm.vue` নতুন করে লিখুন: কাস্টমার, লাইন (`ProductSelect mode=sale`, continuous scan টগল), মূল্য/ডিসকাউন্ট/ট্যাক্স এডিটর, মোট সাইডবার, পেমেন্ট। স্টক-আউট সারি ব্যাখ্যাসহ নিষ্ক্রিয়।
### Day 47 — Sale quotations (Order Notes-এর স্থলাভিষিক্ত)
- **Do:** `sale_quotations`+items; ২২টি `order_notes` মাইগ্রেট (স্ট্যাটাস ম্যাপ; রূপান্তরিতগুলো ইনভয়েসে লিংক); পেজ; **Convert to sale** অ্যাকশন (স্টক রিজার্ভ, লাইন কপি)। ফ্ল্যাগ `sales.quotations` Order Notes মেনু এন্ট্রির স্থান নেয়; পুরনো রুট রিডাইরেক্ট করে।
### Day 48 — কুরিয়ার রেজিস্ট্রি ও শিপমেন্ট স্কিমা
- **Do:** `couriers (code, name, driver, active)`, `shipments (invoice_id, courier_id, consignment_id, tracking_code, status, cod_amount, cost, payload json, booked_at)`; `stead_fast_id`, `pathao_*`, `carrybee_*`, `delivery_status` (77/4/1) থেকে backfill; ড্রাইভারগুলো বিদ্যমান বুকিং কোড (`bookSteadfast/Pathao/Carrybee`) মোড়ক করে।
### Day 49 ⚙ — Fulfillment স্টেট মেশিন
- **Do:** `InvoiceFulfillment` সার্ভিস: `confirm → fulfilling → shipped → delivered | returned | cancelled`; প্রতিটি ট্রানজিশন স্টেট যাচাই করে, ইভেন্ট লেখে, `InventoryService` কল করে (শিপে reserve→deduct; বাতিলে release; রিটার্নে restock); প্রতিটি বৈধ/অবৈধ ট্রানজিশনের টেস্ট।
### Day 50 — Action ড্রপডাউন + কুরিয়ার চুজার UI
- **Do:** `invoices/Show.vue` Action ড্রপডাউন (Move to Fulfillment, Ship → রেট/COD সহ সক্রিয় কুরিয়ারের তালিকা ডায়ালগ, Mark delivered, Return, কারণসহ Cancel); শিপমেন্ট ট্যাব; ট্র্যাকিং রিফ্রেশ।
### Day 51 — রিটার্ন ও এক্সচেঞ্জ
- **Do:** `sale_returns`+items (restock বনাম damaged), ক্যাশ অ্যাকাউন্ট বা কাস্টমার ক্রেডিটের মাধ্যমে রিফান্ড, ক্রেডিট নোট PDF।
### Day 52 — ডকুমেন্ট ও প্রিন্ট
- **Do:** ইনভয়েস A4/80mm, প্যাকিং স্লিপ (`prints/invoices/*`), লাইন দেখানো (পুরনোগুলোর জন্য পার্স করা টেক্সটে ফলব্যাক), PDF-এ `bn`-সক্ষম ফন্ট; কোটেশন PDF।
### Day 53 — ইনভয়েস তালিকা v2 + মোবাইল API
- **Do:** স্ট্যাটাস চিপ, ফিল্টার, বাল্ক অ্যাকশনসহ তালিকা; স্ক্যান লুকআপসহ sale quotations/sales-এর মোবাইল API।
### Day 54 — কাস্টমার লেজার ও প্রাপ্য (মৌলিক)
- **Do:** `customer_ledger`, পুরনোটি-আগে ভিত্তিতে পেমেন্ট অ্যালোকেশনসহ বকেয়া সংগ্রহ, due তালিকা; ক্রেডিট-লিমিট সতর্কতা/ব্লক সেটিং।
### Day 55 — Enforce ফ্ল্যাগ রিহার্সাল
- **Do:** যাচাইকৃত স্টকসহ (Day 16 গণনা সম্পন্ন) staging-এ `inventory.enforce` চালু করুন: স্ক্রিপ্টেড দৃশ্যপট চালান (বিক্রি, বাতিল, শিপ, রিটার্ন); invariants।
### Day 56 — ফেজ ৫ সমাপ্তি
- **Do:** ব্যাকআপের পর প্রোডাকশনে ফ্ল্যাগ চালু করুন; Wholesale Products মেনু/রুট বাতিল করুন (শুধু-পঠনযোগ্য রিডাইরেক্ট), `Order Notes` মেনু সরান; মার্জ।

---

# ফেজ ৬ — প্রি-অর্ডার (Days 57–64)

### Day 57 — প্রি-অর্ডার স্কিমা ও সেটিংস
- **Do:** `preorder_demands`, `preorder_allocations`, `invoice_payments.type=deposit`, `products.status=preorder_only`, সেটিংস পেজ *Pre-order & Refund Policy* (ডিফল্ট রিফান্ড নিয়ম, ন্যূনতম ডিপোজিট %)। ফ্ল্যাগ `preorder.enabled`।
### Day 58 — প্রি-অর্ডার তৈরি (ব্যাকএন্ড)
- **Do:** `sale_type=preorder` পথ: স্টক যাচাই নেই; demand সারি তৈরি করে; ইনলাইন নতুন-পণ্য তৈরি (`preorder_only` + শূন্য স্টকের ভ্যারিয়েন্ট); ডিপোজিট পেমেন্ট রেকর্ড; স্ট্যাটাস `pre_ordered…`। টেস্ট: শূন্য স্টকে সাধারণ বিক্রয় এখনও গার্ডে ব্লক হয়।
### Day 59 — প্রি-অর্ডার UI (ওয়েব + নতুন ইনভয়েস ফর্ম)
- **Do:** বিক্রয় ফর্মে *Pre-order* টগল; ইনলাইন "নতুন পণ্য" মিনি-ফর্ম (নাম, অপশন, প্রত্যাশিত কস্ট, মূল্য); ডিপোজিট ফিল্ড; প্রত্যাশিত মার্জিন ব্যাজ; Pre-orders তালিকা ট্যাব।
### Day 60 — Demand পুল
- **Do:** ভ্যারিয়েন্ট অনুযায়ী উন্মুক্ত demand গ্রুপ করা পেজ (demanded / quoted / ordered / to-buy); সারি বাছাই → "Request quotation" (`demand_id` লিংকসহ ড্রাফট `purchase_quotation` তৈরি করে)।
### Day 61 ⚙ — `PreorderAllocator`
- **Do (TDD):** রিসিপ্টে `deposit_at` ক্রমবর্ধমান অনুযায়ী বরাদ্দ; `InventoryService` দিয়ে reserve; স্ট্যাটাস `partial/allocated`; স্টাফ ওভাররাইড (reorder/force/skip) ইউজারসহ সংরক্ষিত; অতিরিক্ত রিসিপ্ট → ফ্রি স্টক; ঘাটতি বাকি থাকে। টেস্ট: সঠিক, কম, বেশি, ওভাররাইড, মাঝপথে বাতিল।
### Day 62 — রিসিভিং → অ্যালোকেশন → প্রস্তুতি হুক
- **Do:** `PurchaseReceivingService` অ্যালোকেটর কল করে; সব লাইন বরাদ্দ হলে ইনভয়েস `ready` হয়; *Move to Fulfillment* শুধু তখনই চালু যখন বরাদ্দ সম্পন্ন এবং (পরিশোধিত বা COD); স্টাফকে নোটিফাই।
### Day 63 — বাতিল ও রিফান্ড
- **Do:** বাতিল ডায়ালগ: রিফান্ড (অ্যাকাউন্টে) / কাস্টমার ক্রেডিট / ডিপোজিট স্থানান্তর; সেটিংসের ডিফল্ট + কারণসহ ওভাররাইড; *Supplier failed* বাল্ক অ্যাকশন; ইভেন্ট লগ; লেজার এন্ট্রি সঠিক।
### Day 64 — মোবাইল + ড্যাশবোর্ড উইজেট + সমাপ্তি
- **Do:** মোবাইল: প্রি-অর্ডার তৈরি, ডিপোজিট যোগ, স্ট্যাটাস তালিকা; ড্যাশবোর্ড `PreorderCard`; রিপোর্ট স্টাব; revenue-at-delivery টেস্ট; মার্জ।

---

# ফেজ ৭ — প্রমোশন ও ডিসকাউন্ট (Days 65–68)

### Day 65 — স্কিমা ও `PromotionEngine` কোর (শতাংশ/নির্দিষ্ট পরিমাণ, পণ্য/ক্যাটাগরি/ব্র্যান্ড পরিধি, সময়সূচি, সীমা) — TDD।
### Day 66 — Buy-X-get-Y, অর্ডার-স্তর, ফ্রি ডেলিভারি, stacking ও অগ্রাধিকার — TDD।
### Day 67 — প্রমোশন UI (তালিকা, উইজার্ড, স্ট্যাটাস চিপ) + কুপন কোড + redemptions লগ; টার্গেটিংয়ের জন্য `ProductSelect multi`।
### Day 68 — বিক্রয় ফর্ম ও মোটের সাথে সংযুক্তি (preview/store সমতা), রোল সেটিং অনুযায়ী ম্যানুয়াল ডিসকাউন্টের সীমা।

---

# ফেজ ৮ — Customers v2 ও লয়ালটি (Days 69–72)

### Day 69 — কাস্টমার স্কিমা ও প্রোফাইল (কোড, ধরন, গ্রুপ, ক্রেডিট, ক্যাশ করা পরিসংখ্যান, সেগমেন্টের মূল ধারণা); ডুপ্লিকেট ফোন মার্জ; পরিসংখ্যান backfill।
### Day 70 — কাস্টমার পেজ v2: অর্ডার, লেজার, রিটার্ন, ফ্রড-চেক ফলাফল, RFM ব্যাজ, স্টেটমেন্ট PDF।
### Day 71 — **Loyalty Management** সেটিংস (earn rate, redeem value, tiers, history-earn টগল) + `LoyaltyService` (ডেলিভারিতে earn, পেমেন্ট হিসেবে redeem) — TDD।
### Day 72 — সেগমেন্ট (স্মার্ট লিস্ট) + বকেয়ার জন্য WhatsApp রিমাইন্ডার; পারমিশন।

---

# ফেজ ৯ — রিপোর্ট, ড্যাশবোর্ড, POS (Days 73–82)

### Day 73 — `ReportQuery` বেস + `ReportTable` + এক্সপোর্ট; বিক্রয় রিপোর্ট।
### Day 74 — মুনাফা (কস্ট স্ন্যাপশট ব্যবহার করে), ক্রয়, সরবরাহকারী aging রিপোর্ট।
### Day 75 — ইনভেন্টরি রিপোর্ট (valuation, movement লেজার, low/dead/ABC) + অ্যালার্ট → "create purchase"।
### Day 76 — কাস্টমার, ফাইন্যান্স (ক্যাশ বুক, P&L-lite), কুরিয়ার, প্রি-অর্ডার রিপোর্ট।
### Day 77 — `daily_summaries` টেবিল + নাইটলি জব + ইভেন্ট আপডেট (ইনভয়েস ডেলিভারড, ক্রয় রিসিভড)।
### Day 78 — UI-9 ড্যাশবোর্ড রিডিজাইন (ধাপ a: বিদ্যমান ডেটায় নতুন লেআউট)।
### Day 79 — ড্যাশবোর্ড ধাপ b: `DashboardSummaryService`-এ স্যুইচ; রোল-সচেতন উইজেট রেজিস্ট্রি।
### Day 80 — POS স্ক্রিন: স্ক্যান-ফার্স্ট, hold/resume, স্প্লিট পেমেন্ট, রসিদ প্রিন্ট, রেজিস্টার খোলা/বন্ধ।
### Day 81 — রোল ও পারমিশন UI (রোল, ডিপার্টমেন্ট, ডেজিগনেশন, ইউজার অ্যাসাইনমেন্ট); সব কন্ট্রোলারে gate অডিট।
### Day 82 — পরিষ্কার-পরিচ্ছন্নতা: বাতিলযোগ্য কলাম/টেবিল ড্রপ (`order_notes`, `wholesale_orders`, পুরনো কুরিয়ার কলাম), একটি পরিষ্কার রিলিজের পর `product_variants.stock` মিরর অবসর, চূড়ান্ত রিগ্রেশন, মোবাইল সমতা চেকলিস্ট, ডকুমেন্টেশন।

---

## স্পেকের বিপরীতে স্ব-পর্যালোচনা

| স্পেক অংশ | যে Day-গুলো কভার করে |
|---|---|
| §2 সিদ্ধান্তসমূহ (শিপিং, reserve, no-stock, costing, warehouse, ট্যাক্স, লয়ালটি, রোল) | Days 7–8, 17, 24, 34–35, 45–50, 71, 81 |
| §3 নীতি / সার্ভিস | Days 8, 28, 32, 44, 61, 65 |
| §4 ডেটা মডেল | Days 7, 17–18, 27, 33, 39, 43, 48, 57, 65, 69 |
| §5 প্রি-অর্ডার | Days 57–64 |
| §6 বিক্রয় প্রবাহ | Days 43–56 |
| §7 ইনভেন্টরি | Days 7–16, 75 |
| §8 রিপোর্ট/ড্যাশবোর্ড | Days 73–79 |
| §9 মাইগ্রেশন | Days 1–2, 9, 11–14, 19, 37, 43, 47–48, 56, 69, 82 |
| §10 নেভিগেশন | Days 5, 16, 26, 42, 47, 56 + UI-4 |
| UI/ডার্ক/i18n/স্ক্যানার চাহিদা | UI পরিকল্পনার Task 1–10; Days 3–6, 14–15, 20, 34, 46 |

ফেজ শুরুতে পুনর্বিবেচনার জন্য জানা দুর্বল জায়গা: Excel লাইব্রেরি পছন্দ (Day 12), চার্ট লাইব্রেরি (UI-9), PDF-এ বাংলা ফন্ট এম্বেডিং (Day 52), এবং মোবাইল অ্যাপ রিলিজ পিছিয়ে থাকলে `product_variants.stock` মিরর Day 82-এর পরেও রাখা হবে কি না।
