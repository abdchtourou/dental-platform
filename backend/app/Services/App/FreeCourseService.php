<?php

namespace App\Services\App;

use App\Models\Student;
use App\Models\Subscription;
use App\Models\Term;
use App\Support\AppError;
use Illuminate\Support\Facades\DB;

/**
 * The free course: every verified student opens one course per term without a card, until the
 * term ends. It can be changed until its first task is published (a task is public once added).
 */
class FreeCourseService
{
    public function __construct(protected StudentCreditService $credits) {}

    /** Also answered before verification, so the app can announce the free course. */
    public function status(Student $student): array
    {
        $term = Term::current();
        $chosen = $term ? $this->chosen($student, $term)?->load('course:id,name') : null;

        return [
            'term' => $term ? ['id' => $term->id, 'name' => $term->name_ar, 'ends_at' => $term->endsAt()] : null,
            'subscription' => $chosen ? [
                'id' => $chosen->id,
                'course' => $chosen->course->only(['id', 'name']),
            ] : null,
            'can_choose' => $term !== null && $chosen === null && $student->eligibility_status === 'verified',
            'can_change' => $chosen !== null && $chosen->source === Subscription::SOURCE_FREE && ! $chosen->held && ! $chosen->tasks()->exists(),
        ];
    }

    /**
     * Chooses the free course of the current term, or changes it. Sending the same course again
     * answers the same subscription, so a double tap is harmless.
     *
     * Lock order: term, student, subscription. The term lock keeps its end date from moving
     * between reading it and saving expires_at.
     */
    public function choose(Student $student, int $courseId): array
    {
        return DB::transaction(function () use ($student, $courseId) {
            $term = Term::current(lock: true) ?? throw AppError::make('no_current_term', 409);
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $chosen = $this->chosen($student, $term, lock: true);

            if ($chosen && (int) $chosen->course_id === $courseId) {
                return $this->credits->detail($student, $chosen->id);
            }
            if ($chosen?->held) {
                throw AppError::make('subscription_held', 422);
            }
            // A card that covers the whole year took the free course in (CardActivationService).
            if ($chosen && $chosen->source !== Subscription::SOURCE_FREE) {
                throw AppError::make('free_course_in_card', 409);
            }
            if ($chosen?->tasks()->exists()) {
                throw AppError::make('free_course_locked', 409);
            }

            $course = $this->credits->openableCourse($student, $courseId);

            if ($chosen) {
                $chosen->update(['course_id' => $course->id]);
            } else {
                $chosen = Subscription::create([
                    'student_id' => $student->id,
                    'course_id' => $course->id,
                    'source' => Subscription::SOURCE_FREE,
                    'term_id' => $term->id,
                    'expires_at' => $term->endsAt(),
                    'held' => false,
                ]);
            }

            return $this->credits->detail($student, $chosen->id);
        });
    }

    private function chosen(Student $student, Term $term, bool $lock = false): ?Subscription
    {
        return $student->subscriptions()->where('term_id', $term->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();
    }
}
