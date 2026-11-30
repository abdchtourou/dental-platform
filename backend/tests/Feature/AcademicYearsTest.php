<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/** Product decision 2: academic years are data (table academic_years), not an enum. */
class AcademicYearsTest extends TestCase
{
    use BuildsAppData;
    use RefreshDatabase;

    private function register(int $universityId, string $year, string $email = 'new@test.local')
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/student/register', [
            'full_name' => 'Rami', 'university_number' => '2023-01-'.random_int(1000, 9999), 'university_id' => $universityId,
            'academic_year' => $year, 'phone' => '0999123456', 'email' => $email, 'password' => 'password1',
        ]);
    }

    public function test_the_two_existing_years_are_there(): void
    {
        $this->assertSame(['4th', '5th'], AcademicYear::orderBy('sort_order')->pluck('code')->all());
        $this->assertSame('السنة الخامسة', AcademicYear::where('code', '5th')->value('name_ar'));
    }

    public function test_a_new_year_works_end_to_end(): void
    {
        $this->actingAsAdmin();
        $u = $this->makeUniversity();

        $year = $this->postJson('/api/admin/academic-years', ['code' => '3rd', 'name_ar' => 'السنة الثالثة', 'sort_order' => 3])
            ->assertCreated()->assertJsonPath('code', '3rd')->assertJsonPath('is_active', true)
            ->assertJsonPath('courses_count', 0)->assertJsonPath('students_count', 0)->json();

        $third = $this->postJson("/api/admin/universities/{$u->id}/courses", ['name' => 'Basics', 'academic_year' => '3rd', 'tasks' => [['task_name' => 'Scaling', 'patients_per_task' => 2]]])
            ->assertCreated()->assertJsonPath('academic_year', '3rd')->assertJsonPath('academic_year_label', 'السنة الثالثة')
            ->assertJsonPath('academic_year_id', $year['id'])->json('id');
        $this->makeCourse($u, '5th');

        $registered = $this->register($u->id, '3rd')->assertCreated()
            ->assertJsonPath('student.academic_year', '3rd')->assertJsonPath('student.academic_year_label', 'السنة الثالثة');
        $student = Student::find($registered->json('student.id'));
        $this->assertSame($year['id'], (int) $student->academic_year_id);

        // A verified 3rd-year student sees the 3rd-year course only.
        $student->forceFill(['eligibility_status' => 'verified'])->save();
        Sanctum::actingAs($student, ['*'], 'student');
        $courses = $this->getJson('/api/app/v1/courses/available')->assertOk()->json('data');
        $this->assertSame([$third], array_column($courses, 'id'));
        $this->assertSame('السنة الثالثة', $courses[0]['academic_year_label']);
        $this->getJson('/api/student/me')->assertJsonPath('academic_year', '3rd')->assertJsonPath('academic_year_label', 'السنة الثالثة');

        $this->actingAsAdmin('support');
        $row = collect($this->getJson('/api/admin/academic-years')->assertOk()->json('data'))->firstWhere('code', '3rd');
        $this->assertSame(1, $row['courses_count']);
        $this->assertSame(1, $row['students_count']);
        $this->getJson('/api/admin/students')->assertJsonPath('data.0.academic_year_label', 'السنة الثالثة');
        $this->getJson("/api/admin/students/{$student->id}")->assertJsonPath('academic_year', '3rd')->assertJsonPath('academic_year_label', 'السنة الثالثة');
    }

    public function test_an_inactive_year_is_closed_to_new_students_and_courses_only(): void
    {
        $admin = $this->actingAsAdmin();
        $u = $this->makeUniversity();
        $course = $this->makeCourse($u, '4th');
        $student = $this->makeStudent($u, ['academic_year' => '4th']);
        $fourth = AcademicYear::where('code', '4th')->first();

        $this->patchJson("/api/admin/academic-years/{$fourth->id}", ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
        $log = AuditLog::where('action', 'academic_year.updated')->latest('id')->first();
        $this->assertSame(['before' => ['is_active' => true], 'after' => ['is_active' => false]], $log->payload);
        $this->assertSame($admin->id, $log->actor_id);

        $this->register($u->id, '4th')->assertStatus(422)->assertJsonPath('field', 'academic_year')
            ->assertJsonPath('errors.academic_year.0', 'السنة الدراسية المختارة غير متاحة.');
        $this->actingAsAdmin();
        $this->postJson("/api/admin/universities/{$u->id}/courses", ['name' => 'X', 'academic_year' => '4th', 'tasks' => [['task_name' => 'A', 'patients_per_task' => 1]]])
            ->assertStatus(422)->assertJsonPath('field', 'academic_year');
        $this->putJson("/api/admin/courses/{$this->makeCourse($u, '5th')->id}", ['academic_year' => '4th'])->assertStatus(422)->assertJsonPath('field', 'academic_year');

        // Existing records keep their year; a course may keep (re-send) its inactive year.
        $this->putJson("/api/admin/courses/{$course->id}", ['academic_year' => '4th', 'description' => 'kept'])->assertOk()->assertJsonPath('academic_year', '4th');
        $this->assertSame('4th', $student->fresh()->academic_year);
        $this->getJson('/api/app/v1/academic-years')->assertJsonMissing(['code' => '4th']);

        // Reactivation reopens it.
        $this->patchJson("/api/admin/academic-years/{$fourth->id}", ['is_active' => 'true'])->assertOk()->assertJsonPath('is_active', true);
        $this->register($u->id, '4th', 'again@test.local')->assertCreated();
    }

    public function test_codes_are_unique_well_formed_and_immutable(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/admin/academic-years', ['code' => '5th', 'name_ar' => 'مكرر'])->assertStatus(422)->assertJsonPath('field', 'code');
        foreach (['Third', 'third year', 'سنة', str_repeat('a', 21), ''] as $bad) {
            $this->postJson('/api/admin/academic-years', ['code' => $bad, 'name_ar' => 'x'])->assertStatus(422)->assertJsonPath('field', 'code');
        }
        $id = $this->postJson('/api/admin/academic-years', ['code' => 'year_6', 'name_ar' => 'السنة السادسة'])->assertCreated()
            ->assertJsonPath('sort_order', 6)->json('id'); // default: after the last one
        $this->assertNotNull(AuditLog::where('action', 'academic_year.created')->where('entity_id', $id)->first());

        $this->patchJson("/api/admin/academic-years/{$id}", ['code' => 'year_7'])->assertStatus(422)->assertJsonPath('field', 'code');
        $this->patchJson("/api/admin/academic-years/{$id}", ['name_ar' => 'السادسة', 'sort_order' => 1])->assertOk()
            ->assertJsonPath('code', 'year_6')->assertJsonPath('name_ar', 'السادسة')->assertJsonPath('sort_order', 1);
        $this->deleteJson("/api/admin/academic-years/{$id}")->assertStatus(405);
        $this->patchJson('/api/admin/academic-years/99999', ['name_ar' => 'x'])->assertStatus(404);
    }

    public static function readOnlyRoles(): array
    {
        return [['auditor'], ['support']];
    }

    #[DataProvider('readOnlyRoles')]
    public function test_auditor_and_support_can_read_but_not_write(string $role): void
    {
        $this->actingAsAdmin($role);
        $id = AcademicYear::where('code', '5th')->value('id');

        $this->getJson('/api/admin/academic-years')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson('/api/admin/academic-years', ['code' => '3rd', 'name_ar' => 'x'])->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->patchJson("/api/admin/academic-years/{$id}", ['is_active' => false])->assertStatus(403);
        $this->assertTrue(AcademicYear::find($id)->is_active);
        $this->assertFalse(AcademicYear::where('code', '3rd')->exists());
    }

    public function test_the_public_list_needs_no_token_and_shows_only_active_years(): void
    {
        AcademicYear::create(['code' => '3rd', 'name_ar' => 'السنة الثالثة', 'sort_order' => 3, 'is_active' => false]);
        AcademicYear::create(['code' => '6th', 'name_ar' => 'السنة السادسة', 'sort_order' => 6]);
        $this->makeStudent(); // usage numbers must not show

        $data = $this->getJson('/api/app/v1/academic-years')->assertOk()->json('data');

        $this->assertSame(['4th', '5th', '6th'], array_column($data, 'code'));
        foreach ($data as $row) {
            $this->assertSame(['id', 'code', 'name_ar', 'sort_order'], array_keys($row));
        }
        $this->assertSame(['data'], array_keys($this->getJson('/api/app/v1/academic-years')->json()));
    }

    public function test_query_counts_do_not_grow_with_years_or_rows(): void
    {
        $count = function (callable $fn): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $fn();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->actingAsAdmin();
        $u = $this->makeUniversity();
        $this->makeStudent($u);
        AcademicYear::flushMap();
        $years = $count(fn () => $this->getJson('/api/admin/academic-years')->assertOk());
        $students = $count(fn () => $this->getJson('/api/admin/students')->assertOk());
        $public = $count(fn () => $this->getJson('/api/app/v1/academic-years')->assertOk());

        foreach (range(1, 6) as $i) {
            $year = AcademicYear::create(['code' => "y{$i}", 'name_ar' => "سنة {$i}", 'sort_order' => 10 + $i]);
            $this->makeCourse($u, $year->code);
            $this->makeStudent($u, ['academic_year' => $year->code]);
        }
        AcademicYear::flushMap();

        $this->assertSame($years, $count(fn () => $this->getJson('/api/admin/academic-years')->assertOk()->assertJsonCount(8, 'data')));
        $this->assertSame($students, $count(fn () => $this->getJson('/api/admin/students')->assertOk()->assertJsonCount(7, 'data')));
        $this->assertSame($public, $count(fn () => $this->getJson('/api/app/v1/academic-years')->assertOk()));
        $courses = $count(fn () => $this->getJson("/api/admin/universities/{$u->id}/courses")->assertOk()->assertJsonCount(6));
        $this->assertLessThanOrEqual(6, $courses, 'courses list: labels come from the year map, not one query per course');
    }
}
