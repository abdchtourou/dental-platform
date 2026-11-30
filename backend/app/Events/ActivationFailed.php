<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** An activation attempt failed (fired after commit). Never carries the code. No listeners yet. */
class ActivationFailed
{
    use Dispatchable;

    public function __construct(
        public readonly int $studentId,
        public readonly string $failureCode,
        public readonly bool $counted,
        public readonly ?string $deviceId,
    ) {}
}
