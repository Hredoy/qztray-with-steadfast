# KawaiiCart customer features: website today, and API status

The customer app uses `/api/shop/*` (`app/Http/Controllers/API/Shop/`) with its own shopper tokens. `app/Http/Controllers/API/Mobile/*` is the staff app's API.
The last column says where each row is served from; none of the app has been run on an Android device yet.

| # | Feature | Web route / page | Logic to reuse | Customer app |
|---|---------|------------------|----------------|--------------|
| 1 | Home page built in the shop editor (banner slider, category rail, category rows, product sections, text, image blocks) | `/` `shop/Home.vue`, `Blocks.vue` | `ShopPages::render`, `ShopCatalog` | done, `/api/shop/*` |
| 2 | Product list, paged (24), category filter, name search | `/?q=&category=&page=` | `ShopCatalog::list`, `categories` | done, `/api/shop/*` |
| 3 | Quick view | `shop/p/{id}/quick` (JSON) | `ShopCatalog::find` | done, `/api/shop/*` |
| 4 | Product page: gallery, video, variants, price + compare-at, in stock / pre-order / out, arrival note, description | `shop/p/{id}` `shop/Product.vue` | `ShopCatalog::find` | done, `/api/shop/*` |
| 5 | Share a product | `Product.vue` | public product URL | done, on the phone only |
| 6 | Cart (kept in the browser; 20 lines, 10 each; pre-order and in-stock not mixed) | `lib/cart.ts` | rules copied to the app | done, on the phone only |
| 7 | Quote: server prices, coupon, delivery by zone, tax, pre-order deposit | `POST checkout/quote` | `Checkout::quote` | done, `/api/shop/*` |
| 8 | Checkout as guest or signed in: cash on delivery, bKash, Nagad, bank; screenshot, trx id, sender; duplicate-submit safe; open-order limits; a signed-in shopper's saved address and zone are filled in | `checkout` `shop/Checkout.vue` | `Checkout::place`, `CheckoutSettings` | done, `/api/shop/*` |
| 9 | Order tracking by secret link: status, stage, pay-by timer, parcels, totals, paid/due | `o/{token}` `shop/Order.vue` | `OrderTracking::view` | done, `/api/shop/*` |
| 10 | Send first payment or balance with a screenshot | `POST o/{token}/pay` | `OrderTracking::sendBalance` | done, `/api/shop/*` |
| 11 | Register / sign in / sign out (phone + password), "stay signed in" | `account/login`, `account/register` | `CustomerAccount`, `ShopAccountController` rules | done, `/api/shop/*` |
| 12 | My orders, cancel before paying, add a guest order by pasting its link | `account` | `ShopAccountController::orders/cancel/claim` | done, `/api/shop/*` |
| 13 | My payments | `account/payments` | `ShopAccountController::payments` | done, `/api/shop/*` |
| 14 | Wishlist (signed in) | `account/favourites` | `favourites()` | done, `/api/shop/*` |
| 15 | Profile: name, photo, delivery address, zone; change password | `account/profile` | `updateProfile`, `updatePassword` | done, `/api/shop/*` |
| 16 | Policy pages (terms, refund, delivery; only those written) and owner's custom pages | `policy/{page}`, `pages/{slug}` | `PolicyPages`, `ShopPages` | done, `/api/shop/*` |
| 17 | Extra editor sections on product, checkout and order pages | shared prop `shop.zone` | `ShopPages::render` | done, `/api/shop/*` |
| 18 | English / Bangla | `POST shop/locale` | `SetLocale`, web locale strings | done, `/api/shop/*` |
| 19 | Light / dark, shop colour and logo from the editor, snow-and-hearts effect | `ShopLayout.vue`, `Effects.vue` | `ShopPages::get` | done, `/api/shop/*` |
| 20 | Delivery-details form sent to a buyer in chat | `d/{token}` `delivery/Form.vue` | `DeliveryRequestService` | done, `/api/shop/*` |
| 21 | Invoice PDF sent to a buyer (signed link) | `i/{invoice}/pdf` | `InvoiceController::publicPdf` | done, opens the link |

`ShopCustomer` guards 12-15. `CheckShopCustomer` signs a shopper out when staff disable the login or the password changes; the app's tokens must obey the same two rules.

Not customer features (left out): `/api/fraud-check` (courier risk lookup), `sitemap.xml`, the retired wholesale pages.

## The website does not have these

- Password reset or OTP ("ask the shop to reset it")
- Account deletion and a privacy policy page (Google Play requires both; a sideloaded APK does not)
- Reviews and ratings
- Several saved addresses (one only)
- Push or SMS notifications about orders
- Loyalty points visible to the customer
- Sort and price filters
- Return / refund request
- Contact or chat button
- Payment gateway (payment is a screenshot that staff check)
- Server-side cart (the cart does not follow the account between devices)
