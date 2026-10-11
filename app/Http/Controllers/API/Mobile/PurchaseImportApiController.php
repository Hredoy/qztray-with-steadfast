<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PurchaseController;
use App\Models\PurchaseReceiptItem;
use DomainException;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\PurchaseReceivingService;
use App\Models\PurchaseImport;
use App\Models\PurchaseImportItem;
use App\Services\GeminiService;
use App\Support\MobileData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseImportApiController extends Controller
{
    public function index()
    {
        $imports = PurchaseImport::latest()->latest('id')->withCount('items')->get();

        return response()->json([
            'data' => $imports->map(fn (PurchaseImport $purchaseImport) => [
                ...MobileData::purchaseImport($purchaseImport),
                'items_count' => $purchaseImport->items_count,
            ])->values(),
        ]);
    }

    public function extract(Request $request, GeminiService $gemini)
    {
        $request->validate([
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $file = $request->file('pdf');
        $pdfBase64 = base64_encode(file_get_contents($file->getRealPath()));
        $extracted = $gemini->extractInvoice($pdfBase64);

        $import = PurchaseImport::create([
            'original_filename' => $file->getClientOriginalName(),
            'supplier' => $extracted['supplier'] ?? null,
            'invoice_date' => $extracted['invoice_date'] ?? null,
            'invoice_number' => $extracted['invoice_number'] ?? null,
            'total_amount' => $extracted['total_amount'] ?? 0,
            'raw_extracted' => $extracted,
            'status' => 'draft',
        ]);

        foreach ($extracted['items'] ?? [] as $item) {
            $import->items()->create([
                'product_name' => $item['product_name'] ?? 'Unknown',
                'variant_name' => $item['variant_name'] ?? null,
                'sku' => $item['sku'] ?? null,
                'quantity' => (int) ($item['quantity'] ?? 0),
                'unit_cost' => (float) ($item['unit_cost'] ?? 0),
                'total_cost' => (float) ($item['total_cost'] ?? 0),
            ]);
        }

        return response()->json([
            'message' => 'Purchase import extracted successfully.',
            'data' => MobileData::purchaseImport($import->load('items'), true),
        ], 201);
    }

    public function show(PurchaseImport $purchaseImport)
    {
        return response()->json(['data' => $this->detail($purchaseImport)]);
    }

    /** Manual purchase (same validation and save path as the web form). */
    public function store(Request $request, PurchaseController $web)
    {
        $data = $web->validated($request);
        $po = DB::transaction(fn () => $web->save(new PurchaseImport(['source' => 'manual', 'original_filename' => 'manual']), $data));

        return response()->json(['data' => $this->detail($po)], 201);
    }

    /** Full or partial receive; scan codes resolve through GET /products/lookup, then the line's item id is sent here. */
    public function receive(Request $request, PurchaseImport $purchaseImport, PurchaseReceivingService $svc)
    {
        $data = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'allow_over' => ['nullable', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $svc->receiveLines($purchaseImport, $data['lines'], $data['idempotency_key'] ?? null, $request->user(), (bool) ($data['allow_over'] ?? false));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Stock received.', 'data' => $this->detail($purchaseImport->fresh())]);
    }

    private function detail(PurchaseImport $po): array
    {
        $po->load('items');
        $received = PurchaseReceiptItem::whereIn('purchase_import_item_id', $po->items->pluck('id'))
            ->selectRaw('purchase_import_item_id as id, SUM(quantity) as qty')->groupBy('purchase_import_item_id')->pluck('qty', 'id');
        $data = MobileData::purchaseImport($po, true);
        $data['source'] = $po->source;
        $data['items'] = array_map(fn ($i) => $i + ['received' => (int) ($received[$i['id']] ?? 0)], $data['items']);

        return $data;
    }

    public function confirm(Request $request, PurchaseImport $purchaseImport)
    {
        if (app(PurchaseReceivingService::class)->isReceived($purchaseImport)) {
            return response()->json(['message' => 'This import has already been confirmed.'], 422);
        }

        $request->validate([
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'integer'],
            'items.*.product_name' => ['required', 'string'],
            'items.*.variant_name' => ['nullable', 'string'],
            'items.*.sku' => ['nullable', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.total_cost' => ['required', 'numeric', 'min:0'],
        ]);

        app(PurchaseReceivingService::class)->receive($purchaseImport, $request->items, $request->user(), landed: false);

        return response()->json([
            'message' => 'Purchase import confirmed. Stock updated.',
            'data' => MobileData::purchaseImport($purchaseImport->fresh()->load('items'), true),
        ]);
    }
}
