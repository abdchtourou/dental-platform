<?php

namespace App\Services\App;

use App\Events\ActivationFailed;
use App\Events\CardActivated;
use App\Exceptions\ApiException;
use App\Models\ActivationAttempt;
use App\Models\Batch;
use App\Models\Card;
use App\Models\Course;
use App\Models\FraudAlert;
use App\Models\LedgerEntry;
use App\Models\Student;
use App\Models\Subscription;
use App\Services\Admin\CardLookupService;
use App\Services\Cards\CardCodeHasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Card activation, the critical path. One call = one attempt, always recorded.
 *
 * Checks, in this order, stopping at the first failure:
 *   1 RATE_LIMITED          student or device frozen (5 counted failures in 15 min)
 *   2 NOT_VERIFIED          student not verified
 *     MANUAL_ENTRY_BLOCKED  manual entry blocked for this serial (10 failed manual tries in 24 h)
 *   3 CODE_INVALID          no card with this serial + code (same answer for unknown serial)
 *   4 BATCH_NOT_DELIVERED / BATCH_DISABLED
 *   5 UNIVERSITY_WRONG
 *   6 PAUSED_UNIVERSITY
 *   7 EXPIRED               only if cards.activation_deadline_days is set
 *   8 USED_ALREADY
 *
 * A typed code (method=manual) may come without a serial: the code alone finds the card. With `course_id`
 * the first credit of the card is spent on that course in the same transaction.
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

    /** @param array{serial?: ?string, code: string, method: string, device_id: string, platform?: ?string, course_id?: ?int} $input */
    public function activate(Student $student, array $input, ?string $ip): ActivationResult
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
        $result = DB::transaction(function () use ($student, $input, $typedSerial, $serial, $method, $device, $ip, &$matchedCardId, &$counted, &$subscriptionIds) {
            // One attempt at a time per student: the freeze count can't be raced past 5.
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            // Checked before the card is touched: a course that can't be opened must not use it up.
            $course = isset($input['course_id']) && $student->eligibility_status === 'verified'
                ? $this->credits->openableCourse($student, (int) $input['course_id'])
                : null;

            // Code only: a match gives the serial, so the log and the alerts work as for any other card.
            if ($typedSerial === '') {
                $serial = $this->serialOfCode($input['code']);
            }

            $card = null;
            $result = $this->evaluate($student, $serial, $input['code'], $method, $device, $card);
            $matchedCardId = $card?->id; // set only when serial + code matched
            $counted = ! $result->success && in_array($result->code, config('activation.counted_failures'), true);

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
                [$result, $subscriptionIds] = $this->complete($student, $card, $method, $device, $course);
            } else {
                $this->afterFailure($student, $serial, $method, $device, $counted, $result);
            }

            if ($serial) {
                $this->alertSameCardManyAccounts($student, $serial);
            }

            return $result;
        });

        $result->success
            ? CardActivated::dispatch($matchedCardId, $student->id, $subscriptionIds)
            : ActivationFailed::dispatch($student->id, $result->code, $counted, $device);

        return $result;
    }

    // ---- the ordered checks ------------------------------------------------------------

    private function evaluate(Student $student, ?string $serial, string $code, string $method, string $device, ?Card &$card): ActivationResult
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

        return ActivationResult::ok([]);
    }

    // ---- success ------------------------------------------------------------------------

    /** @return array{0: ActivationResult, 1: list<int>} */
    private function complete(Student $student, Card $card, string $method, string $device, ?Course $course): array
    {
        $batch = $card->batch;
        $tier = $batch->tier;

        $card->update(['activated_by' => $student->id, 'activated_at' => now(), 'activation_method' => $method]);

        $credits = [];
        for ($i = 0; $i < (int) $tier->course_count; $i++) {
            $subscription = Subscription::create([
                'student_id' => $student->id,
                'course_id' => $i === 0 ? $course?->id : null, // the others are picked later
                'source' => Subscription::SOURCE_CARD,
                'card_id' => $card->id,
                'expires_at' => now()->addDays((int) $tier->validity_days),
            ]);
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
