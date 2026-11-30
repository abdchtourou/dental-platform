<?php

namespace App\Services\Cards;

use App\Exceptions\ApiException;

/**
 * HMAC-SHA256 of activation/backup codes with the server-side CARD_HASH_KEY.
 *
 * Only these hashes are stored in `cards`. The future activation service will
 * call verify() with what the student scanned/typed; comparison uses hash_equals
 * (constant time). Never log the input of hash()/verify().
 */
class CardCodeHasher
{
    private const MIN_KEY_BYTES = 32;

    public function hash(string $code): string
    {
        return hash_hmac('sha256', self::normalize($code), $this->key());
    }

    public function verify(string $code, string $storedHash): bool
    {
        return hash_equals($storedHash, $this->hash($code));
    }

    /** Fails early (before reserving serials) when the key is missing or too short. */
    public function assertConfigured(): void
    {
        $this->key();
    }

    /** Case and separators don't matter when a student types a backup code. */
    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    private function key(): string
    {
        $raw = (string) config('cards.hash_key');
        $key = str_starts_with($raw, 'base64:') ? base64_decode(substr($raw, 7), true) : $raw;

        if ($key === false || strlen($key) < self::MIN_KEY_BYTES) {
            throw new ApiException(
                'card_hash_key_missing',
                'CARD_HASH_KEY is not configured (needs at least 32 random bytes). See .env.example.',
                500,
            );
        }

        return $key;
    }
}
