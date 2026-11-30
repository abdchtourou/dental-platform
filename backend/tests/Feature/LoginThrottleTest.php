<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    public static function guards(): array
    {
        return ['admin' => ['admin'], 'student' => ['student'], 'patient' => ['patient']];
    }

    /** Creates an account for the guard with password "secret123" and returns its login URL. */
    private function account(string $guard, string $email): string
    {
        match ($guard) {
            'admin' => $this->makeAdmin('support', ['email' => $email]),
            'student' => Student::forceCreate([
                'full_name' => 'S', 'university_number' => uniqid(), 'university_id' => $this->makeUniversity()->id,
                'academic_year' => '5th', 'phone' => '0', 'email' => $email, 'password' => Hash::make('secret123'),
            ]),
            'patient' => Patient::forceCreate([
                'full_name' => 'P', 'age' => 30, 'gender' => 'male', 'phone' => '0', 'email' => $email,
                'password' => Hash::make('secret123'), 'city' => 'X',
            ]),
        };

        return "/api/{$guard}/login";
    }

    private function fromIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    #[DataProvider('guards')]
    public function test_five_failures_per_email_and_ip_then_429(string $guard): void
    {
        $url = $this->account($guard, "u@{$guard}.test");

        foreach (range(1, 5) as $i) {
            $this->fromIp('10.0.0.1')->postJson($url, ['email' => "u@{$guard}.test", 'password' => 'wrong'])->assertStatus(401);
        }

        // Even the right password is refused now.
        $response = $this->fromIp('10.0.0.1')->postJson($url, ['email' => "u@{$guard}.test", 'password' => 'secret123'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'too_many_attempts')
            ->assertJsonPath('retry_after', fn ($s) => is_int($s) && $s > 0 && $s <= 60);
        $this->assertSame((string) $response->json('retry_after'), $response->headers->get('Retry-After'));

        // Same email from another IP, and another email from the same IP, are not blocked.
        $this->fromIp('10.0.0.2')->postJson($url, ['email' => "u@{$guard}.test", 'password' => 'secret123'])->assertOk();

        // The window passes.
        $this->travel(61)->seconds();
        $this->fromIp('10.0.0.1')->postJson($url, ['email' => "u@{$guard}.test", 'password' => 'secret123'])->assertOk();
    }

    #[DataProvider('guards')]
    public function test_success_clears_the_email_ip_counter(string $guard): void
    {
        $url = $this->account($guard, "c@{$guard}.test");

        foreach (range(1, 4) as $i) {
            $this->fromIp('10.0.0.3')->postJson($url, ['email' => "c@{$guard}.test", 'password' => 'wrong'])->assertStatus(401);
        }
        $this->fromIp('10.0.0.3')->postJson($url, ['email' => "c@{$guard}.test", 'password' => 'secret123'])->assertOk();

        foreach (range(1, 4) as $i) { // four more: still under 5 because the counter was cleared
            $this->fromIp('10.0.0.3')->postJson($url, ['email' => "c@{$guard}.test", 'password' => 'wrong'])->assertStatus(401);
        }
        $this->fromIp('10.0.0.3')->postJson($url, ['email' => "c@{$guard}.test", 'password' => 'secret123'])->assertOk();
    }

    #[DataProvider('guards')]
    public function test_twenty_failures_per_ip_across_emails(string $guard): void
    {
        $url = $this->account($guard, "real@{$guard}.test");

        foreach (range(1, 20) as $i) { // 20 different emails, 1 failure each
            $this->fromIp('10.0.0.9')->postJson($url, ['email' => "guess{$i}@{$guard}.test", 'password' => 'x'])->assertStatus(401);
        }

        $this->fromIp('10.0.0.9')->postJson($url, ['email' => "real@{$guard}.test", 'password' => 'secret123'])
            ->assertStatus(429)->assertJsonPath('code', 'too_many_attempts');
        $this->fromIp('10.0.0.10')->postJson($url, ['email' => "real@{$guard}.test", 'password' => 'secret123'])->assertOk();
    }

    public function test_guards_are_counted_separately_and_validation_errors_do_not_count(): void
    {
        $this->account('admin', 'same@x.test');
        $this->account('student', 'same@x.test');

        foreach (range(1, 5) as $i) {
            $this->fromIp('10.0.1.1')->postJson('/api/admin/login', ['email' => 'same@x.test', 'password' => 'wrong'])->assertStatus(401);
        }
        $this->fromIp('10.0.1.1')->postJson('/api/admin/login', ['email' => 'same@x.test', 'password' => 'secret123'])->assertStatus(429);
        $this->fromIp('10.0.1.1')->postJson('/api/student/login', ['email' => 'same@x.test', 'password' => 'secret123'])->assertOk();

        foreach (range(1, 8) as $i) {
            $this->fromIp('10.0.1.2')->postJson('/api/patient/login', ['email' => 'not-an-email'])->assertStatus(422);
        }
        $this->account('patient', 'p@x.test');
        $this->fromIp('10.0.1.2')->postJson('/api/patient/login', ['email' => 'p@x.test', 'password' => 'secret123'])->assertOk();
    }

    public function test_limits_come_from_config(): void
    {
        config(['security.login.max_per_email_ip' => 2]);
        $url = $this->account('admin', 'cfg@x.test');

        $this->postJson($url, ['email' => 'cfg@x.test', 'password' => 'wrong'])->assertStatus(401);
        $this->postJson($url, ['email' => 'cfg@x.test', 'password' => 'wrong'])->assertStatus(401);
        $this->postJson($url, ['email' => 'cfg@x.test', 'password' => 'secret123'])->assertStatus(429);
    }
}
