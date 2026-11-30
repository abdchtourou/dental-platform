<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after an admin acts on a patient report (after the DB commit).
 *
 * No listeners yet. Notifications hook: a listener can warn the student (WARN),
 * tell them their card is hidden (HIDE_CARD), and tell the patient the report
 * was handled (HIDE_CARD / CLOSE).
 */
class ReportActionTaken implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $reportId,
        public readonly string $action,
        public readonly int $studentId,
        public readonly int $patientId,
        public readonly int $adminId,
    ) {}
}
