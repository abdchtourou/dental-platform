<?php

namespace Tests\Feature\Admin\Batches;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Services\Admin\BatchLifecycleService;
use App\Services\Cards\CardCodeHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class BatchExportTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        Storage::fake('card_exports');
        $this->actingAsAdmin();
    }

    private function generatedBatch(int $quantity = 5, string $prefix = 'DM'): Batch
    {
        [$u, $tier] = $this->readyUniversity(['prefix' => $prefix]);

        return Batch::find($this->createBatch($u, $tier, $quantity)->assertJsonPath('stage', 'generated')->json('id'));
    }

    public function test_export_moves_to_printed_deletes_secrets_and_returns_one_time_link(): void
    {
        $batch = $this->generatedBatch();
        $secrets = $this->secretsOf($batch);

        $response = $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'csv'])
            ->assertOk()
            ->assertJsonPath('format', 'CSV')
            ->assertJsonPath('one_time', true)
            ->assertJsonPath('batch.stage', 'printed')
            ->assertJsonPath('batch.next_action', 'deliver');

        $url = $response->json('download_url');
        $this->assertStringContainsString("/api/admin/batches/{$batch->id}/download?", $url);
        $this->assertStringContainsString('signature=', $url);
        $this->assertEqualsWithDelta(now()->addMinutes(15)->getTimestamp(), strtotime($response->json('expires_at')), 5);

        $this->assertNotNull($batch->fresh()->exported_at);
        $this->assertFalse(Storage::disk('card_secrets')->exists("batch-{$batch->id}.enc"), 'plaintext source deleted');
        $this->assertTrue(Storage::disk('card_exports')->exists("batch-{$batch->id}.csv.enc"));

        // Export file is encrypted at rest.
        $raw = Storage::disk('card_exports')->get("batch-{$batch->id}.csv.enc");
        foreach ($secrets as [, $activation, $backup]) {
            $this->assertStringNotContainsString($activation, $raw);
            $this->assertStringNotContainsString($backup, $raw);
        }

        $this->assertSame(1, AuditLog::where('action', 'batch.exported')->count());
    }

    public function test_download_works_once_and_contents_match_the_hashes(): void
    {
        $batch = $this->generatedBatch(5);
        $secrets = $this->secretsOf($batch);
        $url = $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'CSV'])->json('download_url');

        // No bearer token needed: the signature is the credential.
        $this->app['auth']->forgetGuards();
        $download = $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$batch->code.'_DM-000001_DM-000005.csv"');
        $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));

        $lines = explode("\n", trim($download->getContent()));
        $this->assertSame('serial,activation_code,backup_code', $lines[0]);
        $this->assertCount(6, $lines);

        $hasher = app(CardCodeHasher::class);
        $cards = $batch->cards()->orderBy('serial_no')->get()->makeVisible(['activation_code_hash', 'backup_code_hash']);
        foreach (array_slice($lines, 1) as $i => $line) {
            [$serial, $activation, $backup] = explode(',', $line);
            $this->assertSame($cards[$i]->serial, $serial);
            $this->assertSame($secrets[$i][1], $activation);
            $this->assertTrue($hasher->verify($activation, $cards[$i]->activation_code_hash));
            $this->assertTrue($hasher->verify($backup, $cards[$i]->backup_code_hash));
        }

        // File gone, second use refused.
        $this->assertFalse(Storage::disk('card_exports')->exists("batch-{$batch->id}.csv.enc"));
        $this->assertNotNull($batch->fresh()->export_downloaded_at);
        $this->get($url)->assertStatus(410)->assertJsonPath('code', 'export_already_downloaded');

        $this->assertSame(1, AuditLog::where('action', 'batch.export_downloaded')->count());
    }

    public function test_second_export_is_409_and_keeps_the_first_file(): void
    {
        $batch = $this->generatedBatch();
        $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'CSV'])->assertOk();

        $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'CSV'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'batch_already_exported')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'أوقف الدفعة وأنشئ دفعة جديدة'));

        $this->assertTrue(Storage::disk('card_exports')->exists("batch-{$batch->id}.csv.enc"), 'a refused export must not delete the pending file');
        $this->assertSame(1, AuditLog::where('action', 'batch.exported')->count());
    }

    public function test_export_after_download_is_still_409(): void
    {
        $batch = $this->generatedBatch();
        $url = $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'CSV'])->json('download_url');
        $this->get($url)->assertOk();

        $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'CSV'])
            ->assertStatus(409)->assertJsonPath('code', 'batch_already_exported');
    }

    public function test_export_only_from_generated(): void
    {
        config(['cards.large_batch_threshold' => 10]);
        [$u, $tier] = $this->readyUniversity();
        $pending = $this->createBatch($u, $tier, 10)->json('id');

        $this->postJson("/api/admin/batches/{$pending}/export", ['format' => 'CSV'])
            ->assertStatus(409)->assertJsonPath('code', 'invalid_batch_state');
        $this->assertNull(Batch::find($pending)->exported_at);
    }

    public function test_pdf_and_bad_formats_are_refused(): void
    {
        $batch = $this->generatedBatch();

        $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'PDF'])
            ->assertStatus(422)->assertJsonPath('code', 'export_format_not_supported');
        $this->postJson("/api/admin/batches/{$batch->id}/export", [])
            ->assertStatus(422)->assertJsonPath('field', 'format');

        $this->assertSame('generated', $batch->fresh()->state);
        $this->assertTrue(Storage::disk('card_secrets')->exists("batch-{$batch->id}.enc"));
    }

    public function test_tampered_or_expired_links_are_refused(): void
    {
        $batch = $this->generatedBatch();
        $url = $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'CSV'])->json('download_url');

        $this->get(str_replace('admin=', 'admin=9', $url))
            ->assertStatus(403)->assertJsonPath('code', 'invalid_or_expired_link');
        $this->get(preg_replace('/signature=[0-9a-f]+/', 'signature=deadbeef', $url))
            ->assertStatus(403)->assertJsonPath('code', 'invalid_or_expired_link');
        $this->get("/api/admin/batches/{$batch->id}/download")
            ->assertStatus(403)->assertJsonPath('code', 'invalid_or_expired_link');

        $this->travel(16)->minutes();
        $this->get($url)->assertStatus(403)->assertJsonPath('code', 'invalid_or_expired_link');

        $this->assertNull($batch->fresh()->export_downloaded_at);
    }

    public function test_expired_export_files_are_purged(): void
    {
        $batch = $this->generatedBatch();
        $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'CSV'])->assertOk();

        $this->travel(10)->minutes();
        $this->artisan('cards:purge-files')->assertSuccessful();
        $this->assertTrue(Storage::disk('card_exports')->exists("batch-{$batch->id}.csv.enc"));

        $this->travel(6)->minutes();
        $this->artisan('cards:purge-files')->assertSuccessful();
        $this->assertFalse(Storage::disk('card_exports')->exists("batch-{$batch->id}.csv.enc"));
    }

    public function test_purge_removes_secrets_of_batches_past_generated(): void
    {
        $keep = $this->generatedBatch(prefix: 'KP');
        $orphan = $this->generatedBatch(prefix: 'OR');
        $orphan->forceFill(['state' => 'printed'])->save(); // e.g. secrets delete failed after an export

        $result = app(BatchLifecycleService::class)->purgeFiles();

        $this->assertSame(1, $result['secrets_deleted']);
        $this->assertTrue(Storage::disk('card_secrets')->exists("batch-{$keep->id}.enc"));
        $this->assertFalse(Storage::disk('card_secrets')->exists("batch-{$orphan->id}.enc"));
    }

    public function test_link_of_a_deactivated_admin_stops_working(): void
    {
        $batch = $this->generatedBatch();
        $admin = $this->actingAsAdmin();
        $url = $this->postJson("/api/admin/batches/{$batch->id}/export", ['format' => 'CSV'])->json('download_url');

        $admin->forceFill(['is_active' => false])->save();

        $this->get($url)->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->assertNull($batch->fresh()->export_downloaded_at);
    }
}
