<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductMedia;
use App\Support\MobileData;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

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

    /** Everything the app's edit screen needs. */
    public function show(Request $request, Product $product)
    {
        return response()->json(['data' => $product->only(['id', 'name', 'description', 'category_id', 'status', 'arrival_note']) + [
            'show_online' => (bool) $product->show_online,
            'online_preorder' => (bool) $product->online_preorder,
            'variants' => $product->variants()->sellable()->get()->map(fn (ProductVariant $v) => ['id' => $v->id, 'label' => $v->variant_name ?: $product->name, 'sale_price' => (float) $v->sale_price, 'stock' => (int) $v->stock])->values(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'can_edit_prices' => $request->user()->can('prices.edit'),
        ] + ProductMedia::data($product)]);
    }

    public function update(Request $request, Product $product)
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'status' => ['sometimes', 'in:active,inactive'],
            'show_online' => ['sometimes', 'boolean'],
            'online_preorder' => ['sometimes', 'boolean'],
            'arrival_note' => ['nullable', 'string', 'max:120'],
            'variants' => ['sometimes', 'array'],
            'variants.*.id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('product_id', $product->id)],
            'variants.*.sale_price' => ['required', 'numeric', 'min:0'],
        ]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $product, $d) {
            foreach ($d['variants'] ?? [] as $row) {
                $variant = $product->variants()->findOrFail($row['id']);
                if (round((float) $row['sale_price'], 2) !== round((float) $variant->sale_price, 2)) {
                    abort_unless($request->user()->can('prices.edit'), 403, 'You may not change prices.');
                    $variant->update(['sale_price' => $row['sale_price']]);
                }
            }
            $product->update(Arr::except($d, 'variants'));
        });

        return $this->show($request, $product->refresh());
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
            ->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [$q])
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
