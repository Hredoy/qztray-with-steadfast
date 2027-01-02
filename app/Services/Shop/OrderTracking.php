<?php

namespace App\Services\Shop;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\WebOrder;
use App\Models\WebPaymentProof;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the holder of a secret order link sees and may send. No name, phone or address: the link may be forwarded.
 */
class OrderTracking
{
    /** Money can be sent until the parcel leaves: after booking, the courier's COD figure is already set. */
    private const PAYABLE = [...InvoiceFulfillment::PREORDER_STATES, InvoiceFulfillment::CONFIRMED, InvoiceFulfillment::FULFILLING];

    public function __construct(private InvoiceFulfillment $fulfillment) {}

    public function view(WebOrder $order): array
    {
        $invoice = $order->invoice;
        $stage = $invoice ? $this->fulfillment->current($invoice) : null;
        $proofs = $order->proofs()->orderBy('id')->get();
        $pending = $order->status === 'approved' && $proofs->contains('status', 'pending');
        $paid = $invoice ? (float) $invoice->paid_amount : (float) $proofs->first()?->claimed_amount;

        $unpaid = $order->status === 'pending' && $order->payment_method !== 'cod' && $proofs->isEmpty();

        return [
            'number' => $order->number,
            'pay_now' => $order->status === 'pending' ? (float) ($order->pricing['deposit'] ?? $order->total) : ($invoice ? (float) $invoice->due_amount : 0.0),
            'pay_by' => $unpaid && $order->isHolding() ? $order->hold_expires_at->toIso8601String() : null,
            'expired' => $unpaid && ! $order->isHolding(),
            'status' => $order->status,
            'type' => $order->type,
            'stage' => $stage,
            'payment_method' => $order->payment_method,
            'reject_reason' => $order->reject_reason,
            'items' => $order->items->map(fn ($i) => ['product_variant_id' => $i->product_variant_id, 'name' => $i->name, 'qty' => $i->qty, 'line_total' => (float) $i->line_total]),
            'delivery_charge' => (float) $order->delivery_charge,
            'total' => $invoice ? (float) $invoice->grand_total : (float) $order->total,
            // Before approval this is what the customer says they sent; afterwards it is what was actually recorded.
            'paid' => $paid,
            'due' => $invoice ? (float) $invoice->due_amount : max(0, round((float) $order->total - $paid, 2)),
            'arrival' => in_array($stage, InvoiceFulfillment::PREORDER_STATES, true) && $stage !== InvoiceFulfillment::READY ? $this->arrival($order) : null,
            'parcels' => $invoice ? $this->parcels($invoice) : [],
            'proof_pending' => $pending,
            'balance_reject_reason' => ! $pending && $invoice && (float) $invoice->due_amount > 0 ? $proofs->last()?->reject_reason : null,
            'can_pay' => $this->canPay($order, $invoice),
        ];
    }

    public function sendBalance(WebOrder $order, array $data, UploadedFile $screenshot): void
    {
        DB::transaction(function () use ($order, $data, $screenshot) {
            // Lock the order so two submits cannot both pass the "nothing waiting" check.
            $order = WebOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $this->canPay($order, $order->invoice)) {
                throw ValidationException::withMessages(['screenshot' => __('A payment cannot be sent for this order now.')]);
            }
            $order->proofs()->create([
                'path' => \App\Support\Images::store($screenshot, 'payment-proofs', 'local', 2000, 88, 'screenshot'), 'file_hash' => hash_file('sha256', $screenshot->getRealPath()),
                'method' => $data['payment_method'], 'trx_id' => $data['trx_id'] ?? null, 'sender' => $data['sender'] ?? null,
                'claimed_amount' => $order->status === 'pending' ? ($order->pricing['deposit'] ?? $order->total) : $order->invoice->due_amount,
            ]);
            // Payment sent: staff now have their own window to decide.
            $order->status === 'pending' && $order->update(['hold_expires_at' => now()->addHours(WebOrder::HOLD_HOURS)]);
        });
        \App\Services\Push\Notify::staffOrder($order, 'payment_proof');
    }

    private function canPay(WebOrder $order, ?Invoice $invoice): bool
    {
        // A new order waits for its first payment only while its items are still held.
        if ($order->status === 'pending') {
            return $order->payment_method !== 'cod' && $order->isHolding() && ! $order->proofs()->exists();
        }

        return $order->status === 'approved' && $invoice && (float) $invoice->due_amount > 0 && $invoice->stock_state !== 'legacy'
            && in_array($this->fulfillment->current($invoice), self::PAYABLE, true) && ! $this->parcels($invoice)
            && ! WebPaymentProof::where('web_order_id', $order->id)->where('status', 'pending')->exists();
    }

    /** Courier name and tracking code only; the courier's payload holds the customer's details. */
    private function parcels(Invoice $invoice): array
    {
        $booked = Shipment::with('courier')->where('invoice_id', $invoice->id)->where('status', '!=', 'cancelled')->get()
            ->map(fn (Shipment $s) => ['courier' => $s->courier->name, 'code' => $s->tracking_code ?: $s->consignment_id]);
        if ($booked->isNotEmpty()) {
            return $booked->all();
        }

        // Bookings made before the shipments table keep their id on the invoice.
        return collect(['Steadfast' => $invoice->stead_fast_id, 'Pathao' => $invoice->pathao_consignment_id, 'Carrybee' => $invoice->carrybee_consignment_id])
            ->filter()->map(fn ($code, $courier) => ['courier' => $courier, 'code' => (string) $code])->values()->all();
    }

    private function arrival(WebOrder $order): ?string
    {
        return Product::whereHas('variants', fn ($q) => $q->whereIn('id', $order->items->pluck('product_variant_id')))
            ->pluck('arrival_note')->filter()->unique()->implode(', ') ?: null;
    }
}
