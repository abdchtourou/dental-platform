<?php

namespace App\Services\Patient;

use App\Models\Booking;
use App\Models\Student;
use App\Models\Task;
use App\Models\TaskImage;
use App\Models\University;
use App\Models\WaitlistEntry;
use App\Models\Course;
use App\Models\CourseTaskDefinition;
use App\Support\AppError;
use App\Support\Pagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What patients can browse. Rules (one place, used by every patient endpoint):
 *
 *   visible TASK   = status open AND seats_remaining > 0 AND its subscription is usable
 *                    (course chosen, expires_at in the future, held = false, course not completed)
 *   seats_remaining = required_patients - bookings holding a seat (Booking::scopeHoldingSeat)
 *                     - seats offered to waiting patients (WaitlistEntry::scopeHoldingSeat)
 *   visible DOCTOR = student verified AND card_visibility = true AND >= 1 visible task
 *
 * Output is built field by field: never phone, email, university number, device,
 * status fields or internal ids beyond the ones listed in the API docs.
 */
class DoctorDirectoryService
{
    /**
     * Visible tasks, joined as: tasks, vs (subscriptions), vst (students),
     * vd (course_task_definitions). Callers choose the columns.
     */
    public function visibleTasks(?string $treatment = null, bool $requireAvailable = true): Builder
    {
        return Task::query()
            ->join('subscriptions as vs', 'vs.id', '=', 'tasks.subscription_id')
            ->join('students as vst', 'vst.id', '=', 'vs.student_id')
            ->join('course_task_definitions as vd', 'vd.id', '=', 'tasks.definition_id')
            ->whereNotNull('vs.course_id')
            ->where('vs.expires_at', '>', now())
            ->where('vs.held', false)
            ->whereNull('vs.completed_at') // a completed course is never offered, even if a task looks open
            ->where('vst.eligibility_status', 'verified')
            ->where('vst.card_visibility', true)
            ->when($requireAvailable, fn ($q) => $q
                ->where('tasks.status', Task::OPEN)
                ->where('tasks.required_patients', '>', $this->seatsInUseSubquery()))
            ->when($treatment !== null, fn ($q) => $q->where('vd.task_name', $treatment));
    }

    /**
     * For booking: 'not_found' (unknown task, or its doctor / subscription is not visible),
     * 'unavailable' (visible doctor, but the task is closed or has no free seat), or 'ok'.
     * The booking service calls it with the task row already locked.
     */
    public function bookability(int $taskId): string
    {
        $row = $this->visibleTasks(requireAvailable: false)
            ->whereKey($taskId)
            ->select('tasks.status', 'tasks.required_patients')
            ->selectSub($this->seatsInUseSubquery(), 'seats_in_use')
            ->first();

        return match (true) {
            $row === null => 'not_found',
            $row->status !== Task::OPEN || (int) $row->required_patients - (int) $row->seats_in_use <= 0 => 'unavailable',
            default => 'ok',
        };
    }

    private function seatsInUseSubquery(): Builder
    {
        $offers = WaitlistEntry::query()->selectRaw('count(*)')->holdingSeat()->whereColumn('waitlist_entries.task_id', 'tasks.id');

        return Booking::query()->selectRaw("count(*) + ({$offers->toSql()})", $offers->getBindings())
            ->holdingSeat()->whereColumn('bookings.task_id', 'tasks.id');
    }

    /** Is there a seat to book right now? */
    public function hasSeat(string $treatment, ?string $city, ?int $universityId): bool
    {
        return $this->visibleTasks($treatment)
            ->when($city !== null, fn ($q) => $q->whereIn('vst.university_id', University::select('id')->where('city', $city)))
            ->when($universityId !== null, fn ($q) => $q->where('vst.university_id', $universityId))
            ->exists();
    }

    /** Every treatment of an active course, with or without a free seat. @return list<string> */
    public function treatments(): array
    {
        return CourseTaskDefinition::query()->whereIn('course_id', Course::select('id')->where('is_active', true))
            ->distinct()->orderBy('task_name')->pluck('task_name')->all();
    }

    /** Everything that is taught, not only what is free now: a patient can wait for a treatment without seats. */
    public function filters(): array
    {
        $universities = University::query()
            ->whereIn('id', Course::select('university_id')->where('is_active', true))
            ->orderBy('name')
            ->get(['id', 'name', 'city']);

        return [
            'cities' => $universities->pluck('city')->unique()->sort()->values()->all(),
            'universities' => $universities->map->only(['id', 'name', 'city'])->values()->all(),
            'treatments' => $this->treatments(),
        ];
    }

    /**
     * @param  array{page?:int, page_size?:int, q?:string, city?:string, university_id?:int, treatment?:string}  $params
     */
    public function doctors(array $params): array
    {
        $treatment = ($params['treatment'] ?? '') !== '' ? $params['treatment'] : null;

        $query = Student::query()
            ->select('students.id', 'students.full_name', 'students.university_id')
            ->where('students.eligibility_status', 'verified')
            ->where('students.card_visibility', true)
            ->whereIn('students.id', $this->visibleTasks($treatment)->select('vs.student_id'))
            ->when(($params['university_id'] ?? null) !== null, fn ($q) => $q->where('students.university_id', (int) $params['university_id']))
            ->when(($params['city'] ?? '') !== '', fn ($q) => $q->whereIn(
                'students.university_id',
                University::select('id')->where('city', $params['city']),
            ))
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $like) => $q->where('students.full_name', 'like', $like))
            // Newest visible task first.
            ->addSelect(['latest_task_at' => $this->visibleTasks($treatment)
                ->whereColumn('vs.student_id', 'students.id')
                ->selectRaw('max(tasks.created_at)')])
            ->orderByDesc('latest_task_at')
            ->orderByDesc('students.id');

        $paginator = $query->paginate(
            perPage: (int) ($params['page_size'] ?? Pagination::DEFAULT_PAGE_SIZE),
            page: (int) ($params['page'] ?? 1),
        );

        $doctors = $paginator->getCollection();
        $tasks = $this->tasksOf($doctors->pluck('id')->all(), $treatment);
        $limit = (int) config('tasks.card_tasks_limit');
        $shown = $tasks->groupBy('owner_id')->map(fn (Collection $g) => $g->take($limit));
        $images = $this->imagesOf($shown->flatten()->pluck('id')->all())->map(fn (Collection $g) => $g->take(1));
        $universities = $this->universitiesOf($doctors);
        $counts = $tasks->countBy('owner_id');

        return [
            'data' => $doctors->map(fn (Student $s) => $this->card(
                $s,
                $universities[$s->university_id],
                $shown->get($s->id, collect()),
                $images,
                (int) ($counts[$s->id] ?? 0),
            ))->values()->all(),
            'meta' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /** A visible doctor with ALL visible tasks and all their images; 404 otherwise. */
    public function doctor(int $studentId): array
    {
        $student = Student::query()
            ->select('id', 'full_name', 'university_id')
            ->whereKey($studentId)
            ->where('eligibility_status', 'verified')
            ->where('card_visibility', true)
            ->first() ?? throw AppError::notFound();

        $tasks = $this->tasksOf([$student->id]);
        if ($tasks->isEmpty()) {
            throw AppError::notFound();
        }
        $images = $this->imagesOf($tasks->pluck('id')->all());
        $university = University::whereKey($student->university_id)->first(['id', 'name', 'city']);

        $card = $this->card($student, $university, $tasks, $images, $tasks->count(), allImages: true);

        return $card;
    }

    // ---- helpers -----------------------------------------------------------------

    /** Visible tasks of these students, newest first, with task_name and seats_in_use. */
    private function tasksOf(array $studentIds, ?string $treatment = null): Collection
    {
        if ($studentIds === []) {
            return collect();
        }
        return $this->visibleTasks($treatment)
            ->whereIn('vs.student_id', $studentIds)
            ->select('tasks.id', 'tasks.description', 'tasks.required_patients', 'tasks.created_at', 'vs.student_id as owner_id', 'vd.task_name')
            ->selectSub($this->seatsInUseSubquery(), 'seats_in_use')
            ->orderByDesc('tasks.created_at')
            ->orderByDesc('tasks.id')
            ->get();
    }

    /** task_id => images (oldest first). */
    private function imagesOf(array $taskIds): Collection
    {
        if ($taskIds === []) {
            return collect();
        }

        return TaskImage::whereIn('task_id', $taskIds)->orderBy('id')->get(['id', 'task_id', 'path'])->groupBy('task_id');
    }

    private function universitiesOf(Collection $doctors): Collection
    {
        return University::whereIn('id', $doctors->pluck('university_id')->unique()->all())
            ->get(['id', 'name', 'city'])
            ->keyBy('id');
    }

    private function card(Student $s, University $u, Collection $tasks, Collection $images, int $tasksCount, bool $allImages = false): array
    {
        return [
            'id' => $s->id,
            'full_name' => $s->full_name,
            'university' => ['id' => $u->id, 'name' => $u->name, 'city' => $u->city],
            'tasks' => $tasks->map(function (Task $t) use ($images, $allImages) {
                $taskImages = $images->get($t->id, collect());
                $item = [
                    'id' => $t->id,
                    'task_name' => $t->task_name,
                    'description' => $t->description,
                    'seats_remaining' => max(0, (int) $t->required_patients - (int) $t->seats_in_use),
                ];

                return $allImages
                    ? $item + ['images' => $taskImages->map(fn (TaskImage $i) => ['id' => $i->id, 'url' => $i->url()])->values()->all()]
                    : $item + ['image_url' => $taskImages->first()?->url()];
            })->values()->all(),
            'tasks_count' => $tasksCount,
        ];
    }
}
