<?php

namespace Tests\Feature\Admin\Batches;

use App\Jobs\GenerateBatchCards;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Card;
use App\Models\LedgerEntry;
use App\Models\Office;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class BatchDeliverDisableTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    private University $university;

    private Office $prepaid;

    private Office $consignment;

    private $tier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        Storage::fake('card_exports');
        $this->actingAsAdmin();

        [$this->university, $this->tier, $this->prepaid] = $this->readyUniversity(['prefix' => 'DM']); // prepaid office
        $this->consignment = Office::create(['university_id' => $this->university->id, 'name' => 'Kiosk', 'deal_type' => 'consignment']);
    }

    private function printedBatch(int $quantity = 10): Batch
    {
        $id = $this->createBatch($this->university, $this->tier, $quantity)->json('id');
        $this->postJson("/api/admin/batches/{$id}/export", ['format' => 'CSV'])->assertOk();

        return Batch::find($id);
    }

    // ---- deliver ---------------------------------------------------------------

    public function test_deliver_to_prepaid_office_appends_one_ledger_entry(): void
    {
        $admin = $this->actingAsAdmin();
        $batch = $this->printedBatch(10);

        $this->postJson("/api/admin/batches/{$batch->id}/deliver", ['office_id' => $this->prepaid->id])
            ->assertOk()
            ->assertJsonPath('stage', 'delivered')
            ->assertJsonPath('office', ['id' => $this->prepaid->id, 'name' => 'Library'])
            ->assertJsonPath('delivered_at', fn ($v) => $v !== null);

        $entry = LedgerEntry::sole();
        $this->assertSame($this->prepaid->id, $entry->office_id);
        $this->assertSame('delivery', $entry->type);
        $this->assertSame(10 * (50000 - 5000), (int) $entry->amount); // positive = office owes us
        $this->assertSame($batch->code, $entry->ref);
        $this->assertSame($admin->id, $entry->created_by);

        $this->assertSame(450000, AuditLog::where('action', 'batch.delivered')->sole()->payload['ledger_amount']);
    }

    public function test_deliver_to_consignment_office_creates_no_ledger_entry(): void
    {
        $batch = $this->printedBatch();

        $this->postJson("/api/admin/batches/{$batch->id}/deliver", ['office_id' => $this->consignment->id])->assertOk();

        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_second_deliver_is_409_and_ledger_stays_single(): void
    {
        $batch = $this->printedBatch();

        $this->postJson("/api/admin/batches/{$batch->id}/deliver", ['office_id' => $this->prepaid->id])->assertOk();
        $this->postJson("/api/admin/batches/{$batch->id}/deliver", ['office_id' => $this->prepaid->id])
            ->assertStatus(409)->assertJsonPath('code', 'invalid_batch_state');
        $this->postJson("/api/admin/batches/{$batch->id}/deliver", ['office_id' => $this->consignment->id])
            ->assertStatus(409);

        $this->assertSame(1, LedgerEntry::count());
        $this->assertSame($this->prepaid->id, $batch->fresh()->office_id);
    }

    public function test_office_must_belong_to_the_batch_university(): void
    {
        $batch = $this->printedBatch();
        [, , $foreignOffice] = $this->readyUniversity();

        $this->postJson("/api/admin/batches/{$batch->id}/deliver", ['office_id' => $foreignOffice->id])
            ->assertStatus(422)->assertJsonPath('code', 'office_not_in_university')->assertJsonPath('field', 'office_id');
        $this->postJson("/api/admin/batches/{$batch->id}/deliver", [])
            ->assertStatus(422)->assertJsonPath('code', 'office_required');

        $this->assertSame('printed', $batch->fresh()->state);
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_university_without_office_gets_a_clear_message(): void
    {
        [$u, $tier] = $this->readyUniversity();
        Office::where('university_id', $u->id)->delete();
        $id = $this->createBatch($u, $tier, 3)->json('id');
        $this->postJson("/api/admin/batches/{$id}/export", ['format' => 'CSV'])->assertOk();

        $this->postJson("/api/admin/batches/{$id}/deliver", ['office_id' => $this->prepaid->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'no_office')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'أضف مكتباً'));
    }

    public function test_deliver_only_from_printed(): void
    {
        $generated = $this->createBatch($this->university, $this->tier, 3)->json('id');

        $this->postJson("/api/admin/batches/{$generated}/deliver", ['office_id' => $this->prepaid->id])
            ->assertStatus(409)->assertJsonPath('code', 'invalid_batch_state');
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_delivery_makes_cards_ready_and_completes_journey_step_6(): void
    {
        $batch = $this->printedBatch(3);
        $this->getJson('/api/admin/cards/DM-000001')->assertJsonPath('status', 'not_yet_delivered');
        $this->getJson("/api/admin/universities/{$this->university->id}")->assertJsonPath('journey.steps.5.done', false);

        $this->postJson("/api/admin/batches/{$batch->id}/deliver", ['office_id' => $this->prepaid->id])->assertOk();

        $this->getJson('/api/admin/cards/DM-000001')
            ->assertJsonPath('status', 'ready_to_activate')
            ->assertJsonPath('office.id', $this->prepaid->id);
        $this->getJson("/api/admin/universities/{$this->university->id}")
            ->assertJsonPath('journey.steps.4.done', true)
            ->assertJsonPath('journey.steps.5.done', true);
    }

    // ---- disable ---------------------------------------------------------------

    public function test_disable_requires_explicit_confirmation(): void
    {
        $batch = $this->printedBatch();

        foreach ([[], ['confirm' => false], ['confirm' => 'maybe']] as $body) {
            $this->postJson("/api/admin/batches/{$batch->id}/disable", $body)
                ->assertStatus(422)->assertJsonPath('field', 'confirm');
        }
        $this->assertSame('printed', $batch->fresh()->state);
    }

    public function test_disable_delivered_keeps_activated_cards_valid(): void
    {
        $batch = $this->printedBatch(3);
        $this->postJson("/api/admin/batches/{$batch->id}/deliver", ['office_id' => $this->prepaid->id])->assertOk();
        $student = $this->makeStudentFor($this->university);
        Card::where('serial', 'DM-000001')->update(['activated_by' => $student->id, 'activated_at' => now(), 'activation_method' => 'qr']);

        $this->postJson("/api/admin/batches/{$batch->id}/disable", ['confirm' => true, 'reason' => 'Office reported theft'])
            ->assertOk()
            ->assertJsonPath('stage', 'disabled')
            // Prepaid + delivered: information only, nothing is posted to the ledger.
            ->assertJsonPath('unactivated_cards', 2)
            ->assertJsonPath('suggested_adjustment', -2 * (50000 - 5000))
            ->assertJsonPath('disabled_at', fn ($v) => $v !== null)
            ->assertJsonPath('stages.3', ['key' => 'delivered', 'status' => 'done'])
            ->assertJsonPath('stages.4', ['key' => 'disabled', 'status' => 'current']);

        $this->getJson('/api/admin/cards/DM-000001')->assertJsonPath('status', 'consumed');
        $this->getJson('/api/admin/cards/DM-000002')->assertJsonPath('status', 'disabled');

        // Cards themselves are untouched.
        $this->assertNotNull(Card::where('serial', 'DM-000001')->first()->activated_at);

        $log = AuditLog::where('action', 'batch.disabled')->sole();
        $this->assertSame('Office reported theft', $log->reason);
        $this->assertSame([
            'batch_code' => $batch->code, 'from_state' => 'delivered', 'activated_cards_kept' => 1, 'cards_disabled' => 2,
            'unactivated_cards' => 2, 'suggested_adjustment' => -90000,
        ], $log->payload);

        // No automatic ledger reversal (open product question).
        $this->assertSame(1, LedgerEntry::count());
    }

    public function test_disable_generated_batch_deletes_its_secrets(): void
    {
        $id = $this->createBatch($this->university, $this->tier, 4)->json('id');
        $this->assertTrue(Storage::disk('card_secrets')->exists("batch-{$id}.enc"));

        $this->postJson("/api/admin/batches/{$id}/disable", ['confirm' => true])
            ->assertOk()
            ->assertJsonPath('stages', [
                ['key' => 'generating', 'status' => 'done'],
                ['key' => 'generated', 'status' => 'done'],
                ['key' => 'disabled', 'status' => 'current'],
            ]);

        $this->assertFalse(Storage::disk('card_secrets')->exists("batch-{$id}.enc"));
        $this->postJson("/api/admin/batches/{$id}/export", ['format' => 'CSV'])->assertStatus(409);
        $this->getJson("/api/admin/universities/{$this->university->id}")
            ->assertJsonPath('journey.steps.4.done', false)
            ->assertJsonPath('journey.steps.5.done', false);
    }

    public function test_disable_printed_batch_with_undownloaded_file_deletes_the_file(): void
    {
        $batch = $this->printedBatch();
        $this->assertTrue(Storage::disk('card_exports')->exists("batch-{$batch->id}.csv.enc"));

        $this->postJson("/api/admin/batches/{$batch->id}/disable", ['confirm' => true])->assertOk();

        $this->assertFalse(Storage::disk('card_exports')->exists("batch-{$batch->id}.csv.enc"));
    }

    public function test_disable_pending_approval_batch(): void
    {
        config(['cards.large_batch_threshold' => 10]);
        $id = $this->createBatch($this->university, $this->tier, 10)->json('id');

        $this->postJson("/api/admin/batches/{$id}/disable", ['confirm' => true])
            ->assertOk()
            ->assertJsonPath('stages', [
                ['key' => 'pending_approval', 'status' => 'done'],
                ['key' => 'disabled', 'status' => 'current'],
            ]);

        $this->actingAsAdmin('auditor');
        $this->postJson("/api/admin/batches/{$id}/approve")->assertStatus(409);
        $this->assertSame(0, Card::where('batch_id', $id)->count());
    }

    public function test_disable_twice_or_while_generating_is_409(): void
    {
        $id = $this->createBatch($this->university, $this->tier, 3)->json('id');
        $this->postJson("/api/admin/batches/{$id}/disable", ['confirm' => true])->assertOk();
        $this->postJson("/api/admin/batches/{$id}/disable", ['confirm' => true])
            ->assertStatus(409)->assertJsonPath('code', 'invalid_batch_state');

        Queue::fake();
        $generating = $this->createBatch($this->university, $this->tier, 3)->assertJsonPath('stage', 'generating')->json('id');
        $this->postJson("/api/admin/batches/{$generating}/disable", ['confirm' => true])
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_batch_state')
            ->assertJsonPath('stage', 'generating')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'قيد التوليد'));

        $this->assertSame(1, AuditLog::where('action', 'batch.disabled')->count());
    }

    // ---- four-eyes & retry -----------------------------------------------------

    public function test_creator_cannot_approve_their_own_large_batch(): void
    {
        config(['cards.large_batch_threshold' => 10]);
        $creator = $this->actingAsAdmin('super_admin');
        $id = $this->createBatch($this->university, $this->tier, 10)->json('id');

        $this->postJson("/api/admin/batches/{$id}/approve")
            ->assertStatus(403)
            ->assertJsonPath('code', 'self_approval_forbidden');
        $this->assertSame('pending_approval', Batch::find($id)->state);

        $auditor = $this->actingAsAdmin('auditor');
        $this->postJson("/api/admin/batches/{$id}/approve")
            ->assertOk()
            ->assertJsonPath('approved_by.id', $auditor->id)
            ->assertJsonPath('created_by.id', $creator->id);
    }

    public function test_retry_generation_completes_a_stuck_batch(): void
    {
        Queue::fake();
        $id = $this->createBatch($this->university, $this->tier, 6)->assertJsonPath('stage', 'generating')->json('id');
        Queue::fake(); // reset: the first job "was lost"

        $this->postJson("/api/admin/batches/{$id}/retry-generation")->assertOk();
        Queue::assertPushed(GenerateBatchCards::class, fn ($job) => $job->batchId === $id);
        $this->assertSame(1, AuditLog::where('action', 'batch.generation_retried')->count());

        // Run it for real (dispatchSync would be captured by Queue::fake).
        app()->call([new GenerateBatchCards($id), 'handle']);
        $this->getJson("/api/admin/batches/{$id}")->assertJsonPath('stage', 'generated')->assertJsonPath('cards_generated', 6);
    }

    public function test_retry_only_while_generating(): void
    {
        $id = $this->createBatch($this->university, $this->tier, 3)->json('id'); // already generated (sync)

        $this->postJson("/api/admin/batches/{$id}/retry-generation")
            ->assertStatus(409)->assertJsonPath('code', 'invalid_batch_state');
    }
}
