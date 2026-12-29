<?php

namespace App\Http\Controllers;

use App\Services\Shop\ShopCatalog;
use App\Support\Erp\PolicyPages;
use App\Support\Erp\ShopPages;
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

        // A search or a category shows the plain product list; the front page shows the owner's sections.
        $front = ! $request->hasAny(['q', 'category', 'page']);

        return Inertia::render('shop/Home', [
            'blocks' => $front ? ShopPages::render(ShopPages::get()['home'], $catalog) : [],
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

        // Facebook and Messenger read these from the HTML; they do not run the page's JavaScript.
        return Inertia::render('shop/Product', ['product' => $product])->withViewData(['og' => [
            'title' => $product['name'],
            'description' => \Illuminate\Support\Str::limit((string) $product['description'], 160),
            'image' => ($product['images'][0] ?? null) ? url('/img/1200/'.ltrim(str_replace('/storage/', '/', (string) parse_url($product['images'][0], PHP_URL_PATH)), '/').'?jpg=1') : null,
        ]]);
    }

    /** The same public fields as the product page, for the quick view window. */
    public function quick(int $id, ShopCatalog $catalog)
    {
        abort_unless(Feature::on('storefront'), 404);
        $product = $catalog->find($id);
        abort_if($product === null, 404);

        return response()->json($product);
    }

    public function page(string $slug, ShopCatalog $catalog): Response
    {
        $page = Feature::on('storefront') ? ShopPages::page($slug) : null;
        abort_if($page === null, 404);

        return Inertia::render('shop/Page', ['title' => $page['title'], 'titleBn' => $page['title_bn'] ?? null, 'blocks' => ShopPages::render($page['blocks'], $catalog)]);
    }

    public function policy(string $page): Response
    {
        abort_unless(Feature::on('storefront') && in_array($page, PolicyPages::published(), true), 404);

        return Inertia::render('shop/Policy', ['page' => $page, 'text' => PolicyPages::get($page)]);
    }

    public function sitemap(ShopCatalog $catalog)
    {
        abort_unless(Feature::on('storefront'), 404);
        $urls = [url('/')];
        foreach (PolicyPages::published() as $page) {
            $urls[] = route('shop.policy', $page);
        }
        foreach (ShopPages::get()['pages'] as $page) {
            $urls[] = route('shop.page', $page['slug']);
        }
        foreach ($catalog->ids() as $id) {
            $urls[] = route('shop.product', $id);
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn ($u) => '<url><loc>'.e($u).'</loc></url>', $urls)).'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
