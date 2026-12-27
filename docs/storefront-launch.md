# Opening the online shop

The code is live with checkout **off**. Do these in order.

1. **Settings → Online Store:** payment numbers, delivery charges, cash on delivery on or off.
2. **Settings → Pre-order:** minimum deposit %. At 0% a pre-order customer pays in full.
3. **Policy pages** (same Online Store screen): copy the drafts below, change them to your real rules, save.
4. **Products:** photo, price, "show online". Count stock, then set `FEATURE_INVENTORY_ENFORCE` to `"true"`.
5. **Turn checkout on:** in `docker-compose.yml` add `FEATURE_STOREFRONT_CHECKOUT: "true"` (app service), then `docker compose up -d --no-build app`.
6. **Real test order:** order one cheap item from your phone, send the money, approve it under Web Orders, check the invoice and your bKash statement, deliver it. Repeat once with a pre-order, including the balance.

## Backups

`scripts\backup.ps1` saves the database and uploaded files to `E:\happy-backups\daily` (newest 14).
To run it every night at 03:00 (PC must be on, Docker running):

```powershell
schtasks /Create /SC DAILY /ST 03:00 /TN "Scoopy backup" /TR "powershell -NoProfile -ExecutionPolicy Bypass -File E:\happy\scripts\backup.ps1"
```

Copy that folder to another drive or cloud account too. To restore, import `db.sql` into an empty database and
copy `files` back into the app container's `storage/app`.

## Hosting

The shop runs on the shop PC behind a Cloudflare tunnel: it is offline whenever the PC, power or internet is.

- **Staying on the PC:** turn off sleep, start Docker Desktop at sign-in, keep the PC on a UPS.
- **Moving to a small VPS:** the same `docker-compose.yml` runs there with its own MySQL; the printer queue stays on the shop PC.
- Either way: MySQL `root` has an empty password. Give it one and set `DB_PASSWORD` before relying on the shop.

## Policy drafts (your rules may differ)

**Terms of sale**
Prices are in Taka. An order is confirmed only after we have checked your payment. If an item is no longer available we will contact you and return your money. We use your name, phone and address only to deliver and support your order.

**Returns and refunds**
Tell us within 3 days of delivery if an item is damaged or wrong, with a photo. We replace it or refund you. Pre-order deposits are returned if we cannot supply the item. Delivery charges are not refunded unless the mistake was ours.

**Delivery**
Inside Dhaka 1–3 days, outside Dhaka 3–5 days after confirmation. Pre-orders are sent after the goods arrive; the expected time is shown on the product page.

## Arranging the shop

Settings → Shop editor (needs the settings permission). Choose a page, drag sections or use the arrows, then Save.
Home and your own pages (`/pages/<address>`) are built entirely from sections. Product, checkout and order pages
keep their working parts; you can add banners, text and pictures above or below them.
Uploaded pictures are on the `storage_data` volume and are included in the nightly backup.
