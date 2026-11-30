<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A student activated a card (fired after commit). No listeners yet (e.g. push "credits added"). */
class CardActivated
{
    use Dispatchable;

    /** @param list<int> $subscriptionIds */
    public function __construct(
        public readonly int $cardId,
        public readonly int $studentId,
        public readonly array $subscriptionIds,
    ) {}
}
