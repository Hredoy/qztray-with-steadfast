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

        if (Auth::guard('customer')->check()) {
            return $next($request);
        }
        // Remembered so the item is saved as soon as they sign in.
        if ($request->routeIs('shop.account.favourite')) {
            $request->session()->put('wish', (int) $request->route('id'));
        }

        return redirect()->route('shop.account.login');
    }
}
