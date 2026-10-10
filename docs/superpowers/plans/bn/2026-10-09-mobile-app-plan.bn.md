# মোবাইল অ্যাপ (Expo) — ERP v3 পরিবর্তন পরিকল্পনা

> **এজেন্টিক ওয়ার্কারদের জন্য:** আবশ্যক সাব-স্কিল: superpowers:subagent-driven-development (প্রস্তাবিত) অথবা superpowers:executing-plans ব্যবহার করুন। ধাপগুলোতে চেকবক্স (`- [ ]`) সিনট্যাক্স ব্যবহার করা হয়েছে। "M-days" হলো মোবাইলের কর্মদিবস; প্রতিটি M-day যে ওয়েব/ব্যাকএন্ড Day-এর উপর নির্ভরশীল, তার সাথে যুক্ত (`D<n>` = `2026-10-09-erp-v3-day-by-day.md`-এর Day n)।

**লক্ষ্য:** স্টাফ মোবাইল অ্যাপ (`mobile/`)-কে ERP v3-এর সমতুল্য করা — স্ক্যান-ফার্স্ট পণ্য অনুসন্ধান/এন্ট্রি, স্টক নিয়মসহ সেল কোটেশন ও বিক্রয়, ডিপোজিটসহ প্রি-অর্ডার, ক্রয়/রিসিভিং, ইনভেন্টরি স্টক কাউন্ট, কাস্টমার ও লয়্যালটি, নতুন ডিজাইনের ড্যাশবোর্ড — লাইট/ডার্ক এবং English/বাংলা উভয়ে।

**আর্কিটেকচার:** একক-প্যাকেজ Expo অ্যাপ বজায় থাকবে, তবে ১,৮২৯ লাইনের `HomeScreen.tsx`-কে একটি ছোট নেভিগেটরসহ মডিউল-ভিত্তিক স্ক্রিনে ভাগ করা হবে। সব ডেটা আসবে ভার্সনযুক্ত মোবাইল API (`/api/mobile`, হেডার `X-Api-Version: 2`) থেকে; সব বিজনেস রুল সার্ভারে থাকবে (মোবাইল শুধু প্রিভিউ দেখাবে)। স্ক্যানার = `expo-camera` `CameraView`, যা ওয়েব কম্পোনেন্টের অনুরূপ দুটি শেয়ার্ড ইনপুটের (`ScanInput`, `ProductSelect`) পেছনে থাকবে।

**টেক স্ট্যাক:** Expo SDK 54, React Native 0.81, TypeScript, `expo-camera`, `expo-localization`, `i18next` + `react-i18next`, `@react-navigation` (native-stack + bottom-tabs), `@tanstack/react-query`, `expo-haptics`, `expo-av`/`expo-audio` (বিপ শব্দ), `@react-native-async-storage/async-storage` (ইতিমধ্যে ব্যবহৃত), `expo-secure-store` (টোকেন), নেভিগেশনের প্রয়োজনমতো `react-native-gesture-handler`/`reanimated`।

**স্পেক:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md` · **ব্যাকএন্ড:** `2026-10-09-backend-architecture.md` §4 · **ওয়েব UI:** `2026-10-09-ui-design-system.md`

## বর্তমান অবস্থা (রিপো থেকে)

- Expo 54 / RN 0.81, বান্ডল আইডি `com.vamiro.mobile`, `apiBaseUrl` আসে `app.json` extra থেকে; বিল্ড হয় EAS দিয়ে (`mobile/app-release.aab` কমিট করা আছে)।
- ফাইল: `src/{api.ts, AuthContext.tsx, theme.tsx, Toast.tsx, components.tsx, types.ts, config.ts}` এবং **দুটি স্ক্রিন**: `LoginScreen.tsx`, `HomeScreen.tsx` (সব মডিউল এর ভেতরেই: ড্যাশবোর্ড, কাস্টমার, অর্ডার নোট, ইনভয়েস, পণ্য, ইমপোর্ট, সেটিংস; ট্যাব স্টেট `useState` দিয়ে, কোনো নেভিগেশন লাইব্রেরি নেই)।
- থিমে ইতিমধ্যে `system|light|dark` আছে (`theme.tsx`, AsyncStorage)। **i18n নেই, ক্যামেরা/স্ক্যানার নেই, লিস্ট ভার্চুয়ালাইজেশন লাইব্রেরি নেই, কোয়েরি ক্যাশ নেই।**
- সার্ভার রুট: `routes/api.php`-এ `mobile` গ্রুপ, `mobile.auth` মিডলওয়্যারসহ।

## গ্লোবাল সীমাবদ্ধতা

- আগে ন্যূনতম আচরণগত সমতা: অ্যাপ আজ যা করে, তার বিকল্প রিলিজ না হওয়া পর্যন্ত কিছুই সরানো হবে না (সেল কোটেশন রিলিজ না হওয়া পর্যন্ত Order Notes স্ক্রিন থাকবে, তারপর একই ডেটাসহ নাম বদলানো হবে)।
- প্রতিটি ব্যাকএন্ড Day শেষ না হওয়া পর্যন্ত অ্যাপকে **বর্তমান** ব্যাকএন্ডের সাথে কাজ করতে হবে: প্রতিটি নতুন স্ক্রিন `GET /api/mobile/me` থেকে ফেরত আসা সার্ভার-চালিত `features` অবজেক্টের (যেমন `{ preorder: true, quotations: true, stockCount: true }`) পেছনে থাকবে; কী না থাকলে = লুকানো।
- মাঠে থাকা পুরনো অ্যাপ ভার্সনগুলো কাজ করতে থাকবে: ব্যাকএন্ড v1 পেলোড সমর্থন করবে (ব্যাকএন্ড পরিকল্পনা §4)।
- স্ক্যানার সর্বত্র ঐচ্ছিক: প্রতিটি পণ্য/বারকোড ফিল্ডে টাইপ করা, বেছে নেওয়া এবং ব্লুটুথ স্ক্যানারও (keyboard wedge) চলবে।
- লাইট/ডার্ক এবং `en`/`bn`; ন্যূনতম টাচ টার্গেট 44dp; স্ক্রিনে কোনো হার্ড-কোডেড স্ট্রিং নয় (`t('…')`); বাংলার জন্য `lineHeight ≥ 1.6×fontSize`।
- ক্যামেরা পারমিশন শুধু স্ক্যানার খোলার সময় চাওয়া হবে, স্পষ্ট ব্যাখ্যামূলক স্ট্রিংসহ (Android `CAMERA`, iOS `NSCameraUsageDescription` — `app.json`-এ)।
- বান্ডলে কোনো সিক্রেট নয়; টোকেন থাকবে `expo-secure-store`-এ; শুধু HTTPS।

## রিভিউ ফোকাস

- স্ক্রিন ছাড়ার পরও / অ্যাপ ব্যাকগ্রাউন্ডে গেলে ক্যামেরা চালু থেকে যাওয়া (অবশ্যই বন্ধ হতে হবে; ব্যাটারি ও প্রাইভেসি)।
- একই বারকোড প্রতি সেকেন্ডে বহুবার রিপোর্ট হলে → একটিমাত্র স্ক্যান গ্রহণ (dedupe উইন্ডো) এবং কোনো ডুপ্লিকেট লাইন নয়।
- বিক্রয়ে অজানা বারকোড (পাওয়া যায়নি / স্টক শূন্য → কারণসহ ব্লকড) বনাম ক্রয়/প্রি-অর্ডারে (পণ্য তৈরির অফার)।
- সেল/পেমেন্ট সেভ করার সময় অস্থির নেটওয়ার্ক: রিট্রাইয়ে ডুপ্লিকেট ডকুমেন্ট নয় (idempotency key), স্পষ্ট ব্যর্থ অবস্থা ও রিট্রাই।
- ট্যাব বার/বাটনে বাংলা টেক্সট ওভারফ্লো; ডার্ক মোডে কনট্রাস্ট; বড় ফন্ট অ্যাক্সেসিবিলিটি সেটিংস।
- নেস্টেড স্ক্রিন ও স্ক্যানার মডাল থেকে Android ব্যাক বাটন/জেসচার।
- লো-এন্ড Android: হাজার হাজার পণ্যের লিস্ট অবশ্যই ভার্চুয়ালাইজড হতে হবে এবং সার্ভার-সাইডে সার্চ হতে হবে।

---

## 1. টার্গেট স্ট্রাকচার

```
mobile/src/
  app/                    navigation (RootNavigator, tabs, stacks, linking)
  api/                    client.ts (X-Api-Version, idempotency key, token), endpoints per module, queryClient.ts
  i18n/                   index.ts, locales/{en,bn}/*.json
  theme/                  tokens.ts (light/dark), useTheme, density
  components/             Button, Card, Input, Select, Sheet, ListRow, StatusBadge, Money, EmptyState, Skeleton, ConfirmSheet, Toast
  components/inputs/      ScanInput.tsx, ProductSelect.tsx, QtyStepper.tsx, CostField.tsx
  features/
    dashboard/ sales/ quotations/ preorders/ purchases/ inventory/ customers/ products/ settings/
      screens/*.tsx  hooks/*.ts  components/*.tsx
  lib/barcode.ts          (copy of web lib: checksum, UPC-E, normalize, readOk)
  lib/format.ts           money/date/number via Intl (Hermes Intl) with bn-BD
```
`HomeScreen.tsx` থেকে কোড মডিউল-বাই-মডিউল সরানো হবে (strangler পদ্ধতি): প্রতিটি M-day একটি মডিউলকে `features/<x>/`-এ বের করে নেভিগেটরে রেজিস্টার করবে; `HomeScreen` ছোট হতে হতে মুছে ফেলা হবে (M-day 8)।

## 2. নেভিগেশন (ওয়েব সাইডবারের অনুরূপ, থাম্ব-ফ্রেন্ডলি)

বটম ট্যাব (৫টি): **Home · Sales · Scan (মাঝখানে FAB) · Inventory · More**।
- **Sales** স্ট্যাক: Sale Quotations · Sales/Invoices · Pre-orders · (Returns পরে)। উপরে সেগমেন্টেড কন্ট্রোল, "+" চাপলে তৈরির স্ক্রিন খোলে।
- **Scan** FAB: *গ্লোবাল কুইক স্ক্যান* শিট খোলে → রেজাল্ট কার্ড (পণ্য, মূল্য, মজুদ, `cost.view` থাকলে সর্বশেষ কস্ট) এবং অ্যাকশনসমূহ: *Add to current sale*, *Add to purchase*, *Add to stock count*, *View product*।
- **Inventory** স্ট্যাক: Stock overview · Stock count · Movements · Low stock।
- **More** স্ট্যাক: Customers · Products · Purchases · Purchase Quotations · Suppliers · Demand pool · Reports (lite) · Settings (Theme, Language, Printer, Account)।
ট্যাব/আইটেম সার্ভারের `features` এবং ব্যবহারকারীর পারমিশন অনুযায়ী লুকানো থাকবে (`/me` থেকে `permissions[]` ফেরত আসে)। ডিপ লিংক: `vamiro://invoice/123`, `vamiro://scan` (নোটিফিকেশন ট্যাপ)।

## 3. স্ক্যানার (দুটি ইনপুট)

**ইঞ্জিন:** `expo-camera` `CameraView`, সাথে `barcodeScannerSettings={{ barcodeTypes: ['ean13','ean8','upc_a','upc_e','code128','code39','code93','itf14','codabar','qr','datamatrix','pdf417'] }}`, `onBarcodeScanned`, `enableTorch`, `zoom`, `facing`, এবং `autofocus` দিয়ে ট্যাপ-টু-ফোকাস। নেটিভ ডিকোডিং দ্রুত; ওয়েবের wasm worker এখানে অপ্রয়োজনীয়।
**পোর্ট করা লজিক (`lib/barcode.ts`, ওয়েবের হুবহু একই):** GTIN চেক-ডিজিট যাচাই, UPC-E→UPC-A, শুরুতে শূন্যযুক্ত EAN-13→UPC-A নরমালাইজ, "strong" ফরম্যাট প্রথম রিডেই গ্রহণ, weak ফরম্যাট (code39/codabar/itf)-এ ৪ সেকেন্ডের মধ্যে দুটি অভিন্ন রিড দরকার।
**স্ক্যান সেশন:** একই মান ১.৫ সেকেন্ড (continuous) / ৩ সেকেন্ড (single) পর্যন্ত dedupe; হ্যাপটিক (`expo-haptics`) + ছোট বিপ; সবুজ ফ্ল্যাশ; কাউন্টার + সর্বশেষ কোড; **Done** বাটন; টর্চ + জুম স্লাইডার + ক্যামেরা ফ্লিপ; blur/ব্যাকগ্রাউন্ডে বন্ধ হয় (`useIsFocused`, `AppState`); Android ব্যাক চাপলে স্ক্যানার বন্ধ হয়।

```tsx
// src/components/inputs/ScanInput.tsx  (contract)
type Props = {
  value: string; onChangeText: (v: string) => void;
  onScanned?: (code: string) => void;      // also fires for Bluetooth-wedge Enter
  continuous?: boolean; placeholder?: string; label?: string; generate?: boolean;
};
// Text field + scan icon inside; typing always works; Enter (wedge) → onScanned(value).
```
```tsx
// src/components/inputs/ProductSelect.tsx  (contract)
type Props = {
  mode: 'sale' | 'purchase' | 'preorder' | 'count' | 'any';
  onSelect: (variant: LookupVariant) => void;
  continuousScan?: boolean;
  allowCreate?: boolean;                   // purchase/preorder: "Create product with this barcode"
};
// Search box (debounced 250ms → GET /products/lookup?q=) + results list (image, name, variant, price|last cost, available)
// + scan button (→ GET /products/lookup?code= exact). sale mode: rows with available<=0 disabled "Out of stock".
```
নিয়ম: **কোনো স্ক্রিন নিজস্ব পণ্য সার্চ বা বারকোড টেক্সট ফিল্ড রেন্ডার করবে না** — শুধু এই দুটি ব্যবহার হবে (ওয়েবের মতোই নিয়ম)। এটি Invoices/Imports/Products মডিউলের বর্তমান পণ্য সার্চের স্থান নেবে।

টেস্ট (Jest + RNTL): ওয়েব ভেক্টরের সাথে normalize/check-digit সমতা (শেয়ার্ড ফিক্সচার JSON: `fixtures/barcodes.json`, Vitest ও Jest উভয়ে ব্যবহৃত), dedupe উইন্ডো, weak-ফরম্যাটের ডাবল রিড, আনমাউন্টে স্ক্যানার ক্যামেরা বন্ধ করে (`CameraView` মক)।

## 4. মডিউল পরিবর্তন

| মডিউল | পরিবর্তন | ব্যাকএন্ড নির্ভরতা |
|---|---|---|
| Dashboard | নতুন KPI কার্ড (রেভিনিউ, অর্ডার, মুনাফা, ক্যাশ, স্টক ভ্যালু, জমা থাকা ডিপোজিট), রেঞ্জ সুইচ, সময়কাল তুলনা, স্পার্কলাইন (`react-native-svg`), অ্যাকশন লিস্ট (কম স্টক, বকেয়া, শিপ করার, প্রস্তুত প্রি-অর্ডার), পুল-টু-রিফ্রেশ, স্কেলিটন | D78–79 (তার আগে: বিদ্যমান পরিসংখ্যান ম্যাপ করা) |
| Products | ভ্যারিয়েন্ট-সচেতন লিস্ট/ডিটেইল (অপশন, প্রাইস লিস্ট, গুদামভিত্তিক স্টক, অনুমতি থাকলে সর্বশেষ কস্ট, কস্ট হিস্ট্রি), মূল্য সম্পাদনা (পারমিশন), বারকোড ফিল্ড `ScanInput` + generate ব্যবহার করবে, ছবি আপলোড | D17–25 |
| Sale quotations (Order Notes-এর স্থলে) | লিস্ট, তৈরি (কাস্টমার, `ProductSelect mode=sale` দিয়ে লাইন), PDF/WhatsApp শেয়ার, **Convert to sale** | D47 |
| Sales / Invoices | লাইনসহ তৈরি, ট্যাক্স এডিটর, ডিসকাউন্ট, পেমেন্ট (স্প্লিট), সার্ভার প্রিভিউ এন্ডপয়েন্ট `POST /sales/preview` থেকে মোট হিসাব; স্টক-ব্লকড UX; অ্যাকশন মেনু (Move to fulfillment, Ship → কুরিয়ার বাছাই শিট, Delivered, Return, কারণসহ Cancel); শিপমেন্ট ও ট্র্যাকিং; পুরনো ইনভয়েসে টেক্সট আইটেম দেখায় | D45–53 |
| Pre-orders | তৈরি (সেল ফর্মে টগল), ইনলাইন নতুন পণ্যের মিনি-ফর্ম, ডিপোজিট এন্ট্রি, স্ট্যাটাস স্টেপার, রিফান্ড অপশনসহ বাতিল (refund/credit/transfer), অ্যালোকেশন ভিউ | D58–64 |
| Purchases | `ProductSelect mode=purchase` + `CostField` দিয়ে লিস্ট/তৈরি (সর্বশেষ কস্ট শুধু-পঠনযোগ্য, বিদ্যমান/নতুন বেছে নেওয়া), রিসিভ (পূর্ণ/আংশিক) স্ক্যান-টু-রিসিভসহ (স্ক্যানে রিসিভড পরিমাণ বাড়ে), পেমেন্ট | D34–36 |
| Purchase quotations | স্ট্যাটাস দেখা/গ্রহণ, ডিমান্ড থেকে তৈরি (লাইট) | D39–41 |
| Imports (AI) | থাকবে; Purchases-এর একটি ট্যাব হবে; SKU ফিল্ড `ScanInput` ব্যবহার করবে | D32 |
| Inventory | স্টক ওভারভিউ (সার্চ/স্ক্যান), **Stock count** (continuous স্ক্যানে গণনা বাড়ে; ম্যানুয়াল এডিট; stock take হিসেবে সাবমিট; AsyncStorage-এ অফলাইন-সহনশীল ড্রাফট), ভ্যারিয়েন্টভিত্তিক মুভমেন্ট, কম-স্টক লিস্ট → "create purchase" | D13–16 |
| Customers | গ্রুপ, ক্রেডিট/বকেয়া, লেজার, লয়্যালটি পয়েন্ট, দ্রুত পেমেন্ট সংগ্রহ, WhatsApp রিমাইন্ডার | D54, 69–72 |
| Demand pool | পড়া + নির্বাচন → purchase quotation তৈরি | D60 |
| Settings | থিম (system/light/dark – আছে), **Language** (EN/বাংলা, `POST /locale` দিয়ে `users.locale`-এ এবং লোকালে সংরক্ষিত), প্রিন্টার (QZ/print jobs আছে), ডেনসিটি, স্ক্যানার পছন্দ (বিপ/হ্যাপটিক/continuous ডিফল্ট), অ্যাপ ভার্সন ও আপডেট চেক | D4 |
| Auth | টোকেন SecureStore-এ, `/me` থেকে features+permissions, সেশন মেয়াদ শেষ হওয়ার হ্যান্ডলিং | D10 |

## 5. আন্তর্জাতিকীকরণ (i18n) ও থিমিং

- `i18next` + `react-i18next`; `expo-localization` দিয়ে শনাক্ত, ব্যবহারকারীর সেটিং অগ্রাধিকার পায়, AsyncStorage-এ সংরক্ষিত + সার্ভারে সিঙ্ক। নেমস্পেস ওয়েবের মতো (`common, nav, dashboard, sales, purchase, inventory, products, customers, settings`)। যেখানে স্ট্রিং মেলে সেখানে ওয়েবের **একই en/bn JSON কী** পুনরায় ব্যবহার করুন (শেয়ার্ড `i18n-keys.md` কনভেনশন; CI স্ক্রিপ্ট `scripts/i18n-check.js` en/bn সমতা তুলনা করে)।
- ফন্ট: `expo-font` দিয়ে Noto Sans Bengali + Inter বান্ডল (এটি ইতিমধ্যে ডিপেন্ডেন্সি)। অর্থ/তারিখ `Intl` (`bn-BD`) দিয়ে ফরম্যাট; Hermes Intl-এ লোকেল ডেটা না থাকলে ম্যানুয়াল ফরম্যাটারে ফলব্যাক (আসল লো-এন্ড ডিভাইসে আগেভাগে টেস্ট করুন — M-day 2)।
- থিম: বিদ্যমান `theme.tsx` টোকেনগুলোকে ওয়েব প্যালেটে (indigo অ্যাকসেন্ট, zinc নিউট্রাল, সেমান্টিক রং) উভয় মোডের জন্য প্রসারিত করুন; `useTheme().tokens` যোগ করুন; `system|light|dark` বজায় রাখুন; স্ট্যাটাস বার সিঙ্ক; চার্টের রং টোকেন থেকে।

## 6. নেটওয়ার্কিং, অফলাইন, নিরাপত্তা

- `api/client.ts`: base URL `app.json` extra থেকে, `Authorization`, `X-Api-Version: 2`, ডকুমেন্ট-তৈরিকারী POST-এ `Idempotency-Key` (uuid), ১৫ সেকেন্ড টাইমআউট, টাইপড এরর `{message, code, errors}`; 401 → সাইন আউট।
- React Query: ক্যাশিং, রিট্রাই (শুধু GET), মিউটেশনের পর ইনভ্যালিডেশন, অর্থ/স্টকের ক্ষেত্রে অপটিমিস্টিক UI এড়ানো।
- অফলাইন: পণ্য লুকআপের জন্য শুধু-পঠনযোগ্য ক্যাশ (সর্বশেষ ৫০০ সার্চ) এবং **শুধু stock-count ড্রাফটের জন্য লোকাল কিউ**; সেল/পেমেন্টে সংযোগ লাগবে (স্টক রুল সার্ভার-সাইডে)। অফলাইনে স্পষ্ট ব্যানার।
- নিরাপত্তা: টোকেনের জন্য SecureStore; স্ক্রিনশট ব্লক করা হবে না; লগে কোনো PII নয়; certificate pinning আবশ্যক নয়।

## 7. দিনভিত্তিক পরিকল্পনা (M-days)

| M-day | নির্ভর করে | কাজ | যাচাই |
|---|---|---|---|
| M1 | — | ডিপেন্ডেন্সি যোগ (`expo-camera`, navigation, react-query, i18next, expo-localization, expo-secure-store, expo-haptics, svg); `app.json`-এ ক্যামেরা পারমিশন স্ট্রিং; EAS dev build; ব্রাঞ্চ `mobile-v3` | অ্যাপ dev client-এ বুট হয়; ক্যামেরা পারমিশন প্রম্পট কাজ করে |
| M2 | D4 | `i18n/` সেটআপ, ফন্ট, `format.ts`; nav/auth/settings অনুবাদ; Language সুইচ; নতুন প্যালেটের জন্য টোকেন; লো-এন্ড ডিভাইসে বাংলা + Intl টেস্ট | EN↔বাংলা সুইচ টিকে থাকে; বাংলা কাটা পড়ে না |
| M3 | — | `api/` ক্লায়েন্ট নতুন করে লেখা (ভার্সন হেডার, idempotency, SecureStore, `/me` features/permissions); React Query প্রোভাইডার; এরর টোস্ট ম্যাপিং | বর্তমান ব্যাকএন্ডে লগইন কাজ করে; পুরনো এন্ডপয়েন্ট এখনও ব্যবহৃত |
| M4 | D15 | `lib/barcode.ts` + শেয়ার্ড ফিক্সচার + টেস্ট; `ScanInput`, স্ক্যানার স্ক্রিন/শিট (টর্চ, জুম, ফ্লিপ, dedupe, হ্যাপটিক/বিপ, লাইফসাইকেলে বন্ধ) | EAN-13 নির্ভরযোগ্যভাবে স্ক্যান হয়; blur-এ ক্যামেরা বন্ধ হয় |
| M5 | D15 | `ProductSelect` + `/products/lookup` হুক; গ্লোবাল Scan FAB রেজাল্ট কার্ড; ব্লুটুথ wedge হ্যান্ডলিং | টাইপ, বাছাই ও স্ক্যান — সবই একই ভ্যারিয়েন্ট ফেরত দেয় |
| M6 | — | নেভিগেটর (ট্যাব + স্ট্যাক) ও কম্পোনেন্ট কিট; `HomeScreen` থেকে **Dashboard** বের করে `features/dashboard`-এ নেওয়া, নতুন কার্ডসহ (বিদ্যমান ডেটা) | Dashboard সমতা + নতুন ডিজাইন, লাইট/ডার্ক |
| M7 | — | Customers + Products + Settings মডিউল বের করা; বারকোড/SKU ফিল্ড → `ScanInput`; পণ্য সার্চ → `ProductSelect` | বর্তমান অ্যাপের তুলনায় কোনো রিগ্রেশন নেই |
| M8 | — | Invoices + Order Notes + Imports বের করা; `HomeScreen.tsx` মুছে ফেলা; **v-next beta** রিলিজ (EAS internal) | সব পুরনো ফিচার নতুন স্ট্রাকচারে আছে |
| M9 | D34–36 | Purchases (লিস্ট/তৈরি/রিসিভ/পেমেন্ট), `CostField`, স্ক্যান-টু-রিসিভ | স্ক্যান করে একটি টেস্ট ক্রয় রিসিভ করা যায় |
| M10 | D13–16 | Inventory: স্টক ওভারভিউ, **Stock count** (continuous স্ক্যান, ড্রাফট, সাবমিট), মুভমেন্ট | স্ক্যান করে ৫টি আইটেম গণনা, সার্ভারে প্রয়োগ |
| M11 | D45–46 | লাইনসহ Sales তৈরি, সার্ভার টোটাল প্রিভিউ, পেমেন্ট, স্টক-ব্লকড UX | স্টকে থাকা আইটেম বিক্রি হয়; শূন্য-স্টক বার্তাসহ ব্লকড |
| M12 | D47 | Sale quotations (Order Notes-এর নাম বদল), সেলে রূপান্তর, শেয়ার | কোটেশন রূপান্তর করা যায়; স্টক রিজার্ভ হয় |
| M13 | D49–50 | ইনভয়েস অ্যাকশন মেনু + কুরিয়ার বাছাই + শিপমেন্ট/ট্র্যাকিং | নির্বাচিত কুরিয়ারে শিপ হয়; স্ট্যাটাস আপডেট হয় |
| M14 | D51–54 | Returns/রিফান্ডের মূল অংশ, কাস্টমার লেজার/পেমেন্ট সংগ্রহ | বকেয়া আদায় ও আইটেম রিটার্ন করা যায় |
| M15 | D58–59 | Pre-order তৈরি (টগল, ইনলাইন নতুন পণ্য, ডিপোজিট) | অস্তিত্বহীন পণ্যের জন্য pre-order |
| M16 | D62–64 | Pre-order স্ট্যাটাস স্টেপার, অ্যালোকেশন ভিউ, বাতিল/রিফান্ড ফ্লো, ডিমান্ড পুল (পড়া) | ক্রেডিট অপশনসহ বাতিল কাজ করে |
| M17 | D69–72 | Customers v2 (গ্রুপ, লয়্যালটি, বকেয়া), WhatsApp রিমাইন্ডার | পয়েন্ট দেখা ও রিডিম করা যায় |
| M18 | D78–79 | Dashboard v2 ডেটা (সামারি), রোল-সচেতন উইজেট, অ্যাকশন লিস্ট | ওয়েবের সংখ্যার সাথে মেলে |
| M19 | D65–68 | প্রয়োগকৃত প্রমোশন প্রদর্শন (পড়া), সেলে কুপন এন্ট্রি | কুপন ওয়েবের মতোই মোট কমায় |
| M20 | — | অ্যাক্সেসিবিলিটি (ফন্ট স্কেলিং, কনট্রাস্ট), পারফরম্যান্স পাস (FlatList টিউনিং, ইমেজ ক্যাশিং), ক্র্যাশ রিপোর্টিং, স্টোর লিস্টিং ও ভার্সনিং, রিলিজ নোট | রিলিজ ক্যান্ডিডেট AAB/IPA |

M-days 9–19 তাদের ওয়েব/ব্যাকএন্ড Day-এর ঠিক পরেই নির্ধারিত; কোনো ব্যাকএন্ড Day পিছিয়ে গেলে মডিউলটি `features` দিয়ে লুকানো থাকবে।

## 8. টেস্টিং ও রিলিজ

- Jest + RNTL: `lib/barcode`, `ScanInput`, `ProductSelect`, মূল্য/পরিমাণ হেল্পার, i18n কী সমতা; API ক্লায়েন্ট (idempotency, 401); নেভিগেশন স্মোক।
- প্রতি রিলিজে ম্যানুয়াল ডিভাইস ম্যাট্রিক্স: লো-এন্ড Android (2 GB), মিড Android, iPhone; লাইট/ডার্ক × en/bn; অফলাইন/অনলাইন; ক্যামেরা পারমিশন অনুমোদিত/প্রত্যাখ্যাত; ব্লুটুথ স্ক্যানার।
- রিলিজ: EAS বিল্ড প্রোফাইল `internal` (beta) → `production`; `version` ও Android `versionCode` বাড়ান; রোলব্যাকের জন্য আগের APK/AAB রেখে দিন; ব্যাকএন্ড কমপক্ষে ২টি রিলিজ পর্যন্ত v1 পেলোড বজায় রাখবে।
- কমিট করা `mobile/app-release.aab` গিট থেকে সরান (EAS artifacts / GitHub releases ব্যবহার করুন) — M20-এ আলাদা ক্লিনআপ টাস্ক।

## 9. অনুরোধের বিপরীতে স্ব-পর্যালোচনা

| প্রয়োজনীয়তা | কোথায় |
|---|---|
| যেখানে পণ্য সার্চ/সিলেক্ট বা বারকোড ফিল্ড আছে সেখানেই বারকোড স্ক্যান | §3, `ProductSelect`, `ScanInput`, M4–M5, M7 |
| স্ক্যানার ঐচ্ছিক (টাইপ/সিলেক্ট) + ব্লুটুথ স্ক্যানার | §3 কন্ট্রাক্ট |
| ক্রয়, বিক্রয়, ইনভেন্টরি, প্রি-অর্ডার, কোটেশন, কাস্টমার/লয়্যালটি পরিবর্তন | §4, M9–M17 |
| Order Notes → Sale Quotations; Wholesale বাদ | §4, M12 (wholesale অ্যাপে কখনোই ছিল না) |
| ট্যাক্স / স্টক-না-থাকা নিয়ম / কুরিয়ার বাছাই / ডিপোজিট ও রিফান্ড | M11, M13, M15–M16 (সার্ভার রুল, মোবাইল UI) |
| ডার্ক/লাইট + EN/বাংলা + আধুনিক মিনিমাল | §5, M2, M6 |
| ড্যাশবোর্ড রিডিজাইন | §4, M6, M18 |
| ডেটা নিরাপত্তা / পুরনো অ্যাপ ভার্সন | গ্লোবাল সীমাবদ্ধতা, §6 |
