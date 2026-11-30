<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\CardTier;
use App\Models\Course;
use App\Models\Office;
use App\Services\Admin\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_university_create_and_update_are_audited_with_diff(): void
    {
        $admin = $this->actingAsAdmin();

        $id = $this->postJson('/api/admin/universities', ['name' => 'Uni', 'city' => 'Homs', 'prefix' => 'UN'])
            ->assertCreated()->json('id');

        $this->putJson("/api/admin/universities/{$id}", ['name' => 'Uni 2', 'city' => 'Homs'])->assertOk();

        $logs = AuditLog::orderBy('id')->get();
        $this->assertSame(['university.created', 'university.updated'], $logs->pluck('action')->all());
        $this->assertTrue($logs->every(fn ($l) => $l->actor_id === $admin->id && $l->entity === 'university' && $l->entity_id === $id));
        $this->assertSame(['before' => ['name' => 'Uni'], 'after' => ['name' => 'Uni 2']], $logs[1]->payload);
    }

    public function test_no_op_update_writes_no_audit_row(): void
    {
        $this->actingAsAdmin();
        $university = $this->makeUniversity();

        $this->putJson("/api/admin/universities/{$university->id}", ['name' => $university->name])->assertOk();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_course_tier_office_writes_are_audited(): void
    {
        $this->actingAsAdmin();
        $university = $this->makeUniversity();

        $courseId = $this->postJson("/api/admin/universities/{$university->id}/courses", [
            'name' => 'Endo', 'academic_year' => '5th',
            'tasks' => [['task_name' => 'RCT', 'patients_per_task' => 2]],
        ])->assertCreated()->json('id');
        $this->putJson("/api/admin/courses/{$courseId}", ['description' => 'updated'])->assertOk();

        $tierId = $this->postJson("/api/admin/universities/{$university->id}/tiers", [
            'name' => 'One', 'course_count' => 1, 'price' => 50000, 'office_commission' => 5000,
        ])->assertCreated()->json('id');
        $this->putJson("/api/admin/tiers/{$tierId}", ['name' => 'One course'])->assertOk();

        $officeId = $this->postJson("/api/admin/universities/{$university->id}/offices", [
            'name' => 'Library', 'deal_type' => 'prepaid',
        ])->assertCreated()->json('id');
        $this->putJson("/api/admin/offices/{$officeId}", ['name' => 'Library 2'])->assertOk();

        $this->assertSame(
            ['course.created', 'course.updated', 'tier.created', 'tier.updated', 'office.created', 'office.updated'],
            AuditLog::orderBy('id')->pluck('action')->all()
        );
    }

    public function test_failed_operation_leaves_no_audit_row_and_no_change(): void
    {
        $this->actingAsAdmin();
        $university = $this->makeUniversity(['prefix' => 'LK']);
        $university->forceFill(['prefix_locked' => true])->save();

        $this->putJson("/api/admin/universities/{$university->id}", ['prefix' => 'NW', 'name' => 'Changed'])
            ->assertStatus(409)
            ->assertExactJson(['code' => 'prefix_locked', 'message' => trans('admin.prefix_locked', [], 'ar'), 'field' => 'prefix']);

        $this->assertSame('LK', $university->fresh()->prefix);
        $this->assertSame('Test University', $university->fresh()->name);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_office_deal_type_locked_after_batches(): void
    {
        $admin = $this->actingAsAdmin();
        $university = $this->makeUniversity();
        Course::create(['university_id' => $university->id, 'name' => 'C', 'academic_year' => '5th']);
        $tier = CardTier::create(['university_id' => $university->id, 'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 10, 'validity_days' => 180]);
        $office = Office::create(['university_id' => $university->id, 'name' => 'O', 'deal_type' => 'consignment']);
        Batch::forceCreate([
            'code' => 'B-0001', 'university_id' => $university->id, 'tier_id' => $tier->id, 'office_id' => $office->id,
            'quantity' => 10, 'serial_start' => 1, 'state' => 'generated', 'created_by' => $admin->id,
        ]);

        $this->putJson("/api/admin/offices/{$office->id}", ['deal_type' => 'prepaid'])
            ->assertStatus(409)->assertJsonPath('code', 'deal_type_locked');
    }

    public function test_logger_refuses_to_write_outside_a_transaction(): void
    {
        $admin = $this->makeAdmin();
        $logger = app(AuditLogger::class);

        // RefreshDatabase wraps each test in a transaction; step out of it to simulate a bare call.
        $level = DB::transactionLevel();
        for ($i = 0; $i < $level; $i++) {
            DB::rollBack();
        }

        try {
            $this->expectException(\LogicException::class);
            $logger->log($admin, 'x', 'y');
        } finally {
            for ($i = 0; $i < $level; $i++) {
                DB::beginTransaction();
            }
        }
    }

    public function test_secret_keys_are_scrubbed_from_payload(): void
    {
        $admin = $this->makeAdmin();

        $log = DB::transaction(fn () => app(AuditLogger::class)->log($admin, 'test', 'thing', 1, [
            'password' => 'p', 'nested' => ['activation_code' => 'AAA', 'ok' => 1], 'serial' => 'DM-000001',
        ]));

        $this->assertSame(['nested' => ['ok' => 1], 'serial' => 'DM-000001'], $log->fresh()->payload);
    }
}
