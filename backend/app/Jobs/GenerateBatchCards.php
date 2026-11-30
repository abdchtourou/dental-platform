<?php

namespace App\Jobs;

use App\Models\Batch;
use App\Models\Card;
use App\Services\Cards\BatchSecretStore;
use App\Services\Cards\CardCodeGenerator;
use App\Services\Cards\CardCodeHasher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Creates the cards of a batch in state `generating`, then moves it to `generated`.
 *
 * Safe to run more than once (retries, duplicate dispatch):
 *  1. Codes are generated ONCE and written to the encrypted secrets file before any
 *     card row is inserted. A retry re-reads that file instead of inventing new codes,
 *     so the printed codes always match the stored hashes.
 *  2. Rows go in with insertOrIgnore; unique(batch_id, serial_no) skips rows that a
 *     previous attempt already inserted.
 *  3. WithoutOverlapping stops two workers from generating the same batch at once.
 *
 * The job payload holds only the batch id. Never log codes or hashes from here.
 */
class GenerateBatchCards implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public int $batchId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping("generate-batch-{$this->batchId}"))->releaseAfter(30)->expireAfter(900)];
    }

    public function handle(CardCodeHasher $hasher, CardCodeGenerator $generator, BatchSecretStore $secrets): void
    {
        $batch = Batch::with('university')->find($this->batchId);

        // Not approved yet, already generated, or gone: nothing to do.
        if (! $batch || $batch->state !== Batch::GENERATING) {
            return;
        }

        $rows = $secrets->exists($batch->id)
            ? $secrets->get($batch->id)
            : $this->createSecrets($batch, $generator, $secrets);

        $prefix = $batch->university->prefix;
        $now = now();

        foreach (array_chunk($rows, (int) config('cards.generation_chunk')) as $chunk) {
            $this->insertChunk(array_map(fn (array $row) => [
                'batch_id' => $batch->id,
                'serial_no' => $row[0],
                'serial' => Batch::formatSerial($prefix, $row[0]),
                'activation_code_hash' => $hasher->hash($row[1]),
                'backup_code_hash' => $hasher->hash($row[2]),
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk), $batch->id);
        }

        DB::transaction(function () use ($batch) {
            $locked = Batch::whereKey($batch->id)->lockForUpdate()->first();

            if ($locked->state !== Batch::GENERATING) {
                return;
            }

            $count = $locked->cards()->count();
            if ($count !== $locked->quantity) {
                throw new \RuntimeException("Batch {$locked->id}: expected {$locked->quantity} cards, found {$count}");
            }

            $locked->assertCanTransitionTo(Batch::GENERATED);
            $locked->update(['state' => Batch::GENERATED]);
        });
    }

    public function failed(\Throwable $e): void
    {
        // Batch stays in `generating`; it is safe to dispatch this job again.
        Log::error('Card generation failed', ['batch_id' => $this->batchId, 'error' => $e->getMessage()]);
    }

    private function createSecrets(Batch $batch, CardCodeGenerator $generator, BatchSecretStore $secrets): array
    {
        if ($batch->cards()->exists()) {
            // Rows without their secrets file can never be printed; refuse to guess.
            throw new \RuntimeException("Batch {$batch->id} has cards but no secrets file; disable it and create a new batch");
        }

        $rows = [];
        for ($serialNo = $batch->serial_start; $serialNo <= $batch->serialEnd(); $serialNo++) {
            $rows[] = [$serialNo, $generator->activationCode(), $generator->backupCode()];
        }

        $secrets->put($batch->id, $rows);

        return $rows;
    }

    private function insertChunk(array $rows, int $batchId): void
    {
        try {
            Card::insertOrIgnore($rows);
        } catch (QueryException $e) {
            // QueryException messages contain the SQL bindings (the hashes). Don't let them reach logs.
            throw new \RuntimeException("Batch {$batchId}: inserting cards failed (SQLSTATE {$e->getCode()})");
        }
    }
}
