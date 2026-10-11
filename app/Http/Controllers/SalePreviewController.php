<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Sales\SaleCreator;
use Illuminate\Http\Request;

/** Day 68: live totals + promotions for the sale form (web and mobile). Computed by the same code that stores the sale. */
class SalePreviewController extends Controller
{
    public function __invoke(Request $request, SaleCreator $sales)
    {
        $in = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'exists:product_variants,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
        ] + SaleCreator::rules());
        $customer = ! empty($in['customer_id']) ? Customer::with('group.priceList')->find($in['customer_id']) : null;
        $r = $sales->preview($in, $customer);

        return response()->json([
            'totals' => $r['totals'],
            'lines' => $r['promotions']['lines'],
            'order_discount' => $r['promotions']['order_discount'],
            'free_delivery' => $r['promotions']['free_delivery'],
            'applied' => $r['promotions']['applied'],
            'coupons' => $r['promotions']['coupons'],
        ]);
    }
}
