# Online Store + Pre-order: Design and Phased Plan

Status: **draft, awaiting approval** (2026-12-27). Extends `2026-10-09-erp-v3-and-preorder-design.md`, which left the public storefront out of scope.

## 1. Goal

Customers browse, order and pre-order online, pay by sending money and uploading a screenshot, and staff verify it before anything counts.

**Success:** a web order becomes a normal invoice (or pre-order) in one staff click; no unverified money reaches the cash, customer or stock ledgers.

**Not in this version:** payment gateway, customer accounts/passwords, reviews, wishlist, multi-currency, automatic SMS/WhatsApp messages.

## 2. Approaches

| Option | Trade-off |
|---|---|
| **A. Inside this Laravel app (chosen, proposed)** | One stock, one pre-order engine, no sync. Public traffic reaches the same server as the ERP. |
| B. Separate frontend + API | Better isolation, but a second project, deploy and API to maintain. |
| C. WooCommerce / Shopify + sync | Ready-made shop, but stock and pre-orders would live in two places. |

## 3. Decisions

| Topic | Decision | Source |
|---|---|---|
| Payment | Customer uploads a payment screenshot; staff verify manually | Owner |
| Pre-orders online | Yes | Owner |
| Where it is built | Option A, Inertia/Vue pages with their own shop layout, mobile first, Bangla and English | Proposed |
| Checkout identity | Guest: name, phone, address, thana, district. Customer matched by phone | Proposed |
| Cash on delivery | Allowed for in-stock orders only; pre-orders need a deposit | Proposed |
| Mixed cart | Not allowed: in-stock and pre-order items are ordered separately (an invoice has one `sale_type`) | Code constraint |

## 4. Flow

```
Shop → product → cart → checkout
  → shows bKash/Nagad/bank number and the amount to send
  → customer uploads screenshot (+ TrxID, sender number)
  → web order: "Waiting for verification"
Staff → Web Orders → opens screenshot → checks the money in the bKash/bank statement
  → Approve (amount actually received, cash account) → invoice or pre-order is created
  → Reject (reason) → customer sees it and can upload again
Pre-order: … goods arrive → allocated → customer uploads balance screenshot (or COD) → staff verify → ship
```

## 5. Design

**Web order is a staging record, not an invoice.** New tables:
- `web_orders`: number, secret token hash, type (`normal`/`preorder`), customer details, lines with prices snapshotted, delivery charge, total, status (`pending`/`approved`/`rejected`/`cancelled`), `invoice_id`, reject reason.
- `web_payment_proofs`: web order, screenshot path, file hash, TrxID, sender number, claimed amount, verified amount, status, verified by/at.

Why: `SaleCreator` reserves stock, posts ledgers and enforces the pre-order minimum deposit at creation. Fake or unpaid orders must not do any of that.

**Approval** (one transaction, row lock on the web order so two staff cannot approve twice):
- calls the existing `SaleCreator::create()` with the verified amount as the payment (`deposit` for pre-orders);
- balance proofs call the existing `PreorderDeposits::add()` for pre-orders. In-stock balances use the existing payment collection path;
- stores the TrxID in the payment `ref`;
- received less than the total: an in-stock order keeps the rest as due (COD); a pre-order below the minimum deposit cannot be approved. Received more: record up to the total and handle the excess by hand (`SaleCreator` refuses overpayment);
- must pass the web order's locked prices even if the list price changed since. `SaleCreator` refuses a different price from staff without `prices.edit`, so approval needs a trusted path for this.

**Stock.** The shop shows `on hand − reserved − quantity in pending web orders`. A staff sale can still take the last piece before approval; approval then fails with a clear message and staff contact or refund the customer.

**Products.** New per product: `show_online` (off by default), `online_preorder` (allow pre-order), expected arrival text. Only active variants with a retail price are listed. `preorder_only` products created inline by staff stay hidden until someone turns them on. Images come from `product_images`.

**Prices** are calculated on the server (`PriceResolver`, `PromotionEngine` through `SaleCreator::preview()`), locked on the web order. Coupons work at checkout.

**Tracking.** No login. After checkout the customer gets a secret link (`/o/{token}`) showing status, amount due and upload buttons. No lookup by phone alone, which would expose other people's orders.

**Security.**
- Screenshots: images only (jpg/png/webp), size cap, stored on the private `local` disk, served only to staff with a new `web_orders.manage` permission.
- Rate limits and honeypot on checkout and upload (same pattern as `/d/{token}`).
- Guests never send a price, discount or cost; cost fields never reach shop pages.
- Duplicate file hash or TrxID is flagged in red for staff.
- **A screenshot is easy to fake.** Approve only after seeing the money in the account.

## 6. Phases

Each phase ships on its own behind `FEATURE_STOREFRONT` and ends with tests passing.

| # | Phase | What gets done | Done when |
|---|---|---|---|
| 0 | Ready to sell | Physical stock count applied, `FEATURE_INVENTORY_ENFORCE=true`; prices and photos filled for products going online; give MySQL a real password | Selling above stock is refused |
| 1 | Catalogue | Product online fields; shop home (replaces the Welcome page), category, search, product page | Visitor sees only `show_online` products with correct price and availability |
| 2 | Cart + checkout (in stock) | Cart, checkout form, delivery charge settings, payment numbers settings, screenshot upload, COD, tracking link | A web order appears as pending; no invoice, stock or cash change |
| 3 | Staff verification | Web Orders screen with pending badge, screenshot viewer, approve/reject, duplicate warning | Approve creates exactly one correct invoice, even if clicked twice |
| 4 | Online pre-order | Pre-order button, deposit amount from pre-order settings, approval creates the pre-order and demand | Deposit date drives the existing first-paid-first-served queue |
| 5 | Balance + status | Tracking page shows arrival/ready, balance upload, approval, shipment tracking | A pre-order can go from web to delivered |
| 6 | Launch | Hosting, backups, terms/refund/delivery pages, SEO basics, retire the old `customer-dashboard` page, Meta/Messenger share links | Real test order end to end on the live domain |
| Later | | Staff mobile app verification screen, push/WhatsApp notifications, payment gateway | |

Staff can verify from the web app on a phone until the mobile screen exists.

**Main tests:** guest cannot open another order or any screenshot; price sent by the browser is ignored; double approval creates one invoice; rejected order leaves ledgers untouched; minimum deposit enforced; pre-order blocked from in-stock cart and the reverse.

## 7. Risks

- **Hosting.** The app runs on the shop PC behind a Cloudflare tunnel. The shop is down whenever the PC, power or internet is. Recommendation: move to a small VPS in phase 6 (printing stays on the shop PC and needs separate handling).
- **Manual verification** delays every paid order and grows with volume.
- **Refunds** for cancelled pre-orders are manual, using the existing cancellation flow.

## 8. Needed from the owner (does not block phase 1)

1. Payment numbers/accounts to display (bKash, Nagad, bank).
2. Delivery charge inside and outside Dhaka (or your own zones).
3. Minimum pre-order deposit % (current setting applies).
4. Full payment, delivery charge only, or COD for in-stock orders? Draft assumes full payment or COD.
5. Which products go online first.
