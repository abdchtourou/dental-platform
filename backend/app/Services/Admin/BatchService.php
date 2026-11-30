<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Jobs\GenerateBatchCards;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\CardTier;
use App\Models\University;
use App\Services\Cards\CardCodeHasher;
use App\Support\Pagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BatchService
{
    /** List filters (UI tabs) → batch states. */
    public const FILTERS = [
        'all' => null,
        'awaiting_approval' => [Batch::PENDING_APPROVAL],
        'awaiting_print' => [Batch::GENERATED],
        'awaiting_delivery' => [Batch::PRINTED],
        'at_offices' => [Batch::DELIVERED],
    ];

    public function __construct(
        protected AuditLogger $audit,
        protected CardCodeHasher $hasher,
    ) {}

    // ---- preview / create / approve ----------------------------------------

    public function preview(array $data): array
    {
        $university = University::findOrFail($data['university_id']);
        $tier = $this->tierOf($university, $data['tier_id']);

        return $this->plan($university, $tier, (int) $data['quantity']);
    }

    /**
     * One transaction: lock the university row, reserve [next_serial, next_serial + qty - 1],
     * advance next_serial, lock the prefix, create the batch. Concurrent requests for the
     * same university queue up on the row lock, so their ranges can never overlap.
     */
    public function create(array $data, Admin $actor): Batch
    {
        $this->hasher->assertConfigured(); // fail before reserving any serials

        return DB::transaction(function () use ($data, $actor) {
            $university = University::whereKey($data['university_id'])->lockForUpdate()->firstOrFail();
            $tier = $this->tierOf($university, $data['tier_id']);
            $plan = $this->plan($university, $tier, (int) $data['quantity']);

            $batch = Batch::create([
                'code' => 'tmp-'.Str::uuid(), // replaced below once the id is known
                'university_id' => $university->id,
                'tier_id' => $tier->id,
                'quantity' => $plan['quantity'],
                'serial_start' => $university->next_serial,
                'state' => $plan['requires_approval'] ? Batch::PENDING_APPROVAL : Batch::GENERATING,
                'created_by' => $actor->id,
            ]);
            $batch->update(['code' => Batch::codeFor($batch->id)]);

            $university->forceFill([
                'next_serial' => $university->next_serial + $plan['quantity'],
                'prefix_locked' => true,
            ])->save();

            $this->audit->log($actor, 'batch.created', 'batch', $batch->id, [
                'batch_code' => $batch->code,
                'university_id' => $university->id,
                'tier_id' => $tier->id,
                'quantity' => $plan['quantity'],
                'serial_from' => $plan['serial_from'],
                'serial_to' => $plan['serial_to'],
                'total_value' => $plan['total_value'],
                'state' => $batch->state,
                'locked_prefix' => $plan['first_batch'] ? $university->prefix : null,
            ]);

            if ($batch->state === Batch::GENERATING) {
                GenerateBatchCards::dispatch($batch->id)->afterCommit();
            }

            return $batch;
        });
    }

    public function approve(Batch $batch, Admin $actor): Batch
    {
        return DB::transaction(function () use ($batch, $actor) {
            $batch = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->state !== Batch::PENDING_APPROVAL) {
                throw AppError::admin('invalid_batch_state', 409, replace: ['code' => $batch->code], extra: ['stage' => $batch->state], messageKey: 'batch_not_awaiting_approval');
            }

            // Four-eyes: a large batch needs a second admin.
            if ((int) $batch->created_by === (int) $actor->id) {
                throw AppError::admin('self_approval_forbidden', 403);
            }

            $batch->assertCanTransitionTo(Batch::GENERATING);
            $batch->update(['state' => Batch::GENERATING, 'approved_by' => $actor->id]);

            $this->audit->log($actor, 'batch.approved', 'batch', $batch->id, ['batch_code' => $batch->code, 'quantity' => $batch->quantity]);

            GenerateBatchCards::dispatch($batch->id)->afterCommit();

            return $batch;
        });
    }

    // ---- read --------------------------------------------------------------

    public function list(array $params): array
    {
        $base = Batch::query()
            ->when($params['university_id'] ?? null, fn ($q, $id) => $q->where('university_id', $id))
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('code', 'like', $term)
                ->orWhereHas('university', fn ($u) => $u->where('name', 'like', $term)->orWhere('prefix', 'like', $term))));

        $byState = (clone $base)->toBase()->select('state', DB::raw('count(*) as n'))->groupBy('state')->pluck('n', 'state');
        $counts = [];
        foreach (self::FILTERS as $filter => $states) {
            $counts[$filter] = (int) ($states === null ? $byState->sum() : collect($states)->sum(fn ($s) => $byState[$s] ?? 0));
        }

        $states = self::FILTERS[$params['filter'] ?? 'all'];

        $query = $this->withListData($base)
            ->when($states, fn ($q) => $q->whereIn('state', $states))
            ->orderByDesc('id');

        return Pagination::paginate($query, $params, fn (Batch $b) => $this->present($b)) + ['counts' => $counts];
    }

    public function show(Batch $batch): array
    {
        $batch = $this->withListData(Batch::whereKey($batch->id))
            ->with(['creator:id,full_name', 'approver:id,full_name'])
            ->withCount('cards')
            ->firstOrFail();

        return $this->present($batch) + [
            'requires_approval' => $this->requiredApproval($batch),
            'stages' => $this->stages($batch),
            'cards_generated' => (int) $batch->cards_count,
            'created_by' => $batch->creator?->only(['id', 'full_name']),
            'approved_by' => $batch->approver?->only(['id', 'full_name']),
            'exported_at' => $batch->exported_at,
            'export_downloaded_at' => $batch->export_downloaded_at,
            'delivered_at' => $batch->delivered_at,
            'disabled_at' => $batch->disabled_at,
        ];
    }

    // ---- helpers -------------------------------------------------------------

    private function tierOf(University $university, int $tierId): CardTier
    {
        if (! $university->cardTiers()->exists()) {
            throw AppError::admin('university_has_no_tiers', 409, 'university_id');
        }

        return $university->cardTiers()->find($tierId)
            ?? throw AppError::admin('tier_not_in_university', 422, 'tier_id');
    }

    private function plan(University $university, CardTier $tier, int $quantity): array
    {
        $from = (int) $university->next_serial;
        $to = $from + $quantity - 1;
        $maxSerial = 10 ** (int) config('cards.serial_digits') - 1;

        if ($to > $maxSerial) {
            $left = max(0, $maxSerial - $from + 1);
            throw AppError::admin('serial_space_exhausted', 409, 'quantity', ['left' => $left, 'prefix' => $university->prefix], ['serials_left' => $left]);
        }

        $firstBatch = ! $university->prefix_locked;
        $requiresApproval = $quantity >= (int) config('cards.large_batch_threshold');

        $warnings = [];
        if ($firstBatch) {
            $warnings[] = ['code' => 'prefix_will_lock', 'message' => trans('admin.warning_prefix_will_lock', ['university' => $university->name, 'prefix' => $university->prefix], 'ar')];
        }
        if ($requiresApproval) {
            $warnings[] = ['code' => 'requires_approval', 'message' => trans('admin.warning_requires_approval', [], 'ar')];
        }
        if (! $university->accepts_activation) {
            $warnings[] = ['code' => 'activation_paused', 'message' => trans('admin.warning_activation_paused', [], 'ar')];
        }

        return [
            'university' => $university->only(['id', 'name', 'prefix']),
            'tier' => $tier->only(['id', 'name', 'price', 'office_commission', 'course_count']),
            'quantity' => $quantity,
            'serial_from' => Batch::formatSerial($university->prefix, $from),
            'serial_to' => Batch::formatSerial($university->prefix, $to),
            'total_value' => $quantity * (int) $tier->price,
            'first_batch' => $firstBatch,
            'requires_approval' => $requiresApproval,
            'warnings' => $warnings,
        ];
    }

    private function withListData($query)
    {
        return $query
            ->with(['university:id,name,prefix', 'tier:id,name,price', 'office:id,name'])
            ->withCount(['cards as activated_count' => fn ($q) => $q->whereNotNull('activated_at')]);
    }

    private function present(Batch $batch): array
    {
        $prefix = $batch->university->prefix;

        return [
            'id' => $batch->id,
            'code' => $batch->code,
            'university' => $batch->university->only(['id', 'name', 'prefix']),
            'tier' => $batch->tier->only(['id', 'name', 'price']),
            'quantity' => $batch->quantity,
            'serial_from' => Batch::formatSerial($prefix, $batch->serial_start),
            'serial_to' => Batch::formatSerial($prefix, $batch->serialEnd()),
            'total_value' => $batch->quantity * (int) $batch->tier->price,
            'stage' => $batch->state,
            'office' => $batch->office?->only(['id', 'name']),
            'activated' => ['count' => (int) $batch->activated_count, 'total' => $batch->quantity],
            'next_action' => Batch::NEXT_ACTION[$batch->state],
            'created_at' => $batch->created_at,
        ];
    }

    private function requiredApproval(Batch $batch): bool
    {
        return $batch->state === Batch::PENDING_APPROVAL
            || $batch->approved_by !== null
            // Disabled with no cards: it can only have been disabled while awaiting approval
            // (generating can't be disabled, every later stage has cards).
            || ($batch->state === Batch::DISABLED && isset($batch->cards_count) && (int) $batch->cards_count === 0);
    }

    /**
     * Stage indicator: each step is done / current / upcoming.
     * A disabled batch shows only the stages it really reached, then `disabled`.
     */
    private function stages(Batch $batch): array
    {
        $flow = [Batch::GENERATING, Batch::GENERATED, Batch::PRINTED, Batch::DELIVERED];
        if ($this->requiredApproval($batch)) {
            array_unshift($flow, Batch::PENDING_APPROVAL);
        }

        if ($batch->state === Batch::DISABLED) {
            $reached = [
                Batch::PENDING_APPROVAL => true,
                Batch::GENERATING => ! $this->requiredApproval($batch) || $batch->approved_by !== null,
                Batch::GENERATED => (int) $batch->cards_count === $batch->quantity,
                Batch::PRINTED => $batch->exported_at !== null,
                Batch::DELIVERED => $batch->delivered_at !== null,
            ];
            $flow = array_values(array_filter($flow, fn ($state) => $reached[$state]));
            $flow[] = Batch::DISABLED;
        }

        $current = array_search($batch->state, $flow, true);

        return array_map(fn ($state, $i) => [
            'key' => $state,
            'status' => $i < $current ? 'done' : ($i === $current ? 'current' : 'upcoming'),
        ], $flow, array_keys($flow));
    }
}
