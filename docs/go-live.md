# ERP v3 go-live

This is the release note and runbook for the v3 cut-over (all of Phases 0-9). The per-phase checklists (`phase-2` to `phase-8`) hold the detail; this page is the order of play and the rollback.

## What changed

- **Inventory ledger** (`stock_movements`, `stock_levels`): stock is now explainable; `erp:check-invariants` proves it.
- **Products v2**: options and variants, barcodes, price lists, categories / collections, images, Excel import and export.
- **Purchasing v2**: manual purchases, partial receipts, payments, returns, supplier quotations.
- **Sales v2**: line-based invoices, totals, fulfillment state machine, couriers and shipments, returns / exchanges, prints, receivables.
- **Pre-orders**, **Promotions and coupons**, **Customers v2 and Loyalty**, **Reports** (29, CSV / PDF), **Dashboard** with period comparison, **POS** with registers, **Team & Access** (roles / permissions).
- Mobile app 1.1.0: pre-orders (list, deposits, new pre-order), dashboard tiles. Release APK: `mobile/scoopysheet-1.1.0-release.apk` (EAS build `491642c5`; it reports versionName 1.0.0 build 3 because that build was cut before the gradle bump).

## Database

| Name | What it is |
|---|---|
| `scoopysheet` | The live database (the migrated copy of the former `happy`). |
| `scoopysheet_legacy_backup` | The unrelated database that was called `scoopysheet` before (a different POS product). It was copied here before being replaced. Drop it when you are sure you do not need it. |

Backups taken before the cut-over are in `E:\happy-backups\` (`final-20261011-171922\` is the last one: full dumps of `happy` and of the old `scoopysheet`, plus row counts). `happy_v3` is an empty development schema left over from building v3; it can be dropped. The former `happy` database and the temporary rehearsal copy have been dropped.

## Order of play (what was done)

1. Full `mysqldump` of `happy` and of the old `scoopysheet`; dumps verified by restoring them and comparing row counts.
2. **Rehearsal** on a copy (`happy_rehearsal`): `php artisan migrate --force`, then `erp:import-ledger`, `erp:check-invariants`, `erp:migrate-products --apply`, `erp:backfill-shipments --apply`, `erp:migrate-order-notes --apply`, `erp:backfill-customer-ledger --apply`, `erp:backfill-customers --apply`, `erp:build-summaries --all`. A script compared every original column row-by-row; the only differences were the intended ones (variant names normalised with the old text kept in `legacy_variant_name`, purchase status `confirmed` to `received`, `updated_at` touched by the customer backfill).
3. Containers stopped; final dump; the same steps run on the real data; verification; containers rebuilt and started.
4. The old `happy` database and the rehearsal copy were dropped only after the new site answered correctly.

## After go-live: things only you can do

- **Physical stock count** (Inventory > Stock count). Legacy stock is imported as-is and a banner says it is unverified until a count is applied. After that, set `FEATURE_INVENTORY_ENFORCE=true` in `docker-compose.yml` to refuse sales above stock.
- **Duplicate customers**: one phone number is shared by two customers (Customers > Duplicates). Merging is manual and cannot be undone.
- **Old customers start at balance 0** in the customer ledger: legacy COD collection is unknown. See `phase-5-checklist.md` step 8 for the `--assume-delivered-cod-paid` option.
- Create roles for staff (Settings > Team & Access). Existing users are super admins; new users have no permissions until given a role (cashier, report_viewer, customer_manager exist already).
- Retire the old tables later: `php artisan erp:retire-legacy` (report), then `--apply --i-have-a-backup`. Do this only after at least one clean release.

## Rollback

- **Flags** are instant: set the `FEATURE_*` back to `"false"` in `docker-compose.yml` and recreate the containers.
- **Data**: restore the dump in `E:\happy-backups\...\happy.sql` (it recreates the `happy` database). Anything sold after the cut-over would be lost on restore, so prefer fixing forward.
- **Code**: the previous release is the `main` commit before the v3 merge (`e3d752b`). The stopped-and-replaced old containers are gone; to go back, check out `e3d752b`, set `DB_DATABASE` to a restored `happy` and `docker compose up -d --build`.

## Known gaps

- The React Native app has no screens for POS, reports, coupons or loyalty; the API exists.
- `APP_DEBUG` is `true` and `APP_ENV` is `local` in `docker-compose.yml` (pre-existing). Set them to `false` / `production` for a hardened site.
- Usage limits on promotions are checked when the sale is priced, not under a lock.
