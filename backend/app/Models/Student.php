<?php

namespace App\Models;

use App\Models\Concerns\HasAcademicYear;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Student extends Authenticatable
{
    use HasAcademicYear;
    use HasApiTokens;

    /**
     * Only what a student may send. Status fields (eligibility_status, rejection_reason,
     * device_id, failed_attempts, frozen_until, card_visibility) are written with
     * forceFill() by the service that owns them (security review, mass assignment).
     */
    protected $fillable = [
        'full_name', 'university_number', 'university_id', 'academic_year',
        'phone', 'email', 'password', 'heard_from',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'frozen_until' => 'datetime',
        'card_visibility' => 'boolean',
        'failed_attempts' => 'integer',
    ];

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function verificationRequests()
    {
        return $this->hasMany(VerificationRequest::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function activationAttempts()
    {
        return $this->hasMany(ActivationAttempt::class);
    }

    /** Stored trimmed and lower-cased: emails are case-insensitive identifiers. */
    protected function email(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }
}
