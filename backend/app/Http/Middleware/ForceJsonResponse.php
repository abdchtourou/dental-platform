<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every api/* request is treated as if it sent `Accept: application/json`.
 *
 * Without it, a client that forgets the header gets framework behaviour meant for
 * browsers: the auth middleware tries to redirect to a `login` route (500 "Route [login]
 * not defined") and validation errors redirect back. The exception handler already
 * renders api/* errors as JSON (shouldRenderJsonWhen); this covers what happens before.
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
