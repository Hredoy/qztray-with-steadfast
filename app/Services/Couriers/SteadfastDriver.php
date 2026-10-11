<?php

namespace App\Services\Couriers;

use App\Models\Invoice;
use App\Models\Shipment;
use RuntimeException;
use SabitAhmad\SteadFast\DTO\OrderRequest;
use SabitAhmad\SteadFast\SteadFast;

class SteadfastDriver extends BaseDriver
{
    public function __construct(private SteadFast $steadfast) {}

    public function book(Invoice $invoice, array $options = []): Shipment
    {
        if ($invoice->stead_fast_id) {
            throw new RuntimeException('Steadfast order already created: '.$invoice->stead_fast_id);
        }

        // Same call as InvoiceController::bookSteadfast.
        $response = $this->steadfast->createOrder(new OrderRequest(
            invoice: $invoice->invoice_id,
            recipient_name: $invoice->name,
            recipient_phone: $invoice->phone,
            recipient_address: $invoice->address,
            cod_amount: $invoice->cod,
            note: $invoice->notes ?? 'Handle with care'
        ));

        if (! $response->status) {
            throw new RuntimeException('Steadfast booking failed.');
        }

        $id = (string) $response->consignment['consignment_id'];
        $invoice->stead_fast_id = $id;
        $invoice->courier = 'steadfast';
        $invoice->save();

        return $this->record($invoice, $id, null, null, $response->consignment);
    }

    public function track(Shipment $shipment): string
    {
        $response = $this->steadfast->checkStatusByConsignmentId((int) $shipment->consignment_id);

        return $this->applyStatus($shipment, $response->isSuccessful() ? $response->delivery_status : null);
    }
}
