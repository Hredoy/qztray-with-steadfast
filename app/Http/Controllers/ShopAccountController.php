<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Models\WebOrder;
use App\Models\WebPaymentProof;
use App\Services\Shop\Checkout;
use App\Services\Shop\OrderTracking;
use App\Services\Shop\ShopCatalog;
use App\Support\Feature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Shoppers' own pages: sign in, orders, payments, favourites, profile. */
class ShopAccountController extends Controller
{
    public function form(Request $request)
    {
        abort_unless(Feature::on('storefront'), 404);

        return Auth::guard('customer')->check()
            ? redirect()->route('shop.account')
            : Inertia::render('shop/AccountAccess', ['register' => $request->routeIs('shop.account.register')]);
    }

    public function register(Request $request)
    {
        abort_unless(Feature::on('storefront'), 404);
        if ($request->filled('website')) {
            return redirect('/');
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => $this->phoneRules(),
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $key = Checkout::phoneKey($data['phone']);
        if (CustomerAccount::where('phone_key', $key)->exists()) {
            throw ValidationException::withMessages(['phone' => __('This number already has an account. Sign in, or ask the shop to reset the password.')]);
        }
        $this->signIn($request, CustomerAccount::create($data + ['phone_key' => $key]), true);

        return redirect()->route('shop.account');
    }

    public function login(Request $request)
    {
        abort_unless(Feature::on('storefront'), 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'password' => ['required', 'string', 'max:200'], 'remember' => ['boolean']]);
        $key = Checkout::phoneKey($data['phone']);
        // Per number and address, and per number alone against many addresses.
        $limits = ['customer-login:'.$key.'|'.$request->ip() => [5, 60], 'customer-login:'.$key => [20, 3600]];
        foreach ($limits as $name => [$max]) {
            if (RateLimiter::tooManyAttempts($name, $max)) {
                throw ValidationException::withMessages(['phone' => __('Too many attempts. Please wait and try again.')]);
            }
        }
        $account = CustomerAccount::where('phone_key', $key)->first();
        if (! $account || ! $account->active || ! Hash::check($data['password'], $account->password)) {
            foreach ($limits as $name => [, $decay]) {
                RateLimiter::hit($name, $decay);
            }
            throw ValidationException::withMessages(['phone' => __('The number or password is not right.')]);
        }
        RateLimiter::clear('customer-login:'.$key.'|'.$request->ip());
        $this->signIn($request, $account, (bool) ($data['remember'] ?? false));

        return redirect()->route('shop.account');
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->forget('customer_stamp');
        $request->session()->regenerate();

        return redirect('/');
    }

    public function orders(OrderTracking $tracking)
    {
        $account = $this->account();
        $orders = WebOrder::with('items')->where('account_id', $account->id)->latest('id')->paginate(10)->through(function (WebOrder $o) use ($tracking) {
            $view = $tracking->view($o);

            return [
                'id' => $o->id, 'number' => $o->number, 'date' => $o->created_at->toDateString(),
                'total' => $view['total'], 'status' => $view['status'], 'stage' => $view['stage'], 'expired' => $view['expired'], 'pay_by' => $view['pay_by'],
                'items' => $o->items->map(fn ($i) => "{$i->name} × {$i->qty}")->implode(', '),
                'variants' => $o->items->pluck('product_variant_id')->filter()->unique()->values(),
                'url' => '/o/'.Checkout::token($o->client_key),
                'can_cancel' => $o->status === 'pending' && ! $o->proofs()->exists() && ! $view['expired'],
            ];
        });

        return $this->page('orders', ['orders' => $orders]);
    }

    public function payments()
    {
        $payments = WebPaymentProof::query()
            ->join('web_orders', 'web_orders.id', '=', 'web_payment_proofs.web_order_id')
            ->where('web_orders.account_id', $this->account()->id)
            ->latest('web_payment_proofs.id')
            ->paginate(20, ['web_payment_proofs.*', 'web_orders.number'])
            ->through(fn (WebPaymentProof $p) => [
                'id' => $p->id, 'number' => $p->number, 'date' => $p->created_at->toDateString(), 'method' => $p->method,
                'amount' => (float) ($p->verified_amount ?? $p->claimed_amount), 'status' => $p->status, 'trx_id' => $p->trx_id,
            ]);

        return $this->page('payments', ['payments' => $payments]);
    }

    public function favourites(ShopCatalog $catalog)
    {
        return $this->page('favourites', ['favourites' => $catalog->cards($this->account()->favourites()->pluck('products.id')->all())]);
    }

    public function toggleFavourite(int $id, ShopCatalog $catalog)
    {
        $favourites = $this->account()->favourites();
        if (! $favourites->detach($id)) {
            abort_if($catalog->find($id) === null, 404);
            $favourites->attach($id);
        }

        return back();
    }

    public function profile()
    {
        return $this->page('profile');
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:150'],
            'thana' => ['nullable', 'string', 'max:50'],
            'district' => ['nullable', 'string', 'max:50'],
            'zone' => ['nullable', 'in:inside,outside'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=8000,max_height=8000', 'max:2048'],
        ]);
        $account = $this->account();
        $old = $account->avatar_path;
        unset($data['avatar']);
        if ($request->hasFile('avatar')) {
            $data['avatar_path'] = \App\Support\Images::store($request->file('avatar'), 'avatars', max: 512, field: 'avatar');
        }
        $account->update($data);
        if ($old && $old !== $account->avatar_path) {
            Storage::disk('public')->delete($old);
        }

        return back()->with('success', __('Saved.'));
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:customer'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $account = $this->account();
        $account->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
        $this->signIn($request, $account, false);

        return back()->with('success', __('Saved.'));
    }

    /**
     * Adds the one order whose link is given. The link proves that order only: anyone can place an order
     * under any number, so it says nothing about who owns the number.
     */
    public function claim(Request $request)
    {
        $link = $request->validate(['link' => ['required', 'string', 'max:300']])['link'];
        $token = basename((string) parse_url(trim($link), PHP_URL_PATH));
        $account = $this->account();
        $order = WebOrder::where('token_hash', hash('sha256', $token))->first();
        if (! $order || $order->phone_key !== $account->phone_key || ($order->account_id && $order->account_id !== $account->id)) {
            throw ValidationException::withMessages(['link' => __('This link does not match an order placed with your number.')]);
        }
        $order->update(['account_id' => $account->id]);

        return back()->with('success', __('This order is now in your account.'));
    }

    /** Only before any money was sent: after that, staff decide. */
    public function cancel(int $id)
    {
        DB::transaction(function () use ($id) {
            $order = WebOrder::where('account_id', $this->account()->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'pending' || $order->proofs()->exists()) {
                throw ValidationException::withMessages(['order' => __('This order can no longer be cancelled. Contact the shop.')]);
            }
            $order->update(['status' => 'cancelled']);
        });

        return back();
    }

    private function phoneRules(): array
    {
        return ['required', 'string', 'max:20', fn ($a, $v, $fail) => InboxController::canonicalPhone((string) $v) !== null ?: $fail(__('Enter a phone number with 10 to 15 digits.'))];
    }

    private function signIn(Request $request, CustomerAccount $account, bool $remember): void
    {
        Auth::guard('customer')->login($account, $remember);
        $request->session()->regenerate();
        $request->session()->put('customer_stamp', $account->sessionStamp());
        $wish = $request->session()->pull('wish');
        if ($wish && app(ShopCatalog::class)->find($wish)) {
            $account->favourites()->syncWithoutDetaching([$wish]);
        }
    }

    private function account(): CustomerAccount
    {
        return Auth::guard('customer')->user();
    }

    private function page(string $tab, array $data = [])
    {
        $a = $this->account();

        return Inertia::render('shop/Account', $data + ['tab' => $tab, 'account' => $a->only(['name', 'phone', 'address', 'thana', 'district', 'zone']) + [
            'avatar' => $a->avatar_path ? Storage::disk('public')->url($a->avatar_path) : null,
        ]]);
    }
}
