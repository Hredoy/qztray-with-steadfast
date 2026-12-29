<?php

namespace App\Models\Concerns;

use App\Support\Images;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** One optional picture on the public disk, replaced or removed from the edit form. */
trait HasImage
{
    /** No SVG: an uploaded one could carry script. */
    public const IMAGE_RULES = [
        'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:4096'],
        'remove_image' => ['nullable', 'boolean'],
    ];

    public static function bootHasImage(): void
    {
        static::deleted(fn ($model) => $model->image_path && Storage::disk('public')->delete($model->image_path));
    }

    public function initializeHasImage(): void
    {
        $this->append('image_url');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function saveImage(Request $request): void
    {
        $file = $request->file('image');
        if (! $file && ! $request->boolean('remove_image')) {
            return;
        }
        $old = $this->image_path;
        $this->forceFill(['image_path' => $file ? Images::store($file, $this->getTable()) : null])->save();
        if ($old) {
            Storage::disk('public')->delete($old);
        }
    }
}
