<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every API response is in Arabic: validation messages (lang/ar/validation.php) and app errors. */
class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(config('app.api_locale', 'ar'));

        return $next($request);
    }
}
