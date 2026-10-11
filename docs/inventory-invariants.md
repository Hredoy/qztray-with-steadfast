# Inventory invariants

Stock is tracked three ways that must agree per variant: `SUM(stock_movements.qty)` = `stock_levels.on_hand` = legacy `product_variants.stock`. Reserved movements must equal `stock_levels.reserved`, and neither on_hand nor reserved may be negative.

## Commands

### `php artisan erp:import-ledger [--dry-run]`

Builds the opening ledger: a `purchase` movement per confirmed purchase-import item, plus one `adjustment` per variant so on_hand equals legacy stock. Idempotent (already-imported items are skipped).

- Run it once when moving an existing database onto the ledger, and again after any legacy-stock edit outside the ledger.
- Always run `--dry-run` first; it writes nothing and prints the counts it would write.
- Exit code: `0` always on success (dry or real); a thrown exception (non-zero) rolls back the transaction.

### `php artisan erp:check-invariants`

Read-only. Prints every violating variant and a final summary.

- Run after `import-ledger`, after each deploy that touches stock code, and on a schedule if you like.
- Exit code: `0` all invariants hold; `1` one or more violations (details on stderr).

## Rollout order

1. Back up the database.
2. `php artisan migrate --force`
3. `php artisan erp:import-ledger --dry-run`, review, then `php artisan erp:import-ledger`
4. `php artisan erp:check-invariants` (must exit 0)
