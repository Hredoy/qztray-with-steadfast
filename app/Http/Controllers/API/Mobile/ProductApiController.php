<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\MobileData;
use Illuminate\Http\Request;

class ProductApiController extends Controller
{
    public function index()
    {
        $products = Product::with(['variants' => fn ($q) => $q->sellable()])
            ->latest()
            ->get();

        return response()->json([
            'data' => $products->map(fn (Product $product) => MobileData::product($product))->values(),
        ]);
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
