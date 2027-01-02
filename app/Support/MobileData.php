<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\OrderNote;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MobileData
{
    public static function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toISOString(),
            'two_factor_enabled' => (bool) $user->two_factor_secret,
            'web_orders' => $user->can('web_orders.manage') && \App\Support\Feature::on('storefront'),
            'manage_shop' => $user->can('settings.manage') && \App\Support\Feature::on('storefront'),
            'inbox' => $user->can('inbox.use') && app(\App\Services\Inbox\Channels\ChannelRegistry::class)->connected() !== [],
        ];
    }

    public static function customer(Customer $customer, bool $detailed = false, ?string $apiToken = null): array
    {
        $payload = [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            // v3 additive fields
            'code' => $customer->code,
            'type' => $customer->type,
            'orders_count' => (int) $customer->orders_count,
            'total_spent' => (float) $customer->total_spent,
            'last_order_at' => $customer->last_order_at?->toISOString(),
            'addresses' => $customer->relationLoaded('addresses')
                ? $customer->addresses->map(fn ($address) => [
                    'id' => $address->id,
                    'address' => $address->address,
                ])->values()->all()
                : [],
            'created_at' => $customer->created_at?->toISOString(),
        ];

        if ($detailed) {
            $payload['totals'] = [
                'spend' => (float) $customer->invoices()->sum('total'),
                'paid' => (float) $customer->orderNotes()->sum('paid'),
                'due' => (float) $customer->orderNotes()->sum('due'),
            ];
            $payload['recent_order_notes'] = $customer->relationLoaded('orderNotes')
                ? $customer->orderNotes->map(fn (OrderNote $orderNote) => self::orderNote($orderNote, $apiToken))->values()->all()
                : [];
            $payload['recent_invoices'] = $customer->relationLoaded('invoices')
                ? $customer->invoices->map(fn (Invoice $invoice) => self::invoice($invoice, $apiToken))->values()->all()
                : [];
        }

        return $payload;
    }

    public static function orderNote(OrderNote $orderNote, ?string $apiToken = null): array
    {
        return [
            'id' => $orderNote->id,
            'customer_id' => $orderNote->customer_id,
            'invoice_id' => $orderNote->invoice_id,
            'name' => $orderNote->name,
            'phone' => $orderNote->phone,
            'address' => $orderNote->address,
            'product_list' => $orderNote->product_list,
            'thana' => $orderNote->thana,
            'district' => $orderNote->district,
            'is_draft' => (bool) $orderNote->is_draft,
            'conversation_id' => $orderNote->conversation_id,
            'paid' => (float) $orderNote->paid,
            'due' => (float) $orderNote->due,
            'total' => (float) $orderNote->total,
            'customer' => $orderNote->relationLoaded('customer') && $orderNote->customer
                ? self::customer($orderNote->customer)
                : null,
            'invoice' => $orderNote->relationLoaded('invoice') && $orderNote->invoice
                ? self::invoice($orderNote->invoice, $apiToken)
                : null,
            'created_at' => $orderNote->created_at?->toISOString(),
        ];
    }

    public static function invoice(Invoice $invoice, ?string $apiToken = null): array
    {
        $query = $apiToken ? '?api_token='.urlencode($apiToken) : '';

        return [
            'id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'order_note_id' => $invoice->order_note_id,
            'invoice_id' => $invoice->invoice_id,
            'stead_fast_id' => $invoice->stead_fast_id,
            'courier' => $invoice->courier,
            'pathao_consignment_id' => $invoice->pathao_consignment_id,
            'carrybee_consignment_id' => $invoice->carrybee_consignment_id,
            'delivery_status' => $invoice->delivery_status,
            'delivery_status_checked_at' => $invoice->delivery_status_checked_at?->toISOString(),
            'tracking_logs' => $invoice->tracking_logs ?? [],
            'wgt' => $invoice->wgt,
            'name' => $invoice->name,
            'phone' => $invoice->phone,
            'address' => $invoice->address,
            'cod' => (float) $invoice->cod,
            'delivery_type' => (int) $invoice->delivery_type,
            'total' => (float) $invoice->total,
            // v3 additive fields; legacy fields above keep their meaning.
            'grand_total' => (float) $invoice->grand_total,
            'paid' => (float) $invoice->paid_amount,
            'due' => (float) $invoice->due_amount,
            'payment_status' => $invoice->payment_status,
            'fulfillment_status' => $invoice->fulfillment_status,
            'fulfillment' => app(\App\Services\Sales\InvoiceFulfillment::class)->current($invoice),
            'stock_state' => $invoice->stock_state,
            'items' => $invoice->relationLoaded('items') ? $invoice->items->map(fn ($i) => [
                'id' => $i->id, 'product_variant_id' => $i->product_variant_id, 'name' => $i->name, 'sku' => $i->sku,
                'qty' => (int) $i->qty, 'unit_price' => (float) $i->unit_price, 'discount' => (float) $i->discount,
                'tax_amount' => (float) $i->tax_amount, 'line_total' => (float) $i->line_total,
            ])->values()->all() : [],
            'shipments' => $invoice->relationLoaded('shipments') ? $invoice->shipments->map(fn ($sh) => [
                'id' => $sh->id, 'courier' => $sh->courier?->name, 'courier_code' => $sh->courier?->code,
                'consignment_id' => $sh->consignment_id, 'status' => $sh->status, 'cod_amount' => (float) $sh->cod_amount,
            ])->values()->all() : [],
            'instruction' => $invoice->instruction,
            'notes' => $invoice->notes,
            'customer' => $invoice->relationLoaded('customer') && $invoice->customer
                ? self::customer($invoice->customer)
                : null,
            'order_note' => $invoice->relationLoaded('orderNote') && $invoice->orderNote
                ? self::orderNote($invoice->orderNote, $apiToken)
                : null,
            'print_urls' => [
                'packaging_slip' => url("/api/mobile/invoices/{$invoice->id}/print/packaging-slip{$query}"),
                'instruction_pdf' => url("/api/mobile/invoices/{$invoice->id}/print/instruction-pdf{$query}"),
                'combined_receipt' => url("/api/mobile/invoices/{$invoice->id}/print/combined-receipt{$query}"),
                'a4_pdf' => url("/api/mobile/invoices/{$invoice->id}/print/a4{$query}"),
                'logo_pdf' => url("/api/mobile/invoices/{$invoice->id}/print/logo-pdf{$query}"),
                'fulfillment_slip' => url("/api/mobile/invoices/{$invoice->id}/print/fulfillment{$query}"),
            ],
            'created_at' => $invoice->created_at?->toISOString(),
        ];
    }

    public static function product(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'description' => $product->description,
            'total_stock' => $product->relationLoaded('variants')
                ? $product->variants->sum('stock')
                : $product->totalStock(),
            'variants' => $product->relationLoaded('variants')
                ? $product->variants->map(fn (ProductVariant $variant) => self::variant($variant))->values()->all()
                : [],
        ];
    }

    public static function variant(ProductVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'product_id' => $variant->product_id,
            'variant_name' => $variant->variant_name,
            'sku' => $variant->sku,
            'cost_price' => (float) $variant->cost_price,
            'sale_price' => (float) $variant->sale_price,
            'stock' => (int) $variant->stock,
            'is_active' => (bool) $variant->is_active,
        ];
    }

    public static function purchaseImport(PurchaseImport $purchaseImport, bool $detailed = false): array
    {
        $payload = [
            'id' => $purchaseImport->id,
            'original_filename' => $purchaseImport->original_filename,
            'supplier' => $purchaseImport->supplier,
            'invoice_number' => $purchaseImport->invoice_number,
            'invoice_date' => $purchaseImport->invoice_date?->format('Y-m-d'),
            'total_amount' => (float) $purchaseImport->total_amount,
            // installed mobile builds still expect the legacy pending/confirmed vocabulary
            'status' => match ($purchaseImport->status) {
                'received' => 'confirmed', 'draft' => 'pending', default => $purchaseImport->status
            },
            'created_at' => $purchaseImport->created_at?->toISOString(),
        ];

        if ($detailed) {
            $payload['items'] = $purchaseImport->relationLoaded('items')
                ? $purchaseImport->items->map(fn (PurchaseImportItem $item) => self::purchaseImportItem($item))->values()->all()
                : [];
        }

        return $payload;
    }

    public static function purchaseImportItem(PurchaseImportItem $item): array
    {
        return [
            'id' => $item->id,
            'product_id' => $item->product_id,
            'product_variant_id' => $item->product_variant_id,
            'product_name' => $item->product_name,
            'variant_name' => $item->variant_name,
            'sku' => $item->sku,
            'quantity' => (int) $item->quantity,
            'unit_cost' => (float) $item->unit_cost,
            'total_cost' => (float) $item->total_cost,
        ];
    }

    public static function pagination(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
