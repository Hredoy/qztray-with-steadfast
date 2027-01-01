# KawaiiCart customer app: plan

Source: `features.md` (rows 1-21 and the "website does not have these" list). Sizes are rough judgement, not estimates.

## Goal
A separate native Android app, for customers only, that does everything a customer can do on the website.
One shop, one set of data: an order placed in the app looks to staff like a web order.

## Not goals
- No staff features, and no changes to the staff app or its API.
- No iPhone app.
- No redesign of the website or the shop's rules (limits, payment checking, order stages).
- No copy of fraud check, sitemap or the retired wholesale pages.

## Version 1 scope: parity with the inventory
- Browse: home page as built in the shop editor, product list with category and search, quick view, product page, share (rows 1-5).
- Buy: cart, server quote with coupon, delivery, tax and deposit, guest or signed-in checkout with payment screenshot (rows 6-8).
- After buying: order tracking, sending first payment or balance, invoice PDF (rows 9, 10, 21).
- Account: register, sign in and out, orders, cancel, claim a guest order, payments, wishlist, profile, password (rows 11-15).
- Shop content: policy and custom pages, extra editor sections, English and Bangla, light and dark, shop colour, logo and effects (rows 16-19).
- Chat links: order (`o/`), delivery form (`d/`) and invoice links open as today; the app should catch them when installed (rows 9, 20, 21).

Rules for all of it:
- The server decides prices, totals, stock and limits. The app only displays them.
- The new customer API reuses the existing logic listed in `features.md`; the staff API is not used.
- A disabled login or changed password signs the customer out in the app, as on the web.
- Secret order links and payment screenshots are treated as private.
- Each new API endpoint has tests, including "one customer cannot see another's data".

## Missing from the website: recommendations
| Item | Recommendation | Why | Size |
|------|----------------|-----|------|
| Password reset / OTP | Later | Needs a paid SMS service; asking the shop still works | Medium |
| Account deletion and privacy policy | Include now if going on Google Play, otherwise later | Play requires both; a directly shared APK does not | Small |
| Reviews and ratings | Skip | Needs moderation and a web side too | Large |
| Several saved addresses | Later | One address covers ordering today | Medium |
| Push notifications about orders | Later (first after version 1) | Most useful addition, but needs new sending setup and staff events | Medium |
| Loyalty points shown to customer | Later | Owner must first confirm what customers may see | Small |
| Sort and price filters | Later | Search and categories cover version 1; should reach the web too | Small |
| Return / refund request | Skip | A business process to define first; the refund policy page covers it | Large |
| Contact or chat button | Include now (button that opens the shop's chat or phone) | Cheap way to get help, including password resets | Small |
| Payment gateway | Skip | Needs a merchant agreement and changes the web checkout too | Large |
| Server-side cart | Skip | The web does not have it; the cart stays on the phone | Medium |

## Phases
Each phase ends with its API tests passing and a build tried on a real phone.

1. **Foundation and browsing.** New app project, customer API basics, home, list, quick view, product page, share, shop colour and logo, English and Bangla, light and dark.
   Done: everything published in the shop editor shows in both languages and matches the website; staff-only fields (such as cost) never appear in responses.
2. **Cart and checkout.** Cart with the same limits, quote, coupon, guest checkout with all four payment methods and screenshot upload.
   Done: app and web give the same total for the same cart; a double tap or retry on a weak connection makes one order; staff see it like a web order.
3. **After the order.** Tracking, pay-by timer, parcels, first payment and balance, invoice, opening order and delivery links.
   Done: a guest can go from order to fully paid without the website; a link from chat opens the right screen.
4. **Accounts.** Register, sign in, stay signed in, orders, cancel, claim, payments, wishlist, profile, photo, password, contact button.
   Done: rows 11-15 behave as on the web; the two forced sign-out rules work; signed-in checkout fills in the saved address.
5. **Finish and release.** Policy and custom pages, extra editor sections, effects, error and no-connection screens, signing, install and update path; account deletion and privacy policy if Play.
   Done: every row 1-21 is ticked off against the website on a low-end and a recent phone; the signed release installs and updates over the previous one.

## Risks
| Risk | What to do |
|------|------------|
| Web and app drift apart when rules change | Both call the same server logic; keep cart limits in one server response where possible |
| Editor blocks added later are unknown to an installed app | App skips unknown blocks safely; add a minimum-version check |
| Native copy of editor layouts does not look exactly like the web | Agree that same content and order is enough, not pixel match |
| Moving logic out of web controllers breaks the live site | Cover the web behaviour with tests before sharing it |
| Public API abused (fake orders, password guessing, large uploads) | Rate limits, upload checks, same open-order limits as web |
| Old app versions stay in use after an API change | Only add to responses; version the API |
| Directly shared APK has no automatic updates | In-app "update available" notice, or publish on Play |
| Lost signing key means no more updates | Back up the key outside the project |

## Owner decisions needed before phase 1
- Google Play or directly shared APK? This decides account deletion, privacy policy and updates.
- Lowest Android version to support.
- Which chat or phone number the contact button opens.
