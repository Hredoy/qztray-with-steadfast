<?php

namespace App\Http\Middleware;

use App\Models\CustomerToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * `customer.token` needs a shopper; `customer.token:optional` lets guests through, but a bad token is
 * still refused. Only the customer guard is set, so prices are worked out as for a web shopper.
 */
class CustomerTokenAuth
{
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $plain = $request->bearerToken();
        // Only no header at all means guest; a malformed one must not silently place an unowned order.
        if ($mode === 'optional' && $request->header('Authorization') === null) {
            return $next($request);
        }
        $token = $plain ? CustomerToken::findValid($plain) : null;
        if (! $token) {
            return response()->json(['message' => __('Please sign in again.')], 401);
        }
        Auth::guard('customer')->setUser($token->account);
        $request->attributes->set('customer_token', $token);

        return $next($request);
    }
}
