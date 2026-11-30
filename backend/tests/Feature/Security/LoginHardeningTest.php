<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\Patient;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

class LoginHardeningTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    public static function logins(): array
    {
        return [['/api/admin/login', 'admin'], ['/api/student/login', 'student'], ['/api/patient/login', 'patient']];
    }

    private function account(string $guard, string $email): void
    {
        match ($guard) {
            'admin' => $this->makeAdmin('support', ['email' => $email]),
            'student' => $this->makeStudent(attributes: ['email' => $email, 'password' => bcrypt('secret123')]),
            'patient' => $this->makePatient(['email' => $email, 'password' => bcrypt('secret123')]),
        };
    }

    #[DataProvider('logins')]
    public function test_unknown_email_and_wrong_password_look_identical(string $path, string $guard): void
    {
        $this->account($guard, 'real@test.local');

        $unknown = $this->postJson($path, ['email' => 'nobody@test.local', 'password' => 'secret123']);
        $wrong = $this->postJson($path, ['email' => 'real@test.local', 'password' => 'wrong-password']);

        $this->assertSame([401, 401], [$unknown->getStatusCode(), $wrong->getStatusCode()]);
        $this->assertSame($unknown->getContent(), $wrong->getContent());
        $this->assertSame(array_keys($unknown->headers->all()), array_keys($wrong->headers->all()));
    }

    #[DataProvider('logins')]
    public function test_an_unknown_email_still_costs_a_password_hash_check(string $path, string $guard): void
    {
        Hash::shouldReceive('check')->once()->andReturnFalse();
        Hash::shouldReceive('make')->zeroOrMoreTimes()->andReturn(password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]));

        $this->postJson($path, ['email' => 'nobody@test.local', 'password' => 'secret123'])->assertStatus(401);
    }

    #[DataProvider('logins')]
    public function test_emails_are_case_and_space_insensitive_at_login(string $path, string $guard): void
    {
        $this->account($guard, 'sara@test.local');

        $this->postJson($path, ['email' => '  SARA@Test.Local ', 'password' => 'secret123'])->assertOk();
    }

    public function test_registration_normalizes_emails_and_uniqueness_ignores_case(): void
    {
        $u = $this->makeUniversity();
        $student = fn (string $email) => ['full_name' => 'S', 'university_number' => '1', 'university_id' => $u->id, 'academic_year' => '5th', 'phone' => '0', 'email' => $email, 'password' => 'password1'];

        $this->postJson('/api/student/register', $student(' Sara@Test.LOCAL '))->assertCreated()->assertJsonPath('student.email', 'sara@test.local');
        $this->postJson('/api/student/register', $student('SARA@test.local'))->assertStatus(422)->assertJsonPath('field', 'email');
        $this->assertSame(['sara@test.local'], Student::pluck('email')->all());

        $patient = fn (string $email) => ['full_name' => 'P', 'age' => 30, 'gender' => 'male', 'phone' => '0', 'email' => $email, 'password' => 'password1', 'city' => 'C'];
        $this->postJson('/api/patient/register', $patient('Huda@Test.Local'))->assertCreated();
        $this->postJson('/api/patient/register', $patient('huda@test.local'))->assertStatus(422)->assertJsonPath('field', 'email');
        $this->assertSame(['huda@test.local'], Patient::pluck('email')->all());

        $this->actingAsAdmin();
        $this->postJson('/api/admin/admins', ['full_name' => 'A', 'email' => 'New.Admin@Test.Local', 'role' => 'support', 'password' => 'a-long-password-1'])->assertCreated();
        $this->postJson('/api/admin/admins', ['full_name' => 'A', 'email' => 'new.admin@test.local', 'role' => 'support', 'password' => 'a-long-password-1'])->assertStatus(422);
        $this->assertSame(1, Admin::where('email', 'new.admin@test.local')->count());
    }

    public function test_password_rules(): void
    {
        $u = $this->makeUniversity();
        $student = fn (string $password, string $email = 's@test.local') => ['full_name' => 'S', 'university_number' => '1', 'university_id' => $u->id, 'academic_year' => '5th', 'phone' => '0', 'email' => $email, 'password' => $password];

        $this->postJson('/api/student/register', $student('short1'))->assertStatus(422)->assertJsonPath('field', 'password');
        $this->postJson('/api/student/register', $student('S@Test.local', 's@test.local'))->assertStatus(422)->assertJsonPath('field', 'password');
        $this->postJson('/api/patient/register', ['full_name' => 'P', 'age' => 30, 'gender' => 'male', 'phone' => '0', 'email' => 'p@test.local', 'password' => 'p@test.local', 'city' => 'C'])
            ->assertStatus(422)->assertJsonPath('field', 'password');

        $admin = $this->actingAsAdmin('super_admin', ['email' => 'boss@test.local']);
        $this->postJson('/api/admin/admins', ['full_name' => 'A', 'email' => 'a@test.local', 'role' => 'support', 'password' => 'elevenchars'])->assertStatus(422)->assertJsonPath('field', 'password');
        $this->postJson('/api/admin/admins', ['full_name' => 'A', 'email' => 'longer.address@test.local', 'role' => 'support', 'password' => 'Longer.Address@test.local'])->assertStatus(422)->assertJsonPath('field', 'password');
        $this->postJson('/api/admin/me/password', ['current_password' => 'secret123', 'new_password' => 'boss@test.local'])->assertStatus(422)->assertJsonPath('field', 'new_password');
        $this->postJson('/api/student/register', $student('password1'))->assertCreated();
    }
}
