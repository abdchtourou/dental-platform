<?php

namespace App\Services\Booking;

use App\Events\BookingAccepted;
use App\Events\BookingCancelled;
use App\Events\BookingCompleted;
use App\Events\BookingCreated;
use App\Events\BookingExpired;
use App\Events\BookingRejected;
use App\Models\Booking;
use App\Models\Patient;
use App\Models\PatientReport;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\WaitlistEntry;
use App\Services\Patient\DoctorDirectoryService;
use App\Services\Waitlist\ContactQueue;
use App\Services\Waitlist\WaitlistService;
use App\Support\AppError;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Every booking transition. Rules, state machine and lock order: docs/booking_rules.md.
 *
 * LOCK ORDER (global, every operation, never skipped backwards):
 *     patient -> student -> subscription -> task -> booking -> waitlist entry -> contact task
 * An operation may skip rows it doesn't need but never takes them out of order. The ids
 * that pick the rows are read BEFORE the transaction; inside it, locks come first and
 * every rule is re-checked after them, never before.
 *
 * Transactions run with attempts: 3, so a rare MySQL deadlock is retried.
 * Events fire only after the commit.
 */
class BookingService
{
    private const ATTEMPTS = 3;

    public function __construct(
        protected DoctorDirectoryService $directory,
        protected CourseProgressService $progress,
        protected PatientCancellations $cancellations,
        protected WaitlistService $waitlist,
        protected ContactQueue $contacts,
    ) {}

    // ---- patient ------------------------------------------------------------------------

    public function create(Patient $patient, int $taskId): Booking
    {
        // Immutable ids for the lock chain (null when the task doesn't exist).
        $ref = Task::query()
            ->join('subscriptions', 'subscriptions.id', '=', 'tasks.subscription_id')
            ->where('tasks.id', $taskId)
            ->first(['tasks.id as task_id', 'tasks.subscription_id', 'subscriptions.student_id']);

        $freed = null;
        $booking = DB::transaction(function () use ($patient, $taskId, $ref, &$freed) {
            $locked = $this->lockChain(
                patientId: $patient->id,
                studentId: $ref?->student_id,
                subscriptionId: $ref?->subscription_id,
                taskId: $ref?->task_id,
            );
            $patient = $locked['patient'];

            // Rules in the agreed order, all after the locks.
            $this->assertMayBook($patient);
            if ($ref === null) {
                throw AppError::make('task_not_found', 404);
            }
            match ($this->directory->bookability($taskId)) {
                'not_found' => throw AppError::make('task_not_found', 404),
                'unavailable' => throw AppError::make('task_unavailable', 409),
                'ok' => null,
            };

            $freed = $this->waitlist->patientBooked($patient, $locked['task']->definition->task_name);

            return $this->place($locked);
        }, self::ATTEMPTS);

        if ($freed !== null) {
            $this->waitlist->fillTask($freed);
        }
        BookingCreated::dispatch($booking);

        return $booking;
    }

    /**
     * «تأكيد المقعد»: the offered seat becomes an ordinary pending booking, and only now the student hears
     * of it. When the time is over or the seat is gone, that is written first (committed), then refused.
     */
    public function confirmOffer(Patient $patient, int $entryId): Booking
    {
        $taskId = $this->waitlist->owned($patient, $entryId)->task_id;
        $ref = $taskId === null ? null : Task::query()
            ->join('subscriptions', 'subscriptions.id', '=', 'tasks.subscription_id')
            ->where('tasks.id', $taskId)
            ->first(['tasks.subscription_id', 'subscriptions.student_id']);

        $result = DB::transaction(function () use ($patient, $entryId, $taskId, $ref) {
            $locked = $this->lockChain($patient->id, $ref?->student_id, $ref?->subscription_id, $ref ? $taskId : null);
            $entry = WaitlistEntry::whereKey($entryId)->lockForUpdate()->firstOrFail();

            if ($entry->isPastOffer()) {
                $this->waitlist->end($entry, WaitlistEntry::LAPSED);
                if ($locked['task']) {
                    $this->waitlist->offerOn($locked['task']);
                }

                return 'offer_expired';
            }
            if ($entry->status !== WaitlistEntry::OFFERED || $entry->task_id !== $taskId) {
                return 'offer_not_open';
            }
            $this->assertMayBook($locked['patient']);
            if ($locked['task'] === null || $this->directory->bookability($taskId) === 'not_found') {
                $this->waitlist->withdraw($entry);

                return 'offer_withdrawn';
            }

            // The seat is this patient's: it goes from the offer to the booking under the task's lock.
            $this->waitlist->end($entry, WaitlistEntry::CONFIRMED);
            $booking = $this->place($locked);
            $entry->update(['booking_id' => $booking->id]);

            return $booking;
        }, self::ATTEMPTS);

        if (is_string($result)) {
            throw AppError::make($result, 409);
        }
        BookingCreated::dispatch($result);

        return $result;
    }

    /** From pending or accepted. Counts toward the patient's monthly limit. */
    public function cancelByPatient(Patient $patient, int $bookingId, string $reason): array
    {
        $info = [];
        $booking = $this->act($this->idsFor($bookingId, patientId: $patient->id), function (Booking $booking, array $locked) use ($reason, &$info) {
            $this->assertStatus($booking, [Booking::PENDING, Booking::ACCEPTED]);

            $booking->update([
                'status' => Booking::CANCELLED,
                'cancelled_by' => 'patient',
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $this->contacts->bookingSettled($booking);
            $this->sync($locked);

            // Derived from bookings, under the patient lock: exact even with parallel requests.
            $count = $this->cancellations->countFor($locked['patient']);
            if ($count >= $this->cancellations->limit()) {
                $locked['patient']->forceFill(['booking_blocked_until' => $this->cancellations->blockedUntil()])->save();
            }
            $info = [
                'cancellations_this_month' => $count,
                'limit' => $this->cancellations->limit(),
                'booking_blocked_until' => $locked['patient']->booking_blocked_until?->isFuture() ? $locked['patient']->booking_blocked_until : null,
            ];

            return new BookingCancelled($booking);
        });

        return [$booking, $info];
    }

    /** Only on an accepted or done booking; one open report per booking. */
    public function report(Patient $patient, int $bookingId, string $type, string $note): PatientReport
    {
        $ids = $this->idsFor($bookingId, patientId: $patient->id) ?? throw AppError::notFound();

        return DB::transaction(function () use ($ids, $type, $note) {
            $locked = $this->lockChain(patientId: $ids->patient_id, bookingId: $ids->booking_id);
            $booking = $locked['booking'];

            $this->assertStatus($booking, [Booking::ACCEPTED, Booking::DONE]);
            if ($booking->reports()->where('status', 'open')->exists()) {
                throw AppError::make('report_already_open', 409);
            }

            return PatientReport::create([
                'booking_id' => $booking->id,
                'patient_id' => $booking->patient_id,
                'student_id' => $booking->student_id,
                'type' => $type,
                'note' => $note,
                'status' => 'open',
            ]);
        }, self::ATTEMPTS);
    }

    // ---- student ------------------------------------------------------------------------

    public function accept(Student $student, int $bookingId): Booking
    {
        return $this->act($this->idsFor($bookingId, studentId: $student->id), function (Booking $booking, array $locked) {
            $this->assertStatus($booking, [Booking::PENDING]);
            // A credit that expired or was put on hold meanwhile can't take new patients.
            if (! $locked['subscription']->isUsable()) {
                throw AppError::make('subscription_not_usable', 409);
            }
            $booking->update(['status' => Booking::ACCEPTED, 'responded_at' => now()]);
            $this->contacts->bookingAnswered($booking);
            $this->sync($locked);

            return new BookingAccepted($booking);
        });
    }

    public function reject(Student $student, int $bookingId, string $reason): Booking
    {
        return $this->act($this->idsFor($bookingId, studentId: $student->id), function (Booking $booking, array $locked) use ($reason) {
            $this->assertStatus($booking, [Booking::PENDING]);
            $booking->update(['status' => Booking::REJECTED, 'rejection_reason' => $reason, 'responded_at' => now()]);
            $this->contacts->bookingAnswered($booking);
            $this->sync($locked);

            return new BookingRejected($booking);
        });
    }

    /** The student breaks a confirmed booking. Frees the seat; never counts against the patient. */
    public function cancelByStudent(Student $student, int $bookingId, string $reason): Booking
    {
        return $this->act($this->idsFor($bookingId, studentId: $student->id), function (Booking $booking, array $locked) use ($reason) {
            $this->assertStatus($booking, [Booking::ACCEPTED]);
            $booking->update([
                'status' => Booking::CANCELLED,
                'cancelled_by' => 'student',
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $this->contacts->bookingAnswered($booking);
            $this->sync($locked);

            return new BookingCancelled($booking);
        });
    }

    /** accepted -> done. The seat stays used. */
    public function complete(Student $student, int $bookingId): Booking
    {
        return $this->act($this->idsFor($bookingId, studentId: $student->id), function (Booking $booking, array $locked) {
            $this->assertStatus($booking, [Booking::ACCEPTED]);
            $booking->update(['status' => Booking::DONE]);
            $this->sync($locked);

            return new BookingCompleted($booking);
        });
    }

    // ---- expiry -------------------------------------------------------------------------

    /**
     * Marks one pending booking past expires_at as expired. Returns false when it is no
     * longer pending or not yet due (already handled, accepted meanwhile...): idempotent.
     */
    public function expire(int $bookingId): bool
    {
        $ids = $this->idsFor($bookingId);
        if ($ids === null) {
            return false;
        }

        $booking = DB::transaction(function () use ($ids) {
            $locked = $this->lockChainFor($ids);
            $booking = $locked['booking'];
            if (! $booking->isPendingPastExpiry()) {
                return null;
            }
            $this->markExpired($booking, $locked);

            return $booking;
        }, self::ATTEMPTS);

        if ($booking === null) {
            return false;
        }
        BookingExpired::dispatch($booking);

        return true;
    }

    // ---- internals ----------------------------------------------------------------------

    /**
     * Runs one transition on a booking. A pending booking found past expires_at is marked
     * expired and COMMITTED first; only then is 409 booking_expired returned (a throw
     * inside the transaction would roll the expiry back).
     */
    private function act(?object $ids, Closure $transition): Booking
    {
        if ($ids === null) {
            throw AppError::notFound();
        }

        [$booking, $event, $expired] = DB::transaction(function () use ($ids, $transition) {
            $locked = $this->lockChainFor($ids);
            $booking = $locked['booking'];

            if ($booking->isPendingPastExpiry()) {
                $this->markExpired($booking, $locked);

                return [$booking, new BookingExpired($booking), true];
            }

            return [$booking, $transition($booking, $locked), false];
        }, self::ATTEMPTS);

        event($event);

        if ($expired) {
            throw AppError::make('booking_expired', 409, extra: ['status' => Booking::EXPIRED]);
        }

        return $booking;
    }

    private function markExpired(Booking $booking, array $locked): void
    {
        $booking->update(['status' => Booking::EXPIRED]);
        $this->contacts->bookingSettled($booking);
        $this->sync($locked);
    }

    private function assertMayBook(Patient $patient): void
    {
        if ($patient->booking_blocked_until?->isFuture()) {
            throw AppError::make('booking_blocked', 403, replace: ['until' => $patient->booking_blocked_until->setTimezone(config('booking.business_timezone'))->format('Y-m-d H:i')],
                extra: ['blocked_until' => $patient->booking_blocked_until->toJSON()]);
        }
        if ($patient->medical_profile_completed_at === null) {
            throw AppError::make('medical_profile_required', 422);
        }
        if (Booking::where('patient_id', $patient->id)->activeForPatient()->exists()) {
            throw AppError::make('active_booking_exists', 409);
        }
    }

    /** The pending booking itself. Every rule was checked, and the whole chain is locked. */
    private function place(array $locked): Booking
    {
        $booking = Booking::create([
            'task_id' => $locked['task']->id,
            'patient_id' => $locked['patient']->id,
            'student_id' => $locked['student']->id,
            'status' => Booking::PENDING,
            'expires_at' => now()->addHours((int) config('booking.pending_expiry_hours')),
        ]);
        $this->contacts->newBooking($booking);
        $this->sync($locked);

        return $booking;
    }

    /**
     * Task status / filled_patients, then course completion, then a seat that became free goes to the first
     * patient waiting for it. Caller holds subscription + task locks.
     */
    private function sync(array $locked): void
    {
        $locked['task']?->syncStatus();
        if ($locked['subscription']) {
            $this->progress->sync($locked['subscription']);
        }
        if ($locked['task']) {
            $this->waitlist->offerOn($locked['task']);
        }
    }

    private function assertStatus(Booking $booking, array $allowed): void
    {
        if (! in_array($booking->status, $allowed, true)) {
            $status = $booking->effectiveStatus();
            throw AppError::make('invalid_booking_state', 409,
                replace: ['status' => trans("booking.status.{$status}", [], 'ar')],
                extra: ['status' => $status]);
        }
    }

    /**
     * The ids of the rows to lock, read before the transaction. Scoped to the owner, so
     * another user's booking is null (=> 404).
     */
    private function idsFor(int $bookingId, ?int $patientId = null, ?int $studentId = null): ?object
    {
        return Booking::query()
            ->join('tasks', 'tasks.id', '=', 'bookings.task_id')
            ->where('bookings.id', $bookingId)
            ->when($patientId !== null, fn ($q) => $q->where('bookings.patient_id', $patientId))
            ->when($studentId !== null, fn ($q) => $q->where('bookings.student_id', $studentId))
            ->toBase()
            ->first(['bookings.id as booking_id', 'bookings.patient_id', 'bookings.student_id', 'bookings.task_id', 'tasks.subscription_id']);
    }

    private function lockChainFor(object $ids): array
    {
        return $this->lockChain($ids->patient_id, $ids->student_id, $ids->subscription_id, $ids->task_id, $ids->booking_id);
    }

    /** THE lock order. Every booking operation goes through here. */
    private function lockChain(?int $patientId = null, ?int $studentId = null, ?int $subscriptionId = null, ?int $taskId = null, ?int $bookingId = null): array
    {
        $locked = ['patient' => null, 'student' => null, 'subscription' => null, 'task' => null, 'booking' => null];

        if ($patientId !== null) {
            $locked['patient'] = Patient::whereKey($patientId)->lockForUpdate()->firstOrFail();
        }
        if ($studentId !== null) {
            $locked['student'] = Student::whereKey($studentId)->lockForUpdate()->firstOrFail();
        }
        if ($subscriptionId !== null) {
            $locked['subscription'] = Subscription::whereKey($subscriptionId)->lockForUpdate()->firstOrFail();
        }
        if ($taskId !== null) {
            $locked['task'] = Task::whereKey($taskId)->lockForUpdate()->firstOrFail();
        }
        if ($bookingId !== null) {
            $locked['booking'] = Booking::whereKey($bookingId)->lockForUpdate()->firstOrFail();
        }

        return $locked;
    }
}
