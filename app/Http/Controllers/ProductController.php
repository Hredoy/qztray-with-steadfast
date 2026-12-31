<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\Tax;
use App\Models\Unit;
use App\Services\Catalog\ProductMedia;
use App\Services\ProductVariantSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        $variants = ProductVariant::with('product')->sellable()
            ->where(function ($query) use ($q) {
                $query->where('sku', $q)                          // exact SKU / barcode match
                    ->orWhere('sku', 'like', "%{$q}%")         // partial SKU
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$q}%")  // product name
                    )
                    ->orWhere('variant_name', 'like', "%{$q}%"); // variant name
            })
            ->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [$q]) // exact SKU first
            ->limit(12)
            ->get()
            ->map(fn ($v) => [
                'variant_id' => $v->id,
                'product_id' => $v->product_id,
                'product_name' => $v->product->name,
                'variant_name' => $v->variant_name,
                'sku' => $v->sku,
                'sale_price' => $v->sale_price,
                'cost_price' => $v->cost_price,
                'stock' => $v->stock,
                'is_active' => (bool) $v->is_active,
                'label' => $v->variant_name
                    ? "{$v->product->name} â€” {$v->variant_name}"
                    : $v->product->name,
            ]);

        return response()->json($variants);
    }

    public function index(Request $request): Response
    {
        $total = '(select coalesce(sum(stock),0) from product_variants where product_variants.product_id = products.id)';
        $request->validate(['sort' => ['nullable', 'in:name,stock,price,newest']]); // whitelist
        $stock = $request->string('stock')->toString();
        $search = $request->string('search')->toString();

        $products = Product::with(['category', 'variants'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$search}%")->orWhere('barcode', $search))))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('brand_id', $request->integer('brand_id')))
            // Default view = the live catalogue (everything not archived). status=inactive shows the archive, status=all shows both.
            ->when(! $request->filled('status'), fn ($q) => $q->where('status', '!=', 'inactive'))
            ->when($request->filled('status') && $request->string('status')->toString() !== 'all', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($stock === 'out', fn ($q) => $q->whereRaw("$total <= 0"))
            ->when($stock === 'in', fn ($q) => $q->whereRaw("$total > 0"))
            ->when($stock === 'low', fn ($q) => $q->whereHas('variants', fn ($v) => $v->where('stock', '>', 0)->whereColumn('stock', '<=', 'reorder_level')))
            ->when($request->input('sort') === 'name', fn ($q) => $q->orderBy('name')->orderBy('id'))
            ->when($request->input('sort') === 'stock', fn ($q) => $q->orderByRaw("$total desc")->orderBy('id'))
            ->when($request->input('sort') === 'price', fn ($q) => $q->orderByRaw('(select min(sale_price) from product_variants where product_variants.product_id = products.id) asc')->orderBy('id'))
            ->when(! in_array($request->input('sort'), ['name', 'stock', 'price'], true), fn ($q) => $q->latest('id'))
            ->paginate(20)
            ->withQueryString()
            ->through(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'status' => $p->status,
                'category' => $p->category?->name,
                'image_path' => ($path = $p->image_path ?? \App\Models\ProductImage::where('product_id', $p->id)->orderBy('position')->value('path')) ? Storage::url($path) : null,
                'total_stock' => $p->variants->sum('stock'),
                'variants' => $p->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'variant_name' => $v->variant_name,
                    'sku' => $v->sku,
                    'cost_price' => $v->cost_price,
                    'sale_price' => $v->sale_price,
                    'stock' => $v->stock,
                ])->values(),
            ]);

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => $request->only(['search', 'category_id', 'brand_id', 'status', 'stock', 'sort']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'canDelete' => Gate::allows('catalog.manage'),
        ]);
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:products,id'],
            'action' => ['required', 'in:status,category,delete'],
            'status' => ['required_if:action,status', 'in:active,inactive'],
            'category_id' => ['required_if:action,category', 'exists:categories,id'],
        ]);

        if ($data['action'] === 'delete') {
            Gate::authorize('catalog.manage');

            return $this->delete($data['ids']);
        }

        Product::whereIn('id', $data['ids'])->update(
            $data['action'] === 'status' ? ['status' => $data['status']] : ['category_id' => $data['category_id']]
        );

        return back();
    }

    public function create(): Response
    {
        return Inertia::render('Products/Create', ['categories' => Category::orderBy('name')->get(['id', 'name'])] + $this->lookups());
    }

    private function lookups(?int $funderId = null): array
    {
        return [
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'units' => Unit::orderBy('name')->get(['id', 'name']),
            'taxes' => Tax::orderBy('name')->get(['id', 'name', 'rate']),
            'funders' => \App\Models\Funder::options($funderId),
        ];
    }

    public function store(Request $request, ProductVariantSync $sync)
    {
        // Creating a product stays open to staff; attaching its photos or video is a catalogue change.
        if ($request->hasFile('images') || $request->hasFile('video')) {
            Gate::authorize('catalog.manage');
        }

        $data = $this->validateProduct($request);

        if (! $request->boolean('force_create')) {
            $duplicates = Product::findLikelyDuplicates($data['name'], $data['sku'] ?? null);

            if ($duplicates->isNotEmpty()) {
                return back()->withErrors([
                    'duplicate' => 'A similar product already exists: '.$duplicates->pluck('name')->implode(', '),
                ])->withInput();
            }
        }

        $product = DB::transaction(function () use ($data, $sync) {
            $product = Product::create([
                'name' => $data['name'],
                'sku' => $data['sku'] ?? null,
                'description' => $data['description'] ?? null,
                'category_id' => $data['category_id'] ?? null,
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
            $this->openingStock($product->variants()->first(), $data['opening_stock'] ?? 0);

            return $product;
        });

        $media = app(ProductMedia::class);
        $media->addPhotos($product, $request->file('images', []));
        if ($request->hasFile('video')) {
            $media->setVideo($product, $request->file('video'));
        }

        return redirect()->route('products.index')->with('success', "Product \"{$product->name}\" created.");
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('Products/Edit', [
            'product' => $product->load(['variants', 'options.values']),
            'media' => ProductMedia::data($product),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'levels' => DB::table('stock_levels')->join('warehouses', 'warehouses.id', '=', 'stock_levels.warehouse_id')
                ->whereIn('product_variant_id', $product->variants->pluck('id'))
                ->get(['product_variant_id', 'warehouses.name as warehouse', 'on_hand', 'reserved', 'damaged']),
            'movements' => DB::table('stock_movements')->whereIn('product_variant_id', $product->variants->pluck('id'))
                ->latest('id')->limit(20)->get(['id', 'product_variant_id', 'type', 'qty', 'on_hand_after', 'reason', 'created_at']),
            'priceMatrix' => Gate::allows('prices.view') ? [
                'lists' => \App\Models\PriceList::orderBy('id')->get(['id', 'name']),
                'prices' => \App\Models\VariantPrice::whereIn('product_variant_id', $product->variants->pluck('id'))->where('min_qty', 1)
                    ->get(['product_variant_id', 'price_list_id', 'price']),
            ] : null,
            'costHistory' => DB::table('variant_cost_history as h')
                ->join('product_variants as v', 'v.id', '=', 'h.product_variant_id')
                ->leftJoin('users as u', 'u.id', '=', 'h.user_id')
                ->whereIn('h.product_variant_id', $product->variants->pluck('id'))
                ->latest('h.id')->limit(50)
                ->get(['h.id', 'v.variant_name', 'h.old_cost', 'h.new_cost', 'h.source', 'u.name as user', 'h.created_at']),
        ] + $this->lookups($product->funder_id));
    }

    public function update(Request $request, Product $product, ProductVariantSync $sync)
    {
        $data = $this->validateProduct($request, $product->id, $product->funder_id);

        $product->update([
            'name' => $data['name'],
            'sku' => $data['sku'] ?? null,
            'description' => $data['description'] ?? null,
            'category_id' => $data['category_id'] ?? null,
        ] + $this->productFields($data));

        if (($data['type'] ?? $product->type) === 'variable') {
            $sync->sync($product, $data['options'], $data['variants'] ?? [], $data['defaults'] ?? []);
        }

        return redirect()->route('products.index')->with('success', 'Product updated.');
    }

    /** Products with no history are removed; the rest are archived so sales and stock records keep their product. */
    private function delete(array $ids)
    {
        $sync = app(ProductVariantSync::class);
        $deleted = $archived = 0;

        foreach ($ids as $id) {
            // Check and delete under row locks, so a sale landing in between cannot be orphaned.
            $files = DB::transaction(function () use ($id, $sync) {
                $product = Product::lockForUpdate()->find($id);
                if (! $product) {
                    return null;
                }
                $variants = $product->variants()->lockForUpdate()->get();

                if (DB::table('purchase_import_items')->where('product_id', $id)->exists()
                    || $variants->contains(fn ($v) => $sync->isReferenced($v))) {
                    $product->update(['status' => 'inactive']);

                    return false;
                }

                $files = \App\Models\ProductImage::where('product_id', $id)->get()
                    ->flatMap(fn ($i) => [$i->path, $i->original_path])->push($product->video_path)->filter()->values()->all();
                DB::table('promotion_targets')->where('target_type', 'product')->where('target_id', $id)->delete();
                DB::table('stock_levels')->whereIn('product_variant_id', $variants->pluck('id'))->delete();
                $product->delete();

                return $files;
            });

            if ($files === false) {
                $archived++;
            } elseif ($files !== null) {
                // Files go only after the rows are gone for good.
                Storage::disk('public')->delete($files);
                $deleted++;
            }
        }

        $message = array_filter([
            $deleted ? "{$deleted} product(s) deleted." : null,
            $archived ? "{$archived} product(s) have sales or stock history, so they were archived (set inactive) instead." : null,
        ]);

        return back()->with('success', implode(' ', $message));
    }

    /** Optional opening stock on product add: recorded as a manual inventory adjustment, never as a purchase. */
    public static function openingStock(?ProductVariant $variant, mixed $qty): void
    {
        $qty = (int) $qty;
        if ($variant && $qty > 0) {
            app(\App\Services\InventoryService::class)->move($variant, 'adjust', $qty, [], null, 'Opening stock on product add');
        }
    }

    private function productFields(array $data): array
    {
        return array_intersect_key($data, array_flip(['brand_id', 'unit_id', 'tax_id', 'funder_id', 'type', 'status', 'show_online', 'online_preorder', 'arrival_note']));
    }

    private function validateProduct(Request $request, ?int $excludeId = null, ?int $currentFunderId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255', 'unique:products,sku,'.($excludeId ?? 'NULL').',id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'opening_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.opening_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'images' => ['nullable', 'array', 'max:'.ProductMedia::MAX_PHOTOS],
            'images.*' => ProductMedia::PHOTO_RULES,
            'video' => ['nullable', ...ProductMedia::VIDEO_RULES],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'tax_id' => ['nullable', 'exists:taxes,id'],
            'funder_id' => ['nullable', \App\Models\Funder::rule($currentFunderId)],
            'status' => ['sometimes', 'in:active,inactive'],
            'show_online' => ['sometimes', 'boolean'],
            'online_preorder' => ['sometimes', 'boolean'],
            'arrival_note' => ['sometimes', 'nullable', 'string', 'max:120'],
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
            'variants.*.barcode' => ['nullable', 'string', 'max:255', 'distinct', function ($attr, $value, $fail) use ($request) {
                $id = $request->input(preg_replace('/barcode$/', 'id', $attr));
                if ($value !== null && $value !== '' && ProductVariant::where('barcode', $value)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                    $fail(__('The barcode :value is already used by another variant.', ['value' => $value]));
                }
            }],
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
