# Phase 5 checklist: Sales go-live

Owner runbook. Every step is reversible until "enforce on". Do the steps in order; stop at the first failure.
All commands run from the app root on the server. `--dry-run` steps write nothing.

## 0. Rehearse on a COPY first

```
php artisan erp:rehearse-sales --i-know-this-is-a-copy
```

Runs sell / cancel / ship / return (restock, damaged, partial) / exchange / oversell / last-unit scenarios with enforcement
on, checks `erp:check-invariants` after each, and rolls everything back. Every row must say PASS. In production the command
refuses without `--i-know-this-is-a-copy`; do not point it at the live DB unless you accept the brief locks it takes.

## 1. Flag flip order (production)

1. **Backup**: `php artisan erp:backup` (also keep a manual `mysqldump`). Note the file names.
2. **Migrate**: `php artisan migrate --force`.
3. **Import the ledger**: `php artisan erp:import-ledger --dry-run`, read it, then run without `--dry-run`.
4. **Invariants**: `php artisan erp:check-invariants` must exit 0.
5. **Products**: `php artisan erp:migrate-products --dry-run`, review the CSV, then `--apply`.
6. **Shipments**: `php artisan erp:backfill-shipments --dry-run`, review, then `--apply`.
7. **Order notes**: `php artisan erp:migrate-order-notes --dry-run`, review, then `--apply` (idempotent).
8. **Customer ledger**: `php artisan erp:backfill-customer-ledger --dry-run`, review, then `--apply`.
   COD assumption: legacy invoices are SKIPPED by default because we do not know whether their COD was collected, so old
   customers start at balance 0. Pass `--assume-delivered-cod-paid` only if you accept that every delivered legacy invoice
   was collected (it adds a sale + an equal payment, net zero).
9. **Physical stock count** (Stock Count page): count everything, apply. Re-run `erp:check-invariants` (exit 0).
10. **Set menu/module flags in `.env`** (none of these changes data), then `php artisan config:clear`:
    `FEATURE_CATALOG`, `FEATURE_PURCHASING`, `FEATURE_INVENTORY`, `FEATURE_STOCK_*`, `FEATURE_SALES_QUOTATIONS`,
    `FEATURE_SALES_FULFILLMENT`, `FEATURE_SALES_RETURNS`, `FEATURE_CUSTOMERS_RECEIVABLES`, `FEATURE_CUSTOMERS_GROUPS`,
    and the others you want visible. Check the manual list below.
11. **Enforce on**: `FEATURE_INVENTORY_ENFORCE=true` (only after step 9). Sales above available stock are now rejected.
12. **Deprecate wholesale** (optional, last): `FEATURE_SALES_WHOLESALE_DEPRECATED=true` hides Wholesale Products in the
    menu and makes its write routes return 410. Reads still work. Order Notes already swaps to Sale Quotations once
    `FEATURE_SALES_QUOTATIONS=true` (old `/order-notes` GET pages redirect to `/sale-quotations`).

## 2. Rollback

- Flags are instant to undo: set the `FEATURE_*` back to `false` and `php artisan config:clear`. Turning
  `FEATURE_INVENTORY_ENFORCE` off lets sales oversell again (logged as `oversold`); stock never goes negative.
- Data steps (3, 5, 6, 7, 8) are additive and idempotent; undo means restoring the step 1 backup. Anything sold after the
  backup is lost on restore, so prefer rolling back flags and fixing forward.
- Legacy tables stay intact (read-only) until Day 75; nothing here drops them.
- If `erp:check-invariants` fails after go-live: turn enforce off, do not edit stock by hand; investigate with the
  stock movements page and restore from backup only if the drift cannot be explained.
- Known limit: cancelling a PAID invoice reverses the customer-ledger debit but there is no cash refund flow for cancels
  yet; the paid amount stays as customer credit on the ledger. Refund through a return if money must go back.

## 3. Manual browser checks (after step 10, before 11)

- **Sale form**: product search + barcode scan, price auto-fill, discount/tax, payment split, walk-in vs delivery,
  oversell message (after enforce), credit-limit warning.
- **Fulfillment dropdown** (invoice page): Start fulfilling, Ship (courier chooser; for Pathao/Carrybee the
  city -> zone -> area selects load and cascade, with a typed-id fallback if the courier API is down), Mark delivered,
  Return and Cancel (reason required).
- **Returns**: partial return, restock vs damaged, refund to cash account / customer credit, exchange; legacy invoice is
  refund-only.
- **Quotations**: create, send, convert to sale, PDF; old Order Notes redirect.
- **Receivables**: due list, collect payment allocates oldest first, customer statement + PDF, overpayment kept as credit.
- **Prints**: invoice print / PDF, sticker/receipt, quotation PDF.
- **Invoice list**: status chips, filters, bulk actions, legacy invoices still listed and openable.
- Menu: Wholesale Products shows/hides with its flag; Order Notes vs Sale Quotations swap.
