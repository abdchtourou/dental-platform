<?php

namespace App\Services\Auth;

use App\Models\Admin;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Hash;

/**
 * The only place bearer tokens are created. Every token gets an expiry:
 * admins 12 h, students and patients 30 days (config/security.php, env-configurable).
 */
class TokenIssuer
{
    private static ?string $dummyHash = null;

    public function issue(Authenticatable $user, string $name, array $abilities = ['*'], ?int $minutes = null): string
    {
        $minutes ??= $user instanceof Admin
            ? (int) config('security.tokens.admin_ttl_minutes')
            : (int) config('security.tokens.app_ttl_minutes');

        return $user->createToken($name, $abilities, now()->addMinutes($minutes))->plainTextToken;
    }

    /**
     * Password check that costs the same whether or not the account exists, so an
     * unknown email and a wrong password can't be told apart by timing.
     */
    public static function passwordMatches(?Authenticatable $user, string $password): bool
    {
        $hash = $user?->getAuthPassword() ?? (self::$dummyHash ??= Hash::make('dummy-password-for-timing-only'));

        return Hash::check($password, $hash) && $user !== null;
    }

    public static function normalizeEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }
}
