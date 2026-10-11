<?php

namespace App\Services\Couriers;

use App\Models\Invoice;
use App\Models\Shipment;
use App\Services\CarrybeeCourierService;
use RuntimeException;

class CarrybeeDriver extends BaseDriver
{
    public function __construct(private CarrybeeCourierService $carrybee) {}

    /** $options: recipient_city, recipient_zone, recipient_area?, item_weight, item_description? */
    public function book(Invoice $invoice, array $options = []): Shipment
    {
        if ($invoice->carrybee_consignment_id) {
            throw new RuntimeException('Carrybee order already created: '.$invoice->carrybee_consignment_id);
        }
        $storeId = $this->carrybee->storeId() ?: throw new RuntimeException('Carrybee Store ID is not configured.');

        // Same payload as InvoiceController::bookCarrybee.
        $result = $this->carrybee->createOrder([
            'store_id' => $storeId,
            'merchant_order_id' => $invoice->invoice_id,
            'delivery_type' => 1,
            'product_type' => 1,
            'recipient_name' => $invoice->name,
            'recipient_phone' => $invoice->phone,
            'recipient_address' => $invoice->address,
            'city_id' => $options['recipient_city'],
            'zone_id' => $options['recipient_zone'],
            'area_id' => $options['recipient_area'] ?? null,
            'special_instruction' => $invoice->notes ?? 'Handle with care',
            'product_description' => $options['item_description'] ?? $invoice->instruction,
            'item_weight' => $options['item_weight'],
            'item_quantity' => 1,
            'collectable_amount' => (int) $invoice->cod,
        ]);

        if (! $result['consignment_id']) {
            throw new RuntimeException('Carrybee booking failed.');
        }

        $invoice->carrybee_consignment_id = $result['consignment_id'];
        $invoice->courier = 'carrybee';
        $invoice->delivery_status_checked_at = now();
        $invoice->carrybee_meta = [
            'city' => $options['recipient_city'],
            'zone' => $options['recipient_zone'],
            'area' => $options['recipient_area'] ?? null,
            'delivery_fee' => $result['delivery_fee'],
            'cod_fee' => $result['cod_fee'],
        ];
        $invoice->save();

        return $this->record($invoice, $result['consignment_id'], null, $result['delivery_fee'], $result['raw']);
    }

    public function track(Shipment $shipment): string
    {
        return $this->applyStatus($shipment, $this->carrybee->orderInfo($shipment->consignment_id)['transfer_status'] ?? null);
    }

    public function cancel(Shipment $shipment, string $reason = ''): bool
    {
        $this->carrybee->cancelOrder($shipment->consignment_id, $reason);
        $shipment->update(['status' => 'cancelled']);

        return true;
    }
}
