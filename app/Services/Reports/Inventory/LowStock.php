<?php

namespace App\Services\Reports\Inventory;

use Illuminate\Support\Collection;

/**
 * Variants at or below their reorder level. The suggested quantity brings stock back to twice the reorder level.
 * Rows carry variant_id so the report page can turn a selection into a draft purchase.
 */
class LowStock extends InventoryReport
{
    public static function key(): string
    {
        return 'inventory.low_stock';
    }

    public function title(): string
    {
        return 'Low stock';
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
            ['key' => 'on_hand', 'label' => 'On hand', 'type' => 'number', 'sum' => true],
            ['key' => 'available', 'label' => 'Available', 'type' => 'number', 'sum' => true],
            ['key' => 'reorder_level', 'label' => 'Reorder level', 'type' => 'number'],
            ['key' => 'suggested', 'label' => 'Suggested order', 'type' => 'number', 'sum' => true],
            ['key' => 'unit_cost', 'label' => 'Unit cost', 'type' => 'money'],
        ];
    }

    /** The report page offers "create purchase" when rows have this field. */
    public function actionKey(): ?string
    {
        return 'variant_id';
    }

    protected function rows(array $f): Collection
    {
        return $this->variants($f['q'])->selectRaw($this->select())
            ->where('product_variants.is_active', true)->where('product_variants.reorder_level', '>', 0)
            ->havingRaw('COALESCE(SUM(stock_levels.on_hand), 0) - COALESCE(SUM(stock_levels.reserved), 0) <= MAX(COALESCE(product_variants.reorder_level, 0))')
            ->get()->map(function ($r) {
                $available = (int) $r->on_hand - (int) $r->reserved;

                return [
                    'variant_id' => (int) $r->vid, 'name' => $this->label($r), 'sku' => $r->sku, 'on_hand' => (int) $r->on_hand, 'available' => $available,
                    'reorder_level' => (int) $r->reorder_level, 'suggested' => max(1, (int) $r->reorder_level * 2 - $available), 'unit_cost' => round((float) $r->unit_cost, 2),
                ];
            })->sortBy('available');
    }
}
