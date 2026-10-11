<?php

namespace App\Services\Couriers;

use App\Models\Invoice;
use App\Models\Shipment;

interface CourierDriver
{
    /** Book via the existing courier service, mirror legacy invoice columns, create a shipment row. */
    public function book(Invoice $invoice, array $options = []): Shipment;

    /** Fetch the courier's current status and update the shipment; returns the mapped status. */
    public function track(Shipment $shipment): string;

    /** Cancel the booking where the courier supports it. */
    public function cancel(Shipment $shipment, string $reason = ''): bool;
}
