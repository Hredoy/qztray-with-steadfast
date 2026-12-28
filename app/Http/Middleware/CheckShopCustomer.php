<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a shopper out everywhere once staff disable the login or the password changes.
 * Runs on every web request, because public shop pages read the shopper too.
 */
class CheckShopCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('customer');
        $account = $guard->user();
        if ($account && $guard->viaRemember()) {
            $request->session()->put('customer_stamp', $account->sessionStamp());
        }
        if ($account && (! $account->active || $request->session()->get('customer_stamp') !== $account->sessionStamp())) {
            $guard->logout();
        }

        return $next($request);
    }
}
