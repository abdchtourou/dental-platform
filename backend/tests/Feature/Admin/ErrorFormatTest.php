<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_exception_is_rendered_with_code_and_original_status(): void
    {
        $this->actingAsAdmin();
        $university = $this->makeUniversity();

        $this->postJson("/api/admin/universities/{$university->id}/tiers", [
            'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 10,
        ])->assertStatus(409)->assertExactJson(['code' => 'course_required', 'message' => trans('admin.course_required', [], 'ar')]);

        Course::create(['university_id' => $university->id, 'name' => 'C', 'academic_year' => '5th']);

        $this->postJson("/api/admin/universities/{$university->id}/tiers", [
            'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 100,
        ])->assertStatus(422)->assertExactJson(['code' => 'commission_not_below_price', 'message' => trans('admin.commission_not_below_price', [], 'ar'), 'field' => 'office_commission']);
    }

    public function test_course_update_without_try_catch_still_works_and_404s(): void
    {
        $this->actingAsAdmin();
        $university = $this->makeUniversity();

        $this->putJson('/api/admin/courses/999', ['description' => 'x'])
            ->assertStatus(404)->assertJsonPath('code', 'not_found');

        $id = $this->postJson("/api/admin/universities/{$university->id}/courses", [
            'name' => 'Endo', 'academic_year' => '5th',
            'tasks' => [['task_name' => 'RCT', 'patients_per_task' => 2]],
        ])->json('id');

        $this->putJson("/api/admin/courses/{$id}", ['description' => 'ok'])->assertOk();
    }

    public function test_validation_error_has_code_field_and_errors(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/admin/universities', ['name' => 'X', 'city' => 'Y', 'prefix' => 'lower'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('field', 'prefix')
            ->assertJsonStructure(['message', 'errors' => ['prefix']]);
    }

    public function test_third_year_is_not_a_valid_course_year(): void
    {
        $this->actingAsAdmin();
        $university = $this->makeUniversity();

        $this->postJson("/api/admin/universities/{$university->id}/courses", [
            'name' => 'X', 'academic_year' => '3rd',
            'tasks' => [['task_name' => 'A', 'patients_per_task' => 1]],
        ])->assertStatus(422)->assertJsonPath('field', 'academic_year');
    }

    public function test_business_refusals_are_not_written_to_the_error_log(): void
    {
        $logged = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Log\Events\MessageLogged::class, function ($e) use (&$logged) {
            $logged[] = $e->level.': '.$e->message;
        });

        $this->actingAsAdmin('support');
        $this->postJson('/api/admin/universities', ['name' => 'X', 'city' => 'Y', 'prefix' => 'XY'])->assertStatus(403);

        $this->actingAsAdmin();
        $university = $this->makeUniversity();
        $this->postJson("/api/admin/universities/{$university->id}/tiers", [
            'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 10,
        ])->assertStatus(409); // plain \DomainException

        $this->assertSame([], $logged);
    }

    public function test_unknown_model_is_unified_404(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/universities/999/courses')
            ->assertStatus(404)
            ->assertExactJson(['code' => 'not_found', 'message' => trans('app.not_found', [], 'ar')]);
    }
}
