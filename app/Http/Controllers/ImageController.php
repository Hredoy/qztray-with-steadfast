<?php

namespace App\Http\Controllers;

use App\Support\Images;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** /img/{width}/{path}: a public picture at the width a page shows it, made once and then kept. */
class ImageController extends Controller
{
    public function __invoke(Request $request, int $width, string $path)
    {
        abort_unless(in_array($width, Images::WIDTHS, true) && ! str_contains($path, '..') && preg_match('/\.(jpe?g|png|webp)$/i', $path), 404);
        // Only public pictures: uploads, and the artwork shipped with the site.
        $source = preg_match('#^(banners|logo)/#', $path) ? public_path($path) : Storage::disk('public')->path($path);
        abort_unless(is_file($source), 404);

        // Link previews on Facebook and Messenger want JPEG.
        $format = $request->boolean('jpg') ? 'jpg' : 'webp';
        $cached = storage_path("framework/cache/images/$width/$path.$format");
        if (! is_file($cached) || filemtime($cached) < filemtime($source)) {
            $bytes = Images::encode((string) file_get_contents($source), $width, $width * 4, 80, $format);
            if ($bytes === null) {
                return response()->file($source);
            }
            File::ensureDirectoryExists(dirname($cached));
            // Written aside and renamed, so a second request never reads half a file.
            File::replace($cached, $bytes);
        }

        return response()->file($cached, [
            'Content-Type' => $format === 'jpg' ? 'image/jpeg' : 'image/webp',
            'Cache-Control' => 'public, max-age=2592000',
        ]);
    }
}
