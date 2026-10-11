<?php

namespace App\Services\Preorder;

use App\Models\PreorderDemand;
use App\Models\PurchaseQuotation;
use App\Services\IdGenerateService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Day 60: open pre-order demand grouped by variant, and the "request quotation" hand-off to purchasing. */
class DemandPool
{
    /** Demand that still needs goods: not allocated, not cancelled. */
    public const ACTIVE = [PreorderDemand::OPEN, PreorderDemand::QUOTED, PreorderDemand::ORDERED, PreorderDemand::PARTIAL];

    /** @return Collection<int, array> one row per variant: demanded / quoted / ordered / to_buy plus its demand rows */
    public function groups(): Collection
    {
        return PreorderDemand::with(['variant.product:id,name,status', 'customer:id,name', 'invoice:id,invoice_id'])
            ->whereIn('status', self::ACTIVE)->orderBy('deposit_at')->orderBy('id')->get()
            ->groupBy('variant_id')->map(function (Collection $rows) {
                $left = fn (Collection $c) => $c->sum(fn (PreorderDemand $d) => $d->remaining());
                $v = $rows->first()->variant;

                return [
                    'variant_id' => $v->id,
                    'name' => trim(($v->product?->name ?? '').' '.($v->variant_name ?? '')),
                    'sku' => $v->sku,
                    'draft' => $v->product?->status === 'preorder_only',
                    'demanded' => $left($rows),
                    'quoted' => $left($rows->where('status', PreorderDemand::QUOTED)),
                    'ordered' => $left($rows->whereIn('status', [PreorderDemand::ORDERED, PreorderDemand::PARTIAL])),
                    'to_buy' => $left($rows->where('status', PreorderDemand::OPEN)),
                    'rows' => $rows->map(fn (PreorderDemand $d) => [
                        'id' => $d->id, 'qty' => $d->remaining(), 'status' => $d->status, 'deposit_at' => $d->deposit_at?->toDateTimeString(),
                        'customer' => $d->customer?->name, 'invoice' => $d->invoice?->invoice_id, 'invoice_id' => $d->invoice_id,
                    ])->values()->all(),
                ];
            })->sortByDesc('to_buy')->values();
    }

    /** Draft purchase quotation with one line per selected open demand; each demand links to its line and becomes 'quoted'. */
    public function requestQuotation(int $supplierId, array $demandIds, ?int $userId = null): PurchaseQuotation
    {
        return DB::transaction(function () use ($supplierId, $demandIds, $userId) {
            $demands = PreorderDemand::whereIn('id', $demandIds)->lockForUpdate()->get();
            if ($demands->isEmpty() || $demands->contains(fn ($d) => $d->status !== PreorderDemand::OPEN)) {
                throw ValidationException::withMessages(['demand_ids' => 'Only open demand can be sent for quotation.']);
            }

            $q = PurchaseQuotation::create([
                'number' => app(IdGenerateService::class)->generateNextPurchaseQuotationNo(),
                'supplier_id' => $supplierId, 'status' => 'draft', 'user_id' => $userId,
            ]);
            foreach ($demands as $d) {
                $item = $q->items()->create(['variant_id' => $d->variant_id, 'qty' => $d->remaining(), 'demand_id' => $d->id]);
                $d->update(['status' => PreorderDemand::QUOTED, 'purchase_quotation_item_id' => $item->id]);
            }

            return $q;
        });
    }
}
