<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\LedgerEntry;
use App\Models\Office;
use App\Support\Pagination;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The office ledger is append-only: entries are never edited or deleted.
 * A mistake is corrected with a new `adjustment` entry of the opposite sign.
 * Balance = SUM(amount), positive = the office owes us.
 */
class OfficeLedgerService
{
    public function __construct(
        protected AuditLogger $audit,
        protected OfficeService $offices,
    ) {}

    public function ledger(Office $office, array $params): array
    {
        $query = LedgerEntry::where('office_id', $office->id)
            ->with('creator:id,full_name')
            ->orderByDesc('id');

        return ['office' => $this->offices->show($office)]
            + Pagination::paginate($query, $params, fn (LedgerEntry $e) => $this->presentEntry($e));
    }

    /**
     * Records cash collected from an office. The office row is locked for the
     * whole transaction, so two payments for the same office are applied one
     * after the other and each sees the other's effect on the balance.
     * receipt_no is unique in the database, which also covers two offices at once.
     */
    public function recordPayment(Office $office, array $data, Admin $actor): array
    {
        try {
            return DB::transaction(function () use ($office, $data, $actor) {
                $office = Office::whereKey($office->id)->lockForUpdate()->firstOrFail();

                if (LedgerEntry::where('receipt_no', $data['receipt_no'])->exists()) {
                    throw $this->receiptUsed($data['receipt_no']);
                }

                $entry = LedgerEntry::create([
                    'office_id' => $office->id,
                    'type' => LedgerEntry::PAYMENT,
                    'amount' => -$data['amount'], // money received reduces what the office owes
                    'receipt_no' => $data['receipt_no'],
                    'created_by' => $actor->id,
                ]);

                $office->forceFill(['last_settlement_at' => now()])->save();

                $balance = $this->balance($office);

                $this->audit->log($actor, 'office.payment_recorded', 'office', $office->id, [
                    'ledger_entry_id' => $entry->id,
                    'amount' => $data['amount'],
                    'receipt_no' => $data['receipt_no'],
                    'balance_after' => $balance,
                ]);

                return $this->result($entry, $balance) + ['overpayment' => $balance < 0];
            });
        } catch (UniqueConstraintViolationException) {
            // Another request with the same receipt committed between our check and our insert.
            throw $this->receiptUsed($data['receipt_no']);
        }
    }

    /** Manual correction by finance; amount is signed (+ = office owes more, − = less). */
    public function adjust(Office $office, array $data, Admin $actor): array
    {
        return DB::transaction(function () use ($office, $data, $actor) {
            $office = Office::whereKey($office->id)->lockForUpdate()->firstOrFail();

            $entry = LedgerEntry::create([
                'office_id' => $office->id,
                'type' => LedgerEntry::ADJUSTMENT,
                'amount' => $data['amount'],
                'ref' => $data['ref'] ?? null,
                'note' => $data['reason'],
                'created_by' => $actor->id,
            ]);

            $balance = $this->balance($office);

            $this->audit->log($actor, 'office.adjustment_posted', 'office', $office->id, [
                'ledger_entry_id' => $entry->id,
                'amount' => $data['amount'],
                'ref' => $data['ref'] ?? null,
                'balance_after' => $balance,
            ], $data['reason']);

            return $this->result($entry, $balance);
        });
    }

    public function balance(Office $office): int
    {
        return (int) LedgerEntry::where('office_id', $office->id)->sum('amount');
    }

    public function presentEntry(LedgerEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'type' => $entry->type,
            'amount' => (int) $entry->amount,
            'ref' => $entry->ref,
            'receipt_no' => $entry->receipt_no,
            'note' => $entry->note,
            'created_by' => $entry->creator?->only(['id', 'full_name']),
            'created_at' => $entry->created_at,
        ];
    }

    private function result(LedgerEntry $entry, int $balance): array
    {
        return ['entry' => $this->presentEntry($entry->load('creator:id,full_name')), 'balance' => $balance];
    }

    private function receiptUsed(string $receiptNo): ApiException
    {
        return AppError::admin('receipt_already_used', 409, 'receipt_no', ['receipt' => $receiptNo]);
    }
}
