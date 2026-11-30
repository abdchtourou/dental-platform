<?php

namespace App\Http\Middleware;

use App\Support\AppError;
use App\Services\Admin\MfaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 403 mfa_required when the request uses the restricted MFA-setup token, or when the
 * admin's role requires MFA and it isn't enabled yet (e.g. a token issued before
 * enforcement was switched on). Not applied to the MFA setup routes and logout.
 */
class EnsureAdminMfa
{
    public function __construct(protected MfaService $mfa) {}

    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        $token = $admin?->currentAccessToken();
        $restrictedToken = $token !== null && ! $token->can('*');

        if ($admin && ($restrictedToken || ($this->mfa->requiredFor($admin) && ! $admin->mfa_enabled))) {
            throw AppError::admin('mfa_required', 403);
        }

        return $next($request);
    }
}
