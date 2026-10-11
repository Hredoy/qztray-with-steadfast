<?php

namespace App\Services;

use App\Exceptions\InsufficientStock;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

/** The single writer of stock_levels / stock_movements (and the legacy product_variants.stock mirror). */
final class InventoryService
{
    /** Change on_hand by signed $qty. Reserved units cannot be moved out. */
    public function move(ProductVariant $v, string $type, int $qty, array $ref = [], ?float $unitCost = null, ?string $reason = null, ?Warehouse $wh = null): StockMovement
    {
        return $this->apply($v, $type, $qty, 0, $ref, $unitCost, $reason, $wh);
    }

    public function reserve(ProductVariant $v, int $qty, array $ref = [], ?Warehouse $wh = null): StockMovement
    {
        return $this->apply($v, 'reserve', 0, $qty, $ref, null, null, $wh);
    }

    /** Releases up to $qty; never drives reserved below 0. */
    public function release(ProductVariant $v, int $qty, array $ref = [], ?Warehouse $wh = null): StockMovement
    {
        return $this->apply($v, 'release', 0, -$qty, $ref, null, null, $wh, clampRelease: true);
    }

    /** Convert a reservation into a sale: reserved and on_hand both drop by $qty. */
    public function deduct(ProductVariant $v, int $qty, array $ref = [], ?float $unitCost = null, ?Warehouse $wh = null): StockMovement
    {
        return $this->apply($v, 'sale', -$qty, -$qty, $ref, $unitCost, null, $wh);
    }

    /** Damaged returns: only stock_levels.damaged grows; on_hand/reserved untouched (movement qty 0 keeps the on_hand ledger invariant). */
    public function addDamaged(ProductVariant $v, int $qty, array $ref = [], ?string $reason = null, ?Warehouse $wh = null): StockMovement
    {
        return DB::transaction(function () use ($v, $qty, $ref, $reason, $wh) {
            $wh ??= Warehouse::default();
            $lvl = StockLevel::lockFor($v->id, $wh->id);
            $lvl->damaged += $qty;
            $lvl->save();

            return StockMovement::create([
                'product_variant_id' => $v->id, 'warehouse_id' => $wh->id, 'type' => 'damage', 'qty' => 0, 'reserved_delta' => 0,
                'on_hand_after' => $lvl->on_hand, 'reserved_after' => $lvl->reserved, 'ref_type' => $ref[0] ?? null, 'ref_id' => $ref[1] ?? null,
                'reason' => trim("damaged +{$qty} ".$reason), 'user_id' => auth()->id(),
            ]);
        });
    }

    private function apply(ProductVariant $v, string $type, int $qty, int $reservedDelta, array $ref, ?float $unitCost, ?string $reason, ?Warehouse $wh, bool $clampRelease = false): StockMovement
    {
        return DB::transaction(function () use ($v, $type, $qty, $reservedDelta, $ref, $unitCost, $reason, $wh, $clampRelease) {
            $wh ??= Warehouse::default();
            $lvl = StockLevel::lockFor($v->id, $wh->id);

            if ($clampRelease) {
                $reservedDelta = -min(-$reservedDelta, $lvl->reserved);
            }

            $onHand = $lvl->on_hand + $qty;
            $reserved = $lvl->reserved + $reservedDelta;
            // Must keep reserved ≤ on_hand and neither negative.
            if ($onHand < 0 || $reserved < 0 || $reserved > $onHand) {
                throw new InsufficientStock($v, abs($qty ?: $reservedDelta), max(0, $lvl->on_hand - $lvl->reserved));
            }

            $lvl->on_hand = $onHand;
            $lvl->reserved = $reserved;
            $lvl->save();
            $v->forceFill(['stock' => StockLevel::totalOnHand($v->id)])->saveQuietly(); // legacy mirror

            return StockMovement::create([
                'product_variant_id' => $v->id,
                'warehouse_id' => $wh->id,
                'type' => $type,
                'qty' => $qty,
                'reserved_delta' => $reservedDelta,
                'on_hand_after' => $onHand,
                'reserved_after' => $reserved,
                'unit_cost' => $unitCost,
                'ref_type' => $ref[0] ?? null,
                'ref_id' => $ref[1] ?? null,
                'reason' => $reason,
                'user_id' => auth()->id(),
            ]);
        });
    }
}
