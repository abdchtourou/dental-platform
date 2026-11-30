<?php

namespace Tests\Feature\Admin\Batches;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Card;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

/**
 * Plaintext codes and their hashes must never leave the server through any API
 * response, audit log entry, queue payload or log message.
 */
class SecretsExposureTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();

        Event::listen(MessageLogged::class, function (MessageLogged $e) {
            $this->logged[] = $e->message.' '.json_encode($e->context);
        });
    }

    public function test_no_code_or_hash_appears_anywhere_visible(): void
    {
        config(['cards.large_batch_threshold' => 8]);
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);

        $responses = [];
        $responses[] = $this->postJson('/api/admin/batches/preview', ['university_id' => $u->id, 'tier_id' => $tier->id, 'quantity' => 5]);
        $responses[] = $smallCreate = $this->createBatch($u, $tier, 5, ['Idempotency-Key' => 'exposure-test-0001']);
        $responses[] = $this->createBatch($u, $tier, 5, ['Idempotency-Key' => 'exposure-test-0001']); // replay
        $responses[] = $large = $this->createBatch($u, $tier, 8);
        $this->actingAsAdmin('auditor');
        $responses[] = $this->postJson('/api/admin/batches/'.$large->json('id').'/approve')->assertOk();
        $responses[] = $this->getJson('/api/admin/batches');
        $responses[] = $this->getJson('/api/admin/batches/'.$smallCreate->json('id'));
        $responses[] = $this->getJson('/api/admin/universities/'.$u->id);
        foreach (range(1, 13) as $n) {
            $responses[] = $this->getJson(sprintf('/api/admin/cards/DM-%06d', $n));
        }

        $secrets = array_merge($this->secretsOf($smallCreate->json('id')), $this->secretsOf($large->json('id')));
        $this->assertCount(13, $secrets);

        $hashes = Card::all()->makeVisible(['activation_code_hash', 'backup_code_hash'])
            ->flatMap(fn ($c) => [$c->activation_code_hash, $c->backup_code_hash])->all();

        $needles = array_merge(array_column($secrets, 1), array_column($secrets, 2), $hashes);
        $this->assertCount(13 * 4, array_unique($needles));

        $haystacks = [
            'api responses' => implode("\n", array_map(fn ($r) => $r->getContent(), $responses)),
            'audit logs' => AuditLog::all()->toJson(),
            'idempotency store' => DB::table('idempotency_keys')->get()->toJson(),
            'queue table' => DB::table('jobs')->get()->toJson().DB::table('failed_jobs')->get()->toJson(),
            'log messages' => implode("\n", $this->logged),
        ];

        foreach ($haystacks as $where => $haystack) {
            foreach ($needles as $needle) {
                $this->assertStringNotContainsString($needle, $haystack, "A card secret leaked into {$where}");
            }
        }

        // And the responses never even carry the hash fields' names.
        $this->assertStringNotContainsString('code_hash', $haystacks['api responses']);
    }

    public function test_hidden_attributes_stay_hidden_when_serialized(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();
        $id = $this->createBatch($u, $tier, 2)->json('id');

        $json = Batch::with('cards')->find($id)->toJson();

        $this->assertStringNotContainsString('activation_code_hash', $json);
        $this->assertStringNotContainsString('backup_code_hash', $json);
    }

    public function test_failed_generation_logs_only_the_batch_id(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();
        $batch = Batch::find($this->createBatch($u, $tier, 3)->json('id'));
        $batch->forceFill(['state' => Batch::GENERATING])->save();
        $secrets = $this->secretsOf($batch);
        \Illuminate\Support\Facades\Storage::disk('card_secrets')->delete("batch-{$batch->id}.enc");

        (new \App\Jobs\GenerateBatchCards($batch->id))->failed(new \RuntimeException('boom'));

        $all = implode("\n", $this->logged);
        $this->assertStringContainsString((string) $batch->id, $all);
        foreach ($secrets as [, $activation, $backup]) {
            $this->assertStringNotContainsString($activation, $all);
            $this->assertStringNotContainsString($backup, $all);
        }
    }
}
