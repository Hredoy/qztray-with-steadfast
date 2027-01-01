# KawaiiCart customer app: architecture and build plan

Scope: every row in `features.md`, for shoppers only. Nothing from "The website does not have these".

## 1. Decisions (ADR)

**Status:** proposed.
**Context:** the shop is Inertia-only; there is no customer API. The staff app (`mobile/`) uses staff tokens and must stay untouched.

| Decision | Chosen | Rejected | What we give up |
|---|---|---|---|
| API | `/api/shop/*` in the same Laravel app, calling the existing services | WebView wrapper (cheapest, but not native); separate API service | A second set of controllers to keep in step with the web ones |
| Token | New `customer_tokens` table and one middleware | Sanctum (new dependency, and the password-stamp rule still needs code); reusing `api_tokens` (tied to `users`, a shopper could reach staff routes) | A few dozen lines of our own auth |
| App | Expo SDK 54, plain React Native, no state or navigation library (as in `mobile/`) | Flutter, Kotlin (new stack); React Navigation | We write a small screen stack and Android back handling |
| Native folder | `customer-app/android/` is generated and gitignored; `app.json` is the only source | Committing `android/` as `mobile/` does | Any native change must be expressible in `app.json` |
| Cart | Kept on the phone, as on the web | Server cart | No sync between devices (same as the website) |

## 2. Backend changes

Move logic out of controllers only where web and API both need it; web controllers call the moved code.

| From | To | What |
|---|---|---|
| `ShopAccountController` login/register | `Services/Shop/CustomerSignIn` | Rules, rate-limit keys (shared, so web + app count together), disabled check |
| `ShopAccountController` orders, payments, cancel, claim, favourite toggle, profile save, password save | `Services/Shop/CustomerAccounts` | Row mapping and writes |
| `CheckoutController` item / order / payment validation rules | static rule methods on `Services/Shop/Checkout` | One rule set for both |

Already reusable as is: `ShopCatalog`, `Checkout`, `OrderTracking`, `ShopPages`, `PolicyPages`, `CheckoutSettings`, `DeliveryRequestService`, `/img`, `/photo`.

New: `customer_tokens` migration and model, `CustomerToken` and `ApiLocale` middleware, controllers in `Http/Controllers/API/Shop/` (`CatalogController`, `CheckoutController`, `AccountController`, `DeliveryController`), a route group in `routes/api.php`.

## 3. API

Base `/api/shop`. JSON in and out; uploads are `multipart/form-data`. Every request sends `Accept: application/json` and `Accept-Language: en|bn`.

Auth column: `-` public; `opt` = no header means guest, a bad token is 401 (never silently a guest); `yes` = `Authorization: Bearer <token>`.

Errors everywhere: `401 {message}` bad/expired token; `404 {message}` missing, hidden, or `storefront` flag off (`storefront_checkout` off for quote and place); `422 {message, errors:{field:[..]}}`; `429` with `Retry-After`. Group throttle `120,1,shop-api`; extra limits below.

| Method, path | Auth | Request | 200/201 response | Extra errors, throttle |
|---|---|---|---|---|
| GET `/config` | - | | `{storefront, checkout, name, color, logo, policies[], pages:[{slug,title,title_bn}], methods[], payment:{bkash,nagad,bank,delivery_inside,delivery_outside}}` | Always 200, even with the shop off |
| GET `/home` | - | | `{blocks[]}` (`ShopPages::render` output), `{categories:[{id,name,image}]}` | |
| GET `/products` | - | `?q&category&page` | Laravel paginator of cards `{id,name,image,price,from,variant_id,state}`, 24 a page | |
| GET `/products/{id}` | - | | `ShopCatalog::find` array (also serves quick view) | 404; `120,1,quick-view` |
| GET `/sections/{zone}` | - | zone = product, checkout, order | `{blocks[]}` | 404 unknown zone |
| GET `/pages/{slug}` | - | | `{title,title_bn,blocks[]}` | 404 |
| GET `/policies/{page}` | - | | `{page,text}` | 404 if unwritten |
| POST `/quote` | - | `{items:[{variant_id,qty}], zone, coupon?}` | quote without `pricing`: `{type,deposit,lines[],subtotal,discount_total,tax_total,delivery_charge,total}` | 422 `items.N.qty`, `coupon` |
| POST `/orders` | opt | multipart: `client_key` (uuid), `items[i][variant_id\|qty]`, `zone`, `coupon?`, `name`, `phone`, `address`, `thana`, `district`, `payment_method`, `trx_id?`, `sender?`, `screenshot?` | `201 {token, order}` | 422 incl. open-order limit; `503` if the per-phone lock times out; `10,10,checkout` (bucket shared with web) |
| GET `/orders/{token}` | - | | `OrderTracking::view` + `{methods[]}` (no cod) | 404 |
| POST `/orders/{token}/payments` | - | multipart: `payment_method`, `trx_id?`, `sender?`, `screenshot` | `{order}` | 422 `screenshot` when not payable; `10,10,checkout` |
| POST `/auth/register` | - | `{name,phone,password,password_confirmation}` | `201 {token, account}` | 422 number taken; `5,10,account-register` |
| POST `/auth/login` | - | `{phone,password}` | `{token, account}` | 422 wrong/disabled/too many; `20,1,account-login` + existing per-number limits |
| POST `/auth/logout` | yes | | `204` (deletes this token) | |
| GET `/me` | yes | | `{name,phone,address,thana,district,zone,avatar,wishlist:[ids]}` | |
| POST `/me` | yes | multipart: `name,address?,thana?,district?,zone?,avatar?` | account | 422 `avatar` (2 MB) |
| PUT `/me/password` | yes | `{current_password,password,password_confirmation}` | `204`; this token is re-stamped, all others die | `6,1,account-password` |
| GET `/me/orders` | yes | `?page` | paginator, same fields as the web list but `token` in place of `url` | |
| POST `/me/orders/claim` | yes | `{link}` (link or bare token) | `204` | 422 `link`; `10,10,account-claim` |
| POST `/me/orders/{id}/cancel` | yes | | `204` | 404 not yours; 422 too late |
| GET `/me/payments` | yes | `?page` | paginator `{id,number,date,method,amount,status,trx_id}` | |
| GET `/me/favourites` | yes | | `{products:[card]}` | |
| POST `/me/favourites/{id}` | yes | | `{saved: bool}` | 404 |
| GET `/delivery/{token}` | - | | `204` | 404; `30,1` |
| POST `/delivery/{token}` | - | `{name,phone,address,thana,district,marketing_opt_in?}` | `201` | 404, 422; `30,1` |

No endpoint: share (public URL `/shop/p/{id}`), invoice PDF (open the signed link), cart, sitemap.

## 4. Customer token auth

- `customer_tokens`: `id, customer_account_id (cascade), token_hash (unique, sha256), stamp, last_used_at, timestamps`.
- Token: `Str::random(64)`, returned once. `stamp` = `CustomerAccount::sessionStamp()` at issue.
- Middleware, on every call: find by hash; reject and delete the row if idle over 60 days (same as `ApiToken::findValid`), account `active` is false, or `stamp` differs from the current `sessionStamp()`. This covers staff disable, staff password reset and the shopper's own change, web or app, with no event hooks.
- It calls `Auth::guard('customer')->setUser($account)` only. The default (staff) guard stays empty, so pricing runs exactly as for a web guest or shopper and `current_password:customer` works.
- "Stay signed in" on: token in `expo-secure-store`. Off: memory only.
- A guest tapping the heart: remember the product id in the app, sign in, then save it (the web's `wish`).

## 5. App behaviour

**Guest orders.** On success store `{token, number, placedAt}` in AsyncStorage (newest 20). The account tab shows "Orders on this phone" without sign-in, each opening `GET /orders/{token}`. After sign-in, offer to add them (call `claim` for each; ignore 422). "Open an order link" accepts a pasted `/o/...` or `/d/...` link. The token can view and pay that order, so set `android.allowBackup=false` and never log it.

**Idempotent checkout.** The server already returns the same order for the same `client_key`. The app creates one with `expo-crypto` `randomUUID()` (the key derives the secret link, so it must be random), saves it with the checkout draft **before** sending, reuses it for every retry (timeout, 5xx, app killed), disables the button while sending, and discards it only after 201. Known limit, same as web: if the first send did succeed and the shopper then edits the cart and retries, they get the first order back; the app opens it, so they can see that.

**Screenshot upload.** `expo-image-picker`, images only, `quality 0.8`, appended to `FormData` as `{uri,name,type}`. Server rules stay the authority (jpg/png/webp, 5 MB, 8000 px, private disk). Check size on the phone first for a clear message; keep the form and image after a failed send. Avatar: same, square crop, `quality 0.6`.

**Cart.** Port `lib/cart.ts` to AsyncStorage (20 lines, 10 each, pre-order and in-stock apart). Re-quote on every change; drop stale responses.

**Images.** Port `resources/js/lib/img.ts`: take only the **path** of the returned URL and prefix the app's own server (so local testing works although Laravel builds URLs from `APP_URL`). Width = smallest allowed width >= layout width x pixel ratio. Order lines and cart use `/photo/{w}?variant=`. Video: `expo-video`.

**Home blocks and links.** Render `banner, categories, category_rows, products, text, image`; ignore unknown types. Link mapping: `/`, `/?category=`, `/?q=`, `/shop/p/{id}`, `/pages/{slug}`, `/policy/{x}` open app screens; other `https://` links open the browser.

**en/bn.** Copy `resources/js/i18n/locales/{en,bn}/shop.json` into the app; a `t()` lookup of a few lines. Choice stored on the phone, default from the device. `ApiLocale` middleware sets Laravel's locale from `Accept-Language`, so `lang/bn.json` messages come back in Bangla (built-in validation messages stay English, as on the web today). Owner content uses the `_bn` fields.

**Look.** Colour and logo from `/config`; light/dark follows the phone with a manual toggle; snow-and-hearts with `Animated` (few particles, paused in background, off when "reduce motion" is on). Touch targets 44 dp, accessibility labels on icon buttons.

## 6. App stack and layout

Expo `54.0.37`, React `19.1.0`, RN `0.81.5`, TypeScript (versions as `mobile/`), `newArchEnabled: false` as there.
Runtime additions: `@react-native-async-storage/async-storage`, `expo-secure-store`, `expo-crypto`, `expo-image-picker`, `expo-video`, `react-native-safe-area-context`, `@expo/vector-icons`, `expo-status-bar`. HTTP is `fetch`; share is RN `Share`. No push, analytics or crash SDK.

```
customer-app/
  app.json  package.json  tsconfig.json  .gitignore (android/, node_modules/, *.apk, .env*.local)
  App.tsx              providers + screen stack + bottom tabs (Home, Categories, Wishlist, Cart, Account)
  build-apk.ps1
  assets/
  src/api.ts           fetch wrapper: base URL, headers, 401/422/429
  src/{auth,cart,i18n,theme,img}.ts   src/locales/{en,bn}.json
  src/components/      ProductCard, Blocks, QuickView, Effects, Field, PaymentFields
  src/screens/         Home, Product, Cart/Checkout, Order, SignIn, Orders, Payments, Wishlist, Profile, TextPage, Delivery
```

Also add `customer-app` next to `mobile` in `.dockerignore`, and keep it out of the root eslint/tsc runs.

**Package id:** `com.kawaicart.shop` (matches the real domain; the brand is spelt "KawaiiCart", the domain "kawaicart"). It cannot be changed after shoppers install. The staff app is also labelled "KawaiiCart", so one of the two labels should change.

## 7. Build and signing (this PC)

Server URL: `EXPO_PUBLIC_API_URL`, inlined at bundle time, default `https://kawaicart.com`.

`build-apk.ps1` does: set `JAVA_HOME` to the installed JDK 17 (Corretto) and `ANDROID_HOME=$env:LOCALAPPDATA\Android\Sdk`; `npm ci`; `npx expo prebuild --platform android --clean`; in `android/`, `.\gradlew.bat assembleRelease -PreactNativeArchitectures=armeabi-v7a,arm64-v8a` with signing properties; `apksigner verify --print-certs` and fail if the certificate is the Android debug one; copy to `customer-app/dist/kawaiicart-<version>.apk`.

- No EAS. `prebuild --clean` on every release means `app.json` name, icon, version and `versionCode` always apply (the `mobile/` trap).
- Signing: one release keystore made with `keytool`, stored **outside the repo**. Pass AGP's built-in `-Pandroid.injected.signing.store.file / store.password / key.alias / key.password` (read from env vars or `~/.gradle/gradle.properties`), so no generated file needs editing. Losing the keystore means shoppers must uninstall to update: back it up twice.
- Windows: if CMake hits the 260-character path limit, enable long paths; the repo path is short, so unlikely.

## 8. Testing without touching production

**Warning:** the local `.env` has `APP_URL` set to the live domain and uses a MySQL database. Do not migrate or seed through it until you know where it points. Use a separate `.env.apptest` (gitignored): `APP_ENV=apptest`, SQLite file, `APP_URL=http://127.0.0.1:8000`, its own `APP_KEY`, `FEATURE_STOREFRONT=true`, `FEATURE_STOREFRONT_CHECKOUT=true`, mail log, queue sync, no courier or Meta keys.

```
$env:APP_ENV='apptest'; php artisan migrate --seed --seeder=ShopDemoSeeder; php artisan storage:link; php artisan serve
adb reverse tcp:8000 tcp:8000      # emulator or USB phone
$env:EXPO_PUBLIC_API_URL='http://127.0.0.1:8000'; npx expo run:android
```

- `ShopDemoSeeder`: a few products (variants, pre-order, out of stock), prices, stock, a coupon, checkout numbers, one policy and custom page. It refuses to run outside `apptest`.
- Plain HTTP works in the debug build only. Release builds stay HTTPS-only.
- PHPUnit (SQLite in memory, already configured), `tests/Feature/Shop/Api*Test.php`: each endpoint's happy path and errors; token rejected after disable, password change, idle expiry; staff token refused on shop routes and shop token refused on `/api/mobile/*`; same `client_key` twice gives one order; no cost, stock count, name or phone leaks; other people's orders 404; rate limits; flags off. The existing `Shop` web tests must still pass after the logic moves.
- App: `tsc --noEmit`, one small assert script for cart rules and `img.ts`, and a manual pass of `features.md` rows 1-21 on a real phone, in both languages and themes.

## 9. Security risks

| Risk | Handling |
|---|---|
| Shopper token reaching staff data | Separate table, middleware and guard; cross-refusal tests |
| Order link = view + pay | 160-bit token, view omits name/phone/address, no backup, no logging |
| `trustProxies('*')`: IP limits can be dodged with a forged `X-Forwarded-For` if the origin is reachable directly | Exists today; confirm only the proxy/CDN can reach the server |
| Fake or reused payment screenshots | Unchanged: staff verify; `file_hash` is kept |
| Order spam from scripts (the web honeypot does not help an API) | Existing per-phone, per-IP and throttle limits |
| Account guessing; no OTP, so anyone can register another person's number | Existing login limits; claim still requires the secret link |
| Malicious uploads | Existing `Images` re-encode and size caps |
| Secrets in the APK | None: only the public base URL |
| Old APKs in the field | Only add response fields; never remove or rename one |

## 10. Build order

Each phase ends runnable and tested.

1. **API, read only:** route group, locale, config, catalog, pages, policies; demo seeder; tests.
2. **App shell and browsing:** project, navigation, theme, en/bn, home blocks, list, search, product, quick view, video, share, cart. (Rows 1-6, 16-19.)
3. **Buying:** quote, place with screenshot and idempotency, order tracking, balance payment, guest orders. (Rows 7-10.)
4. **Accounts:** token auth, sign in/up, orders, cancel, claim, payments, wishlist, profile, password. (Rows 11-15.)
5. **Rest and release:** delivery form, pasted links and invoice link, keystore, signed APK, full device pass. (Rows 20-21.)

Production: the API and its one additive migration must be deployed before the released APK works. Deploy only with the owner's approval, after phase 5.

## 11. Open questions for the owner

1. Package id `com.kawaicart.shop` and the app label.
2. Sideloaded APK only, or Google Play too? Play needs account deletion, a privacy policy, an `.aab` and is a separate task.
3. Should tapping `kawaicart.com` links open the app? That needs `/.well-known/assetlinks.json` on production (after the keystore exists). Until then: paste the link.
4. Who keeps the release keystore and its backup.
5. Approval to deploy the API to production.
