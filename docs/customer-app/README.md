# KawaiiCart customer app: plan and design for approval

Status: proposed, nothing built.

| Read | What it holds |
|------|---------------|
| [features.md](features.md) | Web features, API status, what the website lacks |
| [mockups.html](mockups.html) | The design, as phone screens (open in a browser) |
| [ux.md](ux.md), [ui.md](ui.md) | Screens, flows, states; colours and components |
| [architecture.md](architecture.md) | API, sign-in, build, testing, security |
| [plan.md](plan.md) | Scope, gaps, phases |

## Approaches
1. **Native Expo app + new `/api/shop/*` in the same Laravel app (recommended).** Real app, reuses the web's services. Costs a second set of controllers.
2. WebView wrapper around the website. Much less work, no API, but it is the website in a frame.
3. Flutter or Kotlin. Same API work, plus a second language in the repo.

## Defaults I will use unless you change them
- Name "KawaiiCart", package `com.kawaicart.shop` (permanent after shoppers install). The staff app has the same label today.
- Direct APK only, no Google Play.
- Same features as the website, nothing more.
- Order links of guest orders are kept on the phone, so a guest can find the order again.
- The APK is built with Gradle on this PC, not on Expo's servers.
- Release signing key is created outside the repo; you keep a backup.
- Touch targets are 48 dp (`ux.md`; this overrides the 44 dp in `architecture.md`).

## Needs your approval later
- Deploying the API to production. The released APK does not work against the live shop until then.
