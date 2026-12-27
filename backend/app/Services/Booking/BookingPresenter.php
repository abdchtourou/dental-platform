<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\MedicalCondition;
use App\Models\Patient;
use App\Services\Waitlist\WaitlistService;
use App\Support\Pagination;

/**
 * Booking lists and the two output formats. Built field by field: the other side's
 * phone appears only once the booking is accepted or done; a student's email,
 * university number and device never appear.
 */
class BookingPresenter
{
    public function __construct(protected PatientCancellations $cancellations, protected WaitlistService $waitlist) {}

    // ---- patient side ---------------------------------------------------------------------

    public function patientList(Patient $patient, array $params): array
    {
        $query = Booking::query()
            ->where('patient_id', $patient->id)
            ->with(self::patientRelations())
            ->when($params['status'] ?? null, fn ($q, $status) => $q->whereEffectiveStatus($status))
            ->orderByDesc('created_at')->orderByDesc('id');

        $first = $this->waitlist->priorityBookingId($patient);
        $page = Pagination::paginate($query, $params, fn (Booking $b) => $this->forPatient($b, $first));
        $page['meta']['cancellations_this_month'] = $this->cancellations->countFor($patient);
        $page['meta']['cancellation_limit'] = $this->cancellations->limit();
        $page['meta']['booking_blocked_until'] = $patient->booking_blocked_until?->isFuture() ? $patient->booking_blocked_until : null;

        return $page;
    }

    public function patientBooking(Patient $patient, int $id): ?Booking
    {
        return Booking::where('patient_id', $patient->id)->whereKey($id)->with(self::patientRelations())->first();
    }

    public static function patientRelations(): array
    {
        return ['task:id,definition_id', 'task.definition:id,task_name', 'student:id,full_name,phone,university_id', 'student.university:id,name,city'];
    }

    /** $queueFirst: the one booking that may give a place at the front (WaitlistService::priorityBookingId). */
    public function forPatient(Booking $b, ?int $queueFirst = null): array
    {
        $status = $b->effectiveStatus();

        return $this->common($b, $status) + [
            'doctor' => [
                'id' => $b->student->id,
                'full_name' => $b->student->full_name,
                'university' => $b->student->university->name,
                'city' => $b->student->university->city,
                'phone' => $b->revealsPhones() ? $b->student->phone : null,
            ],
            'can_cancel' => in_array($status, [Booking::PENDING, Booking::ACCEPTED], true),
            'can_report' => in_array($status, [Booking::ACCEPTED, Booking::DONE], true),
            'can_queue_first' => $b->id === $queueFirst,
        ];
    }

    // ---- student side ---------------------------------------------------------------------

    public function studentList(int $studentId, array $params): array
    {
        $query = Booking::query()
            ->where('student_id', $studentId)
            ->with(self::studentRelations())
            ->when($params['status'] ?? null, fn ($q, $status) => $q->whereEffectiveStatus($status))
            ->orderByDesc('created_at')->orderByDesc('id');

        $page = Pagination::paginate($query, $params, fn (Booking $b) => $this->forStudent($b));

        [$sql, $bindings] = Booking::effectiveStatusSql();
        $counts = Booking::where('student_id', $studentId)->toBase()
            ->selectRaw("{$sql} as s, count(*) as n", $bindings)->groupBy('s')->pluck('n', 's');
        $page['meta']['counts'] = collect(Booking::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all();

        return $page;
    }

    public static function studentRelations(): array
    {
        return [
            'task:id,definition_id', 'task.definition:id,task_name',
            'patient:id,full_name,age,gender,city,phone,other_conditions_note',
            'patient.medicalConditions:id,name',
        ];
    }

    public function forStudent(Booking $b): array
    {
        $status = $b->effectiveStatus();

        return $this->common($b, $status) + [
            'patient' => [
                'id' => $b->patient->id,
                'full_name' => $b->patient->full_name,
                'age' => (int) $b->patient->age,
                'gender' => $b->patient->gender,
                'city' => $b->patient->city,
                'medical_conditions' => $b->patient->medicalConditions->map(fn (MedicalCondition $c) => $c->name)->values()->all(),
                'other_conditions_note' => $b->patient->other_conditions_note,
                'phone' => $b->revealsPhones() ? $b->patient->phone : null,
            ],
        ];
    }

    private function common(Booking $b, string $status): array
    {
        return [
            'id' => $b->id,
            'status' => $status,
            'status_label' => trans("booking.status.{$status}", [], 'ar'),
            'task' => ['id' => $b->task->id, 'task_name' => $b->task->definition->task_name],
            'created_at' => $b->created_at,
            'expires_at' => $status === Booking::PENDING ? $b->expires_at : null,
            'seconds_left' => $b->secondsLeft(),
            'responded_at' => $b->responded_at,
            'rejection_reason' => $status === Booking::REJECTED ? $b->rejection_reason : null,
            'cancelled_by' => $status === Booking::CANCELLED ? $b->cancelled_by : null,
            'cancellation_reason' => $status === Booking::CANCELLED ? $b->cancellation_reason : null,
            'cancelled_at' => $status === Booking::CANCELLED ? $b->cancelled_at : null,
        ];
    }

    public function loadForStudent(Booking $b): array
    {
        return $this->forStudent($b->load(self::studentRelations()));
    }

    public function loadForPatient(Booking $b): array
    {
        return $this->forPatient($b->load(self::patientRelations()));
    }
}
