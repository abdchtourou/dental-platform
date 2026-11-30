<?php

namespace Tests\Feature\App;

use App\Models\Course;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\TaskImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

class StudentTasksTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    private Student $student;

    private Course $course;

    private Subscription $sub;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('task_images');

        $this->student = $this->makeStudent();
        $this->course = $this->makeCourse($this->student->university, '5th', [['Composite filling', 3], ['Root canal', 2]]);
        $this->sub = $this->makeSubscription($this->student, $this->course);
        Sanctum::actingAs($this->student, ['*'], 'student');
    }

    private function addTask(array $overrides = [], array $images = [], ?int $subscriptionId = null)
    {
        return $this->post('/api/app/v1/subscriptions/'.($subscriptionId ?? $this->sub->id).'/tasks', $overrides + [
            'definition_id' => $this->course->taskDefinitions[0]->id,
            'description' => 'Class II cavity on a lower molar',
            'required_patients' => 2,
            'images' => $images,
        ], ['Accept' => 'application/json']);
    }

    private function diskFiles(): array
    {
        return Storage::disk('task_images')->allFiles();
    }

    // ---- create --------------------------------------------------------------------

    public function test_add_a_task_with_images(): void
    {
        $this->sub->update(['completed_at' => now()]); // stale flag: a new open task must clear it

        $response = $this->addTask(images: [
            $this->realUpload('front.jpg', $this->jpegWithExif()),
            $this->realUpload('side.png', $this->pngBytes()),
        ])->assertCreated()
            ->assertJsonPath('task_name', 'Composite filling')
            ->assertJsonPath('required_patients', 2)
            ->assertJsonPath('max_patients', 3)
            ->assertJsonPath('filled_patients', 0)
            ->assertJsonPath('pending_count', 0)
            ->assertJsonPath('seats_remaining', 2)
            ->assertJsonPath('status', 'open')
            ->assertJsonCount(2, 'images');

        $task = Task::sole();
        $paths = $task->images()->pluck('path')->all();
        $this->assertCount(2, $paths);
        foreach ($paths as $path) {
            $this->assertMatchesRegularExpression('#^tasks/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(jpg|png)$#', $path);
            $this->assertTrue(Storage::disk('task_images')->exists($path));
        }
        $this->assertStringEndsWith($paths[0], $response->json('images.0.url'));
        $this->assertStringNotContainsString('front', implode(',', $paths));
        $this->assertNull($this->sub->fresh()->completed_at);
    }

    public function test_a_task_without_images_is_fine(): void
    {
        $this->addTask()->assertCreated()->assertJsonPath('images', []);
        $this->assertSame([], $this->diskFiles());
    }

    public function test_the_subscription_must_be_usable(): void
    {
        $unassigned = $this->makeSubscription($this->student);
        $this->addTask(subscriptionId: $unassigned->id)->assertStatus(422)->assertJsonPath('code', 'course_not_chosen');

        $this->sub->update(['held' => true]);
        $this->addTask()->assertStatus(422)->assertJsonPath('code', 'subscription_held');

        $this->sub->update(['held' => false, 'expires_at' => now()->subMinute()]);
        $this->addTask()->assertStatus(422)->assertJsonPath('code', 'subscription_expired');

        $this->assertSame(0, Task::count());
    }

    public function test_the_template_must_belong_to_the_course(): void
    {
        $otherCourse = $this->makeCourse($this->student->university);

        foreach ([$otherCourse->taskDefinitions[0]->id, 999999] as $definitionId) {
            $this->addTask(['definition_id' => $definitionId])
                ->assertStatus(422)->assertJsonPath('code', 'task_not_in_course')->assertJsonPath('field', 'definition_id');
        }
    }

    public function test_a_template_can_be_added_only_once_per_subscription(): void
    {
        $this->addTask()->assertCreated();
        $this->addTask(images: [$this->realUpload('a.png', $this->pngBytes())])
            ->assertStatus(409)->assertJsonPath('code', 'task_already_added');

        $this->assertSame(1, Task::count());
        $this->assertSame([], $this->diskFiles(), 'refused before any file was written');
    }

    public function test_the_unique_index_race_is_answered_with_409_and_leaves_no_files(): void
    {
        // Simulate the other request winning between our check and our insert.
        Task::creating(function (Task $task) {
            DB::table('tasks')->insert([
                'subscription_id' => $task->subscription_id, 'definition_id' => $task->definition_id,
                'description' => 'winner', 'required_patients' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->addTask(images: [$this->realUpload('a.png', $this->pngBytes())])
            ->assertStatus(409)->assertJsonPath('code', 'task_already_added');

        // (The simulated winner ran inside our transaction, so it was rolled back with it; the
        // real two-process race is in ConcurrentSerialReservationTest.)
        $this->assertSame(0, TaskImage::count());
        $this->assertSame([], $this->diskFiles());
    }

    public function test_required_patients_must_be_between_one_and_the_template_cap(): void
    {
        $this->addTask(['required_patients' => 4])
            ->assertStatus(422)->assertJsonPath('code', 'required_patients_out_of_range')->assertJsonPath('field', 'required_patients');
        $this->addTask(['required_patients' => 0])->assertStatus(422)->assertJsonPath('field', 'required_patients');
        $this->addTask(['required_patients' => 3])->assertCreated();
    }

    public function test_description_length(): void
    {
        $this->addTask(['description' => 'too short'])->assertStatus(422)->assertJsonPath('field', 'description');
        $this->addTask(['description' => str_repeat('a', 1001)])->assertStatus(422)->assertJsonPath('field', 'description');
        $this->addTask(['description' => ''])->assertStatus(422)->assertJsonPath('field', 'description');
    }

    public function test_image_validation(): void
    {
        $six = array_map(fn ($i) => $this->realUpload("p{$i}.png", $this->pngBytes()), range(1, 6));
        $this->addTask(images: $six)->assertStatus(422)->assertJsonPath('field', 'images');

        $this->addTask(images: [$this->realUpload('x.png', '<html><script>alert(1)</script></html>')])
            ->assertStatus(422)->assertJsonPath('field', 'images.0');

        $gif = imagecreatetruecolor(10, 10);
        ob_start();
        imagegif($gif);
        $this->addTask(images: [$this->realUpload('x.jpg', (string) ob_get_clean())])->assertStatus(422)->assertJsonPath('field', 'images.0');

        $this->addTask(images: [UploadedFile::fake()->image('big.jpg')->size(3073)])->assertStatus(422)->assertJsonPath('field', 'images.0');

        // Right magic bytes, broken image.
        $this->addTask(images: [$this->realUpload('broken.jpg', "\xFF\xD8\xFF\xE0".str_repeat("\x00", 200))])
            ->assertStatus(422)->assertJsonPath('field', 'images');

        $this->assertSame(0, Task::count());
        $this->assertSame([], $this->diskFiles());
    }

    public function test_decompression_bombs_are_refused(): void
    {
        config(['tasks.images.max_source_pixels' => 1000]);

        $this->addTask(images: [$this->realUpload('a.png', $this->pngBytes(100, 100))])
            ->assertStatus(422)->assertJsonPath('code', 'image_too_large');
    }

    // ---- metadata stripping and resizing ------------------------------------------

    public function test_jpeg_exif_and_gps_are_removed(): void
    {
        $original = $this->jpegWithExif(400, 200, 1, 'SecretPhone X');
        $before = exif_read_data('data://image/jpeg;base64,'.base64_encode($original));
        $this->assertSame('SecretPhone X', $before['Make']);
        $this->assertSame('N', $before['GPSLatitudeRef']);

        $this->addTask(images: [$this->realUpload('a.jpg', $original)])->assertCreated();

        $stored = Storage::disk('task_images')->get(TaskImage::sole()->path);
        $after = @exif_read_data('data://image/jpeg;base64,'.base64_encode($stored));
        $this->assertArrayNotHasKey('Make', $after ?: []);
        $this->assertArrayNotHasKey('GPSLatitudeRef', $after ?: []);
        $this->assertArrayNotHasKey('GPSLatitude', $after ?: []);
        $this->assertStringNotContainsString('SecretPhone', $stored);
        $this->assertStringNotContainsString("Exif\0\0", $stored);
        $this->assertSame([400, 200], array_slice(getimagesizefromstring($stored), 0, 2));
    }

    public function test_exif_orientation_is_applied_to_the_pixels(): void
    {
        $this->addTask(images: [$this->realUpload('a.jpg', $this->jpegWithExif(400, 200, 6))])->assertCreated();

        $stored = Storage::disk('task_images')->get(TaskImage::sole()->path);
        $this->assertSame([200, 400], array_slice(getimagesizefromstring($stored), 0, 2), 'rotated 90° like the phone meant');
    }

    public function test_png_text_chunks_are_removed(): void
    {
        $original = $this->pngBytes(60, 40, 'home GPS 33.51,36.29');
        $this->assertStringContainsString('home GPS', $original);

        $this->addTask(images: [$this->realUpload('a.png', $original)])->assertCreated();

        $stored = Storage::disk('task_images')->get(TaskImage::sole()->path);
        $this->assertStringNotContainsString('home GPS', $stored);
        $this->assertStringNotContainsString('tEXt', $stored);
        $this->assertStringEndsWith('.png', TaskImage::sole()->path);
    }

    public function test_the_longest_side_is_capped_at_1600px(): void
    {
        $this->addTask(images: [
            $this->realUpload('wide.png', $this->pngBytes(2400, 1200)),
            $this->realUpload('small.png', $this->pngBytes(300, 200)),
        ])->assertCreated();

        [$wide, $small] = TaskImage::orderBy('id')->get()->map(fn ($i) => array_slice(getimagesizefromstring(Storage::disk('task_images')->get($i->path)), 0, 2))->all();
        $this->assertSame([1600, 800], $wide);
        $this->assertSame([300, 200], $small, 'small images are not enlarged');
    }

    public function test_webp_is_accepted_and_stored_as_webp(): void
    {
        $img = imagecreatetruecolor(50, 50);
        ob_start();
        imagewebp($img);
        $this->addTask(images: [$this->realUpload('photo.jpg', (string) ob_get_clean())])->assertCreated();

        $this->assertStringEndsWith('.webp', TaskImage::sole()->path);
    }

    // ---- update --------------------------------------------------------------------

    public function test_update_description(): void
    {
        $task = $this->makeTask($this->sub, $this->course->taskDefinitions[0], ['required_patients' => 2]);

        $this->patchJson("/api/app/v1/tasks/{$task->id}", ['description' => 'Updated description text'])
            ->assertOk()->assertJsonPath('description', 'Updated description text')->assertJsonPath('required_patients', 2);

        $this->patchJson("/api/app/v1/tasks/{$task->id}", [])->assertStatus(422);
        $this->patchJson("/api/app/v1/tasks/{$task->id}", ['description' => 'short'])->assertStatus(422)->assertJsonPath('field', 'description');
    }

    public function test_required_patients_never_below_seats_in_use_nor_above_the_cap(): void
    {
        $task = $this->makeTask($this->sub, $this->course->taskDefinitions[0], ['required_patients' => 3]);
        $this->makeBooking($task, 'pending');
        $this->makeBooking($task, 'accepted');
        $this->makeBooking($task, 'cancelled'); // frees its seat

        $this->patchJson("/api/app/v1/tasks/{$task->id}", ['required_patients' => 1])
            ->assertStatus(422)->assertJsonPath('code', 'required_patients_below_seats')->assertJsonPath('field', 'required_patients');
        $this->patchJson("/api/app/v1/tasks/{$task->id}", ['required_patients' => 4])
            ->assertStatus(422)->assertJsonPath('code', 'required_patients_out_of_range');

        $this->patchJson("/api/app/v1/tasks/{$task->id}", ['required_patients' => 2])
            ->assertOk()->assertJsonPath('seats_remaining', 0)->assertJsonPath('status', 'open');
        $this->assertSame(2, $task->fresh()->required_patients);
    }

    public function test_lowering_to_the_filled_count_closes_the_task_and_completes_the_course(): void
    {
        config(['booking.course_completion_mode' => 'added_tasks']); // the course has 2 templates, one task: old rule (all_templates: CourseCompletionTest)
        $task = $this->makeTask($this->sub, $this->course->taskDefinitions[0], ['required_patients' => 3]);
        $this->makeBooking($task, 'accepted');
        $this->makeBooking($task, 'done');
        $task->syncStatus();

        $this->patchJson("/api/app/v1/tasks/{$task->id}", ['required_patients' => 2])
            ->assertOk()->assertJsonPath('status', 'closed')->assertJsonPath('filled_patients', 2);
        $this->assertNotNull($this->sub->fresh()->completed_at);
        $this->getJson('/api/app/v1/subscriptions')->assertJsonPath('data.0.state', 'completed');

        // Raising it again reopens the task and the course.
        $this->patchJson("/api/app/v1/tasks/{$task->id}", ['required_patients' => 3])->assertOk()->assertJsonPath('status', 'open');
        $this->assertNull($this->sub->fresh()->completed_at);
    }

    // ---- delete --------------------------------------------------------------------

    public function test_delete_a_task_without_bookings_removes_its_files(): void
    {
        $id = $this->addTask(images: [$this->realUpload('a.png', $this->pngBytes()), $this->realUpload('b.png', $this->pngBytes())])->json('id');
        $this->assertCount(2, $this->diskFiles());

        $this->deleteJson("/api/app/v1/tasks/{$id}")->assertOk()->assertJsonPath('deleted', true);

        $this->assertSame(0, Task::count());
        $this->assertSame(0, TaskImage::count());
        $this->assertSame([], $this->diskFiles());
    }

    public function test_a_task_with_any_booking_cannot_be_deleted(): void
    {
        $task = $this->makeTask($this->sub, $this->course->taskDefinitions[0]);
        $this->makeBooking($task, 'cancelled');

        $this->deleteJson("/api/app/v1/tasks/{$task->id}")->assertStatus(409)->assertJsonPath('code', 'task_has_bookings');
        $this->assertTrue($task->exists());
    }

    public function test_deleting_the_last_open_task_completes_the_course(): void
    {
        config(['booking.course_completion_mode' => 'added_tasks']); // the course has 2 templates, one task: old rule (all_templates: CourseCompletionTest)
        $closed = $this->makeTask($this->sub, $this->course->taskDefinitions[0], ['required_patients' => 1]);
        $this->makeBooking($closed, 'done');
        $closed->syncStatus();
        $open = $this->makeTask($this->sub, $this->course->taskDefinitions[1]);

        $this->deleteJson("/api/app/v1/tasks/{$open->id}")->assertOk();
        $this->assertNotNull($this->sub->fresh()->completed_at);
    }

    // ---- images on an existing task -------------------------------------------------

    public function test_add_and_remove_images(): void
    {
        $id = $this->addTask(images: array_map(fn ($i) => $this->realUpload("p{$i}.png", $this->pngBytes()), range(1, 3)))->json('id');

        $this->post("/api/app/v1/tasks/{$id}/images", ['images' => [$this->realUpload('a.png', $this->pngBytes()), $this->realUpload('b.png', $this->pngBytes()), $this->realUpload('c.png', $this->pngBytes())]], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'too_many_images')->assertJsonPath('field', 'images');
        $this->assertCount(3, $this->diskFiles());

        $this->post("/api/app/v1/tasks/{$id}/images", ['images' => [$this->realUpload('a.png', $this->pngBytes()), $this->realUpload('b.png', $this->pngBytes())]], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonCount(5, 'images');
        $this->assertCount(5, $this->diskFiles());

        $image = TaskImage::orderBy('id')->first();
        $this->deleteJson("/api/app/v1/tasks/{$id}/images/{$image->id}")->assertOk()->assertJsonCount(4, 'images');
        $this->assertFalse(Storage::disk('task_images')->exists($image->path));
        $this->assertCount(4, $this->diskFiles());

        $this->post("/api/app/v1/tasks/{$id}/images", [], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('field', 'images');
    }

    public function test_an_image_of_another_task_is_a_404(): void
    {
        $a = $this->addTask(images: [$this->realUpload('a.png', $this->pngBytes())])->json('id');
        $b = $this->addTask(['definition_id' => $this->course->taskDefinitions[1]->id], images: [$this->realUpload('b.png', $this->pngBytes())])->json('id');
        $imageOfB = TaskImage::where('task_id', $b)->sole();

        $this->deleteJson("/api/app/v1/tasks/{$a}/images/{$imageOfB->id}")->assertStatus(404);
        $this->assertTrue($imageOfB->exists());
    }

    // ---- other students' records ----------------------------------------------------

    public function test_another_students_records_are_404(): void
    {
        $owner = $this->makeStudent($this->student->university);
        $theirSub = $this->makeSubscription($owner, $this->course);
        $theirTask = $this->makeTask($theirSub, $this->course->taskDefinitions[0]);
        $theirImage = TaskImage::create(['task_id' => $theirTask->id, 'path' => 'tasks/x.png']);

        $this->addTask(subscriptionId: $theirSub->id)->assertStatus(404)->assertJsonPath('code', 'not_found');
        $this->patchJson("/api/app/v1/tasks/{$theirTask->id}", ['description' => 'Hijacked description'])->assertStatus(404);
        $this->deleteJson("/api/app/v1/tasks/{$theirTask->id}")->assertStatus(404);
        $this->post("/api/app/v1/tasks/{$theirTask->id}/images", ['images' => [$this->realUpload('a.png', $this->pngBytes())]], ['Accept' => 'application/json'])->assertStatus(404);
        $this->deleteJson("/api/app/v1/tasks/{$theirTask->id}/images/{$theirImage->id}")->assertStatus(404);
        $this->patchJson('/api/app/v1/tasks/999999', ['description' => 'Nobody owns this one'])->assertStatus(404);

        $this->assertSame('A case description long enough', $theirTask->fresh()->description);
        $this->assertTrue($theirImage->exists());
        $this->assertSame([], $this->diskFiles());
    }
}
