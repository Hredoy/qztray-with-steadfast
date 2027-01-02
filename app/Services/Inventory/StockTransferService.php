<?php

namespace App\Services\Inventory;

use App\Exceptions\InsufficientStock;
use App\Models\Funder;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves units from one variant to another (same or different product), carrying their cost with them. */
class StockTransferService
{
    public function __construct(private InventoryService $inventory) {}

    public function transfer(int $fromId, int $toId, int $qty, string $reason): StockTransfer
    {
        if ($fromId === $toId) {
            $this->refuse('to_variant_id', __('Source and destination must be different.'));
        }

        return DB::transaction(function () use ($fromId, $toId, $qty, $reason) {
            $wh = Warehouse::default();
            // Same lock order as InventoryService (level before variant), lowest id first so two opposite transfers cannot deadlock.
            foreach ([min($fromId, $toId), max($fromId, $toId)] as $id) {
                StockLevel::lockFor($id, $wh->id);
            }
            $from = ProductVariant::with('product')->findOrFail($fromId);
            $to = ProductVariant::with('product')->findOrFail($toId);

            if (! $to->is_active) {
                $this->refuse('to_variant_id', __('The destination variant is disabled.'));
            }
            // Stock value and sale profit are booked to the product's funder; moving goods across funders would move their money.
            $owner = Funder::owner()->id;
            if ((int) ($from->product->funder_id ?? $owner) !== (int) ($to->product->funder_id ?? $owner)) {
                $this->refuse('to_variant_id', __('These products belong to different funders, so stock cannot be moved between them.'));
            }

            $unit = $this->unitCost($from);
            $had = StockLevel::totalOnHand($to->id);
            $transfer = StockTransfer::create([
                'from_variant_id' => $from->id, 'to_variant_id' => $to->id, 'warehouse_id' => $wh->id,
                'qty' => $qty, 'unit_cost' => $unit ?: null, 'reason' => $reason, 'user_id' => auth()->id(),
            ]);

            $ref = ['stock_transfer', $transfer->id];
            try {
                $this->inventory->move($from, 'transfer_out', -$qty, $ref, $unit ?: null, $reason, $wh);
            } catch (InsufficientStock $e) {
                $this->refuse('qty', __('Only :n unreserved unit(s) can be moved.', ['n' => $e->available]));
            }
            $this->inventory->move($to, 'transfer_in', $qty, $ref, $unit ?: null, $reason, $wh);

            if ($unit > 0) {
                $this->carryCost($to, $had, $unit, $qty, $transfer);
            }

            return $transfer;
        });
    }

    /** The cost stock valuation uses (see InventoryReport::COST); 0 = unknown. */
    private function unitCost(ProductVariant $v): float
    {
        return (float) ($v->avg_cost > 0 ? $v->avg_cost : ($v->last_cost > 0 ? $v->last_cost : $v->cost_price));
    }

    /**
     * Blend the incoming cost into the destination so total stock value does not change. last_cost is set too
     * because sales snapshot it as cost of goods.
     */
    private function carryCost(ProductVariant $to, int $had, float $unit, int $qty, StockTransfer $transfer): void
    {
        $old = $this->unitCost($to);
        $new = round($old > 0 && $had > 0 ? ($old * $had + $unit * $qty) / ($had + $qty) : $unit, 2);

        $to->costHistory()->create([
            'old_cost' => $to->last_cost, 'new_cost' => $new, 'source' => 'transfer',
            'reference_type' => $transfer->getMorphClass(), 'reference_id' => $transfer->id, 'user_id' => auth()->id(),
        ]);
        $to->update(['avg_cost' => $new, 'last_cost' => $new, 'cost_price' => $new]);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
