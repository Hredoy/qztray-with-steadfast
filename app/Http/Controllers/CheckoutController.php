<?php

namespace App\Http\Controllers;

use App\Models\WebOrder;
use App\Services\Shop\Checkout;
use App\Services\Shop\OrderTracking;
use App\Support\Erp\CheckoutSettings;
use App\Support\Feature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Public, unauthenticated. */
class CheckoutController extends Controller
{
    private const ITEM_RULES = [
        'items' => ['required', 'array', 'min:1', 'max:20'],
        'items.*.variant_id' => ['required', 'integer', 'distinct'],
        'items.*.qty' => ['required', 'integer', 'between:1,10'],
        'zone' => ['required', 'in:inside,outside'],
        'coupon' => ['nullable', 'string', 'max:40'],
    ];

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
        $data = $request->validate(self::ITEM_RULES);

        return response()->json(\Illuminate\Support\Arr::except($checkout->quote($data['items'], $data['zone'], $data['coupon'] ?? null), 'pricing'));
    }

    public function store(Request $request, Checkout $checkout)
    {
        $this->assertOpen();
        // A bot filling the hidden field is sent home and nothing is created.
        if ($request->filled('website')) {
            return redirect('/');
        }
        $data = $request->validate(self::ITEM_RULES + [
            'client_key' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', fn ($a, $v, $fail) => InboxController::canonicalPhone((string) $v) !== null ?: $fail(__('Enter a phone number with 10 to 15 digits.'))],
            // Together these must fit the invoice's 255-character address.
            'address' => ['required', 'string', 'max:150'],
            'thana' => ['required', 'string', 'max:50'],
            'district' => ['required', 'string', 'max:50'],
            'payment_method' => ['required', Rule::in(CheckoutSettings::methods())],
            'trx_id' => ['nullable', 'string', 'max:40'],
            'sender' => ['nullable', 'string', 'max:20'],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:5120'],
        ]);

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
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(array_diff(CheckoutSettings::methods(), ['cod']))],
            'trx_id' => ['nullable', 'string', 'max:40'],
            'sender' => ['nullable', 'string', 'max:20'],
            'screenshot' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:5120'],
        ]);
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
