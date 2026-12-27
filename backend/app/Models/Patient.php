<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Patient extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = [
        'full_name', 'age', 'gender', 'phone', 'email', 'password', 'city',
        'other_conditions_note', 'heard_from',
        // booking_blocked_until and medical_profile_completed_at: forceFill() by their services only.
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'booking_blocked_until' => 'datetime',
        'medical_profile_completed_at' => 'datetime',
        'whatsapp_consent_at' => 'datetime',
    ];

    public function medicalConditions()
    {
        return $this->belongsToMany(MedicalCondition::class, 'patient_conditions', 'patient_id', 'condition_id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function reports()
    {
        return $this->hasMany(PatientReport::class);
    }

    /** Stored trimmed and lower-cased: emails are case-insensitive identifiers. */
    protected function email(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }
}
