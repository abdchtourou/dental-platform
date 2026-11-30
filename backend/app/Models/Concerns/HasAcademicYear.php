<?php

namespace App\Models\Concerns;

use App\Models\AcademicYear;

/**
 * Courses and students store academic_year_id. Code keeps reading and writing
 * `academic_year` as the year's CODE (as when it was an enum column):
 *
 *   $course->academic_year = '5th';   // sets academic_year_id
 *   $course->academic_year;           // '5th'
 *   $course->academic_year_label;     // 'السنة الخامسة'
 *
 * Both are appended to toArray()/JSON. The relation is `year()` (the name academicYear
 * would collide with the academic_year accessor).
 */
trait HasAcademicYear
{
    public function initializeHasAcademicYear(): void
    {
        $this->append(['academic_year', 'academic_year_label']);
    }

    public function year()
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function getAcademicYearAttribute(): ?string
    {
        return AcademicYear::codeFor(isset($this->attributes['academic_year_id']) ? (int) $this->attributes['academic_year_id'] : null);
    }

    public function setAcademicYearAttribute(?string $code): void
    {
        $this->attributes['academic_year_id'] = AcademicYear::idFor($code);
    }

    public function getAcademicYearLabelAttribute(): ?string
    {
        return AcademicYear::labelFor(isset($this->attributes['academic_year_id']) ? (int) $this->attributes['academic_year_id'] : null);
    }
}
