# Customer API test report (`/api/shop/*`)

**Verdict: no critical or high findings, and no web regression found.** Fix M1 before release. App code was not edited.

## How it was tested
- PHPUnit on in-memory SQLite (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` also exported in the shell). `.env`'s database was never used, and nothing was migrated, seeded or served.
- `tests/Feature/Shop` in the repo: 87 tests, 878 assertions, all pass.
- Full suite on a scratch copy of the working tree without `bootstrap/ssr`: 869 tests, 868 pass, 1 flaky failure (see N2).
- Adversarial probes ran as a temporary test in that scratch copy, outside the repo.
- Web refactor compared line by line with `git diff`.
- Not tested: a real HTTP server, MySQL (locking, collation), real parallel requests, load, the phone app.

## Findings

### M1 (Medium) A token revives after staff disable and re-enable a shopper
`CustomerTokenAuth` deletes a disabled account's token only when that token is used while the account is disabled.
- **Reproduce:** issue a token; staff calls `POST web-orders/accounts/{id}/toggle` twice (off, then on); `GET /api/shop/me` with the old token returns **200**.
- **Impact:** disabling a login because a phone was lost or abused does not sign that phone out. Resetting the password does.
- **Fix:** in `CustomerAccountController::toggle` (and `reset`), delete `CustomerToken::where('customer_account_id', $account->id)`. Add a test that does not call the API between the two toggles.

### L1 (Low) An out-of-range id returns 500
- **Reproduce:** `GET /api/shop/products/99999999999999999999`, and the same id on `POST me/orders/{id}/cancel` and `POST me/favourites/{id}`: **500** (`whereNumber` lets it through to an `int` parameter).
- **Fix:** constrain these routes with `->where('id', '[0-9]{1,18}')`.

### L2 (Low) `phone` sent as an array returns 500 (pre-existing on the web)
- **Reproduce:** `POST auth/register` or `POST orders` with `{"phone":["1"]}`: **500**. The closure casts `(string) $v` after the `string` rule has already failed.
- The same closure was in the web code before this change. The delivery rules have it too (by inspection).
- **Fix:** put `'bail'` first in `Checkout::phoneRules()` and in the `phone` rule of `DeliveryRequestService::rules()`.

### L3 (Low) 404 messages name internal classes, with debug off
- **Reproduce:** `GET orders/nope`, or cancel someone else's order: `{"message":"No query results for model [App\\Models\\WebOrder]."}`.
- **Fix:** in `withExceptions`, return a plain "Not found" for `api/shop/*`.

### L4 (Low) A malformed `Authorization` header is treated as a guest
- **Reproduce:** `POST orders` with `Authorization: Token <valid token>`, `Basic abc` or `Bearer` (no space): **201**, order saved with `account_id = null`. The spec says only a missing header means guest.
- **Fix:** in optional mode, pass as guest only when `$request->header('Authorization') === null`.

### L5 (Low) A retry with the same `client_key` can fail although the order exists
- **Reproduced:** place a bKash order, the shop removes the bKash number, resend the same body: **422** `payment_method`, not the order.
- **By inspection, not reproduced:** `Checkout::place` checks `client_key` only before the phone lock. A retry that arrives while the first request is still running waits for the lock, then runs the stock and open-order checks again and can get 422 ("Out of stock" for the last piece) for an order that succeeded. This code is unchanged from the web.
- **Fix:** repeat the `client_key` check as the first step inside the lock, and look for an existing order before validating the payment method.

### L6 (Low) A password over 200 characters can be set but never used (pre-existing on the web)
- **Reproduce:** `POST auth/register` with a 201-character password: **201**. `POST auth/login` with it: **422**.
- **Fix:** add `max:200` to the register and change-password rules.

## Notes (known or same as the website)
- **N1. Forged `X-Forwarded-For` resets the IP throttles.** Register gave 429, then 422 (allowed) after changing the header. `trustProxies('*')` predates this change (architecture.md section 9). Confirm the origin is reachable only through the proxy.
- **N2. Flaky test, not from this change:** `DeliveryFormTest::test_tampered_token_is_404` replaces the last character with `x`, so it fails when the random token already ends in `x` (about 1 in 62). It failed once in the full run and passed 3 reruns.
- **N3. Stock counts:** `POST quote` answers "Only 3 left.". The web checkout does the same. Product responses carry only `state`.
- **N4.** With `storefront_checkout` off, `GET /config` still returns payment numbers and methods. The app needs them for balance payments.
- **N5.** `mobile/app-release.aab` shows as modified in git. It does not look part of this work; check before committing.

## Checked and holding
- **Auth:** sign-out deletes only that token; password change keeps this token and kills others; password reset and 60 days idle revoke; staff and shopper tokens are refused on each other's routes; `Bearer ` with an empty value is 401.
- **IDOR:** another shopper's orders, payments and cancel are not reachable; claim needs both the secret link and a matching phone.
- **Leaks:** no cost or stock fields in product responses; the order view has no name, phone or address.
- **Validation and uploads:** array or huge `q`, `category`, `coupon`, `link` and scalar `items` give 422 or a normal page; PHP-as-JPG, truncated JPG, GIF and a string avatar give 422.
- **Idempotency:** a plain repeat returns the same order, including for the last piece.
- **Throttles:** register shares one bucket between web and app (web returned 429 after the API used it up).
- **Flags off:** covered by the existing API tests.
- **Web regressions:** rules, rate-limit keys, row mapping, claim, cancel, profile and password behaviour match the old controller code; the web orders list still gets `url` and no `token`.

## The failing `DeliveryFormTest` "form is throttled": pre-existing and environmental
It is not caused by this change.

| Code | `bootstrap/ssr/` present | Result |
|---|---|---|
| `git archive HEAD` export (before the change) | no | 17/17 in the file pass |
| same export | yes (copied from this PC) | **fails**, 404 instead of 429, about 64 s |
| this working tree | yes | **fails** the same way, about 64 s |
| copy of this working tree | no | throttle test passes |

Cause: `config/inertia.php` enables SSR, and this PC has a built, gitignored bundle in `bootstrap/ssr`, but no SSR server runs on port 13714. Each Inertia page waits about 2 s, so 31 requests outlast the 60 s throttle window and the counter resets. The old and new `/d` throttle middleware is the same. A probe with `config(['inertia.ssr.enabled' => false])` also passes.

**Fix:** set `inertia.ssr.enabled` to false for tests (for example read it from an env value that `phpunit.xml` sets).

## Outcome (builder)
- Fixed: M1, L1, L2, L3, L4, L5, L6, N2 and the throttle test. Tests: `ApiRegressionTest`, `CustomerAccountTest`.
- Pre-existing web bugs fixed here too (small): L2, L6, and the lock-time `client_key` check of L5, which the website shares.
- L5: the in-lock check has no test (it needs two requests at once).
- N1 not changed: `trustProxies` predates this work, and narrowing it without knowing the production proxy could give every shopper one IP. Confirm the origin is reachable only through the proxy.
- N3 not changed: same as the website. N4: intended. N5: `mobile/` is outside this work and was not touched.
