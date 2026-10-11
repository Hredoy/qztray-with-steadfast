<?php

namespace App\Services\Preorder;

use App\Models\Invoice;
use App\Models\InvoiceEvent;
use App\Models\PreorderDemand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Support\Facades\DB;

/**
 * Day 62: glue between goods arriving and pre-order invoices. A receipt allocates to waiting demand
 * (PreorderAllocator), activates preorder_only products, and moves each touched invoice through
 * pre_ordered -> in_procurement -> partially_arrived -> ready. 'ready' is the signal for staff and the only
 * state from which Move to Fulfillment is allowed (see InvoiceFulfillment).
 */
class PreorderReceipts
{
    public function __construct(private PreorderAllocator $allocator) {}

    /** Called by PurchaseReceivingService after the stock movement of a receipt line. */
    public function received(ProductVariant $variant, int $qty, ?int $receiptItemId = null, ?Warehouse $wh = null): array
    {
        return DB::transaction(function () use ($variant, $qty, $receiptItemId, $wh) {
            $variant->product()->where('status', Product::STATUS_PREORDER_ONLY)->update(['status' => 'active']);
            $result = $this->allocator->allocate($variant, $qty, [], $receiptItemId, $wh);
            $this->refreshInvoices(PreorderDemand::whereIn('id', array_keys($result['allocations']))->pluck('invoice_id')->all());

            return $result;
        });
    }

    /** @param  int[]  $invoiceIds */
    public function refreshInvoices(array $invoiceIds): void
    {
        foreach (array_unique($invoiceIds) as $id) {
            $this->refresh($id);
        }
    }

    /** Recomputes one pre-order invoice's status from its demand rows. No-op once it has left the pre-order family. */
    public function refresh(int $invoiceId): ?string
    {
        return DB::transaction(function () use ($invoiceId) {
            $invoice = Invoice::whereKey($invoiceId)->lockForUpdate()->first();
            if (! $invoice || $invoice->sale_type !== 'preorder' || ! in_array($invoice->fulfillment_status, InvoiceFulfillment::PREORDER_STATES, true)) {
                return null;
            }
            $demands = PreorderDemand::where('invoice_id', $invoiceId)->where('status', '!=', PreorderDemand::CANCELLED)->get();
            if ($demands->isEmpty()) {
                return null;
            }

            $to = match (true) {
                $demands->every(fn ($d) => $d->remaining() === 0) => InvoiceFulfillment::READY,
                $demands->contains(fn ($d) => $d->qty_allocated > 0) => InvoiceFulfillment::PARTIALLY_ARRIVED,
                $demands->contains(fn ($d) => in_array($d->status, [PreorderDemand::ORDERED, PreorderDemand::PARTIAL], true)) => InvoiceFulfillment::IN_PROCUREMENT,
                default => InvoiceFulfillment::PRE_ORDERED,
            };
            if ($to === $invoice->fulfillment_status) {
                return $to;
            }

            $from = $invoice->fulfillment_status;
            $invoice->fulfillment_status = $to;
            // Everything is reserved against this invoice now, so the normal ship/deduct path applies from here on.
            $to === InvoiceFulfillment::READY && $invoice->stock_state = 'reserved';
            $invoice->save();
            InvoiceEvent::create([
                'invoice_id' => $invoice->id, 'type' => $to === InvoiceFulfillment::READY ? 'preorder.ready' : 'preorder.progress',
                'from_state' => $from, 'to_state' => $to, 'user_id' => auth()->id(), 'created_at' => now(),
            ]);

            return $to;
        });
    }
}
