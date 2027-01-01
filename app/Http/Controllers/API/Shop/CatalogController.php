<?php

namespace App\Http\Controllers\API\Shop;

use App\Http\Controllers\Controller;
use App\Services\Shop\ShopCatalog;
use App\Support\Erp\CheckoutSettings;
use App\Support\Erp\PolicyPages;
use App\Support\Erp\ShopPages;
use App\Support\Feature;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** Public, read only. Everything about products comes from ShopCatalog's whitelist. */
class CatalogController extends Controller
{
    /** Answers even while the shop is off, so the app can say so. */
    public function config()
    {
        $site = ShopPages::get();
        $open = Feature::on('storefront');

        return response()->json([
            'storefront' => $open,
            'checkout' => $open && Feature::on('storefront_checkout'),
            'name' => config('app.name'),
            'color' => $site['color'],
            'logo' => $site['logo'],
            'policies' => $open ? PolicyPages::published() : [],
            'pages' => $open ? array_map(fn ($p) => ['slug' => $p['slug'], 'title' => $p['title'], 'title_bn' => $p['title_bn'] ?? null], $site['pages']) : [],
            'methods' => $open ? CheckoutSettings::methods() : [],
            'payment' => $open ? Arr::only(CheckoutSettings::get(), ['bkash', 'nagad', 'bank', 'delivery_inside', 'delivery_outside']) : (object) [],
        ]);
    }

    public function home(ShopCatalog $catalog)
    {
        return response()->json(['blocks' => ShopPages::render(ShopPages::get()['home'], $catalog), 'categories' => $catalog->categories()]);
    }

    public function products(Request $request, ShopCatalog $catalog)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'integer']]);

        return response()->json($catalog->list($filters['q'] ?? null, isset($filters['category']) ? (int) $filters['category'] : null));
    }

    public function product(int $id, ShopCatalog $catalog)
    {
        $product = $catalog->find($id);
        abort_if($product === null, 404);

        return response()->json($product);
    }

    public function sections(string $zone, ShopCatalog $catalog)
    {
        abort_unless(in_array($zone, ShopPages::ZONES, true), 404);

        return response()->json(['blocks' => ShopPages::render(ShopPages::get()[$zone], $catalog)]);
    }

    public function page(string $slug, ShopCatalog $catalog)
    {
        $page = ShopPages::page($slug);
        abort_if($page === null, 404);

        return response()->json(['title' => $page['title'], 'title_bn' => $page['title_bn'] ?? null, 'blocks' => ShopPages::render($page['blocks'], $catalog)]);
    }

    public function policy(string $page)
    {
        abort_unless(in_array($page, PolicyPages::published(), true), 404);

        return response()->json(['page' => $page, 'text' => PolicyPages::get($page)]);
    }
}
