<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_token_permissions_and_sets_last_login_at(): void
    {
        $admin = $this->makeAdmin('auditor', ['email' => 'aud@test.local']);
        $this->assertNull($admin->last_login_at);

        $this->postJson('/api/admin/login', ['email' => 'aud@test.local', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonStructure(['admin' => ['id', 'email', 'role'], 'token', 'permissions'])
            ->assertJsonMissingPath('admin.password')
            ->assertJsonPath('permissions', config('admin_permissions.roles.auditor'));

        $this->assertNotNull($admin->fresh()->last_login_at);
    }

    public function test_login_with_wrong_password_is_401_with_code(): void
    {
        $this->makeAdmin('super_admin', ['email' => 'sa@test.local']);

        $this->postJson('/api/admin/login', ['email' => 'sa@test.local', 'password' => 'wrong'])
            ->assertStatus(401)
            ->assertExactJson(['code' => 'invalid_credentials', 'message' => trans('app.invalid_credentials', [], 'ar')]);
    }

    public function test_inactive_admin_cannot_log_in(): void
    {
        $admin = $this->makeAdmin('super_admin', ['email' => 'off@test.local', 'is_active' => false]);

        $this->postJson('/api/admin/login', ['email' => 'off@test.local', 'password' => 'secret123'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'account_disabled');

        $this->assertNull($admin->fresh()->last_login_at);
        $this->assertSame(0, $admin->tokens()->count());
    }

    public function test_inactive_admin_with_existing_token_is_rejected_on_every_request(): void
    {
        $this->actingAsAdmin('super_admin', ['is_active' => false]);

        $this->getJson('/api/admin/me')->assertStatus(403)->assertJsonPath('code', 'account_disabled');
        $this->getJson('/api/admin/universities')->assertStatus(403)->assertJsonPath('code', 'account_disabled');
    }

    public function test_deactivated_admin_token_stops_working_end_to_end(): void
    {
        $admin = $this->makeAdmin('support', ['email' => 'sup@test.local']);
        $token = $this->postJson('/api/admin/login', ['email' => 'sup@test.local', 'password' => 'secret123'])->json('token');

        $this->withToken($token)->getJson('/api/admin/me')->assertOk();

        $admin->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/admin/me')->assertStatus(403);
    }

    public function test_me_returns_role_and_permissions(): void
    {
        foreach (['super_admin', 'auditor', 'support'] as $role) {
            $admin = $this->actingAsAdmin($role);

            $this->getJson('/api/admin/me')
                ->assertOk()
                ->assertJsonPath('admin.id', $admin->id)
                ->assertJsonPath('role', $role)
                ->assertJsonPath('permissions', config("admin_permissions.roles.{$role}"));
        }
    }

    public function test_unauthenticated_request_gets_unified_401(): void
    {
        $this->getJson('/api/admin/me')
            ->assertStatus(401)
            ->assertExactJson(['code' => 'unauthenticated', 'message' => trans('app.unauthenticated', [], 'ar')]);
    }

    public function test_student_token_cannot_reach_admin_routes(): void
    {
        $student = \App\Models\Student::forceCreate([
            'full_name' => 'S', 'university_number' => '1', 'university_id' => $this->makeUniversity()->id,
            'academic_year' => '5th', 'phone' => '0999', 'email' => 's@test.local',
            'password' => bcrypt('x'), 'eligibility_status' => 'pending',
        ]);
        $token = $student->createToken('t')->plainTextToken;

        $this->withToken($token)->getJson('/api/admin/me')->assertStatus(401);
    }

    public function test_student_and_patient_login_errors_keep_their_status(): void
    {
        $this->postJson('/api/student/login', ['email' => 'nobody@test.local', 'password' => 'x'])
            ->assertStatus(401)->assertJsonPath('code', 'invalid_credentials')->assertJsonPath('message', trans('app.invalid_credentials', [], 'ar'));

        $this->postJson('/api/patient/login', ['email' => 'nobody@test.local', 'password' => 'x'])
            ->assertStatus(401)->assertJsonPath('code', 'invalid_credentials')->assertJsonPath('message', trans('app.invalid_credentials', [], 'ar'));
    }
}
