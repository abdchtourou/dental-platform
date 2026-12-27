<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A patient's turn for a treatment. States and rules: docs/waitlist_rules.md. */
class WaitlistEntry extends Model
{
    public const WAITING = 'waiting';

    public const OFFERED = 'offered';

    public const CONFIRMED = 'confirmed';

    public const LEFT = 'left';

    public const LAPSED = 'lapsed';

    public const STATUSES = [self::WAITING, self::OFFERED, self::CONFIRMED, self::LEFT, self::LAPSED];

    protected $fillable = [
        'patient_id', 'task_name', 'city', 'university_id', 'priority', 'from_booking_id', 'excluded_student_id',
        'status', 'task_id', 'offered_at', 'contacted_at', 'offer_expires_at', 'booking_id', 'ended_at',
    ];

    protected $attributes = ['status' => self::WAITING, 'priority' => false];

    protected $casts = [
        'priority' => 'boolean',
        'offered_at' => 'datetime',
        'contacted_at' => 'datetime',
        'offer_expires_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function task()
    {
        return $this->belongsTo(Task::class);
    }

    /** An offered seat is taken for everybody else until its time is over, even before the job has run. */
    public function scopeHoldingSeat(Builder $query): Builder
    {
        $t = $query->getModel()->getTable();

        return $query->where("{$t}.status", self::OFFERED)
            ->where(fn ($q) => $q->whereNull("{$t}.offer_expires_at")->orWhere("{$t}.offer_expires_at", '>', now()));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [self::WAITING, self::OFFERED]);
    }

    public function isPastOffer(): bool
    {
        return $this->status === self::OFFERED && $this->offer_expires_at !== null && $this->offer_expires_at->lessThanOrEqualTo(now());
    }

    public function effectiveStatus(): string
    {
        return $this->isPastOffer() ? self::LAPSED : $this->status;
    }
}
