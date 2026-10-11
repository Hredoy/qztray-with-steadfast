<?php

namespace App\Services;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CostService
{
    /**
     * Set a variant's last cost, write a variant_cost_history row, and refresh avg_cost.
     *
     * avg_cost formula:
     *  - with $receivedQty: weighted = (avg_cost * stock + cost * receivedQty) / (stock + receivedQty),
     *    where stock is the on-hand stock BEFORE this receipt (no avg yet => cost).
     *  - without $receivedQty: simple mean of every new_cost in the variant's history.
     */
    public function setLastCost(ProductVariant $variant, float $cost, string $source, ?Model $reference = null, ?User $user = null, ?int $receivedQty = null): ProductVariant
    {
        return DB::transaction(function () use ($variant, $cost, $source, $reference, $user, $receivedQty) {
            $variant->refresh();
            $cost = round($cost, 2);

            $variant->costHistory()->create([
                'old_cost' => $variant->last_cost,
                'new_cost' => $cost,
                'source' => $source,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => $user?->id,
            ]);

            if ($receivedQty && $receivedQty > 0) {
                $stock = max(0, (int) $variant->stock);
                $avg = $variant->avg_cost === null
                    ? $cost
                    : ((float) $variant->avg_cost * $stock + $cost * $receivedQty) / ($stock + $receivedQty);
            } else {
                $avg = (float) $variant->costHistory()->avg('new_cost');
            }

            $variant->update(['last_cost' => $cost, 'cost_price' => $cost, 'avg_cost' => round($avg, 2)]);

            return $variant;
        });
    }
}
