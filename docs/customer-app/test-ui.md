# Customer app UI test (web export, phone size)

Date: 2027-01-01. Not an Android test: **no device or emulator, so the APK has not been run.**

## How it was run

- Web export of the current `customer-app` source, built in a scratch copy with `EXPO_PUBLIC_API_URL=http://127.0.0.1:8000`, served on 127.0.0.1:8081.
- Server: `customer-app\apptest.ps1 -Port 8000` (`.env.apptest`, SQLite confirmed by the script). No `-Fresh`.
- Browser pane at 375x812.
- Web-only stand-ins in the scratch copy: secure store -> localStorage; toast, alert and share captured by script; the photo picker is the browser's file input. Results involving these do not prove Android behaviour.
- Test data added to the apptest database: accounts, orders WEB-000004 to 000007, extra editor sections, a compare-at price, 26 "QA filler" products. Staff approval and balance rejection were done through the app's services. Brand colour was changed and restored.
- `npm test`: ok. Server restarted with checkout off and with storefront off to test those states.

## Rows

| # | Feature | Result | Notes |
|---|---------|--------|-------|
| 1 | Home blocks | Pass | Banner, category rail, rows, product section, text, image (link works) |
| 2 | List, filter, search | Pass | Empty result state; page 2 loads on scroll |
| 3 | Quick view | Pass | Finding 10 |
| 4 | Product page | Pass (partial) | Variants, compare-at, states, arrival note, description. Video and multi-picture gallery not tested (no sample media; no `storage:link`) |
| 5 | Share | Not testable in browser | Share text and URL correct; native share sheet not run |
| 6 | Cart | Pass | Stock error, mixed cart refused, empty state. 20-line / 10-each caps: `npm test` plus qty 10 only |
| 7 | Quote | Pass | Coupon good and bad, zone, deposit and balance. Tax not seeded. Finding 8 |
| 8 | Checkout | **Fail** | Finding 1. Passed: guest and signed in, COD, bKash with and without screenshot, pre-order hides COD, field errors, 6 MB picture refused. Nagad/bank orders, open-order limit and double submit not tested |
| 9 | Order tracking | Pass | Held with pay-by time, checking, confirmed pre-order, cancelled, bad link. Parcels, expired and rejected order not tested |
| 10 | First payment / balance | Pass | Both sent; rejected balance shows reason and offers payment again |
| 11 | Register, sign in/out | **Fail** | Finding 2. Passed: errors, register, stay-signed-in on and off, sign out, revoked token signs out |
| 12 | My orders, cancel, claim | Pass | Claim prompt, claim, mismatch error, cancel with confirm. Findings 5 |
| 13 | My payments | Pass | Accepted, not accepted, being checked, empty |
| 14 | Wishlist | Pass | Heart while signed out is saved after register; remove; empty state |
| 15 | Profile, password | Pass | Photo upload, address save, wrong current password, change. Finding 9 |
| 16 | Policy and custom pages | Pass | |
| 17 | Extra editor sections | Pass | Product, checkout above (cart) and below, order above and below |
| 18 | English / Bangla | **Fail** | Finding 3 |
| 19 | Light / dark, colour, logo, effect | Pass | Colour change applied. Reduce-motion / battery saver not testable |
| 20 | Delivery-details form | **Fail** | Form, errors, success and dead link pass; finding 4 |
| 21 | Invoice PDF | Not testable in browser | App hands the signed link to the system; `curl` on it gave 200 `application/pdf`. PDF viewer not run |

Other states: offline banner and Retry (simulated by failing `fetch`) on cart, lists, orders, payments, quick view: pass. Checkout off hides Cart tab and buy buttons: pass. Storefront off shows "shop is closed": pass (but see finding 4).

Not testable here: install and start, Android photo picker, secure store, video, hardware Back, keyboard behaviour, app links, font scaling, TalkBack.

## Findings

### 1. High: saved "Outside Dhaka" is ignored, order gets the inside-Dhaka charge
Steps: Account > Profile > choose Outside Dhaka > Save. Add an item > Cart > Go to checkout.
Expected: Outside Dhaka selected, ৳120 delivery.
Actual: Inside Dhaka selected, ৳60. WEB-000004 was placed this way.
Cause: `screens/Cart.tsx` Checkout fills only empty draft fields; `emptyDraft.zone` is already `'inside'`, and `zone` is not in `FIELDS`.

### 2. Medium: delivery details stay on the phone after a forced sign-out
Steps: sign in, open Checkout (name, phone, address filled), revoke the token (password change or staff disable), open My orders, then Checkout again.
Expected: signed out and fields empty, as after Sign out.
Actual: "You have been signed out" appears, but the previous account's name, phone, address, thana and district are still filled.
Cause: `app.tsx` `forget()` does not reset the draft; only `signOut()` does.

### 3. Medium: validation messages are English in Bangla
Steps: choose বাংলা; submit Sign in, Create account, Checkout or Delivery details with fields empty.
Expected: Bangla messages.
Actual: "The name field is required.", "The password field confirmation does not match." and so on, under Bangla labels. Custom messages (phone format, wrong password) are Bangla. `lang/bn/validation.php` does not exist (website not checked).

### 4. Medium: with the storefront off, the app blocks delivery-details links
Steps: run with `FEATURE_STOREFRONT=false`, open the app.
Expected: a delivery link still opens its form (website `/d/{token}` and API `delivery/{token}` are not behind the shop switch).
Actual: `App.tsx` replaces every screen with "The shop is closed for now", including Delivery; the paste-a-link box on Account is hidden too. The closed screen was seen in the browser; opening a link in that state cannot be done on web, so that part is from the code.

### 5. Low: claim prompt repeats, claimed orders stay listed as "Orders on this phone"
Steps: place guest orders, sign in, tap Add, sign out, sign in.
Expected: no second prompt for orders already added.
Actual: same prompt each time; the list also stays visible after sign-out.

### 6. Low: checkout error above "Place order" stays after the field is fixed
Steps: place with phone "12", correct it. Expected: message clears. Actual: stays until the next submit.

### 7. Low: "Go to the shop" does not go to the shop home
Steps: open a product from Home, go to an empty Cart or Wishlist, tap "Go to the shop".
Expected: home. Actual: the product page left open in the Home tab.

### 8. Low: a bad coupon removes all totals and line prices
Steps: apply `NOPE` in Cart. Expected: error under the coupon, totals still shown.
Actual: error shown, totals and prices gone, checkout disabled until the field is cleared and applied.

### 9. Low: profile placeholder shows the full name
Steps: open Profile with no photo. Expected: initial, as on Account. Actual: "QA Tester" written in the circle.

### 10. Low: variant picked in Quick view is lost on "View full details"
Steps: pick White, View full details. Expected: White. Actual: first variant (Pink).

### 11. Low: order screen wording and actions
"Save this page's link" is website wording; `ux.md` asks for Copy/Share and only Share exists.

## Differences from mockups.html (cosmetic)

- Sign in: no logo, "Welcome back", "sign in to save this" line (only a toast) or Show-password control.
- Home: translate icon instead of the "বাংলা" pill; "See all" is an outlined button, not a text link.
- Account: radio rows and buttons for language, theme and links instead of single list rows.
- Order: no Placed / Confirmed / Arrived / Shipped / Delivered stepper.
- Checkout: Thana and District stacked, not side by side.

Colours, cards, tab bar, badges and sticky buttons match in light; dark is consistent and readable on the screens viewed.

## Outcome (builder)
- Fixed: findings 1-11 and all the mockup differences listed. Checked in a web export: 1, 2, 4, 8, stepper, sign-in, account rows, Thana/District. The rest by typecheck only.
- 3: `lang/bn/validation.php` added for the rules the shop uses; Bangla website users now see them too.
- 5: claimed orders leave "Orders on this phone". Orders under another number stay and are offered again.
- 11: Copy uses React Native's deprecated core `Clipboard` (no new dependency).
