<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\Tax;
use App\Models\Unit;
use App\Services\ProductVariantSync;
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
        return Inertia::render('Products/Create', ['categories' => Category::orderBy('name')->get(['id', 'name'])] + $this->lookups());
    }

    private function lookups(): array
    {
        return [
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'units' => Unit::orderBy('name')->get(['id', 'name']),
            'taxes' => Tax::orderBy('name')->get(['id', 'name', 'rate']),
        ];
    }

    public function store(Request $request, ProductVariantSync $sync)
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

        $product = DB::transaction(function () use ($request, $data, $sync) {
            if ($request->hasFile('image')) {
                $data['image_path'] = $request->file('image')->store('products', 'public');
            }

            $product = Product::create([
                'name' => $data['name'],
                'sku' => $data['sku'] ?? null,
                'description' => $data['description'] ?? null,
                'category_id' => $data['category_id'] ?? null,
                'image_path' => $data['image_path'] ?? null,
            ] + $this->productFields($data));

            if (($data['type'] ?? $product->type) === 'variable') {
                $sync->sync($product, $data['options'], $data['variants'] ?? [], $data['defaults'] ?? []);

                return $product;
            }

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
            'product' => $product->load(['variants', 'options.values']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'levels' => DB::table('stock_levels')->join('warehouses', 'warehouses.id', '=', 'stock_levels.warehouse_id')
                ->whereIn('product_variant_id', $product->variants->pluck('id'))
                ->get(['product_variant_id', 'warehouses.name as warehouse', 'on_hand', 'reserved', 'damaged']),
            'movements' => DB::table('stock_movements')->whereIn('product_variant_id', $product->variants->pluck('id'))
                ->latest('id')->limit(20)->get(['id', 'product_variant_id', 'type', 'qty', 'on_hand_after', 'reason', 'created_at']),
            'costHistory' => DB::table('variant_cost_history as h')
                ->join('product_variants as v', 'v.id', '=', 'h.product_variant_id')
                ->leftJoin('users as u', 'u.id', '=', 'h.user_id')
                ->whereIn('h.product_variant_id', $product->variants->pluck('id'))
                ->latest('h.id')->limit(50)
                ->get(['h.id', 'v.variant_name', 'h.old_cost', 'h.new_cost', 'h.source', 'u.name as user', 'h.created_at']),
        ] + $this->lookups());
    }

    public function update(Request $request, Product $product, ProductVariantSync $sync)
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
        ] + $this->productFields($data));

        if (($data['type'] ?? $product->type) === 'variable') {
            $sync->sync($product, $data['options'], $data['variants'] ?? [], $data['defaults'] ?? []);
        }

        return redirect()->route('products.index')->with('success', 'Product updated.');
    }

    private function productFields(array $data): array
    {
        return array_intersect_key($data, array_flip(['brand_id', 'unit_id', 'tax_id', 'type', 'status']));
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
            'brand_id' => ['nullable', 'exists:brands,id'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'tax_id' => ['nullable', 'exists:taxes,id'],
            'status' => ['sometimes', 'in:active,inactive'],
            'type' => ['sometimes', 'in:simple,variable'],
            'options' => ['required_if:type,variable', 'array', 'max:3'],
            'options.*.name' => ['required', 'string', 'max:50', 'distinct'],
            'options.*.values' => ['required', 'array', 'min:1', 'max:30'],
            'options.*.values.*' => ['required', 'string', 'max:50', 'distinct'],
            'variants' => ['nullable', 'array'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.option_values' => ['nullable', 'array'],
            'variants.*.is_active' => ['nullable', 'boolean'],
            'variants.*.sale_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.reorder_level' => ['nullable', 'integer', 'min:0'],
            'variants.*.sku' => ['nullable', 'string', 'max:255'],
            'variants.*.barcode' => ['nullable', 'string', 'max:255'],
            'defaults' => ['nullable', 'array'],
            'defaults.sale_price' => ['nullable', 'numeric', 'min:0'],
            'defaults.cost_price' => ['nullable', 'numeric', 'min:0'],
            'defaults.reorder_level' => ['nullable', 'integer', 'min:0'],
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
