<?php

namespace App\Actions;

use App\Models\PreorderDemand;
use App\Models\PurchaseImport;
use App\Models\PurchaseQuotation;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseQuotationService;
use Illuminate\Support\Facades\DB;

/** quoted quotation -> ordered purchase (source 'quotation'); idempotent, locks the quotation. */
class AcceptQuotation
{
    public function __construct(private PurchaseQuotationService $service) {}

    public function __invoke(PurchaseQuotation $quotation): PurchaseImport
    {
        return DB::transaction(function () use ($quotation) {
            $q = PurchaseQuotation::whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            if ($existing = PurchaseImport::where('quotation_id', $q->id)->first()) {
                return $existing;
            }

            $q->load('supplier', 'items.variant.product');
            $lines = $q->items->map(function ($i) {
                $cost = (float) ($i->quoted_price ?? 0);
                $v = $i->variant;
                // draft lines have no variant: receiving creates the product, same as the manual form
                $opts = $i->draft_options ? collect($i->draft_options)->implode(' / ') : null;

                return [
                    'product_id' => $v?->product_id, 'product_variant_id' => $v?->id,
                    'product_name' => $v ? $v->product->name : $i->draft_product_name,
                    'variant_name' => $v ? $v->variant_name : $opts, 'sku' => $v?->sku,
                    'quantity' => $i->qty, 'unit_cost' => $cost, 'total_cost' => round($i->qty * $cost, 2),
                    'set_cost' => true, 'demand_id' => $i->demand_id, 'is_free_stock' => $i->is_free_stock,
                ];
            });
            $total = round($lines->sum('total_cost'), 2);

            $po = PurchaseImport::create([
                'original_filename' => 'quotation', 'source' => 'quotation', 'status' => 'ordered', 'quotation_id' => $q->id,
                'supplier_id' => $q->supplier_id, 'supplier' => $q->supplier->name, 'warehouse_id' => Warehouse::default()->id,
                'notes' => $q->notes, 'total_amount' => $total, 'amount_paid' => 0, 'due' => $total,
            ]);
            $poItems = $po->items()->createMany($lines->all());
            // Day 60: demand behind a quotation line is now ordered; link it to the purchase line (the allocator reads this on receipt).
            $touched = [];
            foreach ($q->items as $i => $qi) {
                $qi->demand_id && PreorderDemand::whereKey($qi->demand_id)->where('status', '!=', PreorderDemand::CANCELLED)
                    ->update(['status' => PreorderDemand::ORDERED, 'purchase_item_id' => $poItems[$i]->id]);
                $qi->demand_id && $touched[] = PreorderDemand::whereKey($qi->demand_id)->value('invoice_id');
            }
            app(\App\Services\Preorder\PreorderReceipts::class)->refreshInvoices(array_filter($touched));
            $this->service->transition($q, 'accepted');

            return $po;
        });
    }
}
