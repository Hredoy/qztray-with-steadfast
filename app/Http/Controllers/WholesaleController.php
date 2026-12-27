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
