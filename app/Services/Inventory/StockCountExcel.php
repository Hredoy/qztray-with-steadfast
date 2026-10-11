<?php

namespace App\Services\Inventory;

use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

class StockCountExcel
{
    public function template(string $path, bool $hideSystem): void
    {
        $wh = Warehouse::default()->id;
        $w = new Writer;
        $w->openToFile($path);
        $w->getCurrentSheet()->setName('StockCount');
        $w->addRow(Row::fromValues(['variant_id', 'sku', 'product', 'variant', ...($hideSystem ? [] : ['system_qty']), 'counted']));
        foreach (ProductVariant::with('product:id,name')->countable()->orderBy('id')->get() as $v) {
            $sys = StockLevel::where(['product_variant_id' => $v->id, 'warehouse_id' => $wh])->value('on_hand') ?? 0;
            $w->addRow(Row::fromValues([$v->id, $v->sku, $v->product?->name, $v->variant_name, ...($hideSystem ? [] : [$sys]), '']));
        }
        $w->close();
    }

    /** @return array{counts: array<int,int>, errors: list<string>} all-or-nothing: any error means the caller must not write. */
    public function parse(string $path): array
    {
        $counts = [];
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
                    if (array_diff(['variant_id', 'counted'], $header)) {
                        $errors[] = 'Header must contain variant_id, counted';
                        break;
                    }

                    continue;
                }
                $id = $vals[array_search('variant_id', $header)] ?? null;
                $qty = $vals[array_search('counted', $header)] ?? null;
                if (($id === null || $id === '') && ($qty === null || $qty === '')) {
                    continue;
                }
                if (! is_numeric($id) || (int) $id != $id || ! ProductVariant::whereKey((int) $id)->exists()) {
                    $errors[] = "Row {$i}: unknown variant_id";

                    continue;
                }
                if (isset($seen[(int) $id])) {
                    $errors[] = "Row {$i}: duplicate variant_id {$id}";

                    continue;
                }
                $seen[(int) $id] = true;
                if ($qty === null || $qty === '') {
                    continue; // not counted
                }
                if (! is_numeric($qty) || (int) $qty != $qty || $qty < 0) {
                    $errors[] = "Row {$i}: counted must be a whole number >= 0";

                    continue;
                }
                $counts[(int) $id] = (int) $qty;
            }
            break; // first sheet only
        }
        $r->close();

        return compact('counts', 'errors');
    }
}
