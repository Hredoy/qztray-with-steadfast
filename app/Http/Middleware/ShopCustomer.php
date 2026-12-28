<?php

namespace App\Http\Middleware;

use App\Support\Feature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signed-in shoppers only. Leaves the default (staff) guard untouched. */
class ShopCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Feature::on('storefront'), 404);

        return Auth::guard('customer')->check() ? $next($request) : redirect()->route('shop.account.login');
    }
}
