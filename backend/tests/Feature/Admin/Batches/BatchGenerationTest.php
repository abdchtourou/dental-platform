<?php

namespace Tests\Feature\Admin\Batches;

use App\Jobs\GenerateBatchCards;
use App\Models\Batch;
use App\Models\Card;
use App\Services\Cards\CardCodeHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class BatchGenerationTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        $this->actingAsAdmin();
    }

    public function test_cards_have_contiguous_serials_and_hmac_hashes_of_the_secret_codes(): void
    {
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);
        $batch = Batch::find($this->createBatch($u, $tier, 30)->json('id'));

        $cards = Card::where('batch_id', $batch->id)->orderBy('serial_no')->get()->makeVisible(['activation_code_hash', 'backup_code_hash']);
        $this->assertSame(range(1, 30), $cards->pluck('serial_no')->all());
        $this->assertSame('DM-000001', $cards->first()->serial);
        $this->assertSame('DM-000030', $cards->last()->serial);

        $secrets = $this->secretsOf($batch);
        $hasher = app(CardCodeHasher::class);
        $this->assertCount(30, $secrets);

        foreach ($secrets as $i => [$serialNo, $activation, $backup]) {
            $card = $cards[$i];
            $this->assertSame($card->serial_no, $serialNo);
            $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{24}$/', $activation);
            $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/', $backup);

            $this->assertSame(hash_hmac('sha256', $activation, base64_decode(substr(config('cards.hash_key'), 7))), $card->activation_code_hash);
            $this->assertTrue($hasher->verify($activation, $card->activation_code_hash));
            $this->assertTrue($hasher->verify(strtolower(str_replace('-', ' ', $backup)), $card->backup_code_hash), 'typed backup code is normalized');
            $this->assertFalse($hasher->verify($backup, $card->activation_code_hash));
        }

        $this->assertCount(30, array_unique(array_column($secrets, 1)), 'activation codes are unique');
    }

    public function test_secrets_file_is_encrypted_at_rest(): void
    {
        [$u, $tier] = $this->readyUniversity();
        $batch = Batch::find($this->createBatch($u, $tier, 5)->json('id'));

        $raw = Storage::disk('card_secrets')->get("batch-{$batch->id}.enc");
        foreach ($this->secretsOf($batch) as [, $activation, $backup]) {
            $this->assertStringNotContainsString($activation, $raw);
            $this->assertStringNotContainsString($backup, $raw);
        }
        $this->assertSame([], array_values(array_filter(Storage::disk('card_secrets')->allFiles(), fn ($f) => str_ends_with($f, '.tmp'))));
    }

    public function test_running_the_job_again_changes_nothing(): void
    {
        [$u, $tier] = $this->readyUniversity();
        $batch = Batch::find($this->createBatch($u, $tier, 12)->json('id'));
        $before = Card::where('batch_id', $batch->id)->orderBy('id')->get()->makeVisible('activation_code_hash')->toArray();

        (new GenerateBatchCards($batch->id))->handle(app(CardCodeHasher::class), app(\App\Services\Cards\CardCodeGenerator::class), app(\App\Services\Cards\BatchSecretStore::class));
        GenerateBatchCards::dispatchSync($batch->id);

        $after = Card::where('batch_id', $batch->id)->orderBy('id')->get()->makeVisible('activation_code_hash')->toArray();
        $this->assertSame($before, $after);
        $this->assertSame('generated', $batch->fresh()->state);
    }

    public function test_retry_after_partial_insert_reuses_the_same_codes(): void
    {
        [$u, $tier] = $this->readyUniversity();
        $batch = Batch::find($this->createBatch($u, $tier, 20)->json('id'));
        $expected = Card::where('batch_id', $batch->id)->orderBy('serial_no')->pluck('activation_code_hash', 'serial_no')->all();

        // Simulate a crash half-way: only part of the rows made it, state still `generating`.
        Card::where('batch_id', $batch->id)->where('serial_no', '>', 8)->delete();
        $batch->forceFill(['state' => Batch::GENERATING])->save();

        GenerateBatchCards::dispatchSync($batch->id);

        $this->assertSame('generated', $batch->fresh()->state);
        $this->assertSame($expected, Card::where('batch_id', $batch->id)->orderBy('serial_no')->pluck('activation_code_hash', 'serial_no')->all());
    }

    public function test_job_refuses_cards_without_their_secrets_file(): void
    {
        [$u, $tier] = $this->readyUniversity();
        $batch = Batch::find($this->createBatch($u, $tier, 3)->json('id'));
        Storage::disk('card_secrets')->delete("batch-{$batch->id}.enc");
        $batch->forceFill(['state' => Batch::GENERATING])->save();

        try {
            (new GenerateBatchCards($batch->id))->handle(app(CardCodeHasher::class), app(\App\Services\Cards\CardCodeGenerator::class), app(\App\Services\Cards\BatchSecretStore::class));
            $this->fail('Expected the job to refuse');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('no secrets file', $e->getMessage());
        }
        $this->assertSame(3, Card::where('batch_id', $batch->id)->count());
        $this->assertSame('generating', $batch->fresh()->state);
    }

    public function test_job_does_nothing_for_batches_awaiting_approval(): void
    {
        config(['cards.large_batch_threshold' => 10]);
        [$u, $tier] = $this->readyUniversity();
        $id = $this->createBatch($u, $tier, 10)->json('id');

        GenerateBatchCards::dispatchSync($id);

        $this->assertSame(0, Card::where('batch_id', $id)->count());
        $this->assertSame('pending_approval', Batch::find($id)->state);
        $this->assertFalse(Storage::disk('card_secrets')->exists("batch-{$id}.enc"));
    }

    public function test_job_is_queued_after_commit_with_only_the_batch_id(): void
    {
        Queue::fake();
        [$u, $tier] = $this->readyUniversity();

        $id = $this->createBatch($u, $tier, 10)->assertJsonPath('stage', 'generating')->json('id');

        Queue::assertPushed(GenerateBatchCards::class, fn ($job) => $job->batchId === $id);

        // The serialized job carries the id only: no codes ever sit in the jobs table.
        $payload = serialize(new GenerateBatchCards($id));
        $this->assertStringContainsString('batchId', $payload);
        $this->assertStringNotContainsStringIgnoringCase('code', $payload);
    }

    public function test_full_size_batch_generates_in_chunks(): void
    {
        [$u, $tier] = $this->readyUniversity();
        config(['cards.large_batch_threshold' => 20000, 'cards.generation_chunk' => 500]);

        $id = $this->createBatch($u, $tier, 1999)->assertCreated()->json('id');

        $this->assertSame(1999, Card::where('batch_id', $id)->count());
        $this->assertSame(1999, Card::where('batch_id', $id)->distinct()->count('serial'));
    }
}
