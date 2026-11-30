<?php

namespace Tests\Feature\Admin\Mfa;

use App\Models\Admin;
use App\Models\AdminMfaRecoveryCode;
use App\Models\AuditLog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Admin MFA in ENFORCED mode (docs/mfa.md). */
class MfaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.mfa_enforced' => true]);
        $this->travelTo('2026-11-25 10:00:10'); // 10 s into a 30-second step
    }

    private function code(string $secret, int $offset = 0): string
    {
        $step = intdiv(now()->getTimestamp(), 30) + $offset;

        return app(Google2FA::class)->oathTotp($secret, $step);
    }

    private function admin(string $role = 'super_admin', string $email = 'boss@test.local'): Admin
    {
        return $this->makeAdmin($role, ['email' => $email, 'password' => Hash::make('a-long-password-1')]);
    }

    private function send(string $uri, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();

        return ($token ? $this->withToken($token) : $this->withoutToken())->postJson($uri, $body);
    }

    private function fetch(string $uri, string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($uri);
    }

    private function login(string $email = 'boss@test.local')
    {
        return $this->send('/api/admin/login', ['email' => $email, 'password' => 'a-long-password-1']);
    }

    /** Full enrolment; returns [secret, recovery codes, full token]. */
    private function enrol(string $email = 'boss@test.local'): array
    {
        $restricted = $this->login($email)->json('token');
        $secret = $this->send('/api/admin/mfa/setup', [], $restricted)->json('secret');
        $confirm = $this->send('/api/admin/mfa/confirm', ['code' => $this->code($secret)], $restricted)->assertOk();
        $this->travel(30)->seconds(); // next step, so later tests don't collide with the confirm code

        return [$secret, $confirm->json('recovery_codes'), $confirm->json('token')];
    }

    private function challenge(string $email = 'boss@test.local'): string
    {
        return $this->login($email)->assertOk()->assertJsonPath('mfa_required', true)->assertJsonMissingPath('token')->json('challenge');
    }

    // ---- enrolment and the restricted token ------------------------------------------------

    public function test_an_enforced_admin_without_mfa_gets_a_setup_only_token(): void
    {
        $this->admin();
        $login = $this->login()->assertOk()->assertJsonPath('mfa_setup_required', true)->assertJsonPath('permissions', []);
        $token = $login->json('token');

        $this->assertSame(['mfa:setup'], PersonalAccessToken::sole()->abilities);
        foreach (['/api/admin/me', '/api/admin/universities', '/api/admin/dashboard'] as $uri) {
            $this->fetch($uri, $token)->assertStatus(403)->assertJsonPath('code', 'mfa_required');
        }
        $this->send('/api/admin/universities', ['name' => 'X', 'city' => 'Y', 'prefix' => 'XY'], $token)->assertStatus(403)->assertJsonPath('code', 'mfa_required');

        $setup = $this->send('/api/admin/mfa/setup', [], $token)->assertOk();
        $secret = $setup->json('secret');
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertStringStartsWith('otpauth://totp/', $setup->json('otpauth_uri'));
        $this->assertStringContainsString("secret={$secret}", $setup->json('otpauth_uri'));

        // Encrypted at rest.
        $raw = DB::table('admins')->value('mfa_secret');
        $this->assertNotSame($secret, $raw);
        $this->assertStringNotContainsString($secret, $raw);
        $this->assertSame($secret, Admin::sole()->mfa_secret);

        $this->send('/api/admin/logout', [], $token)->assertOk(); // signing out is allowed
    }

    public function test_confirm_enables_mfa_and_returns_recovery_codes_once(): void
    {
        $this->admin();
        $restricted = $this->login()->json('token');
        $secret = $this->send('/api/admin/mfa/setup', [], $restricted)->json('secret');

        $this->send('/api/admin/mfa/confirm', ['code' => '000000'], $restricted)->assertStatus(422)->assertJsonPath('code', 'mfa_code_invalid');
        $confirm = $this->send('/api/admin/mfa/confirm', ['code' => $this->code($secret)], $restricted)->assertOk()->assertJsonPath('mfa_enabled', true);

        $codes = $confirm->json('recovery_codes');
        $this->assertCount(10, $codes);
        $this->assertCount(10, array_unique($codes));
        foreach ($codes as $c) {
            $this->assertMatchesRegularExpression('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/', $c);
        }
        $stored = AdminMfaRecoveryCode::pluck('code_hash')->implode(',');
        foreach ($codes as $c) {
            $this->assertStringNotContainsString(str_replace('-', '', $c), $stored, 'only hashes are stored');
        }

        // The restricted token is gone; the new one is a full session.
        $this->fetch('/api/admin/me', $restricted)->assertStatus(401);
        $this->fetch('/api/admin/me', $confirm->json('token'))->assertOk()->assertJsonPath('mfa_required', true);
        $this->assertTrue(Admin::sole()->mfa_enabled);
        $this->assertSame(1, AuditLog::where('action', 'admin.mfa_enabled')->count());
        $this->assertStringNotContainsString($codes[0], AuditLog::sole()->toJson());

        $this->send('/api/admin/mfa/setup', [], $confirm->json('token'))->assertStatus(409)->assertJsonPath('code', 'mfa_already_enabled');
    }

    public function test_a_full_token_of_an_enforced_admin_without_mfa_is_blocked(): void
    {
        $admin = $this->admin();
        $token = $admin->createToken('issued before enforcement')->plainTextToken;

        $this->fetch('/api/admin/me', $token)->assertStatus(403)->assertJsonPath('code', 'mfa_required');
    }

    // ---- the two-step login ------------------------------------------------------------------

    public function test_login_with_mfa_is_two_steps_and_the_challenge_is_single_use(): void
    {
        $this->admin();
        [$secret] = $this->enrol();
        $tokensBefore = PersonalAccessToken::count();

        $challenge = $this->challenge();
        $this->assertSame($tokensBefore, PersonalAccessToken::count(), 'the password step issues no token');

        $done = $this->send('/api/admin/login/mfa', ['challenge' => $challenge, 'code' => $this->code($secret)])->assertOk();
        $this->fetch('/api/admin/me', $done->json('token'))->assertOk();
        $this->assertNotNull(Admin::sole()->last_login_at);

        $this->travel(30)->seconds();
        $this->send('/api/admin/login/mfa', ['challenge' => $challenge, 'code' => $this->code($secret)])
            ->assertStatus(401)->assertJsonPath('code', 'mfa_challenge_invalid');
    }

    public function test_a_code_can_be_used_only_once(): void
    {
        $this->admin();
        [$secret] = $this->enrol();
        $code = $this->code($secret);

        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $code])->assertOk();
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $code])
            ->assertStatus(401)->assertJsonPath('code', 'mfa_code_invalid');

        // An older step is refused too, even inside the window; the next one works.
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret, -1)])->assertStatus(401);
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret, 1)])->assertOk();
    }

    public function test_the_window_is_one_step_either_side(): void
    {
        $this->admin();
        [$secret] = $this->enrol();

        // enrol() used step S and moved to S+1; move to S+3 so S+2 is unused and inside the window.
        $this->travel(60)->seconds();
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret, 2)])->assertStatus(401);
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret, -1)])->assertOk();
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret, 1)])->assertOk();
        $this->travel(150)->seconds(); // last used = S+4, now = S+8: S+6 is unused but two steps old
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret, -2)])->assertStatus(401);
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret)])->assertOk();
    }

    public function test_an_expired_challenge_is_refused(): void
    {
        $this->admin();
        [$secret] = $this->enrol();
        $challenge = $this->challenge();

        $this->travel(301)->seconds();
        $this->send('/api/admin/login/mfa', ['challenge' => $challenge, 'code' => $this->code($secret)])
            ->assertStatus(401)->assertJsonPath('code', 'mfa_challenge_invalid');
        $this->send('/api/admin/login/mfa', ['challenge' => 'made-up', 'code' => '123456'])->assertStatus(401)->assertJsonPath('code', 'mfa_challenge_invalid');
    }

    public function test_five_wrong_codes_lock_the_challenge(): void
    {
        config(['security.login.max_per_email_ip' => 100, 'security.login.max_per_ip' => 100]);
        $this->admin();
        [$secret] = $this->enrol();
        $challenge = $this->challenge();

        foreach ([4, 3, 2, 1, 0] as $left) {
            $this->send('/api/admin/login/mfa', ['challenge' => $challenge, 'code' => '000000'])
                ->assertStatus(401)->assertJsonPath('code', 'mfa_code_invalid')->assertJsonPath('attempts_left', $left);
        }
        $this->send('/api/admin/login/mfa', ['challenge' => $challenge, 'code' => $this->code($secret)])
            ->assertStatus(401)->assertJsonPath('code', 'mfa_challenge_locked');

        // A fresh login gives a fresh challenge.
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret)])->assertOk();
    }

    public function test_wrong_codes_count_in_the_login_throttle(): void
    {
        $this->admin();
        [$secret] = $this->enrol();
        $challenge = $this->challenge();

        foreach (range(1, 5) as $i) {
            $this->send('/api/admin/login/mfa', ['challenge' => $challenge, 'code' => '000000'])->assertStatus(401);
        }
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'code' => $this->code($secret)])
            ->assertStatus(429)->assertJsonPath('code', 'too_many_attempts');
    }

    // ---- recovery codes ---------------------------------------------------------------------

    public function test_recovery_codes_work_once(): void
    {
        $this->admin();
        [, $codes] = $this->enrol();

        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'recovery_code' => strtolower(str_replace('-', '', $codes[0]))])->assertOk();
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'recovery_code' => $codes[0]])
            ->assertStatus(401)->assertJsonPath('code', 'mfa_code_invalid');
        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge(), 'recovery_code' => $codes[1]])->assertOk();

        $this->assertSame(2, AdminMfaRecoveryCode::whereNotNull('used_at')->count());
        $this->assertSame(8, AuditLog::where('action', 'admin.mfa_recovery_code_used')->latest('id')->first()->payload['remaining']);
    }

    public function test_another_admins_recovery_code_is_useless(): void
    {
        $this->admin();
        $this->admin('auditor', 'aud@test.local');
        [, $bossCodes] = $this->enrol();
        $this->enrol('aud@test.local');

        $this->send('/api/admin/login/mfa', ['challenge' => $this->challenge('aud@test.local'), 'recovery_code' => $bossCodes[0]])->assertStatus(401);
    }

    // ---- roles, reset, disable -------------------------------------------------------------

    public function test_support_is_optional_and_may_disable_but_enforced_roles_may_not(): void
    {
        $this->admin('support', 'sup@test.local');
        $token = $this->login('sup@test.local')->assertOk()->assertJsonMissingPath('mfa_setup_required')->json('token');
        $this->fetch('/api/admin/me', $token)->assertOk()->assertJsonPath('mfa_required', false);

        // Voluntary enrolment, then switching it off with a valid code.
        $secret = $this->send('/api/admin/mfa/setup', [], $token)->json('secret');
        $full = $this->send('/api/admin/mfa/confirm', ['code' => $this->code($secret)], $token)->json('token');
        $this->travel(30)->seconds();
        $this->app['auth']->forgetGuards();
        $this->withToken($full)->deleteJson('/api/admin/mfa', ['code' => '000000'])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->withToken($full)->deleteJson('/api/admin/mfa', ['code' => $this->code($secret)])->assertOk();
        $this->assertFalse(Admin::where('email', 'sup@test.local')->value('mfa_enabled'));

        $this->admin();
        [$bossSecret, , $bossToken] = $this->enrol();
        $this->app['auth']->forgetGuards();
        $this->withToken($bossToken)->deleteJson('/api/admin/mfa', ['code' => $this->code($bossSecret)])->assertStatus(403)->assertJsonPath('code', 'mfa_enforced');
    }

    public function test_a_super_admin_resets_another_admins_mfa(): void
    {
        $this->admin();
        $auditor = $this->admin('auditor', 'aud@test.local');
        [, , $bossToken] = $this->enrol();
        [, , $auditorToken] = $this->enrol('aud@test.local');

        $this->send("/api/admin/admins/{$auditor->id}/mfa/reset", [], $bossToken)->assertStatus(422)->assertJsonPath('field', 'reason');
        $this->send("/api/admin/admins/{$auditor->id}/mfa/reset", ['reason' => 'Lost phone, ticket 88'], $bossToken)
            ->assertOk()->assertJsonPath('mfa_enabled', false)->assertJsonPath('revoked_tokens', 1);

        $this->fetch('/api/admin/me', $auditorToken)->assertStatus(401);
        $this->assertSame(0, AdminMfaRecoveryCode::where('admin_id', $auditor->id)->count());
        $log = AuditLog::where('action', 'admin.mfa_reset')->sole();
        $this->assertSame('Lost phone, ticket 88', $log->reason);
        $this->assertSame($auditor->id, (int) $log->entity_id);

        // Next login: set up again.
        $this->login('aud@test.local')->assertJsonPath('mfa_setup_required', true);

        // Not yourself, and not as a non-super-admin.
        $boss = Admin::where('email', 'boss@test.local')->first();
        $this->send("/api/admin/admins/{$boss->id}/mfa/reset", ['reason' => 'Myself please'], $bossToken)->assertStatus(403)->assertJsonPath('code', 'cannot_reset_own_mfa');
    }

    public function test_deactivated_admins_cant_finish_a_challenge(): void
    {
        $admin = $this->admin();
        [$secret] = $this->enrol();
        $challenge = $this->challenge();
        $admin->forceFill(['is_active' => false])->save();

        $this->send('/api/admin/login/mfa', ['challenge' => $challenge, 'code' => $this->code($secret)])->assertStatus(401);
    }

    public function test_with_enforcement_off_admins_log_in_with_a_password_only_unless_they_enabled_mfa(): void
    {
        config(['admin.mfa_enforced' => false]);
        $this->admin();
        $token = $this->login()->assertOk()->assertJsonMissingPath('mfa_setup_required')->json('token');
        $this->fetch('/api/admin/dashboard', $token)->assertOk();

        $secret = $this->send('/api/admin/mfa/setup', [], $token)->json('secret');
        $this->send('/api/admin/mfa/confirm', ['code' => $this->code($secret)], $token)->assertOk();
        $this->challenge();
    }

    public function test_the_first_super_admin_from_env_must_set_up_mfa_on_first_login(): void
    {
        $this->app['env'] = 'production';
        config(['seed.first_admin' => ['email' => 'owner@clinic.example', 'password' => 'correct-horse-battery', 'name' => 'Owner']]);
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

        $this->send('/api/admin/login', ['email' => 'owner@clinic.example', 'password' => 'correct-horse-battery'])
            ->assertOk()->assertJsonPath('mfa_setup_required', true);
    }
}
