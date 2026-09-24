<?php

namespace App\Http\Controllers;

use App\Models\WholesaleOrder;
use App\Services\MoveDropService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class WholesaleController extends Controller
{
    public function index(Request $request, MoveDropService $moveDrop): Response
    {
        [$categories, $products, $error] = $this->catalog($request, $moveDrop);

        return Inertia::render('wholesale/Index', [
            'configured' => $moveDrop->configured(),
            'collectionUrl' => config('services.movedrop.collection_url'),
            'categories' => $categories,
            'products' => $products,
            'filters' => [
                'category_id' => $request->string('category_id')->toString(),
            ],
            'markup' => [
                'low' => config('services.movedrop.markup_low'),
                'mid' => config('services.movedrop.markup_mid'),
                'high' => config('services.movedrop.markup_high'),
                'mid_threshold' => config('services.movedrop.mid_price_threshold'),
                'high_threshold' => config('services.movedrop.high_price_threshold'),
            ],
            'orders' => WholesaleOrder::query()
                ->latest('id')
                ->limit(25)
                ->get(),
            'error' => $error,
        ]);
    }

    public function customerDashboard(Request $request, MoveDropService $moveDrop): Response
    {
        [$categories, $products, $error] = $this->catalog($request, $moveDrop);

        $trackingQuery = $request->string('track')->toString();
        $customerPhone = $request->string('phone')->toString();

        $orders = WholesaleOrder::query()
            ->when($trackingQuery, fn ($query) => $query->where('order_number', $trackingQuery))
            ->when($customerPhone, fn ($query) => $query->where('customer_phone', $customerPhone))
            ->latest('id')
            ->limit(10)
            ->get();

        return Inertia::render('wholesale/CustomerDashboard', [
            'configured' => $moveDrop->configured(),
            'categories' => $categories,
            'products' => $products,
            'filters' => [
                'category_id' => $request->string('category_id')->toString(),
                'track' => $trackingQuery,
                'phone' => $customerPhone,
            ],
            'orders' => $orders,
            'error' => $error,
        ]);
    }

    public function storeCustomerOrder(Request $request, MoveDropService $moveDrop)
    {
        $data = $request->validate([
            'movedrop_product_id' => ['required', 'string', 'max:255'],
            'movedrop_variation_id' => ['nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255'],
            'product_name' => ['required', 'string', 'max:255'],
            'variation_name' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'delivery_charge' => ['nullable', 'numeric', 'min:0'],
            'local_delivery_charge' => ['nullable', 'numeric', 'min:0'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_address' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['order_number'] = 'MD-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        $data['delivery_charge'] = $data['delivery_charge'] ?? 0;
        $data['local_delivery_charge'] = $data['local_delivery_charge'] ?? 0;
        $data['total'] = ((float) $data['unit_price'] * (int) $data['quantity'])
            + (float) $data['delivery_charge']
            + (float) $data['local_delivery_charge'];
        $data['status'] = 'pending';

        $order = WholesaleOrder::create($data);

        return redirect()
            ->route('customer-dashboard', ['track' => $order->order_number, 'phone' => $order->customer_phone])
            ->with('success', 'Order placed. Your tracking number is '.$order->order_number.'.');
    }

    public function updateOrder(Request $request, WholesaleOrder $wholesaleOrder)
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'max:255'],
            'tracking_code' => ['nullable', 'string', 'max:255'],
            'tracking_status' => ['nullable', 'string', 'max:255'],
        ]);

        $wholesaleOrder->update($data);

        return back()->with('success', 'Wholesale order updated.');
    }

    private function catalog(Request $request, MoveDropService $moveDrop): array
    {
        if (! $moveDrop->configured()) {
            return [[], [], null];
        }

        try {
            return [
                $moveDrop->normalizedCategories(),
                $moveDrop->markedUpProducts($request->string('category_id')->toString() ?: null),
                null,
            ];
        } catch (\Throwable $e) {
            report($e);

            return [[], [], 'MoveDrop catalog could not be loaded. Check MOVEDROP_BASE_URL and MOVEDROP_API_TOKEN.'];
        }
    }
}
