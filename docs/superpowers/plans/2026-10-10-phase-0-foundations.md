# Phase 0 — Safety net & foundations — SDD Plan

**Goal:** Backup + dry-run tooling, then the UI foundation (tokens, theme, i18n, shell, core components) — all on branch `v3` against the isolated clone DB `happy_v3`. Nothing here touches production.

**Source of truth:** day-by-day plan `docs/superpowers/plans/2026-10-09-erp-v3-day-by-day.md` (Phase 0, Days 1–6) and UI plan `docs/superpowers/plans/2026-10-09-ui-design-system.md` (Tasks 1–5, referenced as **UI-n**; exact code for UI-1..UI-3 is in that file at lines 70–268, UI-4 at 269–277, UI-5 at 279–283).
**Spec:** `docs/superpowers/specs/2026-10-09-erp-v3-and-preorder-design.md`

## Global Constraints

- **Isolation (hard rule):** work only on git branch `v3`. `.env` points at DB `happy_v3` (a scrubbed clone). NEVER connect to, migrate, seed or write to database `happy`. Never edit `.env`, never print secrets. Do not call real courier/WhatsApp/AI APIs. `php artisan test` uses sqlite `:memory:` (phpunit.xml) — keep it that way.
- Existing data must survive; IDs never change. Migrations are additive and must have working `down()`.
- Dark mode via `.dark` on `<html>` (existing `useAppearance.ts`, cookie `appearance`); locales `en` (default) and `bn`, fallback `en`. No hard-coded user-facing strings in new/changed `.vue` — `t('…')` with both `en` and `bn` keys.
- Layouts work at 360px, no horizontal page scroll; WCAG AA contrast; honour `prefers-reduced-motion`.
- Never remove an existing route/prop. Existing pages must still render (`npm run build` green, `php artisan test` green, with pre-existing failures noted not hidden).
- Commit after each task with a conventional message ending with the line `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.
- Money columns `decimal(14,2)`; quantities integer.

## Review Focus

- Backup command must not leak DB password on the command line in logs; must work on Windows (Laragon mysqldump path from config/env, not hard-coded).
- Dry-run must be strictly read-only.
- Theme flash on first paint; Bangla line-height/clipping; missing key falls back to English text, never raw key.

---

## Task 1: Backup command + baseline (Day 1)

Create `php artisan erp:backup`: runs `mysqldump` (binary path from `config('erp.mysqldump')` defaulting to env `MYSQLDUMP_PATH`, else `mysqldump` on PATH; pass password via `MYSQL_PWD` env, not argv) to `storage/app/migration-backups/<YYYYmmdd-His>/db.sql`, and writes CSVs (`products, product_variants, purchase_imports, purchase_import_items, invoices, customers`) into the same folder. Prints the folder and per-table row counts. Create `config/erp.php`. Also create `docs/plans/baseline-2026-10-09.md` containing the baseline row counts of `happy_v3` (query via the command's count output) and the data facts from the day-by-day plan Global Constraints.
**Files:** `app/Console/Commands/ErpBackup.php`, `config/erp.php`, `tests/Feature/Erp/BackupCommandTest.php` (sqlite: test the CSV + counts part with the dump step skippable via `--skip-dump`), `docs/plans/baseline-2026-10-09.md`.
**Check:** `php artisan erp:backup` against `happy_v3` produces a folder with db.sql + CSVs; test green.

## Task 2: Dry-run report + VariantNameParser (Day 2)

Create `app/Support/Erp/VariantNameParser.php` and `php artisan erp:dry-run` (read-only). Parser rules: `Key: value` segments → options (e.g. `Color number: 06` → option "Color number" = "06"; `Net content: 10g Color classification: 02 # Natural color` → options "Net content"="10g", "Color classification"="02 # Natural color"); `N#Text` → option "Style" = "N#Text"; any other non-null text → option "Variant" = text; NULL/empty → default variant (no options). Unit-test with those four real strings plus null. `erp:dry-run` prints and writes CSVs (to `storage/app/migration-backups/dry-run-<ts>/`): variant-name parse proposals (all variants), purchase lines not linked to a product variant, variants whose stock differs from total purchased qty, duplicate customer phone numbers, invoice counts by `delivery_status`, variants with sale price 0.
**Files:** `app/Support/Erp/VariantNameParser.php`, `app/Console/Commands/ErpDryRun.php`, `tests/Unit/Erp/VariantNameParserTest.php`, `tests/Feature/Erp/DryRunCommandTest.php`.
**Check:** parser tests green; dry-run runs against `happy_v3` and the output is read-only (no DB writes).

## Task 3: Design tokens, fonts, no-flash theme (Day 3 = UI-1)

Implement UI plan **Task 1** exactly (`docs/superpowers/plans/2026-10-09-ui-design-system.md` lines 70–156): fonts, token blocks in `resources/css/app.css` keeping existing variable names, no-flash script and `<html lang>` in `resources/views/app.blade.php`. Existing uncommitted-in-history CSS content in `app.css` that is not a token block must be preserved.
**Check:** `npm run build` green; dark/light both correct; no flash on reload.

## Task 4: ThemeSwitch + i18n core (Day 4 = UI-2 + UI-3)

Implement UI plan **Task 2** and **Task 3** (lines 158–267): `ThemeSwitch.vue`, `users.locale` migration, `LocaleController`, `SetLocale` middleware registered in the web group, Inertia shared `locale`/`availableLocales`, `vue-i18n` instance with lazy `loadLocale`, `useLocale`, `LanguageSwitch`, `LocaleTest` written first. Add the `npm run i18n:check` script (compares key sets of `en` vs `bn`, exits non-zero on missing keys). Translate `common`, `nav` and auth pages to `bn`. Run the migration only against `happy_v3` (via `.env`), never `happy`.
**Check:** `php artisan test --filter=LocaleTest` green; EN↔বাংলা switch persists after reload; a missing key falls back to English; build green.

## Task 5: App shell, flagged sidebar, command palette (Day 5 = UI-4)

Implement UI plan **Task 4** (lines 269–277). Create `config/features.php` with a flag per new menu entry (all `false`), a `Feature` helper `Feature::on('x')`, share `flags` via `HandleInertiaRequests`. Sidebar renders the CURRENT items unchanged plus a Settings group scaffold; new groups appear only when flags are on. Add `components/app/CommandPalette.vue` (⌘K / Ctrl+K: navigate pages), breadcrumbs, `ThemeSwitch` + `LanguageSwitch` in the top bar. Mobile: sidebar as sheet. Translate nav labels (`en` + `bn`).
**Check:** 360px sidebar sheet works; Ctrl+K opens palette; all existing menu items still present; build green.

## Task 6: Core components + /dev/ui gallery (Day 6 = UI-5)

Implement UI plan **Task 5** (lines 279–283): add shadcn-vue components listed there, restyle to tokens, create app-level blocks `PageHeader, FilterBar, DataTable, StatCard, MoneyText, StatusBadge, ConfirmDialog, EmptyState, FormSection` (each ≤ 80 lines, typed props, no business logic), wire `vue-sonner` toasts to Inertia `flash.success/error` once in `AppLayout`, and a `/dev/ui` gallery route registered only when `app()->environment('local')`. Fix the existing TypeScript `route`-not-found errors in `resources/js/pages/Products/Barcodes.vue` (Day 6 requirement).
**Check:** `/dev/ui` renders in light/dark × en/bn; `npm run build` green; `vue-tsc` errors in `Barcodes.vue` resolved.
