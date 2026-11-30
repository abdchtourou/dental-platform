<?php

namespace Tests\Feature\Admin\Batches;

use App\Models\Batch;
use App\Models\IdempotencyKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class BatchIdempotencyTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
    }

    public function test_same_key_replays_the_first_response_and_creates_one_batch(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();
        $headers = ['Idempotency-Key' => 'create-batch-0001'];

        $first = $this->createBatch($u, $tier, 10, $headers)->assertCreated();
        $second = $this->createBatch($u, $tier, 10, $headers)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json(), $second->json());
        $this->assertDatabaseCount('batches', 1);
        $this->assertSame(11, (int) $u->fresh()->next_serial, 'serials reserved only once');
    }

    public function test_without_key_each_request_creates_a_batch(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();

        $this->createBatch($u, $tier, 10)->assertCreated();
        $this->createBatch($u, $tier, 10)->assertCreated();

        $this->assertDatabaseCount('batches', 2);
    }

    public function test_same_key_with_different_body_is_rejected(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();
        $headers = ['Idempotency-Key' => 'create-batch-0002'];

        $this->createBatch($u, $tier, 10, $headers)->assertCreated();
        $this->createBatch($u, $tier, 11, $headers)
            ->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reused');

        $this->assertDatabaseCount('batches', 1);
    }

    public function test_failed_request_frees_the_key_for_a_corrected_retry(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();
        $headers = ['Idempotency-Key' => 'create-batch-0003'];

        $this->postJson('/api/admin/batches', ['university_id' => $u->id, 'tier_id' => $tier->id, 'quantity' => 0], $headers)
            ->assertStatus(422);
        $this->assertDatabaseCount('idempotency_keys', 0);

        $this->createBatch($u, $tier, 10, $headers)->assertCreated();
        $this->createBatch($u, $tier, 10, $headers)->assertHeader('Idempotent-Replayed', 'true');
        $this->assertDatabaseCount('batches', 1);
    }

    public function test_key_still_in_progress_is_409(): void
    {
        $admin = $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();
        $body = json_encode(['university_id' => $u->id, 'tier_id' => $tier->id, 'quantity' => 10]);

        // A first request with this key has started but not finished yet.
        IdempotencyKey::create([
            'owner_type' => 'admin', 'owner_id' => $admin->id, 'key' => 'create-batch-0004', 'method' => 'POST',
            'path' => 'api/admin/batches', 'request_hash' => hash('sha256', $body),
        ]);

        $this->call('POST', '/api/admin/batches', [], [], [], [
            'HTTP_Idempotency-Key' => 'create-batch-0004', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], $body)->assertStatus(409)->assertJsonPath('code', 'idempotency_in_progress');

        $this->assertSame(0, Batch::count());
    }

    public function test_keys_are_scoped_per_admin(): void
    {
        [$u, $tier] = $this->readyUniversity();
        $headers = ['Idempotency-Key' => 'shared-key-0001'];

        $this->actingAsAdmin();
        $this->createBatch($u, $tier, 10, $headers)->assertCreated();

        $this->actingAsAdmin();
        $this->createBatch($u, $tier, 10, $headers)->assertCreated()->assertHeaderMissing('Idempotent-Replayed');

        $this->assertDatabaseCount('batches', 2);
    }

    public function test_malformed_key_is_rejected(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();

        $this->createBatch($u, $tier, 10, ['Idempotency-Key' => 'short'])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_idempotency_key');
        $this->assertDatabaseCount('batches', 0);
    }

    public function test_old_keys_are_prunable(): void
    {
        $admin = $this->makeAdmin();
        $old = IdempotencyKey::create(['owner_type' => 'admin', 'owner_id' => $admin->id, 'key' => 'old-key-0001', 'method' => 'POST', 'path' => 'x', 'request_hash' => str_repeat('a', 64)]);
        $old->forceFill(['created_at' => now()->subDays(2)])->save();
        IdempotencyKey::create(['owner_type' => 'admin', 'owner_id' => $admin->id, 'key' => 'new-key-0001', 'method' => 'POST', 'path' => 'x', 'request_hash' => str_repeat('a', 64)]);

        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

        $this->assertSame(['new-key-0001'], IdempotencyKey::pluck('key')->all());
    }
}
