<?php

namespace App\Services\Reports\Inventory;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Stock that has not sold for N days (default 90), with the money tied up in it. */
class DeadStock extends InventoryReport
{
    public static function key(): string
    {
        return 'inventory.dead_stock';
    }

    public function title(): string
    {
        return 'Dead stock';
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [['name' => 'days', 'type' => 'number']];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Product', 'type' => 'text'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'on_hand', 'label' => 'On hand', 'type' => 'number', 'sum' => true],
            ['key' => 'value', 'label' => 'Value at cost', 'type' => 'money', 'sum' => true],
            ['key' => 'last_sold', 'label' => 'Last sold', 'type' => 'date'],
            ['key' => 'idle_days', 'label' => 'Days idle', 'type' => 'number'],
        ];
    }

    protected function rows(array $f): Collection
    {
        $days = max(1, (int) ($f['days'] ?? 90) ?: 90);
        $cutoff = CarbonImmutable::now()->subDays($days)->toDateTimeString();
        $lastSale = DB::table('stock_movements')->where('type', 'sale')->selectRaw('product_variant_id, MAX(created_at) as last_sold')->groupBy('product_variant_id');

        return $this->variants($f['q'])->leftJoinSub($lastSale, 'ls', 'ls.product_variant_id', '=', 'product_variants.id')
            ->selectRaw($this->select('MAX(ls.last_sold) as last_sold'))
            ->havingRaw('COALESCE(SUM(stock_levels.on_hand), 0) > 0')
            ->havingRaw('(MAX(ls.last_sold) IS NULL OR MAX(ls.last_sold) < ?)', [$cutoff])
            ->get()->map(fn ($r) => [
                'name' => $this->label($r), 'sku' => $r->sku, 'variant_id' => (int) $r->vid, 'on_hand' => (int) $r->on_hand, 'value' => round((int) $r->on_hand * (float) $r->unit_cost, 2),
                'last_sold' => $r->last_sold ? substr((string) $r->last_sold, 0, 10) : '', 'idle_days' => $r->last_sold ? (int) CarbonImmutable::parse($r->last_sold)->diffInDays(now(), true) : null,
            ])->sortByDesc('value');
    }
}
