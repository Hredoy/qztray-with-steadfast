<?php

namespace App\Services\Preorder;

use App\Models\PreorderAllocation;
use App\Models\PreorderDemand;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * Day 61: the single writer of preorder_allocations. When goods arrive the received quantity is handed to waiting
 * pre-order demand, first paid first served (deposit_at asc, no deposit last), and reserved through InventoryService
 * against the demand's invoice so the normal fulfillment flow can deduct it later. Over-receipt stays free stock;
 * a shortfall leaves the demand 'partial'.
 */
class PreorderAllocator
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  array{priority?: int[], skip?: int[], user_id?: int|null}  $opts  staff overrides: priority jumps the queue (in the given order), skip leaves demand out
     * @return array{allocated: int, free: int, allocations: array<int, int>}  allocations = demand id => qty
     */
    public function allocate(ProductVariant $v, int $received, array $opts = [], ?int $receiptItemId = null, ?Warehouse $wh = null): array
    {
        return DB::transaction(function () use ($v, $received, $opts, $receiptItemId, $wh) {
            $wh ??= Warehouse::default();
            $lvl = StockLevel::lockFor($v->id, $wh->id); // serialises concurrent receipts / sales for this variant
            $budget = min($received, max(0, $lvl->on_hand - $lvl->reserved)); // never reserve what is not actually available

            $allocations = [];
            foreach ($this->queue($v, $opts) as $d) {
                if ($budget <= 0) {
                    break;
                }
                $take = min($budget, $d->remaining());
                if ($take <= 0) {
                    continue;
                }
                $this->inventory->reserve($v, $take, ['invoice', $d->invoice_id], $wh);
                $overridden = in_array($d->id, $opts['priority'] ?? [], true) ? ($opts['user_id'] ?? auth()->id()) : null;
                PreorderAllocation::create(['demand_id' => $d->id, 'purchase_receipt_item_id' => $receiptItemId, 'qty' => $take, 'overridden_by' => $overridden]);
                $d->qty_allocated += $take;
                $d->status = $d->qty_allocated >= $d->qty ? PreorderDemand::ALLOCATED : PreorderDemand::PARTIAL;
                $d->save();
                $allocations[$d->id] = $take;
                $budget -= $take;
            }
            $allocated = array_sum($allocations);

            return ['allocated' => $allocated, 'free' => $received - $allocated, 'allocations' => $allocations];
        });
    }

    /** Cancels a demand: releases what it holds and offers that stock to the next demand in the queue. Returns the freed qty. */
    public function cancel(PreorderDemand $d, ?Warehouse $wh = null): int
    {
        return DB::transaction(function () use ($d, $wh) {
            $d = PreorderDemand::whereKey($d->id)->lockForUpdate()->firstOrFail();
            if ($d->status === PreorderDemand::CANCELLED) {
                return 0;
            }
            $freed = $d->qty_allocated;
            $freed > 0 && $this->inventory->release($d->variant, $freed, ['invoice', $d->invoice_id], $wh);
            $d->update(['status' => PreorderDemand::CANCELLED, 'qty_allocated' => 0]);
            $freed > 0 && $this->allocate($d->variant, $freed, [], null, $wh);

            return $freed;
        });
    }

    /** Waiting demand for the variant in service order. */
    private function queue(ProductVariant $v, array $opts)
    {
        $priority = array_values($opts['priority'] ?? []);
        $skip = $opts['skip'] ?? [];

        return PreorderDemand::where('variant_id', $v->id)->whereIn('status', DemandPool::ACTIVE)->lockForUpdate()
            ->when($skip, fn ($q) => $q->whereNotIn('id', $skip))->get()
            ->filter(fn (PreorderDemand $d) => $d->remaining() > 0)
            ->sortBy(fn (PreorderDemand $d) => [
                ($i = array_search($d->id, $priority, true)) === false ? 1 : 0, // staff-forced first, in the order given
                $i === false ? 0 : $i,
                $d->deposit_at ? 0 : 1,      // no deposit goes last
                $d->deposit_at?->getTimestamp() ?? 0,
                $d->id,
            ])->values();
    }
}
