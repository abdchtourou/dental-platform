<?php

namespace App\Events;

use App\Models\Booking;
use Illuminate\Foundation\Events\Dispatchable;

/** Fired after the transaction committed. No listeners yet (notifications: docs/TODO.md). */
class BookingCancelled
{
    use Dispatchable;

    public function __construct(public readonly Booking $booking) {}
}
