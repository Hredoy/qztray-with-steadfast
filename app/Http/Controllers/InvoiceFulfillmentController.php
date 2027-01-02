<?php

namespace App\Http\Controllers;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\Courier;
use App\Models\Invoice;
use App\Models\Shipment;
use App\Services\Couriers\CourierRegistry;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class InvoiceFulfillmentController extends Controller
{
    public function __construct(private InvoiceFulfillment $fulfillment) {}

    public function transition(Request $request, Invoice $invoice, string $action)
    {
        abort_unless(in_array($action, ['start', 'unship', 'deliver', 'pickup', 'return', 'cancel'], true), 404);
        $data = $request->validate(['reason' => [in_array($action, ['return', 'cancel'], true) ? 'required' : 'nullable', 'string', 'max:500']]);

        try {
            match ($action) {
                'start' => $this->fulfillment->startFulfilling($invoice),
                'unship' => $this->fulfillment->unship($invoice),
                'deliver' => $this->fulfillment->deliver($invoice),
                'pickup' => $this->fulfillment->pickup($invoice),
                'return' => $this->fulfillment->return($invoice, $data['reason']),
                'cancel' => $this->fulfillment->cancel($invoice, $data['reason']),
            };
        } catch (IllegalFulfillmentTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Invoice updated.');
    }

    /** Each invoice moves in its own transaction: one that cannot move is reported and does not block the rest. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', 'in:start,deliver,pickup'],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);
        $done = 0;
        $failed = [];
        foreach (Invoice::whereIn('id', $data['ids'])->orderBy('id')->get() as $invoice) {
            try {
                // Same rule as the invoice page: only pickup sales can be marked picked up.
                if ($data['action'] === 'pickup' && (int) $invoice->delivery_type !== 1) {
                    throw new IllegalFulfillmentTransition("{$invoice->invoice_id} is not a pickup sale.");
                }
                match ($data['action']) {
                    'start' => $this->fulfillment->startFulfilling($invoice),
                    'deliver' => $this->fulfillment->deliver($invoice),
                    'pickup' => $this->fulfillment->pickup($invoice),
                };
                $done++;
            } catch (Throwable $e) {
                // Only our own rule messages are safe to show; anything else (SQL included) goes to the log.
                $known = $e instanceof IllegalFulfillmentTransition || $e instanceof \App\Exceptions\InsufficientStock;
                $known || report($e);
                $failed[] = $known ? $e->getMessage() : "{$invoice->invoice_id} could not be updated.";
            }
        }

        $response = back();
        $done && $response->with('success', "{$done} invoice(s) updated.");
        $failed && $response->with('error', count($failed).' skipped: '.implode(' ', array_slice($failed, 0, 3)));

        return $response;
    }

    /** Book with the chosen courier driver, record the shipment, then move fulfilling -> shipped. */
    public function ship(Request $request, Invoice $invoice, CourierRegistry $couriers)
    {
        $data = $request->validate(['courier_id' => ['required', 'exists:couriers,id']] + $this->parcelRules());
        $courier = Courier::findOrFail($data['courier_id']);
        abort_unless($courier->active, 422, 'Courier is not active.');

        try {
            $this->book($invoice, $courier, $data, $couriers);
        } catch (IllegalFulfillmentTransition $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return back()->with('error', 'Shipping failed: '.$e->getMessage());
        }

        return back()->with('success', 'Shipment booked.');
    }

    /** What the bulk shipping dialog shows for the ticked invoices (they may be on other list pages). */
    public function shipList(Request $request)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']]);

        return Invoice::whereIn('id', $data['ids'])->orderBy('id')->get()->map(fn (Invoice $i) => [
            'id' => $i->id, 'invoice_id' => $i->invoice_id, 'name' => $i->name, 'address' => $i->address,
            'cod' => (float) $i->cod, 'due' => (float) $i->due_amount, 'delivery_charge' => (float) $i->delivery_charge,
            'shippable' => (int) $i->delivery_type !== 1 && $this->fulfillment->current($i) === InvoiceFulfillment::FULFILLING,
        ]);
    }

    /** One courier for many invoices. Small batches: every booking is a live call to the courier. */
    public function shipBulk(Request $request, CourierRegistry $couriers)
    {
        $data = $request->validate([
            'courier_id' => ['required', 'exists:couriers,id'],
            'parcels' => ['required', 'array', 'max:25'],
            'parcels.*.id' => ['required', 'integer', 'distinct'],
        ] + $this->parcelRules('parcels.*.'));
        $courier = Courier::findOrFail($data['courier_id']);
        abort_unless($courier->active, 422, 'Courier is not active.');
        set_time_limit(300);

        $done = 0;
        $failed = [];
        foreach ($data['parcels'] as $parcel) {
            if (! $invoice = Invoice::find($parcel['id'])) {
                continue;
            }
            try {
                if ((int) $invoice->delivery_type === 1) {
                    throw new IllegalFulfillmentTransition("{$invoice->invoice_id} is a pickup sale.");
                }
                $this->book($invoice, $courier, $parcel, $couriers);
                $done++;
            } catch (IllegalFulfillmentTransition $e) {
                $failed[] = $e->getMessage();
            } catch (Throwable $e) {
                report($e);
                // The courier's own reason helps the user; SQL and code errors stay in the log.
                $safe = ! $e instanceof \PDOException && ! $e instanceof \Error && ! $e instanceof \ErrorException;
                $failed[] = "{$invoice->invoice_id}: ".($safe ? \Illuminate\Support\Str::limit($e->getMessage(), 150) : 'could not be booked.');
            }
        }

        $response = back();
        $done && $response->with('success', "{$done} shipment(s) booked.");
        $failed && $response->with('error', count($failed).' not booked: '.implode(' ', array_slice($failed, 0, 3)));

        return $response;
    }

    private function parcelRules(string $prefix = ''): array
    {
        return [
            $prefix.'cod_amount' => ['required', 'numeric', 'min:0'],
            $prefix.'cost' => ['nullable', 'numeric', 'min:0'],
            $prefix.'options' => ['nullable', 'array'],
            $prefix.'options.recipient_city' => ['nullable', 'integer'],
            $prefix.'options.recipient_zone' => ['nullable', 'integer'],
            $prefix.'options.recipient_area' => ['nullable', 'integer'],
            $prefix.'options.item_weight' => ['nullable', 'numeric', 'min:0'],
            $prefix.'options.item_description' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function book(Invoice $invoice, Courier $courier, array $parcel, CourierRegistry $couriers): void
    {
        // Two clicks or two tabs must not book the same parcel twice with the courier.
        $lock = Cache::lock("ship-invoice-{$invoice->id}", 120);
        if (! $lock->get()) {
            throw new IllegalFulfillmentTransition("Invoice #{$invoice->id} is already being booked.");
        }
        try {
            $invoice->refresh();
            if (($cur = $this->fulfillment->current($invoice)) !== InvoiceFulfillment::FULFILLING) {
                throw new IllegalFulfillmentTransition("Cannot ship invoice #{$invoice->id}: it is {$cur}.");
            }
            $options = $parcel['options'] ?? [];
            if ($courier->driver !== 'steadfast' && (empty($options['recipient_city']) || empty($options['recipient_zone']))) {
                throw new IllegalFulfillmentTransition("Choose the city and zone for invoice #{$invoice->id}.");
            }
            $invoice->cod = $parcel['cod_amount'];
            $invoice->save();
            $shipment = $couriers->for($courier)->book($invoice, $options + ['item_weight' => $invoice->wgt ?: 0.5]);
            if (isset($parcel['cost'])) {
                $shipment->update(['cost' => $parcel['cost']]);
            }
            $this->fulfillment->ship($invoice, ['shipment_id' => $shipment->id, 'courier' => $courier->code]);
        } finally {
            $lock->release();
        }
    }

    public function track(Shipment $shipment, CourierRegistry $couriers)
    {
        try {
            $couriers->for($shipment->courier)->track($shipment);
        } catch (Throwable $e) {
            return back()->with('error', 'Tracking failed: '.$e->getMessage());
        }

        return back()->with('success', 'Tracking refreshed.');
    }
}
