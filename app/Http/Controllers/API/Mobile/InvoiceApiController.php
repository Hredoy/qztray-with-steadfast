<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InvoiceController as WebInvoiceController;
use App\Models\BusinessSetting;
use App\Models\Invoice;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Services\DirectPrintService;
use App\Services\IdGenerateService;
use App\Exceptions\IllegalFulfillmentTransition;
use App\Services\Sales\InvoiceFulfillment;
use App\Services\Sales\SaleCreator;
use App\Services\InvoicePrintPdfService;
use App\Services\CarrybeeCourierService;
use App\Services\PathaoCourierService;
use App\Services\WhatsAppFreeService;
use App\Support\MobileData;
use Illuminate\Http\Request;
use SabitAhmad\SteadFast\DTO\OrderRequest;
use SabitAhmad\SteadFast\Exceptions\SteadfastException;
use SabitAhmad\SteadFast\SteadFast;

class InvoiceApiController extends Controller
{
    public function index(Request $request)
    {
        $invoices = Invoice::query()
            ->with(['items', 'shipments.courier:id,name,code'])
            ->filter(array_filter($request->only(['search', 'q', 'courier', 'status', 'fulfillment', 'payment', 'customer_id', 'from', 'to', 'all']), 'filled'))
            ->latest('id')
            ->paginate((int) $request->integer('per_page', 15))
            ->withQueryString();

        return response()->json([
            'data' => $invoices->getCollection()->map(fn (Invoice $invoice) => MobileData::invoice($invoice, $request->bearerToken()))->values(),
            'meta' => MobileData::pagination($invoices),
            'total_invoice_sum' => (float) Invoice::sum('total'),
        ]);
    }

    public function store(Request $request, IdGenerateService $idGenerateService, SaleCreator $sales)
    {
        $data = $this->validated($request, $lines = SaleCreator::isLinePayload($request->all()));
        $data['invoice_id'] = $idGenerateService->generateNextSaleInvoiceNo();

        if ($lines) {
            return response()->json([
                'message' => 'Invoice created successfully. Choose a courier to book delivery.',
                'data' => MobileData::invoice($sales->create($data, $request->all()), $request->bearerToken()),
            ], 201);
        }

        if ((int) $request->delivery_type === 1) {
            $data['cod'] = 0;
        }

        $data['wgt'] = trim((string) ($data['wgt'] ?? '')) ?: '0.1';
        $invoice = Invoice::create($data);
        $invoice->events()->create(['type' => 'created', 'user_id' => auth()->id()]);

        return response()->json([
            'message' => 'Invoice created successfully. Choose a courier to book delivery.',
            'data' => MobileData::invoice($invoice, $request->bearerToken()),
        ], 201);
    }

    public function show(Request $request, Invoice $invoice, WhatsAppFreeService $whatsAppFreeService)
    {
        $invoice->load(['customer', 'orderNote', 'items', 'shipments.courier:id,name,code']);

        $whatsappSettings = BusinessSetting::where('key', 'whatsapp')->first();
        $waLink = null;

        if ($whatsappSettings && $whatsappSettings->value) {
            $waData = $whatsappSettings->value;
            $waLink = $whatsAppFreeService->deliveryLink(
                deliveryPhone: $waData['delivery_man_phone'] ?? '',
                message: $waData['delivery_man_message'] ?? ''
            );
        }

        $data = MobileData::invoice($invoice, $request->bearerToken());
        // What the app's product editor needs (same rules as the web edit page).
        $data['line_editable'] = SaleCreator::isLineEditable($invoice);
        $data['can_edit_price'] = (bool) $request->user()?->can('prices.edit');
        $data['delivery_charge'] = (float) $invoice->delivery_charge;
        if ($data['line_editable']) {
            $stock = StockLevel::where('warehouse_id', $invoice->warehouse_id)
                ->whereIn('product_variant_id', $invoice->items->pluck('product_variant_id'))->get()->keyBy('product_variant_id');
            // Free to sell = on hand - reserved, plus this invoice's own units.
            $data['items'] = array_map(fn ($i) => $i + ['available' => $i['qty'] + max(0, (int) (($stock[$i['product_variant_id']]->on_hand ?? 0) - ($stock[$i['product_variant_id']]->reserved ?? 0)))], $data['items']);
        }

        return response()->json([
            'data' => $data,
            'whatsapp_link' => $waLink,
        ]);
    }

    public function update(Request $request, Invoice $invoice, SaleCreator $sales)
    {
        if ($request->has('items') && SaleCreator::isLinePayload($request->all())) {
            $invoice = $sales->update($invoice, $this->validated($request, true), $request->all());
            $booked = $invoice->stead_fast_id || $invoice->pathao_consignment_id || $invoice->carrybee_consignment_id || $invoice->shipments()->exists();

            return response()->json([
                'message' => 'Invoice updated. Stock has been adjusted.'.($booked ? ' A courier is already booked: its COD amount was NOT changed.' : ''),
                'data' => MobileData::invoice($invoice->fresh()->load('items'), $request->bearerToken()),
            ]);
        }

        $data = $this->validated($request, false);

        if ((int) $request->delivery_type === 1) {
            $data['cod'] = 0;
        }

        $invoice->update($data);

        return response()->json([
            'message' => 'Invoice updated successfully.',
            'data' => MobileData::invoice($invoice->fresh(), $request->bearerToken()),
        ]);
    }

    public function destroy(Invoice $invoice)
    {
        $invoice->delete();

        return response()->json(['message' => 'Invoice deleted successfully.']);
    }

    public function bookSteadfast(Request $request, Invoice $invoice, SteadFast $steadfast)
    {
        if ($invoice->stead_fast_id) {
            return response()->json(['message' => 'Steadfast order already created: '.$invoice->stead_fast_id], 422);
        }

        try {
            $this->bookSteadfastInternal($invoice, $steadfast);
        } catch (SteadfastException $e) {
            return response()->json(['message' => 'Steadfast booking failed: '.$e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Steadfast order created: '.$invoice->stead_fast_id,
            'data' => MobileData::invoice($invoice->fresh(), $request->bearerToken()),
        ]);
    }

    /** Fulfillment transitions: start | ship | unship | deliver | pickup | return | cancel. `ship` starts fulfilling first when still confirmed/ready. */
    public function fulfillment(Request $request, Invoice $invoice, string $action, InvoiceFulfillment $fulfillment)
    {
        abort_unless(in_array($action, ['start', 'ship', 'unship', 'deliver', 'pickup', 'return', 'cancel'], true), 404);
        $data = $request->validate(['reason' => [in_array($action, ['return', 'cancel'], true) ? 'required' : 'nullable', 'string', 'max:500']]);

        try {
            match ($action) {
                'start' => $fulfillment->startFulfilling($invoice),
                'ship' => (function () use ($fulfillment, $invoice) {
                    if (in_array($fulfillment->current($invoice), [InvoiceFulfillment::CONFIRMED, InvoiceFulfillment::READY], true)) {
                        $fulfillment->startFulfilling($invoice);
                    }
                    $fulfillment->ship($invoice, ['courier' => $invoice->courier]);
                })(),
                'unship' => $fulfillment->unship($invoice),
                'deliver' => $fulfillment->deliver($invoice),
                'pickup' => $fulfillment->pickup($invoice),
                'return' => $fulfillment->return($invoice, $data['reason']),
                'cancel' => $fulfillment->cancel($invoice, $data['reason']),
            };
        } catch (IllegalFulfillmentTransition $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Invoice updated.',
            'data' => MobileData::invoice($invoice->fresh()->load('items'), $request->bearerToken()),
        ]);
    }

    public function pathaoCities(PathaoCourierService $pathao)
    {
        return response()->json(['data' => $pathao->cities()]);
    }

    public function pathaoZones(int $cityId, PathaoCourierService $pathao)
    {
        return response()->json(['data' => $pathao->zones($cityId)]);
    }

    public function pathaoAreas(int $zoneId, PathaoCourierService $pathao)
    {
        return response()->json(['data' => $pathao->areas($zoneId)]);
    }

    public function bookPathao(Request $request, Invoice $invoice, PathaoCourierService $pathao)
    {
        if ($invoice->pathao_consignment_id) {
            return response()->json(['message' => 'Pathao order already created: '.$invoice->pathao_consignment_id], 422);
        }

        $data = $request->validate([
            'recipient_city' => ['required', 'integer'],
            'recipient_zone' => ['required', 'integer'],
            'recipient_area' => ['nullable', 'integer'],
            'item_weight' => ['required', 'numeric', 'min:0.1'],
            'item_description' => ['nullable', 'string', 'max:500'],
        ]);


        $storeId = $pathao->storeId();

        if (! $storeId) {
            return response()->json(['message' => 'Pathao Store ID is not configured.'], 422);
        }

        try {
            $result = $pathao->createOrder([
                'store_id' => $storeId,
                'merchant_order_id' => $invoice->invoice_id,
                'recipient_name' => $invoice->name,
                'recipient_phone' => $invoice->phone,
                'recipient_address' => $invoice->address,
                'recipient_city' => $data['recipient_city'],
                'recipient_zone' => $data['recipient_zone'],
                'recipient_area' => $data['recipient_area'] ?? null,
                'delivery_type' => 48,
                'item_type' => 2,
                'special_instruction' => $invoice->notes ?? 'Handle with care',
                'item_quantity' => 1,
                'item_weight' => $data['item_weight'],
                'item_description' => $data['item_description'] ?? $invoice->instruction,
                'amount_to_collect' => (float) $invoice->cod,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Pathao booking failed: '.$e->getMessage()], 422);
        }

        if (! $result['consignment_id']) {
            return response()->json(['message' => 'Pathao booking failed. Please try again.'], 422);
        }

        $invoice->pathao_consignment_id = $result['consignment_id'];
        $invoice->courier = 'pathao';
        $invoice->delivery_status = $result['order_status'];
        $invoice->delivery_status_checked_at = now();
        $invoice->pathao_meta = [
            'city' => $data['recipient_city'],
            'zone' => $data['recipient_zone'],
            'area' => $data['recipient_area'] ?? null,
            'delivery_fee' => $result['delivery_fee'],
        ];
        $invoice->save();

        return response()->json([
            'message' => 'Pathao order created: '.$invoice->pathao_consignment_id,
            'data' => MobileData::invoice($invoice->fresh(), $request->bearerToken()),
        ]);
    }

    public function carrybeeCities(CarrybeeCourierService $carrybee)
    {
        return response()->json(['data' => $carrybee->cities()]);
    }

    public function carrybeeZones(int $cityId, CarrybeeCourierService $carrybee)
    {
        return response()->json(['data' => $carrybee->zones($cityId)]);
    }

    public function carrybeeAreas(int $cityId, int $zoneId, CarrybeeCourierService $carrybee)
    {
        return response()->json(['data' => $carrybee->areas($cityId, $zoneId)]);
    }

    public function bookCarrybee(Request $request, Invoice $invoice, CarrybeeCourierService $carrybee)
    {
        if ($invoice->carrybee_consignment_id) {
            return response()->json(['message' => 'Carrybee order already created: '.$invoice->carrybee_consignment_id], 422);
        }

        $data = $request->validate([
            'recipient_city' => ['required', 'integer'],
            'recipient_zone' => ['required', 'integer'],
            'recipient_area' => ['nullable', 'integer'],
            'item_weight' => ['required', 'integer', 'min:1', 'max:25000'],
            'item_description' => ['nullable', 'string', 'max:255'],
        ]);

        $storeId = $carrybee->storeId();

        if (! $storeId) {
            return response()->json(['message' => 'Carrybee Store ID is not configured.'], 422);
        }

        try {
            $result = $carrybee->createOrder([
                'store_id' => $storeId,
                'merchant_order_id' => $invoice->invoice_id,
                'delivery_type' => 1,
                'product_type' => 1,
                'recipient_name' => $invoice->name,
                'recipient_phone' => $invoice->phone,
                'recipient_address' => $invoice->address,
                'city_id' => $data['recipient_city'],
                'zone_id' => $data['recipient_zone'],
                'area_id' => $data['recipient_area'] ?? null,
                'special_instruction' => $invoice->notes ?? 'Handle with care',
                'product_description' => $data['item_description'] ?? $invoice->instruction,
                'item_weight' => $data['item_weight'],
                'item_quantity' => 1,
                'collectable_amount' => (int) $invoice->cod,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Carrybee booking failed: '.$e->getMessage()], 422);
        }

        if (! $result['consignment_id']) {
            return response()->json(['message' => 'Carrybee booking failed. Please try again.'], 422);
        }

        $invoice->carrybee_consignment_id = $result['consignment_id'];
        $invoice->courier = 'carrybee';
        $invoice->delivery_status_checked_at = now();
        $invoice->carrybee_meta = [
            'city' => $data['recipient_city'],
            'zone' => $data['recipient_zone'],
            'area' => $data['recipient_area'] ?? null,
            'delivery_fee' => $result['delivery_fee'],
            'cod_fee' => $result['cod_fee'],
        ];
        $invoice->save();

        return response()->json([
            'message' => 'Carrybee order created: '.$invoice->carrybee_consignment_id,
            'data' => MobileData::invoice($invoice->fresh(), $request->bearerToken()),
        ]);
    }

    public function refreshTracking(Request $request, Invoice $invoice, PathaoCourierService $pathao, CarrybeeCourierService $carrybee, SteadFast $steadfast)
    {
        try {
            if ($invoice->courier === 'pathao' && $invoice->pathao_consignment_id) {
                $info = $pathao->orderInfo($invoice->pathao_consignment_id);
                $status = $info['order_status'] ?? null;
                $this->applyStatus($invoice, $status);
            } elseif ($invoice->courier === 'carrybee' && $invoice->carrybee_consignment_id) {
                $info = $carrybee->orderInfo($invoice->carrybee_consignment_id);
                $status = $info['transfer_status'] ?? null;
                $this->applyStatus($invoice, $status);
            } elseif ($invoice->stead_fast_id) {
                $response = $steadfast->checkStatusByConsignmentId((int) $invoice->stead_fast_id);
                $this->applyStatus($invoice, $response->isSuccessful() ? $response->delivery_status : null);
            } else {
                return response()->json(['message' => 'This invoice has no courier booking yet.'], 422);
            }
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Status check failed: '.$e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Delivery status refreshed.',
            'data' => MobileData::invoice($invoice->fresh(), $request->bearerToken()),
        ]);
    }

    private function applyStatus(Invoice $invoice, ?string $status): void
    {
        if ($status && $status !== $invoice->delivery_status) {
            $invoice->tracking_logs = [
                ...($invoice->tracking_logs ?? []),
                ['status' => $status, 'checked_at' => now()->toIso8601String()],
            ];
        }

        $invoice->delivery_status = $status ?? $invoice->delivery_status;
        $invoice->delivery_status_checked_at = now();
        $invoice->save();
    }

    public function directPrint(Request $request, Invoice $invoice, DirectPrintService $printer, WebInvoiceController $webInvoiceController)
    {
        return $webInvoiceController->directPrint($request, $invoice, $printer);
    }

    public function queuePrint(Request $request, Invoice $invoice, WebInvoiceController $webInvoiceController)
    {
        return $webInvoiceController->queuePrint($request, $invoice);
    }

    public function a4Pdf(Request $request, Invoice $invoice, WebInvoiceController $webInvoiceController, InvoicePrintPdfService $pdfService)
    {
        return $webInvoiceController->invoicePdf($request, $invoice, 'a4', $pdfService);
    }

    public function fulfillmentPdf(Request $request, Invoice $invoice, WebInvoiceController $webInvoiceController, InvoicePrintPdfService $pdfService)
    {
        return $webInvoiceController->invoicePdf($request, $invoice, 'fulfillment', $pdfService);
    }

    public function share(Invoice $invoice, \App\Services\InvoiceShareService $share)
    {
        return response()->json(['data' => $share->bundle($invoice)]);
    }

    public function packagingSlipPdf(Invoice $invoice, WebInvoiceController $webInvoiceController, InvoicePrintPdfService $pdfService)
    {
        return $webInvoiceController->packagingSlipPdf($invoice, $pdfService);
    }

    public function instructionPdf(Invoice $invoice, WebInvoiceController $webInvoiceController)
    {
        return $webInvoiceController->instructionPdf($invoice, app(\App\Services\ParseInstructionService::class));
    }

    public function combinedReceiptPdf(Invoice $invoice, WebInvoiceController $webInvoiceController)
    {
        return $webInvoiceController->combinedReceiptPdf($invoice);
    }

    public function logoPdf(Invoice $invoice, WebInvoiceController $webInvoiceController)
    {
        return $webInvoiceController->logoPdf($invoice);
    }

    private function bookSteadfastInternal(Invoice $invoice, SteadFast $steadfast): void
    {
        $order = new OrderRequest(
            invoice: $invoice->invoice_id,
            recipient_name: $invoice->name,
            recipient_phone: $invoice->phone,
            recipient_address: $invoice->address,
            cod_amount: $invoice->cod,
            note: $invoice->notes ?? 'Handle with care'
        );

        $response = $steadfast->createOrder($order);

        if ($response->status) {
            $invoice->stead_fast_id = $response->consignment['consignment_id'];
            $invoice->courier = 'steadfast';
            $invoice->save();
        }
    }

    private function validated(Request $request, bool $lines = false): array
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'order_note_id' => ['nullable', 'exists:order_notes,id'],
            'wgt' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'delivery_type' => ['required', 'in:1,2'],
            'cod' => ['nullable', 'numeric', 'min:0'],
            'total' => [$lines ? 'nullable' : 'required', 'numeric', 'min:0'],
            'instruction' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['nullable', 'array'],
            'items.*.product_variant_id' => ['required_without:items.*.new_product', 'nullable', 'exists:product_variants,id'],
            'allow_disabled' => ['nullable', 'boolean'],
        ] + ($lines ? SaleCreator::rules() + ['payment_method' => ['nullable', 'in:cash,bkash,nagad,bank,cod'], 'cash_account_id' => ['nullable', 'exists:cash_accounts,id']] : []));
        ProductVariant::assertSellable($data);

        // legacy path: items are only a sale guard; line path: SaleCreator reads items/payments from the request
        return \Illuminate\Support\Arr::except($data, ['items', 'allow_disabled', 'payments', 'order_discount', 'order_discount_type', 'delivery_charge', 'sale_type', 'coupons', 'redeem_points']);

    }
}
