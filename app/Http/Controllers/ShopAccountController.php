<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Services\Shop\CustomerAccounts;
use App\Services\Shop\CustomerSignIn;
use App\Services\Shop\ShopCatalog;
use App\Support\Feature;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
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

    public function register(Request $request, CustomerSignIn $signIn)
    {
        abort_unless(Feature::on('storefront'), 404);
        if ($request->filled('website')) {
            return redirect('/');
        }
        $this->signIn($request, $signIn->register($request->validate(CustomerSignIn::registerRules())), true);

        return redirect()->route('shop.account');
    }

    public function login(Request $request, CustomerSignIn $signIn)
    {
        abort_unless(Feature::on('storefront'), 404);
        $data = $request->validate(CustomerSignIn::loginRules() + ['remember' => ['boolean']]);
        $this->signIn($request, $signIn->attempt($data['phone'], $data['password'], $request->ip()), (bool) ($data['remember'] ?? false));

        return redirect()->route('shop.account');
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->forget('customer_stamp');
        $request->session()->regenerate();

        return redirect('/');
    }

    public function orders(CustomerAccounts $accounts)
    {
        $orders = $accounts->orders($this->account())->through(fn (array $o) => Arr::except($o, 'token') + ['url' => '/o/'.$o['token']]);

        return $this->page('orders', ['orders' => $orders]);
    }

    public function payments(CustomerAccounts $accounts)
    {
        return $this->page('payments', ['payments' => $accounts->payments($this->account())]);
    }

    public function favourites(CustomerAccounts $accounts)
    {
        return $this->page('favourites', ['favourites' => $accounts->favourites($this->account())]);
    }

    public function toggleFavourite(int $id, CustomerAccounts $accounts)
    {
        $accounts->toggleFavourite($this->account(), $id);

        return back();
    }

    public function profile()
    {
        return $this->page('profile');
    }

    public function updateProfile(Request $request, CustomerAccounts $accounts)
    {
        $data = $request->validate(CustomerAccounts::profileRules());
        $accounts->saveProfile($this->account(), $data, $request->file('avatar'));

        return back()->with('success', __('Saved.'));
    }

    public function updatePassword(Request $request, CustomerAccounts $accounts)
    {
        $data = $request->validate(CustomerAccounts::passwordRules());
        $account = $this->account();
        $accounts->savePassword($account, $data['password']);
        $this->signIn($request, $account, false);

        return back()->with('success', __('Saved.'));
    }

    public function claim(Request $request, CustomerAccounts $accounts)
    {
        $accounts->claim($this->account(), $request->validate(CustomerAccounts::claimRules())['link']);

        return back()->with('success', __('This order is now in your account.'));
    }

    public function cancel(int $id, CustomerAccounts $accounts)
    {
        $accounts->cancel($this->account(), $id);

        return back();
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
        return Inertia::render('shop/Account', $data + ['tab' => $tab, 'account' => app(CustomerAccounts::class)->profile($this->account())]);
    }
}
