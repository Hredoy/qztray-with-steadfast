<?php

namespace App\Console\Commands;

use App\Support\Images;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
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
        $paths = $this->stored()->filter(fn ($p) => preg_match('/\.(jpe?g|png)$/i', $p) && $disk->exists($p))->values();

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
        $this->info('Moved '.$this->retireOriginals().' originals out of public reach.');

        return self::SUCCESS;
    }

    private function stored(): Collection
    {
        return collect(self::COLUMNS)->flatMap(fn ($columns, $table) => collect($columns)
            ->flatMap(fn ($column) => DB::table($table)->whereNotNull($column)->pluck($column)))->unique();
    }

    /** Deleting a photo only removes its WebP, so an original left public would outlive it. */
    private function retireOriginals(): int
    {
        $public = Storage::disk('public');
        $used = $this->stored()->flip();
        $moved = 0;
        // Every file in the picture folders, not only those a row still leads to.
        foreach (['products', 'categories', 'brands', 'avatars'] as $folder) {
            foreach ($public->files($folder) as $old) {
                if (preg_match('/\.(jpe?g|png)$/i', $old) && ! $used->has($old)) {
                    Storage::disk('local')->put("pre-webp/$old", $public->get($old));
                    $public->delete($old);
                    $moved++;
                }
            }
        }

        return $moved;
    }
}
