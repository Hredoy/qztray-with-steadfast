<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessPrintJob;
use App\Models\BusinessSetting;
use App\Models\CashAccount;
use App\Models\CashLedgerEntry;
use App\Models\Invoice;
use App\Models\PrintJob;
use App\Models\ProductVariant;
use App\Services\CarrybeeCourierService;
use App\Services\CashLedgerService;
use App\Services\DirectPrintService;
use App\Services\IdGenerateService;
use App\Services\InvoicePrintPdfService;
use App\Services\PathaoCourierService;
use App\Services\Sales\SaleCreator;
use App\Services\WhatsAppFreeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use SabitAhmad\SteadFast\DTO\OrderRequest;
use SabitAhmad\SteadFast\Exceptions\SteadfastException;
use SabitAhmad\SteadFast\SteadFast;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $filters = array_filter($request->only(['search', 'q', 'courier', 'status', 'fulfillment', 'payment', 'customer_id', 'from', 'to', 'sale_type', 'all']), 'filled');
        $filters['search'] ??= $filters['q'] ?? null;
        unset($filters['q']);
        $filters = array_filter($filters, 'filled');
        $query = Invoice::query()->filter($filters);

        $fulfillment = app(\App\Services\Sales\InvoiceFulfillment::class);
        $invoices = (clone $query)
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Invoice $i) => $i->setAttribute('fulfillment', $fulfillment->current($i)));

        $totalInvoiceSum = (clone $query)->sum('total');

        return Inertia::render('invoices/Index', [
            'invoices' => $invoices,
            'filters' => $filters,
            'stageCounts' => $this->stageCounts($filters),
            'preorderEnabled' => \App\Support\Erp\PreorderSettings::enabled(),
            'fulfillmentOptions' => ['pre_ordered', 'in_procurement', 'partially_arrived', 'ready', 'confirmed', 'fulfilling', 'shipped', 'delivered', 'returned', 'cancelled'],
            'paymentOptions' => ['unpaid', 'partial', 'paid'],
            'customers' => \App\Models\Customer::orderBy('name')->limit(500)->get(['id', 'name']),
            'courierOptions' => ['steadfast', 'pathao', 'carrybee'],
            'couriers' => \App\Models\Courier::where('active', true)->orderBy('name')->get(['id', 'name', 'driver']),
            'statusOptions' => Invoice::query()
                ->whereNotNull('delivery_status')
                ->distinct()
                ->orderBy('delivery_status')
                ->pluck('delivery_status'),
            'totalInvoiceSum' => $totalInvoiceSum,
            'recentPrintJobs' => PrintJob::query()
                ->with('invoice:id,invoice_id,name')
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }

    /** Count per stage tab, matching what clicking it lists: every other filter applies, and cancelled orders only show under "Cancelled" (or when asked for). */
    private function stageCounts(array $filters): array
    {
        $showCancelled = ! empty($filters['all']) || ($filters['status'] ?? null) === 'cancelled';
        $counts = ['all' => 0];
        $rows = Invoice::query()->filter(['all' => 1] + \Illuminate\Support\Arr::except($filters, 'fulfillment'))
            ->selectRaw("fulfillment_status, case when delivery_status = 'cancelled' then 1 else 0 end as courier_cancelled, count(*) as n")
            ->groupByRaw('1, 2')
            ->toBase()->get();
        foreach ($rows as $r) {
            $state = $r->fulfillment_status;
            $hidden = ! $showCancelled && ($state === 'cancelled' || $r->courier_cancelled);
            $counts['all'] += $hidden ? 0 : (int) $r->n;
            // Legacy rows (null status) are not matched by the fulfillment filter, so they only count under "All".
            if ($state !== null && ($state === 'cancelled' || ! $hidden)) {
                $counts[$state] = ($counts[$state] ?? 0) + (int) $r->n;
            }
        }

        return $counts;
    }

    /** Customers for the invoice form dropdown, each with their most recent saved address so picking one fills the address. */
    private function customerOptions()
    {
        return \App\Models\Customer::orderBy('name')
            ->with(['addresses' => fn ($q) => $q->latest('id')])
            ->get(['id', 'name', 'phone', 'loyalty_points'])
            ->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'loyalty_points' => $c->loyalty_points,
                'address' => $c->addresses->first()?->address,
            ])->values();
    }

    public function create()
    {
        return Inertia::render('invoices/Create', [
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type']),
            'customers' => $this->customerOptions(),
            'sale' => [
                'tax' => \App\Support\Erp\TaxSettings::default(),
                'enforce' => \App\Support\Feature::on('inventory_enforce'),
                'canEditPrice' => (bool) auth()->user()?->can('prices.edit'),
                'loyalty' => array_intersect_key(\App\Services\Customers\LoyaltyService::settings(), array_flip(['enabled', 'redeem_value', 'min_redeem_points', 'max_redeem_percent'])),
                'preorder' => ['enabled' => \App\Support\Erp\PreorderSettings::enabled(), 'depositMinPercent' => \App\Support\Erp\PreorderSettings::get()['deposit_min_percent']],
            ],
        ]);
    }

    public function store(Request $request, IdGenerateService $idGenerateService, CashLedgerService $ledger, SaleCreator $sales)
    {
        $payload = $request->all();
        $data = $this->validated($request, $lines = SaleCreator::isLinePayload($payload));
        $data['invoice_id'] = $idGenerateService->generateNextSaleInvoiceNo();

        if ($lines) {
            $invoice = $sales->create($data, $request->all());

            return redirect()
                ->route('invoices.show', $invoice->id)
                ->with('success', 'Invoice created successfully. Choose a courier to book delivery.')
                ->with('warning', $invoice->events()->where('type', 'credit_limit_warning')->first()?->payload['message'] ?? null);
        }

        $isWalkIn = (int) $request->delivery_type === 1;

        if ($isWalkIn) {
            $data['cod'] = 0;
        } elseif (empty($data['payment_method'])) {
            $data['payment_method'] = 'cod';
            $data['cash_account_id'] = null;
        }
        $data['wgt'] = trim((string) ($data['wgt'] ?? '')) ?: '0.1';
        $invoice = Invoice::create($data);
        $invoice->events()->create(['type' => 'created', 'user_id' => auth()->id()]);

        // Local/walk-in sales settle immediately in cash, unlike courier COD which
        // is only collected on delivery — post it to the ledger right away.
        if ($isWalkIn && $invoice->cash_account_id) {
            $ledger->post($invoice->cashAccount, CashLedgerEntry::SOURCE_SALE, $invoice->id, (float) $invoice->total);
        }

        return redirect()
            ->route('invoices.show', $invoice->id)
            ->with('success', 'Invoice created successfully. Choose a courier to book delivery.');
    }

    public function show(Invoice $invoice, WhatsAppFreeService $whatsAppFreeService)
    {
        $invoice->load([
            'customer', 'orderNote', 'items', 'payments.cashAccount:id,name',
            'events' => fn ($q) => $q->latest('id')->limit(30),
        ]);

        $whatsappSettings = BusinessSetting::where('key', 'whatsapp')->first();

        if ($whatsappSettings && $whatsappSettings->value) {
            $waData = $whatsappSettings->value;
            $waLink = $whatsAppFreeService->deliveryLink(deliveryPhone: $waData['delivery_man_phone'], message: $waData['delivery_man_message']);
        }

        return Inertia::render('invoices/Show', [
            'invoice' => $invoice,
            'walink' => $waLink ?? null,
            'fulfillment' => app(\App\Services\Sales\InvoiceFulfillment::class)->current($invoice),
            'preorder' => $this->preorderCancelInfo($invoice),
            'advance' => $invoice->customer_id ? app(\App\Services\CustomerLedgerService::class)->availableAdvance($invoice->customer_id) : 0,
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name']),
            'couriers' => \App\Models\Courier::where('active', true)->orderBy('name')->get(['id', 'code', 'name', 'driver']),
            'shipments' => $invoice->shipments()->with('courier:id,name,code')->latest('id')->get(),
            'printJobs' => $invoice->printJobs()
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }

    /** Data for the pre-order cancel dialog (Day 63); null unless this is an open pre-order. */
    private function preorderCancelInfo(Invoice $invoice): ?array
    {
        if ($invoice->sale_type !== 'preorder' || ! in_array($invoice->fulfillment_status, \App\Services\Sales\InvoiceFulfillment::PREORDER_STATES, true)) {
            return null;
        }

        return [
            'held' => (float) $invoice->paid_amount,
            'default' => app(\App\Services\Preorder\PreorderCancellation::class)->defaultChoice($invoice),
            'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name']),
            'targets' => $invoice->customer_id ? Invoice::where('sale_type', 'preorder')->where('customer_id', $invoice->customer_id)->where('id', '!=', $invoice->id)
                ->whereIn('fulfillment_status', \App\Services\Sales\InvoiceFulfillment::PREORDER_STATES)->get(['id', 'invoice_id', 'grand_total']) : [],
        ];
    }

    public function edit(Invoice $invoice)
    {
        $invoice->load('items');
        $editable = SaleCreator::isLineEditable($invoice);
        $props = ['invoice' => $invoice, 'lineEdit' => $editable];
        if ($editable) {
            $stock = \App\Models\StockLevel::where('warehouse_id', $invoice->warehouse_id)
                ->whereIn('product_variant_id', $invoice->items->pluck('product_variant_id'))->get()->keyBy('product_variant_id');
            $props += [
                'lines' => $invoice->items->map(fn ($i) => [
                    'product_variant_id' => $i->product_variant_id, 'name' => $i->name, 'sku' => $i->sku, 'qty' => (int) $i->qty,
                    // what's free to sell = on hand − reserved by others; this invoice's own reservation counts as available
                    'available' => max(0, (int) (($stock[$i->product_variant_id]->on_hand ?? 0) - ($stock[$i->product_variant_id]->reserved ?? 0))) + (int) $i->qty,
                    'base_price' => (float) $i->unit_price,
                    'unit_price' => auth()->user()?->can('prices.edit') ? (float) $i->unit_price : null,
                    'discount' => (float) $i->discount > 0 ? (float) $i->discount : '', 'discount_type' => 'fixed',
                    'tax_rate' => $i->tax_rate !== null ? (float) $i->tax_rate : '',
                ])->values(),
                'cashAccounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type']),
                'customers' => $this->customerOptions(),
                'deliveryCharge' => (float) $invoice->delivery_charge,
                'sale' => [
                    'tax' => \App\Support\Erp\TaxSettings::default(),
                    'enforce' => \App\Support\Feature::on('inventory_enforce'),
                    'canEditPrice' => (bool) auth()->user()?->can('prices.edit'),
                ],
            ];
        }

        return Inertia::render('invoices/Edit', $props);
    }

    public function update(Request $request, Invoice $invoice, SaleCreator $sales)
    {
        if ($request->has('items') && SaleCreator::isLinePayload($request->all())) {
            $data = $this->validated($request, true);
            $sales->update($invoice, $data, $request->all());
            $booked = $invoice->stead_fast_id || $invoice->pathao_consignment_id || $invoice->carrybee_consignment_id || $invoice->shipments()->exists();

            return redirect()->route('invoices.show', $invoice->id)
                ->with('success', 'Invoice updated. Stock has been adjusted.')
                ->with('warning', $booked ? 'A courier is already booked: its COD amount was NOT changed. Update it with the courier.' : null);
        }

        $data = $this->validated($request, false);

        if ((int) $request->delivery_type === 1) {
            $data['cod'] = 0;
        } elseif (empty($data['payment_method'])) {
            $data['payment_method'] = 'cod';
        }

        $invoice->update($data);

        return redirect()
            ->route('invoices.show', $invoice->id)
            ->with('success', 'Invoice updated successfully.');
    }

    public function destroy(Invoice $invoice)
    {
        $invoice->delete();

        return redirect()
            ->route('invoices.index')
            ->with('success', 'Invoice deleted successfully.');
    }

    public function bookSteadfast(Invoice $invoice, SteadFast $steadfast)
    {
        if ($invoice->stead_fast_id) {
            return back()->with('error', 'Steadfast order already created: '.$invoice->stead_fast_id);
        }

        $order = new OrderRequest(
            invoice: $invoice->invoice_id,
            recipient_name: $invoice->name,
            recipient_phone: $invoice->phone,
            recipient_address: $invoice->address,
            cod_amount: $invoice->cod,
            note: $invoice->notes ?? 'Handle with care'
        );

        try {
            $response = $steadfast->createOrder($order);
        } catch (SteadfastException $e) {
            return back()->with('error', 'Steadfast booking failed: '.$e->getMessage());
        }

        if ($response->status) {
            $invoice->stead_fast_id = $response->consignment['consignment_id'];
            $invoice->courier = 'steadfast';
            $invoice->save();

            return back()->with('success', 'Steadfast order created: '.$invoice->stead_fast_id);
        }

        return back()->with('error', 'Steadfast booking failed. Please try again.');
    }

    /**
     * Cities for the Pathao courier-selection form on the invoice page.
     */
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
            return back()->with('error', 'Pathao order already created: '.$invoice->pathao_consignment_id);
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
            return back()->with('error', 'Pathao Store ID is not configured. Set it under Business Settings > Integrations.');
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
                'delivery_type' => 48, // Normal delivery
                'item_type' => 2, // Parcel
                'special_instruction' => $invoice->notes ?? 'Handle with care',
                'item_quantity' => 1,
                'item_weight' => $data['item_weight'],
                'item_description' => $data['item_description'] ?? $invoice->instruction,
                'amount_to_collect' => (float) $invoice->cod,
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Pathao booking failed: '.$e->getMessage());
        }

        if (! $result['consignment_id']) {
            return back()->with('error', 'Pathao booking failed. Please try again.');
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

        return back()->with('success', 'Pathao order created: '.$invoice->pathao_consignment_id);
    }

    /**
     * Cities for the Carrybee courier-selection form on the invoice page.
     */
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
            return back()->with('error', 'Carrybee order already created: '.$invoice->carrybee_consignment_id);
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
            return back()->with('error', 'Carrybee Store ID is not configured. Set it under Business Settings > Integrations.');
        }

        try {
            $result = $carrybee->createOrder([
                'store_id' => $storeId,
                'merchant_order_id' => $invoice->invoice_id,
                'delivery_type' => 1, // Normal
                'product_type' => 1, // Parcel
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
            return back()->with('error', 'Carrybee booking failed: '.$e->getMessage());
        }

        if (! $result['consignment_id']) {
            return back()->with('error', 'Carrybee booking failed. Please try again.');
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

        return back()->with('success', 'Carrybee order created: '.$invoice->carrybee_consignment_id);
    }

    public function refreshTracking(Invoice $invoice, PathaoCourierService $pathao, CarrybeeCourierService $carrybee, SteadFast $steadfast)
    {
        if ($invoice->courier === 'pathao' && $invoice->pathao_consignment_id) {
            try {
                $info = $pathao->orderInfo($invoice->pathao_consignment_id);
                $status = $info['order_status'] ?? null;

                if ($status && $status !== $invoice->delivery_status) {
                    $invoice->tracking_logs = [
                        ...($invoice->tracking_logs ?? []),
                        ['status' => $status, 'checked_at' => now()->toIso8601String()],
                    ];
                }

                $invoice->delivery_status = $status ?? $invoice->delivery_status;
                $invoice->delivery_status_checked_at = now();
                $invoice->save();
            } catch (\Throwable $e) {
                return back()->with('error', 'Pathao status check failed: '.$e->getMessage());
            }
        } elseif ($invoice->courier === 'carrybee' && $invoice->carrybee_consignment_id) {
            try {
                $info = $carrybee->orderInfo($invoice->carrybee_consignment_id);
                $status = $info['transfer_status'] ?? null;

                if ($status && $status !== $invoice->delivery_status) {
                    $invoice->tracking_logs = [
                        ...($invoice->tracking_logs ?? []),
                        ['status' => $status, 'checked_at' => now()->toIso8601String()],
                    ];
                }

                $invoice->delivery_status = $status ?? $invoice->delivery_status;
                $invoice->delivery_status_checked_at = now();
                $invoice->save();
            } catch (\Throwable $e) {
                return back()->with('error', 'Carrybee status check failed: '.$e->getMessage());
            }
        } elseif ($invoice->stead_fast_id) {
            try {
                $response = $steadfast->checkStatusByConsignmentId((int) $invoice->stead_fast_id);

                if ($response->isSuccessful() && $response->delivery_status !== $invoice->delivery_status) {
                    $invoice->tracking_logs = [
                        ...($invoice->tracking_logs ?? []),
                        ['status' => $response->delivery_status, 'checked_at' => now()->toIso8601String()],
                    ];
                }

                $invoice->delivery_status = $response->delivery_status ?? $invoice->delivery_status;
                $invoice->delivery_status_checked_at = now();
                $invoice->save();
            } catch (SteadfastException $e) {
                return back()->with('error', 'Steadfast status check failed: '.$e->getMessage());
            }
        }

        return back()->with('success', 'Delivery status refreshed.');
    }

    public function directPrint(Request $request, Invoice $invoice, DirectPrintService $printer, InvoicePrintPdfService $pdfService)
    {
        $type = $request->query('type', 'packaging-slip'); // 'packaging-slip' | 'logo'

        try {
            $pdf = $pdfService->build($invoice, $type);

            $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'invoice_'.$invoice->id.'_'.time().'.pdf';
            file_put_contents($tmpPath, $pdf->output());

            $printer->printPdf($tmpPath);

            @unlink($tmpPath);

            return response()->json(['message' => 'Sent to printer: '.config('printing.printer_name')]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Print failed: '.$e->getMessage()], 500);
        }
    }

    public function queuePrint(Request $request, Invoice $invoice)
    {
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', InvoicePrintPdfService::TYPES)],
        ]);

        $printJob = $this->createPrintJob($invoice, $data['type']);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Print queued for '.$this->printTypeLabel($printJob->type).'.',
                'print_job' => $printJob,
            ], 202);
        }

        return back()->with('success', 'Print queued for '.$this->printTypeLabel($printJob->type).'.');
    }

    public function queuePrintBulk(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', InvoicePrintPdfService::TYPES)],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:invoices,id'],
        ]);

        $invoices = Invoice::whereIn('id', $data['ids'])->get();

        foreach ($invoices as $invoice) {
            $this->createPrintJob($invoice, $data['type']);
        }

        return back()->with('success', $invoices->count().' '.$this->printTypeLabel($data['type']).' print job(s) queued.');
    }

    public function receiptsBulk(Request $request, InvoicePrintPdfService $pdfService)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']]);

        return $pdfService->thermalBulk(Invoice::whereIn('id', $data['ids'])->orderBy('id')->get());
    }

    public function fulfillmentBulk(Request $request, InvoicePrintPdfService $pdfService)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']]);

        return $pdfService->fulfillmentBulk(Invoice::whereIn('id', $data['ids'])->orderBy('id')->get());
    }

    public function retryPrintJob(PrintJob $printJob)
    {
        $printJob->update([
            'status' => 'queued',
            'error' => null,
            'queued_at' => now(),
            'started_at' => null,
            'printed_at' => null,
        ]);

        ProcessPrintJob::dispatch($printJob->id)->onQueue('prints');

        return back()->with('success', 'Print job queued again.');
    }

    private function createPrintJob(Invoice $invoice, string $type): PrintJob
    {
        $printJob = PrintJob::create([
            'invoice_id' => $invoice->id,
            'type' => $type,
            'status' => 'queued',
            'printer_name' => config('printing.printer_name'),
            'queued_at' => now(),
        ]);

        ProcessPrintJob::dispatch($printJob->id)->onQueue('prints');

        return $printJob;
    }

    private function printTypeLabel(string $type): string
    {
        return match ($type) {
            'logo' => 'logo',
            'instruction' => 'receipt',
            'combined' => 'full receipt',
            'a4' => 'A4 invoice',
            'thermal' => 'thermal invoice',
            'fulfillment' => 'fulfillment slip',
            default => 'packaging slip',
        };
    }

    private function buildCombinedReceiptPdf(Invoice $invoice)
    {
        $logo = $this->imgToDataUri(public_path('logo/SVG/Asset 5.svg'));
        $items = app(InvoicePrintPdfService::class)->receiptItems($invoice);

        return Pdf::loadView('prints.pdf.combined-receipt', [
            'invoice' => $invoice,
            'logo' => $logo,
            'items' => $items,
        ])->setPaper(config('printing.paper.receipt'))->setOptions([
            'dpi' => 203,
            'defaultFont' => 'DejaVu Sans',
            'isHtml5ParserEnabled' => true,
        ]);
    }

    private function buildInstructionPdf(Invoice $invoice)
    {
        $logo = $this->imgToDataUri(public_path('logo/SVG/Asset 5.svg'));
        $items = app(InvoicePrintPdfService::class)->receiptItems($invoice);

        return Pdf::loadView('prints.pdf.instruction-receipt', [
            'invoice' => $invoice,
            'logo' => $logo,
            'items' => $items,
        ])->setPaper(config('printing.paper.receipt'))->setOptions([
            'dpi' => 203,
            'defaultFont' => 'DejaVu Sans',
            'isHtml5ParserEnabled' => true,
        ]);
    }

    private function buildLogoPdf(Invoice $invoice)
    {
        return Pdf::loadView('prints.pdf.logo-labels', [
            'invoice' => $invoice,
            'img1' => public_path('logo/kawaiicart-thanks.png'),
            'img2' => public_path('logo/kawaiicart.png'),
        ])->setPaper(config('printing.paper.logo'));
    }

    public function printInstruction(Invoice $invoice)
    {
        return view('prints.invoices.instruction', compact('invoice'));
    }

    public function combinedReceiptPdf(Invoice $invoice)
    {
        return $this->buildCombinedReceiptPdf($invoice)->stream("combined-{$invoice->id}.pdf");
    }

    public function instructionPdf(Invoice $invoice)
    {
        // Brand logo (Asset 5 = main brand mark)
        $logo = $this->imgToDataUri(public_path('logo/SVG/Asset 5.svg'));

        // Parse instruction text into structured item list via OpenAI
        $items = app(InvoicePrintPdfService::class)->receiptItems($invoice);

        // 80mm × 297mm in points (1pt = 1/72 in, 1in = 25.4mm)
        $pdf = Pdf::loadView('prints.pdf.instruction-receipt', [
            'invoice' => $invoice,
            'logo' => $logo,
            'items' => $items,
        ])->setPaper([0, 0, 226.77, 841.89])->setOptions([
            'dpi' => 203,
            'defaultFont' => 'DejaVu Sans',
            'isHtml5ParserEnabled' => true,
        ]);

        return $pdf->stream("instruction-{$invoice->id}.pdf");
    }

    public function printLogo(Invoice $invoice)
    {
        return view('prints.invoices.logo', compact('invoice'));
    }

    public function logoPdf(Invoice $invoice)
    {
        // IMPORTANT: DomPDF + SVG can be problematic on printing.
        // Best: use PNG/JPG.
        $pdf = Pdf::loadView('prints.pdf.logo-labels', [
            'invoice' => $invoice,
            'img1' => public_path('logo/kawaiicart-thanks.png'),
            'img2' => public_path('logo/kawaiicart.png'),
        ])
            ->setPaper([0, 0, 144, 215.28]); // 2.00in x 2.99in (1in=72pt) => 144 x 215.28

        // stream = open in browser (perfect for iframe)
        return $pdf->stream("logos-{$invoice->id}.pdf");
    }

    public function invoicePdf(Request $request, Invoice $invoice, string $type, InvoicePrintPdfService $pdfService)
    {
        abort_unless(in_array($type, ['a4', 'thermal', 'fulfillment'], true), 404);

        $pdf = $pdfService->build($invoice, $type);
        $name = ($type === 'fulfillment' ? 'fulfillment-slip' : 'invoice')."-{$invoice->invoice_id}.pdf";

        return $request->boolean('download') ? $pdf->download($name) : $pdf->stream($name);
    }

    public function share(Invoice $invoice, \App\Services\InvoiceShareService $share)
    {
        return response()->json($share->bundle($invoice));
    }

    /** Public, signed link customers open from WhatsApp / Messenger — no login. */
    public function publicPdf(Request $request, Invoice $invoice, InvoicePrintPdfService $pdfService)
    {
        $pdf = $pdfService->invoiceA4($invoice);
        $name = "invoice-{$invoice->invoice_id}.pdf";

        return $request->boolean('download') ? $pdf->download($name) : $pdf->stream($name);
    }

    public function packagingSlipPdf(Invoice $invoice, InvoicePrintPdfService $pdfService)
    {
        return $pdfService->packagingSlip($invoice)
            ->stream("packaging-slip-{$invoice->id}.pdf")
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function logoPdfBulkByInvoiceIds(array $invoiceIds)
    {
        $invoices = Invoice::whereIn('id', $invoiceIds)->get();

        $pdf = Pdf::loadView('prints.pdf.logo-labels-bulk', [
            'invoices' => $invoices,
            'img1' => $this->imgToDataUri(public_path('logo/kawaiicart-thanks.png')),
            'img2' => $this->imgToDataUri(public_path('logo/kawaiicart.png')),
        ])
            ->setPaper([0, 0, 144, 215.28])
            ->setOptions([
                'dpi' => 203,
                'defaultFont' => 'DejaVu Sans',
            ]);

        return $pdf->stream('logos-bulk.pdf');
    }

    public function packagingSlipPdfBulk(array $invoiceIds)
    {
        $invoices = Invoice::whereIn('id', $invoiceIds)->get();

        return app(InvoicePrintPdfService::class)
            ->packagingSlipBulk($invoices)
            ->stream('packaging-slips.pdf')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    private function imgToDataUri(string $path): string
    {
        if (! file_exists($path)) {
            // helpful debug in logs
            logger()->error('Image not found: '.$path);

            return '';
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        // SVG
        if ($ext === 'svg') {
            $svg = file_get_contents($path);

            return 'data:image/svg+xml;base64,'.base64_encode($svg);
        }

        // PNG/JPG
        $mime = match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };

        return "data:$mime;base64,".base64_encode(file_get_contents($path));
    }

    private function validated(Request $request, bool $lines = false): array
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'wgt' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'delivery_type' => ['required', 'in:1,2'],
            // required_if is used (rather than 'nullable' + a plain closure) because plain
            // closures aren't "implicit" rules in Laravel — they're silently skipped when
            // the field is missing/empty, which would skip a required-only-if-X check too.
            'cod' => [$lines ? 'nullable' : 'required_if:delivery_type,2', 'nullable', 'numeric', 'min:0'],
            'total' => [$lines ? 'nullable' : 'required', 'string', 'max:255'],
            'cash_account_id' => ['nullable', 'exists:cash_accounts,id'],
            // required only for Pickup/walk-in sales — courier deliveries settle via COD.
            'payment_method' => [$lines ? 'nullable' : 'required_if:delivery_type,1', 'nullable', 'in:cash,bkash,nagad,bank,cod'],
            'instruction' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['nullable', 'array'],
            'items.*.product_variant_id' => ['required_without:items.*.new_product', 'nullable', 'exists:product_variants,id'],
            'allow_disabled' => ['nullable', 'boolean'],
        ] + ($lines ? SaleCreator::rules() : []));
        ProductVariant::assertSellable($data);

        // legacy path: items are only a sale guard; line path: SaleCreator reads items/payments from the request
        return \Illuminate\Support\Arr::except($data, ['items', 'allow_disabled', 'payments', 'order_discount', 'order_discount_type', 'delivery_charge', 'sale_type', 'coupons', 'redeem_points']);

    }
}
