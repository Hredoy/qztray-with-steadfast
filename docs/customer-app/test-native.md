# Native Android review (static: source, RN 0.81 internals, both built APKs). Nothing was run on a device.

No startup crash found. Native modules are in the APK, Expo 54 versions match (only `typescript` differs, which is build-only), legacy arch is consistent, and the API shapes match the screens.

## Medium

1. **Saved delivery zone is ignored at checkout (wrong delivery charge).** `customer-app/src/screens/Cart.tsx:128-134` fills name, phone and address from the account, but not `zone`, which stays `inside` (`src/app.tsx:12`). The website prefills it (`resources/js/pages/shop/Checkout.vue`). A shopper saved as "outside" is quoted and charged the inside rate unless they notice.
   Fix: copy `account.zone` into the draft in that effect. `zone` always has a value, so apply it once per account load, not with the "only if empty" test.

2. **Quick view's bottom button sits under the navigation bar.** `customer-app/src/components/QuickView.tsx:49`. Edge-to-edge is on (`edgeToEdgeEnabled=true`, target 36), and RN 0.81 then forces the `Modal` edge-to-edge too. The sheet has no bottom inset, so "Details" or "Add to cart" is partly hidden or hard to tap, mainly with 3-button navigation.
   Fix: `useSafeAreaInsets()` and `paddingBottom: 16 + insets.bottom` on the sheet's `ScrollView` content.

3. **A gap stays above the bottom of the screen after the keyboard closes.** `customer-app/App.tsx:95`. On Android, `KeyboardAvoidingView` handles `keyboardDidHide` with `screenY` = visible-frame height, which excludes the status bar, so a padding of about the status bar height remains. Inferred from `KeyboardAvoidingView.js` and `ReactRootView.java`; confirm on a phone.
   Fix: track `keyboardDidShow`/`keyboardDidHide` and pass `enabled={keyboardOpen}`.

## Low

4. **Product video uses the default `SurfaceView` inside a horizontal pager and a Modal.** `customer-app/src/components/Purchase.tsx:17`. On Android it can draw over neighbouring content, ignore rounded corners or stay black while swiping. Fix: `surfaceType="textureView"` on `VideoView`.

5. **An ended session leaves the delivery details on the phone.** `customer-app/src/app.tsx:115-122`: `forget()` does not reset the draft; only `signOut` does (`app.tsx:247`), although the comment at `app.tsx:119` says they do not stay. Fix: reset the draft in `forget()`.

6. **A retry after a lost response can drop a changed cart.** `customer-app/src/screens/Cart.tsx:147-170`. `client_key` is persisted until a success. If the order was created but the reply was lost (mobile network), and the shopper then edits the cart and places again, the server returns the old order and the app empties the new cart. Fix: clear `draft.client_key` when the cart changes.

7. **A picker failure is silent.** `customer-app/src/components/PaymentFields.tsx:25-27`: `launchImageLibraryAsync` is not caught, so a rejection (no gallery app, activity lost) shows nothing. Fix: `try/catch` and `setError(t('app.failed'))`.

8. **The test APK is signed with the release key, allows cleartext, and has the release's package and versionCode.** `customer-app/build-apk.ps1:28-33`, `customer-app/dist/kawaiicart-1.0.0-test.apk`. If shared by mistake it installs over the real app. Fix: do not distribute it; sign test builds with the debug key or give them an application id suffix.

9. **`docs/customer-app/features.md` is stale.** Rows 1-20 still say the customer API is "none", and the intro says no customer API exists. It also has no row or column for app coverage, and the saved-zone prefill (finding 1) is not listed under row 8.

## Checked, fine

- Release manifest: permissions are INTERNET, VIBRATE, ACCESS_NETWORK_STATE, USE_BIOMETRIC, USE_FINGERPRINT (plus the app's own receiver permission). No camera, microphone or storage. `allowBackup=false`, no cleartext, not debuggable, predictive back off.
- Release APK: release certificate (`CN=KawaiiCart`), ARM ABIs only, bundle points to `https://kawaicart.com`. Keystore and password are outside the repo; APKs are git-ignored.
- FormData `{uri,name,type}` uploads (RN `fetch`), `expo-crypto` `randomUUID`, SecureStore and AsyncStorage use, hardware Back stack, `windowSoftInputMode=adjustResize`.

## Still needs a real phone

Install and start, screenshot and avatar upload (including the avatar crop screen under edge-to-edge), video, keyboard on Checkout on a small screen, Back, and an Android 7-10 device (minSdk 24).

## Outcome (builder)
- Fixed: 1-9. 2, 3, 4 and 7 are Android-only and still need a real phone to confirm.
- 8: test builds now use the package id `com.kawaicart.shop.test`; they are still signed with the release key.
