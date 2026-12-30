<?php

namespace App\Services\Reports\Profit;

use Illuminate\Support\Collection;

class ProfitByProduct extends ProfitReport
{
    public static function key(): string
    {
        return 'profit.by_product';
    }

    public function title(): string
    {
        return 'Profit by product';
    }

    public function columns(): array
    {
        return array_merge([['key' => 'name', 'label' => 'Product', 'type' => 'text'], ['key' => 'sku', 'label' => 'SKU', 'type' => 'text']], $this->moneyColumns());
    }

    protected function rows(array $f): Collection
    {
        return $this->lines($f)
            ->when($f['q'], fn ($q, $s) => $q->where(fn ($w) => $w->where('invoice_items.name', 'like', "%{$s}%")->orWhere('invoice_items.sku', 'like', "%{$s}%")))
            ->selectRaw('COALESCE(invoice_items.product_variant_id, 0) as variant, CASE WHEN invoice_items.product_variant_id IS NULL THEN invoice_items.name ELSE NULL END as nm, MAX(invoice_items.name) as name, MAX(invoice_items.sku) as sku, '.$this->sums())
            ->groupBy('variant', 'nm')->orderByDesc('revenue')->get()
            ->map(fn ($r) => ['name' => $r->name, 'sku' => $r->sku, 'variant_id' => (int) $r->variant ?: null] + $this->money($r))->sortByDesc('profit');
    }
}
