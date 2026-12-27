<?php

namespace Tests\Feature\App;

use App\Models\Student;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/** GET /api/app/v1/universities: the list the student sign-up screen picks university_id from. */
class PublicUniversitiesTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    public function test_lists_id_name_and_city_without_a_token(): void
    {
        University::create(['name' => 'جامعة دمشق', 'city' => 'دمشق', 'prefix' => 'DM']);
        University::create(['name' => 'جامعة حلب', 'city' => 'حلب', 'prefix' => 'HL']);

        $body = $this->getJson('/api/app/v1/universities')->assertOk()->json();

        $this->assertSame(['data'], array_keys($body));
        $this->assertSame(['جامعة حلب', 'جامعة دمشق'], array_column($body['data'], 'name'));
        foreach ($body['data'] as $row) {
            $this->assertSame(['id', 'name', 'city'], array_keys($row));
        }
    }

    public function test_a_listed_university_can_be_used_to_register(): void
    {
        $this->makeUniversity();
        $id = $this->getJson('/api/app/v1/universities')->assertOk()->json('data.0.id');
        $year = $this->getJson('/api/app/v1/academic-years')->assertOk()->json('data.0.code');

        $body = [
            'full_name' => 'سارة حداد', 'university_number' => '20214012', 'university_id' => $id,
            'academic_year' => $year, 'phone' => '0999000111', 'email' => 'sara@test.local', 'password' => 'password1',
        ];
        $this->postJson('/api/student/register', $body + ['heard_from' => 'tv'])->assertStatus(422)->assertJsonValidationErrors('heard_from');
        $this->postJson('/api/student/register', $body)->assertCreated()->assertJsonPath('student.university.id', $id);
        $this->postJson('/api/student/register', ['email' => 'b@test.local', 'heard_from' => 'class_group'] + $body)->assertCreated();
        $this->assertSame([null, 'class_group'], Student::orderBy('id')->pluck('heard_from')->all());
    }
}
