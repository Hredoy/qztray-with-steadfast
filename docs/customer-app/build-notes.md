# Build notes

## Done
- API: `/api/shop/*` (controllers in `app/Http/Controllers/API/Shop/`), `customer_tokens` migration, `ShopDemoSeeder`, tests in `tests/Feature/Shop/Api*`.
- App: `customer-app/` (Expo SDK 54). Screens in `src/screens/`, store in `src/app.tsx`, no navigation library.

## Run locally (never uses `.env`'s database)
- `.env.apptest` (gitignored, SQLite) must exist. Then `customer-app\apptest.ps1 -Fresh [-Port 8000]`: migrates, seeds, prints a delivery link, serves.
- Data and uploads live in `%USERPROFILE%\.kawaicart-apptest`. No `storage:link`, so product videos do not play locally.
- Phone or emulator: `adb reverse tcp:8000 tcp:8000`, install the `-test` APK.
- App checks: `npm run typecheck`, `npm test` (in `customer-app`).
- Tester reports and what was done about each finding: `test-api.md`, `test-ui.md`, `test-native.md`.

## Build
- `customer-app\build-apk.ps1` -> `customer-app\dist\kawaiicart-<version>.apk` (server https://kawaicart.com).
- `customer-app\build-apk.ps1 -ApiUrl http://127.0.0.1:8000` -> `...-test.apk` (cleartext HTTP allowed only here; package `com.kawaicart.shop.test`, installs beside the real app; includes x86 for emulators).
- Needs Corretto 17 and the Android SDK. Signing key: `%USERPROFILE%\.kawaicart-keys` (`kawaiicart-release.jks`, `password.txt`, alias `kawaiicart`). Back it up: without it no update can be installed over the app. Never commit it.
- New release: raise `version` and `android.versionCode` in `app.json`.

## Before the release APK works
Deploy the API and run the `customer_tokens` migration (owner's approval; not done).

## Not verified or not built
- Never run on an Android device or emulator (no AVD here). Checked instead: a Node script driving the app's API client against the local server, and web exports of the screens.
- Unverified on Android: install and start, image picker and screenshot upload from the UI, secure store, video, share sheet, hardware Back, keyboard behaviour, the Quick view bottom inset.
- Inter / Noto Sans Bengali not bundled (system fonts). Web links do not open the app (paste them instead). Effects are not reduced under battery saver.
- `trustProxies('*')`: confirm only the proxy/CDN can reach the server (architecture.md).
