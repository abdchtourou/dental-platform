<?php

namespace App\Services\App;

use App\Models\Course;
use App\Models\CourseTaskDefinition;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\TaskImage;
use App\Services\Waitlist\WaitlistService;
use App\Support\AppError;
use Illuminate\Support\Facades\DB;

/**
 * Student app: credits (subscriptions), the courses a credit can be spent on, and
 * picking a course. Another student's subscription is a 404, never a 403.
 */
class StudentCreditService
{
    public function __construct(protected WaitlistService $waitlist) {}

    public function list(Student $student): array
    {
        $subscriptions = $student->subscriptions()
            ->with('course:id,name,academic_year_id')
            ->withCount('tasks')
            ->orderByDesc('id')
            ->get();

        return ['data' => $subscriptions->map(fn (Subscription $s) => $this->summary($s))->values()->all()];
    }

    /** Active courses of the student's university AND academic year, with their task templates. */
    public function availableCourses(Student $student): array
    {
        $courses = Course::query()
            ->where('university_id', $student->university_id)
            ->where('academic_year_id', $student->academic_year_id)
            ->where('is_active', true)
            ->with(['taskDefinitions' => fn ($q) => $q->orderBy('id')->select('id', 'course_id', 'task_name', 'patients_per_task')])
            ->orderBy('name')
            ->get(['id', 'name', 'academic_year_id', 'description']);

        $picked = $this->heldCourseIds($student);
        $waiting = $this->waitlist->waitingByTreatment($student->university);

        return ['data' => $courses->map(fn (Course $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'academic_year' => $c->academic_year,
            'academic_year_label' => $c->academic_year_label,
            'description' => $c->description,
            'templates' => $c->taskDefinitions->map(fn (CourseTaskDefinition $d) => $this->template($d, $waiting))->values()->all(),
            // Each patient waits for one treatment, so the sum counts nobody twice.
            'waiting_patients' => WaitlistService::shownCount($c->taskDefinitions->sum(fn ($d) => $waiting[$d->task_name] ?? 0)),
            'already_picked' => in_array($c->id, $picked, true),
        ])->values()->all()];
    }

    /**
     * Spends a credit on a course. Irreversible by design (support can grant a manual
     * credit if the student made a mistake).
     *
     * "One non-expired subscription per course per student" spans several rows, so no
     * unique index can enforce it. The student row is locked instead: two picks by the
     * same student (even on two different credits) run one after the other, and the
     * second one sees the first one's course.
     */
    public function pickCourse(Student $student, int $subscriptionId, int $courseId): array
    {
        return DB::transaction(function () use ($student, $subscriptionId, $courseId) {
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            $subscription = $student->subscriptions()->whereKey($subscriptionId)->lockForUpdate()->first()
                ?? throw AppError::notFound();

            if ($subscription->course_id !== null) {
                throw AppError::make('course_already_chosen', 409);
            }
            if ($subscription->isExpired()) {
                throw AppError::make('subscription_expired', 422);
            }
            if ($subscription->held) {
                throw AppError::make('subscription_held', 422);
            }

            $course = $this->openableCourse($student, $courseId);

            $subscription->update(['course_id' => $course->id]);

            return $this->detail($student, $subscription->id);
        });
    }

    /** A course of the student's university and year that is not open for them yet. The caller holds the student row lock. */
    public function openableCourse(Student $student, int $courseId): Course
    {
        $course = Course::whereKey($courseId)
            ->where('is_active', true)
            ->where('university_id', $student->university_id)
            ->where('academic_year_id', $student->academic_year_id)
            ->first() ?? throw AppError::make('course_not_available', 422, 'course_id');

        if (in_array($course->id, $this->heldCourseIds($student), true)) {
            throw AppError::make('course_already_held', 409, 'course_id');
        }

        return $course;
    }

    /**
     * The courses of the student's year as a card sees them: `locked` can be opened, `held` are open and not
     * free, `free` is the running free course. A free course on hold belongs to neither, so no card lifts the
     * hold. The caller holds the student row lock.
     *
     * @return array{locked: list<int>, held: list<int>, free: ?Subscription}
     */
    public function cardCourses(Student $student): array
    {
        $year = Course::where('is_active', true)
            ->where('university_id', $student->university_id)
            ->where('academic_year_id', $student->academic_year_id)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $free = $student->subscriptions()
            ->where('source', Subscription::SOURCE_FREE)
            ->where('expires_at', '>', now())
            ->where('held', false)
            ->whereIn('course_id', $year)
            ->orderByDesc('id')->lockForUpdate()->first();
        $open = $this->heldCourseIds($student);

        return [
            'locked' => array_values(array_diff($year, $open)),
            'held' => array_values(array_diff($open, $free ? [(int) $free->course_id] : [])),
            'free' => $free,
        ];
    }

    /** The subscription with its tasks and the templates not added yet. */
    public function show(Student $student, int $subscriptionId): array
    {
        return $this->detail($student, $subscriptionId);
    }

    public function detail(Student $student, int $subscriptionId): array
    {
        $subscription = $student->subscriptions()
            ->whereKey($subscriptionId)
            ->with([
                'course:id,name,academic_year_id',
                'course.taskDefinitions' => fn ($q) => $q->orderBy('id')->select('id', 'course_id', 'task_name', 'patients_per_task'),
                'tasks' => fn ($q) => $q->withSeatCounts()->with(['definition:id,task_name,patients_per_task', 'images'])->orderBy('id'),
            ])
            ->first() ?? throw AppError::notFound();

        $subscription->setAttribute('tasks_count', $subscription->tasks->count());
        $added = $subscription->tasks->pluck('definition_id')->all();
        $waiting = $this->waitlist->waitingByTreatment($student->university);

        return $this->summary($subscription) + [
            'tasks' => $subscription->tasks->map(fn (Task $t) => self::taskPayload($t, $waiting))->values()->all(),
            'available_templates' => $subscription->course
                ? $subscription->course->taskDefinitions
                    ->reject(fn (CourseTaskDefinition $d) => in_array($d->id, $added))
                    ->map(fn (CourseTaskDefinition $d) => $this->template($d, $waiting))->values()->all()
                : [],
        ];
    }

    /** `waiting_patients`: null = some, but fewer than config('waitlist.exact_count_from'). Never who they are. */
    private function template(CourseTaskDefinition $d, array $waiting): array
    {
        return [
            'id' => $d->id,
            'task_name' => $d->task_name,
            'patients_per_task' => (int) $d->patients_per_task,
            'waiting_patients' => WaitlistService::shownCount($waiting[$d->task_name] ?? 0),
        ];
    }

    /**
     * Needs the seat counts (Task::scopeWithSeatCounts), definition and images loaded.
     *
     * @param  array<string,int>  $waiting  WaitlistService::waitingByTreatment()
     */
    public static function taskPayload(Task $task, array $waiting): array
    {
        $seatsInUse = (int) $task->seats_in_use;

        return [
            'id' => $task->id,
            'definition_id' => $task->definition_id,
            'task_name' => $task->definition->task_name,
            'description' => $task->description,
            'required_patients' => $task->required_patients,
            'max_patients' => (int) $task->definition->patients_per_task,
            'filled_patients' => $task->filled_patients,
            'pending_count' => (int) $task->pending_count,
            'seats_remaining' => max(0, $task->required_patients - $seatsInUse),
            'status' => $task->status,
            'waiting_patients' => WaitlistService::shownCount($waiting[$task->definition->task_name] ?? 0),
            'images' => $task->images->map(fn (TaskImage $i) => ['id' => $i->id, 'url' => $i->url()])->values()->all(),
            'created_at' => $task->created_at,
        ];
    }

    private function summary(Subscription $s): array
    {
        return [
            'id' => $s->id,
            'source' => $s->source,
            'expires_at' => $s->expires_at,
            'expired' => $s->isExpired(),
            'held' => (bool) $s->held,
            'completed_at' => $s->completed_at,
            'course' => $s->course ? [
                'id' => $s->course->id,
                'name' => $s->course->name,
                'academic_year' => $s->course->academic_year,
                'academic_year_label' => $s->course->academic_year_label,
            ] : null,
            'tasks_count' => (int) $s->tasks_count,
            'state' => $s->state(),
        ];
    }

    /** Course ids the student holds in a non-expired subscription. @return list<int> */
    private function heldCourseIds(Student $student): array
    {
        return $student->subscriptions()
            ->whereNotNull('course_id')
            ->where('expires_at', '>', now())
            ->pluck('course_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
