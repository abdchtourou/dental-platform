<?php

namespace Tests\Feature\Admin;

use App\Models\ActivationAttempt;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Card;
use App\Models\FraudAlert;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsBatches;
use Tests\Concerns\BuildsPeople;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use BuildsBatches;
    use BuildsPeople;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
    }

    private function attempt(Student $student, array $attributes = []): ActivationAttempt
    {
        return ActivationAttempt::forceCreate($attributes + [
            'student_id' => $student->id, 'serial_input' => 'DM-000001', 'method' => 'qr',
            'success' => false, 'failure_code' => 'card_not_found', 'device_id' => 'dev-1',
        ]);
    }

    // ---- activation log --------------------------------------------------------------

    public function test_activation_log_rows_and_never_codes(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity(['prefix' => 'DM']);
        $batchId = $this->createBatch($u, $tier, 3)->json('id');
        $card = Card::where('batch_id', $batchId)->orderBy('serial_no')->first();
        $student = $this->student($u, ['full_name' => 'Omar']);
        $this->attempt($student, ['created_at' => now()->subHour()]);
        $ok = $this->attempt($student, ['card_id' => $card->id, 'serial_input' => 'dm-1', 'success' => true, 'failure_code' => null, 'method' => 'manual']);

        $this->actingAsAdmin('support');
        $response = $this->getJson('/api/admin/activation-attempts')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $ok->id) // newest first
            ->assertJsonPath('data.0.student', ['id' => $student->id, 'full_name' => 'Omar'])
            ->assertJsonPath('data.0.serial_input', 'dm-1')
            ->assertJsonPath('data.0.card_serial', 'DM-000001')
            ->assertJsonPath('data.0.method', 'manual')
            ->assertJsonPath('data.0.success', true)
            ->assertJsonPath('data.1.card_serial', null)
            ->assertJsonPath('data.1.failure_code', 'card_not_found');

        $body = $response->getContent();
        $card->makeVisible(['activation_code_hash', 'backup_code_hash']);
        $this->assertStringNotContainsString($card->activation_code_hash, $body);
        $this->assertStringNotContainsString('code_hash', $body);
        $this->assertStringNotContainsString('"ip"', $body);
        foreach ($this->secretsOf($batchId) as [, $activation, $backup]) {
            $this->assertStringNotContainsString($activation, $body);
            $this->assertStringNotContainsString($backup, $body);
        }
    }

    public function test_activation_log_filters(): void
    {
        $this->actingAsAdmin();
        $damascus = $this->makeUniversity();
        $aleppo = $this->makeUniversity();
        $a = $this->student($damascus);
        $b = $this->student($aleppo);
        $this->attempt($a, ['success' => true, 'failure_code' => null, 'created_at' => '2026-11-01 10:00:00', 'serial_input' => 'DM-000777']);
        $this->attempt($a, ['created_at' => '2026-11-10 23:59:00', 'device_id' => 'dev-x']);
        $this->attempt($b, ['created_at' => '2026-11-20 08:00:00']);

        $this->getJson('/api/admin/activation-attempts?success=1')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/activation-attempts?success=0')->assertJsonPath('meta.total', 2);
        $this->getJson("/api/admin/activation-attempts?university_id={$aleppo->id}")->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/activation-attempts?from=2026-11-10&to=2026-11-10')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/activation-attempts?from=2026-11-02')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/admin/activation-attempts?q=777')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/activation-attempts?device_id=dev-x')->assertJsonPath('meta.total', 1);

        $this->getJson('/api/admin/activation-attempts?from=2026-11-10&to=2026-11-01')->assertStatus(422)->assertJsonPath('field', 'to');
        $this->getJson('/api/admin/activation-attempts?from=10/11/2026')->assertStatus(422)->assertJsonPath('field', 'from');
        $this->getJson('/api/admin/activation-attempts?success=maybe')->assertStatus(422)->assertJsonPath('field', 'success');
    }

    public function test_activation_log_is_empty_without_data_and_has_no_n_plus_one(): void
    {
        $this->actingAsAdmin();
        $this->getJson('/api/admin/activation-attempts')->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('data', []);

        $u = $this->makeUniversity();
        foreach (range(1, 2) as $i) {
            $this->attempt($this->student($u));
        }
        $few = $this->countQueries(fn () => $this->getJson('/api/admin/activation-attempts')->assertOk());
        foreach (range(1, 10) as $i) {
            $this->attempt($this->student($u));
        }
        $many = $this->countQueries(fn () => $this->getJson('/api/admin/activation-attempts')->assertOk());

        $this->assertSame($few, $many);
    }

    // ---- fraud alerts ------------------------------------------------------------------

    public function test_fraud_alert_list_and_review(): void
    {
        // created_at is not fillable: forceCreate so the "newest first" order is meaningful.
        $old = FraudAlert::forceCreate(['type' => 'repeated_wrong_codes', 'severity' => 'high', 'details' => 'x', 'created_at' => now()->subDay()]);
        $new = FraudAlert::forceCreate(['type' => 'serial_scanning', 'severity' => 'medium', 'details' => 'y', 'created_at' => now()]);
        FraudAlert::forceCreate(['type' => 'old', 'severity' => 'low', 'details' => 'z', 'status' => 'reviewed', 'created_at' => now()->subDays(2)]);

        $this->actingAsAdmin('support');
        $this->getJson('/api/admin/fraud-alerts')
            ->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('open_count', 2)->assertJsonPath('data.0.id', $new->id);
        $this->getJson('/api/admin/fraud-alerts?status=open')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/admin/fraud-alerts?status=nope')->assertStatus(422);

        $auditor = $this->actingAsAdmin('auditor');
        $this->postJson("/api/admin/fraud-alerts/{$old->id}/review", ['note' => 'Student contacted, false alarm'])
            ->assertOk()
            ->assertJsonPath('status', 'reviewed')
            ->assertJsonPath('reviewed_by', ['id' => $auditor->id, 'full_name' => $auditor->full_name])
            ->assertJsonPath('reviewed_at', fn ($v) => $v !== null)
            ->assertJsonPath('open_count', 1);

        $this->postJson("/api/admin/fraud-alerts/{$old->id}/review")
            ->assertStatus(409)->assertJsonPath('code', 'alert_already_reviewed');

        $log = AuditLog::where('action', 'fraud_alert.reviewed')->sole();
        $this->assertSame('Student contacted, false alarm', $log->reason);
        $this->assertSame($auditor->id, $old->fresh()->reviewed_by);
    }

    public static function roles(): array
    {
        return [['super_admin', true], ['auditor', true], ['support', false]];
    }

    #[DataProvider('roles')]
    public function test_role_matrix(string $role, bool $canReview): void
    {
        $alert = FraudAlert::create(['type' => 't', 'severity' => 'low', 'details' => 'd']);
        $this->actingAsAdmin($role);

        $this->getJson('/api/admin/activation-attempts')->assertOk();
        $this->getJson('/api/admin/fraud-alerts')->assertOk();
        $review = $this->postJson("/api/admin/fraud-alerts/{$alert->id}/review");

        $canReview ? $review->assertOk() : $review->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->assertSame($canReview ? 'reviewed' : 'open', $alert->fresh()->status);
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
