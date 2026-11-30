<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Admin extends Authenticatable
{
    use HasApiTokens;

    /** role, is_active, mfa_* and last_login_at are set with forceFill() by the owning service only. */
    protected $fillable = ['full_name', 'email', 'password'];

    protected $hidden = ['password', 'mfa_secret', 'mfa_last_step'];

    protected $casts = [
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
        'mfa_enabled' => 'boolean',
        'mfa_secret' => 'encrypted',
        'mfa_confirmed_at' => 'datetime',
        'mfa_last_step' => 'integer',
    ];

    /** @return list<string> */
    public function permissions(): array
    {
        return config("admin_permissions.roles.{$this->role}", []);
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    public function createdBatches()
    {
        return $this->hasMany(Batch::class, 'created_by');
    }

    public function decidedVerifications()
    {
        return $this->hasMany(VerificationRequest::class, 'decided_by');
    }

    public function mfaRecoveryCodes()
    {
        return $this->hasMany(AdminMfaRecoveryCode::class);
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    /** Stored trimmed and lower-cased: emails are case-insensitive identifiers. */
    protected function email(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }
}
