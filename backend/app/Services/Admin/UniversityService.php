<?php

namespace App\Services\Admin;

use App\Support\AppError;
use App\Models\Admin;
use App\Models\University;
use App\Support\Pagination;
use Illuminate\Support\Facades\DB;

class UniversityService
{
    public function __construct(
        protected AuditLogger $audit,
        protected UniversityJourneyService $journey,
    ) {}

    /** Paginated list; `q` searches name, city and prefix. */
    public function list(array $params): array
    {
        $query = $this->journey->withJourneyData(University::query())
            ->when(Pagination::likeTerm($params['q'] ?? null), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('name', 'like', $term)
                ->orWhere('city', 'like', $term)
                ->orWhere('prefix', 'like', $term)))
            ->orderBy('id');

        return Pagination::paginate($query, $params, fn (University $u) => $this->present($u));
    }

    /** For the sign-up screen (no token): names only, never prefixes, serials or counts. */
    public function publicList(): array
    {
        return University::query()
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'city'])
            ->map(fn (University $u) => ['id' => $u->id, 'name' => $u->name, 'city' => $u->city])
            ->all();
    }

    public function show(University $university): array
    {
        return $this->present(
            $this->journey->withJourneyData(University::whereKey($university->id))->firstOrFail()
        );
    }

    public function create(array $data, Admin $actor): University
    {
        return DB::transaction(function () use ($data, $actor) {
            $university = University::create($data);

            $this->audit->log($actor, 'university.created', 'university', $university->id, $data);

            return $university->refresh(); // every column, including DB defaults (prefix_locked, next_serial…)
        });
    }

    public function update(University $university, array $data, Admin $actor): University
    {
        return DB::transaction(function () use ($university, $data, $actor) {
            $university = University::whereKey($university->id)->lockForUpdate()->firstOrFail();

            if (
                isset($data['prefix'])
                && $data['prefix'] !== $university->prefix
                && $university->prefix_locked
            ) {
                throw AppError::admin('prefix_locked', 409, 'prefix');
            }

            $university->fill($data);

            return $this->audit->saveWithDiff($actor, $university, 'university.updated', 'university');
        });
    }

    public function delete(University $university, Admin $actor): void
    {
        DB::transaction(function () use ($university, $actor) {
            // Foreign keys are RESTRICT (nothing cascades): refuse cleanly instead of a DB error.
            $university = University::whereKey($university->id)->lockForUpdate()->firstOrFail();
            $inUse = $university->courses()->exists() || $university->students()->exists() || $university->batches()->exists()
                || $university->offices()->exists() || $university->cardTiers()->exists();
            if ($inUse) {
                throw AppError::admin('university_in_use', 409);
            }

            $this->audit->log($actor, 'university.deleted', 'university', $university->id, $university->only(['name', 'prefix']));

            $university->delete();
        });
    }

    private function present(University $university): array
    {
        return $university->only([
            'id', 'name', 'city', 'logo_url', 'prefix', 'prefix_locked', 'next_serial',
            'default_validity_days', 'accepts_activation', 'created_at', 'updated_at',
        ]) + [
            'counts' => $this->journey->counts($university),
            'journey' => $this->journey->compute($university),
        ];
    }
}
