<?php

namespace App\Services\Cards;

/**
 * Random card codes from a cryptographically secure source (random_int).
 * The alphabet drops look-alike characters (0/O, 1/I/L) so codes are typable.
 */
class CardCodeGenerator
{
    // 31 symbols → ~4.95 bits of entropy per character.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Long code printed as the hidden QR under the scratch layer. */
    public function activationCode(): string
    {
        return $this->random((int) config('cards.activation_code_length'));
    }

    /** Shorter code a student can type by hand, grouped as XXXX-XXXX-XXXX. */
    public function backupCode(): string
    {
        return implode('-', str_split($this->random((int) config('cards.backup_code_length')), 4));
    }

    private function random(int $length): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $out = '';

        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }
}
