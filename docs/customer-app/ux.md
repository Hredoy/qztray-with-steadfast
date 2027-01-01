# KawaiiCart customer app (Android): UX

Scope is `features.md` rows 1-21. No customer API exists yet; every screen below depends on it.

## Navigation

Bottom tabs, as on the website's phone layout: **Home · Categories · Wishlist · Cart · Account**.
Each tab keeps its own back stack. Tapping the active tab returns to its root. Badges: wishlist count, cart quantity.

| Tab | Stack |
|-----|-------|
| Home | Home → Product list → Product (Quick view is a bottom sheet over Home, list or Wishlist) |
| Categories | Categories → Product list → Product |
| Wishlist | Wishlist → Product (signed out: Sign in → Register) |
| Cart | Cart → Checkout → Order → Send payment |
| Account, signed in | Account → My orders → Order → Send payment; My payments; Profile; Policy/Page |
| Account, signed out | Account → Sign in → Register; Policy/Page |

- Home has the shop logo and the search field. Category chips sit under it.
- Delivery details is a full screen outside the tabs, opened only by its link.
- App Links: `/o/{token}` → Order, `/d/{token}` → Delivery details, `/shop/p/{id}` → Product, `/pages/*` and `/policy/*` → Page.
  They need `assetlinks.json` on the shop's domain. Invoice links are not claimed, so they open in the browser.
- After an order is placed, Back goes to Home, never back to Checkout.

## Screens

| ID | Screen | Contents |
|----|--------|----------|
| S1 | Home | Editor blocks in order: banner, category rail, category rows, product sections, text, image. With no blocks: rail + latest products |
| S2 | Product list | Search or category results, 24 per page, next page on scroll |
| S3 | Categories | Image grid |
| S4 | Quick view | Gallery, price, state, variants, add to cart, wishlist, "Details" |
| S5 | Product | Gallery and video, variants, price and compare-at, state, arrival note, description, wishlist, share; sticky Buy now / Add bar |
| S6 | Cart | Lines, quantity, remove, coupon, delivery zone, server quote, deposit and balance |
| S7 | Checkout | Delivery fields, payment method, account to send to, screenshot, trx id, sender, Place order |
| S8 | Order | Status, pay-by time, reject reason, arrival, parcels, items, totals, paid and due, Copy/Share link |
| S9 | Send payment | Method, amount, account to send to, screenshot (required), trx id, sender |
| S10 | Sign in | Phone, password, stay signed in, "ask the shop to reset" note |
| S11 | Register | Name, phone, password, confirm |
| S12 | Account | Photo, name, links to S13-S15, language, theme, policy and custom pages, sign out |
| S13 | My orders | Paged list, view, cancel, "Add a guest order" by pasting its link |
| S14 | My payments | Paged list: order, date, method, trx id, amount, status |
| S15 | Profile | Name, photo, address, thana, district, zone; change password |
| S16 | Wishlist | Product grid |
| S17 | Policy / Page | Written policy text or owner's page blocks |
| S18 | Delivery details | Name, phone, address, thana, district, optional offers consent |

## Inventory map

| Row | Screen | Row | Screen |
|-----|--------|-----|--------|
| 1 Home blocks | S1 | 12 My orders, cancel, claim | S13 |
| 2 List, filter, search | S2, S1, S3 | 13 My payments | S14 |
| 3 Quick view | S4 | 14 Wishlist | S16, hearts on S1/S2/S4/S5 |
| 4 Product page | S5 | 15 Profile, password | S15 |
| 5 Share | S5 (Android share sheet) | 16 Policy and custom pages | S17, linked from S12 and Home footer |
| 6 Cart | S6, stored on device | 17 Extra editor sections | S5, S6, S7, S8 (above / below content; checkout page's upper ones on S6, lower on S7) |
| 7 Quote | S6, S7 total | 18 English / Bangla | S12 and Home top bar; all screens |
| 8 Checkout | S7 | 19 Light/dark, colour, logo, effect | Whole app; toggle in S12 and Home top bar |
| 9 Order tracking | S8 | 20 Delivery-details form | S18 |
| 10 First payment / balance | S9 from S8 | 21 Invoice PDF | No app screen: the signed link opens in browser or PDF viewer |
| 11 Register, sign in/out | S10, S11, S12 | | |

## Key flows

**Browse to order.** S1/S3/search → S2 → S5 (or S4) → Add or Buy now → S6 quote → S7 → Place order → S8.
- Buy now on an item already in the cart goes to S6 without raising the quantity.
- A card with several variants shows "Options" and opens S4.
- Limits: 20 lines, 10 each. At 20 lines say "cart is full" (the website silently ignores the tap).
- Create one `client_key` per checkout and keep it, with the form, until the server returns an order. A retry after a timeout then cannot duplicate it.
- Clear the cart only after the server confirms the order.

**Pre-order.** S5 shows the Pre-order badge, arrival note and "Pre-order" button. Adding it to an in-stock cart (or the reverse) is refused with a link to the cart.
S6 shows total, pay now (deposit) and balance. S7 hides cash on delivery. → S8 shows deposit, due and arrival note.

**Online payment and balance.** S7 screenshot is optional: without it S8 shows the pay-by time and "Send payment".
S8 → S9 → submit → S8 shows "being checked" and hides the button. A rejected proof shows the reason and offers S9 again.
The balance is payable only while the server says so (`can_pay`: not after the parcel is booked). It stays available when new checkout is switched off.

**Guest order, later claimed.** Place as guest → S8 offers Copy/Share link ("keep this link"; the app has no address bar).
Later: Account → Sign in or Register **with the same phone number** → S13 → paste the link → the order appears.
A different number, or an order already in another account, shows the server's "does not match" message.

**Wishlist while signed out.** Tap a heart → S10 (or S11) with a line "sign in to save this". The app holds that one product id and saves it after sign-in.
Then it returns to where the shopper was (the website lands on Account). Backing out of sign-in drops the id. The Wishlist tab signed out opens S10.

**Delivery details.** Link in chat → S18 → Send → thank-you state. Needs no account and shows no customer data.

## States per screen

Defaults for every screen:
- Loading: skeleton in the shape of the content; buttons show a spinner and disable while sending.
- Error: message plus Retry; on 429 say to wait; server field errors appear under their fields.
- Offline: banner "No internet". Keep what is already on screen; with nothing to show, a full-screen message with Retry. Never queue orders or payments to send later.

| ID | Loading | Empty | Error | Offline |
|----|---------|-------|-------|---------|
| S1 | Banner and grid skeletons | "No products" | Retry | Loaded page stays; else Retry |
| S2 | Grid skeleton; footer spinner for next page | "Nothing found", link to all products | Retry; next-page retry in footer | Loaded pages stay |
| S3 | Tile skeletons | "No categories", link to all products | Retry | Loaded tiles stay; else Retry |
| S4 | Sheet skeleton | n/a | Close sheet with "couldn't load" | "No internet" in sheet, Retry |
| S5 | Gallery and text skeleton | No photos: name tile | Gone: "not available", go Home; video failure keeps photos | Loaded product stays; Add works, quote waits for S6 |
| S6 | Quote spinner on totals; Checkout disabled | "Cart is empty", shop button | Per line: out of stock, only N left, unavailable, mixed; coupon under coupon; else Retry | Lines editable; no totals; Checkout disabled |
| S7 | Method list skeleton; upload progress | No payment method: "not available" | Field errors, open-order limit, image too big or wrong type; draft kept | Form kept; Place disabled |
| S8 | Status and item skeleton | n/a | Bad link: "order not found" | Last view marked "may be out of date"; Pay disabled |
| S9 | Upload progress | No online method: "not available" | "Cannot be sent now" → refresh S8; image errors | Choice kept; Send disabled |
| S10 | Button spinner | n/a | Wrong number/password, too many attempts | Send disabled |
| S11 | Button spinner | n/a | Number already registered, invalid phone, password under 8 or mismatch | Send disabled |
| S12 | Header skeleton | Signed out: Sign in, Register, language, theme, pages | Retry header; rest works | Language and theme work; sign out needs internet |
| S13 | Card skeletons | "No orders yet" + add-by-link box | Claim mismatch under field; "can no longer cancel" → refresh | Loaded list stays; cancel and claim disabled |
| S14 | Row skeletons | "No payments yet" | Retry | Loaded list stays |
| S15 | Form skeleton; photo upload progress | Blank delivery fields | Field errors, photo over 2 MB, wrong current password | Read-only |
| S16 | Grid skeleton | "Nothing saved yet", shop button | Heart toggle fails: revert and say so | Loaded grid stays; hearts disabled |
| S17 | Text skeleton | "Nothing written yet" | Missing page: "not found" | Loaded text stays |
| S18 | Form skeleton | n/a | "Link no longer valid, ask for a new one"; field errors | Input kept; Send disabled |

App-wide states:
- First start: splash while shop colour, logo, categories and switches load. If that fails, Retry.
- Storefront switched off: "Shop is closed". Checkout switched off: hide Cart tab and buy buttons; S8/S9 still work.
- Session rejected (staff disabled the login or password changed): sign out, say why, open S10. The cart stays.
- Confirm before cancelling an order. Keep S7/S9 input and chosen screenshot if Android kills the app while the photo picker is open.

## Language, theme, access

- Bangla and English switch without restart; send the locale with every request so server messages match. Editor text uses `*_bn` when present.
- Every app string exists in both, including S18 (the web form's consent line is English only).
- Bangla runs longer and taller: wrap, no fixed-height labels, test at 200% font size. Prices stay ৳ with Latin digits, as on the web.
- Light and dark for every screen: follow the system until the user uses the toggle, as the web does.
- Brand colour comes from the editor: choose black or white text on it by contrast, and check 4.5:1 in both themes.
- All targets at least 48×48 dp, 8 dp apart (web uses 40-44 px in places; do not copy).
- Status is never colour alone. Label icon buttons for TalkBack and announce added-to-cart and errors.
- Snow-and-hearts effect: behind content, never takes touches, off with "Remove animations" or battery saver. The banner stops auto-sliding then too.
- Uploads: use the system photo picker; convert or shrink images to meet type and size limits.

## Open question

- A guest who does not copy the link has no way back to the order: the website leans on browser history, the app has none. Keeping guest order links on the device would fix it, but is not in the inventory. Decide before build.

## Ideas (not in scope)

- Keep recent guest order links on the device (see above).
- Order status push notifications; password reset by OTP.
- Account deletion and privacy policy (needed if it ships on Google Play).
