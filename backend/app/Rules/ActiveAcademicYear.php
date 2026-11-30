<?php

namespace App\Rules;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * `academic_year` must be the code of an ACTIVE year (inactive years are closed to new
 * registrations and new courses). $keepId lets a record keep the year it already has,
 * even if that year was deactivated since.
 */
final class ActiveAcademicYear
{
    public static function rule(?int $keepId = null): Exists
    {
        return Rule::exists('academic_years', 'code')->where(fn ($q) => $q
            ->where('is_active', true)
            ->when($keepId, fn ($w) => $w->orWhere('id', $keepId)));
    }
}
