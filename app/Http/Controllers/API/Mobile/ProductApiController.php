<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\MobileData;
use Illuminate\Http\Request;

class ProductApiController extends Controller
{
    /** Archived (inactive) products are left out unless ?archived=1: the list is the current catalogue. */
    public function index(Request $request)
    {
        $products = Product::with(['variants' => fn ($q) => $q->sellable()])
            ->when(! $request->boolean('archived'), fn ($q) => $q->where('status', '!=', 'inactive'))
            ->latest()
            ->get();

        return response()->json([
            'data' => $products->map(fn (Product $product) => MobileData::product($product))->values(),
        ]);
    }

    /** Quick add of a simple product. No cost price here (entered later in purchases); opening stock is a manual adjustment. */
    public function store(Request $request)
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255', 'unique:products,sku'],
            'barcode' => ['nullable', 'string', 'max:255', 'unique:product_variants,barcode'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'opening_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'option_name' => ['nullable', 'string', 'max:50', 'required_with:variants'],
            'variants' => ['nullable', 'array', 'max:30'],
            'variants.*.value' => ['required', 'string', 'max:50', 'distinct'],
            'variants.*.opening_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);
        if (! empty($d['variants'])) {
            $product = \Illuminate\Support\Facades\DB::transaction(function () use ($d) {
                $product = Product::create(['name' => $d['name'], 'sku' => $d['sku'] ?? null, 'type' => 'variable', 'status' => 'active']);
                $name = $d['option_name'];
                app(\App\Services\ProductVariantSync::class)->sync(
                    $product,
                    [['name' => $name, 'values' => array_column($d['variants'], 'value')]],
                    array_map(fn ($v) => ['option_values' => [$name => $v['value']], 'opening_stock' => $v['opening_stock'] ?? 0], $d['variants']),
                    ['sale_price' => $d['sale_price'] ?? 0],
                );

                return $product;
            });

            return response()->json(['message' => 'Product created.', 'data' => MobileData::product($product->load('variants'))], 201);
        }
        $product = \Illuminate\Support\Facades\DB::transaction(function () use ($d) {
            $product = Product::create(['name' => $d['name'], 'sku' => $d['sku'] ?? null, 'type' => 'simple', 'status' => 'active']);
            $variant = $product->variants()->create([
                'variant_name' => null, 'sku' => $d['sku'] ?? null, 'barcode' => $d['barcode'] ?? null,
                'cost_price' => 0, 'sale_price' => $d['sale_price'] ?? 0, 'stock' => 0,
            ]);
            \App\Http\Controllers\ProductController::openingStock($variant, $d['opening_stock'] ?? 0);

            return $product;
        });

        return response()->json(['message' => 'Product created.', 'data' => MobileData::product($product->load('variants'))], 201);
    }

    public function search(Request $request)
    {
        $q = trim($request->string('q')->toString());

        if (strlen($q) < 1) {
            return response()->json(['data' => []]);
        }

        $variants = ProductVariant::with('product')->sellable()
            ->where(function ($query) use ($q) {
                $query->where('sku', $q)
                    ->orWhere('barcode', $q)
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$q}%"))
                    ->orWhere('variant_name', 'like', "%{$q}%");
            })
            ->orderByRaw("CASE WHEN sku = ? THEN 0 ELSE 1 END", [$q])
            ->limit(12)
            ->get()
            ->map(fn ($variant) => [
                ...MobileData::variant($variant),
                'product_name' => $variant->product->name,
                'label' => $variant->variant_name
                    ? "{$variant->product->name} - {$variant->variant_name}"
                    : $variant->product->name,
            ]);

        return response()->json(['data' => $variants->values()]);
    }
}
