<?php

// Waiting list and «بحاجة تواصل». Rules: docs/waitlist_rules.md.
return [
    // Time to confirm an offered seat. It starts when the team presses «تم التواصل», not when the seat is found.
    'confirm_hours' => 24,

    // Students see "fewer than N" below this number, never the exact one.
    'exact_count_from' => 5,

    // Address of the patient / student website, used in the WhatsApp texts.
    'site_url' => rtrim((string) env('APP_WEB_URL', 'http://localhost:5175'), '/'),

    // Country code put in place of the leading 0 of a local mobile number.
    'phone_country_code' => '963',
];
