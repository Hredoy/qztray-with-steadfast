<?php

namespace App\Http\Middleware;

use App\Support\Feature;
use Closure;
use Illuminate\Http\Request;

/** Day 56: once sales.wholesale_deprecated is on, Wholesale Products accepts no writes (reads keep working). */
class WholesaleReadOnly
{
    public function handle(Request $request, Closure $next)
    {
        return ! $request->isMethodSafe() && Feature::on('sales.wholesale_deprecated')
            ? abort(410, 'Wholesale Products has been retired.')
            : $next($request);
    }
}
