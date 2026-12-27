<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    public const OPEN = 'open';
    public const CLOSED = 'closed';

    protected $fillable = [
        'subscription_id', 'definition_id', 'description',
        'required_patients', 'filled_patients', 'status',
    ];

    protected $casts = [
        'required_patients' => 'integer',
        'filled_patients' => 'integer',
    ];

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function definition()
    {
        return $this->belongsTo(CourseTaskDefinition::class, 'definition_id');
    }

    public function images()
    {
        return $this->hasMany(TaskImage::class)->orderBy('id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Adds seats_in_use (Booking::scopeHoldingSeat), filled_count and pending_count
     * (pending and not past expires_at): one sub-select each, no N+1. For the student's own pages: a seat
     * offered to a waiting patient is not counted, the student hears of it once the patient confirms.
     */
    public function scopeWithSeatCounts(Builder $query): Builder
    {
        return $query->withCount([
            'bookings as seats_in_use' => fn ($q) => $q->holdingSeat(),
            'bookings as filled_count' => fn ($q) => $q->whereIn('status', config('booking.filled_statuses')),
            'bookings as pending_count' => fn ($q) => $q->whereEffectiveStatus(Booking::PENDING),
        ]);
    }

    public function offers()
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /** Bookings holding a seat right now, and seats offered to waiting patients. */
    public function seatsInUse(): int
    {
        return $this->bookings()->holdingSeat()->count() + $this->offers()->holdingSeat()->count();
    }

    public function seatsRemaining(?int $seatsInUse = null): int
    {
        return max(0, $this->required_patients - ($seatsInUse ?? $this->seatsInUse()));
    }

    /**
     * Recomputes filled_patients from the bookings and sets the status:
     * closed iff filled_patients >= required_patients. Call it inside the transaction
     * that changed a booking or required_patients (the booking flow calls it too).
     */
    public function syncStatus(): static
    {
        $filled = $this->bookings()->whereIn('status', config('booking.filled_statuses'))->count();
        $status = $filled >= $this->required_patients ? self::CLOSED : self::OPEN;

        if ($this->filled_patients !== $filled || $this->status !== $status) {
            $this->forceFill(['filled_patients' => $filled, 'status' => $status])->save();
        }

        return $this;
    }
}
