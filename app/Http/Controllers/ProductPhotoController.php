<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\Shop\ShopCatalog;
use App\Support\Feature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** /photo/{width}?variant=|product=|sku= : the picture of whatever a line is about, so any list can show it. */
class ProductPhotoController extends Controller
{
    public function __invoke(Request $request, ShopCatalog $catalog, int $width)
    {
        $variant = match (true) {
            $request->filled('variant') => ProductVariant::find($request->integer('variant')),
            $request->filled('sku') => ProductVariant::where('sku', $request->string('sku'))->first(),
            default => null,
        };
        $product = $variant?->product ?? match (true) {
            $request->filled('product') => Product::find($request->integer('product')),
            $request->filled('sku') => Product::where('sku', $request->string('sku'))->first(),
            default => null,
        };
        // Visitors only get what the shop publishes; staff and the staff app get every product.
        abort_unless($product && (Auth::check() || $this->appUser($request) || (Feature::on('storefront') && $catalog->publishes($product, $variant))), 404);

        $photos = fn () => ProductImage::where('product_id', $product->id)->orderBy('position');
        $path = ($variant ? $photos()->where('product_variant_id', $variant->id)->value('path') : null)
            ?? $photos()->value('path') ?? $product->image_path;
        abort_unless($path, 404);

        return redirect("/img/$width/$path")->header('Cache-Control', 'private, max-age=600');
    }

    private function appUser(Request $request): bool
    {
        $token = $request->bearerToken();

        return $token && ApiToken::findValid($token);
    }
}
