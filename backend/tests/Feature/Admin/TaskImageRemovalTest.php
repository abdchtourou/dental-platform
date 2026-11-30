<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\TaskImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

class TaskImageRemovalTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('task_images');
        $this->bookingWorld(3);
    }

    private function photo(string $name): TaskImage
    {
        Storage::disk('task_images')->put("tasks/{$name}.png", 'png-bytes');

        return TaskImage::create(['task_id' => $this->task->id, 'path' => "tasks/{$name}.png"]);
    }

    public static function roles(): array
    {
        return [['super_admin'], ['auditor'], ['support']];
    }

    #[DataProvider('roles')]
    public function test_every_role_can_remove_a_photo_and_it_is_audited(string $role): void
    {
        $keep = $this->photo('keep');
        $bad = $this->photo('bad');
        $admin = $this->actingAsAdmin($role);

        $this->deleteJson("/api/admin/task-images/{$bad->id}", ['reason' => 'Shows the patient\'s face'])
            ->assertOk()
            ->assertJson(['removed' => true, 'id' => $bad->id, 'task_id' => $this->task->id, 'student_id' => $this->doctor->id]);

        $this->assertFalse(TaskImage::whereKey($bad->id)->exists());
        $this->assertFalse(Storage::disk('task_images')->exists('tasks/bad.png'));
        $this->assertTrue(Storage::disk('task_images')->exists('tasks/keep.png'));
        $this->assertTrue($keep->exists());

        $log = AuditLog::sole();
        $this->assertSame(['task_image.removed', $admin->id, "Shows the patient's face"], [$log->action, $log->actor_id, $log->reason]);
        $this->assertSame(['task_id' => $this->task->id, 'student_id' => $this->doctor->id, 'remaining_photos' => 1], $log->payload);
    }

    public function test_removing_the_last_photo_changes_nothing_else(): void
    {
        $only = $this->photo('only');
        $before = $this->task->fresh()->toArray();
        $this->actingAsAdmin('support');

        $this->deleteJson("/api/admin/task-images/{$only->id}", ['reason' => 'Not a dental photo'])->assertOk();

        $this->assertSame($before, $this->task->fresh()->toArray());
        $this->asPatient($this->readyPatient());
        $this->getJson('/api/app/v1/patient/doctors')->assertJsonPath('data.0.tasks.0.image_url', null);
    }

    public function test_reason_required_and_unknown_ids_are_404(): void
    {
        $photo = $this->photo('x');
        $this->actingAsAdmin();

        $this->deleteJson("/api/admin/task-images/{$photo->id}", [])->assertStatus(422)->assertJsonPath('field', 'reason');
        $this->deleteJson('/api/admin/task-images/999999', ['reason' => 'Gone'])->assertStatus(404)->assertJsonPath('code', 'not_found');
        $this->assertTrue($photo->exists());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_app_users_cannot_use_it(): void
    {
        $photo = $this->photo('x');
        $this->asDoctor();
        $this->deleteJson("/api/admin/task-images/{$photo->id}", ['reason' => 'Mine'])->assertStatus(401);
        $this->assertTrue($photo->exists());
    }
}
