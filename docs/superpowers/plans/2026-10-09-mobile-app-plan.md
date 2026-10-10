# Mobile App (Expo) — ERP v3 Changes Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax. "M-days" are mobile working days; each is tied to the web/backend Day it depends on (`D<n>` = Day n in `2026-10-09-erp-v3-day-by-day.md`).

**Goal:** Bring the staff mobile app (`mobile/`) to parity with ERP v3 — scan-first product search/entry, sale quotations & sales with stock rules, pre-orders with deposits, purchases/receiving, inventory stock count, customers & loyalty, a redesigned dashboard — in light/dark and English/বাংলা.

**Architecture:** Keep the single-package Expo app, but break the 1,829-line `HomeScreen.tsx` into per-module screens with a small navigator. All data via the versioned mobile API (`/api/mobile`, header `X-Api-Version: 2`); all business rules stay on the server (mobile only previews). Scanner = `expo-camera` `CameraView` behind two shared inputs (`ScanInput`, `ProductSelect`) mirroring the web components.

**Tech Stack:** Expo SDK 54, React Native 0.81, TypeScript, `expo-camera`, `expo-localization`, `i18next` + `react-i18next`, `@react-navigation` (native-stack + bottom-tabs), `@tanstack/react-query`, `expo-haptics`, `expo-av`/`expo-audio` (beep), `@react-native-async-storage/async-storage` (already used), `expo-secure-store` (token), `react-native-gesture-handler`/`reanimated` as required by navigation.

**Spec:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md` · **Backend:** `2026-10-09-backend-architecture.md` §4 · **Web UI:** `2026-10-09-ui-design-system.md`

## Current state (from the repo)

- Expo 54 / RN 0.81, bundle id `com.vamiro.mobile`, `apiBaseUrl` from `app.json` extra; builds via EAS (`mobile/app-release.aab` committed).
- Files: `src/{api.ts, AuthContext.tsx, theme.tsx, Toast.tsx, components.tsx, types.ts, config.ts}` and **two screens**: `LoginScreen.tsx`, `HomeScreen.tsx` (all modules inside it: dashboard, customers, order notes, invoices, products, imports, settings; tab state via `useState`, no navigation library).
- Theme already has `system|light|dark` (`theme.tsx`, AsyncStorage). **No i18n, no camera/scanner, no list virtualization libs, no query cache.**
- Server routes: `routes/api.php` group `mobile` with `mobile.auth` middleware.

## Global Constraints

- Min behaviour parity first: nothing the app does today is removed before its replacement ships (Order Notes screen stays until sale quotations ship, then is renamed — same data).
- App must keep working against the **current** backend until each backend Day lands: every new screen is behind a server-driven `features` object returned by `GET /api/mobile/me` (e.g. `{ preorder: true, quotations: true, stockCount: true }`); missing key = hidden.
- Old app versions in the field must keep working: backend honours v1 payloads (backend plan §4).
- Scanner is optional everywhere: every product/barcode field also accepts typing, picking, and Bluetooth scanner (keyboard wedge).
- Light/dark and `en`/`bn`; minimum touch target 44dp; no hard-coded strings in screens (`t('…')`); Bangla needs `lineHeight ≥ 1.6×fontSize`.
- Camera permission requested only when the scanner opens, with a clear rationale string (Android `CAMERA`, iOS `NSCameraUsageDescription` in `app.json`).
- No secrets in the bundle; token in `expo-secure-store`; HTTPS only.

## Review Focus

- Camera stays on after leaving the screen / app backgrounds (must stop; battery & privacy).
- Same barcode reported many times per second → one accepted scan (dedupe window) and no duplicate lines.
- Unknown barcode on sale (not found / zero stock → blocked with reason) vs purchase/pre-order (offer create product).
- Flaky network while saving a sale/payment: no duplicate documents on retry (idempotency key), clear failed state with retry.
- Bangla text overflow in tab bar/buttons; dark mode contrast; large font accessibility settings.
- Android back button/gesture from nested screens and from the scanner modal.
- Low-end Android: lists with thousands of products must be virtualized and searched server-side.

---

## 1. Target structure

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
Move code out of `HomeScreen.tsx` module-by-module (strangler): each M-day extracts one module into `features/<x>/` and registers it in the navigator; `HomeScreen` shrinks until deleted (M-day 8).

## 2. Navigation (mirrors web sidebar, thumb-friendly)

Bottom tabs (5): **Home · Sales · Scan (center FAB) · Inventory · More**.
- **Sales** stack: Sale Quotations · Sales/Invoices · Pre-orders · (Returns later). Segmented top control, "+" opens create.
- **Scan** FAB: opens the *global quick scan* sheet → result card (product, price, available, last cost if `cost.view`) with actions: *Add to current sale*, *Add to purchase*, *Add to stock count*, *View product*.
- **Inventory** stack: Stock overview · Stock count · Movements · Low stock.
- **More** stack: Customers · Products · Purchases · Purchase Quotations · Suppliers · Demand pool · Reports (lite) · Settings (Theme, Language, Printer, Account).
Tabs/items hidden by server `features` and user permissions (`/me` returns `permissions[]`). Deep links: `vamiro://invoice/123`, `vamiro://scan` (notification taps).

## 3. Scanner (both inputs)

**Engine:** `expo-camera` `CameraView` with `barcodeScannerSettings={{ barcodeTypes: ['ean13','ean8','upc_a','upc_e','code128','code39','code93','itf14','codabar','qr','datamatrix','pdf417'] }}`, `onBarcodeScanned`, `enableTorch`, `zoom`, `facing`, tap-to-focus via `autofocus`. Native decoding is fast; the web's wasm worker is unnecessary.
**Ported logic (`lib/barcode.ts`, identical to web):** GTIN check-digit validation, UPC-E→UPC-A, leading-zero EAN-13→UPC-A normalise, "strong" formats accept on first read, weak formats (code39/codabar/itf) need two identical reads within 4 s.
**Scan session:** dedupe same value for 1.5 s (continuous) / 3 s (single); haptic (`expo-haptics`) + short beep; green flash; counter + last code; **Done** button; torch + zoom slider + camera flip; stops on blur/background (`useIsFocused`, `AppState`); Android back closes scanner.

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
Rule: **no screen renders its own product search or barcode text field** — only these two (same rule as web). Replaces current product search in Invoices/Imports/Products modules.

Tests (Jest + RNTL): normalize/check-digit parity with web vectors (shared fixture JSON: `fixtures/barcodes.json` used by both Vitest and Jest), dedupe window, weak-format double read, scanner unmount stops camera (mock `CameraView`).

## 4. Module changes

| Module | Change | Backend dependency |
|---|---|---|
| Dashboard | New KPI cards (revenue, orders, profit, cash, stock value, deposits held), range switch, period compare, sparkline (`react-native-svg`), action lists (low stock, dues, to-ship, pre-orders ready), pull-to-refresh, skeleton | D78–79 (before that: map existing stats) |
| Products | Variant-aware list/detail (options, price lists, stock per warehouse, last cost if permitted, cost history), edit price (permission), barcode field uses `ScanInput` + generate, image upload | D17–25 |
| Sale quotations (replaces Order Notes) | List, create (customer, lines via `ProductSelect mode=sale`), PDF/WhatsApp share, **Convert to sale** | D47 |
| Sales / Invoices | Create with lines, tax editor, discount, payments (split), totals from server preview endpoint `POST /sales/preview`; stock-blocked UX; Action menu (Move to fulfillment, Ship → courier chooser sheet, Delivered, Return, Cancel+reason); shipments & tracking; legacy invoices show text items | D45–53 |
| Pre-orders | Create (toggle in sale form), inline new product mini-form, deposit entry, status stepper, cancel with refund choice (refund/credit/transfer), allocation view | D58–64 |
| Purchases | List/create with `ProductSelect mode=purchase` + `CostField` (last cost read-only, choose existing/new), receive (full/partial) with scan-to-receive (scan increments received qty), payments | D34–36 |
| Purchase quotations | View/accept status, create from demand (light) | D39–41 |
| Imports (AI) | Stays; becomes a tab in Purchases; SKU field uses `ScanInput` | D32 |
| Inventory | Stock overview (search/scan), **Stock count** (continuous scan increments counted; manual edit; submit as stock take; offline-tolerant draft in AsyncStorage), movements per variant, low-stock list → "create purchase" | D13–16 |
| Customers | Groups, credit/due, ledger, loyalty points, quick collect payment, WhatsApp reminder | D54, 69–72 |
| Demand pool | Read + select → create purchase quotation | D60 |
| Settings | Theme (system/light/dark – exists), **Language** (EN/বাংলা, saved to `users.locale` via `POST /locale` + local), printer (QZ/print jobs exist), density, scanner prefs (beep/haptic/continuous default), app version & update check | D4 |
| Auth | Token in SecureStore, `/me` features+permissions, session expiry handling | D10 |

## 5. Internationalisation & theming

- `i18next` + `react-i18next`; detect via `expo-localization`, user setting wins, persisted in AsyncStorage + synced to server. Namespaces mirror web (`common, nav, dashboard, sales, purchase, inventory, products, customers, settings`). Reuse the **same en/bn JSON keys** as the web where strings match (shared `i18n-keys.md` convention; CI script `scripts/i18n-check.js` compares en/bn parity).
- Fonts: bundle Noto Sans Bengali + Inter via `expo-font` (already a dependency). Format money/dates with `Intl` (`bn-BD`); fall back to manual formatter if Hermes Intl lacks locale data (test on a real low-end device early — M-day 2).
- Theme: extend existing `theme.tsx` tokens to the web palette (indigo accent, zinc neutrals, semantic colours) for both modes; add `useTheme().tokens`; keep `system|light|dark`; status bar sync; chart colours from tokens.

## 6. Networking, offline, safety

- `api/client.ts`: base URL from `app.json` extra, `Authorization`, `X-Api-Version: 2`, `Idempotency-Key` (uuid) on document-creating POSTs, 15 s timeout, typed error `{message, code, errors}`; 401 → sign out.
- React Query: caching, retries (GET only), invalidation after mutations, optimistic UI avoided for money/stock.
- Offline: read-only cache for product lookup (last 500 searched) and a **local queue only for stock-count drafts**; sales/payments require connection (stock rules are server-side). Clear banner when offline.
- Security: SecureStore for token; screenshot not blocked; no PII in logs; certificate pinning not required.

## 7. Day plan (M-days)

| M-day | Depends on | Work | Check |
|---|---|---|---|
| M1 | — | Add deps (`expo-camera`, navigation, react-query, i18next, expo-localization, expo-secure-store, expo-haptics, svg); `app.json` camera permission strings; EAS dev build; branch `mobile-v3` | App boots in dev client; camera permission prompt works |
| M2 | D4 | `i18n/` setup, fonts, `format.ts`; translate nav/auth/settings; Language switch; token tokens for new palette; test Bangla + Intl on low-end device | EN↔বাংলা switch persists; Bangla not clipped |
| M3 | — | `api/` client rewrite (version header, idempotency, SecureStore, `/me` features/permissions); React Query provider; error toast mapping | Login works against current backend; old endpoints still used |
| M4 | D15 | `lib/barcode.ts` + shared fixtures + tests; `ScanInput`, scanner screen/sheet (torch, zoom, flip, dedupe, haptic/beep, lifecycle stop) | Scans EAN-13 reliably; camera stops on blur |
| M5 | D15 | `ProductSelect` + `/products/lookup` hook; global Scan FAB result card; Bluetooth wedge handling | Typing, picking, scanning all return same variant |
| M6 | — | Navigator (tabs + stacks) and component kit; extract **Dashboard** from `HomeScreen` into `features/dashboard` with new cards (existing data) | Dashboard parity + new design, light/dark |
| M7 | — | Extract Customers + Products + Settings modules; barcode/SKU fields → `ScanInput`; product search → `ProductSelect` | No regressions vs current app |
| M8 | — | Extract Invoices + Order Notes + Imports; delete `HomeScreen.tsx`; ship **v-next beta** (EAS internal) | All old features present in new structure |
| M9 | D34–36 | Purchases (list/create/receive/pay), `CostField`, scan-to-receive | Receive a test purchase by scanning |
| M10 | D13–16 | Inventory: stock overview, **Stock count** (continuous scan, draft, submit), movements | Count 5 items by scan, apply on server |
| M11 | D45–46 | Sales create with lines, server totals preview, payment, stock-blocked UX | Sell in-stock item; zero-stock blocked with message |
| M12 | D47 | Sale quotations (rename Order Notes), convert to sale, share | Convert a quotation; stock reserved |
| M13 | D49–50 | Invoice Action menu + courier chooser + shipments/tracking | Ship via chosen courier; status updates |
| M14 | D51–54 | Returns/refund basics, customer ledger/collect payment | Collect due, return item |
| M15 | D58–59 | Pre-order create (toggle, inline new product, deposit) | Pre-order for non-existing product |
| M16 | D62–64 | Pre-order status stepper, allocation view, cancel/refund flows, demand pool (read) | Cancel with credit option works |
| M17 | D69–72 | Customers v2 (groups, loyalty, dues), WhatsApp reminders | Points shown & redeemed |
| M18 | D78–79 | Dashboard v2 data (summaries), role-aware widgets, action lists | Matches web numbers |
| M19 | D65–68 | Promotions applied display (read), coupon entry on sale | Coupon reduces total same as web |
| M20 | — | Accessibility (font scaling, contrast), performance pass (FlatList tuning, image caching), crash reporting, store listing & versioning, release notes | Release candidate AAB/IPA |

M-days 9–19 are scheduled right after their web/backend Day; if a backend Day slips, the module stays hidden by `features`.

## 8. Testing & release

- Jest + RNTL: `lib/barcode`, `ScanInput`, `ProductSelect`, price/qty helpers, i18n key parity; API client (idempotency, 401); navigation smoke.
- Manual device matrix per release: low-end Android (2 GB), mid Android, iPhone; light/dark × en/bn; offline/online; camera permissions denied/granted; Bluetooth scanner.
- Release: EAS build profiles `internal` (beta) → `production`; bump `version` and Android `versionCode`; keep the previous APK/AAB available for rollback; backend keeps v1 payloads for ≥ 2 releases.
- Remove committed `mobile/app-release.aab` from git (use EAS artifacts / GitHub releases) — separate cleanup task in M20.

## 9. Self-review against the request

| Requirement | Where |
|---|---|
| Barcode scan wherever product search/select or barcode field exists | §3, `ProductSelect`, `ScanInput`, M4–M5, M7 |
| Scanner optional (type/select) + Bluetooth scanner | §3 contracts |
| Purchase, sale, inventory, pre-order, quotation, customers/loyalty changes | §4, M9–M17 |
| Order Notes → Sale Quotations; Wholesale removed | §4, M12 (wholesale was never in the app) |
| Tax / no-stock rule / courier chooser / deposit & refund | M11, M13, M15–M16 (server rules, mobile UI) |
| Dark/light + EN/বাংলা + modern minimal | §5, M2, M6 |
| Dashboard redesign | §4, M6, M18 |
| Data safety / old app versions | Global Constraints, §6 |
