<?php

/*
| Booking rules. The full state machine, seat rules and lock order are in docs/booking_rules.md.
|
| A booking HOLDS A SEAT when it is accepted or done, or pending and not past expires_at
| (Booking::scopeHoldingSeat). A pending booking past expires_at stops holding its seat at
| that instant, even before `bookings:expire` has marked it expired.
|
|   seats_remaining = required_patients - count(bookings holding a seat)
|   filled_patients = count(bookings in filled_statuses)
|   a task is `closed` iff filled_patients >= required_patients
|
| The monthly cancellation limit lives in config/patients.php (monthly_cancellation_limit).
*/
return [
    // A booking in one of these statuses counts as a treated / confirmed patient.
    'filled_statuses' => ['accepted', 'done'],

    // How long the student has to answer a pending booking.
    'pending_expiry_hours' => 48,

    // When is a course (subscription) complete? (CourseProgressService, docs/booking_rules.md)
    //   all_templates: a task for EVERY template of the course, and all those tasks closed (default)
    //   added_tasks:   at least one task, and every task the student added closed (the old rule)
    // A completed course is no longer offered to patients.
    'course_completion_mode' => env('COURSE_COMPLETION_MODE', 'all_templates'),

    // Calendar months for the cancellation limit are counted in this timezone.
    'business_timezone' => 'Asia/Damascus',
];
