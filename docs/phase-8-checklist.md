# Phase 8 checklist: Customers v2 and Loyalty go-live

## Deploy

1. Backup (`php artisan erp:backup`), `php artisan migrate --force`.
   It adds customer profile columns (code, type, email, notes, cached stats, phone key), `loyalty_entries` (+ `customers.loyalty_points`) and `customer_reminders`, and seeds two permissions (`customers.merge`, `loyalty.adjust`) with a `customer_manager` role.
2. `php artisan erp:backfill-customers --dry-run`, read it, then `--apply`. This gives every customer a code and a phone key, rebuilds order stats, and reports how many phone numbers are shared by more than one customer.
3. Customers > Duplicates: review and merge (permission `customers.merge`; existing users are already super admins). Merging cannot be undone: it moves orders, ledger, quotations, returns, pre-order demand and addresses onto the kept customer and adds credit balances.
4. `npm run build`, `php artisan config:clear`.
5. Optional menu flags: `FEATURE_CUSTOMERS_LOYALTY=true` (Loyalty members), `FEATURE_SETTINGS_LOYALTY=true` (Loyalty Management).

## Loyalty

Settings > Loyalty Management: earn rate per ৳100, value of one point, minimum redeem, maximum share of an order payable with points, optional tiers (a customer reaches a tier once total spend passes the amount; the multiplier scales points earned from then on).

- Points are earned when an invoice is **delivered**, on the money the customer paid (not on points they redeemed). A return or cancel takes them back, once.
- Redeeming (sale form, customer with points) records a `loyalty` payment on the invoice and a negative ledger entry.
- "Credit points for past delivered orders" on first switch-on, or the button on the settings page, is idempotent per invoice.
- Manual adjustments need `loyalty.adjust` and a note.

## Segments and reminders

- Customers > Customer segments: champion, loyal, new, regular, at risk, lost, none (rules in `CustomerSegments`), plus filters (type, group, minimum spend, no order for N days, owes money).
- A WhatsApp reminder opens a pre-filled `wa.me` link (edit the message under Receivables) and records who was nudged and when. The message is sent from the staff member's own WhatsApp; there is no API integration.

## Known gaps

- Segments are computed from cached stats, so run `erp:backfill-customers --apply` after bulk data fixes.
- No automatic expiry of points.
- Loyalty is not yet shown or redeemable in the mobile app.
