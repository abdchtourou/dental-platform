<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Jobs\GenerateBatchCards;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\LedgerEntry;
use App\Models\Office;
use App\Services\Cards\BatchExportStore;
use App\Services\Cards\BatchSecretStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Batch steps after creation: export → deliver → disable, plus retrying a stuck
 * generation. Every step locks the batch row first (lockForUpdate) inside a
 * transaction, so a double click or two admins at once can never run a step twice.
 */
class BatchLifecycleService
{
    public function __construct(
        protected AuditLogger $audit,
        protected BatchSecretStore $secrets,
        protected BatchExportStore $exports,
    ) {}

    // ---- export ----------------------------------------------------------------

    /**
     * The one irreversible step: builds the print file from the encrypted secrets,
     * moves the batch to `printed`, deletes the secrets and returns a one-time
     * signed download link. A second export is refused (409).
     *
     * @return array{batch: Batch, download_path: string, expires_at: Carbon, format: string}
     */
    public function export(Batch $batch, string $format, Admin $actor): array
    {
        $format = strtoupper($format);
        if (! in_array($format, config('cards.export_formats'), true)) {
            throw AppError::admin('export_format_not_supported', 422, 'format');
        }

        $wroteFile = false;

        try {
            [$batch, $expiresAt] = DB::transaction(function () use ($batch, $format, $actor, &$wroteFile) {
                $batch = Batch::with(['university', 'tier'])->whereKey($batch->id)->lockForUpdate()->firstOrFail();

                if ($batch->exported_at !== null) {
                    throw AppError::admin('batch_already_exported', 409, replace: ['code' => $batch->code, 'date' => $batch->exported_at->toDateTimeString()]);
                }

                $batch->assertCanTransitionTo(Batch::PRINTED); // only from `generated`

                if (! $this->secrets->exists($batch->id)) {
                    throw AppError::admin('batch_secrets_missing', 409, replace: ['code' => $batch->code]);
                }

                $this->exports->put($batch->id, $this->csv($this->secrets->get($batch->id), $batch->university->prefix));
                $wroteFile = true;

                $expiresAt = now()->addMinutes((int) config('cards.export_url_ttl'));
                $batch->update(['state' => Batch::PRINTED, 'exported_at' => now()]);

                $this->audit->log($actor, 'batch.exported', 'batch', $batch->id, [
                    'batch_code' => $batch->code,
                    'format' => $format,
                    'cards' => $batch->quantity,
                    'link_expires_at' => $expiresAt->toIso8601String(),
                ]);

                // Plaintext source is gone once the export is committed.
                DB::afterCommit(fn () => $this->secrets->delete($batch->id));

                return [$batch, $expiresAt];
            });
        } catch (\Throwable $e) {
            if ($wroteFile) {
                $this->exports->delete($batch->id); // export rolled back: drop the file it wrote
            }
            throw $e;
        }

        return [
            'batch' => $batch,
            'download_path' => URL::temporarySignedRoute(
                'admin.batches.download',
                $expiresAt,
                ['batch' => $batch->id, 'admin' => $actor->id],
                absolute: false,
            ),
            'expires_at' => $expiresAt,
            'format' => $format,
        ];
    }

    /**
     * Serves the export file once. Claiming `export_downloaded_at` with a conditional
     * UPDATE is atomic, so two clicks on the same link can't both get the file.
     *
     * @return array{filename: string, content: string}
     */
    public function download(Batch $batch, Admin $actor): array
    {
        if ($batch->export_downloaded_at !== null) {
            throw AppError::admin('export_already_downloaded', 410);
        }

        if (! $this->exports->exists($batch->id)) {
            throw AppError::admin('export_expired', 410);
        }

        $content = DB::transaction(function () use ($batch, $actor) {
            $claimed = Batch::whereKey($batch->id)
                ->whereNotNull('exported_at')
                ->whereNull('export_downloaded_at')
                ->update(['export_downloaded_at' => now()]);

            if ($claimed !== 1) {
                throw AppError::admin('export_already_downloaded', 410);
            }

            $this->audit->log($actor, 'batch.export_downloaded', 'batch', $batch->id, ['batch_code' => $batch->code]);

            return $this->exports->get($batch->id);
        });

        $this->exports->delete($batch->id);

        $batch->loadMissing('university');
        $from = Batch::formatSerial($batch->university->prefix, $batch->serial_start);
        $to = Batch::formatSerial($batch->university->prefix, $batch->serialEnd());

        return ['filename' => "{$batch->code}_{$from}_{$to}.csv", 'content' => $content];
    }

    // ---- deliver ---------------------------------------------------------------

    public function deliver(Batch $batch, ?int $officeId, Admin $actor): Batch
    {
        return DB::transaction(function () use ($batch, $officeId, $actor) {
            $batch = Batch::with(['university', 'tier'])->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            $batch->assertCanTransitionTo(Batch::DELIVERED); // only from `printed`

            if (! $batch->university->offices()->exists()) {
                throw AppError::admin(
                    'no_office',
                    409,
                    'office_id',
                    ['university' => $batch->university->name],
                );
            }

            if ($officeId === null) {
                throw AppError::admin('office_required', 422, 'office_id');
            }

            $office = Office::whereKey($officeId)->where('university_id', $batch->university_id)->first()
                ?? throw AppError::admin('office_not_in_university', 422, 'office_id');

            $batch->update(['state' => Batch::DELIVERED, 'delivered_at' => now(), 'office_id' => $office->id]);

            $ledgerAmount = null;
            if ($office->deal_type === 'prepaid') {
                // Positive = the office owes us: the card value minus the office's commission.
                $ledgerAmount = $batch->quantity * ((int) $batch->tier->price - (int) $batch->tier->office_commission);

                LedgerEntry::create([
                    'office_id' => $office->id,
                    'type' => 'delivery',
                    'amount' => $ledgerAmount,
                    'ref' => $batch->code,
                    'created_by' => $actor->id,
                ]);
            }

            $this->audit->log($actor, 'batch.delivered', 'batch', $batch->id, [
                'batch_code' => $batch->code,
                'office_id' => $office->id,
                'deal_type' => $office->deal_type,
                'ledger_amount' => $ledgerAmount,
            ]);

            return $batch;
        });
    }

    // ---- disable ---------------------------------------------------------------

    /**
     * Unactivated cards stop working; activated cards stay valid (Card::status()).
     *
     * No automatic ledger reversal (product decision). For a delivered batch at a
     * prepaid office the result also carries, as information only, how many cards
     * were never activated and the adjustment finance could post by hand via
     * POST /offices/{id}/adjustments (negative = reduces what the office owes).
     *
     * @return array{batch: Batch, unactivated_cards?: int, suggested_adjustment?: int}
     */
    public function disable(Batch $batch, ?string $reason, Admin $actor): array
    {
        return DB::transaction(function () use ($batch, $reason, $actor) {
            $batch = Batch::with(['office', 'tier'])->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->state === Batch::GENERATING) {
                throw AppError::admin('invalid_batch_state', 409, replace: ['code' => $batch->code], extra: ['stage' => $batch->state], messageKey: 'batch_still_generating');
            }
            $batch->assertCanTransitionTo(Batch::DISABLED);

            $fromState = $batch->state;
            $activated = $batch->cards()->whereNotNull('activated_at')->count();
            $unactivated = $batch->quantity - $activated;

            $hint = [];
            if ($fromState === Batch::DELIVERED && $batch->office?->deal_type === 'prepaid') {
                $hint = [
                    'unactivated_cards' => $unactivated,
                    'suggested_adjustment' => -$unactivated * ((int) $batch->tier->price - (int) $batch->tier->office_commission),
                ];
            }

            $batch->update(['state' => Batch::DISABLED, 'disabled_at' => now()]);

            $this->audit->log($actor, 'batch.disabled', 'batch', $batch->id, [
                'batch_code' => $batch->code,
                'from_state' => $fromState,
                'activated_cards_kept' => $activated,
                'cards_disabled' => $batch->cards()->whereNull('activated_at')->count(),
            ] + $hint, $reason);

            // No plaintext codes may outlive a disabled batch.
            DB::afterCommit(function () use ($batch) {
                $this->secrets->delete($batch->id);
                $this->exports->delete($batch->id);
            });

            return ['batch' => $batch] + $hint;
        });
    }

    // ---- retry generation ------------------------------------------------------

    public function retryGeneration(Batch $batch, Admin $actor): Batch
    {
        return DB::transaction(function () use ($batch, $actor) {
            $batch = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->state !== Batch::GENERATING) {
                throw AppError::admin('invalid_batch_state', 409, replace: ['code' => $batch->code], extra: ['stage' => $batch->state], messageKey: 'batch_not_stuck_generating');
            }

            $this->audit->log($actor, 'batch.generation_retried', 'batch', $batch->id, ['batch_code' => $batch->code]);

            GenerateBatchCards::dispatch($batch->id)->afterCommit();

            return $batch;
        });
    }

    // ---- housekeeping ----------------------------------------------------------

    /**
     * Scheduled every minute: deletes export files past their link lifetime and any
     * secrets file whose batch no longer needs it (anything after `generated`).
     */
    public function purgeFiles(): array
    {
        $exports = $this->exports->purgeOlderThan((int) config('cards.export_url_ttl'));

        $orphans = 0;
        $ids = $this->secrets->batchIds();
        $keep = Batch::whereIn('id', $ids)->whereIn('state', [Batch::PENDING_APPROVAL, Batch::GENERATING, Batch::GENERATED])->pluck('id')->all();

        foreach (array_diff($ids, $keep) as $id) {
            $this->secrets->delete($id);
            $orphans++;
        }

        return ['exports_deleted' => $exports, 'secrets_deleted' => $orphans];
    }

    private function csv(array $rows, string $prefix): string
    {
        $out = "serial,activation_code,backup_code\n";

        foreach ($rows as [$serialNo, $activation, $backup]) {
            $out .= Batch::formatSerial($prefix, $serialNo).",{$activation},{$backup}\n";
        }

        return $out;
    }
}
