<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Batch;
use App\Models\Card;

class CardLookupService
{
    public const SERIAL_PATTERN = '/^([A-Za-z]{2,4})-?(\d{1,6})$/';


    /** Accepts "dm-123", "DM000123", "Dm-000123"…; never returns codes or hashes. */
    public function lookup(string $input): array
    {
        $serial = $this->normalize($input);

        $card = Card::with(['batch.university', 'batch.tier', 'batch.office', 'activator'])
            ->where('serial', $serial)
            ->first();

        if (! $card) {
            throw AppError::admin('card_not_found', 404, 'serial', ['serial' => $serial]);
        }

        $batch = $card->batch;

        return [
            'serial' => $card->serial,
            'serial_no' => $card->serial_no,
            'status' => $card->status(),
            'university' => $batch->university->only(['id', 'name', 'prefix']),
            'tier' => $batch->tier->only(['id', 'name', 'price', 'course_count', 'validity_days']),
            'batch' => ['id' => $batch->id, 'code' => $batch->code, 'stage' => $batch->state],
            'office' => $batch->office?->only(['id', 'name']),
            'activation' => $card->activated_at ? [
                'student' => $card->activator?->only(['id', 'full_name', 'university_number']),
                'method' => $card->activation_method,
                'at' => $card->activated_at,
            ] : null,
        ];
    }

    public function normalize(string $input): string
    {
        if (! preg_match(self::SERIAL_PATTERN, trim($input), $m)) {
            throw AppError::admin('invalid_serial_format', 422, 'serial');
        }

        return Batch::formatSerial(strtoupper($m[1]), (int) $m[2]);
    }
}
