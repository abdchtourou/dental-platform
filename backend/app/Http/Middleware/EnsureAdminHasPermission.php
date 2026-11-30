<?php

namespace App\Http\Middleware;

use App\Support\AppError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('permission:catalog.manage')
 * Several names = any of them is enough: 'permission:batches.approve,batches.create'.
 * Permissions per role are defined in config/admin_permissions.php.
 */
class EnsureAdminHasPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $admin = $request->user('admin');

        if (! $admin) {
            throw AppError::shared('unauthenticated', 401);
        }

        foreach ($permissions as $permission) {
            if ($admin->hasPermission($permission)) {
                return $next($request);
            }
        }

        throw AppError::shared('forbidden', 403);
    }
}
