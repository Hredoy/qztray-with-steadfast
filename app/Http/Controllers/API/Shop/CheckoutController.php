<?php

namespace App\Http\Controllers\API\Shop;

use App\Http\Controllers\Controller;
use App\Models\WebOrder;
use App\Services\Shop\Checkout;
use App\Services\Shop\OrderTracking;
use App\Support\Erp\CheckoutSettings;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class CheckoutController extends Controller
{
    public function __construct(private OrderTracking $tracking) {}

    public function quote(Request $request, Checkout $checkout)
    {
        $data = $request->validate(Checkout::itemRules());

        return response()->json(Arr::except($checkout->quote($data['items'], $data['zone'], $data['coupon'] ?? null), 'pricing'));
    }

    public function store(Request $request, Checkout $checkout)
    {
        // A retry of an order already made is answered before the rules: the shop may have changed since.
        $key = $request->input('client_key');
        if (is_string($key) && WebOrder::where('client_key', $key)->exists()) {
            $token = Checkout::token($key);

            return response()->json(['token' => $token, 'order' => $this->view($this->find($token))], 201);
        }
        $data = $request->validate(Checkout::orderRules());
        try {
            $token = $checkout->place($data + ['ip' => $request->ip(), 'account_id' => Auth::guard('customer')->id()], $request->file('screenshot'));
        } catch (LockTimeoutException) {
            abort(503, __('The shop is busy. Please try again.'));
        }

        return response()->json(['token' => $token, 'order' => $this->view($this->find($token))], 201);
    }

    public function show(string $token)
    {
        return response()->json($this->view($this->find($token)));
    }

    /** A first payment or a balance; stays open when new orders are switched off. */
    public function pay(Request $request, string $token)
    {
        $order = $this->find($token);
        $data = $request->validate(Checkout::paymentRules());
        $this->tracking->sendBalance($order, $data, $request->file('screenshot'));

        return response()->json(['order' => $this->view($this->find($token))]);
    }

    private function view(WebOrder $order): array
    {
        return $this->tracking->view($order) + ['methods' => array_values(array_diff(CheckoutSettings::methods(), ['cod']))];
    }

    private function find(string $token): WebOrder
    {
        return WebOrder::with('items')->where('token_hash', hash('sha256', $token))->firstOrFail();
    }
}
