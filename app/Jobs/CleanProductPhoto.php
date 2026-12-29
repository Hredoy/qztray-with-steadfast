<?php

namespace App\Jobs;

use App\Models\ProductImage;
use App\Services\GeminiService;
use App\Support\Images;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Replaces a product photo with a white-background copy, keeping the original. */
class CleanProductPhoto implements ShouldQueue
{
    use Queueable;

    public int $timeout = 110;

    public function __construct(public int $imageId) {}

    public function handle(GeminiService $gemini): void
    {
        $image = ProductImage::find($this->imageId);
        if (! $image || $image->bg_status !== 'pending') {
            return;
        }
        $disk = Storage::disk('public');
        $source = $image->original_path ?? $image->path;

        try {
            [$bytes, $mime] = $gemini->cleanProductPhoto($disk->get($source), $disk->mimeType($source) ?: 'image/jpeg');
            $webp = Images::encode($bytes, 1600, 1600);
            $path = 'products/'.Str::random(40).($webp !== null ? '.webp' : ($mime === 'image/png' ? '.png' : '.jpg'));
            $disk->put($path, $webp ?? $bytes);
        } catch (Throwable $e) {
            report($e);
            $image->update(['bg_status' => 'failed']);

            return;
        }

        // Removed by staff while the picture was being made.
        if (! $fresh = ProductImage::find($image->id)) {
            $disk->delete($path);

            return;
        }
        if ($fresh->original_path) {
            $disk->delete($fresh->path);
        }
        $fresh->update(['path' => $path, 'original_path' => $source, 'bg_status' => 'done']);
    }
}
