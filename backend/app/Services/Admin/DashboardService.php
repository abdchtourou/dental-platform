<?php

namespace App\Services\Admin;

use App\Models\Batch;
use App\Models\Card;
use App\Models\ContactTask;
use App\Models\FraudAlert;
use App\Models\LedgerEntry;
use App\Models\Office;
use App\Models\PatientReport;
use App\Models\Student;
use App\Models\University;
use App\Models\VerificationRequest;
use Illuminate\Support\Facades\DB;

/**
 * Nav badges and the dashboard. Every number is one aggregate query, so the
 * number of queries does not grow with the amount of data.
 */
class DashboardService
{
    public const NEEDS_ACTION_ITEMS = 5;

    public function __construct(
        protected OfficeService $offices,
        protected UniversityJourneyService $journey,
    ) {}

    public function navBadges(): array
    {
        return [
            'pending_verifications' => VerificationRequest::whereNull('decision')->count(),
            'open_reports' => PatientReport::where('status', 'open')->count(),
            'open_fraud_alerts' => FraudAlert::where('status', 'open')->count(),
            'batches_to_export' => Batch::where('state', Batch::GENERATED)->count(),
            'overdue_offices' => $this->offices->applyOverdue(Office::query())->count(),
            'open_contacts' => ContactTask::where('status', ContactTask::OPEN)->count(),
        ];
    }

    public function dashboard(?int $universityId): array
    {
        return [
            'stats' => $this->stats(),
            'needs_action' => $this->needsAction(),
            'cards_pipeline' => $this->pipeline(),
            'journey' => $this->journeyPanel($universityId),
        ];
    }

    private function stats(): array
    {
        $balances = DB::query()
            ->fromSub(LedgerEntry::query()->toBase()->select('office_id', DB::raw('sum(amount) as balance'))->groupBy('office_id'), 'b')
            ->selectRaw('coalesce(sum(case when balance > 0 then balance else 0 end), 0) as owed, coalesce(sum(balance), 0) as net')
            ->first();

        // Cards of batches that reached an office (delivered, or disabled after delivery).
        $rate = Card::query()->toBase()
            ->join('batches', 'batches.id', '=', 'cards.batch_id')
            ->whereNotNull('batches.delivered_at')
            ->selectRaw('count(*) as total, sum(case when cards.activated_at is not null then 1 else 0 end) as activated')
            ->first();
        $total = (int) $rate->total;
        $activated = (int) $rate->activated;

        return [
            'activations_this_month' => Card::where('activated_at', '>=', now()->startOfMonth())->count(),
            'owed_by_offices' => (int) $balances->owed,          // sum of positive balances
            'net_office_balance' => (int) $balances->net,        // positives minus what we owe offices
            'verified_students' => Student::where('eligibility_status', 'verified')->count(),
            'activation_rate' => [
                'rate' => $total > 0 ? round($activated / $total, 4) : 0,
                'activated' => $activated,
                'delivered_cards' => $total,
            ],
        ];
    }

    /**
     * Only items with something to do; empty list when everything is clear.
     * `key` is the stable identifier; `label` is Arabic; `target` is the API list behind it;
     * `items` are the first few rows (max NEEDS_ACTION_ITEMS) so the client can show them.
     */
    private function needsAction(): array
    {
        $limit = self::NEEDS_ACTION_ITEMS;
        $batchRows = fn (string $state) => Batch::where('state', $state)->with('university:id,name')->orderBy('id')->limit($limit)->get()
            ->map(fn (Batch $b) => ['id' => $b->id, 'code' => $b->code, 'university' => $b->university->only(['id', 'name']), 'quantity' => (int) $b->quantity])->all();

        $items = [
            ['key' => 'pending_verifications', 'count' => VerificationRequest::whereNull('decision')->count(), 'target' => '/api/admin/verifications?status=pending',
                'items' => fn () => VerificationRequest::pending()->with('student:id,full_name')->limit($limit)->get()
                    ->map(fn (VerificationRequest $v) => ['id' => $v->id, 'student' => $v->student->only(['id', 'full_name']), 'submitted_at' => $v->submitted_at])->all()],
            ['key' => 'batches_to_export', 'count' => Batch::where('state', Batch::GENERATED)->count(), 'target' => '/api/admin/batches?filter=awaiting_print',
                'items' => fn () => $batchRows(Batch::GENERATED)],
            ['key' => 'batches_to_deliver', 'count' => Batch::where('state', Batch::PRINTED)->count(), 'target' => '/api/admin/batches?filter=awaiting_delivery',
                'items' => fn () => $batchRows(Batch::PRINTED)],
            ['key' => 'open_reports', 'count' => PatientReport::where('status', 'open')->count(), 'target' => '/api/admin/reports?status=open',
                'items' => fn () => PatientReport::where('status', 'open')->with(['patient:id,full_name', 'student:id,full_name'])->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get()
                    ->map(fn (PatientReport $r) => ['id' => $r->id, 'type' => $r->type, 'patient' => $r->patient->only(['id', 'full_name']), 'student' => $r->student->only(['id', 'full_name']), 'created_at' => $r->created_at])->all()],
            ['key' => 'open_fraud_alerts', 'count' => FraudAlert::where('status', 'open')->count(), 'target' => '/api/admin/fraud-alerts?status=open',
                'items' => fn () => FraudAlert::where('status', 'open')->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get()
                    ->map(fn (FraudAlert $f) => ['id' => $f->id, 'type' => $f->type, 'severity' => $f->severity, 'created_at' => $f->created_at])->all()],
            ['key' => 'overdue_offices', 'count' => $this->offices->applyOverdue(Office::query())->count(), 'target' => '/api/admin/offices?overdue=1',
                'items' => fn () => $this->offices->withFinance($this->offices->applyOverdue(Office::query())->with('university:id,name'))->orderBy('id')->limit($limit)->get()
                    ->map(fn (Office $o) => ['id' => $o->id, 'name' => $o->name, 'university' => $o->university->only(['id', 'name']), 'balance' => (int) $o->balance])->all()],
        ];

        return array_values(array_map(
            fn ($i) => ['key' => $i['key'], 'label' => trans("admin.needs_action.{$i['key']}", [], 'ar'), 'count' => $i['count'], 'target' => $i['target'], 'items' => ($i['items'])()],
            array_filter($items, fn ($i) => $i['count'] > 0),
        ));
    }

    /** generated → printed → at offices (delivered, not yet activated) → activated. Disabled batches excluded. */
    private function pipeline(): array
    {
        $rows = Card::query()->toBase()
            ->join('batches', 'batches.id', '=', 'cards.batch_id')
            ->whereIn('batches.state', [Batch::GENERATED, Batch::PRINTED, Batch::DELIVERED])
            ->groupBy('batches.state')
            ->selectRaw('batches.state as state, count(*) as cards, sum(case when cards.activated_at is not null then 1 else 0 end) as activated')
            ->get()->keyBy('state');

        $delivered = $rows[Batch::DELIVERED] ?? null;

        return [
            'generated' => (int) ($rows[Batch::GENERATED]->cards ?? 0),
            'printed' => (int) ($rows[Batch::PRINTED]->cards ?? 0),
            'at_offices' => (int) ($delivered->cards ?? 0) - (int) ($delivered->activated ?? 0),
            'activated' => (int) ($delivered->activated ?? 0),
        ];
    }

    /**
     * The selector lists every university with k/7. The selected one is the given
     * university, or by default the incomplete university with the most progress
     * (ties: lowest id); if all are complete, the first one.
     */
    private function journeyPanel(?int $universityId): array
    {
        $universities = $this->journey->withJourneyData(University::query())->orderBy('id')->get()
            ->map(fn (University $u) => ['university' => $u, 'journey' => $this->journey->compute($u)]);

        $selected = $universityId
            ? $universities->first(fn ($row) => $row['university']->id === $universityId)
            : ($universities->filter(fn ($row) => $row['journey']['progress'] < $row['journey']['total'])
                ->sortBy([fn ($a, $b) => $b['journey']['progress'] <=> $a['journey']['progress'], fn ($a, $b) => $a['university']->id <=> $b['university']->id])
                ->first() ?? $universities->first());

        return [
            'selected' => $selected ? [
                'university' => $selected['university']->only(['id', 'name', 'prefix']),
                'counts' => $this->journey->counts($selected['university']),
                'journey' => $selected['journey'],
            ] : null,
            'universities' => $universities->map(fn ($row) => [
                'id' => $row['university']->id,
                'name' => $row['university']->name,
                'progress' => $row['journey']['progress'],
                'total' => $row['journey']['total'],
                'status' => $row['journey']['status'],
            ])->values()->all(),
        ];
    }
}
