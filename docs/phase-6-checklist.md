# Phase 6 checklist: Pre-order go-live

Owner runbook. Pre-orders are off until you flip the flag; nothing here changes existing sales.

## 1. Deploy

1. Backup: `php artisan erp:backup` (plus a manual `mysqldump`).
2. `php artisan migrate --force`. It adds `preorder_demands`, `preorder_allocations`, real foreign keys on the quotation / purchase `demand_id` columns, and widens `products.status` to hold `preorder_only`.
3. `npm run build`, then `php artisan config:clear`.

## 2. Settings (before enabling)

Settings > Pre-order & Refund Policy:

- **Default on cancellation**: refund to a cash account, keep as customer credit, or transfer to another pre-order.
- **Minimum deposit %** of the invoice total; creation is refused below it.
- **Non-refundable after quotation accepted**: once any line is ordered from a supplier, the default turns into customer credit.

Choosing anything other than the default when cancelling requires a reason (stored on the invoice event).

## 3. Flags (`.env`)

```
FEATURE_PREORDER_ENABLED=true     # the master switch: sale_type=preorder is refused while false
FEATURE_SALES_PREORDERS=true      # Sales > Pre-orders menu entry (opens Invoices filtered to pre-orders)
FEATURE_SETTINGS_PREORDER=true    # Settings > Pre-order & Refund Policy menu entry
```

## 4. How it flows

| Step | Where | Invoice status |
|---|---|---|
| Create (sale form: Pre-order toggle, optional inline new product, deposit) | Invoices > Create / mobile | `pre_ordered` |
| Request quotation from demand | Demand Pool | `pre_ordered` (demand `quoted`) |
| Accept supplier quotation | Purchase Quotations | `in_procurement` (demand `ordered`) |
| Receive goods (full or partial) | Purchases | `partially_arrived`, then `ready` |
| Move to Fulfillment | Invoice action menu | `fulfilling` (needs `ready` and paid in full, or courier COD) |
| Cancel | Invoice action menu | `cancelled` (refund / credit / transfer) |

- Stock is allocated first paid, first served (`deposit_at`); no deposit goes last. Over-receipt stays free stock.
- Supplier failed (Demand Pool): cancels the selected demand lines; stock held for them moves down the queue. Affected invoices stay open until staff choose what happens to each deposit.
- Revenue and profit are recognised at **delivery**. Until then the deposit is a customer liability (Dashboard > Pre-orders).

## 5. Verify

- `php artisan erp:check-invariants` exits 0 after a test pre-order has been created, received, shipped and after another has been cancelled.
- The 41 tests in `tests/Feature/Preorder` pass.

## 6. Rollback

Set `FEATURE_PREORDER_ENABLED=false`. Existing pre-orders keep working (receive, cancel, fulfil); only new ones are refused.
Migrations are reversible (`down()` drops the two tables and the foreign keys).

## Known gaps

- The React Native app has no pre-order screens yet. The API is ready: `POST /api/mobile/invoices` with `sale_type=preorder`, `GET /api/mobile/preorders`, `POST /api/mobile/preorders/{invoice}/deposit`.
- There is no web "add deposit" button on the invoice page yet (the service `PreorderDeposits` is ready).
- Staff notification on `ready` is an invoice event (`preorder.ready`) and the Dashboard card; there is no push or email.
