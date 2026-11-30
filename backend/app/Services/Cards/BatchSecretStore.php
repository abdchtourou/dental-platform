<?php

namespace App\Services\Cards;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * The only place plaintext card codes ever exist after generation: one
 * encrypted file per batch on the private `card_secrets` disk, encrypted with
 * APP_KEY (AES-256 + MAC). Export (step 2b) reads it once, then deletes it.
 *
 * File content (after decryption): JSON list of [serial_no, activation_code, backup_code].
 */
class BatchSecretStore
{
    public function exists(int $batchId): bool
    {
        return $this->disk()->exists($this->path($batchId));
    }

    /** @param list<array{0:int,1:string,2:string}> $rows */
    public function put(int $batchId, array $rows): void
    {
        $tmp = $this->path($batchId).'.tmp';

        // Write then rename, so a crash never leaves a half-written file behind.
        $this->disk()->put($tmp, Crypt::encryptString(json_encode($rows, JSON_THROW_ON_ERROR)));
        $this->disk()->move($tmp, $this->path($batchId));
    }

    /** @return list<array{0:int,1:string,2:string}> */
    public function get(int $batchId): array
    {
        return json_decode(Crypt::decryptString($this->disk()->get($this->path($batchId))), true, flags: JSON_THROW_ON_ERROR);
    }

    public function delete(int $batchId): void
    {
        $this->disk()->delete([$this->path($batchId), $this->path($batchId).'.tmp']);
    }

    /** @return list<int> ids of batches that still have a secrets file */
    public function batchIds(): array
    {
        return collect($this->disk()->files())
            ->map(fn ($f) => preg_match('/^batch-(\d+)\.enc$/', $f, $m) ? (int) $m[1] : null)
            ->filter()
            ->values()
            ->all();
    }

    private function path(int $batchId): string
    {
        return "batch-{$batchId}.enc";
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('cards.secrets_disk'));
    }
}
