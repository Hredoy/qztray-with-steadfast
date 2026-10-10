# UI ডিজাইন সিস্টেম, ড্যাশবোর্ড, ডার্ক মোড, i18n ও স্ক্যানার ইনপুট — পরিকল্পনা

> **এজেন্টিক ওয়ার্কারদের জন্য:** আবশ্যিক সাব-স্কিল: superpowers:subagent-driven-development (প্রস্তাবিত) অথবা superpowers:executing-plans ব্যবহার করুন। ধাপগুলোতে চেকবক্স (`- [ ]`) সিনট্যাক্স ব্যবহৃত হয়েছে।

**লক্ষ্য:** একটি আধুনিক, মিনিমালিস্ট, লাইট/ডার্ক, দ্বিভাষিক (English + বাংলা) UI কিট, একটি নতুন ডিজাইন করা ড্যাশবোর্ড, এবং দুটি সার্বজনীন ইনপুট — `ProductSelect` ও `BarcodeInput` — যাতে *প্রতিটি* পণ্য সার্চ/সিলেক্ট এবং *প্রতিটি* বারকোড ফিল্ডে স্ক্যানার পাওয়া যায়, তবে ব্যবহার ঐচ্ছিক।

**আর্কিটেকচার:** ডিজাইন টোকেন (design tokens) থাকবে `resources/css/app.css`-এ (Tailwind 4 `@theme`, oklch, `.dark` ক্লাস — যা প্রজেক্টে আগে থেকেই ব্যবহৃত পদ্ধতি)। reka-ui-এর ওপর shadcn-vue স্টাইলের কম্পোনেন্ট থাকবে `resources/js/components/ui`-এ। i18n হবে `vue-i18n` দিয়ে, প্রতিটি locale-এর জন্য আলাদা JSON লেজি-লোড (lazy-load) হবে; locale Inertia থেকে শেয়ার হবে এবং ইউজারের ওপর সংরক্ষিত থাকবে। স্ক্যানার = বিদ্যমান `components/BarcodeScanner.vue`, যা দুটি ইনপুট কম্পোনেন্ট দিয়ে মোড়ানো (wrap) থাকবে; কোনো স্ক্রিন আর সরাসরি স্ক্যানার ইমপোর্ট করবে না।

**টেক স্ট্যাক:** Vue 3.5, Inertia 2, Tailwind 4, reka-ui, lucide-vue-next, @vueuse/core (সবই আগে থেকে আছে); নতুন যোগ হবে `vue-i18n`, `vue-sonner`, `@tanstack/vue-table`, এবং একটি চার্ট লাইব্রেরি (`SalesGrowthChart.vue` কী ব্যবহার করে তা দেখে Task 9-এ সিদ্ধান্ত হবে)।

**স্পেক:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md` (§8 ড্যাশবোর্ড, §10 নেভিগেশন)।

## গ্লোবাল সীমাবদ্ধতা (Global Constraints)

- ডার্ক মোড হবে `<html>`-এর ওপর `.dark` ক্লাস দিয়ে (বিদ্যমান `useAppearance.ts`, কুকি `appearance`); মান: `light | dark | system`।
- Locale: `en` (ডিফল্ট), `bn`। ফলব্যাক `en`। মুদ্রার চিহ্ন `৳`; সংখ্যা/তারিখ `Intl` দিয়ে, `en-BD` / `bn-BD` সহ।
- নতুন/পরিবর্তিত `.vue` ফাইলে ইউজার-দৃশ্যমান কোনো স্ট্রিং হার্ড-কোড করা যাবে না — শুধু `t('…')`। কী (key) গুলো ডট-নেমস্পেসযুক্ত হবে (`sales.invoice.title`)।
- প্রতিটি পণ্য সার্চ/সিলেক্টে `<ProductSelect>` এবং প্রতিটি বারকোড/SKU ফিল্ডে `<BarcodeInput>` ব্যবহার করতে হবে। স্ক্যানার ঐচ্ছিক: টাইপ করা/সিলেক্ট করা সবসময় কাজ করতে হবে (USB/Bluetooth wedge স্ক্যানারসহ)।
- উভয় থিমে কনট্রাস্ট ≥ WCAG AA; মোবাইলে টাচ টার্গেট ≥ 44px; `prefers-reduced-motion` মেনে চলতে হবে।
- লেআউট ৩৬০px প্রস্থে কাজ করবে, পেজে কোনো অনুভূমিক (horizontal) স্ক্রল থাকবে না।
- ডে প্ল্যানে ডেপ্রিকেশন ধাপ উল্লেখ না করে কোনো বিদ্যমান route বা prop সরানো যাবে না।

## রিভিউ ফোকাস (Review Focus)

- প্রথম পেইন্টে থিম ফ্ল্যাশ (SSR/Inertia): JS চালুর আগে এক ফ্রেমের জন্য ভুল থিম দেখানো → `app.blade.php`-এ ইনলাইন স্ক্রিপ্ট কুকি/`matchMedia` পড়বে।
- বাংলা টেক্সট ক্লিপিং/লাইন-হাইট (বাংলা গ্লিফের জন্য বেশি লাইন-হাইট দরকার; সাইডবার/বাটনে লেবেল কেটে যাওয়া)।
- অনুবাদ কী না থাকলে ইংরেজি টেক্সট দেখাতে হবে, কখনোই র' কী বা ফাঁকা নয়।
- স্ক্যানার খোলা/বন্ধ করায় লিক (route বদল/unmount-এর পরেও ক্যামেরা চালু থাকা)।
- ফোকাসড পণ্য সার্চে wedge স্ক্যানার দ্রুত টাইপ করলে প্রতিটি কীস্ট্রোকে API স্টর্ম হওয়া চলবে না এবং Enter চাপলে অটো-সিলেক্ট হতে হবে।
- ডার্ক মোডে/কালার-ব্লাইন্ড ইউজারদের জন্য চার্টের রং পড়া না যাওয়া।

---

## ১. ডিজাইন ভাষা ("শান্ত, ঘন, দ্রুত")

- **প্যালেট:** নিউট্রাল zinc স্কেল + একটি অ্যাকসেন্ট (indigo-600 / ডার্কে indigo-400)। সেমান্টিক: success (emerald), warning (amber), danger (red), info (sky)। সারফেস: `background` → `card` → `muted`; বর্ডার হেয়ারলাইন (`border/60`)। কোনো গ্রেডিয়েন্ট নয়, ভারী শ্যাডো নয় (শুধু `shadow-xs`/পপওভার)।
- **টাইপ:** Inter (ল্যাটিন) + Noto Sans Bengali; সাইজ 12/13/14(বেস)/16/20/24; সংখ্যায় `tabular-nums`; পেজ টাইটেল 20px সেমি-বোল্ড।
- **আকৃতি/স্পেস:** রেডিয়াস 8px (কার্ডে 12px), 4px গ্রিড; টেবিল সারি 40px (আরামদায়ক) / 32px (কমপ্যাক্ট ডেনসিটি টগল)।
- **মোশন:** hover/open-এ 150ms ease-out; স্পিনারের বদলে স্কেলিটন; reduced-motion থাকলে transform বন্ধ।
- **লেআউট:** বাম সাইডবার (ভাঁজ করা যায় এমন আইকন রেইল, স্পেক §10 অনুযায়ী গ্রুপ করা), টপ বারে গ্লোবাল সার্চ (⌘K কমান্ড প্যালেট), থিম সুইচার, ভাষা সুইচার, নোটিফিকেশন, ইউজার মেনু। পেজ = টাইটেল সারি (টাইটেল + প্রধান অ্যাকশন) → ফিল্টার সারি → কনটেন্ট। মোবাইলে: সাইডবার শিট (sheet) হয়ে যাবে; টেবিল কার্ড লিস্টে রূপান্তরিত হবে।

## ২. ফাইল ম্যাপ

| ফাইল | দায়িত্ব |
|---|---|
| `resources/css/app.css` | টোকেন (লাইট + `.dark`), ফন্ট, ডেনসিটি ভ্যারিয়েবল, বেস রিসেট |
| `resources/views/app.blade.php` | no-flash থিম স্ক্রিপ্ট, `<html lang>` |
| `resources/js/composables/useAppearance.ts` | (আছে) থিম স্টেট; `toggle()` যোগ করতে হবে |
| `resources/js/composables/useLocale.ts` | নতুন: বর্তমান locale, `setLocale()` (সংরক্ষণ করে), সংখ্যা/তারিখ/মুদ্রা ফরম্যাটার |
| `resources/js/i18n/index.ts` | নতুন: vue-i18n ইনস্ট্যান্স + লেজি `loadLocale()` |
| `resources/js/i18n/locales/en/*.json`, `bn/*.json` | নতুন: নেমস্পেসযুক্ত মেসেজ ফাইল (`common, nav, dashboard, sales, purchase, inventory, products, customers, settings`) |
| `resources/js/components/ThemeSwitch.vue` | নতুন: লাইট/ডার্ক/সিস্টেম ড্রপডাউন (টপবার) |
| `resources/js/components/LanguageSwitch.vue` | নতুন: EN/বাংলা ড্রপডাউন |
| `resources/js/components/ui/*` | যোগ হবে: `table, select, tabs, popover, command, calendar, date-picker, textarea, switch, radio-group, progress, pagination, toast(sonner), form, sheet(exists), data-table` |
| `resources/js/components/app/PageHeader.vue`, `FilterBar.vue`, `EmptyState.vue`, `ConfirmDialog.vue`, `StatCard.vue`, `MoneyText.vue`, `StatusBadge.vue`, `DataTable.vue`, `FormSection.vue` | নতুন: অ্যাপ-লেভেলের বিল্ডিং ব্লক |
| `resources/js/components/inputs/BarcodeInput.vue` | নতুন: বারকোড/SKU টেক্সট ফিল্ড + স্ক্যান বাটন + wedge সাপোর্ট |
| `resources/js/components/inputs/ProductSelect.vue` | নতুন: সার্চযোগ্য ভ্যারিয়েন্ট পিকার + স্ক্যান বাটন; `ProductPicker.vue`-এর জায়গা নেবে |
| `resources/js/composables/useBarcodeWedge.ts` | নতুন: স্ক্যানার-গান কীস্ট্রোক বার্স্ট শনাক্ত করা |
| `resources/js/composables/useProductLookup.ts` | নতুন: `/products/lookup`-এর বিপরীতে `search(q)`, `byCode(code)` |
| `resources/js/layouts/AppLayout.vue`, `components/AppSidebar.vue`, `AppHeader.vue` | নতুন স্টাইল; সাইডবার গ্রুপ স্পেক §10 থেকে |
| `resources/js/pages/Dashboard.vue` + `components/dashboard/*` | নতুন ডিজাইন করা ড্যাশবোর্ড |
| `app/Http/Middleware/HandleInertiaRequests.php` | `locale`, `availableLocales`, `appearance` শেয়ার করা |
| `app/Http/Controllers/LocaleController.php`, `routes/web.php` | `POST /locale` ইউজার + সেশনে সংরক্ষণ করে |
| `database/migrations/*_add_locale_to_users_table.php` | `users.locale` nullable |
| `lang/bn/*.php` (+ `lang/en`) | Laravel-সাইডের মেসেজ (validation, flash, PDF/প্রিন্ট) |
| `tests/Feature/LocaleTest.php`, `resources/js/**/__tests__` | টেস্ট |

---

## Task 1: ডিজাইন টোকেন ও ফন্ট

**ফাইল:** `resources/css/app.css`, `resources/views/app.blade.php` পরিবর্তন করুন; `@fontsource-variable/inter` ও `@fontsource/noto-sans-bengali` দিয়ে ফন্ট যোগ করুন।

- [ ] **Step 1: ফন্ট ইনস্টল করুন** — `npm i @fontsource-variable/inter @fontsource/noto-sans-bengali`
- [ ] **Step 2: `app.css`-এর টোকেন ব্লক প্রতিস্থাপন করুন** (বিদ্যমান ভ্যারিয়েবলের *নাম* অপরিবর্তিত রাখুন যাতে shadcn কম্পোনেন্ট কাজ করে):

```css
@import '@fontsource-variable/inter';
@import '@fontsource/noto-sans-bengali/400.css';
@import '@fontsource/noto-sans-bengali/600.css';

@theme inline {
    --font-sans: 'Inter Variable', 'Noto Sans Bengali', ui-sans-serif, system-ui, sans-serif;
    --color-success: var(--success);
    --color-warning: var(--warning);
    --color-info: var(--info);
}
:root {
    --radius: 0.5rem;
    --background: oklch(0.985 0 0);
    --foreground: oklch(0.21 0.006 285);
    --card: oklch(1 0 0);
    --card-foreground: var(--foreground);
    --popover: oklch(1 0 0);
    --popover-foreground: var(--foreground);
    --primary: oklch(0.51 0.23 277);          /* indigo-600 */
    --primary-foreground: oklch(0.985 0 0);
    --secondary: oklch(0.967 0.001 286);
    --secondary-foreground: oklch(0.21 0.006 285);
    --muted: oklch(0.967 0.001 286);
    --muted-foreground: oklch(0.552 0.016 285);
    --accent: oklch(0.967 0.001 286);
    --accent-foreground: oklch(0.21 0.006 285);
    --destructive: oklch(0.577 0.245 27);
    --border: oklch(0.92 0.004 286);
    --input: oklch(0.92 0.004 286);
    --ring: oklch(0.51 0.23 277 / 40%);
    --success: oklch(0.6 0.15 160);
    --warning: oklch(0.75 0.15 75);
    --info: oklch(0.65 0.13 235);
    --row-h: 2.5rem;
}
.dark {
    --background: oklch(0.145 0.005 285);
    --foreground: oklch(0.96 0 0);
    --card: oklch(0.18 0.006 285);
    --card-foreground: var(--foreground);
    --popover: oklch(0.19 0.006 285);
    --popover-foreground: var(--foreground);
    --primary: oklch(0.68 0.17 277);          /* indigo-400 */
    --primary-foreground: oklch(0.15 0.02 277);
    --secondary: oklch(0.24 0.006 285);
    --secondary-foreground: var(--foreground);
    --muted: oklch(0.24 0.006 285);
    --muted-foreground: oklch(0.7 0.012 285);
    --accent: oklch(0.26 0.007 285);
    --accent-foreground: var(--foreground);
    --destructive: oklch(0.7 0.19 22);
    --border: oklch(1 0 0 / 10%);
    --input: oklch(1 0 0 / 14%);
    --ring: oklch(0.68 0.17 277 / 45%);
    --success: oklch(0.72 0.15 160);
    --warning: oklch(0.8 0.14 80);
    --info: oklch(0.74 0.12 235);
}
[data-density='compact'] { --row-h: 2rem; }
body { font-feature-settings: 'tnum' 1; line-height: 1.5; }
html[lang='bn'] body { line-height: 1.7; }
@media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; } }
```
- [ ] **Step 3: নো-ফ্ল্যাশ স্ক্রিপ্ট** `app.blade.php`-এর `<head>`-এ (অ্যাসেটের আগে):
```html
<script>
  (function () {
    try {
      var m = document.cookie.match(/(?:^|; )appearance=([^;]+)/);
      var a = m ? m[1] : 'system';
      var dark = a === 'dark' || (a === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
      document.documentElement.classList.toggle('dark', dark);
    } catch (e) {}
  })();
</script>
```
  এবং সেট করুন `<html lang="{{ str_replace('_','-',app()->getLocale()) }}">`।
- [ ] **Step 4: যাচাই** — `npm run build` পাস করবে; অ্যাপ খুলুন, `appearance=system` অবস্থায় OS ডার্ক মোড টগল করুন; রিলোডে কোনো সাদা ফ্ল্যাশ থাকবে না।
- [ ] **Step 5: কমিট** — `git add resources/css/app.css resources/views/app.blade.php package*.json && git commit -m "feat(ui): design tokens, fonts, no-flash theme"`

## Task 2: থিম সুইচার

**ফাইল:** `resources/js/components/ThemeSwitch.vue` তৈরি করুন; এটি মাউন্ট করতে `AppHeader.vue`/`AppSidebarHeader.vue` পরিবর্তন করুন; `AppearanceTabs.vue` পরিবর্তন করুন (সেটিংস পেজের কন্ট্রোল হিসেবে থাকবে)।

- [ ] **Step 1: কম্পোনেন্ট**
```vue
<script setup lang="ts">
import { Monitor, Moon, Sun } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';
const { t } = useI18n();
const { appearance, resolvedAppearance, updateAppearance } = useAppearance();
const items = [
  { v: 'light', icon: Sun, k: 'common.theme.light' },
  { v: 'dark', icon: Moon, k: 'common.theme.dark' },
  { v: 'system', icon: Monitor, k: 'common.theme.system' },
] as const;
</script>
<template>
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button variant="ghost" size="icon" :aria-label="t('common.theme.label')">
        <Moon v-if="resolvedAppearance === 'dark'" class="size-4" /><Sun v-else class="size-4" />
      </Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end">
      <DropdownMenuItem v-for="i in items" :key="i.v" @click="updateAppearance(i.v)">
        <component :is="i.icon" class="mr-2 size-4" />{{ t(i.k) }}
        <span v-if="appearance === i.v" class="ml-auto text-primary">✓</span>
      </DropdownMenuItem>
    </DropdownMenuContent>
  </DropdownMenu>
</template>
```
- [ ] **Step 2:** টপ বারে ইউজার মেনুর পাশে মাউন্ট করুন। **Step 3:** ম্যানুয়ালি যাচাই করুন তিনটি মোডই রিলোডের পরেও (কুকির মাধ্যমে) থেকে যায়। **Step 4:** কমিট করুন।

## Task 3: i18n কোর (vue-i18n)

**ফাইল:** তৈরি করুন `resources/js/i18n/index.ts`, `locales/en/common.json`, `locales/bn/common.json`, `composables/useLocale.ts`, `components/LanguageSwitch.vue`; পরিবর্তন করুন `app.ts`, `ssr.ts`, `HandleInertiaRequests.php`; তৈরি করুন migration, `LocaleController.php`, route; টেস্ট `tests/Feature/LocaleTest.php`।

- [ ] **Step 1: ইনস্টল** `npm i vue-i18n`
- [ ] **Step 2: ব্যর্থ হওয়া টেস্ট** `tests/Feature/LocaleTest.php`
```php
public function test_user_can_switch_locale_and_it_persists(): void
{
    $user = User::factory()->create();
    $this->actingAs($user)->post('/locale', ['locale' => 'bn'])->assertRedirect();
    $this->assertSame('bn', $user->fresh()->locale);
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($p) => $p->where('locale', 'bn'));
}
public function test_unsupported_locale_is_rejected(): void
{
    $this->actingAs(User::factory()->create())->post('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
}
```
  `php artisan test --filter=LocaleTest` চালান → FAIL।
- [ ] **Step 3: Migration** `$table->string('locale', 5)->nullable()->after('email');` এবং `User::$fillable`-এ `'locale'` যোগ করুন।
- [ ] **Step 4: কন্ট্রোলার + route** (auth গ্রুপের ভেতরে)
```php
class LocaleController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate(['locale' => ['required', 'in:en,bn']]);
        $request->user()->update(['locale' => $data['locale']]);
        $request->session()->put('locale', $data['locale']);
        return back();
    }
}
// routes/web.php:  Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');
```
- [ ] **Step 5: মিডলওয়্যার** `SetLocale` (`web` গ্রুপের শেষে যোগ করুন): `app()->setLocale($request->user()?->locale ?? session('locale', config('app.locale')))`। `HandleInertiaRequests::share`-এ যোগ করুন `'locale' => app()->getLocale(), 'availableLocales' => ['en' => 'English', 'bn' => 'বাংলা']`।
- [ ] **Step 6: টেস্ট চালান** → PASS।
- [ ] **Step 7: ফ্রন্টএন্ড i18n**
```ts
// resources/js/i18n/index.ts
import { createI18n } from 'vue-i18n';
import en from './locales/en';
export const i18n = createI18n({ legacy: false, locale: 'en', fallbackLocale: 'en', missingWarn: false, messages: { en } });
const loaded = new Set(['en']);
export async function loadLocale(l: string) {
  if (!loaded.has(l)) {
    const m = await import(`./locales/${l}/index.ts`);
    i18n.global.setLocaleMessage(l, m.default); loaded.add(l);
  }
  i18n.global.locale.value = l as 'en';
  document.documentElement.lang = l;
}
```
  `locales/<l>/index.ts` নেমস্পেস JSON-গুলো একত্র (merge) করে: `export default { common, nav, dashboard, … }`।
  `app.ts`-এ: `app.use(i18n)`; Inertia props জানার পর `await loadLocale(props.initialPage.props.locale)` কল করুন; নেভিগেশনের সময় শেয়ার করা `locale` prop-ও `watch` করুন।
- [ ] **Step 8: `useLocale.ts`**
```ts
export function useLocale() {
  const page = usePage<{ locale: string }>();
  const locale = computed(() => page.props.locale);
  const intlTag = computed(() => (locale.value === 'bn' ? 'bn-BD' : 'en-BD'));
  const money = (n: number | string) => new Intl.NumberFormat(intlTag.value, { style: 'currency', currency: 'BDT', currencyDisplay: 'narrowSymbol', maximumFractionDigits: 2 }).format(Number(n));
  const number = (n: number) => new Intl.NumberFormat(intlTag.value).format(n);
  const date = (d: string | Date) => new Intl.DateTimeFormat(intlTag.value, { dateStyle: 'medium' }).format(new Date(d));
  function setLocale(l: string) { router.post('/locale', { locale: l }, { preserveScroll: true, preserveState: true }); }
  return { locale, money, number, date, setLocale };
}
```
- [ ] **Step 9: `LanguageSwitch.vue`** — `availableLocales` তালিকাভুক্ত করা ড্রপডাউন, `setLocale` কল করে। `ThemeSwitch`-এর পাশে মাউন্ট করুন।
- [ ] **Step 10: আগে শেল অনুবাদ করুন:** `common`, `nav` (সাইডবার লেবেল), auth পেজসমূহ। কমিট করুন।

**অনুবাদ ওয়ার্কফ্লো (পরবর্তী সব দিনের জন্য প্রযোজ্য):** কোনো পেজে হাত দিলে আগে স্ট্রিংগুলো `en/<ns>.json`-এ বের করুন, তারপর `bn` যোগ করুন। একটি হালকা CI স্ক্রিপ্ট `npm run i18n:check` (Task 3b) `en` বনাম `bn`-এর কী সেট তুলনা করবে এবং কী বাদ পড়লে ফেইল করবে।

## Task 4: অ্যাপ শেল ও নেভিগেশন

**ফাইল:** পরিবর্তন করুন `AppSidebar.vue`, `NavMain.vue`, `AppLayout.vue`, `AppSidebarHeader.vue`; তৈরি করুন `components/app/CommandPalette.vue`।

- [ ] স্পেক §10 অনুযায়ী সাইডবার গ্রুপ ডেটা হিসেবে (অ্যারে `{ labelKey, icon, items:[{labelKey, href, permission?}] }`); ভাঁজযোগ্য সেকশন, `useCurrentUrl` থেকে অ্যাক্টিভ স্টেট, আইকন-রেইল কলাপ্স (বিদ্যমান `sidebar` ui কিট)।
- [ ] এখনো তৈরি না হওয়া মডিউলের আইটেম Laravel থেকে শেয়ার করা `flags` অবজেক্ট (`config('features')`) দিয়ে লুকানো থাকবে, যাতে ফেজ ডেলিভারির সাথে সাথে মেনু বড় হয়; "Order Notes" শুধু Phase 6 ফ্ল্যাগ চালু হলে **Sale Quotations** নামে পরিবর্তিত হবে; একই ফ্ল্যাগে "Wholesale Products" মেনু থেকে সরে যাবে।
- [ ] টপ বার: ব্রেডক্রাম্ব, কমান্ড প্যালেট ট্রিগার (`⌘K`: পেজে যাওয়া, কাস্টমার/পণ্য/ইনভয়েস সার্চ), `ThemeSwitch`, `LanguageSwitch`, ইউজার মেনু।
- [ ] মোবাইল: সাইডবার → `Sheet`; নিচে safe-area প্যাডিং।
- [ ] ৩৬০px-এ, লাইট/ডার্কে, `bn`-এ যাচাই করুন। কমিট করুন।

## Task 5: কোর UI কম্পোনেন্ট

shadcn-vue CLI দিয়ে যোগ করুন (`npx shadcn-vue@latest add table select tabs popover command calendar textarea switch radio-group progress pagination sonner form`), তারপর টোকেন অনুযায়ী রিস্টাইল করুন। অ্যাপ-লেভেল ব্লক (প্রতিটি ≤ ৮০ লাইন, props টাইপ করা, কোনো বিজনেস লজিক নয়):
`PageHeader` (টাইটেল, বিবরণ, actions স্লট), `FilterBar` (সার্চ + চিপ + তারিখ পরিসীমা, `update:filters` emit করে, Inertia দিয়ে URL query-র সাথে সিঙ্ক হয়), `DataTable` (tanstack; Inertia দিয়ে সার্ভার-সাইড সর্ট/পেজিনেট; ডেনসিটি টগল; `#mobile-card` স্লট দিয়ে মোবাইল কার্ড মোড; খালি ও লোডিং অবস্থা), `StatCard` (লেবেল, মান, ডেল্টা %, স্পার্কলাইন স্লট), `MoneyText` (`useLocale().money` ব্যবহার করে, ঋণাত্মক হলে লাল), `StatusBadge` (স্ট্যাটাস → টোন ম্যাপ, লেবেল i18n থেকে), `ConfirmDialog`, `EmptyState`, `FormSection`। টোস্ট: `vue-sonner`, Inertia `flash.success/error`-এর সাথে `AppLayout`-এ একবার যুক্ত।
- [ ] একটি লুকানো `/dev/ui` পেজ (শুধু লোকাল) বানান, যেখানে প্রতিটি কম্পোনেন্ট লাইট/ডার্ক/bn-এ চোখে দেখে যাচাই করা যাবে। কমিট করুন।

## Task 6: BarcodeInput (প্রতিটি বারকোড/SKU ফিল্ড)

**চুক্তি (Contract):** `<BarcodeInput v-model="form.barcode" :label="t('products.barcode')" />` একটি টেক্সট ইনপুট রেন্ডার করে, যার ভেতরে একটি স্ক্যান আইকন বাটন থাকে। টাইপ করা সবসময় কাজ করে। স্ক্যান করলে model পূর্ণ হয় এবং `scanned` emit হয়। `generate` অপশন দিলে "Generate EAN-13" বাটন দেখায় (Barcodes পেজের লজিক পুনর্ব্যবহার করে)। USB/BT wedge: Enter স্বাভাবিকভাবেই ইনপুট শেষ করে (এটা শুধু টাইপিং)।

```vue
<script setup lang="ts">
import { ScanBarcode } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Input } from '@/components/ui/input';
import BarcodeScanner from '@/components/BarcodeScanner.vue';
const model = defineModel<string>({ default: '' });
defineProps<{ placeholder?: string; disabled?: boolean; id?: string }>();
const emit = defineEmits<{ scanned: [code: string]; enter: [code: string] }>();
const { t } = useI18n();
const open = ref(false);
function onScan(code: string) { model.value = code; open.value = false; emit('scanned', code); }
</script>
<template>
  <div class="relative">
    <Input :id="id" v-model="model" :placeholder="placeholder ?? t('common.barcode.placeholder')" :disabled="disabled"
           inputmode="text" autocomplete="off" class="pr-11" @keydown.enter.prevent="emit('enter', model)" />
    <button type="button" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-muted-foreground hover:text-foreground"
            :aria-label="t('common.barcode.scan')" :disabled="disabled" @click="open = true">
      <ScanBarcode class="size-5" />
    </button>
    <BarcodeScanner :is-open="open" @scanned="onScan" @close="open = false" />
  </div>
</template>
```
- [ ] টেস্ট (Vitest + @vue/test-utils): টাইপ করলে model আপডেট হয়; স্ক্যান বাটনে ক্লিক করলে স্ক্যানার দেখায়; `scanned` emit করলে model আপডেট হয় এবং ইভেন্ট emit হয়।
- [ ] যেখানে যেখানে প্রতিস্থাপন করতে হবে: পণ্য তৈরি/সম্পাদনা (বারকোড + SKU), পারচেজ আইটেম SKU (`PurchaseImport/Show.vue`-এ স্ক্যান আগে থেকেই আছে — কম্পোনেন্টে সুইচ করুন), স্টক কাউন্ট, স্টক অ্যাডজাস্ট, সাপ্লায়ার-আইটেম ম্যাপিং, এবং ভবিষ্যতের যেকোনো ফর্ম। নিয়ম: প্রতিদিনের রিভিউতে `name="barcode"|sku` ফিল্ডগুলো grep করুন।

## Task 7: ProductSelect (প্রতিটি পণ্য সার্চ/সিলেক্ট)

**চুক্তি (Contract):** `<ProductSelect v-model="variant" :mode="'sale'|'purchase'|'any'" @select="addLine" :continuous-scan="false" />`।
- কমবোবক্স (reka-ui `Combobox`) যা `GET /products/lookup?q=`-এ ডিবাউন্সড (250ms) সার্চ করে; ছবি, নাম, ভ্যারিয়েন্ট, SKU, দাম (মোড অনুযায়ী: বিক্রয়মূল্য / সর্বশেষ ক্রয়মূল্য), **উপলব্ধ স্টক** দেখায় (`sale` মোডে `allowPreorder` না থাকলে সারি নিষ্ক্রিয় + "Out of stock" লেবেল)।
- স্ক্যান বাটন স্ক্যানার খোলে; স্ক্যান হলে → `GET /products/lookup?code=` এক্সাক্ট ম্যাচ → `select` emit; না পেলে `purchase`/`preorder` মোডে **"Create product with this barcode"** অফার করে; `sale` মোডে "Not in stock / not found" দেখায়।
- `continuous-scan` prop: স্ক্যানার খোলা থাকে (POS/স্টক কাউন্ট), প্রতিটি গৃহীত স্ক্যানে একটি করে `select` emit করে।
- `useBarcodeWedge`-এর মাধ্যমে wedge সাপোর্ট: কীস্ট্রোকগুলো যদি < 35 ms ব্যবধানে আসে এবং Enter দিয়ে শেষ হয়, তাহলে সেটিকে স্ক্যান ধরা হবে → এক্সাক্ট লুকআপ, কোনো ডিবাউন্স সার্চ নয়।
```ts
// composables/useBarcodeWedge.ts
export function useBarcodeWedge(onCode: (c: string) => void, opts = { maxGapMs: 35, minLen: 6 }) {
  let buf = '', last = 0;
  function onKeydown(e: KeyboardEvent) {
    const now = performance.now();
    if (e.key === 'Enter') { if (buf.length >= opts.minLen) { e.preventDefault(); onCode(buf); } buf = ''; return; }
    if (e.key.length !== 1) return;
    buf = now - last > opts.maxGapMs ? e.key : buf + e.key;
    last = now;
  }
  return { onKeydown };
}
```
- ব্যাকএন্ড: `ProductLookupController@__invoke` (`routes/web.php` + `routes/api.php`-এ মোবাইল টুইন) রিটার্ন করে `[ {variant_id, product_id, name, variant_name, sku, barcode, price, last_cost, available, image} ]`; টেস্ট: এক্সাক্ট বারকোড, এক্সাক্ট SKU, নাম সার্চ, শূন্য-স্টক ফ্ল্যাগ, preorder ফ্ল্যাগ।
- প্রতিস্থাপন: `InvoiceForm.vue`, পারচেজ ফর্ম, কোটেশন, প্রি-অর্ডার, স্টক অ্যাডজাস্ট/টেক/ট্রান্সফার, প্রমোশন টার্গেট পিকার (মাল্টি মোড), মোবাইল ওয়েব ভিউ-এ `ProductPicker.vue` (পুরনো)-এর ব্যবহার। শেষ ব্যবহারটি বদলানোর পর `ProductPicker.vue` মুছে ফেলুন।
- [ ] টেস্ট: লুকআপ ফিচার টেস্ট; স্ক্যান → সিলেক্টের জন্য কম্পোনেন্ট টেস্ট; wedge বার্স্ট → একটিমাত্র সিলেক্ট।

## Task 8: পেজ প্যাটার্ন (প্রতিটি লিস্ট/ফর্মে প্রয়োগ করুন)

লিস্ট পেজ = `PageHeader` + `FilterBar` + `DataTable` (+ `EmptyState`)। ফর্ম পেজ = `PageHeader` + `FormSection`-সমূহ + স্টিকি বটম অ্যাকশন বার। ডিটেইল পেজ = হেডার + স্ট্যাটাস স্টেপার + ট্যাব (Overview, Lines, Payments, Timeline)। ডকুমেন্ট টাইমলাইন কম্পোনেন্ট `invoice_events` পড়ে। প্রতিটি পেজ `en` + `bn` কী সহ ডেলিভার হবে।

## Task 9: ড্যাশবোর্ড রিডিজাইন

**ফাইল:** `Dashboard.vue`, `components/dashboard/{KpiRow,SalesChartCard,CashflowCard,StockHealthCard,TopProductsCard,ActionList,PreorderCard,ReceivablePayableCard,RangeSwitch}.vue`, `DashboardController.php` (+ `DashboardSummaryService`, পরে `daily_summaries`)।

লেআউট (১২-কলাম গ্রিড, মোবাইলে ১ কলাম):
1. **হেডার:** শুভেচ্ছা, `RangeSwitch` (Today · 7d · 30d · This month · Custom) + তুলনা (compare) টগল।
2. **KPI সারি (৬টি `StatCard`):** Revenue · Orders · Avg order value · Gross profit · Cash balance · Stock value; প্রতিটিতে আগের সময়কালের সাথে ডেল্টা এবং ১৪-পয়েন্ট স্পার্কলাইন।
3. **সারি ২ (8/4):** Sales vs Purchases চার্ট (বিদ্যমান series endpoint) | Stock health ডোনাট (in/low/out)।
4. **সারি ৩ (4/4/4):** Receivables aging | Payables aging | Pre-order পাইপলাইন (awaiting purchase → arrived → ready)।
5. **সারি ৪ (6/6):** সেরা পণ্য (qty/revenue/profit ট্যাব) | চ্যানেল/পেমেন্ট অনুযায়ী বিক্রয়।
6. **অ্যাকশন লিস্ট (ট্যাব):** কম স্টক → "Create purchase", কাস্টমারের বকেয়া (overdue), শিপ করার অর্ডার, মেয়াদ শেষ হতে চলা কোটেশন, অপরিশোধিত সাপ্লায়ার বিল।
রোল-সচেতন: উইজেটগুলো রেজিস্ট্রিতে ঘোষিত থাকবে `{ id, permission, component }`; সুপার অ্যাডমিন সব দেখবে; পরবর্তী রোলগুলো ফিল্টার হবে। সবকিছুতে স্কেলিটন লোডিং (deferred Inertia props / partial reload), খালি অবস্থা থাকবে এবং `bn`-এ কাজ করবে। চার্ট: একটি লাইব্রেরি র‍্যাপার `ChartCard` ব্যবহার করুন যা রঙের জন্য CSS ভ্যারিয়েবল (`--primary`, `--success`, …) পড়ে, যাতে ডার্ক মোড আপনাআপনি কাজ করে; কালার-ব্লাইন্ড-নিরাপদ জোড়া যাচাই করুন (primary বনাম warning, শুধু লাল/সবুজ নয়)।
- [ ] দুই ধাপে ডেলিভার করুন: (a) বিদ্যমান ডেটা দিয়ে নতুন লেআউট (আজই কাজ করবে, ইনভেন্টরি লেজার আসার আগেও); (b) Phase 11-এর পর ডেটা সোর্স `DashboardSummaryService`-এ বদলান। ফিচার টেস্ট `DashboardTest` প্রতিটি উইজেটের পেলোড শেপ অনুযায়ী বাড়ান।

## Task 10: কোয়ালিটি গেট

- `npm run i18n:check` (en/bn কী সমতা), `vue-tsc` (`Products/Barcodes.vue`-এর বিদ্যমান `route` এরর wayfinder route ইমপোর্ট করে ঠিক করুন), ESLint, ইনপুটের জন্য Vitest, `php artisan test`।
- প্রতি পেজে ম্যানুয়াল ম্যাট্রিক্স: লাইট/ডার্ক × en/bn × 360px/ডেস্কটপ। ড্যাশবোর্ডে Lighthouse a11y ≥ 95।
