<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    // ---- list / create --------------------------------------------------------------

    public function test_list_shows_role_description_and_never_passwords(): void
    {
        $sa = $this->actingAsAdmin();
        $this->makeAdmin('support', ['full_name' => 'Rana']);

        $response = $this->getJson('/api/admin/admins')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $sa->id)
            ->assertJsonPath('data.1.role', 'support')
            ->assertJsonPath('data.1.role_description', config('admin_permissions.role_descriptions.support'))
            ->assertJsonPath('data.1.is_active', true)
            ->assertJsonStructure(['data' => [['id', 'full_name', 'email', 'role', 'role_description', 'is_active', 'last_login_at']]]);

        $this->assertStringNotContainsString('password', $response->getContent());
        $this->getJson('/api/admin/admins?role=support')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/admins?q=Rana')->assertJsonPath('meta.total', 1);
    }

    public function test_create_hashes_password_and_audits_without_it(): void
    {
        $sa = $this->actingAsAdmin();

        $response = $this->postJson('/api/admin/admins', [
            'full_name' => 'Nour', 'email' => 'nour@test.local', 'role' => 'auditor', 'password' => 'twelve-chars-ok',
        ])->assertCreated()
            ->assertJsonPath('email', 'nour@test.local')
            ->assertJsonPath('role', 'auditor')
            ->assertJsonPath('is_active', true);

        $this->assertStringNotContainsString('twelve-chars-ok', $response->getContent());
        $this->assertStringNotContainsString('password', $response->getContent());

        $admin = Admin::where('email', 'nour@test.local')->sole();
        $this->assertTrue(Hash::check('twelve-chars-ok', $admin->password));

        $log = AuditLog::where('action', 'admin.created')->sole();
        $this->assertSame($sa->id, $log->actor_id);
        $this->assertStringNotContainsString('twelve-chars-ok', json_encode($log->payload));

        // The new admin can log in.
        $this->postJson('/api/admin/login', ['email' => 'nour@test.local', 'password' => 'twelve-chars-ok'])->assertOk();
    }

    public static function badCreates(): array
    {
        return [
            'short password' => [['password' => 'elevenchars'], 'password'],
            'bad role' => [['role' => 'owner'], 'role'],
            'bad email' => [['email' => 'nope'], 'email'],
            'missing name' => [['full_name' => null], 'full_name'],
        ];
    }

    #[DataProvider('badCreates')]
    public function test_create_validation(array $override, string $field): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/admin/admins', $override + [
            'full_name' => 'Nour', 'email' => 'nour@test.local', 'role' => 'auditor', 'password' => 'twelve-chars-ok',
        ])->assertStatus(422)->assertJsonPath('field', $field);
    }

    public function test_email_must_be_unique(): void
    {
        $this->actingAsAdmin();
        $this->makeAdmin('support', ['email' => 'taken@test.local']);

        $this->postJson('/api/admin/admins', ['full_name' => 'X', 'email' => 'taken@test.local', 'role' => 'support', 'password' => 'twelve-chars-ok'])
            ->assertStatus(422)->assertJsonPath('field', 'email');
    }

    // ---- update ----------------------------------------------------------------------

    public function test_update_role_name_and_audit_diff(): void
    {
        $sa = $this->actingAsAdmin();
        $target = $this->makeAdmin('support', ['full_name' => 'Rana']);

        $this->patchJson("/api/admin/admins/{$target->id}", ['role' => 'auditor', 'full_name' => 'Rana K.'])
            ->assertOk()->assertJsonPath('role', 'auditor')->assertJsonPath('full_name', 'Rana K.');

        $log = AuditLog::where('action', 'admin.updated')->sole();
        $this->assertSame($sa->id, $log->actor_id);
        $this->assertEquals(['role' => 'support', 'full_name' => 'Rana'], $log->payload['before']); // key order irrelevant
        $this->assertEquals(['role' => 'auditor', 'full_name' => 'Rana K.'], $log->payload['after']);
    }

    public function test_deactivation_revokes_all_tokens_and_blocks_login(): void
    {
        $this->actingAsAdmin();
        $target = $this->makeAdmin('auditor', ['email' => 'aud@test.local']);
        $token = $this->postJson('/api/admin/login', ['email' => 'aud@test.local', 'password' => 'secret123'])->json('token');
        $target->createToken('other-device');
        $this->assertSame(2, $target->tokens()->count());

        $this->patchJson("/api/admin/admins/{$target->id}", ['is_active' => false])
            ->assertOk()->assertJsonPath('is_active', false)->assertJsonPath('revoked_tokens', 2);

        $this->assertSame(0, $target->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/admin/me')->assertStatus(401);
        $this->postJson('/api/admin/login', ['email' => 'aud@test.local', 'password' => 'secret123'])->assertStatus(403);
    }

    public function test_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $sa = $this->actingAsAdmin();
        $this->makeAdmin('super_admin'); // not the last one: the self rule applies on its own

        $this->patchJson("/api/admin/admins/{$sa->id}", ['role' => 'auditor'])
            ->assertStatus(403)->assertJsonPath('code', 'cannot_change_own_access');
        $this->patchJson("/api/admin/admins/{$sa->id}", ['is_active' => false])
            ->assertStatus(403)->assertJsonPath('code', 'cannot_change_own_access');

        // Renaming yourself is fine.
        $this->patchJson("/api/admin/admins/{$sa->id}", ['full_name' => 'Me'])->assertOk();
        $this->assertSame('super_admin', $sa->fresh()->role);
    }

    public function test_last_active_super_admin_is_protected_in_the_demotion_race(): void
    {
        $a = $this->makeAdmin('super_admin');
        $b = $this->makeAdmin('super_admin');
        $inactive = $this->makeAdmin('super_admin', ['is_active' => false]); // does not count
        $bAsSeenByItsOwnRequest = clone $b; // B's request was authenticated before A's change committed

        // A demotes B: fine, A remains.
        $this->actingAs($a, 'admin');
        $this->patchJson("/api/admin/admins/{$b->id}", ['role' => 'auditor'])->assertOk();

        // B's in-flight request (still "super admin" in memory) now tries to remove A.
        $this->actingAs($bAsSeenByItsOwnRequest, 'admin');
        $this->patchJson("/api/admin/admins/{$a->id}", ['role' => 'auditor'])
            ->assertStatus(409)->assertJsonPath('code', 'last_super_admin');
        $this->patchJson("/api/admin/admins/{$a->id}", ['is_active' => false])
            ->assertStatus(409)->assertJsonPath('code', 'last_super_admin');

        $this->assertSame('super_admin', $a->fresh()->role);
        $this->assertTrue($a->fresh()->is_active);
        $this->assertSame(1, Admin::where('role', 'super_admin')->where('is_active', true)->count());
        $this->assertSame(1, AuditLog::where('action', 'admin.updated')->count(), 'refused changes are not audited');
        $this->assertFalse($inactive->fresh()->is_active);
    }

    public function test_reactivating_or_promoting_lifts_the_protection(): void
    {
        $a = $this->makeAdmin('super_admin');
        $b = $this->makeAdmin('auditor');

        $this->actingAs($a, 'admin');
        $this->patchJson("/api/admin/admins/{$b->id}", ['role' => 'super_admin'])->assertOk();

        // With two active super admins, B may now demote A.
        $this->actingAs($b->fresh(), 'admin');
        $this->patchJson("/api/admin/admins/{$a->id}", ['role' => 'support'])->assertOk();
        $this->assertSame('support', $a->fresh()->role);
    }

    // ---- own password ------------------------------------------------------------------

    public function test_change_own_password_keeps_current_session_and_revokes_others(): void
    {
        $admin = $this->makeAdmin('support', ['email' => 'sup@test.local']);
        $current = $this->postJson('/api/admin/login', ['email' => 'sup@test.local', 'password' => 'secret123'])->json('token');
        $other = $this->postJson('/api/admin/login', ['email' => 'sup@test.local', 'password' => 'secret123'])->json('token');

        $this->withToken($current)->postJson('/api/admin/me/password', ['current_password' => 'secret123', 'new_password' => 'a-new-long-password'])
            ->assertOk()->assertJsonPath('revoked_tokens', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson('/api/admin/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/admin/me')->assertStatus(401);

        $this->postJson('/api/admin/login', ['email' => 'sup@test.local', 'password' => 'secret123'])->assertStatus(401);
        $this->postJson('/api/admin/login', ['email' => 'sup@test.local', 'password' => 'a-new-long-password'])->assertOk();

        $this->assertSame(1, AuditLog::where('action', 'admin.password_changed')->where('actor_id', $admin->id)->count());
    }

    public function test_change_own_password_validation(): void
    {
        $this->actingAsAdmin('auditor');

        $this->postJson('/api/admin/me/password', ['current_password' => 'wrong', 'new_password' => 'a-new-long-password'])
            ->assertStatus(422)->assertJsonPath('code', 'current_password_incorrect')->assertJsonPath('field', 'current_password');
        $this->postJson('/api/admin/me/password', ['current_password' => 'secret123', 'new_password' => 'short'])
            ->assertStatus(422)->assertJsonPath('field', 'new_password');

        $admin = $this->actingAsAdmin('auditor', ['password' => Hash::make('a-long-password-1')]);
        $this->postJson('/api/admin/me/password', ['current_password' => 'a-long-password-1', 'new_password' => 'a-long-password-1'])
            ->assertStatus(422)->assertJsonPath('code', 'password_unchanged');
        $this->assertTrue(Hash::check('a-long-password-1', $admin->fresh()->password));
    }

    // ---- roles -----------------------------------------------------------------------

    public static function nonSuper(): array
    {
        return [['auditor'], ['support']];
    }

    #[DataProvider('nonSuper')]
    public function test_only_super_admin_manages_panel_users(string $role): void
    {
        $target = $this->makeAdmin('support');
        $this->actingAsAdmin($role);

        $this->getJson('/api/admin/admins')->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->postJson('/api/admin/admins', ['full_name' => 'X', 'email' => 'x@test.local', 'role' => 'super_admin', 'password' => 'twelve-chars-ok'])
            ->assertStatus(403);
        $this->patchJson("/api/admin/admins/{$target->id}", ['role' => 'super_admin'])->assertStatus(403);

        $this->assertSame('support', $target->fresh()->role);
        $this->assertDatabaseMissing('admins', ['email' => 'x@test.local']);
    }
}
