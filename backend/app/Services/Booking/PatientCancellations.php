<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The ONE source of truth for "cancellations this month": derived from the bookings
 * (cancelled_by = patient, cancelled_at in the current calendar month of
 * booking.business_timezone). No counter column, so it is right even if no scheduled
 * job ever runs. The patient app, the admin patient list and the stats all read it here.
 */
class PatientCancellations
{
    public function limit(): int
    {
        return (int) config('patients.monthly_cancellation_limit');
    }

    /** [first instant of this month, first instant of next month], in the app timezone. */
    public function currentMonth(): array
    {
        $local = CarbonImmutable::now(config('booking.business_timezone'))->startOfMonth();

        return [$local->setTimezone(config('app.timezone')), $local->addMonthNoOverflow()->setTimezone(config('app.timezone'))];
    }

    /** When a patient who just reached the limit may book again: the 1st of next month, 00:00 local. */
    public function blockedUntil(): CarbonImmutable
    {
        return $this->currentMonth()[1];
    }

    public function countFor(Patient|int $patient): int
    {
        return $this->query()->where('bookings.patient_id', $patient instanceof Patient ? $patient->id : $patient)->count();
    }

    /** Correlated sub-select for patient lists: ->addSelect(['x' => $this->countSubquery()]). */
    public function countSubquery(): Builder
    {
        return $this->query()->selectRaw('count(*)')->whereColumn('bookings.patient_id', 'patients.id');
    }

    private function query(): Builder
    {
        [$from, $to] = $this->currentMonth();

        return Booking::query()
            ->where('bookings.cancelled_by', 'patient')
            ->where('bookings.cancelled_at', '>=', $from)
            ->where('bookings.cancelled_at', '<', $to);
    }
}
