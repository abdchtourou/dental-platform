<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person the team has to write to («بحاجة تواصل»). Exactly one of patient / student is the recipient. */
class ContactTask extends Model
{
    public const NEW_BOOKING = 'new_booking';           // to the student

    public const SEAT_OFFERED = 'seat_offered';         // to the waiting patient

    public const BOOKING_ANSWERED = 'booking_answered'; // to the patient

    public const KINDS = [self::NEW_BOOKING, self::SEAT_OFFERED, self::BOOKING_ANSWERED];

    public const OPEN = 'open';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled'; // no longer needed before anybody was contacted

    protected $fillable = ['kind', 'status', 'patient_id', 'student_id', 'booking_id', 'waitlist_entry_id', 'done_at', 'done_by'];

    protected $attributes = ['status' => self::OPEN];

    protected $casts = ['done_at' => 'datetime'];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function entry()
    {
        return $this->belongsTo(WaitlistEntry::class, 'waitlist_entry_id');
    }

    public function doneBy()
    {
        return $this->belongsTo(Admin::class, 'done_by');
    }
}
