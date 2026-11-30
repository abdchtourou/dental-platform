<?php

namespace App\Support;

/**
 * Normalizes numbers typed on Arabic keyboards.
 *   Arabic-Indic  ٠١٢٣٤٥٦٧٨٩ (U+0660–0669)
 *   Persian       ۰۱۲۳۴۵۶۷۸۹ (U+06F0–06F9)
 * become 0–9. Leaves non-strings untouched so validation can reject them.
 */
class Digits
{
    private const MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function latin(mixed $value): mixed
    {
        return is_string($value) ? strtr($value, self::MAP) : $value;
    }

    /**
     * For money: Latin digits, no spaces or thousands separators
     * ("١٢٬٥٠٠" → "12500", "12,500" → "12500", "−500" → "-500").
     * Decimal points are kept so validation rejects them (money is whole SYP).
     */
    public static function amount(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = strtr(self::latin(trim($value)), ['٬' => '', ',' => '', ' ' => '', "\u{00A0}" => '', '−' => '-', '٫' => '.']);

        return preg_match('/^-?\d+$/', $value) ? (int) $value : $value;
    }

    /** For receipt numbers: Latin digits, trimmed, upper-case letters. */
    public static function receipt(mixed $value): mixed
    {
        return is_string($value) ? mb_strtoupper(trim(self::latin($value))) : $value;
    }
}
