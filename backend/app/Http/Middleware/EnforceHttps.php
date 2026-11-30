<?php

namespace App\Http\Middleware;

use App\Support\AppError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API over plain HTTP is refused when security.force_https is on (default in production). */
class EnforceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('security.force_https') && ! $request->isSecure()) {
            throw AppError::shared('https_required', 403);
        }

        return $next($request);
    }
}
