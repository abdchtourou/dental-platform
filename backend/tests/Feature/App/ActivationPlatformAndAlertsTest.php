<?php

namespace Tests\Feature\App;

use App\Models\ActivationAttempt;
use App\Models\FraudAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/** backend_requests #17 (device platform) and #13 (structured fraud alerts) through the real service. */
class ActivationPlatformAndAlertsTest extends TestCase
{
    use BuildsAppData;
    use RefreshDatabase;

    private function attempt(array $extra = [])
    {
        return $this->postJson('/api/app/v1/activations', $extra + [
            'serial' => 'DM-000777', 'code' => 'WRONG-CODE', 'method' => 'qr', 'device_id' => 'dev-abc', 'course_ids' => [1],
        ]);
    }

    public function test_platform_is_optional_stored_lower_case_and_shown_in_the_log(): void
    {
        $student = $this->makeStudent(null, ['full_name' => 'Lina']);
        Sanctum::actingAs($student, ['*'], 'student');

        $this->attempt(['platform' => 'Android'])->assertStatus(422)->assertJsonPath('code', 'CODE_INVALID');
        $this->attempt()->assertStatus(422)->assertJsonPath('code', 'CODE_INVALID'); // older app: no platform
        $this->attempt(['platform' => 'windows'])->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonPath('field', 'platform');

        $this->assertSame(['android', null], ActivationAttempt::orderBy('id')->pluck('platform')->all());

        $this->actingAsAdmin('support');
        $rows = $this->getJson('/api/admin/activation-attempts')->assertOk()->json('data');
        $this->assertSame([null, 'android'], array_column($rows, 'platform')); // newest first
    }

    public function test_alerts_written_by_the_service_carry_meta_and_render_in_arabic(): void
    {
        $student = $this->makeStudent(null, ['full_name' => 'Omar K']);
        Sanctum::actingAs($student, ['*'], 'student');
        foreach (range(1, 5) as $i) {
            $this->attempt(['platform' => 'ios'])->assertStatus(422);
        }

        $repeated = FraudAlert::where('type', 'repeated_failures')->firstOrFail();
        $this->assertSame(['failures' => 3, 'window_minutes' => (int) config('activation.window_minutes')], $repeated->meta);
        $frozen = FraudAlert::where('type', 'device_frozen')->where('subject', 'device:dev-abc')->firstOrFail();
        $this->assertSame(5, $frozen->meta['failures']);
        $this->assertNotEmpty($frozen->meta['frozen_until']);

        $this->actingAsAdmin('support');
        $rows = collect($this->getJson('/api/admin/fraud-alerts')->assertOk()->json('data'));
        $row = $rows->firstWhere('id', $repeated->id);
        $this->assertSame(['id' => $student->id, 'full_name' => 'Omar K'], $row['student']);
        $this->assertSame(['type' => 'student', 'value' => (string) $student->id], $row['subject']);
        $this->assertSame(trans('admin.fraud.repeated_failures', ['student' => 'Omar K', 'failures' => 3, 'minutes' => config('activation.window_minutes')], 'ar'), $row['details_ar']);
        $device = $rows->firstWhere('id', $frozen->id);
        $this->assertSame('dev-abc', $device['device_id']);
        $this->assertStringContainsString('dev-abc', $device['details_ar']);
    }
}
