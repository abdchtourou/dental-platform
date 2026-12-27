<?php

namespace Tests\Feature\App;

use App\Models\MedicalCondition;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

class PatientProfileTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Diabetes', 'Hypertension', 'Heart disease'] as $name) {
            MedicalCondition::create(['name' => $name]);
        }
        $this->patient = $this->makePatient(['full_name' => 'Huda', 'email' => 'huda@test.local', 'other_conditions_note' => 'old note']);
        Sanctum::actingAs($this->patient, ['*'], 'patient');
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Huda Saleh', 'age' => 46, 'gender' => 'female', 'phone' => '0988000333',
            'city' => 'Homs', 'condition_ids' => [1, 3],
        ], $overrides);
    }

    public function test_medical_conditions_list(): void
    {
        $this->getJson('/api/app/v1/patient/medical-conditions')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => 1, 'name' => 'Diabetes'], ['id' => 2, 'name' => 'Hypertension'], ['id' => 3, 'name' => 'Heart disease'],
            ]]);
    }

    public function test_a_new_patient_has_not_completed_the_medical_profile(): void
    {
        $this->getJson('/api/app/v1/patient/profile')
            ->assertOk()
            ->assertJsonPath('full_name', 'Huda')
            ->assertJsonPath('conditions', [])
            ->assertJsonPath('medical_profile_completed', false)
            ->assertJsonMissingPath('password');
    }

    public function test_submitting_the_form_completes_the_medical_profile(): void
    {
        $this->putJson('/api/app/v1/patient/profile', $this->form())
            ->assertOk()
            ->assertJsonPath('full_name', 'Huda Saleh')
            ->assertJsonPath('city', 'Homs')
            ->assertJsonPath('conditions', [['id' => 1, 'name' => 'Diabetes'], ['id' => 3, 'name' => 'Heart disease']])
            ->assertJsonPath('medical_profile_completed', true)
            ->assertJsonPath('other_conditions_note', 'old note'); // absent key: unchanged

        $completedAt = $this->patient->fresh()->medical_profile_completed_at;
        $this->assertNotNull($completedAt);

        // Later edits keep the first completion time; the condition list is replaced.
        $this->travel(1)->hours();
        $this->putJson('/api/app/v1/patient/profile', $this->form(['condition_ids' => [2], 'other_conditions_note' => null]))
            ->assertOk()
            ->assertJsonPath('conditions', [['id' => 2, 'name' => 'Hypertension']])
            ->assertJsonPath('other_conditions_note', null);
        $this->assertEquals($completedAt, $this->patient->fresh()->medical_profile_completed_at);
    }

    public function test_an_empty_list_means_no_conditions_and_still_completes(): void
    {
        $this->patient->medicalConditions()->sync([1]);

        $this->putJson('/api/app/v1/patient/profile', $this->form(['condition_ids' => []]))
            ->assertOk()->assertJsonPath('conditions', [])->assertJsonPath('medical_profile_completed', true);
    }

    public static function invalidForms(): array
    {
        return [
            'condition_ids missing' => [['condition_ids' => '__unset'], 'condition_ids'],
            'unknown condition' => [['condition_ids' => [1, 999]], 'condition_ids.1'],
            'duplicate condition' => [['condition_ids' => [1, 1]], 'condition_ids.0'],
            'age 0' => [['age' => 0], 'age'],
            'age 121' => [['age' => 121], 'age'],
            'bad gender' => [['gender' => 'x'], 'gender'],
            'missing name' => [['full_name' => '__unset'], 'full_name'],
            'missing city' => [['city' => '__unset'], 'city'],
        ];
    }

    #[DataProvider('invalidForms')]
    public function test_validation(array $overrides, string $field): void
    {
        $form = $this->form($overrides);
        $form = array_filter($form, fn ($v) => $v !== '__unset');

        $this->putJson('/api/app/v1/patient/profile', $form)->assertStatus(422)->assertJsonPath('field', $field);
        $this->assertNull($this->patient->fresh()->medical_profile_completed_at);
    }

    public function test_email_and_password_are_not_editable_here(): void
    {
        $hash = $this->patient->password;

        $this->putJson('/api/app/v1/patient/profile', $this->form(['email' => 'evil@test.local', 'password' => 'newpassword1']))->assertOk();

        $this->assertSame('huda@test.local', $this->patient->fresh()->email);
        $this->assertSame($hash, $this->patient->fresh()->password);
    }

    public static function patientRoutes(): array
    {
        return [
            ['GET', '/api/app/v1/patient/medical-conditions'],
            ['GET', '/api/app/v1/patient/profile'],
            ['PUT', '/api/app/v1/patient/profile'],
            ['GET', '/api/app/v1/patient/filters'],
            ['GET', '/api/app/v1/patient/doctors'],
            ['GET', '/api/app/v1/patient/doctors/1'],
            ['GET', '/api/app/v1/patient/bookings'],
            ['POST', '/api/app/v1/patient/bookings'],
            ['GET', '/api/app/v1/patient/bookings/1'],
            ['POST', '/api/app/v1/patient/bookings/1/cancel'],
            ['POST', '/api/app/v1/patient/bookings/1/report'],
        ];
    }

    #[DataProvider('patientRoutes')]
    public function test_patient_routes_refuse_guests_students_and_admins(string $method, string $uri): void
    {
        $this->app['auth']->forgetGuards();
        $this->json($method, $uri)->assertStatus(401);

        Sanctum::actingAs($this->makeStudent(), ['*'], 'student');
        $this->json($method, $uri)->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin();
        $this->json($method, $uri)->assertStatus(401);
    }

    public function test_patient_login_and_register_still_work_and_the_token_reaches_the_profile(): void
    {
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/patient/register', [
            'full_name' => 'New', 'age' => 30, 'gender' => 'male', 'phone' => '0911', 'email' => 'new@test.local',
            'password' => 'password1', 'city' => 'Damascus', 'heard_from' => 'friend',
        ])->assertCreated()->json('token');
        $this->assertDatabaseHas('patients', ['email' => 'new@test.local', 'heard_from' => 'friend']);

        $this->withToken($token)->getJson('/api/app/v1/patient/profile')->assertOk()->assertJsonPath('email', 'new@test.local');
        $this->withToken($token)->getJson('/api/app/v1/subscriptions')->assertStatus(401);
    }
}
