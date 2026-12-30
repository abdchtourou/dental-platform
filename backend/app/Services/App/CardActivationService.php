<?php

namespace App\Services\App;

use App\Events\ActivationFailed;
use App\Events\CardActivated;
use App\Exceptions\ApiException;
use App\Models\ActivationAttempt;
use App\Models\Batch;
use App\Models\Card;
use App\Models\FraudAlert;
use App\Models\LedgerEntry;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Term;
use App\Services\Admin\CardLookupService;
use App\Services\Cards\CardCodeHasher;
use App\Support\AppError;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Card activation, the critical path. One call = one attempt, always recorded.
 *
 * Checks, in this order, stopping at the first failure:
 *   1 RATE_LIMITED          student or device frozen (5 counted failures in 15 min)
 *   2 NOT_VERIFIED          student not verified
 *     FREE_COURSE_FIRST     the free course of the running term is not chosen yet
 *     MANUAL_ENTRY_BLOCKED  manual entry blocked for this serial (10 failed manual tries in 24 h)
 *   3 CODE_INVALID          no card with this serial + code (same answer for unknown serial)
 *   4 BATCH_NOT_DELIVERED / BATCH_DISABLED
 *   5 UNIVERSITY_WRONG
 *   6 PAUSED_UNIVERSITY
 *   7 EXPIRED               only if cards.activation_deadline_days is set
 *   8 USED_ALREADY
 *   9 TOO_MANY_COURSES      the card opens more courses than the student has left
 *
 * A typed code (method=manual) may come without a serial: the code alone finds the card.
 *
 * check() runs the same checks and leaves the card unused, so the student sees how many courses it opens
 * and picks them; activate() then opens exactly that many in one transaction. Only failed checks are
 * recorded: a passed one is not an activation and must not reset the failure counter.
 *
 * Never logs, audits or returns the code. activation_attempts.serial_input holds the serial only.
 */
class CardActivationService
{
    // Compared against when the serial is unknown, so both paths do the same work.
    private const DUMMY_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(
        protected CardCodeHasher $hasher,
        protected CardLookupService $cards,
        protected StudentCreditService $credits,
    ) {}

    /**
     * What the card would open for this student, without using it.
     *
     * @param  array{serial?: ?string, code: string, method: string, device_id: string, platform?: ?string}  $input
     */
    public function check(Student $student, array $input, ?string $ip): ActivationResult
    {
        return $this->attempt($student, $input, $ip, null);
    }

    /** @param array{serial?: ?string, code: string, method: string, device_id: string, platform?: ?string, course_ids: list<int>} $input */
    public function activate(Student $student, array $input, ?string $ip): ActivationResult
    {
        return $this->attempt($student, $input, $ip, array_map('intval', $input['course_ids']));
    }

    /** @param list<int>|null $courseIds null = check only */
    private function attempt(Student $student, array $input, ?string $ip, ?array $courseIds): ActivationResult
    {
        $typedSerial = trim((string) ($input['serial'] ?? ''));
        $serial = $typedSerial === '' ? null : $this->normalizeSerial($typedSerial);
        $method = $input['method'];
        $device = $input['device_id'];
        $matchedCardId = null;
        $counted = false;
        $subscriptionIds = [];

        // The attempt row is written in the same transaction as the outcome. Failures are
        // returned (not thrown), so the transaction commits and the attempt is kept.
        $result = DB::transaction(function () use ($student, $input, $courseIds, $typedSerial, $serial, $method, $device, $ip, &$matchedCardId, &$counted, &$subscriptionIds) {
            // One attempt at a time per student: the freeze count can't be raced past 5.
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            $open = $this->credits->cardCourses($student);

            // Sent again after a lost answer: the courses are already open, and that is not a wrong code.
            if ($courseIds !== null && array_intersect($courseIds, $open['held'])) {
                throw AppError::make('course_already_held', 409, 'course_ids');
            }

            // Code only: a match gives the serial, so the log and the alerts work as for any other card.
            if ($typedSerial === '') {
                $serial = $this->serialOfCode($input['code']);
            }

            $card = null;
            $result = $this->evaluate($student, $serial, $input['code'], $method, $device, $open, $card);
            $matchedCardId = $card?->id; // set only when serial + code matched
            $counted = ! $result->success && in_array($result->code, config('activation.counted_failures'), true);

            if ($result->success && $courseIds === null) {
                return ActivationResult::ok($this->preview($card, $open));
            }

            ActivationAttempt::forceCreate([
                'student_id' => $student->id,
                'card_id' => $matchedCardId,
                'serial_input' => $serial ?? mb_substr($typedSerial, 0, 32),
                'method' => $method,
                'success' => $result->success,
                'failure_code' => $result->code,
                'counted' => $counted,
                'device_id' => $device,
                'platform' => $input['platform'] ?? null,
                'ip' => $ip,
            ]);

            if ($result->success) {
                [$result, $subscriptionIds] = $this->complete($student, $card, $method, $device, $this->chosen($card, $open, $courseIds), $open['free']);
            } else {
                $this->afterFailure($student, $serial, $method, $device, $counted, $result);
            }

            if ($serial) {
                $this->alertSameCardManyAccounts($student, $serial);
            }

            return $result;
        });

        if (! $result->success) {
            ActivationFailed::dispatch($student->id, $result->code, $counted, $device);
        } elseif ($courseIds !== null) {
            CardActivated::dispatch($matchedCardId, $student->id, $subscriptionIds);
        }

        return $result;
    }

    // ---- the ordered checks ------------------------------------------------------------

    /** @param array{locked: list<int>, held: list<int>, free: ?Subscription} $open */
    private function evaluate(Student $student, ?string $serial, string $code, string $method, string $device, array $open, ?Card &$card): ActivationResult
    {
        // 1. Frozen student or device. Logged, not counted, not evaluated further.
        $until = $this->latest($this->freezeUntil('student_id', $student->id), $this->freezeUntil('device_id', $device));
        if ($until) {
            return ActivationResult::fail('RATE_LIMITED', 429, $this->secondsUntil($until));
        }

        // 2. Only verified students may activate.
        if ($student->eligibility_status !== 'verified') {
            return ActivationResult::fail('NOT_VERIFIED', 403);
        }

        // During a term the free course comes first; a card opens the others.
        if (($term = Term::current()) && ! $student->subscriptions()->where('term_id', $term->id)->exists()) {
            return ActivationResult::fail('FREE_COURSE_FIRST', 422);
        }

        // Manual entry blocked for this serial. Decided on the serial string alone, so it
        // behaves the same for serials that exist and serials that don't (no enumeration).
        if ($method === 'manual' && $serial && ($blocked = $this->manualBlockedUntil($serial))) {
            return ActivationResult::fail('MANUAL_ENTRY_BLOCKED', 423, $this->secondsUntil($blocked));
        }

        // 3. Serial + code. Unknown serial and wrong code: same answer, same amount of work.
        $candidate = $serial
            ? Card::with(['batch.university', 'batch.tier', 'batch.office'])->where('serial', $serial)->lockForUpdate()->first()
            : null;
        $storedHash = $candidate
            ? ($method === 'qr' ? $candidate->activation_code_hash : $candidate->backup_code_hash)
            : self::DUMMY_HASH;
        $matches = $this->hasher->verify($code, $storedHash);

        if (! $candidate || ! $matches) {
            return ActivationResult::fail('CODE_INVALID', 422);
        }
        $card = $candidate; // from here on, the caller holds a valid code for this card
        $batch = $card->batch;

        // 4. The batch must be at an office.
        if ($batch->state === Batch::DISABLED) {
            return ActivationResult::fail('BATCH_DISABLED', 422);
        }
        if ($batch->state !== Batch::DELIVERED) {
            return ActivationResult::fail('BATCH_NOT_DELIVERED', 422);
        }

        // 5. Same university as the student.
        if ((int) $batch->university_id !== (int) $student->university_id) {
            return ActivationResult::fail('UNIVERSITY_WRONG', 422);
        }

        // 6. University accepts activations.
        if (! $batch->university->accepts_activation) {
            return ActivationResult::fail('PAUSED_UNIVERSITY', 422);
        }

        // 7. Optional deadline after delivery (off by default).
        $days = config('cards.activation_deadline_days');
        if ($days && $batch->delivered_at && $batch->delivered_at->copy()->addDays($days)->isPast()) {
            return ActivationResult::fail('EXPIRED', 422);
        }

        // 8. Not used yet (the card row is locked, so two scans can't both pass this).
        if ($card->activated_by !== null) {
            return ActivationResult::fail('USED_ALREADY', 409);
        }

        // 9. A card is opened as a whole, so it must not hold more courses than are left.
        $count = (int) $batch->tier->course_count;
        $available = count($open['locked']) + ($open['free'] ? 1 : 0);
        if ($count > $available) {
            return ActivationResult::fail('TOO_MANY_COURSES', 422, data: ['course_count' => $count, 'available' => $available]);
        }

        return ActivationResult::ok([]);
    }

    /**
     * The free course becomes part of the card only when the locked courses alone are too few for it.
     *
     * @param  array{locked: list<int>, held: list<int>, free: ?Subscription}  $open
     */
    private function takesFree(Card $card, array $open): bool
    {
        return (int) $card->batch->tier->course_count > count($open['locked']);
    }

    /** @param array{locked: list<int>, held: list<int>, free: ?Subscription} $open */
    private function preview(Card $card, array $open): array
    {
        return [
            'serial' => $card->serial,
            'tier' => $card->batch->tier->name,
            'course_count' => (int) $card->batch->tier->course_count,
            'free_course_id' => $this->takesFree($card, $open) ? (int) $open['free']->course_id : null,
        ];
    }

    /**
     * The picked courses, if this card may open them. Thrown, not returned: the whole transaction is undone,
     * so the card stays unused.
     *
     * @param  array{locked: list<int>, held: list<int>, free: ?Subscription}  $open
     * @param  list<int>  $courseIds
     * @return list<int>
     */
    private function chosen(Card $card, array $open, array $courseIds): array
    {
        $count = (int) $card->batch->tier->course_count;
        if (count($courseIds) !== $count) {
            throw AppError::make('course_count_mismatch', 422, 'course_ids', ['count' => $count], ['course_count' => $count]);
        }

        $takesFree = $this->takesFree($card, $open);
        if (! $takesFree && $open['free'] && in_array((int) $open['free']->course_id, $courseIds, true)) {
            throw AppError::make('course_already_held', 409, 'course_ids');
        }

        $allowed = $takesFree ? [...$open['locked'], (int) $open['free']->course_id] : $open['locked'];
        if (array_diff($courseIds, $allowed)) {
            throw AppError::make('course_not_available', 422, 'course_ids');
        }

        return $courseIds;
    }

    // ---- success ------------------------------------------------------------------------

    /**
     * @param  list<int>  $courseIds
     * @return array{0: ActivationResult, 1: list<int>}
     */
    private function complete(Student $student, Card $card, string $method, string $device, array $courseIds, ?Subscription $free): array
    {
        $batch = $card->batch;
        $tier = $batch->tier;

        $card->update(['activated_by' => $student->id, 'activated_at' => now(), 'activation_method' => $method]);

        $credits = [];
        $expires = now()->addDays((int) $tier->validity_days);
        foreach ($courseIds as $courseId) {
            $fromCard = ['source' => Subscription::SOURCE_CARD, 'card_id' => $card->id];
            if ($free && (int) $free->course_id === $courseId) {
                // The same subscription, so its tasks and bookings stay. It keeps its term: the free course of
                // this term is used. A card never shortens what the student already has.
                $free->update($fromCard + ['expires_at' => $free->expires_at->max($expires)]);
                $subscription = $free;
            } else {
                $subscription = Subscription::create($fromCard + [
                    'student_id' => $student->id, 'course_id' => $courseId, 'expires_at' => $expires,
                ]);
            }
            $credits[] = ['subscription_id' => $subscription->id, 'course_id' => $subscription->course_id, 'expires_at' => $subscription->expires_at];
        }

        // Consignment offices owe us when a card is used; prepaid offices were charged at delivery.
        if ($batch->office?->deal_type === 'consignment') {
            LedgerEntry::create([
                'office_id' => $batch->office_id,
                'type' => LedgerEntry::ACTIVATION,
                'amount' => (int) $tier->price - (int) $tier->office_commission,
                'ref' => $card->serial,
            ]);
        }

        $student->forceFill(['failed_attempts' => 0, 'frozen_until' => null, 'device_id' => $device])->save();

        return [ActivationResult::ok([
            'serial' => $card->serial,
            'tier' => $tier->name,
            'course_count' => (int) $tier->course_count,
            'credits' => $credits,
        ]), array_column($credits, 'subscription_id')];
    }

    // ---- failure side effects --------------------------------------------------------------

    private function afterFailure(Student $student, ?string $serial, string $method, string $device, bool $counted, ActivationResult $result): void
    {
        if ($counted) {
            $max = (int) config('activation.max_counted_failures');
            $current = (clone $this->countedFailures('student_id', $student->id))
                ->where('created_at', '>=', now()->subMinutes((int) config('activation.window_minutes')))
                ->count();

            $studentFrozenUntil = $this->freezeUntil('student_id', $student->id);
            $student->forceFill([
                'failed_attempts' => min($current, $max),
                'frozen_until' => $studentFrozenUntil ?? $student->frozen_until,
            ])->save();

            if ($current >= (int) config('activation.alerts.repeated_failures_at')) {
                $this->alert('repeated_failures', "student:{$student->id}", $student->id, 'medium',
                    "Student #{$student->id} has {$current} failed card activations in the last ".config('activation.window_minutes').' minutes.',
                    meta: ['failures' => $current, 'window_minutes' => (int) config('activation.window_minutes')]);
            }

            // A counted failure that results in a freeze is always the one that started it
            // (attempts during a freeze are refused before they can count).
            if ($studentFrozenUntil) {
                $this->alert('device_frozen', "student:{$student->id}", $student->id, 'high',
                    "Student #{$student->id} frozen until {$studentFrozenUntil->toDateTimeString()} after {$max} failed activations.", 'frozen_15m',
                    ['failures' => $max, 'frozen_until' => $studentFrozenUntil->toIso8601String()]);
            }
            if ($deviceFrozenUntil = $this->freezeUntil('device_id', $device)) {
                $this->alert('device_frozen', "device:{$device}", $student->id, 'high',
                    "Device {$device} frozen until {$deviceFrozenUntil->toDateTimeString()} after {$max} failed activations.", 'frozen_15m',
                    ['failures' => $max, 'frozen_until' => $deviceFrozenUntil->toIso8601String()]);
            }

            $deviceFailures = ActivationAttempt::where('device_id', $device)->where('counted', true)
                ->where('created_at', '>=', now()->subMinutes((int) config('activation.alerts.device_window_minutes')))
                ->count();
            if ($deviceFailures > (int) config('activation.alerts.device_many_failures_over')) {
                $this->alert('device_many_failures', "device:{$device}", $student->id, 'high',
                    "Device {$device} has {$deviceFailures} failed activations across accounts in ".config('activation.alerts.device_window_minutes').' minutes.',
                    meta: ['failures' => $deviceFailures, 'window_minutes' => (int) config('activation.alerts.device_window_minutes')]);
            }
        }

        if ($method === 'manual' && $serial && $result->code === 'CODE_INVALID' && $this->manualBlockedUntil($serial)) {
            $this->alert('card_manual_blocked', "serial:{$serial}", null, 'medium',
                "Manual entry blocked for {$serial} for ".config('activation.manual_block.block_hours').' hours after repeated wrong backup codes.', 'manual_blocked_24h',
                ['block_hours' => (int) config('activation.manual_block.block_hours')]);
        }
    }

    private function alertSameCardManyAccounts(Student $student, string $serial): void
    {
        $students = ActivationAttempt::where('serial_input', $serial)
            ->where('created_at', '>=', now()->subHours((int) config('activation.alerts.same_card_window_hours')))
            ->distinct()->count('student_id');

        if ($students >= (int) config('activation.alerts.same_card_accounts')) {
            $this->alert('same_card_multiple_accounts', "serial:{$serial}", null, 'high',
                "{$students} different students tried card {$serial} within ".config('activation.alerts.same_card_window_hours').' hours.',
                meta: ['students' => $students, 'window_hours' => (int) config('activation.alerts.same_card_window_hours')]);
        }
    }

    /** At most one OPEN alert per type and subject. */
    private function alert(string $type, string $subject, ?int $studentId, string $severity, string $details, ?string $autoAction = null, array $meta = []): void
    {
        $exists = FraudAlert::where('type', $type)->where('subject', $subject)->where('status', 'open')->exists();

        if (! $exists) {
            FraudAlert::create([
                'type' => $type, 'subject' => $subject, 'student_id' => $studentId,
                'severity' => $severity, 'details' => $details, 'meta' => $meta ?: null, 'auto_action' => $autoAction,
            ]);
        }
    }

    // ---- windows ---------------------------------------------------------------------------

    /** Counted failures of a student / device since its last successful activation. */
    private function countedFailures(string $column, int|string $value): Builder
    {
        $lastSuccessId = ActivationAttempt::where($column, $value)->where('success', true)->max('id');

        return ActivationAttempt::where($column, $value)
            ->where('counted', true)
            ->when($lastSuccessId, fn ($q) => $q->where('id', '>', $lastSuccessId));
    }

    /**
     * Frozen when the last N counted failures happened within the window; the freeze lasts
     * from the N-th (newest) one. Attempts during a freeze don't count, so they can't extend it.
     */
    private function freezeUntil(string $column, int|string $value): ?Carbon
    {
        return $this->blockedUntil(
            $this->countedFailures($column, $value),
            (int) config('activation.max_counted_failures'),
            (int) config('activation.window_minutes') * 60,
            (int) config('activation.freeze_minutes') * 60,
        );
    }

    private function manualBlockedUntil(string $serial): ?Carbon
    {
        return $this->blockedUntil(
            ActivationAttempt::where('serial_input', $serial)->where('method', 'manual')->where('failure_code', 'CODE_INVALID'),
            (int) config('activation.manual_block.failures'),
            (int) config('activation.manual_block.window_hours') * 3600,
            (int) config('activation.manual_block.block_hours') * 3600,
        );
    }

    private function blockedUntil(Builder $failures, int $threshold, int $windowSeconds, int $blockSeconds): ?Carbon
    {
        $times = (clone $failures)->orderByDesc('id')->limit($threshold)->pluck('created_at');

        if ($times->count() < $threshold) {
            return null;
        }

        $newest = Carbon::parse($times->first());
        $oldest = Carbon::parse($times->last());
        if (abs($newest->diffInSeconds($oldest)) > $windowSeconds) {
            return null;
        }

        $until = $newest->copy()->addSeconds($blockSeconds);

        return $until->isFuture() ? $until : null;
    }

    private function latest(?Carbon $a, ?Carbon $b): ?Carbon
    {
        return ($a && $b) ? $a->max($b) : ($a ?? $b);
    }

    private function secondsUntil(Carbon $until): int
    {
        return max(1, (int) ceil(now()->diffInSeconds($until, false)));
    }

    /** Serial of the one card with this backup code. Null for no card, or (practically impossible) for several. */
    private function serialOfCode(string $code): ?string
    {
        $serials = Card::where('backup_code_hash', $this->hasher->hash($code))->limit(2)->pluck('serial');

        return $serials->count() === 1 ? $serials->first() : null;
    }

    private function normalizeSerial(string $input): ?string
    {
        try {
            return $this->cards->normalize($input);
        } catch (ApiException) {
            return null; // bad format: treated like an unknown serial
        }
    }
}
