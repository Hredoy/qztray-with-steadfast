<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** /photo/{width}?variant=|product=|sku= : the picture of whatever a line is about, so any list can show it. */
class ProductPhotoController extends Controller
{
    public function __invoke(Request $request, int $width)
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
        abort_unless($product && ($product->show_online || Auth::check() || $this->appUser($request)), 404);

        $photos = fn () => ProductImage::where('product_id', $product->id)->orderBy('position');
        $path = ($variant ? $photos()->where('product_variant_id', $variant->id)->value('path') : null)
            ?? $photos()->value('path') ?? $product->image_path;
        abort_unless($path, 404);

        return redirect("/img/$width/$path")->header('Cache-Control', 'private, max-age=600');
    }

    private function appUser(Request $request): bool
    {
        $token = $request->bearerToken();

        return $token && ApiToken::where('token_hash', hash('sha256', $token))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists();
    }
}
