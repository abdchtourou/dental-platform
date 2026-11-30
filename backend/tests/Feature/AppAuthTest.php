<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\Student;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_and_patient_models_are_authenticatable(): void
    {
        $this->assertInstanceOf(Authenticatable::class, new Student);
        $this->assertInstanceOf(Authenticatable::class, new Patient);
    }

    public function test_student_register_login_and_me_with_real_token(): void
    {
        $university = $this->makeUniversity();

        $this->postJson('/api/student/register', [
            'full_name' => 'Sara', 'university_number' => '2020-1', 'university_id' => $university->id,
            'academic_year' => '5th', 'phone' => '0999000000', 'email' => 'sara@test.local', 'password' => 'password1',
        ])->assertCreated();

        $token = $this->postJson('/api/student/login', ['email' => 'sara@test.local', 'password' => 'password1'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/student/me')
            ->assertOk()
            ->assertJsonPath('email', 'sara@test.local')
            ->assertJsonMissingPath('password');
    }

    public function test_patient_register_login_and_me_with_real_token(): void
    {
        $this->postJson('/api/patient/register', [
            'full_name' => 'Omar', 'age' => 30, 'gender' => 'male', 'phone' => '0988000000',
            'email' => 'omar@test.local', 'password' => 'password1', 'city' => 'Damascus',
        ])->assertCreated();

        $token = $this->postJson('/api/patient/login', ['email' => 'omar@test.local', 'password' => 'password1'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/patient/me')
            ->assertOk()
            ->assertJsonPath('email', 'omar@test.local')
            ->assertJsonMissingPath('password');
    }

    public function test_acting_as_works_for_student_and_patient_guards(): void
    {
        $student = Student::forceCreate([
            'full_name' => 'S', 'university_number' => '1', 'university_id' => $this->makeUniversity()->id,
            'academic_year' => '4th', 'phone' => '0', 'email' => 's@test.local', 'password' => 'x',
        ]);
        Sanctum::actingAs($student, ['*'], 'student');
        $this->getJson('/api/student/me')->assertOk()->assertJsonPath('id', $student->id);

        $patient = Patient::forceCreate([
            'full_name' => 'P', 'age' => 40, 'gender' => 'female', 'phone' => '0',
            'email' => 'p@test.local', 'password' => 'x', 'city' => 'Homs',
        ]);
        Sanctum::actingAs($patient, ['*'], 'patient');
        $this->getJson('/api/patient/me')->assertOk()->assertJsonPath('id', $patient->id);
    }

    public function test_tokens_do_not_cross_guards(): void
    {
        $patient = Patient::forceCreate([
            'full_name' => 'P', 'age' => 40, 'gender' => 'female', 'phone' => '0',
            'email' => 'p2@test.local', 'password' => 'x', 'city' => 'Homs',
        ]);
        $token = $patient->createToken('t')->plainTextToken;

        $this->withToken($token)->getJson('/api/student/me')->assertStatus(401);
    }
}
