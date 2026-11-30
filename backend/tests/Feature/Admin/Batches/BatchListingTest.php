<?php

namespace Tests\Feature\Admin\Batches;

use App\Models\Batch;
use App\Models\Card;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class BatchListingTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        $this->actingAsAdmin();
    }

    /** One batch per stage. Later stages are set directly because export/deliver arrive in step 2b. */
    private function batchPerStage(): array
    {
        config(['cards.large_batch_threshold' => 50]);
        [$u, $tier, $office] = $this->readyUniversity(['prefix' => 'DM']);

        $ids = [];
        $ids['pending_approval'] = $this->createBatch($u, $tier, 50)->json('id');
        foreach (['generated', 'printed', 'delivered', 'disabled'] as $state) {
            $ids[$state] = $this->createBatch($u, $tier, 4)->json('id');
        }

        Batch::find($ids['printed'])->forceFill(['state' => 'printed', 'exported_at' => now()])->save();
        Batch::find($ids['delivered'])->forceFill(['state' => 'delivered', 'exported_at' => now(), 'delivered_at' => now(), 'office_id' => $office->id])->save();
        Batch::find($ids['disabled'])->forceFill(['state' => 'disabled', 'exported_at' => now(), 'delivered_at' => now(), 'disabled_at' => now(), 'office_id' => $office->id])->save();

        // 1 of 4 cards activated in the delivered batch.
        Card::where('batch_id', $ids['delivered'])->orderBy('serial_no')->first()
            ->update(['activated_by' => $this->makeStudentFor($u)->id, 'activated_at' => now(), 'activation_method' => 'qr']);

        return [$ids, $u, $office];
    }

    public function test_filters_and_counts(): void
    {
        [$ids] = $this->batchPerStage();

        $this->getJson('/api/admin/batches')
            ->assertOk()
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('counts', ['all' => 5, 'awaiting_approval' => 1, 'awaiting_print' => 1, 'awaiting_delivery' => 1, 'at_offices' => 1]);

        $expect = ['awaiting_approval' => 'pending_approval', 'awaiting_print' => 'generated', 'awaiting_delivery' => 'printed', 'at_offices' => 'delivered'];
        foreach ($expect as $filter => $state) {
            $this->getJson("/api/admin/batches?filter={$filter}")
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $ids[$state])
                ->assertJsonPath('counts.all', 5); // counts ignore the tab filter
        }

        $this->getJson('/api/admin/batches?filter=nonsense')->assertStatus(422)->assertJsonPath('field', 'filter');
    }

    public function test_row_columns_activated_count_and_next_action(): void
    {
        [$ids, $u, $office] = $this->batchPerStage();

        $rows = collect($this->getJson('/api/admin/batches')->json('data'))->keyBy('id');

        $delivered = $rows[$ids['delivered']];
        $this->assertSame($u->name, $delivered['university']['name']);
        $this->assertSame('One course', $delivered['tier']['name']);
        $this->assertSame(4, $delivered['quantity']);
        $this->assertSame('delivered', $delivered['stage']);
        $this->assertSame(['id' => $office->id, 'name' => 'Library'], $delivered['office']);
        $this->assertSame(['count' => 1, 'total' => 4], $delivered['activated']);
        $this->assertNull($delivered['next_action']);

        $this->assertSame('approve', $rows[$ids['pending_approval']]['next_action']);
        $this->assertSame('export', $rows[$ids['generated']]['next_action']);
        $this->assertSame('deliver', $rows[$ids['printed']]['next_action']);
        $this->assertNull($rows[$ids['generated']]['office']);

        // Newest first.
        $this->assertSame($ids['disabled'], $this->getJson('/api/admin/batches')->json('data.0.id'));
    }

    public function test_university_filter_search_and_pagination(): void
    {
        [$ids] = $this->batchPerStage();
        [$other, $otherTier] = $this->readyUniversity(['prefix' => 'HM', 'name' => 'Homs']);
        $this->createBatch($other, $otherTier, 2)->assertCreated();

        $this->getJson("/api/admin/batches?university_id={$other->id}")
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('counts.all', 1);

        $this->getJson('/api/admin/batches?q=Homs')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/batches?q='.Batch::find($ids['printed'])->code)
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $ids['printed']);

        $this->getJson('/api/admin/batches?page_size=2&page=3')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta', ['page' => 3, 'page_size' => 2, 'total' => 6, 'last_page' => 3]);
    }

    public function test_show_has_stage_indicator(): void
    {
        [$ids] = $this->batchPerStage();

        $this->getJson("/api/admin/batches/{$ids['printed']}")
            ->assertOk()
            ->assertJsonPath('requires_approval', false)
            ->assertJsonPath('stages', [
                ['key' => 'generating', 'status' => 'done'],
                ['key' => 'generated', 'status' => 'done'],
                ['key' => 'printed', 'status' => 'current'],
                ['key' => 'delivered', 'status' => 'upcoming'],
            ])
            ->assertJsonPath('cards_generated', 4)
            ->assertJsonPath('serial_from', fn ($v) => str_starts_with($v, 'DM-'));

        $this->getJson("/api/admin/batches/{$ids['pending_approval']}")
            ->assertJsonPath('requires_approval', true)
            ->assertJsonPath('stages.0', ['key' => 'pending_approval', 'status' => 'current'])
            ->assertJsonPath('stages.4', ['key' => 'delivered', 'status' => 'upcoming']);

        $this->getJson("/api/admin/batches/{$ids['disabled']}")
            ->assertJsonPath('stages.3', ['key' => 'delivered', 'status' => 'done'])
            ->assertJsonPath('stages.4', ['key' => 'disabled', 'status' => 'current']);

        $this->getJson('/api/admin/batches/999')->assertStatus(404)->assertJsonPath('code', 'not_found');
    }

    public function test_journey_reflects_batch_stages(): void
    {
        $this->batchPerStage();
        $u = \App\Models\University::where('prefix', 'DM')->first();

        $this->getJson("/api/admin/universities/{$u->id}")
            ->assertJsonPath('journey.progress', 7)
            ->assertJsonPath('journey.status', 'operating');
    }
}
