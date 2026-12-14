<?php

namespace App\Http\Controllers;

use App\Exceptions\IllegalFulfillmentTransition;
use App\Models\Courier;
use App\Models\Invoice;
use App\Models\Shipment;
use App\Services\Couriers\CourierRegistry;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Http\Request;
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

    /** Book with the chosen courier driver, record the shipment, then move fulfilling -> shipped. */
    public function ship(Request $request, Invoice $invoice, CourierRegistry $couriers)
    {
        $data = $request->validate([
            'courier_id' => ['required', 'exists:couriers,id'],
            'cod_amount' => ['required', 'numeric', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'options' => ['nullable', 'array'],
            'options.recipient_city' => ['nullable', 'integer'],
            'options.recipient_zone' => ['nullable', 'integer'],
            'options.recipient_area' => ['nullable', 'integer'],
            'options.item_weight' => ['nullable', 'numeric', 'min:0'],
            'options.item_description' => ['nullable', 'string', 'max:500'],
        ]);
        $courier = Courier::findOrFail($data['courier_id']);
        abort_unless($courier->active, 422, 'Courier is not active.');

        if (($cur = $this->fulfillment->current($invoice)) !== InvoiceFulfillment::FULFILLING) {
            return back()->with('error', "Cannot ship invoice #{$invoice->id}: it is {$cur}.");
        }

        try {
            $invoice->cod = $data['cod_amount'];
            $invoice->save();
            $shipment = $couriers->for($courier)->book($invoice, ($data['options'] ?? []) + ['item_weight' => $invoice->wgt ?: 0.5]);
            if (isset($data['cost'])) {
                $shipment->update(['cost' => $data['cost']]);
            }
            $this->fulfillment->ship($invoice, ['shipment_id' => $shipment->id, 'courier' => $courier->code]);
        } catch (Throwable $e) {
            return back()->with('error', 'Shipping failed: '.$e->getMessage());
        }

        return back()->with('success', 'Shipment booked.');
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
