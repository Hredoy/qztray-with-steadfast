<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The customer app has no session: it says its language on every request. */
class ApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = strtolower(substr((string) $request->header('Accept-Language'), 0, 2));
        app()->setLocale(in_array($locale, SetLocale::SUPPORTED, true) ? $locale : config('app.locale'));

        return $next($request);
    }
}
