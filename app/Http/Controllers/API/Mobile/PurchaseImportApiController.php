<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CostService;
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
        $imports = PurchaseImport::latest()->withCount('items')->get();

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
            'status' => 'pending',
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
        $purchaseImport->load('items');

        return response()->json([
            'data' => MobileData::purchaseImport($purchaseImport, true),
        ]);
    }

    public function confirm(Request $request, PurchaseImport $purchaseImport)
    {
        if ($purchaseImport->status === 'confirmed') {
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

        DB::transaction(function () use ($request, $purchaseImport) {
            foreach ($request->items as $itemData) {
                if ($itemData['id'] < 0) {
                    $importItem = $purchaseImport->items()->create([
                        'product_name' => $itemData['product_name'],
                        'variant_name' => $itemData['variant_name'] ?? null,
                        'sku' => $itemData['sku'] ?? null,
                        'quantity' => $itemData['quantity'],
                        'unit_cost' => $itemData['unit_cost'],
                        'total_cost' => $itemData['total_cost'],
                    ]);
                } else {
                    $importItem = PurchaseImportItem::findOrFail($itemData['id']);
                }

                $importItem->update([
                    'product_name' => $itemData['product_name'],
                    'variant_name' => $itemData['variant_name'] ?? null,
                    'sku' => $itemData['sku'] ?? null,
                    'quantity' => $itemData['quantity'],
                    'unit_cost' => $itemData['unit_cost'],
                    'total_cost' => $itemData['total_cost'],
                ]);

                $product = $this->findOrCreateProduct(
                    $itemData['product_name'],
                    $itemData['sku'] ?? null,
                    $itemData['variant_name'] ?? null
                );

                $variant = $this->findOrCreateVariant(
                    $product,
                    $itemData['variant_name'] ?? null,
                    $itemData['sku'] ?? null,
                    (float) $itemData['unit_cost']
                );

                // Behaviour kept: mobile confirm records the plain unit cost (no landed-cost share; extra costs
                // are only added/applied from the web UI via applyLandedCosts after confirm). One history row.
                app(CostService::class)->setLastCost($variant, (float) $itemData['unit_cost'], 'purchase', $purchaseImport, $request->user(), (int) $itemData['quantity']);
                $variant->increment('stock', (int) $itemData['quantity']);

                $importItem->update([
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                ]);
            }

            $purchaseImport->update(['status' => 'confirmed']);
        });

        return response()->json([
            'message' => 'Purchase import confirmed. Stock updated.',
            'data' => MobileData::purchaseImport($purchaseImport->fresh()->load('items'), true),
        ]);
    }

    private function findOrCreateProduct(string $name, ?string $sku, ?string $variantName): Product
    {
        if ($sku && ! $variantName) {
            $product = Product::where('sku', $sku)->first();
            if ($product) {
                return $product;
            }
        }

        $product = Product::whereRaw('LOWER(name) = ?', [strtolower($name)])->first();

        if (! $product) {
            $product = Product::create([
                'name' => $name,
                'sku' => (! $variantName && $sku) ? $sku : null,
            ]);
        }

        return $product;
    }

    private function findOrCreateVariant(Product $product, ?string $variantName, ?string $sku, float $costPrice): ProductVariant
    {
        $query = $product->variants();

        if ($sku) {
            $existingSku = ProductVariant::where('sku', $sku)->first();
            if ($existingSku) {
                return $existingSku;
            }
        }

        $variant = $variantName
            ? $query->whereRaw('LOWER(variant_name) = ?', [strtolower($variantName)])->first()
            : $query->whereNull('variant_name')->first();

        if (! $variant) {
            $variant = $product->variants()->create([
                'variant_name' => $variantName,
                'sku' => $sku,
                'cost_price' => $costPrice,
                'sale_price' => 0,
                'stock' => 0,
            ]);
        } else {
            $variant->update(['cost_price' => $costPrice]);
        }

        return $variant;
    }
}
