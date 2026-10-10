<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
            'category',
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
                'category' => $p->category?->name,
                'image_path' => $p->image_path ? Storage::url($p->image_path) : null,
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

    public function create(): Response
    {
        return Inertia::render('Products/Create', [
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateProduct($request);

        if (! $request->boolean('force_create')) {
            $duplicates = Product::findLikelyDuplicates($data['name'], $data['sku'] ?? null);

            if ($duplicates->isNotEmpty()) {
                return back()->withErrors([
                    'duplicate' => 'A similar product already exists: '.$duplicates->pluck('name')->implode(', '),
                ])->withInput();
            }
        }

        $product = DB::transaction(function () use ($request, $data) {
            if ($request->hasFile('image')) {
                $data['image_path'] = $request->file('image')->store('products', 'public');
            }

            $product = Product::create([
                'name' => $data['name'],
                'sku' => $data['sku'] ?? null,
                'description' => $data['description'] ?? null,
                'category_id' => $data['category_id'] ?? null,
                'image_path' => $data['image_path'] ?? null,
            ]);

            $product->variants()->create([
                'variant_name' => null,
                'sku' => $data['sku'] ?? null,
                'cost_price' => $data['cost_price'] ?? 0,
                'sale_price' => $data['sale_price'] ?? 0,
                'stock' => 0,
            ]);

            return $product;
        });

        return redirect()->route('products.index')->with('success', "Product \"{$product->name}\" created.");
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('Products/Edit', [
            'product' => $product->load('variants'),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validateProduct($request, $product->id);

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('products', 'public');
        }

        $product->update([
            'name' => $data['name'],
            'sku' => $data['sku'] ?? null,
            'description' => $data['description'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'image_path' => $data['image_path'] ?? $product->image_path,
        ]);

        return redirect()->route('products.index')->with('success', 'Product updated.');
    }

    private function validateProduct(Request $request, ?int $excludeId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255', 'unique:products,sku,'.($excludeId ?? 'NULL').',id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);
    }

    /**
     * Stock reconciliation: correct a variant's stock to match a physical count,
     * logging the before/after/reason as an audit trail.
     */
    public function adjustStock(Request $request, ProductVariant $variant)
    {
        $data = $request->validate([
            'new_stock' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($variant, $data, $request) {
            $previousStock = $variant->stock;

            StockAdjustment::create([
                'product_variant_id' => $variant->id,
                'previous_stock' => $previousStock,
                'new_stock' => $data['new_stock'],
                'difference' => $data['new_stock'] - $previousStock,
                'reason' => $data['reason'],
                'user_id' => $request->user()->id,
            ]);

            $variant->update(['stock' => $data['new_stock']]);
        });

        return back()->with('success', 'Stock count updated.');
    }
}
