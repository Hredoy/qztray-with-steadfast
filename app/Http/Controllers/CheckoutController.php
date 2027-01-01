<?php

namespace App\Http\Controllers;

use App\Models\WebOrder;
use App\Services\Shop\Checkout;
use App\Services\Shop\OrderTracking;
use App\Support\Erp\CheckoutSettings;
use App\Support\Feature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/** Public, unauthenticated. */
class CheckoutController extends Controller
{
    public function show()
    {
        $this->assertOpen();

        return Inertia::render('shop/Checkout', [
            'methods' => CheckoutSettings::methods(), 'payment' => CheckoutSettings::get(),
            'customer' => Auth::guard('customer')->user()?->only(['name', 'phone', 'address', 'thana', 'district', 'zone']),
        ]);
    }

    public function quote(Request $request, Checkout $checkout)
    {
        $this->assertOpen();
        $data = $request->validate(Checkout::itemRules());

        return response()->json(\Illuminate\Support\Arr::except($checkout->quote($data['items'], $data['zone'], $data['coupon'] ?? null), 'pricing'));
    }

    public function store(Request $request, Checkout $checkout)
    {
        $this->assertOpen();
        // A bot filling the hidden field is sent home and nothing is created.
        if ($request->filled('website')) {
            return redirect('/');
        }
        $data = $request->validate(Checkout::orderRules());

        $token = $checkout->place($data + ['ip' => $request->ip(), 'account_id' => Auth::guard('customer')->id()], $request->file('screenshot'));

        return redirect()->route('shop.order', ['token' => $token, 'placed' => 1]);
    }

    public function order(string $token, OrderTracking $tracking)
    {
        return Inertia::render('shop/Order', [
            'order' => $tracking->view($this->find($token)),
            'methods' => array_values(array_diff(CheckoutSettings::methods(), ['cod'])),
            'payment' => CheckoutSettings::get(),
            'token' => $token,
        ]);
    }

    /** A first payment or a balance on an existing order; stays open even when new orders are switched off. */
    public function pay(Request $request, string $token, OrderTracking $tracking)
    {
        $order = $this->find($token);
        if ($request->filled('website')) {
            return redirect('/');
        }
        $data = $request->validate(Checkout::paymentRules());
        $tracking->sendBalance($order, $data, $request->file('screenshot'));

        return redirect()->route('shop.order', $token);
    }

    private function find(string $token): WebOrder
    {
        abort_unless(Feature::on('storefront'), 404);

        return WebOrder::with('items')->where('token_hash', hash('sha256', $token))->firstOrFail();
    }

    private function assertOpen(): void
    {
        abort_unless(Feature::on('storefront') && Feature::on('storefront_checkout'), 404);
    }
}
