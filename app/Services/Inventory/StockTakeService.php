<?php

namespace App\Services\Inventory;

use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockTake;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;

class StockTakeService
{
    public function __construct(private InventoryService $inventory) {}

    /** @param array<int,int|null> $counts variant_id => counted qty (null = not counted) */
    public function draft(array $counts, ?string $note = null): StockTake
    {
        return DB::transaction(function () use ($counts, $note) {
            $wh = Warehouse::default();
            $take = StockTake::create(['warehouse_id' => $wh->id, 'note' => $note, 'user_id' => auth()->id()]);
            foreach ($counts as $variantId => $counted) {
                $take->items()->create([
                    'product_variant_id' => $variantId,
                    'system_qty' => StockLevel::where(['product_variant_id' => $variantId, 'warehouse_id' => $wh->id])->value('on_hand') ?? 0,
                    'counted_qty' => $counted,
                ]);
            }

            return $take;
        });
    }

    /** One movement per non-zero diff, all-or-nothing. Diffs are re-based on live on_hand. */
    public function apply(StockTake $take): StockTake
    {
        return DB::transaction(function () use ($take) {
            $take = StockTake::whereKey($take->id)->lockForUpdate()->firstOrFail();
            if ($take->status === 'applied') {
                throw new \DomainException('Stock take already applied.');
            }
            $wh = Warehouse::findOrFail($take->warehouse_id);
            $type = StockTake::where('status', 'applied')->exists() ? 'adjustment' : 'opening';

            foreach ($take->items()->whereNotNull('counted_qty')->get() as $item) {
                $current = StockLevel::lockFor($item->product_variant_id, $wh->id)->on_hand;
                $diff = $item->counted_qty - $current;
                $item->update(['system_qty' => $current, 'diff' => $diff]);
                if ($diff !== 0) {
                    $this->inventory->move(ProductVariant::findOrFail($item->product_variant_id), $type, $diff, ['stock_take', $take->id], reason: 'Stock count', wh: $wh);
                }
            }
            $take->update(['status' => 'applied', 'applied_at' => now()]);

            return $take;
        });
    }
}
