<?php

namespace App\Services\Shop;

use App\Models\CustomerAccount;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Shoppers' register and sign-in rules, shared by the website and the customer app so both count together. */
class CustomerSignIn
{
    public static function registerRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => Checkout::phoneRules(),
            'password' => ['required', 'confirmed', Password::min(8)->max(200)],
        ];
    }

    public static function loginRules(): array
    {
        return ['phone' => ['required', 'string', 'max:20'], 'password' => ['required', 'string', 'max:200']];
    }

    public function register(array $data): CustomerAccount
    {
        $key = Checkout::phoneKey($data['phone']);
        if (CustomerAccount::where('phone_key', $key)->exists()) {
            throw ValidationException::withMessages(['phone' => __('This number already has an account. Sign in, or ask the shop to reset the password.')]);
        }

        return CustomerAccount::create($data + ['phone_key' => $key]);
    }

    public function attempt(string $phone, string $password, ?string $ip): CustomerAccount
    {
        $key = Checkout::phoneKey($phone);
        // Per number and address, and per number alone against many addresses.
        $limits = ['customer-login:'.$key.'|'.$ip => [5, 60], 'customer-login:'.$key => [20, 3600]];
        foreach ($limits as $name => [$max]) {
            if (RateLimiter::tooManyAttempts($name, $max)) {
                throw ValidationException::withMessages(['phone' => __('Too many attempts. Please wait and try again.')]);
            }
        }
        $account = CustomerAccount::where('phone_key', $key)->first();
        if (! $account || ! $account->active || ! Hash::check($password, $account->password)) {
            foreach ($limits as $name => [, $decay]) {
                RateLimiter::hit($name, $decay);
            }
            throw ValidationException::withMessages(['phone' => __('The number or password is not right.')]);
        }
        RateLimiter::clear('customer-login:'.$key.'|'.$ip);

        return $account;
    }
}
