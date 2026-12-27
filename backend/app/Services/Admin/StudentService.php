<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\Course;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\University;
use App\Models\VerificationRequest;
use App\Services\Patient\DoctorDirectoryService;
use App\Support\Pagination;
use Illuminate\Support\Facades\DB;

/**
 * Student lookup and the two support actions (manual credit, university change).
 * Support works at account level only: nothing here touches bookings.
 */
class StudentService
{
    public function __construct(
        protected AuditLogger $audit,
        protected DoctorDirectoryService $directory,
    ) {}

    // ---- read ------------------------------------------------------------------

    /** Filters: q (name, university number, phone), status (eligibility_status), university_id. */
    public function list(array $params): array
    {
        $query = Student::query()
            ->with('university:id,name')
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', $term)
                ->orWhere('university_number', 'like', $term)
                ->orWhere('phone', 'like', $term)))
            ->when($params['status'] ?? null, fn ($q, $status) => $q->where('eligibility_status', $status))
            ->when($params['university_id'] ?? null, fn ($q, $id) => $q->where('university_id', $id))
            ->orderByDesc('id');

        return Pagination::paginate($query, $params, fn (Student $s) => [
            'id' => $s->id,
            'full_name' => $s->full_name,
            'university' => $s->university?->only(['id', 'name']),
            'academic_year' => $s->academic_year,
            'academic_year_label' => $s->academic_year_label,
            'university_number' => $s->university_number,
            'phone' => $s->phone,
            'eligibility_status' => $s->eligibility_status,
            'created_at' => $s->created_at,
        ]);
    }

    /** Full support view. Fixed number of queries; never returns the password or card secrets. */
    public function show(Student $student, ?Admin $viewer = null): array
    {
        $student->load([
            'university:id,name',
            'subscriptions' => fn ($q) => $q->orderByDesc('id'),
            'subscriptions.course:id,name',
            'subscriptions.card:id,serial',
        ]);

        // Effective statuses: a pending booking past expires_at counts as expired.
        [$effectiveSql, $effectiveBindings] = Booking::effectiveStatusSql();
        $bookings = $student->bookings()->toBase()
            ->selectRaw("{$effectiveSql} as s, count(*) as n", $effectiveBindings)->groupBy('s')->pluck('n', 's')
            ->map(fn ($n) => (int) $n);
        $studentCancellations = $student->bookings()
            ->where('cancelled_by', 'student')
            ->where('cancelled_at', '>=', app(\App\Services\Booking\PatientCancellations::class)->currentMonth()[0])
            ->count();

        $manualCount = $student->subscriptions->where('source', Subscription::SOURCE_MANUAL)->count();
        $cap = $viewer ? $this->manualCreditCap($viewer) : null;
        $maxAttempts = (int) config('students.max_failed_attempts');

        // The student's tasks with their photos (id + public URL): what an admin may moderate
        // with DELETE /admin/task-images/{id}. The photos are public already (patient directory).
        $tasks = Task::query()
            ->whereIn('subscription_id', $student->subscriptions->pluck('id'))
            ->with(['definition:id,task_name', 'images:id,task_id,path', 'subscription:id,course_id', 'subscription.course:id,name'])
            ->orderByDesc('id')
            ->get();

        // Shown in the patient directory (DoctorDirectoryService rule: verified, card visible, ≥1 visible task).
        $published = $student->eligibility_status === 'verified' && $student->card_visibility
            && $this->directory->visibleTasks()->where('vst.id', $student->id)->exists();

        $platform = $student->device_id
            ? $student->activationAttempts()->where('device_id', $student->device_id)->whereNotNull('platform')->latest('id')->value('platform')
            : null;

        return [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'email' => $student->email,
            'phone' => $student->phone,
            'university' => $student->university?->only(['id', 'name']),
            'academic_year' => $student->academic_year,
            'academic_year_label' => $student->academic_year_label,
            'university_number' => $student->university_number,
            'heard_from' => $student->heard_from,
            'eligibility_status' => $student->eligibility_status,
            'student_verified' => $student->eligibility_status === 'verified',
            'rejection_reason' => $student->rejection_reason,
            'device_id' => $student->device_id,
            'device_platform' => $platform, // android | ios | null (from the latest activation on that device)
            'pending_verification_id' => VerificationRequest::where('student_id', $student->id)->whereNull('decision')->latest('id')->value('id'),
            'failed_attempts' => [
                'count' => (int) $student->failed_attempts,
                'max' => $maxAttempts,
                'label' => "{$student->failed_attempts}/{$maxAttempts}",
            ],
            'frozen_until' => $student->frozen_until,
            'card_visibility' => (bool) $student->card_visibility,
            'published' => $published,
            'tasks_count' => $tasks->count(),
            'tasks' => $tasks->map(fn (Task $t) => [
                'id' => $t->id,
                'subscription_id' => $t->subscription_id,
                'course' => $t->subscription?->course?->only(['id', 'name']),
                'task_name' => $t->definition?->task_name,
                'description' => $t->description,
                'required_patients' => (int) $t->required_patients,
                'filled_patients' => (int) $t->filled_patients,
                'status' => $t->status,
                'images' => $t->images->map(fn ($image) => ['id' => $image->id, 'url' => $image->url()])->values()->all(),
                'created_at' => $t->created_at,
            ])->values()->all(),
            'bookings_summary' => ['total' => $bookings->sum()] + $bookings->all(),
            // Bookings this student cancelled after accepting them, this calendar month (never counted against patients).
            'student_cancellations_this_month' => $studentCancellations,
            'manual_credits' => [
                'count' => $manualCount,
                'your_cap' => $cap,
                'you_can_grant' => $cap === null || $manualCount < $cap,
                'reasons' => self::manualCreditReasons(),
            ],
            'subscriptions' => $student->subscriptions->map(fn (Subscription $sub) => [
                'id' => $sub->id,
                'course' => $sub->course?->only(['id', 'name']),
                'source' => $sub->source,
                'card_serial' => $sub->card?->serial,
                'manual_reason' => $sub->manual_reason,
                'ticket_ref' => $sub->ticket_ref,
                'expires_at' => $sub->expires_at,
                'expired' => $sub->expires_at->isPast(),
                'held' => (bool) $sub->held,
                'completed_at' => $sub->completed_at,
            ])->values()->all(),
            'created_at' => $student->created_at,
        ];
    }

    // ---- manual credit -----------------------------------------------------------

    /**
     * Gives a student a course subscription without a card (e.g. the QR was unreadable).
     *
     * The student row is locked for the whole transaction: two simultaneous requests
     * for the same student run one after the other, so the second one counts the
     * first one's credit and the per-role cap can't be bypassed.
     */
    public function grantManualCredit(Student $student, array $data, Admin $actor): array
    {
        return DB::transaction(function () use ($student, $data, $actor) {
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            $course = Course::whereKey($data['course_id'])->first();
            if (! $course || (int) $course->university_id !== (int) $student->university_id) {
                throw AppError::admin('course_not_in_university', 422, 'course_id');
            }
            if (! $course->is_active) {
                throw AppError::admin('course_inactive', 422, 'course_id');
            }

            $manualCount = $student->subscriptions()->where('source', Subscription::SOURCE_MANUAL)->count();
            $cap = $this->manualCreditCap($actor);
            if ($cap !== null && $manualCount >= $cap) {
                throw AppError::admin('manual_credit_cap_reached', 403, replace: ['count' => $manualCount, 'cap' => $cap], extra: ['count' => $manualCount, 'cap' => $cap]);
            }

            $alreadyHeld = $student->subscriptions()
                ->where('course_id', $course->id)
                ->where('expires_at', '>', now())
                ->exists();
            if ($alreadyHeld) {
                throw AppError::admin('course_already_held', 409, 'course_id');
            }

            $subscription = Subscription::create([
                'student_id' => $student->id,
                'course_id' => $course->id,
                'source' => Subscription::SOURCE_MANUAL,
                'card_id' => null,
                'manual_reason' => $data['reason'],
                'ticket_ref' => $data['ticket_ref'],
                'expires_at' => now()->addDays((int) config('students.manual_credit_validity_days')),
                'held' => false,
            ]);

            $this->audit->log($actor, 'student.manual_credit_granted', 'student', $student->id, [
                'subscription_id' => $subscription->id,
                'course_id' => $course->id,
                'ticket_ref' => $data['ticket_ref'],
                'manual_credits_total' => $manualCount + 1,
            ], $data['reason']);

            return [
                'subscription' => [
                    'id' => $subscription->id,
                    'course' => $course->only(['id', 'name']),
                    'source' => $subscription->source,
                    'manual_reason' => $subscription->manual_reason,
                    'ticket_ref' => $subscription->ticket_ref,
                    'expires_at' => $subscription->expires_at,
                    'held' => false,
                ],
                'manual_credits' => ['count' => $manualCount + 1, 'your_cap' => $cap],
                // Verification is not required for a manual credit (product decision); shown for context.
                'student_verified' => $student->eligibility_status === 'verified',
            ];
        });
    }

    // ---- university change ---------------------------------------------------------

    /**
     * Moves a student to another university. Their existing subscriptions belong to
     * the old university's courses, so all of them are put on hold (not deleted).
     */
    public function changeUniversity(Student $student, int $universityId, Admin $actor): array
    {
        return DB::transaction(function () use ($student, $universityId, $actor) {
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            if ((int) $student->university_id === $universityId) {
                throw AppError::admin('same_university', 422, 'university_id');
            }

            $to = University::findOrFail($universityId);
            $from = $student->university_id;

            $total = $student->subscriptions()->count();
            if ($total > 0) {
                $student->subscriptions()->update(['held' => true]);
            }

            $student->update(['university_id' => $to->id]);

            $this->audit->log($actor, 'student.university_changed', 'student', $student->id, [
                'from_university_id' => $from,
                'to_university_id' => $to->id,
                'held_count' => $total,
            ]);

            return [
                'student_id' => $student->id,
                'from_university_id' => $from,
                'university' => $to->only(['id', 'name']),
                'held_count' => $total,
            ];
        });
    }

    // ---- card visibility -------------------------------------------------------------

    /** Show or hide the student's card to patients (e.g. undo a HIDE_CARD report action). */
    public function setCardVisibility(Student $student, bool $visible, ?string $reason, Admin $actor): array
    {
        return DB::transaction(function () use ($student, $visible, $reason, $actor) {
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            if ((bool) $student->card_visibility === $visible) {
                throw AppError::admin('card_visibility_unchanged', 409, 'visible', messageKey: $visible ? 'card_visibility_unchanged_visible' : 'card_visibility_unchanged_hidden');
            }

            $student->forceFill(['card_visibility' => $visible])->save();

            $this->audit->log($actor, 'student.card_visibility_changed', 'student', $student->id, [
                'before' => ['card_visibility' => ! $visible],
                'after' => ['card_visibility' => $visible],
            ], $reason);

            return ['student_id' => $student->id, 'card_visibility' => $visible];
        });
    }

    /** [{key, label}] for the manual-credit form (keys are what POST …/manual-credits accepts). */
    public static function manualCreditReasons(): array
    {
        return array_map(fn ($key) => ['key' => $key, 'label' => trans("admin.manual_credit_reasons.{$key}", [], 'ar')], config('students.manual_credit_reasons'));
    }

    public function manualCreditCap(Admin $admin): ?int
    {
        $cap = config("admin_permissions.limits.manual_credits_per_student.{$admin->role}");

        return $cap === null ? null : (int) $cap;
    }
}
