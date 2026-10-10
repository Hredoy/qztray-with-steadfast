# প্রিন্টিং ও POS সেটিংস — থার্মাল রিসিপ্ট, ইনভয়েস PDF (DomPDF) পরিকল্পনা

> **এজেন্টিক ওয়ার্কারদের জন্য:** আবশ্যিক সাব-স্কিল: superpowers:subagent-driven-development (প্রস্তাবিত) অথবা superpowers:executing-plans ব্যবহার করুন। ধাপগুলোতে চেকবক্স (`- [ ]`) সিনট্যাক্স ব্যবহৃত হয়েছে। "P-days" হলো প্রিন্টিং-এর কর্মদিবস, প্রতিটি `2026-10-09-erp-v3-day-by-day.md`-এর একটি Day (`D<n>`)-এর সাথে যুক্ত।

**লক্ষ্য:** একটিই কনফিগারযোগ্য প্রিন্টিং সিস্টেম: 80 mm / 58 mm থার্মাল রিসিপ্ট, A4 ইনভয়েস ও কোটেশন (DomPDF), প্যাকিং স্লিপ ও লেবেল — সবকিছু **Print Settings** (প্রিন্টার, টেমপ্লেট, রিসিপ্ট অপশন, POS আচরণ) দ্বারা পরিচালিত, রিপ্রিন্টসহ নির্ভরযোগ্য জব কিউ, বাংলা-সঠিক আউটপুট, এবং POS অটো-প্রিন্ট ও ক্যাশ-ড্রয়ার।

**আর্কিটেকচার:** হার্ড-কোড করা `config/printing.php`-এর বদলে ডাটাবেস-ভিত্তিক সেটিংস (`printers`, `print_profiles`, `print_templates`) ব্যবহার করা হবে, যা *Settings → Printing*-এ পরিচালিত হবে। একটি `PrintManager` প্রতিটি ডকুমেন্ট টাইপ ও স্টোরের জন্য (প্রিন্টার, ইঞ্জিন, টেমপ্লেট) বেছে নেবে, তিনটি **ইঞ্জিন (engines)**-এর একটির মাধ্যমে আউটপুট তৈরি করবে এবং প্রতিটি চেষ্টা `print_jobs`-এ রেকর্ড করবে। বিদ্যমান ফ্লো (`DirectPrintService`, QZ Tray, `InvoicePrintPdfService`, `print_jobs`) ফেলে না দিয়ে মুড়িয়ে (wrap) ব্যবহার করা হবে।

**টেক স্ট্যাক:** Laravel, `barryvdh/laravel-dompdf` (ইনস্টল করা আছে), বিদ্যমান `DirectPrintService` (SumatraPDF / PowerShell / `lp`), QZ Tray (`qz/`, `resources/js/lib/qz`), Vue 3, `mike42/escpos-php` (নতুন, ESC/POS বাইট বিল্ডার), বাংলা PDF-এর জন্য ঐচ্ছিক `spatie/browsershot` (হেডলেস Chromium)।

**স্পেক:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md` §6, §10 · **ব্যাকএন্ড:** `2026-10-09-backend-architecture.md` §8 · **ওয়েব UI:** `2026-10-09-ui-design-system.md`

## বর্তমানে যা আছে (রিপো থেকে)

| অংশ | অবস্থা |
|---|---|
| `config/printing.php` | একটিমাত্র প্রিন্টারের নাম `Xprinter XP-T361U` (env), SumatraPDF পাথ, `lp` কমান্ড; DomPDF পয়েন্টে কাগজের সাইজ: প্যাকেজিং স্লিপ 2.98×3.98 in, লোগো 2×2.99 in, **রিসিপ্ট 80 mm × 200 mm নির্দিষ্ট** |
| `InvoicePrintPdfService` | DomPDF বিল্ডার: `packagingSlip`, `packagingSlipBulk`, `combined` (লোগো পেজ + রিসিপ্ট), `instruction`, `logo`; আইটেমগুলো `ParseInstructionService` (ফ্রি টেক্সট) থেকে আসে |
| ভিউ | `resources/views/prints/{invoices,pdf}/*.blade.php` (রিসিপ্ট, লেবেল, স্লিপ, বারকোড লেবেল) |
| `DirectPrintService` | **সার্ভারের** প্রিন্টারে PDF প্রিন্ট করে (Windows: SumatraPDF → PowerShell ফলব্যাক; Linux: `lp`) |
| `print_jobs` + `PrintJob` | কিউ টেবিল (status, printer_name, pdf_path, error, timestamps); রুট: direct-print, queue, bulk, retry |
| QZ Tray | ক্যাশিয়ার PC থেকে ব্রাউজার-সাইড প্রিন্টিং (`QzPrinterPanel.vue`, `lib/qz`, local storage-এ সংরক্ষিত প্রিন্টার) |
| ফন্ট | `defaultFont: DejaVu Sans` — **DomPDF-এ বাংলা গ্লিফ শেপিং নেই** |

### এই পরিকল্পনা যে সমস্যাগুলো সমাধান করে
1. রিসিপ্টের পেজ উচ্চতা 200 mm-এ নির্দিষ্ট → লম্বা ইনভয়েস একাধিক পেজে ভেঙে যায় / কাগজ নষ্ট হয়।
2. প্রিন্টার, কাগজ ও রিসিপ্ট লেআউট হার্ড-কোড করা; কোনো UI নেই, স্টোর-ভিত্তিক সেটিং নেই, টেস্ট প্রিন্ট নেই।
3. আইটেমগুলো টেক্সট থেকে পার্স করা হয় (বিক্রয়ের `invoice_items` তৈরি না হওয়া পর্যন্ত, D43–46)।
4. **DomPDF বাংলা শেপ করতে পারে না** (যুক্তাক্ষর ভাঙা দেখায়) — পরিকল্পনায় বাংলা আউটপুটকে শেপিং-সক্ষম ইঞ্জিনে পাঠাতে হবে।
5. ক্যাশ ড্রয়ার নেই, কপি নেই, বিক্রয়ে অটো-প্রিন্ট নেই, রিপ্রিন্ট অডিট নেই, মোবাইল প্রিন্টিং নেই।

## সার্বিক সীমাবদ্ধতা (Global Constraints)

- বিদ্যমান বাটন/রুট (`invoices.direct-print`, `print-jobs.*`, QZ প্যানেল) P-day 9 পর্যন্ত কাজ করতে থাকবে; P-day 4 থেকে এগুলো ভেতরে `PrintManager` কল করবে।
- প্রিন্ট ব্যর্থ হলে কখনোই বিক্রয় আটকাবে না বা রোলব্যাক হবে না; এটি Retry অ্যাকশনসহ একটি failed `print_job` তৈরি করবে।
- রিসিপ্ট সঠিকভাবে প্রিন্ট হতে হবে: ইংরেজি, বাংলা, মিশ্র নাম, লম্বা পণ্যের নাম (wrap), ১–৬০ লাইন, ট্যাক্স/ডিসকাউন্ট/লয়ালটি লাইন, ৳ চিহ্ন।
- কাগজের প্রস্থ একটি সেটিং (58/80 mm, প্রিন্টযোগ্য এলাকা কনফিগারযোগ্য, ডিফল্ট 80-এর মধ্যে 72 mm); থার্মালের জন্য উচ্চতা ডাইনামিক।
- প্রিন্টার সেটিংস **স্টোর** অনুযায়ী (এখন ডিফল্ট স্টোর; স্কিমা একাধিক স্টোরের জন্য প্রস্তুত) এবং গ্লোবাল ফলব্যাকসহ।
- ডকুমেন্ট স্ন্যাপশট ডেটা (বিক্রয়ের সময়ের `invoice_items` মূল্য/ট্যাক্স/ডিসকাউন্ট) থেকে রেন্ডার হবে, কখনোই লাইভ পণ্য ডেটা থেকে নয়।
- সেটিংস পরিবর্তন অডিট করা হবে (`audit_logs`); পারমিশন `settings.printing` আবশ্যক।

## রিভিউ ফোকাস

- DomPDF-এর মাধ্যমে বাংলা টেক্সট (ভাঙা যুক্তাক্ষর) — একটি যাচাইকৃত ইঞ্জিন পাথ এবং ভিজ্যুয়াল রিগ্রেশন স্যাম্পল (golden PDF/PNG) থাকতে হবে।
- অনেক লম্বা রিসিপ্ট (৬০+ লাইন) এবং একটিমাত্র অনেক লম্বা পণ্যের নাম — কোনো টেক্সট কাটা পড়বে না, কাটার (cut) অবস্থান সঠিক হবে।
- প্রিন্টার অফলাইন / ড্রাইভারের নাম পরিবর্তিত / SumatraPDF অনুপস্থিত — জব স্পষ্টভাবে ব্যর্থ হবে, retry কাজ করবে, বিক্রয় প্রভাবিত হবে না।
- ডাবল ক্লিক বা retry-তে ডুপ্লিকেট প্রিন্ট (প্রতি `(document, type, copy)`-এ idempotent, যদি না "Reprint" স্পষ্টভাবে দেওয়া ও লগ করা হয়)।
- ক্যাশ ড্রয়ার কিক শুধু ক্যাশ পেমেন্টে (এবং স্পষ্ট "Open drawer"-এ) চলবে, রিপ্রিন্টে কখনো নয়।
- ক্যাশিয়ার PC-তে QZ সার্টিফিকেট / সাইলেন্ট প্রিন্টিং প্রম্পট; PDF প্রিভিউয়ের জন্য ব্রাউজার পপ-আপ ব্লক করা।
- রিসিপ্টে লয়ালটি পয়েন্ট / বাকি (due) ব্যালেন্স শুধু সার্ভারের মোট হিসাবের পরে দেখাবে (ক্লায়েন্ট প্রিভিউ থেকে নয়)।

---

## 1. প্রিন্ট আর্কিটেকচার

```
Document (sale, quotation, purchase, packing slip, label, statement)
   │  render(data snapshot)
   ▼
PrintManager::print(DocType, $model, PrintOptions)
   │  resolve → PrintProfile(store, doc type) → Printer + Template + Engine
   ▼
Engine ──► DomPDF (PDF)         A4 invoice, quotation, statements, packing slip, labels
       ├─► EscPos (raw bytes)    thermal receipt: fast, cutter, drawer, English (+ Bangla as raster image)
       └─► BrowserPdf/Pixel      Bangla-correct output: Chromium (Browsershot) PDF, or QZ HTML-pixel print
   ▼
Transport ──► server_queue (Sumatra/lp)  |  qz (browser→printer)  |  download/preview  |  (mobile: server_queue)
   ▼
print_jobs (status: queued → printing → printed | failed, attempts, error, payload ref)
```

**ইঞ্জিন নির্বাচন (ডিফল্ট, প্রতিটি টেমপ্লেটে পরিবর্তনযোগ্য):**
| ডকুমেন্ট | শুধু ল্যাটিন | বাংলা আছে |
|---|---|---|
| থার্মাল রিসিপ্ট 80/58 mm | **ESC/POS raw** (টেক্সট মোড, সবচেয়ে দ্রুত, ড্রয়ার + কাট) | Chromium-রেন্ডার করা রিসিপ্ট ইমেজের ESC/POS **raster** (বাংলা সঠিকভাবে শেপ করে), Browsershot → PNG → `GS v 0` মাধ্যমে |
| A4 ইনভয়েস / কোটেশন / স্টেটমেন্ট | DomPDF | Browsershot PDF (সতর্কতাসহ DomPDF ফলব্যাক) |
| প্যাকিং স্লিপ / লেবেল / বারকোড লেবেল | DomPDF | DomPDF (নাম প্রায়ই বাংলা হয় না; প্রয়োজনে Browsershot) |
P-day 2-এ সিদ্ধান্ত গেট: আসল Xprinter-এ বাংলা স্যাম্পল DomPDF, Browsershot ও ESC/POS raster দিয়ে চালান এবং প্রিন্ট ফলাফল দেখে ডিফল্ট বেছে নিন।

## 2. ডেটা মডেল (additive)

```
printers            id, store_id?, name, code, type(thermal80|thermal58|a4|label),
                    transport(server_queue|qz|browser), system_name (OS printer name),
                    paper_width_mm, printable_width_mm, dpi(203), chars_per_line(48|32),
                    supports_cut(bool), supports_drawer(bool), drawer_pin(0|1), codepage, is_default, active
print_profiles      id, store_id?, doc_type(receipt|invoice|quotation|packing_slip|label|purchase|statement),
                    printer_id, template_id, engine(auto|escpos|dompdf|browser), copies, auto_print(bool),
                    paper(JSON override), options(JSON)
print_templates     id, doc_type, name, engine, view (blade) OR layout(JSON for escpos), version, is_system, settings(JSON)
print_settings      (key/value in business_settings 'printing'): receipt options (below), POS behaviour
print_jobs          (existing) + printer_id, doc_type, documentable_type/id, engine, copies, attempts, payload_path,
                    requested_by, reprint_of_id, meta(JSON)
```
`config/printing.php` থেকে সিড করুন: প্রিন্টার "Xprinter XP-T361U" (thermal80, server_queue, 203 dpi, cut), এবং বর্তমান কাগজের সাইজসহ receipt/packing_slip/label-এর প্রোফাইল। `config/printing.php` শুধু ফলব্যাক ডিফল্ট হিসেবে থাকবে।

**রিসিপ্ট অপশন (`print_settings`-এ সংরক্ষিত):** স্টোরের নাম/লোগো/ঠিকানা/ফোন/BIN-VAT নম্বর, হেডার ও ফুটার লাইন (en/bn), দেখানোর অপশন: ইনভয়েস নম্বর + ইনভয়েস নম্বরের বারকোড/QR, তারিখ/সময়, ক্যাশিয়ার, গ্রাহকের নাম/ফোন, আইটেম SKU, প্রতি লাইনে ডিসকাউন্ট, ট্যাক্স ব্রেকডাউন, পেমেন্ট পদ্ধতি ও ফেরত (change), বাকি ব্যালেন্স, অর্জিত/ব্যালেন্স লয়ালটি, কুরিয়ার + ট্র্যাকিং, "ধন্যবাদ" টেক্সট, রিটার্ন পলিসি টেক্সট, রাউন্ডিং মোড, ফন্ট সাইজ (normal/large), ভাষা (`auto` = গ্রাহকের ভাষা, `bn`, `en`), কাগজ-সাশ্রয় (compact লাইন), কপির সংখ্যা, অটো-কাট, ক্যাশ বিক্রয়ে ড্রয়ার খোলা।

## 3. সেটিংস UI (Settings → Printing & POS)

ট্যাবসমূহ:
1. **Printers** — তালিকা/যোগ/সম্পাদনা; "Detect from QZ" (OS প্রিন্টারের তালিকা দেখায়) এবং "Detect from server" (Windows `Get-Printer` / `lpstat -p`); কাগজ ও প্রস্থ; টেস্ট বাটন: *Print test page*, *Open drawer*, *Print Bangla sample*, *Print barcode sample*।
2. **Documents** — প্রতি ডকুমেন্ট টাইপে: প্রিন্টার, টেমপ্লেট, ইঞ্জিন, কপি, অটো-প্রিন্ট; স্যাম্পল বা নির্বাচিত আসল ইনভয়েসসহ লাইভ **প্রিভিউ** (PDF/PNG)।
3. **Receipt layout** — উপরের অপশনগুলো লাইভ 80 mm প্রিভিউসহ, light/dark UI, সেকশন ড্র্যাগ করে পুনর্বিন্যাস (items → totals → payments → footer), যা টেমপ্লেট layout JSON-এ সংরক্ষিত হয়।
4. **POS behaviour** — বিক্রয় সম্পন্ন হলে অটো-প্রিন্ট রিসিপ্ট (ক্যাশ/যেকোনো), ক্যাশে অটো-ড্রয়ার খোলা, hold-এ প্রিন্ট? (না), শিপ হলে প্যাকিং স্লিপ প্রিন্ট, প্রিন্টের আগে জিজ্ঞাসা টগল, ডিফল্ট কপি, রিপ্রিন্টে কারণ আবশ্যক (পারমিশন `print.reprint`)।
5. **Job history** — স্ট্যাটাস, retry, reprint, এরর টেক্সটসহ প্রিন্ট জবসমূহ।
সব স্ট্রিং en/bn; পারমিশন `settings.printing`, `print.reprint`।

## 4. থার্মাল রিসিপ্ট ডিজাইন (80 mm, 203 dpi ≈ 576 dots; 72 mm প্রিন্টযোগ্য ≈ 48 অক্ষর)

সেকশনসমূহ (উপর→নিচ, প্রতিটি টগলযোগ্য): লোগো (raster, 1-bit dithered) · স্টোর ব্লক · শিরোনাম ("Invoice"/"Receipt") + ইনভয়েস নম্বর (+Code128 বারকোড) · তারিখ/ক্যাশিয়ার/গ্রাহক · আইটেম (নাম প্রস্থ অনুযায়ী wrap হয়; দ্বিতীয় লাইন `qty × unit = total`; ডিসকাউন্ট/ট্যাক্স ছোট লাইনে) · subtotal / discount / tax / delivery / **grand total** (ডাবল হাইট) · পেমেন্ট ও change/due · লয়ালটি · ফুটার + QR (ঐচ্ছিক: ইনভয়েস ট্র্যাকিং URL) · ফিড + কাট।
- `mike42/escpos-php` ব্যবহার করে ESC/POS বিল্ডার `ReceiptEscPos`; প্রস্থ প্রিন্টার সেটিংস থেকে; টাকার অঙ্ক সারিবদ্ধ করার জন্য কলাম লেআউট হেল্পার; 58 mm ভ্যারিয়েন্ট (32 অক্ষর)।
- বাংলা: একই লেআউট HTML হিসেবে রেন্ডার করুন (`prints/receipt/receipt.blade.php`, Noto Sans Bengali, 576 px প্রস্থ) → Browsershot স্ক্রিনশট → monochrome threshold → ESC/POS raster; রিপ্রিন্ট দ্রুত করতে কনটেন্ট হ্যাশ দিয়ে ক্যাশ করুন।
- ডাইনামিক উচ্চতা: ESC/POS অবিচ্ছিন্ন (উচ্চতার সমস্যা নেই)। DomPDF/Browsershot রিসিপ্ট PDF-এর জন্য: দুই-পাস রেন্ডার (প্রথম পাসে একটি লম্বা পেজ ও শেষ এলিমেন্টের অফসেট দিয়ে কনটেন্টের উচ্চতা মাপা হয়; দ্বিতীয় পাসে সঠিক `[0,0,226.77,height]` সেট করা হয়), ন্যূনতম 100 mm।

## 5. A4 ইনভয়েস / কোটেশন / স্টেটমেন্ট (DomPDF)

- `prints/documents/{invoice,quotation,purchase,credit-note,statement}.blade.php` Blade টেমপ্লেট, যা শেয়ার্ড partial ব্যবহার করে (header, party block, lines table, totals, bank/payment info, terms, footer); সেটিংস: লোগো, রং (tokens), কাগজ A4/A5, অরিয়েন্টেশন, দেখানো কলাম (SKU, discount, tax), ওয়াটারমার্ক (DRAFT/PAID/CANCELLED), স্বাক্ষর লাইন, শর্তাবলী টেক্সট (en/bn)।
- অপশন: `setPaper('a4')`, `dpi 150`, `isHtml5ParserEnabled`, `isRemoteEnabled=false` (ছবি বিদ্যমান `imgToDataUri` দিয়ে data-URI হিসেবে), `dompdf` ফন্ট ক্যাশের মাধ্যমে নিবন্ধিত ফন্ট: Inter (ল্যাটিন) + DejaVu ফলব্যাক; **বাংলা ডকুমেন্ট Browsershot-এর মাধ্যমে যাবে** (একই Blade ভিউ, `@media print`, Noto Sans Bengali) — টেমপ্লেট শেয়ার্ড; শুধু রেন্ডারার ভিন্ন (`PdfRenderer` ইন্টারফেস: `DompdfRenderer`, `ChromiumRenderer`)।
- আউটপুট: স্ট্রিম প্রিভিউ, ডাউনলোড, ইমেইল/WhatsApp সংযুক্তি (ফাইল `storage/app/documents/<yyyy>/<mm>/`-এর অধীনে রাখুন), সামঞ্জস্যপূর্ণ ফাইলের নাম `INV-<no>.pdf`।
- পারফরম্যান্স: বাল্ক PDF (zip) জব কিউতে দিন; স্ট্যাটিক অ্যাসেট ক্যাশ করুন; প্রতি বাল্কে সর্বোচ্চ 200 ডকুমেন্ট।
- বিদ্যমান `InvoicePrintPdfService` একটি পাতলা facade হবে যা `PdfRenderer` + টেমপ্লেট কল করবে, ফলে প্যাকেজিং-স্লিপ/লোগো/বারকোড লেবেল তাদের সাইজ (প্রিন্ট প্রোফাইল থেকে) বজায় রাখবে।

## 6. জব কিউ ও ট্রান্সপোর্ট

- `PrintManager::print()` সবসময় একটি `print_job` তৈরি করে (idempotency key = doc + type + printer + copy index; স্পষ্ট reprint `reprint_of_id` তৈরি করে)।
- **server_queue:** `PrintJob` → কিউড জব `ProcessPrintJob` → `DirectPrintService` (Sumatra/PowerShell/`lp` দিয়ে PDF) অথবা নতুন `RawPrintService`-এর মাধ্যমে **raw bytes** (Windows: `copy /b file \\localhost\<share>` বা PowerShell `RawPrinterHelper`; Linux: `lp -o raw`); স্ট্যাটাস আপডেট, backoff সহ ৩ বার চেষ্টা, এরর সংরক্ষণ।
- **qz:** সার্ভার একটি signed payload/bytes ফেরত দেয়; ব্রাউজার (`lib/qz`) সংরক্ষিত ম্যাপিং (printer code ↔ QZ নাম) ব্যবহার করে নির্বাচিত প্রিন্টারে প্রিন্ট করে; ফলাফল `POST /print-jobs/{id}/result`-এ ফেরত জানানো হয়।
- **browser:** PDF প্রিভিউ/প্রিন্ট ডায়ালগ খুলুন (ফলব্যাক)।
- প্রিন্টার হেলথ: প্রতি ৫ মিনিটে heartbeat (`Get-Printer`/`lpstat`) → ড্যাশবোর্ড ব্যাজ "Printer offline"।
- মোবাইল: স্টাফ অ্যাপ server_queue প্রিন্ট ট্রিগার করে (`POST /api/mobile/print`, doc + printer সহ); পরবর্তীতে ঐচ্ছিক: একই বাইট বিল্ডার আউটপুট এন্ডপয়েন্ট (`GET …/receipt.bin`) ব্যবহার করে অ্যাপ থেকে Bluetooth ESC/POS।

## 7. POS ইন্টিগ্রেশন

- বিক্রয় সম্পন্ন (D80 POS, এবং সাধারণ বিক্রয় ফর্মের "Save & Print") → কমিটের পরে ইভেন্ট `SaleCompleted`-এর মাধ্যমে `PrintManager::print(receipt)`; পেমেন্ট পদ্ধতি ক্যাশ + প্রিন্টার ড্রয়ার সমর্থন করলে → ESC/POS ড্রয়ার পালস (`ESC p 0 25 250`)।
- Hold/resume প্রিন্ট করে না; return/refund একটি **ক্রেডিট নোট রিসিপ্ট** প্রিন্ট করে; শিপমেন্ট বুক হলে → প্যাকিং স্লিপ অটো-প্রিন্ট সেটিং; দিনশেষে রেজিস্টার ক্লোজ → থার্মালে Z-রিপোর্ট (পেমেন্ট পদ্ধতি অনুযায়ী বিক্রয়, সংখ্যা, শুরু/শেষ ক্যাশ)।
- ইনভয়েস Action ড্রপডাউনে বাটন: Print receipt · Print A4 · Packing slip · Labels · Reprint (কারণসহ) — সবই একটি `PrintMenu.vue` কম্পোনেন্টের মাধ্যমে।

## 8. টেস্টিং

- ইউনিট: `ReceiptEscPos` golden-byte টেস্ট (58/80 mm, লম্বা নাম, ৬০ লাইন, ডিসকাউন্ট/ট্যাক্স, লয়ালটির ফিক্সচার), কলাম wrapping, টাকার অঙ্ক সারিবদ্ধকরণ, ড্রয়ার/কাট কমান্ড।
- ফিচার: `PrintManager` প্রোফাইল থেকে printer/template/engine নির্ধারণ করে; ডিফল্টে ফেইলওভার; ট্রান্সপোর্ট ব্যর্থ হলে → failed জব, বিক্রয় অক্ষত; idempotency; পারমিশন চেক; সেটিংস ভ্যালিডেশন।
- রেন্ডার: রিসিপ্ট (en/bn) ও A4 ইনভয়েস (en/bn)-এর golden PNG টলারেন্সসহ তুলনা; DomPDF ল্যাটিন ইনভয়েস PDF হিসেবে পার্স হয় (পেজ সংখ্যা/সাইজ assert); Browsershot টেস্ট শুধু Chromium থাকলে চলে (না থাকলে নোটসহ skip)।
- ম্যানুয়াল (রিপোতে চেকলিস্ট): আসল Xprinter 80 mm-এ প্রিন্ট: ইংরেজি, বাংলা, ৬০-লাইন, `BarcodeScanner` দিয়ে স্ক্যানযোগ্য বারকোড, কাটের অবস্থান, ড্রয়ার কিক, অফলাইন প্রিন্টার, QZ পাথ, মোবাইল-ট্রিগারড প্রিন্ট।

## 9. P-day পরিকল্পনা

| P-day | নির্ভরতা | কাজ | যাচাই |
|---|---|---|---|
| P1 | D7 | মাইগ্রেশন: `printers, print_profiles, print_templates`, `print_jobs` সম্প্রসারণ; মডেল; `config/printing.php` থেকে সিড; config ফলব্যাকসহ `PrintSettings` accessor | বিদ্যমান প্রিন্ট বাটন অপরিবর্তিত; সিড ডিফল্ট প্রিন্টার + প্রোফাইল তৈরি করে |
| P2 | — | **বাংলা স্পাইক**: আসল প্রিন্টারে একই বাংলা স্যাম্পল DomPDF, Browsershot PNG→ESC/POS raster, QZ HTML-pixel দিয়ে প্রিন্ট করুন; ফলাফল `docs/plans/printing-bangla-spike.md`-এ লিখুন; ডিফল্ট নির্বাচন করুন | ছবি/নোটসহ সিদ্ধান্ত লিপিবদ্ধ |
| P3 | P1 | `PrintManager`, `PrintProfile` resolver, ইঞ্জিন ইন্টারফেস; `InvoicePrintPdfService`-কে DomPDF ইঞ্জিন হিসেবে wrap করুন; `PdfRenderer` ইন্টারফেস (+ `DompdfRenderer`) | প্যাকিং স্লিপ/লোগো/combined এখনও পুরোনো বাটনে ম্যানেজারের মাধ্যমে প্রিন্ট হয় |
| P4 | P3 | `ProcessPrintJob` কিউ জব, retry/backoff, `RawPrintService`, প্রিন্টার হেলথ চেক; পুরোনো রুট ম্যানেজারে ডেলিগেট করে | ব্যর্থ প্রিন্ট → failed জব → retry সফল; বিক্রয় প্রভাবিত নয় |
| P5 | P2–P3 | `ReceiptEscPos` বিল্ডার (80/58), সেটিংস অপশন, golden-byte টেস্ট, ড্রয়ার + কাট; ESC/POS-এ ল্যাটিন রিসিপ্ট | Xprinter-এ বারকোড ও কাটসহ রিসিপ্ট প্রিন্ট হয়েছে |
| P6 | P2, P5 | বাংলা রিসিপ্ট পাথ (Blade → Chromium → raster → ESC/POS) + ক্যাশ; ফন্ট বান্ডেল (Noto Sans Bengali) | বাংলা রিসিপ্ট সঠিকভাবে প্রিন্ট হয় (ভিজ্যুয়াল চেক) |
| P7 | D41–46 | `invoice_items` স্ন্যাপশট (ট্যাক্স/ডিসকাউন্ট/পেমেন্ট/লয়ালটি) থেকে Receipt/Invoice ডেটা ম্যাপার; পুরোনো ইনভয়েস পার্স করা টেক্সটে ফলব্যাক করে | একই ইনভয়েস স্ক্রিন, PDF ও থার্মালে একই সংখ্যা দেখায় |
| P8 | P4 | সেটিংস UI: Printers ট্যাব (detect, test print/drawer/Bangla/barcode), Documents ট্যাব (প্রোফাইল + প্রিভিউ) | UI-তে প্রিন্টার বদলালে পরের প্রিন্ট সেটি ব্যবহার করে |
| P9 | P8 | Receipt layout ট্যাব (অপশন + লাইভ প্রিভিউ), POS behaviour ট্যাব, Job history ট্যাব (কারণসহ retry/reprint); পুরোনো প্রিন্টার প্যানেলের পুনরাবৃত্তি সরানো | অপশন টগল করলে প্রিভিউ ও আউটপুট বদলায় |
| P10 | D52 | শেয়ার্ড partial, ওয়াটারমার্ক, শর্তাবলী, en/bn সহ A4 টেমপ্লেট (invoice, quotation, purchase, credit note, statements); বাংলার জন্য `ChromiumRenderer`; বাল্ক zip জব | A4 ইনভয়েস en ও bn-এ একই সংখ্যা; PDF ডাউনলোড/ইমেইল হয় |
| P11 | D80 | POS অটো-প্রিন্ট, ক্যাশে ড্রয়ার, ক্রেডিট-নোট রিসিপ্ট, Z-রিপোর্ট, `SaleCompleted` লিসেনার | POS বিক্রয় প্রিন্ট হয় + ড্রয়ার খোলে, একবারই |
| P12 | D53, M-days | মোবাইল `POST /api/mobile/print`, অ্যাপে প্রিন্ট বাটন, QZ পাথ report-back এন্ডপয়েন্ট | ফোন থেকে দোকানের প্রিন্টারে প্রিন্ট |
| P13 | — | ডকস: অপারেটর গাইড (প্রিন্টার সেটআপ, QZ সার্টিফিকেট, SumatraPDF, Chromium ইনস্টল), ট্রাবলশুটিং; Docker নোট (ইমেজে Chromium + ফন্ট; কন্টেইনার থেকে প্রিন্টিংয়ে হোস্ট/IPP/CUPS লাগে) | গাইড রিভিউ করা হয়েছে |

## 10. ডিপ্লয়মেন্ট নোট

- **Windows দোকানের PC (বর্তমান):** SumatraPDF আছে, প্রিন্টার নামে শেয়ার করা; raw প্রিন্টিংয়ের জন্য প্রিন্টার শেয়ার করা থাকতে হবে (`\\localhost\Xprinter`) — P13-এ নথিবদ্ধ। PHP ও প্রিন্টার একই PC-তে রাখুন, অথবা সার্ভার দূরে থাকলে ক্যাশিয়ার ব্রাউজার থেকে QZ Tray ব্যবহার করুন (প্রোডাকশন `vamiro.shop` — সার্ভার দোকানের USB প্রিন্টারে পৌঁছাতে পারে না, তাই **প্রোডাকশনের আসল পথ QZ বা লোকাল প্রিন্ট এজেন্ট**; server_queue অন-প্রেমের জন্য)।
- **Docker/Linux:** Browsershot-এর জন্য ইমেজে `chromium` + `fonts-noto` (Bengali) ইনস্টল করুন; CUPS/IPP শুধু প্রিন্টার নেটওয়ার্ক-সংযুক্ত হলে।
- পরবর্তীতে ঐচ্ছিক: একটি ছোট লোকাল **প্রিন্ট এজেন্ট** (Node/PHP) যা `print_jobs` পোল করে (long-poll), যাতে দূরবর্তী সার্ভার QZ লাইসেন্সিং প্রম্পট ছাড়াই দোকানের প্রিন্টারে প্রিন্ট করতে পারে।

## 11. অনুরোধের বিপরীতে স্ব-রিভিউ

| অনুরোধ | যেখানে কভার করা হয়েছে |
|---|---|
| থার্মাল POS প্রিন্টারে ইনভয়েস প্রিন্টিং | §4, §6, §7, P5–P6, P11 |
| POS সেটিংস | §3 (Printers, Documents, Receipt layout, POS behaviour), P8–P9 |
| DomPDF দিয়ে ইনভয়েস তৈরি | §5, §1 টেবিল, P3, P10 |
| বাংলার সঠিকতা (DomPDF সীমাবদ্ধতা) | §1, §4, P2, P6, P10, Review Focus |
| নতুন বিক্রয়/POS/ইনভয়েস আইটেম ও ট্যাক্স/লয়ালটির সাথে কাজ করে | P7, §2 রিসিপ্ট অপশন |
| মোবাইল প্রিন্টিং, মাল্টি-স্টোর প্রস্তুতি | §6, §2 `store_id`, P12 |
| বিদ্যমান সেটআপ সংরক্ষিত | Global Constraints, P1 সিড, P3–P4 |
