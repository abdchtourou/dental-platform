<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Admin;
use App\Models\Office;
use App\Models\University;
use App\Support\Pagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OfficeService
{
    public function __construct(protected AuditLogger $audit) {}

    // ---- read ------------------------------------------------------------------

    /** Offices of one university (unpaginated, as before) with balance and overdue flag. */
    public function listForUniversity(University $university): array
    {
        return $this->withFinance($university->offices()->getQuery())
            ->orderBy('id')
            ->get()
            ->map(fn (Office $o) => $this->present($o))
            ->all();
    }

    /** All offices, paginated. Filters: university_id, overdue (bool), credit_owed (bool), q (office name). */
    public function list(array $params): array
    {
        $query = $this->withFinance(Office::query()->with('university:id,name'))
            ->when($params['university_id'] ?? null, fn ($q, $id) => $q->where('university_id', $id))
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $term) => $q->where('name', 'like', $term))
            ->when(array_key_exists('overdue', $params) && $params['overdue'] !== null, fn ($q) => $params['overdue']
                ? $this->applyOverdue($q)
                : $q->whereNot(fn ($w) => $this->applyOverdue($w)))
            ->when(array_key_exists('credit_owed', $params) && $params['credit_owed'] !== null, fn ($q) => $q->whereRaw(
                '(select coalesce(sum(amount), 0) from ledger_entries where ledger_entries.office_id = offices.id) '.($params['credit_owed'] ? '<' : '>=').' 0'
            ))
            ->orderBy('id');

        return Pagination::paginate($query, $params, fn (Office $o) => $this->present($o) + [
            'university' => $o->university->only(['id', 'name']),
        ]);
    }

    public function show(Office $office): array
    {
        $office = $this->withFinance(Office::whereKey($office->id)->with('university:id,name'))->firstOrFail();

        return $this->present($office) + [
            'university' => $office->university->only(['id', 'name']),
            'cards_received' => $this->cardsReceived($office),
        ];
    }

    // ---- write -----------------------------------------------------------------

    public function create(University $university, array $data, Admin $actor): Office
    {
        return DB::transaction(function () use ($university, $data, $actor) {
            $office = $university->offices()->create($data);

            $this->audit->log($actor, 'office.created', 'office', $office->id, $data + ['university_id' => $university->id]);

            return $office->refresh();
        });
    }

    public function update(Office $office, array $data, Admin $actor): Office
    {
        return DB::transaction(function () use ($office, $data, $actor) {
            $office = Office::whereKey($office->id)->lockForUpdate()->firstOrFail();

            // The deal type decides how deliveries hit the ledger; switching it
            // after cards were handed over would make the balance inconsistent.
            if (
                isset($data['deal_type'])
                && $data['deal_type'] !== $office->deal_type
                && $office->batches()->exists()
            ) {
                throw AppError::admin('deal_type_locked', 409, 'deal_type');
            }

            $office->fill($data);

            return $this->audit->saveWithDiff($actor, $office, 'office.updated', 'office');
        });
    }

    // ---- finance helpers (shared with OfficeLedgerService) -----------------------

    /** Balance and the overdue reference date as subqueries: one query for any number of offices. */
    public function withFinance(Builder $query): Builder
    {
        return $query
            ->withSum('ledgerEntries as balance', 'amount')
            ->withMin('ledgerEntries as first_entry_at', 'created_at');
    }

    public function present(Office $office): array
    {
        $balance = (int) ($office->balance ?? 0);
        $since = $this->settlementReference($office);
        $days = (int) config('finance.office_overdue_days');

        return $office->only(['id', 'university_id', 'name', 'deal_type', 'last_settlement_at', 'created_at', 'updated_at']) + [
            'balance' => $balance,
            'overdue' => $balance > 0 && $since !== null && $since->lt(now()->subDays($days)),
            // We owe the office (e.g. after an overpayment): money to refund or offset.
            'credit_owed' => $balance < 0,
            'days_since_settlement' => $since ? (int) floor($since->diffInDays(now())) : null,
            // `overdue` = balance > 0 and no settlement for more than this many days (config finance.office_overdue_days).
            'overdue_after_days' => $days,
        ];
    }

    public function cardsReceived(Office $office): int
    {
        return (int) $office->batches()->whereNotNull('delivered_at')->sum('quantity');
    }

    /** Last settlement, or — if the office never paid — its oldest ledger entry. */
    private function settlementReference(Office $office): ?Carbon
    {
        if ($office->last_settlement_at) {
            return $office->last_settlement_at;
        }

        return $office->first_entry_at ? Carbon::parse($office->first_entry_at) : null;
    }

    /** SQL version of the overdue rule (list filter, nav badge, dashboard). */
    public function applyOverdue($query)
    {
        $cutoff = now()->subDays((int) config('finance.office_overdue_days'));

        return $query
            ->whereRaw('(select coalesce(sum(amount), 0) from ledger_entries where ledger_entries.office_id = offices.id) > 0')
            ->whereRaw(
                'coalesce(offices.last_settlement_at, (select min(created_at) from ledger_entries where ledger_entries.office_id = offices.id)) < ?',
                [$cutoff->toDateTimeString()],
            );
    }
}
