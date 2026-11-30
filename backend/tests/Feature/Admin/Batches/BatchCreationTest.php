<?php

namespace Tests\Feature\Admin\Batches;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Card;
use App\Services\Admin\BatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class BatchCreationTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
    }

    // ---- preview -------------------------------------------------------------

    public function test_preview_shows_range_value_and_first_batch_warning(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);

        $this->postJson('/api/admin/batches/preview', ['university_id' => $u->id, 'tier_id' => $tier->id, 'quantity' => 500])
            ->assertOk()
            ->assertJsonPath('serial_from', 'DM-000001')
            ->assertJsonPath('serial_to', 'DM-000500')
            ->assertJsonPath('total_value', 25000000)
            ->assertJsonPath('first_batch', true)
            ->assertJsonPath('requires_approval', false)
            ->assertJsonPath('warnings.0.code', 'prefix_will_lock');

        // Preview reserves nothing.
        $this->assertSame(1, (int) $u->fresh()->next_serial);
        $this->assertFalse($u->fresh()->prefix_locked);
        $this->assertDatabaseCount('batches', 0);
    }

    public function test_preview_after_first_batch_continues_range_without_warning(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);
        $this->createBatch($u, $tier, 100)->assertCreated();

        $this->postJson('/api/admin/batches/preview', ['university_id' => $u->id, 'tier_id' => $tier->id, 'quantity' => 2000])
            ->assertOk()
            ->assertJsonPath('serial_from', 'DM-000101')
            ->assertJsonPath('serial_to', 'DM-002100')
            ->assertJsonPath('first_batch', false)
            ->assertJsonPath('requires_approval', true)
            ->assertJsonPath('warnings', [['code' => 'requires_approval', 'message' => trans('admin.warning_requires_approval', [], 'ar')]]);
    }

    public function test_preview_and_create_reject_university_without_tiers(): void
    {
        $this->actingAsAdmin();
        $u = $this->makeUniversity();
        $other = $this->readyUniversity()[1];

        foreach (['/api/admin/batches/preview', '/api/admin/batches'] as $uri) {
            $this->postJson($uri, ['university_id' => $u->id, 'tier_id' => $other->id, 'quantity' => 10])
                ->assertStatus(409)
                ->assertJsonPath('code', 'university_has_no_tiers');
        }
    }

    public function test_tier_must_belong_to_university(): void
    {
        $this->actingAsAdmin();
        [$u] = $this->readyUniversity();
        [, $foreignTier] = $this->readyUniversity();

        $this->createBatch($u, $foreignTier, 10)
            ->assertStatus(422)->assertJsonPath('code', 'tier_not_in_university')->assertJsonPath('field', 'tier_id');
        $this->assertDatabaseCount('batches', 0);
    }

    public function test_quantity_must_be_between_1_and_10000(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();

        foreach ([0, -5, 10001, 'abc'] as $bad) {
            $this->postJson('/api/admin/batches/preview', ['university_id' => $u->id, 'tier_id' => $tier->id, 'quantity' => $bad])
                ->assertStatus(422)->assertJsonPath('field', 'quantity');
        }
        $this->postJson('/api/admin/batches/preview', ['university_id' => 999, 'tier_id' => $tier->id, 'quantity' => 1])
            ->assertStatus(422)->assertJsonPath('field', 'university_id');
    }

    public function test_serial_space_cannot_overflow_six_digits(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);
        $u->forceFill(['next_serial' => 999_995])->save();

        $this->createBatch($u, $tier, 6)
            ->assertStatus(409)->assertJsonPath('code', 'serial_space_exhausted')
            ->assertJsonPath('message', trans('admin.serial_space_exhausted', ['left' => 5, 'prefix' => 'DM'], 'ar'))
            ->assertJsonPath('serials_left', 5);

        $this->createBatch($u, $tier, 5)->assertCreated()->assertJsonPath('serial_to', 'DM-999999');
    }

    // ---- create --------------------------------------------------------------

    public function test_create_reserves_range_locks_prefix_and_generates_cards(): void
    {
        $admin = $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);

        $response = $this->createBatch($u, $tier, 50)
            ->assertCreated()
            ->assertJsonPath('serial_from', 'DM-000001')
            ->assertJsonPath('serial_to', 'DM-000050')
            ->assertJsonPath('stage', 'generated')          // sync queue in tests
            ->assertJsonPath('cards_generated', 50)
            ->assertJsonPath('requires_approval', false);

        $batch = Batch::findOrFail($response->json('id'));
        $this->assertSame(Batch::codeFor($batch->id), $batch->code);
        $this->assertMatchesRegularExpression('/^B-\d{4,}$/', $response->json('code'));

        $u->refresh();
        $this->assertTrue($u->prefix_locked);
        $this->assertSame(51, (int) $u->next_serial);

        $log = AuditLog::where('action', 'batch.created')->sole();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('DM', $log->payload['locked_prefix']);
        $this->assertSame('DM-000050', $log->payload['serial_to']);
    }

    public function test_locked_prefix_then_blocks_prefix_change(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);
        $this->createBatch($u, $tier, 5)->assertCreated();

        $this->putJson("/api/admin/universities/{$u->id}", ['prefix' => 'DX'])
            ->assertStatus(409)->assertJsonPath('code', 'prefix_locked');
    }

    public function test_sequential_batches_never_overlap_across_universities(): void
    {
        $this->actingAsAdmin();
        [$a, $tierA] = $this->readyUniversity(['prefix' => 'AA']);
        [$b, $tierB] = $this->readyUniversity(['prefix' => 'BB']);

        foreach ([7, 1, 30, 12, 1, 99] as $i => $qty) {
            [$u, $tier] = $i % 2 ? [$b, $tierB] : [$a, $tierA];
            $this->createBatch($u, $tier, $qty)->assertCreated();
        }

        foreach ([$a, $b] as $u) {
            $ranges = Batch::where('university_id', $u->id)->orderBy('id')->get()
                ->map(fn ($batch) => [$batch->serial_start, $batch->serialEnd()])->all();

            // Contiguous: each batch starts right after the previous one.
            for ($i = 1; $i < count($ranges); $i++) {
                $this->assertSame($ranges[$i - 1][1] + 1, $ranges[$i][0]);
            }
            $this->assertSame(1, $ranges[0][0]);
            $this->assertSame(end($ranges)[1] + 1, (int) $u->fresh()->next_serial);
        }

        // Card level: no serial issued twice, every batch fully generated.
        $this->assertSame(Card::count(), Card::distinct()->count('serial'));
        $this->assertSame(7 + 1 + 30 + 12 + 1 + 99, Card::count());
    }

    public function test_simulated_concurrent_creations_reread_the_locked_row(): void
    {
        // Two requests that both read the university before either commits must still
        // get disjoint ranges: the service re-reads next_serial under lockForUpdate
        // instead of trusting any value read earlier.
        $admin = $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);
        $staleCopy = $u->fresh();
        $service = app(BatchService::class);
        $data = ['university_id' => $u->id, 'tier_id' => $tier->id, 'quantity' => 40];

        Queue::fake();
        $first = $service->create($data, $admin);
        $this->assertSame(1, (int) $staleCopy->next_serial); // the other request's view is now stale
        $second = $service->create($data, $admin);

        $this->assertSame([1, 40], [$first->serial_start, $first->serialEnd()]);
        $this->assertSame([41, 80], [$second->serial_start, $second->serialEnd()]);
    }

    public function test_missing_hash_key_fails_before_reserving_serials(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();
        config(['cards.hash_key' => null]);

        $this->createBatch($u, $tier, 10)->assertStatus(500)->assertJsonPath('code', 'card_hash_key_missing');

        config(['cards.hash_key' => 'too-short']);
        $this->createBatch($u, $tier, 10)->assertStatus(500)->assertJsonPath('code', 'card_hash_key_missing');

        $this->assertDatabaseCount('batches', 0);
        $this->assertSame(1, (int) $u->fresh()->next_serial);
        $this->assertFalse($u->fresh()->prefix_locked);
    }

    // ---- approval --------------------------------------------------------------

    public function test_large_batch_waits_for_approval_then_generates(): void
    {
        config(['cards.large_batch_threshold' => 20]);
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();

        $id = $this->createBatch($u, $tier, 20)
            ->assertCreated()
            ->assertJsonPath('stage', 'pending_approval')
            ->assertJsonPath('next_action', 'approve')
            ->assertJsonPath('cards_generated', 0)
            ->json('id');

        // Serials are reserved even while waiting.
        $this->assertSame(21, (int) $u->fresh()->next_serial);

        $auditor = $this->actingAsAdmin('auditor');
        $this->postJson("/api/admin/batches/{$id}/approve")
            ->assertOk()
            ->assertJsonPath('stage', 'generated')
            ->assertJsonPath('cards_generated', 20)
            ->assertJsonPath('approved_by.id', $auditor->id)
            ->assertJsonPath('requires_approval', true);

        $this->assertSame(1, AuditLog::where('action', 'batch.approved')->where('actor_id', $auditor->id)->count());
    }

    public function test_approve_only_from_pending_approval(): void
    {
        config(['cards.large_batch_threshold' => 20]);
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();

        $small = $this->createBatch($u, $tier, 5)->json('id');
        $this->postJson("/api/admin/batches/{$small}/approve")
            ->assertStatus(409)->assertJsonPath('code', 'invalid_batch_state');

        $large = $this->createBatch($u, $tier, 25)->json('id');
        $this->actingAsAdmin('super_admin'); // a second admin (four-eyes)
        $this->postJson("/api/admin/batches/{$large}/approve")->assertOk();
        $this->postJson("/api/admin/batches/{$large}/approve")
            ->assertStatus(409)->assertJsonPath('code', 'invalid_batch_state');

        $this->assertSame(1, AuditLog::where('action', 'batch.approved')->count());
    }

    public function test_threshold_boundary(): void
    {
        config(['cards.large_batch_threshold' => 2000]);
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();
        Queue::fake();

        $this->createBatch($u, $tier, 1999)->assertJsonPath('stage', 'generating');
        $this->createBatch($u, $tier, 2000)->assertJsonPath('stage', 'pending_approval');
    }

    public function test_state_machine_only_allows_forward_single_steps(): void
    {
        $batch = new Batch(['state' => Batch::GENERATED]);
        $this->assertTrue($batch->canTransitionTo(Batch::PRINTED));
        $this->assertTrue($batch->canTransitionTo(Batch::DISABLED));

        foreach ([Batch::PENDING_APPROVAL, Batch::GENERATING, Batch::GENERATED, Batch::DELIVERED] as $to) {
            $this->assertFalse($batch->canTransitionTo($to), "generated → {$to} must be refused");
        }

        // Disable is allowed from every stage except generating; nothing leaves disabled.
        foreach ([Batch::PENDING_APPROVAL, Batch::GENERATED, Batch::PRINTED, Batch::DELIVERED] as $from) {
            $this->assertTrue((new Batch(['state' => $from]))->canTransitionTo(Batch::DISABLED), "{$from} → disabled");
        }
        $this->assertFalse((new Batch(['state' => Batch::GENERATING]))->canTransitionTo(Batch::DISABLED));
        $this->assertSame([], Batch::TRANSITIONS[Batch::DISABLED]);
        $this->assertFalse((new Batch(['state' => Batch::PRINTED]))->canTransitionTo(Batch::GENERATED), 'no going back');
    }
}
