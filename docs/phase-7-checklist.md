# Phase 7 checklist: Promotions go-live

Nothing here changes a sale until a promotion exists, and a discount limit of 100% (the default) blocks nothing.

## Deploy

1. Backup (`php artisan erp:backup`), then `php artisan migrate --force` (adds `promotions`, `promotion_targets`, `promotion_redemptions`).
2. `npm run build`, `php artisan config:clear`.
3. Optional menu flag: `FEATURE_SETTINGS_DISCOUNT_LIMITS=true` (Settings > Discount Limits). The Promotions menu uses the existing `FEATURE_CATALOG`.

## How promotions work

Run order is fixed: item and buy-X-get-Y promotions, then order discounts, then free delivery. Inside each group lower `priority` runs first.

- A promotion with a **coupon code** applies only when the code is entered on the sale; without a code it applies automatically.
- **Item discount**: percent, or a fixed amount per unit, on everything or on chosen products / categories / brands; optional minimum quantity and minimum order.
- **Buy X get Y**: of every X+Y matching units the Y cheapest get the discount (100% = free).
- **Order discount**: percent or fixed, once per sale, when the subtotal after item promotions reaches the minimum.
- **Free delivery**: waives the delivery charge at a minimum order.
- **Stackable off** means "applies alone": it skips any line another promotion already discounted and keeps later promotions off that line (an order discount needs a clean order).
- Limits: total uses, uses per customer, `max_discount`, schedule (start / end). The redemptions log is on each promotion.
- A promotion is applied on top of the manual discount on a line (percent promotions take a percentage of what is left).

## Manual discount limits

Settings > Discount Limits: a default and per-role maximum (percent of the line, or of the order for the order discount). Promotions do not count. Super admins are unlimited; a user takes the highest limit across their roles.

## Verify

- Create a coupon, enter it on a sale form: the sidebar shows the promotion and the same total is stored (`tests/Feature/Promotions/PromotionSaleTest.php` covers preview/store parity).
- Rollback: disable the promotions (list > Disable) or delete them; invoices keep the discount amounts already written to their lines.

## Known gaps

- Usage limits are checked when the sale is priced, not under a lock, so two sales at the very same instant can both use the last redemption.
- Quotations, the POS and the mobile app do not send coupons yet; the mobile API has `POST /api/mobile/sales/preview` ready.
- Customer-group restrictions on a promotion are not modelled (use a coupon code instead).
