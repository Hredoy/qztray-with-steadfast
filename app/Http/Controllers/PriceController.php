<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceList;
use App\Models\ProductVariant;
use App\Models\VariantPrice;
use App\Services\Pricing\BulkPriceService;
use App\Services\Pricing\VariantPriceService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class PriceController extends Controller
{
    /** Variants that lack a positive tier-1 price in at least one list. */
    private function zeroScope($q, $listIds)
    {
        $q->where(function ($w) use ($listIds) {
            foreach ($listIds as $id) {
                $w->orWhereNotExists(fn ($s) => $s->from('variant_prices as vp')->whereColumn('vp.product_variant_id', 'product_variants.id')
                    ->where('vp.price_list_id', $id)->where('vp.min_qty', 1)->where('vp.price', '>', 0));
            }
        });
    }

    public function index(Request $request)
    {
        Gate::authorize('prices.view');
        $lists = PriceList::orderBy('id')->get(['id', 'code', 'name']);
        $q = ProductVariant::query()->with('product:id,name')->join('products', 'products.id', '=', 'product_variants.product_id')
            ->select('product_variants.*')->orderBy('products.name')->orderBy('product_variants.id');
        if ($s = trim((string) $request->query('search'))) {
            $q->where(fn ($w) => $w->where('product_variants.sku', 'like', "%$s%")->orWhere('product_variants.variant_name', 'like', "%$s%")
                ->orWhere('products.name', 'like', "%$s%"));
        }
        $request->filled('category') && $q->where('products.category_id', $request->query('category'));
        $request->filled('brand') && $q->where('products.brand_id', $request->query('brand'));
        $request->query('zero') === '1' && $this->zeroScope($q, $lists->pluck('id'));

        $page = $q->paginate(25)->withQueryString();
        $prices = VariantPrice::whereIn('product_variant_id', $page->pluck('id'))->where('min_qty', 1)->get()->groupBy('product_variant_id');
        $rows = $page->getCollection()->map(fn ($v) => [
            'id' => $v->id, 'sku' => $v->sku, 'name' => trim($v->product?->name.' '.$v->variant_name),
            'prices' => $lists->mapWithKeys(fn ($l) => [$l->id => ($p = ($prices[$v->id] ?? collect())->firstWhere('price_list_id', $l->id)) ? (float) $p->price : null]),
        ]);

        $zeroQ = ProductVariant::query();
        $this->zeroScope($zeroQ, $lists->pluck('id'));

        return Inertia::render('prices/Index', [
            'lists' => $lists, 'rows' => $rows,
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'filters' => $request->only('search', 'category', 'brand', 'zero'),
            'zeroCount' => $zeroQ->count(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'preview' => session('preview'),
            'roundings' => BulkPriceService::ROUNDINGS,
        ]);
    }

    public function update(Request $request, VariantPriceService $prices)
    {
        Gate::authorize('prices.edit');
        $d = $request->validate([
            'variant_id' => ['required', 'exists:product_variants,id'], 'list_id' => ['required', 'exists:price_lists,id'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);
        $prices->setPrice(ProductVariant::findOrFail($d['variant_id']), round((float) $d['price'], 2), PriceList::findOrFail($d['list_id']), 1, null, 'manual');

        return back();
    }

    public function copy(Request $request, BulkPriceService $bulk)
    {
        Gate::authorize('prices.edit');
        $d = $request->validate([
            'from' => ['required', 'exists:price_lists,id', 'different:to'], 'to' => ['required', 'exists:price_lists,id'],
            'percent' => ['required', 'numeric', 'between:-100,1000'], 'rounding' => ['required', 'in:'.implode(',', BulkPriceService::ROUNDINGS)],
        ]);
        $n = $bulk->copy(PriceList::findOrFail($d['from']), PriceList::findOrFail($d['to']), (float) $d['percent'], $d['rounding']);

        return back()->with('success', __(':n prices copied.', ['n' => $n]));
    }

    public function export(BulkPriceService $bulk)
    {
        Gate::authorize('prices.view');
        $path = tempnam(sys_get_temp_dir(), 'pr').'.xlsx';
        $bulk->export($path);

        return response()->download($path, 'prices.xlsx')->deleteFileAfterSend();
    }

    /** Never writes. */
    public function importPreview(Request $request, BulkPriceService $bulk)
    {
        Gate::authorize('prices.edit');
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx', 'max:5120']]);
        try {
            $r = $bulk->parse($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            $r = ['changes' => [], 'errors' => ['Could not read the file as .xlsx']];
        }

        return back()->with('preview', ['batch_id' => (string) Str::uuid(), ...$r, 'count' => count($r['changes'])]);
    }

    public function importApply(Request $request, BulkPriceService $bulk)
    {
        Gate::authorize('prices.edit');
        $d = $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:20000'],
            'changes.*.variant_id' => ['required', 'exists:product_variants,id'], 'changes.*.list_id' => ['required', 'exists:price_lists,id'],
            'changes.*.price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);
        $n = $bulk->applyChanges($d['changes']);

        return redirect()->route('prices.index')->with('success', __(':n prices imported.', ['n' => $n]));
    }

    public function history(Request $request)
    {
        Gate::authorize('prices.view');
        $q = DB::table('price_changes as c')
            ->join('product_variants as v', 'v.id', '=', 'c.product_variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('price_lists as l', 'l.id', '=', 'c.price_list_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->when($request->filled('variant'), fn ($w) => $w->where('c.product_variant_id', $request->integer('variant')))
            ->when($request->filled('list'), fn ($w) => $w->where('c.price_list_id', $request->integer('list')))
            ->when($request->filled('source'), fn ($w) => $w->where('c.source', $request->query('source')))
            ->when($request->filled('from'), fn ($w) => $w->where('c.created_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($w) => $w->where('c.created_at', '<=', $request->date('to')->endOfDay()))
            ->orderByDesc('c.id')
            ->select('c.id', 'c.old_price', 'c.new_price', 'c.source', 'c.created_at', 'l.name as list', 'u.name as user', 'v.id as variant_id', 'v.sku', 'v.variant_name', 'p.name as product');

        return Inertia::render('prices/History', [
            'changes' => $q->paginate(25)->withQueryString(),
            'filters' => $request->only('variant', 'list', 'source', 'from', 'to'),
            'lists' => PriceList::orderBy('id')->get(['id', 'name']),
            'variants' => ProductVariant::join('products', 'products.id', '=', 'product_variants.product_id')
                ->orderBy('products.name')->limit(500)->get(['product_variants.id', 'product_variants.sku', 'product_variants.variant_name', 'products.name as product']),
        ]);
    }
}
