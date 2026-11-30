<?php

namespace Tests\Feature\App;

use App\Models\Booking;
use App\Models\Course;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Services\Booking\CourseProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

/**
 * Product decision 4: a task is complete when its patient count is reached; a course is
 * complete per config('booking.course_completion_mode'); a completed course is no longer
 * offered to patients, and a doctor disappears when nothing of theirs is bookable.
 */
class CourseCompletionTest extends TestCase
{
    use BuildsAppData;
    use BuildsBookings;
    use RefreshDatabase;

    private Course $course;

    /** Doctor, a course with two templates, one subscription; tasks are added per test. */
    private function world(string $mode): void
    {
        config(['booking.course_completion_mode' => $mode]);
        $this->doctor = $this->makeStudent(attributes: ['full_name' => 'Dr Lina']);
        $this->course = $this->makeCourse($this->doctor->university, '5th', [['Composite filling', 3], ['Root canal', 2]]);
        $this->sub = $this->makeSubscription($this->doctor, $this->course);
    }

    private function task(int $template, int $required = 1, ?Subscription $sub = null): Task
    {
        $sub ??= $this->sub;

        return $this->makeTask($sub, $sub->course->taskDefinitions[$template], ['required_patients' => $required]);
    }

    /** One patient books, the student accepts: one seat filled. */
    private function fill(Task $task): Booking
    {
        $id = $this->book($this->readyPatient(), $task->id)->assertCreated()->json('id');
        $booking = Booking::find($id);
        $this->act('accept', $booking)->assertOk();

        return $booking;
    }

    private function completed(?Subscription $sub = null): bool
    {
        return ($sub ?? $this->sub)->fresh()->completed_at !== null;
    }

    private function directoryIds(): array
    {
        $this->asPatient($this->readyPatient());

        return array_column($this->getJson('/api/app/v1/patient/doctors')->assertOk()->json('data'), 'id');
    }

    public static function modes(): array
    {
        return ['all_templates' => ['all_templates'], 'added_tasks' => ['added_tasks']];
    }

    public function test_the_default_mode_is_all_templates(): void
    {
        $this->assertSame('all_templates', config('booking.course_completion_mode'));
        $this->assertSame(CourseProgressService::ALL_TEMPLATES, CourseProgressService::mode());
    }

    #[DataProvider('modes')]
    public function test_a_template_without_a_task_keeps_the_course_open_only_in_all_templates_mode(string $mode): void
    {
        $this->world($mode);
        $this->fill($this->task(0));

        $this->assertSame('closed', Task::first()->status);
        $this->assertSame($mode === 'added_tasks', $this->completed());
    }

    #[DataProvider('modes')]
    public function test_complete_when_every_template_has_a_closed_task_and_reopened_by_a_cancellation(string $mode): void
    {
        $this->world($mode);
        $a = $this->task(0, 2);
        $b = $this->task(1, 1);

        $this->fill($a);
        $this->fill($b);
        $this->assertFalse($this->completed(), 'task A still needs a patient');

        $last = $this->fill($a);
        $this->assertTrue($this->completed());
        $this->asDoctor();
        $this->getJson('/api/app/v1/subscriptions')->assertJsonPath('data.0.state', 'completed');

        // The student cancels an accepted booking: task A reopens, the course is no longer complete.
        $this->act('scancel', $last)->assertOk();
        $this->assertSame('open', $a->fresh()->status);
        $this->assertFalse($this->completed());
        $this->asDoctor();
        $this->getJson('/api/app/v1/subscriptions')->assertJsonPath('data.0.state', 'active');

        // A patient cancelling an accepted booking reopens it too (decision 3).
        $this->fill($a);
        $this->assertTrue($this->completed());
        $this->act('pcancel', Booking::where('task_id', $b->id)->where('status', 'accepted')->first())->assertOk();
        $this->assertFalse($this->completed());
    }

    #[DataProvider('modes')]
    public function test_adding_or_removing_a_template_recomputes_completion(string $mode): void
    {
        $this->world($mode);
        [$a, $b] = [$this->task(0), $this->task(1)];
        $this->fill($a);
        $this->fill($b);
        $this->assertTrue($this->completed());

        $this->actingAsAdmin();
        $templates = fn (array $extra = []) => [...$this->course->taskDefinitions->map(fn ($d) => ['id' => $d->id, 'task_name' => $d->task_name, 'patients_per_task' => $d->patients_per_task])->all(), ...$extra];

        $this->putJson("/api/admin/courses/{$this->course->id}", ['tasks' => $templates([['task_name' => 'Extraction', 'patients_per_task' => 2]])])->assertOk();
        $this->assertSame($mode === 'added_tasks', $this->completed(), 'a new template has no task yet');

        $this->putJson("/api/admin/courses/{$this->course->id}", ['tasks' => $templates()])->assertOk();
        $this->assertTrue($this->completed(), 'the template was removed again');

        // Running the recompute again changes nothing.
        $this->assertSame(0, app(CourseProgressService::class)->recomputeCourse($this->course->id));
        $this->assertSame(0, app(CourseProgressService::class)->recomputeCourse($this->course->id));
    }

    public function test_removing_the_only_template_without_a_task_completes_the_course(): void
    {
        $this->world('all_templates');
        $this->fill($this->task(0));
        $this->assertFalse($this->completed());

        $this->actingAsAdmin();
        $kept = $this->course->taskDefinitions[0];
        $this->putJson("/api/admin/courses/{$this->course->id}", ['tasks' => [['id' => $kept->id, 'task_name' => $kept->task_name, 'patients_per_task' => $kept->patients_per_task]]])->assertOk();
        $this->assertTrue($this->completed());
    }

    public function test_a_description_change_does_not_recompute(): void
    {
        $this->world('all_templates');
        $this->sub->forceFill(['completed_at' => now()->subDay()])->save(); // stale on purpose
        $this->actingAsAdmin();
        $this->putJson("/api/admin/courses/{$this->course->id}", ['description' => 'new text'])->assertOk();
        $this->assertTrue($this->completed(), 'no template changed: subscriptions are not touched');
    }

    #[DataProvider('modes')]
    public function test_the_card_disappears_when_nothing_is_bookable_and_stays_for_another_active_course(string $mode): void
    {
        $this->world($mode);
        $a = $this->task(0);
        $this->assertSame([$this->doctor->id], $this->directoryIds());

        // The last open task closes: nothing bookable, the doctor disappears (both modes).
        $this->fill($a);
        $this->assertSame([], $this->directoryIds());
        $this->actingAsAdmin('support');
        $this->getJson("/api/admin/students/{$this->doctor->id}")->assertJsonPath('published', false);

        // Another active course with an open task brings the card back, with that course's tasks only.
        $other = $this->makeCourse($this->doctor->university, '5th', [['Crown', 2]]);
        $open = $this->task(0, 1, $this->makeSubscription($this->doctor, $other));
        $this->assertSame([$this->doctor->id], $this->directoryIds());
        $this->getJson("/api/app/v1/patient/doctors/{$this->doctor->id}")->assertOk()
            ->assertJsonPath('tasks.0.id', $open->id)->assertJsonCount(1, 'tasks');
        $this->actingAsAdmin('support');
        $this->getJson("/api/admin/students/{$this->doctor->id}")->assertJsonPath('published', true);
    }

    public function test_a_completed_course_is_never_offered_even_with_an_open_task(): void
    {
        $this->world('all_templates');
        $open = $this->task(0, 3);
        $this->sub->forceFill(['completed_at' => now()])->save(); // e.g. completed under the other mode

        $this->assertSame([], $this->directoryIds());
        $this->book($this->readyPatient(), $open->id)->assertStatus(404)->assertJsonPath('code', 'task_not_found');
    }

    public function test_the_recompute_locks_student_then_subscription_and_is_safe_twice(): void
    {
        $this->world('all_templates');
        $other = $this->makeSubscription($this->makeStudent($this->doctor->university), $this->course);
        $this->task(0, 1, $other);
        Task::query()->update(['status' => 'closed', 'filled_patients' => 1]);
        $this->task(1, 1, $other)->forceFill(['status' => 'closed', 'filled_patients' => 1])->save();

        $service = app(CourseProgressService::class);
        $this->assertSame(1, $service->recomputeCourse($this->course->id, chunk: 1));
        $this->assertTrue($this->completed($other));
        $this->assertFalse($this->completed());
        $this->assertSame(0, $service->recomputeCourse($this->course->id, chunk: 1));
    }

    public function test_an_unknown_mode_falls_back_to_all_templates(): void
    {
        config(['booking.course_completion_mode' => 'something_else']);
        $this->assertSame(CourseProgressService::ALL_TEMPLATES, CourseProgressService::mode());
        $this->assertInstanceOf(Student::class, $this->makeStudent());
    }
}
