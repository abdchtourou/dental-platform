<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Admin;
use App\Services\Auth\TokenIssuer;

/**
 * Admin login. With MFA enabled it is two steps (docs/mfa.md):
 *   1. POST /admin/login {email, password}       -> {mfa_required, challenge, expires_in} (no token)
 *   2. POST /admin/login/mfa {challenge, code}    -> {admin, permissions, token}
 * An admin whose role requires MFA but who has not set it up gets a token restricted to
 * the MFA setup routes (mfa_setup_required: true).
 */
class AdminAuthService
{
    public function __construct(
        protected TokenIssuer $tokens,
        protected MfaService $mfa,
        protected AdminUserService $admins,
    ) {}

    public function login(string $email, string $password, ?string $ip = null): array
    {
        $admin = Admin::where('email', TokenIssuer::normalizeEmail($email))->first();

        if (! TokenIssuer::passwordMatches($admin, $password)) {
            throw AppError::shared('invalid_credentials', 401);
        }

        // Checked after the password so the response does not reveal which accounts exist.
        if (! $admin->is_active) {
            throw AppError::admin('account_disabled', 403);
        }

        if ($admin->mfa_enabled) {
            return $this->mfa->startChallenge($admin, $ip);
        }

        if ($this->mfa->requiredFor($admin)) {
            return [
                'mfa_setup_required' => true,
                'admin' => $this->admins->present($admin),
                'permissions' => [],
                'token' => $this->tokens->issue($admin, 'admin-mfa-setup', [MfaService::SETUP_ABILITY], (int) config('admin.mfa_setup_token_ttl_minutes')),
            ];
        }

        return $this->session($admin);
    }

    public function completeMfa(string $challenge, ?string $code, ?string $recoveryCode): array
    {
        $result = $this->mfa->completeChallenge($challenge, $code, $recoveryCode);

        return [
            'admin' => $this->admins->present($result['admin']),
            'permissions' => $result['admin']->permissions(),
            'token' => $result['token'],
        ];
    }

    private function session(Admin $admin): array
    {
        $admin->forceFill(['last_login_at' => now()])->save();

        return [
            'admin' => $this->admins->present($admin),
            'permissions' => $admin->permissions(),
            'token' => $this->tokens->issue($admin, 'admin-auth'),
        ];
    }

    public function profile(Admin $admin): array
    {
        return [
            // Every field the model returned before, plus role_label / role_description (Admin schema).
            'admin' => array_merge($admin->toArray(), $this->admins->present($admin)),
            'role' => $admin->role,
            'permissions' => $admin->permissions(),
            'mfa_required' => $this->mfa->requiredFor($admin),
        ];
    }
}
