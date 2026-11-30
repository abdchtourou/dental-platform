<?php

namespace App\Services\Admin;

use App\Models\AcademicYear;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * Academic years (docs/FLUTTER_NOTES.md).
 * No delete: a year in use stays forever; deactivating closes it to new registrations
 * and new courses only. `code` never changes after creation.
 */
class AcademicYearService
{
    public function __construct(protected AuditLogger $audit) {}

    /** Every year with its usage. Two count sub-selects: one query whatever the number of years. */
    public function list(): array
    {
        return AcademicYear::query()
            ->withCount(['courses', 'students'])
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (AcademicYear $y) => $this->present($y))
            ->all();
    }

    /** What the apps may show at sign-up: active years only, no usage numbers. */
    public function publicList(): array
    {
        return AcademicYear::where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'code', 'name_ar', 'sort_order'])
            ->map(fn (AcademicYear $y) => ['id' => $y->id, 'code' => $y->code, 'name_ar' => $y->name_ar, 'sort_order' => (int) $y->sort_order])
            ->all();
    }

    public function create(array $data, Admin $actor): array
    {
        $year = DB::transaction(function () use ($data, $actor) {
            $year = AcademicYear::create([
                'code' => $data['code'],
                'name_ar' => $data['name_ar'],
                'sort_order' => (int) ($data['sort_order'] ?? ((int) AcademicYear::max('sort_order') + 1)),
                'is_active' => true,
            ])->refresh();

            $this->audit->log($actor, 'academic_year.created', 'academic_year', $year->id, [
                'before' => null,
                'after' => $year->only(['code', 'name_ar', 'sort_order', 'is_active']),
            ]);

            return $year;
        });

        return $this->present($year->loadCount(['courses', 'students']));
    }

    /** name_ar, sort_order, is_active. The row is locked so two edits are applied one after the other. */
    public function update(AcademicYear $year, array $data, Admin $actor): array
    {
        $year = DB::transaction(function () use ($year, $data, $actor) {
            $year = AcademicYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
            $year->fill(array_intersect_key($data, array_flip(['name_ar', 'sort_order', 'is_active'])));

            return $this->audit->saveWithDiff($actor, $year, 'academic_year.updated', 'academic_year');
        });

        return $this->present($year->loadCount(['courses', 'students']));
    }

    private function present(AcademicYear $y): array
    {
        return [
            'id' => $y->id,
            'code' => $y->code,
            'name_ar' => $y->name_ar,
            'sort_order' => (int) $y->sort_order,
            'is_active' => (bool) $y->is_active,
            'courses_count' => (int) $y->courses_count,
            'students_count' => (int) $y->students_count,
            'created_at' => $y->created_at,
            'updated_at' => $y->updated_at,
        ];
    }
}
