<?php

return [

    // Days a manual credit (support-issued subscription) stays valid.
    'manual_credit_validity_days' => (int) env('MANUAL_CREDIT_VALIDITY_DAYS', 180),

    // Why a manual credit was needed (the card could not be used normally).
    'manual_credit_reasons' => ['qr_unreadable', 'damaged_card', 'print_error'],

    // Failed activation attempts before the activation service freezes the device (shown as x/5).
    'max_failed_attempts' => 5,

    // The per-role cap on manual credits lives in config/admin_permissions.php
    // (limits.manual_credits_per_student).

];
