<?php

return [

    // An office is overdue when it owes us (balance > 0) and its last settlement
    // (or, if it never paid, its oldest ledger entry) is older than this many days.
    'office_overdue_days' => (int) env('OFFICE_OVERDUE_DAYS', 30),

    // Upper bound for a single payment or adjustment, in whole SYP (typo guard).
    'max_amount' => 100_000_000_000,

    'receipt_no_max_length' => 50,

];
