<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\Batch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/** Named rate limiters (config/security.php). Over a limit: unified 429 with retry_after. */
class ThrottleTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    private function assertThrottled($response): void
    {
        $response->assertStatus(429)
            ->assertJsonPath('code', 'too_many_requests')
            ->assertJsonStructure(['code', 'message', 'retry_after'])
            ->assertHeader('Retry-After');
        $this->assertGreaterThan(0, $response->json('retry_after'));
        $this->assertSame(['code', 'message', 'retry_after'], array_keys($response->json()));
    }

    public function test_registrations_per_ip_across_both_apps(): void
    {
        config(['security.rate_limits.register_per_ip_per_hour' => 2]);
        $u = $this->makeUniversity();
        $student = fn ($n) => ['full_name' => 'S', 'university_number' => "N{$n}", 'university_id' => $u->id, 'academic_year' => '5th', 'phone' => '0', 'email' => "s{$n}@test.local", 'password' => 'password1'];

        $this->postJson('/api/student/register', $student(1))->assertCreated();
        $this->postJson('/api/patient/register', ['full_name' => 'P', 'age' => 30, 'gender' => 'male', 'phone' => '0', 'email' => 'p@test.local', 'password' => 'password1', 'city' => 'C'])->assertCreated();
        $this->assertThrottled($this->postJson('/api/student/register', $student(2)));

        // Another IP is not affected.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->postJson('/api/student/register', $student(3))->assertCreated();

        $this->travel(61)->minutes();
        $this->postJson('/api/student/register', $student(4))->assertCreated();
    }

    public function test_authenticated_app_routes_per_user(): void
    {
        config(['security.rate_limits.app_per_user_per_minute' => 3]);
        $a = $this->makePatient();
        $b = $this->makePatient();

        Sanctum::actingAs($a, ['*'], 'patient');
        foreach (range(1, 3) as $i) {
            $this->getJson('/api/app/v1/patient/profile')->assertOk();
        }
        $this->assertThrottled($this->getJson('/api/app/v1/patient/profile'));

        Sanctum::actingAs($b, ['*'], 'patient');
        $this->getJson('/api/app/v1/patient/profile')->assertOk(); // per user, not global
    }

    public function test_uploads_per_user(): void
    {
        Storage::fake('documents');
        config(['security.rate_limits.uploads_per_user_per_10_minutes' => 2]);
        Sanctum::actingAs($this->makeStudent(attributes: ['eligibility_status' => 'rejected']), ['*'], 'student');
        $upload = fn () => $this->post('/api/app/v1/verification', ['document_type' => 'university_card', 'document' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json']);

        $upload()->assertCreated();
        $upload()->assertStatus(409); // pending already; still counts as an upload attempt
        $this->assertThrottled($upload());

        $this->travel(11)->minutes();
        $upload()->assertStatus(409);
    }

    public function test_signed_download_links_per_ip(): void
    {
        config(['security.rate_limits.signed_links_per_ip_per_minute' => 2]);
        $admin = $this->makeAdmin();
        $url = URL::temporarySignedRoute('admin.batches.download', now()->addMinutes(5), ['batch' => 999999, 'admin' => $admin->id], absolute: false);

        $this->get($url)->assertStatus(404);
        $this->get($url)->assertStatus(404);
        $this->assertThrottled($this->getJson($url));
    }

    public function test_password_change_per_user(): void
    {
        config(['security.rate_limits.password_change_per_user_per_15_minutes' => 2]);
        $this->actingAsAdmin();

        foreach (range(1, 2) as $i) {
            $this->postJson('/api/admin/me/password', ['current_password' => 'wrong', 'new_password' => 'another-long-password'])->assertStatus(422);
        }
        $this->assertThrottled($this->postJson('/api/admin/me/password', ['current_password' => 'secret123', 'new_password' => 'another-long-password']));
    }

    public function test_admin_routes_per_user(): void
    {
        config(['security.rate_limits.admin_per_user_per_minute' => 2]);
        $this->actingAsAdmin('support');
        $this->getJson('/api/admin/me')->assertOk();
        $this->getJson('/api/admin/me')->assertOk();
        $this->assertThrottled($this->getJson('/api/admin/universities'));
    }
}
