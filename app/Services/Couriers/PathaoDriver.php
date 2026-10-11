<?php

namespace App\Services\Couriers;

use App\Models\Invoice;
use App\Models\Shipment;
use App\Services\PathaoCourierService;
use RuntimeException;

class PathaoDriver extends BaseDriver
{
    public function __construct(private PathaoCourierService $pathao) {}

    /** $options: recipient_city, recipient_zone, recipient_area?, item_weight, item_description? */
    public function book(Invoice $invoice, array $options = []): Shipment
    {
        if ($invoice->pathao_consignment_id) {
            throw new RuntimeException('Pathao order already created: '.$invoice->pathao_consignment_id);
        }
        $storeId = $this->pathao->storeId() ?: throw new RuntimeException('Pathao Store ID is not configured.');

        // Same payload as InvoiceController::bookPathao.
        $result = $this->pathao->createOrder([
            'store_id' => $storeId,
            'merchant_order_id' => $invoice->invoice_id,
            'recipient_name' => $invoice->name,
            'recipient_phone' => $invoice->phone,
            'recipient_address' => $invoice->address,
            'recipient_city' => $options['recipient_city'],
            'recipient_zone' => $options['recipient_zone'],
            'recipient_area' => $options['recipient_area'] ?? null,
            'delivery_type' => 48,
            'item_type' => 2,
            'special_instruction' => $invoice->notes ?? 'Handle with care',
            'item_quantity' => 1,
            'item_weight' => $options['item_weight'],
            'item_description' => $options['item_description'] ?? $invoice->instruction,
            'amount_to_collect' => (float) $invoice->cod,
        ]);

        if (! $result['consignment_id']) {
            throw new RuntimeException('Pathao booking failed.');
        }

        $invoice->pathao_consignment_id = $result['consignment_id'];
        $invoice->courier = 'pathao';
        $invoice->delivery_status = $result['order_status'];
        $invoice->delivery_status_checked_at = now();
        $invoice->pathao_meta = [
            'city' => $options['recipient_city'],
            'zone' => $options['recipient_zone'],
            'area' => $options['recipient_area'] ?? null,
            'delivery_fee' => $result['delivery_fee'],
        ];
        $invoice->save();

        return $this->record($invoice, $result['consignment_id'], $result['order_status'], $result['delivery_fee'], $result['raw']);
    }

    public function track(Shipment $shipment): string
    {
        return $this->applyStatus($shipment, $this->pathao->orderInfo($shipment->consignment_id)['order_status'] ?? null);
    }
}
