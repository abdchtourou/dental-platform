<?php

namespace App\Services\Cards;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * The print file of an exported batch (CSV with plaintext codes), encrypted with
 * APP_KEY on the private `card_exports` disk. It exists only between export and
 * the one-time download, or at most `cards.export_url_ttl` minutes.
 */
class BatchExportStore
{
    public function exists(int $batchId): bool
    {
        return $this->disk()->exists($this->path($batchId));
    }

    public function put(int $batchId, string $content): void
    {
        $tmp = $this->path($batchId).'.tmp';
        $this->disk()->put($tmp, Crypt::encryptString($content));
        $this->disk()->move($tmp, $this->path($batchId));
    }

    public function get(int $batchId): string
    {
        return Crypt::decryptString($this->disk()->get($this->path($batchId)));
    }

    public function delete(int $batchId): void
    {
        $this->disk()->delete([$this->path($batchId), $this->path($batchId).'.tmp']);
    }

    /** Delete export files older than the link lifetime. Returns how many were removed. */
    public function purgeOlderThan(int $minutes): int
    {
        $cutoff = now()->subMinutes($minutes)->getTimestamp();
        $removed = 0;

        foreach ($this->disk()->files() as $file) {
            if ($this->disk()->lastModified($file) < $cutoff) {
                $this->disk()->delete($file);
                $removed++;
            }
        }

        return $removed;
    }

    private function path(int $batchId): string
    {
        return "batch-{$batchId}.csv.enc";
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('cards.exports_disk'));
    }
}
