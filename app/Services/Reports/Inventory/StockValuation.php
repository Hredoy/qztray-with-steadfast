<?php

namespace App\Services\Reports\Inventory;

use Illuminate\Support\Collection;

/** What the stock on the shelf is worth, at cost and at retail price, right now. */
class StockValuation extends InventoryReport
{
    public static function key(): string
    {
        return 'inventory.valuation';
    }

    public function title(): string
    {
        return 'Stock valuation';
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [['name' => 'stock', 'type' => 'select', 'options' => ['in_stock', 'out']]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'on_hand', 'label' => 'On hand', 'type' => 'number', 'sum' => true],
            ['key' => 'reserved', 'label' => 'Reserved', 'type' => 'number', 'sum' => true],
            ['key' => 'available', 'label' => 'Available', 'type' => 'number', 'sum' => true],
            ['key' => 'unit_cost', 'label' => 'Unit cost', 'type' => 'money'],
            ['key' => 'value', 'label' => 'Value at cost', 'type' => 'money', 'sum' => true],
            ['key' => 'retail', 'label' => 'Value at retail', 'type' => 'money', 'sum' => true],
        ];
    }

    protected function rows(array $f): Collection
    {
        $q = $this->variants($f['q'])->selectRaw($this->select());
        $f['stock'] === 'in_stock' && $q->havingRaw('COALESCE(SUM(stock_levels.on_hand), 0) > 0');
        $f['stock'] === 'out' && $q->havingRaw('COALESCE(SUM(stock_levels.on_hand), 0) <= 0');

        return $q->get()->map(fn ($r) => [
            'name' => $this->label($r), 'sku' => $r->sku, 'on_hand' => (int) $r->on_hand, 'reserved' => (int) $r->reserved, 'available' => (int) $r->on_hand - (int) $r->reserved,
            'unit_cost' => round((float) $r->unit_cost, 2), 'value' => round((int) $r->on_hand * (float) $r->unit_cost, 2), 'retail' => round((int) $r->on_hand * (float) $r->sale_price, 2),
        ])->sortByDesc('value');
    }
}
