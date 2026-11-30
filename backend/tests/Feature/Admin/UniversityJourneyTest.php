<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Batch;
use App\Models\Card;
use App\Models\CardTier;
use App\Models\Course;
use App\Models\Office;
use App\Models\Student;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UniversityJourneyTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->actingAsAdmin('support'); // reads are open to every role
    }

    public function test_journey_progresses_step_by_step_to_operating(): void
    {
        $u = $this->makeUniversity();
        $this->assertJourney($u, 0, 'setup_in_progress', 'course');

        Course::create(['university_id' => $u->id, 'name' => 'C', 'academic_year' => '5th']);
        $this->assertJourney($u, 1, 'setup_in_progress', 'tier');

        $tier = CardTier::create(['university_id' => $u->id, 'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 10, 'validity_days' => 180]);
        $this->assertJourney($u, 2, 'setup_in_progress', 'office');

        $office = Office::create(['university_id' => $u->id, 'name' => 'O', 'deal_type' => 'consignment']);
        $this->assertJourney($u, 3, 'setup_in_progress', 'batch');

        $batch = $this->makeBatch($u, $tier, 'generated');
        $this->assertJourney($u, 4, 'setup_in_progress', 'printed');

        $batch->update(['state' => 'printed', 'exported_at' => now()]);
        $this->assertJourney($u, 5, 'setup_in_progress', 'delivered');

        $batch->update(['state' => 'delivered', 'delivered_at' => now(), 'office_id' => $office->id]);
        $this->assertJourney($u, 6, 'setup_in_progress', 'activation');

        $card = $this->makeCard($batch, 1);
        $this->assertJourney($u, 6, 'setup_in_progress', 'activation'); // unactivated card is not enough

        $card->update(['activated_by' => $this->makeStudent($u)->id, 'activated_at' => now(), 'activation_method' => 'qr']);
        $this->assertJourney($u, 7, 'operating', null);
    }

    public function test_activation_paused_overrides_progress(): void
    {
        $u = $this->makeUniversity(['accepts_activation' => false]);
        $this->assertJourney($u, 0, 'activation_paused', 'course');
    }

    public function test_printed_and_delivered_steps_follow_timestamps_not_state(): void
    {
        $u = $this->makeUniversity();
        $tier = $this->makeTier($u);

        // Disabled before print: counts for neither step 5 nor step 6.
        $this->makeBatch($u, $tier, 'disabled');
        $steps = $this->journey($u)['steps'];
        $this->assertFalse($steps[4]['done']);
        $this->assertFalse($steps[5]['done']);

        // Disabled after print but before delivery: step 5 only.
        $this->makeBatch($u, $tier, 'disabled', ['exported_at' => now()->subDays(2)]);
        $steps = $this->journey($u)['steps'];
        $this->assertTrue($steps[4]['done']);
        $this->assertFalse($steps[5]['done']);

        // Disabled after delivery: both.
        $this->makeBatch($u, $tier, 'disabled', ['exported_at' => now()->subDays(2), 'delivered_at' => now()->subDay()]);
        $this->assertTrue($this->journey($u)['steps'][5]['done']);
    }

    public function test_steps_are_independent_of_other_universities(): void
    {
        $a = $this->makeUniversity();
        $b = $this->makeUniversity();
        Course::create(['university_id' => $a->id, 'name' => 'C', 'academic_year' => '5th']);
        $batch = $this->makeBatch($a, $this->makeTier($a), 'delivered', ['delivered_at' => now()]);
        $this->makeCard($batch, 1, activatedBy: $this->makeStudent($a));

        $this->assertJourney($b, 0, 'setup_in_progress', 'course');
    }

    public function test_show_returns_counts_and_step_list(): void
    {
        $u = $this->makeUniversity();
        Course::create(['university_id' => $u->id, 'name' => 'C1', 'academic_year' => '5th']);
        Course::create(['university_id' => $u->id, 'name' => 'C2', 'academic_year' => '4th']);
        $this->makeTier($u);
        Office::create(['university_id' => $u->id, 'name' => 'O', 'deal_type' => 'prepaid']);

        $this->getJson("/api/admin/universities/{$u->id}")
            ->assertOk()
            ->assertJsonPath('id', $u->id)
            ->assertJsonPath('counts', ['courses' => 2, 'tiers' => 1, 'offices' => 1, 'batches' => 0, 'activations' => 0])
            ->assertJsonPath('journey.total', 7)
            ->assertJsonPath('journey.steps.0', ['step' => 1, 'key' => 'course', 'done' => true, 'count' => 2, 'waiting_batches' => []])
            ->assertJsonPath('journey.steps.6', ['step' => 7, 'key' => 'activation', 'done' => false, 'count' => 0, 'waiting_batches' => []])
            ->assertJsonPath('journey.activations', 0)
            ->assertJsonMissingPath('activations_count')
            ->assertJsonMissingPath('waiting_batches')
            ->assertJsonMissingPath('courses_count')
            ->assertJsonMissingPath('has_activation');
    }

    public function test_show_unknown_university_is_404(): void
    {
        $this->getJson('/api/admin/universities/999')->assertStatus(404)->assertJsonPath('code', 'not_found');
    }

    public function test_list_is_paginated_with_defaults(): void
    {
        foreach (range(1, 25) as $i) {
            $this->makeUniversity(['name' => "Uni {$i}"]);
        }

        $this->getJson('/api/admin/universities')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta', ['page' => 1, 'page_size' => 20, 'total' => 25, 'last_page' => 2])
            ->assertJsonStructure(['data' => [['id', 'name', 'prefix', 'counts', 'journey' => ['progress', 'total', 'status', 'next_step', 'steps']]]]);

        $this->getJson('/api/admin/universities?page=2&page_size=20')
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.name', 'Uni 21');

        $this->getJson('/api/admin/universities?page_size=10&page=3')
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.last_page', 3);
    }

    public function test_list_search_by_name_city_and_prefix(): void
    {
        $this->makeUniversity(['name' => 'جامعة دمشق', 'city' => 'دمشق', 'prefix' => 'DM']);
        $this->makeUniversity(['name' => 'جامعة حلب', 'city' => 'حلب', 'prefix' => 'AL']);
        $this->makeUniversity(['name' => 'Kalamoon', 'city' => 'Deir Atiyah', 'prefix' => 'KU']);

        $this->getJson($this->search('حلب'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.prefix', 'AL');
        $this->getJson($this->search('Atiyah'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.prefix', 'KU');
        $this->getJson($this->search('dm'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.prefix', 'DM');
        $this->getJson($this->search('جامعة'))->assertJsonPath('meta.total', 2);
        $this->getJson($this->search('  '))->assertJsonPath('meta.total', 3);
    }

    public static function badListParams(): array
    {
        return [
            'page 0' => ['page=0', 'page'],
            'page_size 0' => ['page_size=0', 'page_size'],
            'page_size over max' => ['page_size=101', 'page_size'],
            'page not int' => ['page=abc', 'page'],
        ];
    }

    #[DataProvider('badListParams')]
    public function test_list_rejects_bad_pagination_params(string $query, string $field): void
    {
        $this->getJson("/api/admin/universities?{$query}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('field', $field);
    }

    public function test_list_uses_constant_number_of_queries(): void
    {
        $this->makeSetUpUniversities(2);
        $few = $this->countQueries(fn () => $this->getJson('/api/admin/universities')->assertOk());

        $this->makeSetUpUniversities(10);
        $many = $this->countQueries(fn () => $this->getJson('/api/admin/universities')->assertOk());

        $this->assertSame($few, $many, 'Journey computation must not cause N+1 queries');
    }

    public function test_locked_prefix_cannot_change_but_same_value_and_other_fields_can(): void
    {
        $this->actingAsAdmin('super_admin');
        $u = $this->makeUniversity(['prefix' => 'DM']);
        $u->forceFill(['prefix_locked' => true])->save();

        $this->putJson("/api/admin/universities/{$u->id}", ['prefix' => 'DX'])
            ->assertStatus(409)->assertJsonPath('code', 'prefix_locked');

        $this->putJson("/api/admin/universities/{$u->id}", ['prefix' => 'DM', 'name' => 'Renamed'])
            ->assertOk()->assertJsonPath('name', 'Renamed');
    }

    public function test_prefix_lock_and_serial_counter_are_not_mass_assignable(): void
    {
        $this->actingAsAdmin('super_admin');
        $u = $this->makeUniversity();

        $this->putJson("/api/admin/universities/{$u->id}", ['prefix_locked' => true, 'next_serial' => 999, 'name' => 'X'])->assertOk();

        $u->refresh();
        $this->assertFalse($u->prefix_locked);
        $this->assertSame(1, (int) $u->next_serial);
    }

    // ---- helpers -------------------------------------------------------

    /** Real clients percent-encode the query string (needed for Arabic terms). */
    private function search(string $q): string
    {
        return '/api/admin/universities?'.http_build_query(['q' => $q]);
    }

    private function journey(University $u): array
    {
        return $this->getJson("/api/admin/universities/{$u->id}")->assertOk()->json('journey');
    }

    private function assertJourney(University $u, int $progress, string $status, ?string $next): void
    {
        $journey = $this->journey($u);
        $this->assertSame($progress, $journey['progress'], 'progress');
        $this->assertSame($status, $journey['status'], 'status');
        $this->assertSame($next, $journey['next_step'], 'next_step');

        // The list endpoint must agree with the detail endpoint.
        $row = collect($this->getJson('/api/admin/universities?page_size=100')->json('data'))->firstWhere('id', $u->id);
        $this->assertSame($journey, $row['journey']);
    }

    private function makeTier(University $u): CardTier
    {
        return CardTier::create(['university_id' => $u->id, 'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 10, 'validity_days' => 180]);
    }

    private function makeBatch(University $u, CardTier $tier, string $state, array $extra = []): Batch
    {
        static $n = 0;
        $n++;

        return Batch::forceCreate($extra + [
            'code' => sprintf('B-%04d', $n), 'university_id' => $u->id, 'tier_id' => $tier->id,
            'quantity' => 10, 'serial_start' => 1, 'state' => $state, 'created_by' => $this->admin->id,
        ]);
    }

    private function makeCard(Batch $batch, int $serialNo, ?Student $activatedBy = null): Card
    {
        return Card::forceCreate([
            'batch_id' => $batch->id, 'serial_no' => $serialNo,
            'serial' => sprintf('%s-%06d', $batch->university->prefix, $serialNo).'-'.$batch->id,
            'activation_code_hash' => str_repeat('a', 64), 'backup_code_hash' => str_repeat('b', 64),
            'activated_by' => $activatedBy?->id, 'activated_at' => $activatedBy ? now() : null,
            'activation_method' => $activatedBy ? 'qr' : null,
        ]);
    }

    private function makeStudent(University $u): Student
    {
        static $n = 0;
        $n++;

        return Student::forceCreate([
            'full_name' => 'S', 'university_number' => "N{$n}", 'university_id' => $u->id, 'academic_year' => '5th',
            'phone' => '0', 'email' => "s{$n}@test.local", 'password' => 'x',
        ]);
    }

    private function makeSetUpUniversities(int $count): void
    {
        foreach (range(1, $count) as $i) {
            $u = $this->makeUniversity();
            Course::create(['university_id' => $u->id, 'name' => 'C', 'academic_year' => '5th']);
            $batch = $this->makeBatch($u, $this->makeTier($u), 'delivered', ['delivered_at' => now()]);
            $this->makeCard($batch, 1, activatedBy: $this->makeStudent($u));
        }
    }

    private function countQueries(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
