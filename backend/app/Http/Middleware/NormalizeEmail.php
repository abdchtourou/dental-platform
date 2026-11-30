<?php

namespace App\Http\Middleware;

use App\Services\Auth\TokenIssuer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Emails are case-insensitive identifiers: " Sara@X.com " and "sara@x.com" are the same
 * account. Trimmed and lower-cased before validation, so `unique` and login lookups
 * compare normalized values everywhere (models normalize on write too).
 */
class NormalizeEmail
{
    public function handle(Request $request, Closure $next): Response
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => TokenIssuer::normalizeEmail($request->input('email'))]);
        }

        return $next($request);
    }
}
