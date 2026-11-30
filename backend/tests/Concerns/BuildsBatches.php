<?php

namespace Tests\Concerns;

use App\Models\Batch;
use App\Models\CardTier;
use App\Models\Course;
use App\Models\Office;
use App\Models\Student;
use App\Models\University;
use App\Services\Cards\BatchSecretStore;
use Illuminate\Support\Facades\Storage;

/**
 * Helpers for batch/card tests. Call $this->fakeSecretsDisk() in setUp.
 */
trait BuildsBatches
{
    protected function fakeSecretsDisk(): void
    {
        Storage::fake(config('cards.secrets_disk'));
    }

    /** University with one course, one tier (price 50,000 / commission 5,000) and one office. */
    protected function readyUniversity(array $attributes = []): array
    {
        $university = $this->makeUniversity($attributes);
        Course::create(['university_id' => $university->id, 'name' => 'Endo', 'academic_year' => '5th']);
        $tier = CardTier::create([
            'university_id' => $university->id, 'name' => 'One course', 'course_count' => 1,
            'price' => 50000, 'office_commission' => 5000, 'validity_days' => 180,
        ]);
        $office = Office::create(['university_id' => $university->id, 'name' => 'Library', 'deal_type' => 'prepaid']);

        return [$university, $tier, $office];
    }

    protected function createBatch(University $university, CardTier $tier, int $quantity, array $headers = []): \Illuminate\Testing\TestResponse
    {
        // Headers for this request only (withHeaders() would stick to later requests).
        return $this->postJson('/api/admin/batches', [
            'university_id' => $university->id,
            'tier_id' => $tier->id,
            'quantity' => $quantity,
        ], $headers);
    }

    /** @return list<array{0:int,1:string,2:string}> [serial_no, activation_code, backup_code] */
    protected function secretsOf(Batch|int $batch): array
    {
        return app(BatchSecretStore::class)->get($batch instanceof Batch ? $batch->id : $batch);
    }

    protected function makeStudentFor(University $university): Student
    {
        static $n = 0;
        $n++;

        return Student::forceCreate([
            'full_name' => "Student {$n}", 'university_number' => "U-{$n}", 'university_id' => $university->id,
            'academic_year' => '5th', 'phone' => '0999', 'email' => "student{$n}@test.local", 'password' => 'x',
        ]);
    }
}
