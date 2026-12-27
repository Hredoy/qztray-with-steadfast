<?php

namespace App\Http\Controllers;

use App\Services\Shop\ShopCatalog;
use App\Support\Feature;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public, unauthenticated storefront. Everything it sends comes from ShopCatalog's whitelist. */
class ShopController extends Controller
{
    public function home(Request $request, ShopCatalog $catalog): Response
    {
        if (! Feature::on('storefront')) {
            return Inertia::render('Welcome');
        }
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'integer']]);

        return Inertia::render('shop/Home', [
            'products' => $catalog->list($filters['q'] ?? null, isset($filters['category']) ? (int) $filters['category'] : null),
            'categories' => $catalog->categories(),
            'filters' => ['q' => $filters['q'] ?? '', 'category' => isset($filters['category']) ? (int) $filters['category'] : null],
        ]);
    }

    public function product(int $id, ShopCatalog $catalog): Response
    {
        abort_unless(Feature::on('storefront'), 404);
        $product = $catalog->find($id);
        abort_if($product === null, 404);

        return Inertia::render('shop/Product', ['product' => $product]);
    }
}
