<?php

namespace App\Http\Middleware;

use App\Support\AppError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests from a deactivated panel user, even if they still hold a token.
 */
class EnsureAdminIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if ($admin && ! $admin->is_active) {
            throw AppError::admin('account_disabled', 403);
        }

        return $next($request);
    }
}
