<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Catalog\ProductMedia;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Serves the web screens and the mobile API: the API gets the new media list back. */
class ProductMediaController extends Controller
{
    public function __construct(private ProductMedia $media) {}

    public function show(Product $product)
    {
        return response()->json(['data' => ProductMedia::data($product)]);
    }

    public function store(Request $request, Product $product)
    {
        $data = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:'.ProductMedia::MAX_PHOTOS],
            'images.*' => ProductMedia::PHOTO_RULES,
            'product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('product_id', $product->id)],
        ]);
        $this->media->addPhotos($product, $data['images'], $data['product_variant_id'] ?? null);

        return $this->mediaResponse($request, $product);
    }

    public function destroy(Request $request, Product $product, ProductImage $image)
    {
        $this->media->removePhoto($this->own($product, $image));

        return $this->mediaResponse($request, $product);
    }

    /** Which variant a photo shows; empty means all of them. */
    public function assign(Request $request, Product $product, ProductImage $image)
    {
        $data = $request->validate(['product_variant_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('product_variants', 'id')->where('product_id', $product->id)]]);
        $this->own($product, $image)->update(['product_variant_id' => $data['product_variant_id'] ?? null]);

        return $this->mediaResponse($request, $product);
    }

    public function original(Request $request, Product $product, ProductImage $image)
    {
        $this->media->useOriginal($this->own($product, $image));

        return $this->mediaResponse($request, $product);
    }

    public function clean(Request $request, Product $product, ProductImage $image)
    {
        $this->media->clean($this->own($product, $image));

        return $this->mediaResponse($request, $product);
    }

    public function storeVideo(Request $request, Product $product)
    {
        $data = $request->validate(['video' => ['required', ...ProductMedia::VIDEO_RULES]]);
        $this->media->setVideo($product, $data['video']);

        return $this->mediaResponse($request, $product);
    }

    public function destroyVideo(Request $request, Product $product)
    {
        $this->media->setVideo($product, null);

        return $this->mediaResponse($request, $product);
    }

    private function own(Product $product, ProductImage $image): ProductImage
    {
        abort_unless($image->product_id === $product->id, 404);

        return $image;
    }

    private function mediaResponse(Request $request, Product $product)
    {
        return $request->is('api/*') ? $this->show($product->refresh()) : back();
    }
}
