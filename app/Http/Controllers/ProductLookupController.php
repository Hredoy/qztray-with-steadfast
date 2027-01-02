<?php

namespace App\Http\Controllers;

use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductLookupController extends Controller
{
    /** ?code= exact SKU/barcode match; ?q= name/SKU search (exact SKU first). Shared by web + mobile. */
    public function __invoke(Request $request): JsonResponse
    {
        $code = trim((string) $request->query('code', ''));
        $q = trim((string) $request->query('q', ''));

        if ($code === '' && $q === '') {
            return response()->json([]);
        }

        $query = ProductVariant::with('product');
        // countable = also disabled variants that still hold stock (moving stock out of them).
        $request->boolean('countable') ? $query->countable() : $query->sellable();

        if ($code !== '') {
            $query->where(fn ($w) => $w->where('sku', $code)->orWhere('barcode', $code));
        } else {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn ($w) => $w->where('sku', $q)->orWhere('barcode', $q)
                ->orWhere('sku', 'like', $like)
                ->orWhere('variant_name', 'like', $like)
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like)))
                ->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [$q]);
        }

        return response()->json($query->limit(15)->get()->map(fn (ProductVariant $v) => [
            'variant_id' => $v->id,
            'product_id' => $v->product_id,
            'name' => $v->product->name,
            'variant_name' => $v->variant_name,
            'sku' => $v->sku,
            'barcode' => $v->barcode ?: $v->sku,
            'price' => (float) $v->sale_price,
            'last_cost' => (float) $v->cost_price,
            'available' => (int) $v->stock,
            'in_stock' => $v->stock > 0,
            'is_active' => (bool) $v->is_active,
            'image' => null, // no product images yet
        ])->values());
    }
}
