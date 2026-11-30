<?php

return [

    // A patient's OWN cancellations per calendar month (booking.business_timezone) before they are
    // blocked from booking until the 1st of next month (shown as x/3). Student cancellations,
    // rejections and expiries never count. Derived from bookings, never stored as a counter.
    'monthly_cancellation_limit' => 3,

    // Report types a patient can file against an accepted or done booking.
    'report_types' => ['student_unreachable', 'student_no_show', 'inappropriate_behavior', 'other'],

    // "Expired this week" window, in days.
    'expired_window_days' => 7,

    // Report actions an admin can take. No action ever touches the booking itself.
    'report_actions' => ['WARN', 'HIDE_CARD', 'CLOSE'],

];
