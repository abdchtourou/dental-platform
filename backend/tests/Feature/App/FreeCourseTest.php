<?php

namespace Tests\Feature\App;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Term;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/** One free course per student per term, open until the term ends (dates set in the panel). */
class FreeCourseTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    private function actingAsStudent(?Student $student = null): Student
    {
        $student ??= $this->makeStudent();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($student, ['*'], 'student');

        return $student;
    }

    private function term(string $from = '-30 days', string $to = '+60 days', string $name = 'الفصل الأول'): Term
    {
        $day = fn (string $offset) => now(config('booking.business_timezone'))->modify($offset)->toDateString();

        return Term::create(['name_ar' => $name, 'starts_on' => $day($from), 'ends_on' => $day($to)]);
    }

    private function choose(int $courseId)
    {
        return $this->putJson('/api/app/v1/free-course', ['course_id' => $courseId]);
    }

    public function test_a_verified_student_opens_one_course_until_the_term_ends(): void
    {
        $term = $this->term();
        $student = $this->actingAsStudent();
        $course = $this->makeCourse($student->university);

        $this->getJson('/api/app/v1/free-course')->assertOk()
            ->assertJsonPath('term.id', $term->id)->assertJsonPath('subscription', null)
            ->assertJsonPath('can_choose', true)->assertJsonPath('can_change', false);

        $id = $this->choose($course->id)->assertOk()
            ->assertJsonPath('source', 'free')->assertJsonPath('state', 'active')->assertJsonPath('course.id', $course->id)
            ->assertJsonCount(2, 'available_templates')->json('id');

        // The end of the last day in Damascus (UTC+3), not in UTC.
        $this->assertSame($term->ends_on->toDateString().' 20:59:59', Subscription::find($id)->expires_at->toDateTimeString());
        $this->getJson('/api/app/v1/free-course')->assertJsonPath('subscription.course.id', $course->id)
            ->assertJsonPath('can_choose', false)->assertJsonPath('can_change', true);
        $this->assertTrue($this->getJson('/api/app/v1/courses/available')->json('data.0.already_picked'));
    }

    public function test_a_double_tap_and_a_second_choice_never_make_two(): void
    {
        $term = $this->term();
        $student = $this->actingAsStudent();
        [$a, $b] = [$this->makeCourse($student->university), $this->makeCourse($student->university)];

        $id = $this->choose($a->id)->assertOk()->json('id');
        $this->choose($a->id)->assertOk()->assertJsonPath('id', $id);
        $this->choose($b->id)->assertOk()->assertJsonPath('id', $id)->assertJsonPath('course.id', $b->id); // changed
        $this->assertSame(1, $student->subscriptions()->count());

        $this->expectException(UniqueConstraintViolationException::class); // the database refuses it too
        Subscription::create(['student_id' => $student->id, 'course_id' => $a->id, 'source' => 'free', 'term_id' => $term->id, 'expires_at' => now()->addDay()]);
    }

    public function test_it_cannot_change_after_the_first_task(): void
    {
        $this->term();
        $student = $this->actingAsStudent();
        [$a, $b] = [$this->makeCourse($student->university), $this->makeCourse($student->university)];
        $id = $this->choose($a->id)->json('id');

        $this->postJson("/api/app/v1/subscriptions/{$id}/tasks", ['definition_id' => $a->taskDefinitions[0]->id, 'description' => 'A case description long enough', 'required_patients' => 1])->assertCreated();

        $this->getJson('/api/app/v1/free-course')->assertJsonPath('can_change', false);
        $this->choose($b->id)->assertStatus(409)->assertJsonPath('code', 'free_course_locked');
        $this->choose($a->id)->assertOk()->assertJsonPath('id', $id);
    }

    public function test_a_task_is_refused_when_the_course_changed_meanwhile(): void
    {
        $this->term();
        $student = $this->actingAsStudent();
        [$a, $b] = [$this->makeCourse($student->university), $this->makeCourse($student->university)];
        $id = $this->choose($a->id)->json('id');

        // The course changes between the first check and the locked transaction.
        $changed = false;
        Subscription::retrieved(function (Subscription $s) use (&$changed, $id, $b) {
            if (! $changed && $s->id === $id) {
                $changed = true;
                Subscription::whereKey($id)->toBase()->update(['course_id' => $b->id]);
            }
        });
        $this->postJson("/api/app/v1/subscriptions/{$id}/tasks", ['definition_id' => $a->taskDefinitions[0]->id, 'description' => 'A case description long enough', 'required_patients' => 1])
            ->assertStatus(422)->assertJsonPath('code', 'task_not_in_course');
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_refusals(): void
    {
        $student = $this->actingAsStudent();
        $course = $this->makeCourse($student->university);

        $this->term('+5 days', '+90 days');
        $this->choose($course->id)->assertStatus(409)->assertJsonPath('code', 'no_current_term');
        $this->getJson('/api/app/v1/free-course')->assertJsonPath('term', null)->assertJsonPath('can_choose', false);

        $this->term('-30 days', 'today', 'آخر يوم');
        $this->choose($this->makeCourse($this->makeUniversity())->id)->assertStatus(422)->assertJsonPath('code', 'course_not_available');
        $this->choose($this->makeCourse($student->university, '4th')->id)->assertStatus(422);
        $this->putJson('/api/app/v1/free-course')->assertStatus(422);

        $this->makeSubscription($student, $course, ['source' => 'card']);
        $this->choose($course->id)->assertStatus(409)->assertJsonPath('code', 'course_already_held');

        $other = $this->makeCourse($student->university);
        $id = $this->choose($other->id)->assertOk()->json('id');
        Subscription::find($id)->update(['held' => true]);
        $this->choose($this->makeCourse($student->university)->id)->assertStatus(422)->assertJsonPath('code', 'subscription_held');
    }

    public function test_an_unverified_student_sees_it_but_cannot_choose(): void
    {
        $this->term();
        $student = $this->actingAsStudent($this->makeStudent(attributes: ['eligibility_status' => 'pending']));

        $this->getJson('/api/app/v1/free-course')->assertOk()->assertJsonPath('can_choose', false)->assertJsonPath('term.name', 'الفصل الأول');
        $this->choose($this->makeCourse($student->university)->id)->assertStatus(403)->assertJsonPath('code', 'not_verified');
    }

    public function test_the_next_term_gives_a_new_free_course(): void
    {
        $this->term('-30 days', '+10 days');
        $this->term('+11 days', '+100 days', 'الفصل الثاني');
        $student = $this->actingAsStudent();
        $course = $this->makeCourse($student->university);
        $this->choose($course->id)->assertOk();

        $this->travel(15)->days();
        $this->getJson('/api/app/v1/free-course')->assertJsonPath('can_choose', true)->assertJsonPath('term.name', 'الفصل الثاني');
        $this->choose($course->id)->assertOk();
        $this->assertSame(2, $student->subscriptions()->count());
    }

    // ---- terms in the panel -----------------------------------------------------------------

    public function test_the_panel_sets_the_dates_and_moves_open_free_courses(): void
    {
        $this->actingAsAdmin();
        $day = fn (int $n) => now(config('booking.business_timezone'))->addDays($n)->toDateString();
        $id = $this->postJson('/api/admin/terms', ['name_ar' => 'الفصل الأول', 'starts_on' => $day(-5), 'ends_on' => $day(40)])
            ->assertCreated()->assertJsonPath('state', 'current')->assertJsonPath('free_courses_count', 0)->json('id');

        $student = $this->actingAsStudent();
        $free = $this->choose($this->makeCourse($student->university)->id)->json('id');
        $card = $this->makeSubscription($student, $this->makeCourse($student->university), ['source' => 'card']);
        $cardEnd = $card->expires_at->toDateTimeString();

        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin();
        $this->patchJson("/api/admin/terms/{$id}", ['ends_on' => $day(70)])->assertOk()->assertJsonPath('ends_on', $day(70))->assertJsonPath('free_courses_count', 1);
        $this->assertSame($day(70).' 20:59:59', Subscription::find($free)->expires_at->toDateTimeString());
        $this->assertSame($cardEnd, $card->fresh()->expires_at->toDateTimeString());
        $this->assertSame(['ends_on' => $day(70)], AuditLog::where('action', 'term.updated')->sole()->payload['after']);

        // Dates that make no sense
        $this->patchJson("/api/admin/terms/{$id}", ['ends_on' => $day(-1)])->assertStatus(422)->assertJsonPath('code', 'term_end_in_past');
        $this->patchJson("/api/admin/terms/{$id}", ['starts_on' => $day(80)])->assertStatus(422)->assertJsonPath('code', 'term_end_before_start');
        $this->postJson('/api/admin/terms', ['name_ar' => 'x', 'starts_on' => $day(70), 'ends_on' => $day(90)])->assertStatus(409)->assertJsonPath('code', 'term_overlaps');
        $this->postJson('/api/admin/terms', ['name_ar' => 'x', 'starts_on' => '30/04/2027', 'ends_on' => $day(90)])->assertStatus(422);
        $this->postJson('/api/admin/terms', ['name_ar' => 'التالي', 'starts_on' => $day(71), 'ends_on' => $day(90)])->assertCreated()->assertJsonPath('state', 'upcoming');

        // An ended term keeps its dates; its name can still be corrected.
        $this->travel(75)->days();
        $this->patchJson("/api/admin/terms/{$id}", ['ends_on' => $day(100)])->assertStatus(409)->assertJsonPath('code', 'term_ended');
        $this->patchJson("/api/admin/terms/{$id}", ['name_ar' => 'اسم آخر'])->assertOk()->assertJsonPath('state', 'ended');
    }

    public function test_only_the_super_admin_changes_terms(): void
    {
        $term = $this->term();
        foreach (['auditor', 'support'] as $role) {
            $this->app['auth']->forgetGuards();
            $this->actingAsAdmin($role);
            $this->getJson('/api/admin/terms')->assertOk()->assertJsonCount(1, 'data');
            $this->postJson('/api/admin/terms', [])->assertStatus(403);
            $this->patchJson("/api/admin/terms/{$term->id}", ['name_ar' => 'x'])->assertStatus(403);
        }
    }
}
