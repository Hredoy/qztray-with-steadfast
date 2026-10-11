<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CostService;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

class ProductExcel
{
    public const HEADERS = ['sku', 'name', 'sale_price', 'cost_price', 'reorder_level'];

    public function export(string $path): void
    {
        $w = new Writer;
        $w->openToFile($path);
        $w->getCurrentSheet()->setName('Products');
        $w->addRow(Row::fromValues(self::HEADERS));
        foreach (ProductVariant::with('product:id,name')->whereNotNull('sku')->orderBy('id')->cursor() as $v) {
            $w->addRow(Row::fromValues([$v->sku, $v->product?->name, (float) $v->sale_price, (float) $v->cost_price, (int) $v->reorder_level]));
        }
        $w->close();
    }

    /** @return array{rows: list<array>, errors: list<string>} all-or-nothing: any error means the caller must not write. */
    public function parse(string $path): array
    {
        $rows = [];
        $errors = [];
        $seen = [];
        $r = new Reader;
        $r->open($path);
        foreach ($r->getSheetIterator() as $sheet) {
            $header = null;
            foreach ($sheet->getRowIterator() as $i => $row) {
                $vals = array_map(fn ($c) => is_string($c) ? trim($c) : $c, $row->toArray());
                if ($header === null) {
                    $header = array_map(fn ($h) => strtolower(trim((string) $h)), $vals);
                    if (array_diff(self::HEADERS, $header)) {
                        $errors[] = 'Header must contain '.implode(', ', self::HEADERS);
                        break;
                    }

                    continue;
                }
                [$sku, $name, $sale, $cost, $reorder] = array_map(fn ($k) => $vals[array_search($k, $header)] ?? null, self::HEADERS);
                if (! array_filter([$sku, $name, $sale, $cost, $reorder], fn ($x) => $x !== null && $x !== '')) {
                    continue;
                }
                $sku = (string) $sku;
                $bad = [];
                if ($sku === '' || mb_strlen($sku) > 255) {
                    $bad[] = 'sku required (max 255)';
                }
                if ((string) $name === '' || mb_strlen((string) $name) > 255) {
                    $bad[] = 'name required (max 255)';
                }
                foreach (['sale_price' => $sale, 'cost_price' => $cost] as $k => $x) {
                    if (! is_numeric($x) || $x < 0) {
                        $bad[] = "$k must be a number >= 0";
                    }
                }
                if (! is_numeric($reorder) || (int) $reorder != $reorder || $reorder < 0) {
                    $bad[] = 'reorder_level must be a whole number >= 0';
                }
                if ($sku !== '' && isset($seen[$sku])) {
                    $bad[] = "duplicate sku {$sku}";
                }
                $seen[$sku] = true;
                if ($bad) {
                    $errors[] = "Row {$i}: ".implode('; ', $bad);

                    continue;
                }
                $rows[] = ['sku' => $sku, 'name' => (string) $name, 'sale_price' => (float) $sale, 'cost_price' => (float) $cost, 'reorder_level' => (int) $reorder];
            }
            break; // first sheet only
        }
        $r->close();
        if (! $errors && ! $rows) {
            $errors[] = 'File has no data rows';
        }

        return compact('rows', 'errors');
    }

    /** @return array{create: int, update: int} */
    public function counts(array $rows): array
    {
        $existing = 0;
        foreach (array_chunk(array_column($rows, 'sku'), 1000) as $chunk) {
            $existing += ProductVariant::whereIn('sku', $chunk)->count();
        }

        return ['create' => count($rows) - $existing, 'update' => $existing];
    }

    /** One transaction: create or update by SKU. A changed cost goes through CostService (history, source 'import'). */
    public function apply(array $rows, ?\App\Models\User $user = null): void
    {
        DB::transaction(function () use ($rows, $user) {
            foreach ($rows as $r) {
                $fields = ['sale_price' => $r['sale_price'], 'reorder_level' => $r['reorder_level']];
                $v = ProductVariant::firstWhere('sku', $r['sku']);
                if ($v) {
                    $v->product->update(['name' => $r['name']]);
                    $v->update($fields);
                } else {
                    $v = Product::create(['name' => $r['name'], 'sku' => $r['sku']])
                        ->variants()->create(['sku' => $r['sku'], 'stock' => 0, 'cost_price' => 0] + $fields);
                }
                if (round((float) $v->cost_price, 2) !== round($r['cost_price'], 2)) {
                    app(CostService::class)->setLastCost($v, $r['cost_price'], 'import', null, $user);
                }
            }
        });
    }
}
