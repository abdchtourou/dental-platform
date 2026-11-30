<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Student app features (credits, courses, tasks) need a verified account. Runs after auth:student. */
class EnsureStudentIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->eligibility_status !== 'verified') {
            throw new ApiException('not_verified', trans('app.not_verified', [], 'ar'), 403);
        }

        return $next($request);
    }
}
