<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired once a verification request is approved or rejected (after the DB commit).
 *
 * No listeners yet. Notifications hook: register a listener in
 * AppServiceProvider (Event::listen) that pushes/emails the student, using
 * `reason` (a code from config('verifications.rejection_reasons')) for rejections.
 */
class VerificationDecided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $verificationId,
        public readonly int $studentId,
        public readonly string $decision,
        public readonly ?string $reason,
    ) {}
}
