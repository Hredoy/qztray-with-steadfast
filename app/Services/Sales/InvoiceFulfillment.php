<?php

namespace App\Services\Sales;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\Invoice;
use App\Models\InvoiceEvent;
use App\Models\Warehouse;
use App\Services\CustomerLedgerService;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * confirmed -> fulfilling -> shipped -> delivered | returned ; confirmed|fulfilling -> cancelled ; shipped -> fulfilling (unship).
 * Rule: repeating a transition is rejected (the invoice is already past it), so it is never applied twice.
 * stock_state 'legacy' invoices only change status; items-based ones move stock (reserved->deducted when fulfilling starts,
 * release on cancel, restock via 'sale_return' on return).
 */
class InvoiceFulfillment
{
    public const CONFIRMED = 'confirmed';
    public const FULFILLING = 'fulfilling';
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const RETURNED = 'returned';
    public const CANCELLED = 'cancelled';
    // Pre-order family (Day 62). 'ready' = every line allocated and reserved; only READY can start fulfilling.
    public const PRE_ORDERED = 'pre_ordered';
    public const IN_PROCUREMENT = 'in_procurement';
    public const PARTIALLY_ARRIVED = 'partially_arrived';
    public const READY = 'ready';
    public const PREORDER_STATES = [self::PRE_ORDERED, self::IN_PROCUREMENT, self::PARTIALLY_ARRIVED, self::READY];

    /** transition => [allowed from, to] */
    private const MAP = [
        'startFulfilling' => [[self::CONFIRMED, self::READY], self::FULFILLING],
        'ship' => [[self::FULFILLING], self::SHIPPED],
        'deliver' => [[self::SHIPPED], self::DELIVERED],
        // Shipped by mistake: back to fulfilling. Stock already left at startFulfilling, so nothing moves.
        'unship' => [[self::SHIPPED], self::FULFILLING],
        // Pickup / walk-in sales skip the courier: fulfilling -> delivered in one step, stock deducted.
        'pickup' => [[self::FULFILLING], self::DELIVERED],
        'return' => [[self::SHIPPED, self::DELIVERED], self::RETURNED],
        'cancel' => [[self::CONFIRMED, self::FULFILLING], self::CANCELLED],
    ];

    private const LEGACY = [
        'pending' => self::CONFIRMED, 'processing' => self::FULFILLING, 'in_transit' => self::SHIPPED,
        'shipped' => self::SHIPPED, 'completed' => self::DELIVERED, 'canceled' => self::CANCELLED,
    ];

    // Final courier answers only (normalised to snake_case). Partial deliveries and parcels still on their way back are left to staff.
    private const COURIER_DELIVERED = ['delivered', 'order_delivered', 'paid', 'order_paid'];
    private const COURIER_RETURNED = ['returned', 'order_returned', 'returned_to_merchant', 'order_returned_to_merchant', 'paid_return', 'order_paid_return'];

    public function __construct(private InventoryService $inventory, private CustomerLedgerService $customerLedger) {}

    public function current(Invoice $invoice): string
    {
        $s = strtolower((string) $invoice->fulfillment_status);
        if ($s !== '') {
            return self::LEGACY[$s] ?? $s;
        }
        $d = strtolower((string) $invoice->delivery_status);

        return match (true) {
            in_array($d, ['delivered', 'partial_delivered'], true) => self::DELIVERED,
            str_contains($d, 'cancel') => self::CANCELLED,
            str_contains($d, 'return') => self::RETURNED,
            (bool) ($invoice->stead_fast_id || $invoice->pathao_consignment_id || $invoice->carrybee_consignment_id) => self::SHIPPED,
            default => self::CONFIRMED,
        };
    }

    public function startFulfilling(Invoice $i): Invoice
    {
        return $this->go($i, 'startFulfilling');
    }

    public function ship(Invoice $i, array $payload = []): Invoice
    {
        return $this->go($i, 'ship', $payload);
    }

    public function unship(Invoice $i): Invoice
    {
        return $this->go($i, 'unship');
    }

    public function deliver(Invoice $i): Invoice
    {
        return $this->go($i, 'deliver');
    }

    public function pickup(Invoice $i): Invoice
    {
        return $this->go($i, 'pickup');
    }

    public function return(Invoice $i, string $reason = ''): Invoice
    {
        return $this->go($i, 'return', ['reason' => $reason]);
    }

    public function cancel(Invoice $i, string $reason = ''): Invoice
    {
        return $this->go($i, 'cancel', ['reason' => $reason]);
    }

    /**
     * A webhook is only a hint: $actual, read from the courier's API, decides. The claimed
     * return event is kept when the API agrees, as a plain "Return" also means "on the way back".
     */
    public static function confirmedCourierStatus(?string $claimed, ?string $actual): ?string
    {
        $isReturn = in_array(self::normalizeCourierStatus($claimed), self::COURIER_RETURNED, true);

        return $isReturn && str_contains(self::normalizeCourierStatus($actual), 'return') ? $claimed : $actual;
    }

    private static function normalizeCourierStatus(?string $status): string
    {
        return str_replace([' ', '.', '-'], '_', strtolower((string) $status));
    }

    /** Courier updates move the invoice itself. Legacy rows (no fulfillment_status) already derive their state from delivery_status. */
    public function syncFromCourier(Invoice $invoice): void
    {
        $status = self::normalizeCourierStatus($invoice->delivery_status);
        $delivered = in_array($status, self::COURIER_DELIVERED, true);
        if (! $invoice->fulfillment_status || ! ($delivered || in_array($status, self::COURIER_RETURNED, true))) {
            return;
        }
        // All or nothing: a refused step must not leave the invoice half moved.
        DB::transaction(function () use ($invoice, $delivered) {
            $i = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($delivered && in_array($this->current($i), [self::CONFIRMED, self::READY], true)) {
                $i = $this->go($i, 'startFulfilling', ['auto' => true]);
            }
            if ($delivered && $this->current($i) === self::FULFILLING) {
                $i = $this->ship($i, ['courier' => $i->courier]);
            }
            if ($this->current($i) === self::SHIPPED) {
                $delivered ? $this->deliver($i) : $this->return($i, 'Courier: '.$i->delivery_status);
            }
        });
    }

    private function go(Invoice $invoice, string $name, array $payload = []): Invoice
    {
        return DB::transaction(function () use ($invoice, $name, $payload) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            [$from, $to] = self::MAP[$name];
            $cur = $this->current($invoice);
            if (! in_array($cur, $from, true)) {
                throw new IllegalFulfillmentTransition("Cannot {$name} invoice #{$invoice->id}: it is ".($cur === $to ? 'already ' : '').$cur.'.');
            }
            if ($name === 'startFulfilling' && $cur === self::READY && ! $this->settledOrCod($invoice)) {
                throw new IllegalFulfillmentTransition("Cannot start fulfilling pre-order #{$invoice->id}: the balance is unpaid and it is not cash on delivery.");
            }
            // A booked parcel is with the courier; only an unbooked "shipped" can be taken back.
            if ($name === 'unship' && ($invoice->stead_fast_id || $invoice->pathao_consignment_id || $invoice->carrybee_consignment_id || $invoice->shipments()->exists())) {
                throw new IllegalFulfillmentTransition("Cannot undo shipping of invoice #{$invoice->id}: a courier is already booked.");
            }

            if (in_array($invoice->stock_state, ['reserved', 'deducted'], true)) {
                $this->moveStock($invoice, $name, $payload['reason'] ?? null);
                $invoice->stock_state = match ($name) {
                    'startFulfilling', 'ship', 'pickup' => 'deducted',
                    'cancel', 'return' => 'none',
                    default => $invoice->stock_state,
                };
            }

            $name === 'cancel' && $this->reverseLedger($invoice);
            in_array($name, ['deliver', 'pickup'], true) && $this->settleDue($invoice);

            $invoice->fulfillment_status = $to;
            $invoice->save();
            InvoiceEvent::create([
                'invoice_id' => $invoice->id, 'type' => 'fulfillment.'.$name, 'from_state' => $cur, 'to_state' => $to,
                // A courier update is nobody's packing work, even when a person pressed refresh.
                'payload' => $payload ?: null, 'user_id' => ($payload['auto'] ?? false) ? null : auth()->id(), 'created_at' => now(),
            ]);

            return $invoice;
        });
    }

    /** Courier delivery means the courier collected the cash: record what is still due as paid. */
    private function settleDue(Invoice $invoice): void
    {
        $due = round((float) $invoice->due_amount, 2);
        // Pickup / local sales (POS included) stay owing until a payment is actually added.
        if ($due <= 0 || (int) $invoice->delivery_type === 1) {
            return;
        }
        $payment = $invoice->payments()->create([
            'type' => 'payment', 'amount' => $due, 'cash_account_id' => null, 'method' => 'cod',
            'ref' => 'Collected on delivery', 'paid_at' => now(), 'user_id' => auth()->id(),
        ]);
        $this->customerLedger->postPayment($invoice, $payment);
        $invoice->paid_amount = round((float) $invoice->paid_amount + $due, 2);
        $invoice->due_amount = 0;
        $invoice->payment_status = 'paid';
    }

    /** A ready pre-order may ship once paid in full, or when the unpaid balance is collected by the courier (COD). */
    private function settledOrCod(Invoice $invoice): bool
    {
        return $invoice->payment_status === 'paid'
            || ((int) $invoice->delivery_type === 2 && (float) $invoice->cod + 0.001 >= (float) $invoice->due_amount);
    }

    private function moveStock(Invoice $invoice, string $name, ?string $reason): void
    {
        $ref = ['invoice', $invoice->id];
        $wh = $invoice->warehouse_id ? Warehouse::find($invoice->warehouse_id) : null;
        foreach ($invoice->items()->with('variant')->get() as $item) {
            if (! $item->variant) {
                continue;
            }
            $cost = (float) $item->cost_snapshot ?: null;
            // Units already handled by partial sale returns (restocked or damaged) must not come back twice.
            $left = $item->qty - (int) \App\Models\SaleReturnItem::where('invoice_item_id', $item->id)->sum('qty');
            // Stock leaves when fulfilling starts. ship/pickup only deduct for invoices still 'reserved' (started before this rule).
            match ($name) {
                'startFulfilling' => $invoice->stock_state === 'reserved' ? $this->inventory->deduct($item->variant, $item->qty, $ref, $cost, $wh) : null,
                'ship', 'pickup' => $invoice->stock_state === 'reserved' ? $this->inventory->deduct($item->variant, $item->qty, $ref, $cost, $wh) : null,
                // Cancelled while fulfilling: the units were already taken out, so put them back; otherwise drop the reservation.
                'cancel' => $invoice->stock_state === 'deducted'
                    ? $this->inventory->move($item->variant, 'sale_return', $item->qty, $ref, $cost, $reason ?: 'invoice cancelled', $wh)
                    : $this->inventory->release($item->variant, $item->qty, $ref, $wh),
                'return' => $left > 0 ? $this->inventory->move($item->variant, 'sale_return', $left, $ref, $cost, $reason, $wh) : null,
                default => null,
            };
        }
    }

    /** A cancelled sale must stop counting as a debt: reverse its ledger debit (payments already made stay as customer credit). */
    private function reverseLedger(Invoice $invoice): void
    {
        $posted = \App\Models\CustomerLedgerEntry::where(['type' => 'sale', 'ref_type' => 'invoice', 'ref_id' => $invoice->id])->exists();
        $posted && $this->customerLedger->postReturn($invoice->customer, (float) $invoice->grand_total, 'invoice_cancel', $invoice->id, $invoice->invoice_id.' cancelled');
    }
}
