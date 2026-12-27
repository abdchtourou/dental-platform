<?php

namespace Tests\Feature\App;

use App\Models\Student;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

class StudentCreditsTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('task_images');
    }

    private function actingAsStudent(Student $student): Student
    {
        Sanctum::actingAs($student, ['*'], 'student');

        return $student;
    }

    public static function newStudentRoutes(): array
    {
        return [
            ['GET', '/api/app/v1/subscriptions'],
            ['GET', '/api/app/v1/subscriptions/1'],
            ['POST', '/api/app/v1/subscriptions/1/course'],
            ['GET', '/api/app/v1/courses/available'],
            ['PUT', '/api/app/v1/free-course'],
            ['POST', '/api/app/v1/subscriptions/1/tasks'],
            ['PATCH', '/api/app/v1/tasks/1'],
            ['DELETE', '/api/app/v1/tasks/1'],
            ['POST', '/api/app/v1/tasks/1/images'],
            ['DELETE', '/api/app/v1/tasks/1/images/1'],
            ['GET', '/api/app/v1/bookings'],
            ['POST', '/api/app/v1/bookings/1/accept'],
            ['POST', '/api/app/v1/bookings/1/reject'],
            ['POST', '/api/app/v1/bookings/1/cancel'],
            ['POST', '/api/app/v1/bookings/1/complete'],
        ];
    }

    #[DataProvider('newStudentRoutes')]
    public function test_every_new_student_route_requires_a_verified_student(string $method, string $uri): void
    {
        foreach (['pending', 'rejected'] as $status) {
            $this->actingAsStudent($this->makeStudent(attributes: ['eligibility_status' => $status]));
            $this->json($method, $uri)
                ->assertStatus(403)
                ->assertJsonPath('code', 'not_verified')
                ->assertJsonPath('message', trans('app.not_verified', [], 'ar'));
        }
    }

    #[DataProvider('newStudentRoutes')]
    public function test_new_student_routes_refuse_guests_patients_and_admins(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertStatus(401);

        Sanctum::actingAs($this->makePatient(), ['*'], 'patient');
        $this->json($method, $uri)->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin();
        $this->json($method, $uri)->assertStatus(401);
    }

    public function test_list_shows_credits_with_state_labels(): void
    {
        $student = $this->actingAsStudent($this->makeStudent());
        $course = $this->makeCourse($student->university);

        $unassigned = $this->makeSubscription($student, null, ['source' => 'card']);
        $active = $this->makeSubscription($student, $course);
        $this->makeTask($active, $course->taskDefinitions[0]);
        $held = $this->makeSubscription($student, $course, ['held' => true]);
        $expired = $this->makeSubscription($student, null, ['expires_at' => now()->subDay()]);
        $completed = $this->makeSubscription($student, $course, ['completed_at' => now()->subHour()]);
        $this->makeSubscription($this->makeStudent(), $course); // someone else's

        $response = $this->getJson('/api/app/v1/subscriptions')->assertOk()->assertJsonCount(5, 'data');
        $byId = collect($response->json('data'))->keyBy('id');

        $this->assertSame('unassigned', $byId[$unassigned->id]['state']);
        $this->assertSame('active', $byId[$active->id]['state']);
        $this->assertSame('held', $byId[$held->id]['state']);
        $this->assertSame('expired', $byId[$expired->id]['state']);
        $this->assertSame('completed', $byId[$completed->id]['state']);

        $this->assertSame(1, $byId[$active->id]['tasks_count']);
        $this->assertSame(['id' => $course->id, 'name' => $course->name, 'academic_year' => '5th', 'academic_year_label' => 'السنة الخامسة'], $byId[$active->id]['course']);
        $this->assertNull($byId[$unassigned->id]['course']);
        $this->assertTrue($byId[$expired->id]['expired']);
        $this->assertTrue($byId[$held->id]['held']);
        $this->assertSame('card', $byId[$unassigned->id]['source']);
        $this->assertEqualsCanonicalizing(
            ['id', 'source', 'expires_at', 'expired', 'held', 'completed_at', 'course', 'tasks_count', 'state'],
            array_keys($byId[$active->id]),
        );
    }

    public function test_available_courses_match_university_year_and_active_flag(): void
    {
        $student = $this->actingAsStudent($this->makeStudent());
        $mine = $this->makeCourse($student->university, '5th', [['Filling', 3], ['Scaling', 4]], ['name' => 'A course']);
        $picked = $this->makeCourse($student->university, '5th', [['X', 1]], ['name' => 'B course']);
        $this->makeCourse($student->university, '4th');                        // other year
        $this->makeCourse($student->university, '5th', attributes: ['is_active' => false]);
        $this->makeCourse($this->makeUniversity(), '5th');                       // other university
        $this->makeSubscription($student, $picked);

        $data = $this->getJson('/api/app/v1/courses/available')->assertOk()->assertJsonCount(2, 'data')->json('data');

        $this->assertSame([$mine->id, $picked->id], array_column($data, 'id'));
        $this->assertFalse($data[0]['already_picked']);
        $this->assertTrue($data[1]['already_picked']);
        $this->assertSame([
            ['id' => $mine->taskDefinitions[0]->id, 'task_name' => 'Filling', 'patients_per_task' => 3, 'waiting_patients' => 0],
            ['id' => $mine->taskDefinitions[1]->id, 'task_name' => 'Scaling', 'patients_per_task' => 4, 'waiting_patients' => 0],
        ], $data[0]['templates']);
    }

    public function test_an_expired_subscription_does_not_count_as_already_picked(): void
    {
        $student = $this->actingAsStudent($this->makeStudent());
        $course = $this->makeCourse($student->university);
        $this->makeSubscription($student, $course, ['expires_at' => now()->subDay()]);

        $this->getJson('/api/app/v1/courses/available')->assertJsonPath('data.0.already_picked', false);
    }

    public function test_pick_a_course(): void
    {
        $student = $this->actingAsStudent($this->makeStudent());
        $course = $this->makeCourse($student->university);
        $sub = $this->makeSubscription($student);

        $this->postJson("/api/app/v1/subscriptions/{$sub->id}/course", ['course_id' => $course->id])
            ->assertOk()
            ->assertJsonPath('course.id', $course->id)
            ->assertJsonPath('state', 'active')
            ->assertJsonPath('tasks', [])
            ->assertJsonCount(2, 'available_templates');

        $this->assertSame($course->id, $sub->fresh()->course_id);

        // Irreversible.
        $other = $this->makeCourse($student->university);
        $this->postJson("/api/app/v1/subscriptions/{$sub->id}/course", ['course_id' => $other->id])
            ->assertStatus(409)->assertJsonPath('code', 'course_already_chosen');
        $this->assertSame($course->id, $sub->fresh()->course_id);
    }

    public function test_pick_refuses_expired_and_held_credits(): void
    {
        $student = $this->actingAsStudent($this->makeStudent());
        $course = $this->makeCourse($student->university);

        $expired = $this->makeSubscription($student, null, ['expires_at' => now()->subMinute()]);
        $this->postJson("/api/app/v1/subscriptions/{$expired->id}/course", ['course_id' => $course->id])
            ->assertStatus(422)->assertJsonPath('code', 'subscription_expired')
            ->assertJsonPath('message', trans('app.subscription_expired', [], 'ar'));

        $held = $this->makeSubscription($student, null, ['held' => true]);
        $this->postJson("/api/app/v1/subscriptions/{$held->id}/course", ['course_id' => $course->id])
            ->assertStatus(422)->assertJsonPath('code', 'subscription_held');
    }

    public function test_pick_refuses_courses_that_are_not_available_to_the_student(): void
    {
        $student = $this->actingAsStudent($this->makeStudent());
        $sub = $this->makeSubscription($student);

        $cases = [
            'other year' => $this->makeCourse($student->university, '4th')->id,
            'inactive' => $this->makeCourse($student->university, attributes: ['is_active' => false])->id,
            'other university' => $this->makeCourse($this->makeUniversity())->id,
            'missing' => 999999,
        ];

        foreach ($cases as $label => $courseId) {
            $this->postJson("/api/app/v1/subscriptions/{$sub->id}/course", ['course_id' => $courseId])
                ->assertStatus(422)
                ->assertJsonPath('code', 'course_not_available')
                ->assertJsonPath('field', 'course_id');
        }
        $this->assertNull($sub->fresh()->course_id);

        $this->postJson("/api/app/v1/subscriptions/{$sub->id}/course", [])->assertStatus(422)->assertJsonPath('field', 'course_id');
    }

    public function test_one_valid_subscription_per_course(): void
    {
        $student = $this->actingAsStudent($this->makeStudent());
        $course = $this->makeCourse($student->university);
        $this->makeSubscription($student, $course);
        $second = $this->makeSubscription($student);

        $this->postJson("/api/app/v1/subscriptions/{$second->id}/course", ['course_id' => $course->id])
            ->assertStatus(409)->assertJsonPath('code', 'course_already_held')->assertJsonPath('field', 'course_id');

        // Once the first one has expired, the course can be picked again.
        Subscription::where('course_id', $course->id)->update(['expires_at' => now()->subDay()]);
        $this->postJson("/api/app/v1/subscriptions/{$second->id}/course", ['course_id' => $course->id])->assertOk();
    }

    public function test_another_students_subscription_is_a_404(): void
    {
        $owner = $this->makeStudent();
        $course = $this->makeCourse($owner->university);
        $theirs = $this->makeSubscription($owner);
        $this->actingAsStudent($this->makeStudent($owner->university));

        $this->getJson("/api/app/v1/subscriptions/{$theirs->id}")->assertStatus(404)->assertJsonPath('code', 'not_found');
        $this->postJson("/api/app/v1/subscriptions/{$theirs->id}/course", ['course_id' => $course->id])->assertStatus(404);
        $this->getJson('/api/app/v1/subscriptions/999999')->assertStatus(404);
        $this->getJson('/api/app/v1/subscriptions/abc')->assertStatus(404);
        $this->assertNull($theirs->fresh()->course_id);
    }

    public function test_show_lists_tasks_with_seat_counts_and_remaining_templates(): void
    {
        $student = $this->actingAsStudent($this->makeStudent());
        $course = $this->makeCourse($student->university, '5th', [['Filling', 4], ['Root canal', 2], ['Scaling', 3]]);
        $sub = $this->makeSubscription($student, $course);
        $task = $this->makeTask($sub, $course->taskDefinitions[0], ['required_patients' => 4]);
        foreach (['pending', 'pending', 'accepted', 'rejected', 'cancelled'] as $status) {
            $this->makeBooking($task, $status);
        }
        $task->syncStatus();

        $data = $this->getJson("/api/app/v1/subscriptions/{$sub->id}")->assertOk()->json();

        $this->assertSame(1, $data['tasks_count']);
        $this->assertSame('Filling', $data['tasks'][0]['task_name']);
        $this->assertSame(4, $data['tasks'][0]['required_patients']);
        $this->assertSame(1, $data['tasks'][0]['filled_patients']);
        $this->assertSame(2, $data['tasks'][0]['pending_count']);
        $this->assertSame(1, $data['tasks'][0]['seats_remaining']); // 4 - (2 pending + 1 accepted)
        $this->assertSame('open', $data['tasks'][0]['status']);
        $this->assertSame([], $data['tasks'][0]['images']);
        $this->assertSame(['Root canal', 'Scaling'], array_column($data['available_templates'], 'task_name'));
        $this->assertSame(2, $data['available_templates'][0]['patients_per_task']);
    }
}
