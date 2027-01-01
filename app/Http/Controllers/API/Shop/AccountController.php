<?php

namespace App\Http\Controllers\API\Shop;

use App\Http\Controllers\Controller;
use App\Models\CustomerAccount;
use App\Models\CustomerToken;
use App\Services\Shop\CustomerAccounts;
use App\Services\Shop\CustomerSignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountController extends Controller
{
    public function __construct(private CustomerAccounts $accounts) {}

    public function register(Request $request, CustomerSignIn $signIn)
    {
        $account = $signIn->register($request->validate(CustomerSignIn::registerRules()));

        return response()->json($this->session($account), 201);
    }

    public function login(Request $request, CustomerSignIn $signIn)
    {
        $data = $request->validate(CustomerSignIn::loginRules());

        return response()->json($this->session($signIn->attempt($data['phone'], $data['password'], $request->ip())));
    }

    public function logout(Request $request)
    {
        $request->attributes->get('customer_token')->delete();

        return response()->noContent();
    }

    public function me()
    {
        return response()->json($this->describe($this->user()));
    }

    public function update(Request $request)
    {
        $data = $request->validate(CustomerAccounts::profileRules());
        $this->accounts->saveProfile($this->user(), $data, $request->file('avatar'));

        return response()->json($this->describe($this->user()));
    }

    public function password(Request $request)
    {
        $data = $request->validate(CustomerAccounts::passwordRules());
        $account = $this->user();
        $this->accounts->savePassword($account, $data['password']);
        // This phone stays signed in; every other token and web session now carries an old stamp.
        $request->attributes->get('customer_token')->update(['stamp' => $account->sessionStamp()]);

        return response()->noContent();
    }

    public function orders()
    {
        return response()->json($this->accounts->orders($this->user()));
    }

    public function claim(Request $request)
    {
        $this->accounts->claim($this->user(), $request->validate(CustomerAccounts::claimRules())['link']);

        return response()->noContent();
    }

    public function cancel(int $id)
    {
        $this->accounts->cancel($this->user(), $id);

        return response()->noContent();
    }

    public function payments()
    {
        return response()->json($this->accounts->payments($this->user()));
    }

    public function favourites()
    {
        return response()->json(['products' => $this->accounts->favourites($this->user())]);
    }

    public function toggleFavourite(int $id)
    {
        return response()->json(['saved' => $this->accounts->toggleFavourite($this->user(), $id)]);
    }

    private function session(CustomerAccount $account): array
    {
        return ['token' => CustomerToken::issue($account), 'account' => $this->describe($account)];
    }

    private function describe(CustomerAccount $account): array
    {
        return $this->accounts->profile($account) + ['wishlist' => $account->favourites()->pluck('products.id')->all()];
    }

    private function user(): CustomerAccount
    {
        return Auth::guard('customer')->user();
    }
}
