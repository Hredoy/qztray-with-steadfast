<?php

namespace App\Http\Middleware;

use App\Support\Feature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** 404 while the storefront, or with `shop.open:checkout` new orders, are switched off. */
class ShopOpen
{
    public function handle(Request $request, Closure $next, ?string $part = null): Response
    {
        abort_unless(Feature::on('storefront') && ($part !== 'checkout' || Feature::on('storefront_checkout')), 404);

        return $next($request);
    }
}
