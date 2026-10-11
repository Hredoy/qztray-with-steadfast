<?php

namespace App\Services\Couriers;

use App\Models\Courier;
use App\Models\Invoice;
use App\Models\Shipment;

abstract class BaseDriver implements CourierDriver
{
    protected Courier $courier;

    public function forCourier(Courier $courier): static
    {
        $this->courier = $courier;

        return $this;
    }

    public function cancel(Shipment $shipment, string $reason = ''): bool
    {
        return false; // shortcut: only Carrybee exposes cancel today, override there
    }

    protected function record(Invoice $invoice, string $consignment, ?string $status, $cost, array $payload): Shipment
    {
        return Shipment::create([
            'invoice_id' => $invoice->id,
            'courier_id' => $this->courier->id,
            'consignment_id' => $consignment,
            'tracking_code' => $consignment,
            'status' => Shipment::statusFromDelivery($status),
            'cod_amount' => (float) $invoice->cod,
            'cost' => $cost,
            'payload' => $payload,
            'booked_at' => now(),
        ]);
    }

    protected function applyStatus(Shipment $shipment, ?string $raw): string
    {
        if ($raw) {
            $shipment->update(['status' => Shipment::statusFromDelivery($raw)]);
        }

        return $shipment->status;
    }
}
