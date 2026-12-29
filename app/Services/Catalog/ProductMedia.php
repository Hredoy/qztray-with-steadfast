<?php

namespace App\Services\Catalog;

use App\Jobs\CleanProductPhoto;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Images;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** A product's photos and video, for the web and the app alike. */
class ProductMedia
{
    public const MAX_PHOTOS = 8;

    public const PHOTO_RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:10240'];

    public const VIDEO_RULES = ['file', 'mimetypes:video/mp4', 'max:51200'];

    /** @param UploadedFile[] $files */
    public function addPhotos(Product $product, array $files, ?int $variantId = null): void
    {
        $existing = ProductImage::where('product_id', $product->id);
        if ((clone $existing)->count() + count($files) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['images' => __('A product can have at most :max photos.', ['max' => self::MAX_PHOTOS])]);
        }
        $position = (int) $existing->max('position');
        foreach ($files as $file) {
            $this->clean(ProductImage::create([
                'product_id' => $product->id, 'product_variant_id' => $variantId,
                'path' => Images::store($file, 'products', field: 'images'), 'position' => ++$position,
            ]));
        }
    }

    /** Queues the background removal; without a key the photo simply stays as uploaded. */
    public function clean(ProductImage $image): void
    {
        if (config('services.gemini.api_key')) {
            $image->update(['bg_status' => 'pending']);
            CleanProductPhoto::dispatch($image->id)->afterCommit();
        }
    }

    public function useOriginal(ProductImage $image): void
    {
        if ($image->original_path) {
            Storage::disk('public')->delete($image->path);
            $image->update(['path' => $image->original_path, 'original_path' => null, 'bg_status' => null]);
        }
    }

    public function removePhoto(ProductImage $image): void
    {
        Storage::disk('public')->delete(array_filter([$image->path, $image->original_path]));
        $image->delete();
    }

    public function setVideo(Product $product, ?UploadedFile $file): void
    {
        $old = $product->video_path;
        $product->update(['video_path' => $file?->store('products/video', 'public')]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }
    }

    public static function data(Product $product): array
    {
        return [
            'photos' => ProductImage::where('product_id', $product->id)->orderBy('position')->get()->map(fn (ProductImage $i) => [
                'id' => $i->id, 'url' => Storage::disk('public')->url($i->path), 'product_variant_id' => $i->product_variant_id,
                'bg_status' => $i->bg_status, 'has_original' => (bool) $i->original_path,
            ])->all(),
            'video' => $product->video_path ? Storage::disk('public')->url($product->video_path) : null,
        ];
    }
}
