<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/** Logout, logout everywhere, and token lifetimes per guard. */
class SessionTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    /** [guard, login path, me path] */
    public static function guards(): array
    {
        return [
            'admin' => ['admin', '/api/admin/login', '/api/admin/me', '/api/admin'],
            'student' => ['student', '/api/student/login', '/api/student/me', '/api/student'],
            'patient' => ['patient', '/api/patient/login', '/api/patient/me', '/api/patient'],
        ];
    }

    private function user(string $guard): void
    {
        match ($guard) {
            'admin' => $this->makeAdmin('support', ['email' => 'u@test.local']),
            'student' => $this->makeStudent(attributes: ['email' => 'u@test.local', 'password' => bcrypt('secret123')]),
            'patient' => $this->makePatient(['email' => 'u@test.local', 'password' => bcrypt('secret123')]),
        };
    }

    private function login(string $path): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson($path, ['email' => 'u@test.local', 'password' => 'secret123'])->assertOk()->json('token');
    }

    private function me(string $path, string $token): int
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($path)->getStatusCode();
    }

    #[DataProvider('guards')]
    public function test_logout_revokes_only_the_current_token(string $guard, string $login, string $me, string $base): void
    {
        $this->user($guard);
        $phone = $this->login($login);
        $laptop = $this->login($login);

        $this->app['auth']->forgetGuards();
        $this->withToken($phone)->postJson("{$base}/logout")->assertOk()->assertJsonPath('revoked_tokens', 1);

        $this->assertSame(401, $this->me($me, $phone));
        $this->assertSame(200, $this->me($me, $laptop));
    }

    #[DataProvider('guards')]
    public function test_logout_all_revokes_every_token(string $guard, string $login, string $me, string $base): void
    {
        $this->user($guard);
        $tokens = [$this->login($login), $this->login($login), $this->login($login)];

        $this->app['auth']->forgetGuards();
        $this->withToken($tokens[0])->postJson("{$base}/logout-all")->assertOk()->assertJsonPath('revoked_tokens', 3);

        foreach ($tokens as $token) {
            $this->assertSame(401, $this->me($me, $token));
        }
        $this->assertSame(0, PersonalAccessToken::count());
    }

    #[DataProvider('guards')]
    public function test_tokens_expire(string $guard, string $login, string $me, string $base): void
    {
        $this->user($guard);
        $this->travelTo('2026-11-25 10:00:00');
        $token = $this->login($login);
        $ttl = $guard === 'admin' ? 12 * 60 : 30 * 24 * 60;

        $this->assertSame('2026-11-25 10:00:00', now()->toDateTimeString());
        $this->assertEquals(now()->addMinutes($ttl), PersonalAccessToken::sole()->expires_at);

        $this->travelTo(now()->addMinutes($ttl)->subSecond());
        $this->assertSame(200, $this->me($me, $token));

        $this->travel(2)->seconds();
        $this->assertSame(401, $this->me($me, $token));
    }

    public function test_lifetimes_come_from_config(): void
    {
        config(['security.tokens.app_ttl_minutes' => 5]);
        $this->user('patient');
        $token = $this->login('/api/patient/login');

        $this->travel(6)->minutes();
        $this->assertSame(401, $this->me('/api/patient/me', $token));
    }

    public function test_me_endpoints_return_only_the_users_own_safe_fields(): void
    {
        $this->user('student');
        $token = $this->login('/api/student/login');
        $body = $this->withToken($token)->getJson('/api/student/me')->assertOk()->assertJsonPath('email', 'u@test.local')->getContent();

        foreach (['password', 'device_id', 'failed_attempts', 'remember_token'] as $field) {
            $this->assertStringNotContainsString($field, $body);
        }
    }
}
