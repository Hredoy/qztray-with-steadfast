<?php

namespace App\Console\Commands;

use App\Support\Images;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Re-saves pictures uploaded before WebP. Payment screenshots are evidence and are left alone. */
class ConvertImagesToWebp extends Command
{
    protected $signature = 'images:webp {--dry-run : Only count what would change}';

    protected $description = 'Convert stored product, category, brand and avatar pictures to WebP';

    private const COLUMNS = [
        'product_images' => ['path', 'original_path'], 'products' => ['image_path'],
        'categories' => ['image_path'], 'brands' => ['image_path'], 'customer_accounts' => ['avatar_path'],
    ];

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $paths = collect(self::COLUMNS)->flatMap(fn ($columns, $table) => collect($columns)
            ->flatMap(fn ($column) => DB::table($table)->whereNotNull($column)->pluck($column)))
            ->unique()->filter(fn ($p) => preg_match('/\.(jpe?g|png)$/i', $p) && $disk->exists($p))->values();

        if ($this->option('dry-run')) {
            $this->info($paths->count().' pictures would be converted.');

            return self::SUCCESS;
        }
        $done = 0;
        foreach ($paths as $old) {
            $webp = Images::encode((string) $disk->get($old), 1600, 1600);
            if ($webp === null) {
                $this->warn("Skipped, unreadable: $old");

                continue;
            }
            // The old file stays: shop pages may still point at it, and it is the way back.
            $new = preg_replace('/\.(jpe?g|png)$/i', '.webp', $old);
            $disk->put($new, $webp);
            foreach (self::COLUMNS as $table => $columns) {
                foreach ($columns as $column) {
                    DB::table($table)->where($column, $old)->update([$column => $new]);
                }
            }
            $done++;
        }
        $this->info("Converted $done pictures.");

        return self::SUCCESS;
    }
}
