<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Every picture we keep is a compressed WebP, and pages are sent a copy made for the size they show it at. */
class Images
{
    /** Widths that may be asked for; anything else is refused so the cache cannot be flooded. */
    public const WIDTHS = [64, 96, 128, 192, 256, 384, 512, 640, 768, 960, 1200, 1280, 1600, 1920, 2400];

    private const MAX_PIXELS = 40_000_000;

    /** Stores an upload as WebP no wider or taller than $max. A file GD cannot read is kept as it came. */
    public static function store(UploadedFile $file, string $dir, string $disk = 'public', int $max = 1600, int $quality = 82, string $field = 'image'): string
    {
        // Keeping it as it came would keep its metadata too, such as where the photo was taken.
        $size = @getimagesize($file->getRealPath());
        if ($size && $size[0] * $size[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages([$field => __('This picture is too large. Use one under 40 megapixels.')]);
        }
        $webp = self::encode((string) file_get_contents($file->getRealPath()), $max, $max, $quality);
        if ($webp === null) {
            return $file->store($dir, $disk);
        }

        return self::put($webp, $dir, $disk);
    }

    public static function put(string $webp, string $dir, string $disk = 'public'): string
    {
        $path = $dir.'/'.Str::random(40).'.webp';
        Storage::disk($disk)->put($path, $webp);

        return $path;
    }

    /** The picture scaled down to fit the box (never up), or null when it cannot be read. */
    public static function encode(string $bytes, int $maxWidth, int $maxHeight, int $quality = 82, string $format = 'webp'): ?string
    {
        // A small file can claim a huge picture; opening one would take the memory of the whole server.
        $size = @getimagesizefromstring($bytes);
        if (! function_exists('imagewebp') || ! $size || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }
        // A large photo needs far more memory open than it does on disk.
        ini_set('memory_limit', '512M');
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return null;
        }
        imagepalettetotruecolor($image);
        $image = self::upright($image, $bytes);

        $scale = min(1, $maxWidth / imagesx($image), $maxHeight / imagesy($image));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));
        $out = imagecreatetruecolor($width, $height);
        if ($format === 'jpg') {
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        } else {
            imagealphablending($out, false);
            imagesavealpha($out, true);
        }
        imagecopyresampled($out, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        $format === 'jpg' ? imagejpeg($out, null, $quality) : imagewebp($out, null, $quality);

        return ob_get_clean() ?: null;
    }

    /** Phones save photos sideways and note the turn in the file; re-encoding drops the note, so apply it. */
    private static function upright(\GdImage $image, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($bytes, "\xFF\xD8")) {
            return $image;
        }
        $stream = fopen('php://memory', 'r+b');
        fwrite($stream, $bytes);
        rewind($stream);
        $turn = [3 => 180, 6 => -90, 8 => 90][(@exif_read_data($stream) ?: [])['Orientation'] ?? 0] ?? 0;
        fclose($stream);

        return $turn ? imagerotate($image, $turn, 0) : $image;
    }
}
