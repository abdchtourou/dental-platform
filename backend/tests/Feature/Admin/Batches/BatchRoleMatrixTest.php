<?php

namespace Tests\Feature\Admin\Batches;

use App\Models\Batch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class BatchRoleMatrixTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        config(['cards.large_batch_threshold' => 20]);
    }

    public static function roles(): array
    {
        return ['super_admin' => ['super_admin'], 'auditor' => ['auditor'], 'support' => ['support']];
    }

    #[DataProvider('roles')]
    public function test_batch_endpoints_per_role(string $role): void
    {
        $this->actingAsAdmin('super_admin');
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);
        $pendingId = $this->createBatch($u, $tier, 20)->json('id');
        $generatedId = $this->createBatch($u, $tier, 3)->json('id');
        $batchesBefore = Batch::count();

        $this->actingAsAdmin($role);
        $body = ['university_id' => $u->id, 'tier_id' => $tier->id, 'quantity' => 5];

        $expected = [
            'super_admin' => ['preview' => 200, 'create' => 201, 'approve' => 200],
            'auditor' => ['preview' => 403, 'create' => 403, 'approve' => 200],
            'support' => ['preview' => 403, 'create' => 403, 'approve' => 403],
        ][$role];

        $this->postJson('/api/admin/batches/preview', $body)->assertStatus($expected['preview']);
        $this->postJson('/api/admin/batches', $body)->assertStatus($expected['create']);
        $this->postJson("/api/admin/batches/{$pendingId}/approve")->assertStatus($expected['approve']);

        // Reads are open to every role.
        $this->getJson('/api/admin/batches')->assertOk();
        $this->getJson("/api/admin/batches/{$generatedId}")->assertOk();
        $this->getJson('/api/admin/cards/DM-000021')->assertOk();

        $this->assertSame($batchesBefore + ($expected['create'] === 201 ? 1 : 0), Batch::count());
        $this->assertSame($expected['approve'] === 200 ? 'generated' : 'pending_approval', Batch::find($pendingId)->state);
    }

    #[DataProvider('roles')]
    public function test_lifecycle_endpoints_per_role(string $role): void
    {
        \Illuminate\Support\Facades\Storage::fake('card_exports');
        $this->actingAsAdmin('super_admin');
        [$u, $tier, $office] = $this->readyUniversity(['prefix' => 'DM']);
        $generated = $this->createBatch($u, $tier, 3)->json('id');
        $printed = $this->createBatch($u, $tier, 3)->json('id');
        $this->postJson("/api/admin/batches/{$printed}/export", ['format' => 'CSV'])->assertOk();
        $toDisable = $this->createBatch($u, $tier, 3)->json('id');

        $this->actingAsAdmin($role);
        $allowed = $role === 'super_admin';
        $deny = fn ($response) => $allowed ? $response : $response->assertStatus(403)->assertJsonPath('code', 'forbidden');

        $deny($this->postJson("/api/admin/batches/{$generated}/export", ['format' => 'CSV']))->assertStatus($allowed ? 200 : 403);
        $deny($this->postJson("/api/admin/batches/{$printed}/deliver", ['office_id' => $office->id]))->assertStatus($allowed ? 200 : 403);
        $deny($this->postJson("/api/admin/batches/{$toDisable}/disable", ['confirm' => true]))->assertStatus($allowed ? 200 : 403);
        $deny($this->postJson("/api/admin/batches/{$generated}/retry-generation"))->assertStatus($allowed ? 409 : 403);

        $this->assertSame($allowed ? 'printed' : 'generated', Batch::find($generated)->state);
        $this->assertSame($allowed ? 'delivered' : 'printed', Batch::find($printed)->state);
        $this->assertSame($allowed ? 'disabled' : 'generated', Batch::find($toDisable)->state);
    }

    public function test_forbidden_create_with_idempotency_key_leaves_no_key_behind(): void
    {
        $this->actingAsAdmin('super_admin');
        [$u, $tier] = $this->readyUniversity();

        $this->actingAsAdmin('support');
        $this->createBatch($u, $tier, 5, ['Idempotency-Key' => 'support-try-0001'])
            ->assertStatus(403)->assertJsonPath('code', 'forbidden');

        $this->assertDatabaseCount('idempotency_keys', 0);
    }
}
