<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * State machine and seat rules: docs/booking_rules.md.
 *
 * A pending booking past expires_at is "expired" for every rule at that instant, even
 * before `bookings:expire` has written status = expired (see effectiveStatus()).
 */
class Booking extends Model
{
    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const DONE = 'done';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';
    public const EXPIRED = 'expired';

    public const STATUSES = [self::PENDING, self::ACCEPTED, self::DONE, self::REJECTED, self::CANCELLED, self::EXPIRED];

    protected $fillable = [
        'task_id', 'patient_id', 'student_id', 'status',
        'rejection_reason', 'expires_at', 'responded_at',
        'cancelled_by', 'cancelled_at', 'cancellation_reason',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'responded_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function task()
    {
        return $this->belongsTo(Task::class);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function reports()
    {
        return $this->hasMany(PatientReport::class);
    }

    // ---- the two rules every query must use -----------------------------------------

    /** Holds a seat: accepted or done, or pending and not past expires_at. */
    public function scopeHoldingSeat(Builder $query): Builder
    {
        $t = $query->getModel()->getTable();

        return $query->where(fn ($q) => $q
            ->whereIn("{$t}.status", [self::ACCEPTED, self::DONE])
            ->orWhere(fn ($p) => $p->where("{$t}.status", self::PENDING)->where("{$t}.expires_at", '>', now())));
    }

    /** Active for the patient (blocks a new booking): accepted, or pending and not past expires_at. */
    public function scopeActiveForPatient(Builder $query): Builder
    {
        $t = $query->getModel()->getTable();

        return $query->where(fn ($q) => $q
            ->where("{$t}.status", self::ACCEPTED)
            ->orWhere(fn ($p) => $p->where("{$t}.status", self::PENDING)->where("{$t}.expires_at", '>', now())));
    }

    /** Filter by the status the users see (a pending booking past expires_at is "expired"). */
    public function scopeWhereEffectiveStatus(Builder $query, string $status): Builder
    {
        $t = $query->getModel()->getTable();

        return match ($status) {
            self::PENDING => $query->where("{$t}.status", self::PENDING)->where("{$t}.expires_at", '>', now()),
            self::EXPIRED => $query->where(fn ($q) => $q
                ->where("{$t}.status", self::EXPIRED)
                ->orWhere(fn ($p) => $p->where("{$t}.status", self::PENDING)->where("{$t}.expires_at", '<=', now()))),
            default => $query->where("{$t}.status", $status),
        };
    }

    /** SQL for the effective status, for GROUP BY counts. Binds `now` once. */
    public static function effectiveStatusSql(string $table = 'bookings'): array
    {
        return ["case when {$table}.status = 'pending' and {$table}.expires_at <= ? then 'expired' else {$table}.status end", [now()]];
    }

    public function isPendingPastExpiry(): bool
    {
        return $this->status === self::PENDING && $this->expires_at->lessThanOrEqualTo(now());
    }

    public function effectiveStatus(): string
    {
        return $this->isPendingPastExpiry() ? self::EXPIRED : $this->status;
    }

    public function secondsLeft(): ?int
    {
        return $this->effectiveStatus() === self::PENDING ? max(0, (int) now()->diffInSeconds($this->expires_at, false)) : null;
    }

    /** The other side's phone is shown only once the booking is confirmed. */
    public function revealsPhones(): bool
    {
        return in_array($this->status, [self::ACCEPTED, self::DONE], true);
    }
}
