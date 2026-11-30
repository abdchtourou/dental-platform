<?php

namespace App\Services\Booking;

use App\Models\CourseTaskDefinition;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Course completion of a subscription (product decision, docs/booking_rules.md):
 *
 *   a task is complete   when filled_patients reaches required_patients (status closed)
 *   a course is complete depends on config('booking.course_completion_mode'):
 *     all_templates (default)  the student added a task for EVERY task template of the
 *                              course and all those tasks are closed
 *     added_tasks              at least one task and every task the student added is closed
 *
 * completed_at is set when the rule becomes true and cleared when it stops being true (a
 * booking is cancelled and a task reopens, or a template is added to the course).
 * A completed subscription never shows in the patient directory.
 *
 * sync(): the caller holds the subscription row lock (lock order in docs/booking_rules.md),
 * so two transitions on different tasks of one course can't both miss each other's change.
 */
class CourseProgressService
{
    public const ALL_TEMPLATES = 'all_templates';
    public const ADDED_TASKS = 'added_tasks';

    public function sync(Subscription $subscription): Subscription
    {
        $complete = $this->isComplete($subscription);

        if ($complete && $subscription->completed_at === null) {
            $subscription->forceFill(['completed_at' => now()])->save();
        } elseif (! $complete && $subscription->completed_at !== null) {
            $subscription->forceFill(['completed_at' => null])->save();
        }

        return $subscription;
    }

    public function isComplete(Subscription $subscription): bool
    {
        if ($subscription->course_id === null) {
            return false;
        }

        $tasks = $subscription->tasks()->toBase()->get(['definition_id', 'status']);
        if ($tasks->isEmpty() || $tasks->contains(fn ($t) => $t->status !== Task::CLOSED)) {
            return false;
        }

        if (self::mode() === self::ADDED_TASKS) {
            return true;
        }

        $templates = CourseTaskDefinition::where('course_id', $subscription->course_id)->pluck('id')->map(fn ($id) => (int) $id);
        $added = $tasks->pluck('definition_id')->map(fn ($id) => (int) $id);

        return $templates->isNotEmpty() && $templates->diff($added)->isEmpty();
    }

    public static function mode(): string
    {
        return config('booking.course_completion_mode') === self::ADDED_TASKS ? self::ADDED_TASKS : self::ALL_TEMPLATES;
    }

    /**
     * Re-evaluates every subscription of a course (after an admin added or removed a task
     * template). In chunks; each subscription in its own short transaction, locking in the
     * documented order (student, then subscription; no patient/task/booking row is written),
     * so it can't deadlock with a booking transition. Idempotent: running it twice changes
     * nothing the second time. Returns how many subscriptions changed state.
     */
    public function recomputeCourse(int $courseId, int $chunk = 200): int
    {
        $changed = 0;

        Subscription::where('course_id', $courseId)->select(['id', 'student_id'])
            ->chunkById($chunk, function ($subscriptions) use (&$changed) {
                foreach ($subscriptions as $row) {
                    $changed += DB::transaction(function () use ($row) {
                        Student::whereKey($row->student_id)->lockForUpdate()->first();
                        $subscription = Subscription::whereKey($row->id)->lockForUpdate()->first();
                        if (! $subscription) {
                            return 0;
                        }
                        $before = $subscription->completed_at !== null;
                        $this->sync($subscription);

                        return $before !== ($subscription->completed_at !== null) ? 1 : 0;
                    });
                }
            });

        return $changed;
    }
}
