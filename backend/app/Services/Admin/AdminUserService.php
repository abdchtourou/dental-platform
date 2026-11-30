<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Admin;
use App\Support\Pagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Panel users. Two invariants are protected here:
 *  - an admin cannot demote or deactivate themselves;
 *  - there is always at least one active super admin.
 */
class AdminUserService
{
    public function __construct(protected AuditLogger $audit) {}

    public function list(array $params): array
    {
        $query = Admin::query()
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', $term)->orWhere('email', 'like', $term)))
            ->when($params['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->orderBy('id');

        return Pagination::paginate($query, $params, fn (Admin $a) => $this->present($a));
    }

    public function create(array $data, Admin $actor): array
    {
        return DB::transaction(function () use ($data, $actor) {
            $admin = Admin::forceCreate([
                'full_name' => $data['full_name'],
                'email' => \App\Services\Auth\TokenIssuer::normalizeEmail($data['email']),
                'password' => Hash::make($data['password']),
                'role' => $data['role'],
            ])->refresh();

            $this->audit->log($actor, 'admin.created', 'admin', $admin->id, [
                'email' => $admin->email,
                'role' => $admin->role,
            ]);

            // Invite email hook: notify the new admin here once mail is set up.

            return $this->present($admin);
        });
    }

    /**
     * Changes full_name, role and/or is_active.
     *
     * Every active super admin row (and the target) is locked first, in id order.
     * Two simultaneous requests that would each remove "one of the two remaining"
     * super admins therefore run one after the other, and the second one sees
     * that only one is left and is refused.
     */
    public function update(Admin $target, array $data, Admin $actor): array
    {
        return DB::transaction(function () use ($target, $data, $actor) {
            $activeSupers = Admin::where('role', 'super_admin')->where('is_active', true)
                ->orderBy('id')->lockForUpdate()->get();
            $target = Admin::whereKey($target->id)->lockForUpdate()->firstOrFail();

            $newRole = $data['role'] ?? $target->role;
            $newActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $target->is_active;

            if ($target->id === $actor->id && ($newRole !== $target->role || $newActive !== (bool) $target->is_active)) {
                throw AppError::admin('cannot_change_own_access', 403);
            }

            $removesSuperAdmin = $target->role === 'super_admin' && $target->is_active
                && ($newRole !== 'super_admin' || ! $newActive);

            if ($removesSuperAdmin && $activeSupers->where('id', '!=', $target->id)->isEmpty()) {
                throw AppError::admin('last_super_admin', 409);
            }

            $wasActive = (bool) $target->is_active;
            $target->forceFill(array_intersect_key($data, array_flip(['full_name', 'role', 'is_active'])));
            $this->audit->saveWithDiff($actor, $target, 'admin.updated', 'admin');

            $revoked = 0;
            if ($wasActive && ! $newActive) {
                $revoked = $target->tokens()->delete(); // sign them out everywhere
            }

            return $this->present($target->refresh()) + ['revoked_tokens' => $revoked];
        });
    }

    /** Any admin. Keeps the token of the current session, signs out every other one. */
    public function changeOwnPassword(Admin $admin, string $current, string $new, ?int $keepTokenId): array
    {
        if (! Hash::check($current, $admin->password)) {
            throw AppError::admin('current_password_incorrect', 422, 'current_password');
        }
        if (Hash::check($new, $admin->password)) {
            throw AppError::admin('password_unchanged', 422, 'new_password');
        }

        return DB::transaction(function () use ($admin, $new, $keepTokenId) {
            $admin->forceFill(['password' => Hash::make($new)])->save();

            $revoked = $admin->tokens()->when($keepTokenId, fn ($q, $id) => $q->whereKeyNot($id))->delete();

            $this->audit->log($admin, 'admin.password_changed', 'admin', $admin->id, ['revoked_tokens' => $revoked]);

            return ['message' => trans('admin.password_changed', [], 'ar'), 'revoked_tokens' => $revoked];
        });
    }

    public function present(Admin $admin): array
    {
        return [
            'id' => $admin->id,
            'full_name' => $admin->full_name,
            'email' => $admin->email,
            'role' => $admin->role,
            'role_label' => trans("admin.roles.{$admin->role}", [], 'ar'),
            'role_description' => config("admin_permissions.role_descriptions.{$admin->role}"),
            'is_active' => (bool) $admin->is_active,
            'mfa_enabled' => (bool) $admin->mfa_enabled,
            'last_login_at' => $admin->last_login_at,
            'created_at' => $admin->created_at,
        ];
    }
}
