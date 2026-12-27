# Storefront Phase 1 (Catalogue) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Visitors can browse, search and view the products staff have put online, with correct price and availability. No cart or checkout yet.

**Architecture:** A read-only `ShopCatalog` service turns products into public arrays (an explicit whitelist of fields), a public `ShopController` renders Inertia pages with their own `ShopLayout`, and two new product columns let staff choose what is online. Everything public sits behind `FEATURE_STOREFRONT`.

**Tech Stack:** Laravel 12, Inertia 2, Vue 3 + TypeScript, Tailwind 4, vue-i18n (en/bn), PHPUnit on SQLite.

**Spec:** `docs/superpowers/specs/2026-12-27-ecommerce-storefront-design.md`

## Global Constraints

- Flag `features.storefront` (env `FEATURE_STOREFRONT`), default off. Off: `/` still shows `Welcome`, shop URLs return 404.
- `show_online` is off by default; `online_preorder` is off by default.
- Only active variants with a retail price above 0 are listed.
- Cost, stock quantity, funder and supplier data never reach a shop page.
- Mobile first; every visible string in both `en` and `bn` (`npm run i18n:check` passes).
- Descriptions render as plain text (no `v-html`).
- Migrations are additive.

## Review Focus

1. A product whose variants are all inactive or unpriced: not listed, product URL is 404.
2. A hidden product opened by its direct URL: 404.
3. Pre-orders switched off globally: an `online_preorder` item with no stock shows "Out of stock".
4. Search text containing `%` or `_`: treated literally.
5. A product with no image: a placeholder, not a broken picture.

Items 1–4 are pinned in Task 2/3 tests; item 5 is checked by hand in Task 4.

---

### Task 1: Staff choose what is online

**Files:**
- Create: `database/migrations/2026_12_27_000001_add_storefront_fields_to_products.php`
- Modify: `app/Models/Product.php` (`$fillable`, `$casts`), `app/Http/Controllers/ProductController.php` (`validateProduct`, `productFields`), `resources/js/components/app/ProductForm.vue`, `resources/js/i18n/locales/{en,bn}/products.json`
- Test: `tests/Feature/Shop/ProductOnlineFieldsTest.php`

**Interfaces:**
- Produces: `products.show_online` (boolean, default false), `products.online_preorder` (boolean, default false), `products.arrival_note` (nullable string, 120).

- [ ] **Step 1: Write the failing test** (`RefreshDatabase`, `actingAs($this->superAdmin())`)

```php
public function test_staff_can_put_a_product_online(): void
{
    $p = Product::create(['name' => 'Drop']);
    $this->assertFalse($p->fresh()->show_online);
    $this->assertFalse($p->fresh()->online_preorder);

    $this->put(route('products.update', $p), ['name' => 'Drop', 'show_online' => '1', 'online_preorder' => '1', 'arrival_note' => '2-3 weeks'])
        ->assertSessionHasNoErrors();

    $p->refresh();
    $this->assertTrue($p->show_online);
    $this->assertTrue($p->online_preorder);
    $this->assertSame('2-3 weeks', $p->arrival_note);
}

public function test_an_update_without_the_fields_leaves_them_alone(): void
{
    $p = Product::create(['name' => 'Drop', 'show_online' => true]);
    $this->put(route('products.update', $p), ['name' => 'Drop 2'])->assertSessionHasNoErrors();
    $this->assertTrue($p->fresh()->show_online);
}
```

- [ ] **Step 2:** Run `php artisan test --filter=ProductOnlineFieldsTest`. Expected: FAIL (no such column).
- [ ] **Step 3:** Add the migration, fillable and boolean casts. Validation: `show_online` and `online_preorder` are `['sometimes','boolean']`, `arrival_note` is `['nullable','string','max:120']`; add all three to the `productFields` key list.
- [ ] **Step 4:** In `ProductForm.vue`, add a "Online store" block under status: two checkboxes and the arrival text field (shown when pre-order is ticked). Send booleans as `1`/`0` if the form posts `FormData`. Keys: `products.onlineStore`, `products.showOnline`, `products.allowOnlinePreorder`, `products.arrivalNote`.
- [ ] **Step 5:** Run the test (PASS) and `npm run i18n:check`.
- [ ] **Step 6:** Commit `feat(shop): choose which products are online`.

### Task 2: Public catalogue data

**Files:**
- Create: `app/Services/Shop/ShopCatalog.php`
- Test: `tests/Feature/Shop/ShopCatalogTest.php`

**Interfaces:**
- Consumes: Task 1 columns, `PriceResolver::resolve(ProductVariant)`, `stock_levels` of `Warehouse::default()`, `PreorderSettings::enabled()`.
- Produces:
  - `ShopCatalog::list(?string $search = null, ?int $categoryId = null): LengthAwarePaginator` of cards `{id, name, image: ?string, price: float, from: bool, state: 'in_stock'|'preorder'|'out'}`, 24 per page, newest first.
  - `ShopCatalog::find(int $productId): ?array` = card fields plus `{description, arrival_note, images: string[], variants: [{id, name, price: float, compare_at: ?float, state}]}`; `null` when not visible.
  - `ShopCatalog::categories(): array` of `{id, name}` that have at least one visible product.

Rules: visible = `show_online`, status not `inactive`, at least one sellable variant with a default-list price above 0. Variant state: `on_hand - reserved > 0` → `in_stock`; else `online_preorder` and pre-orders enabled → `preorder`; else `out`. Card state is the best of its variants (`in_stock` > `preorder` > `out`); `price` is the lowest and `from` is true when prices differ. `image` is `image_path`, else the first `product_images` row, as a public disk URL.

Stock held by pending web orders is subtracted in phase 2, inside this service.

- [ ] **Step 1: Write the failing tests** (helper `product(array $productAttrs = [], int $price = 100, int $onHand = 0, bool $active = true): Product`; set `config(['features.preorder_enabled' => true])`)

| Test | Arrange | Assert |
|---|---|---|
| `test_only_online_sellable_priced_products_are_listed` | one visible; one `show_online=false`; one inactive status; one with only an inactive variant; one priced 0 | `list()->total() === 1`; `find()` is `null` for the other four |
| `test_variant_state_follows_stock_and_preorder_settings` | on hand 2 reserved 2, `online_preorder=true` | `preorder`; with `features.preorder_enabled=false` → `out`; on hand 3 reserved 2 → `in_stock` |
| `test_card_shows_lowest_price_and_best_state` | variants 150 (in stock) and 100 (none) | `price === 100.0`, `from === true`, `state === 'in_stock'` |
| `test_search_treats_wildcards_literally` | products "100% Cotton", "Silk" | `list('%')` returns only the cotton one; `list('_')` returns nothing |
| `test_no_internal_fields_leak` | variant with `cost_price`, `last_cost` | `json_encode(find($id))` contains none of `cost`, `stock`, `funder`, `on_hand`, `reserved` |

The last check excludes the literal state value `in_stock`: assert on array keys recursively, not on a substring of the JSON.

- [ ] **Step 2:** Run `php artisan test --filter=ShopCatalogTest`. Expected: FAIL (class missing).
- [ ] **Step 3:** Implement. Filter visibility in the query (so pagination counts are right), eager load variants, images and prices, and build arrays field by field (never `toArray()` on a model). Escape search with `addcslashes($s, '%_\\')` and an explicit `ESCAPE` clause so SQLite and MySQL agree.
- [ ] **Step 4:** Run the tests. Expected: PASS.
- [ ] **Step 5:** Commit `feat(shop): public catalogue service`.

### Task 3: Public routes and flag

**Files:**
- Create: `app/Http/Controllers/ShopController.php`
- Modify: `config/features.php`, `routes/web.php` (the `home` route), `app/Http/Controllers/LocaleController.php`, `docker-compose.yml` (`FEATURE_STOREFRONT: "false"`)
- Test: `tests/Feature/Shop/ShopRoutesTest.php`

**Interfaces:**
- Consumes: `ShopCatalog` (Task 2).
- Produces:
  - `GET /` (`home`) → flag on: `shop/Home` with `products`, `categories`, `filters{q, category}`; flag off: `Welcome`.
  - `GET /shop/p/{id}` (`shop.product`) → `shop/Product` with `product`.
  - `POST /shop/locale` (`shop.locale`) → `LocaleController::update`, open to guests.

- [ ] **Step 1: Write the failing tests** (`config(['features.storefront' => true])` unless stated; guest)

| Test | Assert |
|---|---|
| `test_flag_off_keeps_the_welcome_page_and_hides_the_shop` | flag off: `/` renders `Welcome`; `/shop/p/{id}` is 404 |
| `test_home_lists_products_and_filters` | renders `shop/Home`; `?q=` and `?category=` narrow `products.data` |
| `test_hidden_product_url_is_404` | `show_online=false` → 404 |
| `test_guest_can_switch_language` | post `locale=bn` → redirect, session `locale` is `bn` |
| `test_bad_query_values_do_not_error` | `?category=abc` and a 500-character `q` → 302 or 200, never 500 |

- [ ] **Step 2:** Run `php artisan test --filter=ShopRoutesTest`. Expected: FAIL.
- [ ] **Step 3:** Add `'storefront' => $flag('STOREFRONT')`. Validate `q` (`nullable|string|max:100`) and `category` (`nullable|integer`). Put shop routes under `throttle:120,1`. In `LocaleController`, use `$request->user()?->update(...)`. Create minimal `shop/Home.vue` and `shop/Product.vue` so Inertia's page-exists assertion passes.
- [ ] **Step 4:** Run the tests plus `--filter="LocaleTest|FeatureFlagsTest|ExampleTest"`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(shop): public home and product routes behind FEATURE_STOREFRONT`.

### Task 4: Shop pages

**Files:**
- Create: `resources/js/layouts/ShopLayout.vue`, `resources/js/components/shop/ProductCard.vue`, `resources/js/i18n/locales/{en,bn}/shop.json`
- Modify: `resources/js/pages/shop/Home.vue`, `resources/js/pages/shop/Product.vue`, `resources/js/i18n/locales/{en,bn}/index.ts`

**Interfaces:**
- Consumes: the props from Task 3 and the array shapes from Task 2.

- [ ] **Step 1:** `ShopLayout`: shop name (`page.props.name`), search box, language switch posting to `shop.locale`, footer. No sidebar and no staff links.
- [ ] **Step 2:** Home: category chips, product grid (2 columns on phones, 4 on wide screens), state badge, "from" price, pagination, and an empty state. Product: image gallery, variant buttons with their own price and state, struck-through `compare_at`, arrival note for pre-order, description with `whitespace-pre-line`. No add-to-cart button (phase 2).
- [ ] **Step 3:** Image-less products show a placeholder box with the product name. Images have `alt` text; variant buttons expose `aria-pressed`.
- [ ] **Step 4:** Run `npm run i18n:check && npm run build`. Expected: both succeed.
- [ ] **Step 5:** With `FEATURE_STOREFRONT=true` locally, check in the browser at phone and desktop width, in both languages: home, search, category, a multi-variant product, a product with no image.
- [ ] **Step 6:** Run `php artisan test`. Expected: PASS. Run `graphify update .`.
- [ ] **Step 7:** Commit `feat(shop): catalogue pages`.

## Before switching the flag on (owner, spec phase 0)

Apply the physical stock count, turn on `FEATURE_INVENTORY_ENFORCE`, add prices and photos to the products going online, and set a real database password. Availability shown in the shop is only as accurate as the stock count.
