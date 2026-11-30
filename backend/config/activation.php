<?php

/*
| Card activation service (student app, POST /api/app/v1/activations).
| All limits and fraud thresholds live here.
*/
return [

    // Freeze: N counted failures within the window freeze the student / the device.
    'max_counted_failures' => 5,
    'window_minutes' => 15,
    'freeze_minutes' => 15,

    // Failures that count toward the freeze. Everything else is logged but not counted.
    'counted_failures' => ['CODE_INVALID', 'USED_ALREADY'],

    // Per-serial protection of the weaker, hand-typed backup code (assumption, see docs).
    'manual_block' => [
        'failures' => 10,     // failed manual attempts on one serial, by anyone…
        'window_hours' => 24, // …within this window…
        'block_hours' => 24,  // …block manual entry for that serial this long (QR still works).
    ],

    'alerts' => [
        'repeated_failures_at' => 3,             // counted failures of one student (open alert)
        'device_many_failures_over' => 10,       // counted failures of one device across accounts…
        'device_window_minutes' => 15,           // …within this window
        'same_card_accounts' => 3,               // distinct students trying one serial…
        'same_card_window_hours' => 24,          // …within this window
    ],

];
