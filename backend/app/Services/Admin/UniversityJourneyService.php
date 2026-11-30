<?php

namespace App\Services\Admin;

use App\Models\University;
use Illuminate\Database\Eloquent\Builder;

/**
 * The 7-step setup journey of a university. Always computed, never stored.
 *
 *   1 course     ≥1 course
 *   2 tier       ≥1 card tier
 *   3 office     ≥1 office
 *   4 batch      ≥1 batch (any state)
 *   5 printed    a batch has been exported for print (exported_at set)
 *   6 delivered  a batch has been delivered to an office (delivered_at set)
 *                (a batch disabled before print/delivery never counts)
 *   7 activation ≥1 card of this university has been activated
 *
 * Status: activation_paused if accepts_activation = false,
 *         else operating at 7/7, else setup_in_progress.
 *
 * Each step also carries `count` (courses, tiers, offices, batches, printed batches,
 * delivered batches, activated cards) and `waiting_batches` (codes of the batches waiting
 * for that step: generated ones under `printed`, printed ones under `delivered`).
 */
class UniversityJourneyService
{
    public const STEPS = ['course', 'tier', 'office', 'batch', 'printed', 'delivered', 'activation'];

    /**
     * Adds the counts/flags the journey needs as subqueries, so a whole page of
     * universities is computed in a single query (no N+1).
     */
    public function withJourneyData(Builder $query): Builder
    {
        return $query
            ->with('waitingBatches')
            ->withCount([
                'courses', 'cardTiers as tiers_count', 'offices', 'batches',
                'batches as printed_batches_count' => fn ($q) => $q->whereNotNull('exported_at'),
                'batches as delivered_batches_count' => fn ($q) => $q->whereNotNull('delivered_at'),
                'cards as activations_count' => fn ($q) => $q->whereNotNull('cards.activated_at'),
            ])
            ->withExists([
                'batches as has_printed_batch' => fn ($q) => $q->whereNotNull('exported_at'),
                'batches as has_delivered_batch' => fn ($q) => $q->whereNotNull('delivered_at'),
                'cards as has_activation' => fn ($q) => $q->whereNotNull('cards.activated_at'),
            ]);
    }

    public function compute(University $university): array
    {
        if (! array_key_exists('activations_count', $university->getAttributes())) {
            $university = $this->withJourneyData(University::whereKey($university->getKey()))->firstOrFail();
        }

        $counts = [
            'course' => (int) $university->courses_count,
            'tier' => (int) $university->tiers_count,
            'office' => (int) $university->offices_count,
            'batch' => (int) $university->batches_count,
            'printed' => (int) $university->printed_batches_count,
            'delivered' => (int) $university->delivered_batches_count,
            'activation' => (int) $university->activations_count,
        ];
        $waiting = $university->waitingBatches->groupBy('state')->map(fn ($batches) => $batches->pluck('code')->values()->all());
        $waitingFor = [
            'printed' => $waiting[\App\Models\Batch::GENERATED] ?? [],
            'delivered' => $waiting[\App\Models\Batch::PRINTED] ?? [],
        ];

        $done = [
            'course' => $university->courses_count > 0,
            'tier' => $university->tiers_count > 0,
            'office' => $university->offices_count > 0,
            'batch' => $university->batches_count > 0,
            'printed' => (bool) $university->has_printed_batch,
            'delivered' => (bool) $university->has_delivered_batch,
            'activation' => (bool) $university->has_activation,
        ];

        $progress = count(array_filter($done));
        $total = count(self::STEPS);

        $status = match (true) {
            ! $university->accepts_activation => 'activation_paused',
            $progress === $total => 'operating',
            default => 'setup_in_progress',
        };

        return [
            'progress' => $progress,
            'total' => $total,
            'status' => $status,
            'next_step' => collect(self::STEPS)->first(fn ($step) => ! $done[$step]),
            'activations' => $counts['activation'], // activated cards of this university, all time
            'steps' => array_map(
                fn ($step, $i) => [
                    'step' => $i + 1,
                    'key' => $step,
                    'done' => $done[$step],
                    'count' => $counts[$step],
                    'waiting_batches' => $waitingFor[$step] ?? [],
                ],
                self::STEPS,
                array_keys(self::STEPS),
            ),
        ];
    }

    /** Counts shown next to the journey (requires withJourneyData or loads it). */
    public function counts(University $university): array
    {
        if (! array_key_exists('activations_count', $university->getAttributes())) {
            $university = $this->withJourneyData(University::whereKey($university->getKey()))->firstOrFail();
        }

        return [
            'courses' => (int) $university->courses_count,
            'tiers' => (int) $university->tiers_count,
            'offices' => (int) $university->offices_count,
            'batches' => (int) $university->batches_count,
            'activations' => (int) $university->activations_count,
        ];
    }
}
