<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Admin;
use App\Models\AdminMfaChallenge;
use App\Models\AdminMfaRecoveryCode;
use App\Services\Auth\TokenIssuer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;

/**
 * Admin MFA with TOTP (RFC 6238, 30-second steps, 6 digits). docs/mfa.md
 *
 * - Replay protection: the last accepted time step is stored per admin (under a row
 *   lock), and only a LATER step is accepted, so a code works once.
 * - Login: a correct password gives a 5-minute, single-use challenge, never a token;
 *   5 wrong codes lock the challenge. Wrong codes are committed (counted) before the
 *   401 is returned.
 * - Recovery codes: 10, shown once, stored as HMAC-SHA256 (app key), single use.
 */
class MfaService
{
    public const SETUP_ABILITY = 'mfa:setup';

    public function __construct(
        protected Google2FA $google2fa,
        protected TokenIssuer $tokens,
        protected AuditLogger $audit,
    ) {}

    public function requiredFor(Admin $admin): bool
    {
        return (bool) config('admin.mfa_enforced') && in_array($admin->role, config('admin.mfa_required_roles'), true);
    }

    // ---- enrolment ------------------------------------------------------------------------

    /** New secret + otpauth URI. Repeatable until confirmed. */
    public function setup(Admin $admin): array
    {
        return DB::transaction(function () use ($admin) {
            $admin = Admin::whereKey($admin->id)->lockForUpdate()->firstOrFail();
            if ($admin->mfa_enabled) {
                throw AppError::admin('mfa_already_enabled', 409);
            }

            $secret = $this->google2fa->generateSecretKey(32);
            $admin->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => null, 'mfa_last_step' => null])->save();

            return [
                'secret' => $secret,
                'otpauth_uri' => $this->google2fa->getQRCodeUrl(config('admin.mfa_issuer'), $admin->email, $secret),
                'digits' => 6,
                'period' => (int) config('admin.mfa_period_seconds'),
            ];
        });
    }

    /** Verifies the first code, enables MFA, returns the recovery codes (once) and a full token. */
    public function confirm(Admin $admin, string $code, ?PersonalAccessToken $currentToken): array
    {
        return DB::transaction(function () use ($admin, $code, $currentToken) {
            $admin = Admin::whereKey($admin->id)->lockForUpdate()->firstOrFail();
            if ($admin->mfa_enabled) {
                throw AppError::admin('mfa_already_enabled', 409);
            }
            if (! $admin->mfa_secret) {
                throw AppError::admin('mfa_setup_missing', 409);
            }
            $step = $this->matchingStep($admin, $code) ?? throw AppError::admin('mfa_code_invalid', 422, 'code');

            $admin->forceFill(['mfa_enabled' => true, 'mfa_confirmed_at' => now(), 'mfa_last_step' => $step, 'last_login_at' => now()])->save();
            $codes = $this->newRecoveryCodes($admin);

            // The restricted setup token is replaced by a full session.
            if ($currentToken && ! $currentToken->can('*')) {
                $currentToken->delete();
            }
            $this->audit->log($admin, 'admin.mfa_enabled', 'admin', $admin->id, ['recovery_codes' => count($codes)]);

            return [
                'mfa_enabled' => true,
                'recovery_codes' => $codes,
                'token' => $this->tokens->issue($admin, 'admin-auth'),
            ];
        });
    }

    // ---- login ------------------------------------------------------------------------------

    public function startChallenge(Admin $admin, ?string $ip): array
    {
        $plain = Str::random(64);
        AdminMfaChallenge::forceCreate([
            'admin_id' => $admin->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addSeconds((int) config('admin.mfa_challenge_ttl_seconds')),
            'ip' => $ip,
        ]);

        return ['mfa_required' => true, 'challenge' => $plain, 'expires_in' => (int) config('admin.mfa_challenge_ttl_seconds')];
    }

    /**
     * Second login step. Lock order: challenge -> admin -> recovery code.
     * Failures are committed (attempt counter) and only then thrown.
     */
    public function completeChallenge(string $challenge, ?string $code, ?string $recoveryCode): array
    {
        $outcome = DB::transaction(function () use ($challenge, $code, $recoveryCode) {
            $row = AdminMfaChallenge::where('token_hash', hash('sha256', $challenge))->lockForUpdate()->first();
            if (! $row || $row->used_at || $row->expires_at->isPast()) {
                return ['fail', 'mfa_challenge_invalid', null];
            }
            if ($row->locked_at) {
                return ['fail', 'mfa_challenge_locked', null];
            }

            $admin = Admin::whereKey($row->admin_id)->lockForUpdate()->first();
            if (! $admin || ! $admin->is_active || ! $admin->mfa_enabled) {
                return ['fail', 'mfa_challenge_invalid', null];
            }

            $ok = false;
            if ($code !== null) {
                $step = $this->matchingStep($admin, $code);
                if ($step !== null) {
                    $admin->forceFill(['mfa_last_step' => $step])->save();
                    $ok = true;
                }
            } elseif ($recoveryCode !== null) {
                $rc = AdminMfaRecoveryCode::where('admin_id', $admin->id)
                    ->where('code_hash', $this->hashRecoveryCode($recoveryCode))
                    ->whereNull('used_at')
                    ->lockForUpdate()
                    ->first();
                if ($rc) {
                    $rc->forceFill(['used_at' => now()])->save();
                    $ok = true;
                    $this->audit->log($admin, 'admin.mfa_recovery_code_used', 'admin', $admin->id, [
                        'remaining' => AdminMfaRecoveryCode::where('admin_id', $admin->id)->whereNull('used_at')->count(),
                    ]);
                }
            }

            if (! $ok) {
                $failed = $row->failed_attempts + 1;
                $max = (int) config('admin.mfa_max_failed_codes');
                $row->forceFill(['failed_attempts' => $failed, 'locked_at' => $failed >= $max ? now() : null])->save();

                return ['fail', 'mfa_code_invalid', ['attempts_left' => max(0, $max - $failed)]];
            }

            $row->forceFill(['used_at' => now()])->save();
            $admin->forceFill(['last_login_at' => now()])->save();

            return ['ok', $admin, $this->tokens->issue($admin, 'admin-auth'), null];
        });

        if ($outcome[0] === 'fail') {
            [, $errorCode, $extra] = $outcome;
            throw AppError::admin($errorCode, 401, extra: $extra ?? []);
        }

        return ['admin' => $outcome[1], 'token' => $outcome[2]];
    }

    // ---- management -------------------------------------------------------------------------

    /** Super admin resets another admin's MFA: secret, codes, challenges and sessions are wiped. */
    public function reset(Admin $target, string $reason, Admin $actor): array
    {
        if ($target->id === $actor->id) {
            throw AppError::admin('cannot_reset_own_mfa', 403);
        }

        return DB::transaction(function () use ($target, $reason, $actor) {
            $target = Admin::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $wasEnabled = (bool) $target->mfa_enabled;
            $this->wipe($target);
            $revoked = $target->tokens()->delete();

            $this->audit->log($actor, 'admin.mfa_reset', 'admin', $target->id, ['was_enabled' => $wasEnabled, 'revoked_tokens' => $revoked], $reason);

            return ['admin_id' => $target->id, 'mfa_enabled' => false, 'revoked_tokens' => $revoked];
        });
    }

    /** Optional MFA (support, or enforcement off) can be turned off with a valid code. */
    public function disableOwn(Admin $admin, string $code): array
    {
        if ($this->requiredFor($admin)) {
            throw AppError::admin('mfa_enforced', 403);
        }

        return DB::transaction(function () use ($admin, $code) {
            $admin = Admin::whereKey($admin->id)->lockForUpdate()->firstOrFail();
            if (! $admin->mfa_enabled) {
                throw AppError::admin('mfa_not_enabled', 409);
            }
            if ($this->matchingStep($admin, $code) === null) {
                throw AppError::admin('mfa_code_invalid', 422, 'code');
            }
            $this->wipe($admin);
            $this->audit->log($admin, 'admin.mfa_disabled', 'admin', $admin->id, []);

            return ['mfa_enabled' => false];
        });
    }

    // ---- internals --------------------------------------------------------------------------

    /**
     * The time step the code belongs to, if it is within the window AND newer than the
     * last accepted step. Caller holds the admin row lock.
     */
    private function matchingStep(Admin $admin, string $code): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code) || ! $admin->mfa_secret) {
            return null;
        }
        $current = intdiv(now()->getTimestamp(), (int) config('admin.mfa_period_seconds'));
        $window = (int) config('admin.mfa_window');
        $last = $admin->mfa_last_step ?? -1;

        for ($step = $current - $window; $step <= $current + $window; $step++) {
            if ($step > $last && hash_equals($this->google2fa->oathTotp($admin->mfa_secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** @return list<string> plain codes, shown once */
    private function newRecoveryCodes(Admin $admin): array
    {
        AdminMfaRecoveryCode::where('admin_id', $admin->id)->delete();
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codes = [];
        for ($i = 0; $i < (int) config('admin.mfa_recovery_codes'); $i++) {
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = substr($raw, 0, 5).'-'.substr($raw, 5);
            $codes[] = $code;
            AdminMfaRecoveryCode::forceCreate(['admin_id' => $admin->id, 'code_hash' => $this->hashRecoveryCode($code)]);
        }

        return $codes;
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash_hmac('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)), (string) config('app.key'));
    }

    private function wipe(Admin $admin): void
    {
        $admin->forceFill(['mfa_enabled' => false, 'mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_last_step' => null])->save();
        AdminMfaRecoveryCode::where('admin_id', $admin->id)->delete();
        AdminMfaChallenge::where('admin_id', $admin->id)->delete();
    }
}
