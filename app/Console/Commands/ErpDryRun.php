<?php

namespace App\Console\Commands;

use App\Support\Erp\VariantNameParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ErpDryRun extends Command
{
    protected $signature = 'erp:dry-run';

    protected $description = 'Read-only migration dry-run: report data issues and write CSVs into storage/app/migration-backups/dry-run-<timestamp>.';

    public function handle(): int
    {
        $folder = rtrim(config('erp.backup_path'), '/\\').DIRECTORY_SEPARATOR.'dry-run-'.now()->format('Ymd-His');
        File::ensureDirectoryExists($folder);

        $this->info("Dry-run folder: {$folder}");

        $parse = $this->variantParse();
        $this->write($folder, 'variant-parse', ['variant_id', 'product_id', 'variant_name', 'proposed_options'], $parse);
        $this->line('Variants parsed: '.count($parse));

        $unlinked = DB::table('purchase_import_items')->whereNull('product_variant_id')
            ->orderBy('id')->get(['id', 'purchase_import_id', 'product_name', 'variant_name', 'quantity'])
            ->map(fn ($r) => (array) $r)->all();
        $this->write($folder, 'unlinked-purchase-lines', ['id', 'purchase_import_id', 'product_name', 'variant_name', 'quantity'], $unlinked);
        $this->line('Unlinked purchase lines: '.count($unlinked));

        $purchased = DB::table('purchase_import_items')->whereNotNull('product_variant_id')
            ->selectRaw('product_variant_id, SUM(quantity) as purchased')->groupBy('product_variant_id');
        $mismatch = DB::table('product_variants as v')
            ->leftJoinSub($purchased, 'p', 'p.product_variant_id', '=', 'v.id')
            ->whereRaw('COALESCE(v.stock, 0) <> COALESCE(p.purchased, 0)')
            ->orderBy('v.id')
            ->selectRaw('v.id as variant_id, v.product_id, v.variant_name, COALESCE(v.stock, 0) as stock, COALESCE(p.purchased, 0) as purchased')
            ->get()->map(fn ($r) => (array) $r)->all();
        $this->write($folder, 'stock-mismatch', ['variant_id', 'product_id', 'variant_name', 'stock', 'purchased'], $mismatch);
        $this->line('Stock mismatches: '.count($mismatch));

        $dupes = $this->duplicatePhones();
        $this->write($folder, 'duplicate-phones', ['normalized_phone', 'customers', 'raw_phones'], $dupes);
        $this->line('Duplicate phones: '.count($dupes));

        $statuses = DB::table('invoices')->selectRaw('delivery_status, COUNT(*) as invoices')
            ->groupBy('delivery_status')->orderBy('delivery_status')
            ->get()->map(fn ($r) => ['delivery_status' => $r->delivery_status ?? '(null)', 'invoices' => $r->invoices])->all();
        $this->write($folder, 'delivery-status-counts', ['delivery_status', 'invoices'], $statuses);
        $this->line('Delivery statuses:');
        foreach ($statuses as $s) {
            $this->line("  {$s['delivery_status']}: {$s['invoices']}");
        }

        $zero = DB::table('product_variants')->whereRaw('COALESCE(sale_price, 0) <= 0')->orderBy('id')
            ->get(['id', 'product_id', 'variant_name', 'sale_price'])->map(fn ($r) => (array) $r)->all();
        $this->write($folder, 'zero-sale-price', ['id', 'product_id', 'variant_name', 'sale_price'], $zero);
        $this->line('Zero sale price variants: '.count($zero));

        return self::SUCCESS;
    }

    private function duplicatePhones(): array
    {
        $groups = [];

        DB::table('customers')->whereNotNull('phone')->orderBy('id')->get(['phone'])->each(function ($c) use (&$groups) {
            $digits = preg_replace('/\D+/', '', $c->phone);
            if ($digits === '') {
                return;
            }
            if (str_starts_with($digits, '880')) {
                $digits = '0'.substr($digits, 3);
            }
            $groups[$digits][] = $c->phone;
        });

        $rows = [];
        ksort($groups);
        foreach ($groups as $normalized => $raw) {
            if (count($raw) > 1) {
                $rows[] = ['normalized_phone' => (string) $normalized, 'customers' => count($raw), 'raw_phones' => implode(' | ', $raw)];
            }
        }

        return $rows;
    }

    private function variantParse(): array
    {
        $rows = [];

        DB::table('product_variants')->orderBy('id')->chunk(500, function ($variants) use (&$rows) {
            foreach ($variants as $v) {
                $rows[] = [
                    'variant_id' => $v->id,
                    'product_id' => $v->product_id,
                    'variant_name' => $v->variant_name,
                    'proposed_options' => json_encode(VariantNameParser::parse($v->variant_name), JSON_UNESCAPED_UNICODE),
                ];
            }
        });

        return $rows;
    }

    private function write(string $folder, string $name, array $header, array $rows): void
    {
        $handle = fopen($folder.DIRECTORY_SEPARATOR."{$name}.csv", 'w');
        fputcsv($handle, $header);
        foreach ($rows as $row) {
            fputcsv($handle, array_values($row));
        }
        fclose($handle);
    }
}
