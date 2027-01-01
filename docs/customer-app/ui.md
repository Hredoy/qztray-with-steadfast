# KawaiiCart Android app: UI spec

Visuals: `mockups.html` (sample data). Behaviour and states: `ux.md`. Values follow the web `.shop` palette in `resources/css/app.css`.

## Colour tokens

| Token | Light | Dark | Use |
|-------|-------|------|-----|
| brand | #c2246b (editor) | same source | input to `primary` |
| primary | brand | brand mixed 45% white (#dd87ae) | buttons, price, active tab |
| onPrimary | #ffffff | #2a0f18 | text on primary |
| bg | #fffaf8 | #180d11 | screen |
| card | #ffffff | #25151b | cards, bars, tab bar |
| fg | #351b1b | #fdeef3 | text |
| muted | #fff0f5 | #33202a | search, selected, skeleton |
| mutedFg | #765e60 | #cbaab5 | secondary text (darker than web #826a6b, which is under 4.5:1 on muted) |
| line | #f0dce2 | #48303a | card borders, dividers (decorative) |
| field | #a8868f | #8d6874 | input and radio outlines (3:1) |
| success / bg | #166534 / #dcfce7 | #bbf7d0 / #052e16 | in stock, confirmed |
| warning / bg | #854d0e / #fef3c7 | #fde68a / #451a03 | pre-order, waiting |
| error / bg | #c42b1c / #fde8e6 | #ff8a80 / #3d1614 | rejected, offline, field errors |

Brand is editable: pick `onPrimary` (white or #2a0f18) by contrast at runtime. If brand on `bg` is under 4.5:1, darken it (light) or lighten it (dark) for text.
Status always has words or an icon, never colour alone.

## Type (sp)

Inter for Latin, Noto Sans Bengali for Bangla (bundle both). Scale with system font size.

| Style | Size / weight |
|-------|---------------|
| display (amount due) | 28 / 800 |
| priceLarge | 24 / 800 |
| h1 (product name, banner) | 22 / 700 |
| h2 (app bar) | 20 / 700 |
| h3 (section) | 18 / 800 |
| price | 16 / 800 |
| body, button | 14 / 400, 700 |
| caption, badge, field label | 12 / 400, 600 |
| tab label | 11 / 600 |

Line height 1.5 (Bangla 1.7). Headings 1.3. No fixed-height text boxes. Prices: ৳ with Latin digits, tabular.

## Spacing, radii, size

- Spacing (dp): 4, 8, 12, 16, 24, 32. Screen padding 12, card padding 12, section gap 12, grid gap 12.
- Radii: 6 badge · 12 field, radio, thumbnail · 16 card · 20 banner · 24 button, chip, search (pill).
- Touch targets at least 48 dp, 8 dp apart. Tab bar 58 + system inset. App bar 56.
- Elevation: borders, not shadows; sticky bars use a top border.
- Grid: 2 columns for products, 3 for categories; add a column from 600 dp width.
- Motion: 150 ms press, 300 ms sheet. None when "Remove animations" is on.

## Components

| Component | Variants / states |
|-----------|-------------------|
| AppBar | home (logo, language, theme), back + title + actions, title only |
| TabBar | 5 tabs, active pill, count badges |
| Button | primary, outline, disabled, loading (spinner) |
| IconButton | 48 dp, TalkBack label |
| SearchField, Chip | chip: default, selected (tick) |
| TextField, RadioRow, Checkbox, UploadBox | default, focus (2 dp primary), error (message below), disabled |
| ProductCard | heart off/on, badge, Add / Options / Pre-order / none when out |
| StateBadge | in stock, pre-order, out, status (success, warning, error) |
| Gallery, VariantPicker, QuantityStepper | stepper stops at 1 and 10 |
| BannerSlider, CategoryRail, CategoryTile | tile falls back to first letter |
| LineItem, SummaryCard, OrderCard, OrderStepper, AccountRow | |
| StickyActionBar | Product, Cart, Checkout, Send payment |
| BottomSheet (Quick view), ConfirmDialog (cancel order), Snackbar (added) | |
| Skeleton, EmptyState, ErrorState, OfflineBanner | see `ux.md` states table |

Not drawn in the mockups: Quick view, Register, My payments, policy pages, Delivery details, skeletons, dialogs. Build them from the components above.
