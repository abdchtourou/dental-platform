<?php

namespace App\Services\Admin;

use App\Models\Admin;
use App\Models\Subscription;
use App\Models\Term;
use App\Support\AppError;
use Illuminate\Support\Facades\DB;

/**
 * Terms: when the free course of each student opens and ends. No delete, like academic years.
 * Terms never overlap. A term that has ended keeps its dates: reopening it would bring back
 * courses the student may have opened again with a card.
 */
class TermService
{
    public function __construct(protected AuditLogger $audit) {}

    public function list(): array
    {
        return Term::query()->withCount('subscriptions')->orderByDesc('starts_on')->get()
            ->map(fn (Term $t) => $this->present($t))->all();
    }

    public function create(array $data, Admin $actor): array
    {
        $term = DB::transaction(function () use ($data, $actor) {
            $term = new Term($data);
            $this->assertDates($term);
            $term->save();

            $this->audit->log($actor, 'term.created', 'term', $term->id, [
                'before' => null,
                'after' => $this->dates($term),
            ]);

            return $term;
        });

        return $this->present($term->loadCount('subscriptions'));
    }

    /** A new end date moves the end of the free courses already chosen in the term. */
    public function update(Term $term, array $data, Admin $actor): array
    {
        $term = DB::transaction(function () use ($term, $data, $actor) {
            $term = Term::whereKey($term->id)->lockForUpdate()->firstOrFail();
            $before = $this->dates($term);
            $ended = $term->state() === 'ended';

            $term->fill($data);
            $after = $this->dates($term);
            if ($before === $after) {
                return $term;
            }
            if ([$before['starts_on'], $before['ends_on']] !== [$after['starts_on'], $after['ends_on']]) {
                if ($ended) {
                    throw AppError::admin('term_ended', 409);
                }
                $this->assertDates($term);
            }
            $term->save();

            if ($before['ends_on'] !== $after['ends_on']) {
                Subscription::where('source', Subscription::SOURCE_FREE)->where('term_id', $term->id)
                    ->update(['expires_at' => $term->endsAt()]);
            }
            $this->audit->log($actor, 'term.updated', 'term', $term->id, [
                'before' => array_diff_assoc($before, $after),
                'after' => array_diff_assoc($after, $before),
            ]);

            return $term;
        });

        return $this->present($term->loadCount('subscriptions'));
    }

    private function assertDates(Term $term): void
    {
        ['starts_on' => $start, 'ends_on' => $end] = $this->dates($term);

        if ($end <= $start) {
            throw AppError::admin('term_end_before_start', 422, 'ends_on');
        }
        if ($end < Term::today()) {
            throw AppError::admin('term_end_in_past', 422, 'ends_on');
        }

        // Every row is locked, so two admins saving at once are checked one after the other.
        $other = Term::query()->lockForUpdate()->get()->first(fn (Term $t) => $t->id !== $term->id
            && $t->starts_on->toDateString() <= $end && $t->ends_on->toDateString() >= $start);
        if ($other) {
            throw AppError::admin('term_overlaps', 409, 'starts_on', ['name' => $other->name_ar]);
        }
    }

    /** @return array{name_ar:string, starts_on:string, ends_on:string} */
    private function dates(Term $term): array
    {
        return [
            'name_ar' => $term->name_ar,
            'starts_on' => $term->starts_on->toDateString(),
            'ends_on' => $term->ends_on->toDateString(),
        ];
    }

    private function present(Term $term): array
    {
        return ['id' => $term->id] + $this->dates($term) + [
            'state' => $term->state(),
            'free_courses_count' => (int) $term->subscriptions_count,
            'created_at' => $term->created_at,
            'updated_at' => $term->updated_at,
        ];
    }
}
