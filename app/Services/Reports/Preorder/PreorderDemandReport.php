<?php

namespace App\Services\Reports\Preorder;

use App\Services\Preorder\DemandPool;
use App\Services\Reports\ReportQuery;
use Illuminate\Support\Collection;

/** Demand by variant: how much customers want, how much is already with suppliers, and what is still to buy. Same numbers as the Demand Pool page. */
class PreorderDemandReport extends ReportQuery
{
    public static function key(): string
    {
        return 'preorder.demand';
    }

    public function title(): string
    {
        return 'Pre-order demand';
    }

    public function group(): string
    {
        return 'preorder';
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'demanded', 'label' => 'Demanded', 'type' => 'number', 'sum' => true],
            ['key' => 'quoted', 'label' => 'Quoted', 'type' => 'number', 'sum' => true],
            ['key' => 'ordered', 'label' => 'Ordered', 'type' => 'number', 'sum' => true],
            ['key' => 'to_buy', 'label' => 'To buy', 'type' => 'number', 'sum' => true],
            ['key' => 'customers', 'label' => 'Customers waiting', 'type' => 'number'],
            ['key' => 'oldest', 'label' => 'Oldest deposit', 'type' => 'date'],
        ];
    }

    protected function rows(array $f): Collection
    {
        return app(DemandPool::class)->groups()
            ->when($f['q'], fn ($c, $s) => $c->filter(fn ($g) => str_contains(mb_strtolower($g['name'].' '.$g['sku']), mb_strtolower($s))))
            ->map(fn ($g) => [
                'name' => $g['name'], 'sku' => $g['sku'], 'variant_id' => $g['variant_id'] ?? null, 'demanded' => $g['demanded'], 'quoted' => $g['quoted'], 'ordered' => $g['ordered'], 'to_buy' => $g['to_buy'],
                'customers' => count($g['rows']), 'oldest' => collect($g['rows'])->pluck('deposit_at')->filter()->min() ? substr((string) collect($g['rows'])->pluck('deposit_at')->filter()->min(), 0, 10) : '',
            ]);
    }
}
