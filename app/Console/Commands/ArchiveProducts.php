<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Starts a fresh product list without destroying anything. Every product that is active today is marked inactive and its
 * variants are disabled, so they drop out of sale, search and pickers while invoices, purchases, stock and costs keep
 * pointing at them. Their SKUs get an "~A<id>" suffix and their barcodes are cleared, because both are unique in the
 * database and the same goods are about to be entered again under the same codes.
 * The exact old values are written to storage/app/archives/ so --restore puts everything back.
 */
class ArchiveProducts extends Command
{
    protected $signature = 'erp:archive-products {--apply : Archive (default is a report)} {--restore= : Path of an archive file to undo}';

    protected $description = 'Archive the current product list (reversible), so new products can be entered from scratch.';

    public function handle(): int
    {
        if ($file = $this->option('restore')) {
            return $this->restore($file);
        }

        $products = Product::where('status', 'active')->get(['id', 'sku']);
        $variants = ProductVariant::where('is_active', true)->whereIn('product_id', $products->pluck('id'))->get(['id', 'sku', 'barcode']);
        $stock = (int) DB::table('stock_levels')->whereIn('product_variant_id', $variants->pluck('id'))->sum('on_hand');
        $this->line("Would archive {$products->count()} product(s) and {$variants->count()} variant(s) holding {$stock} unit(s) of stock (stock stays on the books).");

        if (! $this->option('apply')) {
            $this->line('Report only. Re-run with --apply to archive.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($products, $variants) {
            foreach ($products as $p) {
                DB::table('products')->where('id', $p->id)->update(['status' => 'inactive'] + ($p->sku ? ['sku' => $p->sku.'~A'.$p->id] : []));
            }
            foreach ($variants as $v) {
                DB::table('product_variants')->where('id', $v->id)->update(['is_active' => false, 'barcode' => null] + ($v->sku ? ['sku' => $v->sku.'~A'.$v->id] : []));
            }
        });
        $dir = storage_path('app/archives');
        @mkdir($dir, 0775, true);
        $path = $dir.'/products-'.now()->format('Ymd-His').'.json';
        file_put_contents($path, json_encode([
            'archived_at' => now()->toDateTimeString(),
            'products' => $products->map->only(['id', 'sku'])->all(),
            'variants' => $variants->map->only(['id', 'sku', 'barcode'])->all(),
        ], JSON_PRETTY_PRINT));
        $this->info("Archived. Undo with: php artisan erp:archive-products --restore={$path}");

        return self::SUCCESS;
    }

    private function restore(string $file): int
    {
        if (! is_file($file)) {
            $this->error("No such archive file: {$file}");

            return self::FAILURE;
        }
        $a = json_decode(file_get_contents($file), true);
        $clash = 0;
        DB::transaction(function () use ($a, &$clash) {
            foreach ($a['products'] as $p) {
                // A code that a newer product has taken since stays archived (suffixed) rather than failing the restore.
                $taken = $p['sku'] && DB::table('products')->where('sku', $p['sku'])->where('id', '!=', $p['id'])->exists();
                $taken && $clash++;
                $taken || DB::table('products')->where('id', $p['id'])->where('status', 'inactive')->update(['status' => 'active'] + ($p['sku'] ? ['sku' => $p['sku']] : []));
            }
            foreach ($a['variants'] as $v) {
                $takenSku = $v['sku'] && DB::table('product_variants')->where('sku', $v['sku'])->where('id', '!=', $v['id'])->exists();
                $takenBar = $v['barcode'] && DB::table('product_variants')->where('barcode', $v['barcode'])->where('id', '!=', $v['id'])->exists();
                ($takenSku || $takenBar) && $clash++;
                ($takenSku || $takenBar) || DB::table('product_variants')->where('id', $v['id'])->update(['is_active' => true, 'sku' => $v['sku'], 'barcode' => $v['barcode']]);
            }
        });
        $this->info('Restored '.count($a['products']).' product(s) and '.count($a['variants']).' variant(s).'.($clash ? " {$clash} stayed archived because a newer product now uses their code." : ''));

        return self::SUCCESS;
    }
}
