<?php

namespace App\Services\Pricing;

use App\Models\PriceList;
use App\Models\ProductVariant;
use App\Models\VariantPrice;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/** Bulk copy / Excel export+import on top of VariantPriceService (the only writer). */
class BulkPriceService
{
    public const ROUNDINGS = ['none', 'whole', 'five', 'ten'];

    public function __construct(private VariantPriceService $prices) {}

    public static function round(float $v, string $mode): float
    {
        $step = ['whole' => 1, 'five' => 5, 'ten' => 10][$mode] ?? null;

        return $step ? round($v / $step) * $step : round($v, 2);
    }

    /** Copy A -> B with ±percent. Zero/missing source prices are skipped. @return int rows written */
    public function copy(PriceList $from, PriceList $to, float $percent, string $rounding): int
    {
        return DB::transaction(function () use ($from, $to, $percent, $rounding) {
            $n = 0;
            VariantPrice::where('price_list_id', $from->id)->where('min_qty', 1)->where('price', '>', 0)->orderBy('id')->get()
                ->each(function ($p) use ($to, $percent, $rounding, &$n) {
                    $v = ProductVariant::find($p->product_variant_id);
                    $this->prices->setPrice($v, self::round((float) $p->price * (1 + $percent / 100), $rounding), $to, 1, null, 'copy');
                    $n++;
                });

            return $n;
        });
    }

    public function export(string $path): void
    {
        $lists = PriceList::orderBy('id')->get();
        $w = new Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValues(['variant id', 'sku', 'name', ...$lists->pluck('code')->all()]));
        $prices = VariantPrice::where('min_qty', 1)->get()->groupBy('product_variant_id');
        ProductVariant::with('product:id,name')->orderBy('id')->chunkById(500, function ($vs) use ($w, $lists, $prices) {
            foreach ($vs as $v) {
                $by = ($prices[$v->id] ?? collect())->keyBy('price_list_id');
                $w->addRow(Row::fromValues([$v->id, $v->sku, trim($v->product?->name.' '.$v->variant_name),
                    ...$lists->map(fn ($l) => isset($by[$l->id]) ? (float) $by[$l->id]->price : null)->all()]));
            }
        });
        $w->close();
    }

    /** @return array{changes: list<array>, errors: list<string>} blank price cells mean "no change"; any error rejects the whole file. */
    public function parse(string $path): array
    {
        $lists = PriceList::pluck('id', 'code');
        $errors = [];
        $rows = [];
        $r = new Reader;
        $r->open($path);
        foreach ($r->getSheetIterator() as $sheet) {
            $header = null;
            foreach ($sheet->getRowIterator() as $i => $row) {
                $vals = array_map(fn ($c) => is_string($c) ? trim($c) : $c, $row->toArray());
                if ($header === null) {
                    $header = array_map(fn ($h) => strtolower(trim((string) $h)), $vals);
                    if (! in_array('variant id', $header, true) || ! array_intersect($header, $lists->keys()->all())) {
                        $errors[] = 'Header must contain "variant id" and at least one price list code ('.$lists->keys()->implode(', ').')';
                    }
                    foreach ($header as $h) {
                        if ($h !== '' && ! in_array($h, ['variant id', 'sku', 'name'], true) && ! isset($lists[$h])) {
                            $errors[] = "Unknown column \"{$h}\"";
                        }
                    }
                    if ($errors) {
                        break 2;
                    }

                    continue;
                }
                if (! array_filter($vals, fn ($v) => $v !== null && $v !== '')) {
                    continue;
                }
                $rows[$i] = array_combine($header, array_pad(array_slice($vals, 0, count($header)), count($header), null));
            }
            break; // first sheet only
        }
        $r->close();

        $known = ProductVariant::whereIn('id', collect($rows)->pluck('variant id')->filter(fn ($v) => is_numeric($v))->all())->pluck('id')->flip();
        $changes = [];
        foreach ($rows as $i => $row) {
            $vid = $row['variant id'] ?? null;
            if (! is_numeric($vid) || ! isset($known[(int) $vid])) {
                $errors[] = "Row {$i}: unknown variant id ".json_encode($vid);

                continue;
            }
            foreach ($lists as $code => $listId) {
                $p = $row[$code] ?? null;
                if ($p === null || $p === '') {
                    continue;
                }
                if (! is_numeric($p) || $p < 0 || $p > 999999999999) {
                    $errors[] = "Row {$i}: invalid price for {$code}";

                    continue;
                }
                $changes[] = ['variant_id' => (int) $vid, 'list_id' => $listId, 'price' => round((float) $p, 2)];
            }
        }

        return ['changes' => $errors ? [] : $changes, 'errors' => $errors];
    }

    /** All-or-nothing. Callers pass pre-validated changes. */
    public function applyChanges(array $changes, string $source = 'import'): int
    {
        $lists = PriceList::get()->keyBy('id');

        return DB::transaction(function () use ($changes, $lists, $source) {
            foreach ($changes as $c) {
                $this->prices->setPrice(ProductVariant::findOrFail($c['variant_id']), (float) $c['price'], $lists[$c['list_id']], 1, null, $source);
            }

            return count($changes);
        });
    }
}
