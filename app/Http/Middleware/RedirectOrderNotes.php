<?php

namespace App\Http\Middleware;

use App\Support\Feature;
use Closure;
use Illuminate\Http\Request;

/** Day 47: with sales.quotations on, old /order-notes GET pages go to Sale Quotations (writes keep working). */
class RedirectOrderNotes
{
    public function handle(Request $request, Closure $next)
    {
        return $request->isMethod('GET') && Feature::on('sales.quotations') ? redirect('/sale-quotations') : $next($request);
    }
}
