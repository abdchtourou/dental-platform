<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Admin;
use App\Models\CardTier;
use App\Models\University;
use Illuminate\Support\Facades\DB;

class CardTierService
{
    public function __construct(protected AuditLogger $audit) {}

    public function listForUniversity(University $university)
    {
        return $university->cardTiers()->get();
    }

    public function create(University $university, array $data, Admin $actor): CardTier
    {
        $this->assertRules($university, $data['course_count'], $data['price'], $data['office_commission']);

        $data['validity_days'] ??= $university->default_validity_days;

        return DB::transaction(function () use ($university, $data, $actor) {
            $tier = $university->cardTiers()->create($data);

            $this->audit->log($actor, 'tier.created', 'card_tier', $tier->id, $data + ['university_id' => $university->id]);

            return $tier->refresh();
        });
    }

    public function update(CardTier $tier, array $data, Admin $actor): CardTier
    {
        $merged = array_merge(
            $tier->only(['course_count', 'price', 'office_commission']),
            $data
        );

        $this->assertRules($tier->university, $merged['course_count'], $merged['price'], $merged['office_commission']);

        return DB::transaction(function () use ($tier, $data, $actor) {
            $changesMoney = collect($data)
                ->only(['course_count', 'price', 'office_commission'])
                ->contains(fn ($value, $key) => $tier->{$key} != $value);

            if ($changesMoney && $tier->batches()->exists()) {
                throw AppError::admin('tier_in_use', 409);
            }

            $tier->fill($data);

            return $this->audit->saveWithDiff($actor, $tier, 'tier.updated', 'card_tier');
        });
    }

    private function assertRules(University $university, int $courseCount, int $price, int $commission): void
    {
        $available = $university->courses()->count();

        if ($available === 0) {
            throw AppError::admin('course_required', 409);
        }

        if ($courseCount > $available) {
            throw AppError::admin('course_count_too_high', 422, 'course_count', ['available' => $available], ['available' => $available]);
        }

        if ($commission >= $price) {
            throw AppError::admin('commission_not_below_price', 422, 'office_commission');
        }
    }
}
