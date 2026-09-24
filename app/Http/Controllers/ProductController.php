<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function search(Request $request)
    {
        $q = trim($request->string('q'));

        if (strlen($q) < 1) {
            return response()->json([]);
        }

        // Search variants by SKU (exact first), then product name or variant name
        $variants = ProductVariant::with('product')
            ->where(function ($query) use ($q) {
                $query->where('sku', $q)                          // exact SKU / barcode match
                      ->orWhere('sku', 'like', "%{$q}%")         // partial SKU
                      ->orWhereHas('product', fn ($p) =>
                            $p->where('name', 'like', "%{$q}%")  // product name
                      )
                      ->orWhere('variant_name', 'like', "%{$q}%"); // variant name
            })
            ->orderByRaw("CASE WHEN sku = ? THEN 0 ELSE 1 END", [$q]) // exact SKU first
            ->limit(12)
            ->get()
            ->map(fn ($v) => [
                'variant_id'   => $v->id,
                'product_id'   => $v->product_id,
                'product_name' => $v->product->name,
                'variant_name' => $v->variant_name,
                'sku'          => $v->sku,
                'sale_price'   => $v->sale_price,
                'cost_price'   => $v->cost_price,
                'stock'        => $v->stock,
                'label'        => $v->variant_name
                    ? "{$v->product->name} — {$v->variant_name}"
                    : $v->product->name,
            ]);

        return response()->json($variants);
    }

    public function index(): Response
    {
        $products = Product::with([
            'variants.purchaseImportItems' => fn ($query) => $query
                ->whereHas('purchaseImport', fn ($importQuery) => $importQuery->where('status', 'confirmed'))
                ->with('purchaseImport')
                ->latest('id'),
        ])
            ->latest()
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'total_stock' => $p->variants->sum('stock'),
                'total_purchased' => $p->variants->sum(fn ($v) => $v->purchaseImportItems->sum('quantity')),
                'variants' => $p->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'variant_name' => $v->variant_name,
                    'sku' => $v->sku,
                    'cost_price' => $v->cost_price,
                    'sale_price' => $v->sale_price,
                    'stock' => $v->stock,
                    'total_purchased' => $v->purchaseImportItems->sum('quantity'),
                    'price_details' => $v->purchaseImportItems
                        ->groupBy(fn ($item) => number_format((float) $item->unit_cost, 2, '.', ''))
                        ->map(fn ($items, $unitCost) => [
                            'unit_cost' => (float) $unitCost,
                            'sale_price' => (float) $v->sale_price,
                            'quantity' => $items->sum('quantity'),
                            'total_cost' => $items->sum('total_cost'),
                            'records' => $items->take(5)->map(fn ($item) => [
                                'id' => $item->id,
                                'purchase_import_id' => $item->purchase_import_id,
                                'invoice_number' => $item->purchaseImport?->invoice_number,
                                'supplier' => $item->purchaseImport?->supplier,
                                'quantity' => $item->quantity,
                                'unit_cost' => $item->unit_cost,
                                'total_cost' => $item->total_cost,
                                'created_at' => $item->created_at?->format('Y-m-d'),
                            ])->values(),
                        ])
                        ->sortByDesc('unit_cost')
                        ->values(),
                ]),
            ]);

        return Inertia::render('Products/Index', compact('products'));
    }
}
