<?php

namespace Tests\Feature\Admin;

use App\Models\CardTier;
use App\Models\Course;
use App\Models\Office;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** The capability table from the task spec, expressed as permission names. */
    public static function matrix(): array
    {
        return [
            'read' => ['read', true, true, true],
            'catalog.manage' => ['catalog.manage', true, false, false],
            'academic_years.manage' => ['academic_years.manage', true, false, false],
            'terms.manage' => ['terms.manage', true, false, false],
            'batches.create' => ['batches.create', true, false, false],
            'batches.approve' => ['batches.approve', true, true, false],
            'batches.deliver' => ['batches.deliver', true, false, false],
            'offices.collect' => ['offices.collect', true, true, false],
            'offices.adjust' => ['offices.adjust', true, true, false],
            'verifications.review' => ['verifications.review', true, true, false],
            'students.manual_credit' => ['students.manual_credit', true, true, true],
            'students.change_university' => ['students.change_university', true, true, true],
            'students.card_visibility' => ['students.card_visibility', true, true, false],
            'reports.handle' => ['reports.handle', true, true, true],
            'contacts.handle' => ['contacts.handle', true, true, true],
            'fraud.review' => ['fraud.review', true, true, false],
            'cards.lookup' => ['cards.lookup', true, true, true],
            'task_images.remove' => ['task_images.remove', true, true, true],
            'admins.manage' => ['admins.manage', true, false, false],
        ];
    }

    #[DataProvider('matrix')]
    public function test_config_matches_capability_table(string $permission, bool $sa, bool $aud, bool $sup): void
    {
        $this->assertSame($sa, $this->makeAdmin('super_admin')->hasPermission($permission));
        $this->assertSame($aud, $this->makeAdmin('auditor')->hasPermission($permission));
        $this->assertSame($sup, $this->makeAdmin('support')->hasPermission($permission));
    }

    public function test_every_configured_permission_is_declared(): void
    {
        $declared = array_keys(config('admin_permissions.permissions'));

        foreach (config('admin_permissions.roles') as $role => $permissions) {
            $this->assertSame([], array_values(array_diff($permissions, $declared)), "Undeclared permission in role {$role}");
        }

        $this->assertEqualsCanonicalizing($declared, array_keys(self::matrix()));
    }

    public function test_support_manual_credit_cap_is_two(): void
    {
        $this->assertSame(2, config('admin_permissions.limits.manual_credits_per_student.support'));
        $this->assertNull(config('admin_permissions.limits.manual_credits_per_student.auditor'));
    }

    public static function roles(): array
    {
        return [['super_admin'], ['auditor'], ['support']];
    }

    #[DataProvider('roles')]
    public function test_any_role_can_read_catalog(string $role): void
    {
        $university = $this->makeUniversity();
        $this->actingAsAdmin($role);

        $this->getJson('/api/admin/universities')->assertOk();
        $this->getJson("/api/admin/universities/{$university->id}/courses")->assertOk();
        $this->getJson("/api/admin/universities/{$university->id}/tiers")->assertOk();
        $this->getJson("/api/admin/universities/{$university->id}/offices")->assertOk();
    }

    public static function nonSuperRoles(): array
    {
        return [['auditor'], ['support']];
    }

    #[DataProvider('nonSuperRoles')]
    public function test_only_super_admin_can_write_catalog(string $role): void
    {
        [$university, $course, $tier, $office] = $this->catalog();
        $this->actingAsAdmin($role);

        $requests = [
            ['post', '/api/admin/universities', ['name' => 'X', 'city' => 'Y', 'prefix' => 'XY']],
            ['put', "/api/admin/universities/{$university->id}", ['name' => 'Renamed']],
            ['delete', "/api/admin/universities/{$university->id}", []],
            ['post', "/api/admin/universities/{$university->id}/courses", $this->coursePayload()],
            ['put', "/api/admin/courses/{$course->id}", ['description' => 'x']],
            ['post', "/api/admin/universities/{$university->id}/tiers", ['name' => 'T', 'course_count' => 1, 'price' => 10, 'office_commission' => 1]],
            ['put', "/api/admin/tiers/{$tier->id}", ['name' => 'x']],
            ['post', "/api/admin/universities/{$university->id}/offices", ['name' => 'O', 'deal_type' => 'prepaid']],
            ['put', "/api/admin/offices/{$office->id}", ['name' => 'x']],
        ];

        foreach ($requests as [$method, $uri, $body]) {
            $this->json($method, $uri, $body)
                ->assertStatus(403)
                ->assertJsonPath('code', 'forbidden');
        }

        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame('Test University', $university->fresh()->name);
    }

    public function test_super_admin_can_write_catalog(): void
    {
        [$university, $course, $tier, $office] = $this->catalog();
        $this->actingAsAdmin('super_admin');

        $this->postJson('/api/admin/universities', ['name' => 'X', 'city' => 'Y', 'prefix' => 'XY'])->assertCreated();
        $this->putJson("/api/admin/universities/{$university->id}", ['name' => 'Renamed'])->assertOk();
        $this->postJson("/api/admin/universities/{$university->id}/courses", $this->coursePayload())->assertCreated();
        $this->putJson("/api/admin/courses/{$course->id}", ['description' => 'x'])->assertOk();
        $this->postJson("/api/admin/universities/{$university->id}/tiers", ['name' => 'T', 'course_count' => 1, 'price' => 10, 'office_commission' => 1])->assertCreated();
        $this->putJson("/api/admin/tiers/{$tier->id}", ['name' => 'x'])->assertOk();
        $this->postJson("/api/admin/universities/{$university->id}/offices", ['name' => 'O', 'deal_type' => 'prepaid'])->assertCreated();
        $this->putJson("/api/admin/offices/{$office->id}", ['name' => 'x'])->assertOk();
    }

    private function catalog(): array
    {
        $university = $this->makeUniversity();
        $course = Course::create(['university_id' => $university->id, 'name' => 'C', 'academic_year' => '5th']);
        $tier = CardTier::create(['university_id' => $university->id, 'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 10, 'validity_days' => 180]);
        $office = Office::create(['university_id' => $university->id, 'name' => 'O', 'deal_type' => 'consignment']);

        return [$university, $course, $tier, $office];
    }

    private function coursePayload(): array
    {
        return [
            'name' => 'Perio',
            'academic_year' => '4th',
            'tasks' => [['task_name' => 'Scaling', 'patients_per_task' => 2]],
        ];
    }
}
