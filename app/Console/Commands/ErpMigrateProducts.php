<?php

namespace App\Console\Commands;

use App\Models\PurchaseImportItem;
use App\Support\Erp\VariantNameParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ErpMigrateProducts extends Command
{
    protected $signature = 'erp:migrate-products {--dry-run : Write the review CSV only} {--apply : Apply in one transaction} {--force : Apply without a backup}';

    protected $description = 'Parse legacy variant names into product options (dry-run CSV, then idempotent --apply). Never changes ids, stock, purchase lines or invoices.';

    public function handle(): int
    {
        if ($this->option('dry-run') === $this->option('apply')) {
            $this->error('Pass exactly one of --dry-run or --apply.');

            return self::FAILURE;
        }

        $plan = $this->plan();

        if ($this->option('dry-run')) {
            $folder = rtrim(config('erp.backup_path'), '/\\').DIRECTORY_SEPARATOR.'migrate-products-'.now()->format('Ymd-His');
            File::ensureDirectoryExists($folder);
            $h = fopen($folder.DIRECTORY_SEPARATOR.'variant-migration.csv', 'w');
            fputcsv($h, ['variant_id', 'product_id', 'legacy_name', 'options', 'new_variant_name', 'rename_safe', 'product_type']);
            foreach ($plan['variants'] as $v) {
                fputcsv($h, [$v['id'], $v['product_id'], $v['source'], json_encode($v['options'], JSON_UNESCAPED_UNICODE), $v['name'], $v['safe'] ? 'yes' : 'no', $plan['types'][$v['product_id']]]);
            }
            fclose($h);
            $this->info("Review CSV: {$folder}");
            $this->line('Variants: '.count($plan['variants']).', unsafe renames kept as-is: '.collect($plan['variants'])->where('safe', false)->count());

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->hasBackup()) {
            $this->error('No backup found in '.config('erp.backup_path').'. Run erp:backup first (or pass --force).');

            return self::FAILURE;
        }

        DB::transaction(fn () => $this->apply($plan));
        $this->info('Applied.');

        return self::SUCCESS;
    }

    private function hasBackup(): bool
    {
        foreach (File::directories(config('erp.backup_path')) as $dir) {
            if (preg_match('/^\d{8}-\d{6}$/', basename($dir)) && File::exists($dir.DIRECTORY_SEPARATOR.'products.csv')) {
                return true;
            }
        }

        return false;
    }

    /** Pure read: what apply() would do. */
    private function plan(): array
    {
        $byProduct = DB::table('product_variants')->orderBy('id')->get()->groupBy('product_id');
        $variants = [];
        $types = [];

        foreach ($byProduct as $productId => $rows) {
            // Re-runs parse the preserved original so the result is stable.
            $parsed = $rows->values()->map(fn ($r) => [$r, $r->legacy_variant_name ?? $r->variant_name, VariantNameParser::parse($r->legacy_variant_name ?? $r->variant_name)]);
            $names = $parsed->map(fn ($p) => implode(' / ', $p[2]));
            $keySets = $parsed->map(fn ($p) => json_encode(array_keys($p[2])))->unique();
            // Safe = every variant has options, same keys everywhere, names unique and non-empty.
            $safe = $parsed->every(fn ($p) => $p[2] !== []) && $keySets->count() === 1
                && $names->unique()->count() === $names->count() && $names->every(fn ($n) => $n !== '');
            $types[$productId] = $parsed->contains(fn ($p) => $p[2] !== []) ? 'variable' : 'simple';

            foreach ($parsed as $i => [$r, $source, $options]) {
                $variants[] = ['id' => $r->id, 'product_id' => $productId, 'source' => $source, 'options' => $options,
                    'safe' => $safe, 'name' => $safe ? $names[$i] : $r->variant_name, 'row' => $r];
            }
        }

        return compact('variants', 'types');
    }

    private function apply(array $plan): void
    {
        $now = now();

        foreach ($plan['types'] as $productId => $type) {
            DB::table('products')->where('id', $productId)->where('type', '!=', $type)->update(['type' => $type]);
        }

        foreach ($plan['variants'] as $v) {
            $r = $v['row'];
            $pos = 0;
            foreach ($v['options'] as $name => $value) {
                $optId = DB::table('product_options')->where('product_id', $v['product_id'])->where('name', $name)->value('id')
                    ?? DB::table('product_options')->insertGetId([
                        'product_id' => $v['product_id'], 'name' => $name, 'position' => $pos, 'created_at' => $now, 'updated_at' => $now]);
                if (! DB::table('product_option_values')->where('product_option_id', $optId)->where('value', $value)->exists()) {
                    DB::table('product_option_values')->insert([
                        'product_option_id' => $optId, 'value' => $value,
                        'position' => DB::table('product_option_values')->where('product_option_id', $optId)->count(),
                        'created_at' => $now, 'updated_at' => $now]);
                }
                $pos++;
            }

            $changes = [];
            if ($r->legacy_variant_name === null && $r->variant_name !== null) {
                $changes['legacy_variant_name'] = $r->variant_name;
            }
            $optionJson = $v['options'] ? json_encode($v['options'], JSON_UNESCAPED_UNICODE) : null;
            if ($r->option_values !== $optionJson) {
                $changes['option_values'] = $optionJson;
            }
            if ($v['safe'] && $r->variant_name !== $v['name']) {
                $changes['variant_name'] = $v['name'];
            }
            if ($r->last_cost === null) {
                $changes['last_cost'] = $r->cost_price;
            }
            $changes && DB::table('product_variants')->where('id', $v['id'])->update($changes);
        }

        // History from purchase lines, once per line, oldest first.
        $prev = [];
        DB::table('purchase_import_items')->whereNotNull('product_variant_id')->orderBy('id')->each(function ($line) use (&$prev, $now) {
            $old = $prev[$line->product_variant_id] ?? DB::table('variant_cost_history')->where('product_variant_id', $line->product_variant_id)->orderByDesc('id')->value('new_cost');
            $prev[$line->product_variant_id] = $line->unit_cost;
            $exists = DB::table('variant_cost_history')->where('reference_type', PurchaseImportItem::class)->where('reference_id', $line->id)->exists();
            $exists || DB::table('variant_cost_history')->insert([
                'product_variant_id' => $line->product_variant_id, 'old_cost' => $old, 'new_cost' => $line->unit_cost, 'source' => 'purchase',
                'reference_type' => PurchaseImportItem::class, 'reference_id' => $line->id,
                'created_at' => $line->created_at ?? $now, 'updated_at' => $now]);
        });
    }
}
