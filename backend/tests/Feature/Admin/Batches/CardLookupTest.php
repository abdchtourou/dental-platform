<?php

namespace Tests\Feature\Admin\Batches;

use App\Models\Batch;
use App\Models\Card;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class CardLookupTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        $this->actingAsAdmin();

        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);
        $this->batch = Batch::find($this->createBatch($u, $tier, 150)->json('id'));
        $this->actingAsAdmin('support'); // lookups are open to every role
    }

    public static function serialSpellings(): array
    {
        return [['DM-000123'], ['dm-000123'], ['DM000123'], ['dm-123'], ['Dm123'], ['  DM-123  ']];
    }

    #[DataProvider('serialSpellings')]
    public function test_serial_is_case_insensitive_and_padded(string $input): void
    {
        $this->getJson('/api/admin/cards/'.rawurlencode($input))
            ->assertOk()
            ->assertJsonPath('serial', 'DM-000123')
            ->assertJsonPath('serial_no', 123);
    }

    public function test_details_for_a_generated_card(): void
    {
        $this->getJson('/api/admin/cards/DM-000001')
            ->assertOk()
            ->assertJsonPath('status', 'not_yet_delivered')
            ->assertJsonPath('university.prefix', 'DM')
            ->assertJsonPath('tier.name', 'One course')
            ->assertJsonPath('batch', ['id' => $this->batch->id, 'code' => $this->batch->code, 'stage' => 'generated'])
            ->assertJsonPath('office', null)
            ->assertJsonPath('activation', null)
            ->assertJsonMissingPath('activation_code_hash')
            ->assertJsonMissingPath('backup_code_hash');
    }

    public function test_status_priority(): void
    {
        $this->assertStatus('not_yet_delivered');

        $this->batch->forceFill(['state' => 'printed'])->save();
        $this->assertStatus('not_yet_delivered');

        $this->batch->forceFill(['state' => 'delivered', 'delivered_at' => now()])->save();
        $this->assertStatus('ready_to_activate');

        $this->batch->forceFill(['state' => 'disabled', 'disabled_at' => now()])->save();
        $this->assertStatus('disabled');

        // consumed beats disabled: activated cards stay valid after the batch is disabled.
        $student = $this->makeStudentFor($this->batch->university);
        Card::where('serial', 'DM-000001')->update(['activated_by' => $student->id, 'activated_at' => now(), 'activation_method' => 'manual']);

        $this->getJson('/api/admin/cards/DM-000001')
            ->assertJsonPath('status', 'consumed')
            ->assertJsonPath('activation.student', ['id' => $student->id, 'full_name' => $student->full_name, 'university_number' => $student->university_number])
            ->assertJsonPath('activation.method', 'manual')
            ->assertJsonPath('activation.at', fn ($v) => $v !== null);

        $this->getJson('/api/admin/cards/DM-000002')->assertJsonPath('status', 'disabled');
    }

    public function test_not_found_has_format_hint(): void
    {
        $this->getJson('/api/admin/cards/DM-999999')
            ->assertStatus(404)
            ->assertJsonPath('code', 'card_not_found')
            ->assertJsonPath('field', 'serial')
            ->assertJsonPath('message', trans('admin.card_not_found', ['serial' => 'DM-999999'], 'ar'));
    }

    public static function badSerials(): array
    {
        return [['D-1'], ['DMXYZ-1'], ['DM-1234567'], ['123'], ['DM--1'], ['DM-12a'], ['دم-123']];
    }

    #[DataProvider('badSerials')]
    public function test_invalid_format_is_422_with_hint(string $input): void
    {
        $this->getJson('/api/admin/cards/'.rawurlencode($input))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_serial_format')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'DM-000123'));
    }

    private function assertStatus(string $expected): void
    {
        $this->getJson('/api/admin/cards/DM-000001')->assertOk()->assertJsonPath('status', $expected);
        $this->assertSame($expected, Card::where('serial', 'DM-000001')->first()->status());
    }
}
