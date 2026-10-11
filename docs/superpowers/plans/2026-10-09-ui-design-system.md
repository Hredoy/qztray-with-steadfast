# UI Design System, Dashboard, Dark Mode, i18n & Scanner Inputs — Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** One modern, minimalist, light/dark, bilingual (English + বাংলা) UI kit, a redesigned dashboard, and two universal inputs — `ProductSelect` and `BarcodeInput` — so *every* product search/select and *every* barcode field has the scanner available, optional to use.

**Architecture:** Design tokens in `resources/css/app.css` (Tailwind 4 `@theme`, oklch, `.dark` class — already the project's mechanism). shadcn-vue style components on reka-ui in `resources/js/components/ui`. i18n via `vue-i18n` with lazy-loaded JSON per locale, locale shared from Inertia and persisted on the user. Scanner = existing `components/BarcodeScanner.vue` wrapped by two input components; no screen imports the scanner directly any more.

**Tech Stack:** Vue 3.5, Inertia 2, Tailwind 4, reka-ui, lucide-vue-next, @vueuse/core (all present); add `vue-i18n`, `vue-sonner`, `@tanstack/vue-table`, and a chart lib (decide in Task 9 after checking what `SalesGrowthChart.vue` uses).

**Spec:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md` (§8 dashboard, §10 navigation).

## Global Constraints

- Dark mode via `.dark` class on `<html>` (existing `useAppearance.ts`, cookie `appearance`); values `light | dark | system`.
- Locales: `en` (default), `bn`. Fallback `en`. Currency symbol `৳`; numbers/dates through `Intl` with `en-BD` / `bn-BD`.
- No hard-coded user-facing strings in new/changed `.vue` files — `t('…')` only. Keys are dot-namespaced (`sales.invoice.title`).
- Every product search/select uses `<ProductSelect>`; every barcode/SKU field uses `<BarcodeInput>`. Scanner is optional: typing/selecting must always work (including with USB/Bluetooth wedge scanners).
- Contrast ≥ WCAG AA in both themes; touch targets ≥ 44px on mobile; honour `prefers-reduced-motion`.
- Layouts work at 360px width, no horizontal page scroll.
- Never remove an existing route or prop without a deprecation step noted in the day plan.

## Review Focus

- Theme flash on first paint (SSR/Inertia): wrong theme for a frame before JS runs → inline script in `app.blade.php` reads cookie/`matchMedia`.
- Bengali text clipping/line-height (Bangla glyphs need taller line-height; truncated labels in sidebar/buttons).
- Missing translation key must show the English text, never the raw key or blank.
- Scanner open/close leaks (camera stays on after route change/unmount).
- Wedge scanner typing fast into a focused product search must not trigger per-keystroke API storms and must auto-select on Enter.
- Chart colours unreadable in dark mode / for colour-blind users.

---

## 1. Design language ("quiet, dense, fast")

- **Palette:** neutral zinc scale + one accent (indigo-600 / dark indigo-400). Semantic: success (emerald), warning (amber), danger (red), info (sky). Surfaces: `background` → `card` → `muted`; borders hairline (`border/60`). No gradients, no heavy shadows (only `shadow-xs`/popover).
- **Type:** Inter (latin) + Noto Sans Bengali; sizes 12/13/14(base)/16/20/24; numbers `tabular-nums`; page title 20px semi-bold.
- **Shape/space:** radius 8px (cards 12px), 4px grid; table row 40px (comfortable) / 32px (compact density toggle).
- **Motion:** 150ms ease-out for hover/open; skeletons not spinners; reduced-motion disables transforms.
- **Layout:** left sidebar (collapsible icon rail, grouped per spec §10), top bar with global search (⌘K command palette), theme switcher, language switcher, notifications, user menu. Page = title row (title + primary action) → filters row → content. Mobile: sidebar becomes sheet; tables become card lists.

## 2. File map

| File | Responsibility |
|---|---|
| `resources/css/app.css` | tokens (light + `.dark`), fonts, density vars, base resets |
| `resources/views/app.blade.php` | no-flash theme script, `<html lang>` |
| `resources/js/composables/useAppearance.ts` | (exists) theme state; add `toggle()` |
| `resources/js/composables/useLocale.ts` | NEW current locale, `setLocale()` (persists), number/date/currency formatters |
| `resources/js/i18n/index.ts` | NEW vue-i18n instance + lazy `loadLocale()` |
| `resources/js/i18n/locales/en/*.json`, `bn/*.json` | NEW namespaced message files (`common, nav, dashboard, sales, purchase, inventory, products, customers, settings`) |
| `resources/js/components/ThemeSwitch.vue` | NEW light/dark/system dropdown (topbar) |
| `resources/js/components/LanguageSwitch.vue` | NEW EN/বাংলা dropdown |
| `resources/js/components/ui/*` | add: `table, select, tabs, popover, command, calendar, date-picker, textarea, switch, radio-group, progress, pagination, toast(sonner), form, sheet(exists), data-table` |
| `resources/js/components/app/PageHeader.vue`, `FilterBar.vue`, `EmptyState.vue`, `ConfirmDialog.vue`, `StatCard.vue`, `MoneyText.vue`, `StatusBadge.vue`, `DataTable.vue`, `FormSection.vue` | NEW app-level building blocks |
| `resources/js/components/inputs/BarcodeInput.vue` | NEW barcode/SKU text field + scan button + wedge support |
| `resources/js/components/inputs/ProductSelect.vue` | NEW searchable variant picker + scan button; replaces `ProductPicker.vue` |
| `resources/js/composables/useBarcodeWedge.ts` | NEW detect scanner-gun keystroke bursts |
| `resources/js/composables/useProductLookup.ts` | NEW `search(q)`, `byCode(code)` against `/products/lookup` |
| `resources/js/layouts/AppLayout.vue`, `components/AppSidebar.vue`, `AppHeader.vue` | restyled; sidebar groups from spec §10 |
| `resources/js/pages/Dashboard.vue` + `components/dashboard/*` | redesigned dashboard |
| `app/Http/Middleware/HandleInertiaRequests.php` | share `locale`, `availableLocales`, `appearance` |
| `app/Http/Controllers/LocaleController.php`, `routes/web.php` | `POST /locale` persists to user + session |
| `database/migrations/*_add_locale_to_users_table.php` | `users.locale` nullable |
| `lang/bn/*.php` (+ `lang/en`) | Laravel-side messages (validation, flash, PDF/print) |
| `tests/Feature/LocaleTest.php`, `resources/js/**/__tests__` | tests |

---

## Task 1: Design tokens & fonts

**Files:** Modify `resources/css/app.css`, `resources/views/app.blade.php`; add fonts via `@fontsource-variable/inter` and `@fontsource/noto-sans-bengali`.

- [ ] **Step 1: Install fonts** — `npm i @fontsource-variable/inter @fontsource/noto-sans-bengali`
- [ ] **Step 2: Replace token blocks in `app.css`** (keep existing variable *names* so shadcn components keep working):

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
- [ ] **Step 3: No-flash script** in `app.blade.php` `<head>` (before assets):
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
  and set `<html lang="{{ str_replace('_','-',app()->getLocale()) }}">`.
- [ ] **Step 4: Verify** — `npm run build` passes; open app, toggle OS dark mode with `appearance=system`; no white flash on reload.
- [ ] **Step 5: Commit** — `git add resources/css/app.css resources/views/app.blade.php package*.json && git commit -m "feat(ui): design tokens, fonts, no-flash theme"`

## Task 2: Theme switcher

**Files:** Create `resources/js/components/ThemeSwitch.vue`; modify `AppHeader.vue`/`AppSidebarHeader.vue` to mount it; modify `AppearanceTabs.vue` (keep as settings page control).

- [ ] **Step 1: Component**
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
- [ ] **Step 2:** mount in top bar next to the user menu. **Step 3:** manual check all three modes persist after reload (cookie). **Step 4:** commit.

## Task 3: i18n core (vue-i18n)

**Files:** Create `resources/js/i18n/index.ts`, `locales/en/common.json`, `locales/bn/common.json`, `composables/useLocale.ts`, `components/LanguageSwitch.vue`; modify `app.ts`, `ssr.ts`, `HandleInertiaRequests.php`; create migration, `LocaleController.php`, route; test `tests/Feature/LocaleTest.php`.

- [ ] **Step 1: Install** `npm i vue-i18n`
- [ ] **Step 2: Failing test** `tests/Feature/LocaleTest.php`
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
  Run `php artisan test --filter=LocaleTest` → FAIL.
- [ ] **Step 3: Migration** `$table->string('locale', 5)->nullable()->after('email');` add `'locale'` to `User::$fillable`.
- [ ] **Step 4: Controller + route** (inside auth group)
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
- [ ] **Step 5: Middleware** `SetLocale` (append to `web` group): `app()->setLocale($request->user()?->locale ?? session('locale', config('app.locale')))`. In `HandleInertiaRequests::share` add `'locale' => app()->getLocale(), 'availableLocales' => ['en' => 'English', 'bn' => 'বাংলা']`.
- [ ] **Step 6: Run test** → PASS.
- [ ] **Step 7: Frontend i18n**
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
  `locales/<l>/index.ts` merges the namespace JSONs: `export default { common, nav, dashboard, … }`.
  In `app.ts`: `app.use(i18n)`; after Inertia props are known call `await loadLocale(props.initialPage.props.locale)`; also `watch` shared `locale` prop on navigation.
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
- [ ] **Step 9: `LanguageSwitch.vue`** — dropdown listing `availableLocales`, calls `setLocale`. Mount next to `ThemeSwitch`.
- [ ] **Step 10: Translate shell first:** `common`, `nav` (sidebar labels), auth pages. Commit.

**Translation workflow (applies to all later days):** when you touch a page, extract strings to `en/<ns>.json` first, then add `bn`. A CI-light script `npm run i18n:check` (Task 3b) compares key sets of `en` vs `bn` and fails on missing keys.

## Task 4: App shell & navigation

**Files:** Modify `AppSidebar.vue`, `NavMain.vue`, `AppLayout.vue`, `AppSidebarHeader.vue`; create `components/app/CommandPalette.vue`.

- [ ] Sidebar groups per spec §10 as data (array of `{ labelKey, icon, items:[{labelKey, href, permission?}] }`); collapsible sections, active state from `useCurrentUrl`, icon-rail collapse (existing `sidebar` ui kit).
- [ ] Items for not-yet-built modules are hidden by a `flags` object shared from Laravel (`config('features')`) so the menu grows as phases ship; "Order Notes" → relabelled **Sale Quotations** only when Phase 6 flag on; "Wholesale Products" removed from menu at the same flag.
- [ ] Top bar: breadcrumbs, command palette trigger (`⌘K`: navigate pages, search customers/products/invoices), `ThemeSwitch`, `LanguageSwitch`, user menu.
- [ ] Mobile: sidebar → `Sheet`; bottom safe-area padding.
- [ ] Verify at 360px, light/dark, `bn`. Commit.

## Task 5: Core UI components

Add via shadcn-vue CLI (`npx shadcn-vue@latest add table select tabs popover command calendar textarea switch radio-group progress pagination sonner form`) then restyle to tokens. App-level blocks (each ≤ 80 lines, props typed, no business logic):
`PageHeader` (title, description, actions slot), `FilterBar` (search + chips + date range, emits `update:filters`, syncs to URL query via Inertia), `DataTable` (tanstack; server-side sort/paginate via Inertia; density toggle; mobile card mode via `#mobile-card` slot; empty & loading states), `StatCard` (label, value, delta %, sparkline slot), `MoneyText` (uses `useLocale().money`, red for negative), `StatusBadge` (status → tone map, label from i18n), `ConfirmDialog`, `EmptyState`, `FormSection`. Toasts: `vue-sonner`, hooked to Inertia `flash.success/error` once in `AppLayout`.
- [ ] Build a hidden `/dev/ui` page (local only) showing every component in light/dark/bn to eyeball. Commit.

## Task 6: BarcodeInput (every barcode/SKU field)

**Contract:** `<BarcodeInput v-model="form.barcode" :label="t('products.barcode')" />` renders a text input with a scan icon button inside. Typing always works. Scan fills the model and emits `scanned`. Option `generate` shows a "Generate EAN-13" button (reuses Barcodes page logic). USB/BT wedge: Enter ends input naturally (it's just typing).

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
- [ ] Test (Vitest + @vue/test-utils): typing updates model; clicking scan button shows scanner; emitting `scanned` updates model and emits event.
- [ ] Replace in: product create/edit (barcode + SKU), purchase item SKU (`PurchaseImport/Show.vue` already has scan — switch to component), stock count, stock adjust, supplier-item mapping, any future form. Rule: grep `name="barcode"|sku` fields during each day's review.

## Task 7: ProductSelect (every product search/select)

**Contract:** `<ProductSelect v-model="variant" :mode="'sale'|'purchase'|'any'" @select="addLine" :continuous-scan="false" />`.
- Combobox (reka-ui `Combobox`) with debounced (250ms) search to `GET /products/lookup?q=`; shows image, name, variant, SKU, price (mode-dependent: sale price / last cost), **available stock** (disabled row + "Out of stock" label in `sale` mode unless `allowPreorder`).
- Scan button opens scanner; on scan → `GET /products/lookup?code=` exact match → emit `select`; not found → in `purchase`/`preorder` mode offer **"Create product with this barcode"**; in `sale` mode show "Not in stock / not found".
- `continuous-scan` prop: scanner stays open (POS/stock count), emits one `select` per accepted scan.
- Wedge support via `useBarcodeWedge`: if keystrokes arrive < 35 ms apart and end with Enter, treat as a scan → exact lookup, no debounce search.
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
- Backend: `ProductLookupController@__invoke` (`routes/web.php` + `routes/api.php` mobile twin) returns `[ {variant_id, product_id, name, variant_name, sku, barcode, price, last_cost, available, image} ]`; tests: exact barcode, exact SKU, name search, zero-stock flag, preorder flag.
- Replace: `ProductPicker.vue` (old) usages in `InvoiceForm.vue`, purchase forms, quotation, pre-order, stock adjust/take/transfer, promotions target picker (multi mode), mobile web views. Delete `ProductPicker.vue` after the last usage is swapped.
- [ ] Tests: lookup feature tests; component test for scan → select; wedge burst → single select.

## Task 8: Page patterns (apply to every list/form)

List page = `PageHeader` + `FilterBar` + `DataTable` (+ `EmptyState`). Form page = `PageHeader` + `FormSection`s + sticky bottom action bar. Detail page = header + status stepper + tabs (Overview, Lines, Payments, Timeline). Document timeline component reads `invoice_events`. Each page ships with `en` + `bn` keys.

## Task 9: Dashboard redesign

**Files:** `Dashboard.vue`, `components/dashboard/{KpiRow,SalesChartCard,CashflowCard,StockHealthCard,TopProductsCard,ActionList,PreorderCard,ReceivablePayableCard,RangeSwitch}.vue`, `DashboardController.php` (+ `DashboardSummaryService`, `daily_summaries` later).

Layout (12-col grid, 1 col on mobile):
1. **Header:** greeting, `RangeSwitch` (Today · 7d · 30d · This month · Custom) + compare toggle.
2. **KPI row (6 `StatCard`):** Revenue · Orders · Avg order value · Gross profit · Cash balance · Stock value; each with delta vs previous period and 14-point sparkline.
3. **Row 2 (8/4):** Sales vs Purchases chart (existing series endpoint) | Stock health donut (in/low/out).
4. **Row 3 (4/4/4):** Receivables aging | Payables aging | Pre-order pipeline (awaiting purchase → arrived → ready).
5. **Row 4 (6/6):** Top products (qty/revenue/profit tabs) | Sales by channel/payment.
6. **Action lists (tabs):** Low stock → "Create purchase", Overdue customer dues, Orders to ship, Quotations expiring, Unpaid supplier bills.
Role-aware: widgets declared in a registry `{ id, permission, component }`; super admin sees all; later roles filter. Everything has skeleton loading (deferred Inertia props / partial reloads), empty states, and works in `bn`. Charts: use one lib wrapper `ChartCard` reading CSS vars for colours (`--primary`, `--success`, …) so dark mode just works; verify colour-blind-safe pairs (primary vs. warning, not red/green only).
- [ ] Ship in two steps: (a) new layout fed by existing data (works today, even before inventory ledger); (b) swap data source to `DashboardSummaryService` after Phase 11. Feature test `DashboardTest` extended per widget payload shape.

## Task 10: Quality gates

- `npm run i18n:check` (en/bn key parity), `vue-tsc` (fix existing `route` errors in `Products/Barcodes.vue` by importing the wayfinder route), ESLint, Vitest for inputs, `php artisan test`.
- Manual matrix per page: light/dark × en/bn × 360px/desktop. Lighthouse a11y ≥ 95 on dashboard.
