<?php

namespace App\Services\Admin;

use App\Models\Booking;
use App\Models\Patient;
use App\Models\PatientReport;
use App\Services\Booking\PatientCancellations;
use App\Support\Pagination;

/** Read-only patient views. Admins never change bookings. */
class PatientService
{
    public function __construct(protected PatientCancellations $cancellations) {}

    public function stats(): array
    {
        $window = (int) config('patients.expired_window_days');

        return [
            'registered_patients' => Patient::count(),
            // accepted + pending not past expires_at (Booking::scopeActiveForPatient)
            'active_bookings' => Booking::activeForPatient()->count(),
            // includes pending bookings past expires_at that the job hasn't marked yet
            'expired_last_7_days' => Booking::whereEffectiveStatus(Booking::EXPIRED)
                ->whereBetween('expires_at', [now()->subDays($window), now()])
                ->count(),
            'open_reports' => PatientReport::where('status', 'open')->count(),
        ];
    }

    /** q searches name, phone and city. Fixed number of queries per page. */
    public function list(array $params): array
    {
        $limit = $this->cancellations->limit();
        [$effectiveSql, $effectiveBindings] = Booking::effectiveStatusSql();

        $query = Patient::query()
            ->with('medicalConditions:id,name')
            ->addSelect(['monthly_cancellations' => $this->cancellations->countSubquery()])
            ->addSelect(['last_booking_status' => Booking::query()->selectRaw($effectiveSql, $effectiveBindings)
                ->whereColumn('bookings.patient_id', 'patients.id')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->limit(1)])
            ->addSelect(['last_booking_student_id' => Booking::query()->select('student_id')
                ->whereColumn('bookings.patient_id', 'patients.id')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->limit(1)])
            ->addSelect(['last_booking_student_name' => Booking::query()
                ->join('students', 'students.id', '=', 'bookings.student_id')
                ->select('students.full_name')
                ->whereColumn('bookings.patient_id', 'patients.id')
                ->orderByDesc('bookings.created_at')->orderByDesc('bookings.id')
                ->limit(1)])
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', $term)
                ->orWhere('phone', 'like', $term)
                ->orWhere('city', 'like', $term)))
            ->orderByDesc('id');

        return Pagination::paginate($query, $params, fn (Patient $p) => [
            'id' => $p->id,
            'full_name' => $p->full_name,
            'city' => $p->city,
            'age' => $p->age,
            'gender' => $p->gender,
            'medical_alerts' => $p->medicalConditions->pluck('name')->values()->all(),
            'other_conditions_note' => $p->other_conditions_note,
            'last_booking_status' => $p->last_booking_status,
            'last_booking_student' => $p->last_booking_student_id
                ? ['id' => (int) $p->last_booking_student_id, 'full_name' => $p->last_booking_student_name]
                : null,
            'monthly_cancellations' => [
                'count' => (int) $p->monthly_cancellations,
                'limit' => $limit,
                'label' => "{$p->monthly_cancellations}/{$limit}",
            ],
            'cancellation_limit_reached' => (int) $p->monthly_cancellations >= $limit,
            // Only while it is in the future: a past date means the block is over.
            'booking_blocked_until' => $p->booking_blocked_until?->isFuture() ? $p->booking_blocked_until : null,
        ]);
    }
}
