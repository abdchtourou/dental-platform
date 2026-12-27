<?php

namespace App\Services\Waitlist;

use App\Models\Booking;
use App\Models\Patient;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\University;
use App\Models\WaitlistEntry;
use App\Services\Patient\DoctorDirectoryService;
use App\Support\AppError;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The waiting list. Rules: docs/waitlist_rules.md.
 *
 * Lock order (extends docs/booking_rules.md):
 *     patient -> student -> subscription -> task -> booking -> waitlist entry -> contact task
 *
 * A free seat is offered under the lock of its task, so it never shows up in the search in between
 * when a booking frees it. Confirming an offer is a booking: BookingService::confirmOffer().
 */
class WaitlistService
{
    private const ATTEMPTS = 3;

    public function __construct(
        protected DoctorDirectoryService $directory,
        protected ContactQueue $contacts,
    ) {}

    // ---- patient ------------------------------------------------------------------------

    /**
     * The turn to show: the newest one while it waits, is offered or has just lapsed.
     *
     * @return array{turn: ?array, whatsapp_consent: bool}
     */
    public function current(Patient $patient): array
    {
        $entry = WaitlistEntry::where('patient_id', $patient->id)->latest('id')
            ->with(['university:id,name', 'task.subscription.student.university:id,name,city'])->first();
        $status = $entry?->effectiveStatus();

        $shown = match ($status) {
            WaitlistEntry::WAITING, WaitlistEntry::OFFERED => true,
            // Until the patient does something else.
            WaitlistEntry::LAPSED => ! Booking::where('patient_id', $patient->id)->where('created_at', '>=', $entry->offer_expires_at)->exists(),
            default => false,
        };

        return ['turn' => $shown ? $this->present($entry, $status) : null, 'whatsapp_consent' => $patient->whatsapp_consent_at !== null];
    }

    /** @param  array{treatment:string, city?:?string, university_id?:?int, whatsapp_consent?:bool}  $data */
    public function join(Patient $patient, array $data): array
    {
        $city = ($data['city'] ?? '') !== '' ? $data['city'] : null;
        $university = $data['university_id'] ?? null;

        return $this->add($patient, (bool) ($data['whatsapp_consent'] ?? false), function () use ($data, $city, $university) {
            if (! in_array($data['treatment'], $this->directory->treatments(), true)) {
                throw AppError::make('treatment_unknown', 422, 'treatment');
            }
            if ($this->directory->hasSeat($data['treatment'], $city, $university)) {
                throw AppError::make('seats_available', 409);
            }

            return ['task_name' => $data['treatment'], 'city' => $city, 'university_id' => $university];
        });
    }

    /** From a rejected or unanswered booking: a place at the front, for the same treatment and city. */
    public function joinFirst(Patient $patient, int $bookingId, bool $consent): array
    {
        return $this->add($patient, $consent, function (Patient $patient) use ($bookingId) {
            if ($this->priorityBookingId($patient) !== $bookingId) {
                throw AppError::make('queue_first_unavailable', 409);
            }
            $booking = Booking::with(['task.definition:id,task_name', 'student.university:id,city'])->findOrFail($bookingId);

            return [
                'task_name' => $booking->task->definition->task_name,
                'city' => $booking->student->university->city,
                'priority' => true,
                'from_booking_id' => $booking->id,
                // Otherwise the seat of the student who just said no would come straight back.
                'excluded_student_id' => $booking->student_id,
            ];
        });
    }

    /** The booking that may give a place at the front: the newest one, rejected or unanswered, not used yet. */
    public function priorityBookingId(Patient $patient): ?int
    {
        $booking = Booking::where('patient_id', $patient->id)->latest('id')->first();
        if ($booking === null || ! in_array($booking->effectiveStatus(), [Booking::REJECTED, Booking::EXPIRED], true)) {
            return null;
        }
        $used = WaitlistEntry::where('patient_id', $patient->id)
            ->where(fn ($q) => $q->active()->orWhere('from_booking_id', $booking->id))->exists();

        return $used ? null : $booking->id;
    }

    /** Leaves the list, or gives an offered seat to the next one. Never counts as a cancellation. */
    public function leave(Patient $patient, int $entryId): void
    {
        $taskId = $this->owned($patient, $entryId)->task_id;

        $this->withTask($taskId, function (?Task $task) use ($entryId) {
            $entry = WaitlistEntry::whereKey($entryId)->lockForUpdate()->firstOrFail();
            if (! in_array($entry->status, [WaitlistEntry::WAITING, WaitlistEntry::OFFERED], true)) {
                throw AppError::make('turn_ended', 409);
            }
            $this->end($entry, $entry->isPastOffer() ? WaitlistEntry::LAPSED : WaitlistEntry::LEFT);
            if ($task) {
                $this->offerOn($task);
            }
        }, $patient->id);

        // Offered between the first read and the locks: the job would find it too, but only a minute later.
        $now = WaitlistEntry::whereKey($entryId)->value('task_id');
        if ($now !== null && $now !== $taskId) {
            $this->fillTask($now);
        }
    }

    public function owned(Patient $patient, int $entryId): WaitlistEntry
    {
        return WaitlistEntry::where('patient_id', $patient->id)->whereKey($entryId)->first() ?? throw AppError::notFound();
    }

    /**
     * The patient booked a seat from the search. A turn for the same treatment is no longer needed, and an
     * offered seat can't be kept beside a booking. Returns the task whose offered seat is free again.
     */
    public function patientBooked(Patient $patient, string $taskName): ?int
    {
        $entry = WaitlistEntry::where('patient_id', $patient->id)->active()->lockForUpdate()->first();
        if ($entry === null || ($entry->status === WaitlistEntry::WAITING && $entry->task_name !== $taskName)) {
            return null;
        }
        $offered = $entry->status === WaitlistEntry::OFFERED ? $entry->task_id : null;
        $this->end($entry, WaitlistEntry::LEFT);

        return $offered;
    }

    // ---- offers -------------------------------------------------------------------------

    /** Offers every free seat of the task to the next patients. The caller holds the task's lock. */
    public function offerOn(Task $task): void
    {
        $skip = [];
        while ($this->directory->bookability($task->id) === 'ok' && ($id = $this->nextFor($task, $skip)) !== null) {
            $skip[] = $id;
            $entry = WaitlistEntry::whereKey($id)->lockForUpdate()->first();
            // Another task may have taken this patient while we waited for the lock.
            if ($entry?->status !== WaitlistEntry::WAITING) {
                continue;
            }
            $entry->update(['status' => WaitlistEntry::OFFERED, 'task_id' => $task->id, 'offered_at' => now()]);
            $this->contacts->seatOffered($entry);
        }
    }

    public function fillTask(int $taskId): void
    {
        $this->withTask($taskId, fn (?Task $task) => $task && $this->offerOn($task));
    }

    /** Takes an offer back without losing the patient's place: the seat is gone (task deleted, card hidden…). */
    public function withdraw(WaitlistEntry $entry): void
    {
        $this->contacts->offerEnded($entry);
        $entry->update(['status' => WaitlistEntry::WAITING, 'task_id' => null, 'offered_at' => null, 'contacted_at' => null, 'offer_expires_at' => null]);
    }

    /** Before a task is deleted. The caller holds the task's lock. */
    public function withdrawAll(Task $task): void
    {
        WaitlistEntry::where('task_id', $task->id)->where('status', WaitlistEntry::OFFERED)
            ->orderBy('id')->lockForUpdate()->get()->each(fn (WaitlistEntry $e) => $this->withdraw($e));
    }

    public function end(WaitlistEntry $entry, string $status, array $extra = []): void
    {
        $this->contacts->offerEnded($entry);
        $entry->update(['status' => $status, 'ended_at' => now()] + $extra);
    }

    /**
     * Every minute: ends offers whose 24 hours are over, takes back offers of seats that can't be booked
     * any more, then offers what is free. Safe to run twice at once (locks + re-checks).
     *
     * @return array{lapsed:int, withdrawn:int}
     */
    public function run(): array
    {
        $done = ['lapsed' => 0, 'withdrawn' => 0];

        $over = WaitlistEntry::where('status', WaitlistEntry::OFFERED)->where('offer_expires_at', '<=', now())->get(['id', 'task_id']);
        foreach ($over as $row) {
            $done['lapsed'] += $this->settle($row, fn (WaitlistEntry $e) => $e->isPastOffer(), fn ($e) => $this->end($e, WaitlistEntry::LAPSED));
        }

        $gone = WaitlistEntry::holdingSeat()
            ->where(fn ($q) => $q->whereNull('task_id')->orWhereNotIn('task_id', $this->directory->visibleTasks(requireAvailable: false)->select('tasks.id')))
            ->get(['id', 'task_id']);
        foreach ($gone as $row) {
            $done['withdrawn'] += $this->settle($row,
                fn (WaitlistEntry $e) => $e->task_id === null || $this->directory->bookability($e->task_id) === 'not_found',
                fn ($e) => $this->withdraw($e));
        }

        $names = WaitlistEntry::where('status', WaitlistEntry::WAITING)->distinct()->pluck('task_name');
        if ($names->isNotEmpty()) {
            $this->directory->visibleTasks()->whereIn('vd.task_name', $names)->orderBy('tasks.id')->pluck('tasks.id')
                ->each(fn ($id) => $this->fillTask((int) $id));
        }

        return $done;
    }

    // ---- counts for students ------------------------------------------------------------

    /**
     * Waiting patients a student of this university could treat, by treatment name.
     *
     * @return array<string,int>
     */
    public function waitingByTreatment(University $university): array
    {
        return $this->matching(WaitlistEntry::where('status', WaitlistEntry::WAITING), $university)
            ->toBase()->selectRaw('task_name, count(*) as n')->groupBy('task_name')->pluck('n', 'task_name')->map(fn ($n) => (int) $n)->all();
    }

    /** The number a student may see: null means "some, but fewer than exact_count_from". */
    public static function shownCount(int $count): ?int
    {
        return $count > 0 && $count < (int) config('waitlist.exact_count_from') ? null : $count;
    }

    // ---- internals ----------------------------------------------------------------------

    /** @param  Closure(Patient): array  $attributes  checks what is asked for, after the locks */
    private function add(Patient $patient, bool $consent, Closure $attributes): array
    {
        $entryId = DB::transaction(function () use ($patient, $consent, $attributes) {
            $patient = Patient::whereKey($patient->id)->lockForUpdate()->firstOrFail();

            if (! $consent && $patient->whatsapp_consent_at === null) {
                throw AppError::make('whatsapp_consent_required', 422, 'whatsapp_consent');
            }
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
            $old = WaitlistEntry::where('patient_id', $patient->id)->active()->lockForUpdate()->first();
            if ($old?->isPastOffer()) {
                $this->end($old, WaitlistEntry::LAPSED); // the job has not run yet
            } elseif ($old) {
                throw AppError::make('already_waiting', 409);
            }

            $values = $attributes($patient);
            if ($consent) {
                $patient->forceFill(['whatsapp_consent_at' => now()])->save();
            }

            return WaitlistEntry::create($values + ['patient_id' => $patient->id])->id;
        }, self::ATTEMPTS);

        // A place at the front may match a seat that is free with another student right now.
        $entry = WaitlistEntry::with('university')->findOrFail($entryId);
        $this->directory->visibleTasks($entry->task_name)
            ->when($entry->city, fn ($q, $city) => $q->whereIn('vst.university_id', University::select('id')->where('city', $city)))
            ->when($entry->university_id, fn ($q, $id) => $q->where('vst.university_id', $id))
            ->orderBy('tasks.id')->limit(5)->pluck('tasks.id')
            ->each(fn ($id) => $this->fillTask((int) $id));

        return $this->current($patient->refresh());
    }

    /** The first patient in line for a seat of this task who could book it now. */
    private function nextFor(Task $task, array $skip): ?int
    {
        $row = Task::query()->whereKey($task->id)
            ->join('subscriptions', 'subscriptions.id', '=', 'tasks.subscription_id')
            ->join('students', 'students.id', '=', 'subscriptions.student_id')
            ->join('course_task_definitions', 'course_task_definitions.id', '=', 'tasks.definition_id')
            ->toBase()->first(['students.id as student_id', 'students.university_id', 'course_task_definitions.task_name']);

        $query = WaitlistEntry::where('status', WaitlistEntry::WAITING)
            ->where('task_name', $row->task_name)
            ->whereNotIn('id', $skip)
            ->where(fn ($q) => $q->whereNull('excluded_student_id')->orWhere('excluded_student_id', '!=', $row->student_id))
            ->whereIn('patient_id', Patient::select('id')->whereNotNull('medical_profile_completed_at')
                ->where(fn ($q) => $q->whereNull('booking_blocked_until')->orWhere('booking_blocked_until', '<=', now())))
            ->whereNotIn('patient_id', Booking::select('patient_id')->activeForPatient());

        return $this->matching($query, University::findOrFail($row->university_id))
            ->orderByDesc('priority')->orderBy('id')->value('id');
    }

    /** Entries that accept a student of this university. */
    private function matching(Builder $query, University $university): Builder
    {
        return $query
            ->where(fn ($q) => $q->whereNull('city')->orWhere('city', $university->city))
            ->where(fn ($q) => $q->whereNull('university_id')->orWhere('university_id', $university->id));
    }

    /** One offer, re-checked under the locks; then the seat goes to the next one. */
    private function settle(WaitlistEntry $row, Closure $still, Closure $change): int
    {
        return $this->withTask($row->task_id, function (?Task $task) use ($row, $still, $change) {
            $entry = WaitlistEntry::whereKey($row->id)->lockForUpdate()->first();
            if ($entry?->status !== WaitlistEntry::OFFERED || $entry->task_id !== $row->task_id || ! $still($entry)) {
                return 0;
            }
            $change($entry);
            if ($task) {
                $this->offerOn($task);
            }

            return 1;
        });
    }

    /** Runs $work in a transaction with the locks above the entry, in the global order. */
    private function withTask(?int $taskId, Closure $work, ?int $patientId = null): mixed
    {
        $ref = $taskId === null ? null : Task::query()
            ->join('subscriptions', 'subscriptions.id', '=', 'tasks.subscription_id')
            ->where('tasks.id', $taskId)->toBase()->first(['tasks.subscription_id', 'subscriptions.student_id']);

        return DB::transaction(function () use ($taskId, $ref, $work, $patientId) {
            if ($patientId !== null) {
                Patient::whereKey($patientId)->lockForUpdate()->firstOrFail();
            }
            $task = null;
            if ($ref) {
                Student::whereKey($ref->student_id)->lockForUpdate()->first();
                Subscription::whereKey($ref->subscription_id)->lockForUpdate()->first();
                $task = Task::whereKey($taskId)->lockForUpdate()->first();
            }

            return $work($task);
        }, self::ATTEMPTS);
    }

    private function present(WaitlistEntry $entry, string $status): array
    {
        $student = $status === WaitlistEntry::WAITING ? null : $entry->task?->subscription?->student;

        return [
            'id' => $entry->id,
            'status' => $status,
            'treatment' => $entry->task_name,
            'city' => $entry->city,
            'university' => $entry->university?->only(['id', 'name']),
            'priority' => $entry->priority,
            'doctor' => $student ? ['id' => $student->id, 'full_name' => $student->full_name, 'university' => $student->university->name] : null,
            // Null while the team has not contacted the patient: the 24 hours have not started.
            'offer_expires_at' => $status === WaitlistEntry::OFFERED ? $entry->offer_expires_at : null,
            'seconds_left' => $status === WaitlistEntry::OFFERED && $entry->offer_expires_at
                ? max(0, (int) now()->diffInSeconds($entry->offer_expires_at, false)) : null,
            'created_at' => $entry->created_at,
        ];
    }
}
