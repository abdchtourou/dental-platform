<?php

namespace App\Services\Waitlist;

use App\Models\Booking;
use App\Models\ContactTask;
use App\Models\WaitlistEntry;

/** Adds and removes the lines of «بحاجة تواصل». Always called inside the transaction that caused them. */
class ContactQueue
{
    public function newBooking(Booking $booking): void
    {
        ContactTask::create(['kind' => ContactTask::NEW_BOOKING, 'student_id' => $booking->student_id, 'booking_id' => $booking->id]);
    }

    /** Accepted, rejected, or cancelled by the student: one open line per booking, whatever happens to it. */
    public function bookingAnswered(Booking $booking): void
    {
        $this->bookingSettled($booking);
        ContactTask::firstOrCreate([
            'kind' => ContactTask::BOOKING_ANSWERED, 'status' => ContactTask::OPEN,
            'patient_id' => $booking->patient_id, 'booking_id' => $booking->id,
        ]);
    }

    /** The student no longer has to answer it. */
    public function bookingSettled(Booking $booking): void
    {
        ContactTask::where('booking_id', $booking->id)->where('kind', ContactTask::NEW_BOOKING)
            ->where('status', ContactTask::OPEN)->update(['status' => ContactTask::CANCELLED]);
    }

    public function seatOffered(WaitlistEntry $entry): void
    {
        ContactTask::create(['kind' => ContactTask::SEAT_OFFERED, 'patient_id' => $entry->patient_id, 'waitlist_entry_id' => $entry->id]);
    }

    public function offerEnded(WaitlistEntry $entry): void
    {
        ContactTask::where('waitlist_entry_id', $entry->id)->where('status', ContactTask::OPEN)->update(['status' => ContactTask::CANCELLED]);
    }
}
