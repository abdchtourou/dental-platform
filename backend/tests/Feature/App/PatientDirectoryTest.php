<?php

namespace Tests\Feature\App;

use App\Models\Course;
use App\Models\Student;
use App\Models\Task;
use App\Models\TaskImage;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

class PatientDirectoryTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    private University $damascus;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->damascus = $this->makeUniversity(['name' => 'Damascus University', 'city' => 'Damascus']);
        $this->course = $this->makeCourse($this->damascus, '5th', [['Composite filling', 3], ['Root canal', 2], ['Scaling', 4]]);
        Sanctum::actingAs($this->makePatient(), ['*'], 'patient');
    }

    /** A visible doctor: verified, card shown, usable subscription, one open task with free seats. */
    private function doctor(array $studentAttrs = [], array $subAttrs = [], array $taskAttrs = [], ?University $university = null, ?Course $course = null): array
    {
        $university ??= $this->damascus;
        $course ??= $this->course;
        $student = $this->makeStudent($university, $studentAttrs);
        $sub = $this->makeSubscription($student, $course, $subAttrs);
        $task = $this->makeTask($sub, $course->taskDefinitions[0], $taskAttrs);

        return [$student, $sub, $task];
    }

    private function visibleIds(array $query = []): array
    {
        return array_column($this->getJson('/api/app/v1/patient/doctors?'.http_build_query($query))->assertOk()->json('data'), 'id');
    }

    public function test_visibility_matrix(): void
    {
        [$visible] = $this->doctor();

        [$unverified] = $this->doctor(['eligibility_status' => 'pending']);
        [$rejected] = $this->doctor(['eligibility_status' => 'rejected']);
        [$hidden] = $this->doctor(['card_visibility' => false]);
        [$expired] = $this->doctor(subAttrs: ['expires_at' => now()->subMinute()]);
        [$held] = $this->doctor(subAttrs: ['held' => true]);
        [$closedTask] = $this->doctor(taskAttrs: ['status' => 'closed']);

        [$full, , $fullTask] = $this->doctor(taskAttrs: ['required_patients' => 2]);
        $this->makeBooking($fullTask, 'pending');
        $this->makeBooking($fullTask, 'accepted');

        $noTasks = $this->makeStudent($this->damascus);
        $this->makeSubscription($noTasks, $this->course);

        // Freed seats (rejected / cancelled / expired bookings) keep a doctor visible.
        [$freed, , $freedTask] = $this->doctor(taskAttrs: ['required_patients' => 1]);
        foreach (['rejected', 'cancelled', 'expired'] as $status) {
            $this->makeBooking($freedTask, $status);
        }

        // Other university / other academic year don't matter to patients.
        $aleppo = $this->makeUniversity(['name' => 'Aleppo University', 'city' => 'Aleppo']);
        [$otherUniversity] = $this->doctor(university: $aleppo, course: $this->makeCourse($aleppo));
        [$fourthYear] = $this->doctor(['academic_year' => '4th'], course: $this->makeCourse($this->damascus, '4th'));

        $this->assertEqualsCanonicalizing(
            [$visible->id, $freed->id, $otherUniversity->id, $fourthYear->id],
            $this->visibleIds(),
        );

        foreach ([$unverified, $rejected, $hidden, $expired, $held, $closedTask, $full, $noTasks] as $student) {
            $this->getJson("/api/app/v1/patient/doctors/{$student->id}")->assertStatus(404)->assertJsonPath('code', 'not_found');
        }
        $this->getJson("/api/app/v1/patient/doctors/{$visible->id}")->assertOk();
        $this->getJson('/api/app/v1/patient/doctors/999999')->assertStatus(404);
    }

    public function test_an_unassigned_credit_shows_nothing(): void
    {
        $student = $this->makeStudent($this->damascus);
        $sub = $this->makeSubscription($student, $this->course);
        $this->makeTask($sub, $this->course->taskDefinitions[0]);
        $sub->update(['course_id' => null]); // defensive: tasks only exist on chosen courses

        $this->assertSame([], $this->visibleIds());
    }

    public function test_only_visible_tasks_are_listed_for_a_visible_doctor(): void
    {
        [$student, $sub, $open] = $this->doctor();
        $closed = $this->makeTask($sub, $this->course->taskDefinitions[1], ['status' => 'closed']);
        $heldSub = $this->makeSubscription($student, $this->makeCourse($this->damascus), ['held' => true]);
        $this->makeTask($heldSub, $heldSub->course->taskDefinitions[0]);

        $card = $this->getJson('/api/app/v1/patient/doctors')->json('data.0');
        $this->assertSame([$open->id], array_column($card['tasks'], 'id'));
        $this->assertSame(1, $card['tasks_count']);

        $profile = $this->getJson("/api/app/v1/patient/doctors/{$student->id}")->json();
        $this->assertSame([$open->id], array_column($profile['tasks'], 'id'));
        $this->assertNotContains($closed->id, array_column($profile['tasks'], 'id'));
    }

    public function test_card_and_profile_shapes_never_leak_private_fields(): void
    {
        [$student, $sub, $task] = $this->doctor(
            ['full_name' => 'Omar Khatib', 'phone' => '0999111222', 'email' => 'omar.private@test.local', 'university_number' => '2020-SECRET-42', 'device_id' => 'device-secret-xyz'],
            taskAttrs: ['description' => 'Lower molar, class II', 'required_patients' => 3],
        );
        $this->makeBooking($task, 'pending');
        TaskImage::create(['task_id' => $task->id, 'path' => 'tasks/first.jpg']);
        TaskImage::create(['task_id' => $task->id, 'path' => 'tasks/second.jpg']);

        $list = $this->getJson('/api/app/v1/patient/doctors')->assertOk();
        $card = $list->json('data.0');
        $this->assertSame(['id', 'full_name', 'university', 'tasks', 'tasks_count'], array_keys($card));
        $this->assertSame(['id' => $this->damascus->id, 'name' => 'Damascus University', 'city' => 'Damascus'], $card['university']);
        $this->assertSame(['id', 'task_name', 'description', 'seats_remaining', 'image_url'], array_keys($card['tasks'][0]));
        $this->assertSame('Composite filling', $card['tasks'][0]['task_name']);
        $this->assertSame(2, $card['tasks'][0]['seats_remaining']);
        $this->assertStringEndsWith('tasks/first.jpg', $card['tasks'][0]['image_url']);
        $this->assertSame(['page', 'page_size', 'total', 'last_page'], array_keys($list->json('meta')));

        $profile = $this->getJson("/api/app/v1/patient/doctors/{$student->id}")->assertOk();
        $this->assertSame(['id', 'full_name', 'university', 'tasks', 'tasks_count'], array_keys($profile->json()));
        $this->assertSame(['id', 'task_name', 'description', 'seats_remaining', 'images'], array_keys($profile->json('tasks.0')));
        $this->assertCount(2, $profile->json('tasks.0.images'));

        foreach ([$list->getContent(), $profile->getContent(), $this->getJson('/api/app/v1/patient/filters')->getContent()] as $body) {
            foreach (['0999111222', 'omar.private', '2020-SECRET-42', 'device-secret-xyz', 'phone', 'email', 'university_number',
                'device_id', 'eligibility_status', 'card_visibility', 'subscription_id', 'definition_id', 'failed_attempts',
                'frozen_until', 'course_id', 'required_patients', 'filled_patients', '"held"', 'expires_at', 'path'] as $secret) {
                $this->assertStringNotContainsString($secret, $body);
            }
        }
    }

    public function test_cards_show_at_most_three_tasks_but_count_all(): void
    {
        $course = $this->makeCourse($this->damascus, '5th', [['A', 1], ['B', 1], ['C', 1], ['D', 1]]);
        $student = $this->makeStudent($this->damascus);
        $sub = $this->makeSubscription($student, $course);
        foreach ($course->taskDefinitions as $definition) {
            $this->makeTask($sub, $definition);
        }

        $this->getJson('/api/app/v1/patient/doctors')->assertJsonCount(3, 'data.0.tasks')->assertJsonPath('data.0.tasks_count', 4);
        $this->getJson("/api/app/v1/patient/doctors/{$student->id}")->assertJsonCount(4, 'tasks')->assertJsonPath('tasks_count', 4);
    }

    public function test_newest_visible_task_first(): void
    {
        [$old] = $this->doctor();
        $this->travel(1)->hours();
        [$newer] = $this->doctor();
        $this->travel(1)->hours();
        // An old doctor who just added a task jumps to the top.
        $oldSub = $old->subscriptions()->first();
        $this->makeTask($oldSub, $this->course->taskDefinitions[1]);

        $this->assertSame([$old->id, $newer->id], $this->visibleIds());
    }

    public function test_filters(): void
    {
        $aleppo = $this->makeUniversity(['name' => 'Aleppo University', 'city' => 'Aleppo']);
        $aleppoCourse = $this->makeCourse($aleppo, '5th', [['Extraction', 2]]);

        [$sara] = $this->doctor(['full_name' => 'Sara Haddad']);
        [$omar, $omarSub] = $this->doctor(['full_name' => 'Omar Khatib']);
        $this->makeTask($omarSub, $this->course->taskDefinitions[1]); // + Root canal
        [$lina] = $this->doctor(['full_name' => 'Lina Aleppo'], university: $aleppo, course: $aleppoCourse);
        [$hidden] = $this->doctor(['full_name' => 'Hidden', 'card_visibility' => false], university: $this->makeUniversity(['city' => 'Homs']));

        $this->assertEqualsCanonicalizing([$lina->id], $this->visibleIds(['city' => 'Aleppo']));
        $this->assertEqualsCanonicalizing([$sara->id, $omar->id], $this->visibleIds(['university_id' => $this->damascus->id]));
        $this->assertEqualsCanonicalizing([$omar->id], $this->visibleIds(['treatment' => 'Root canal']));
        $this->assertEqualsCanonicalizing([$sara->id], $this->visibleIds(['q' => 'sara']));
        $this->assertSame([], $this->visibleIds(['city' => 'Homs']));
        $this->assertSame([], $this->visibleIds(['treatment' => 'Root']), 'treatment is an exact match');

        // With a treatment filter, the card lists the matching tasks only.
        $card = $this->getJson('/api/app/v1/patient/doctors?treatment=Root+canal')->json('data.0');
        $this->assertSame(['Root canal'], array_column($card['tasks'], 'task_name'));

        $filters = $this->getJson('/api/app/v1/patient/filters')->assertOk()->json();
        $this->assertSame(['Aleppo', 'Damascus'], $filters['cities']);
        $this->assertSame(['Aleppo University', 'Damascus University'], array_column($filters['universities'], 'name'));
        $this->assertSame(['Composite filling', 'Extraction', 'Root canal', 'Scaling'], $filters['treatments']);
        $this->assertNotContains('Homs', $filters['cities'], 'a city without an active course is no choice');

        // What is taught stays a choice without free seats: the patient can wait for it.
        \App\Models\Task::query()->update(['required_patients' => 0]);
        $this->assertSame($filters, $this->getJson('/api/app/v1/patient/filters')->json());
    }

    public function test_pagination(): void
    {
        foreach (range(1, 3) as $i) {
            $this->doctor();
        }

        $this->getJson('/api/app/v1/patient/doctors?page_size=2&page=2')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/app/v1/patient/doctors?page_size=51')->assertStatus(422)->assertJsonPath('field', 'page_size');
        $this->getJson('/api/app/v1/patient/doctors?page_size=50')->assertOk();
    }

    public function test_the_query_count_does_not_grow_with_the_data(): void
    {
        $count = function (string $uri): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($uri)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->seedDoctors(2);
        $smallList = $count('/api/app/v1/patient/doctors');
        $smallFilters = $count('/api/app/v1/patient/filters');
        $first = Student::orderBy('id')->first()->id;
        $smallProfile = $count("/api/app/v1/patient/doctors/{$first}");

        $this->seedDoctors(15, otherUniversities: true);
        $this->assertSame(17, $this->getJson('/api/app/v1/patient/doctors?page_size=50')->json('meta.total'));
        $this->assertSame($smallList, $count('/api/app/v1/patient/doctors?page_size=50'));
        $this->assertSame($smallFilters, $count('/api/app/v1/patient/filters'));

        // More tasks and images on the same doctor: same number of queries.
        $sub = Student::find($first)->subscriptions()->first();
        foreach ($this->course->taskDefinitions->slice(1) as $definition) {
            $task = $this->makeTask($sub, $definition);
            TaskImage::create(['task_id' => $task->id, 'path' => 'tasks/x.jpg']);
        }
        $this->assertSame($smallProfile, $count("/api/app/v1/patient/doctors/{$first}"));

        $this->assertLessThanOrEqual(6, $smallList);
    }

    private function seedDoctors(int $n, bool $otherUniversities = false): void
    {
        foreach (range(1, $n) as $i) {
            $university = $otherUniversities ? $this->makeUniversity(['city' => "City {$i}"]) : $this->damascus;
            $course = $otherUniversities ? $this->makeCourse($university) : $this->course;
            [, , $task] = $this->doctor(university: $university, course: $course);
            TaskImage::create(['task_id' => $task->id, 'path' => "tasks/{$i}a.jpg"]);
            TaskImage::create(['task_id' => $task->id, 'path' => "tasks/{$i}b.jpg"]);
            $this->makeBooking($task, 'pending');
        }
    }

    public function test_a_visible_doctor_whose_last_task_fills_up_disappears(): void
    {
        [$student, , $task] = $this->doctor(taskAttrs: ['required_patients' => 1]);
        $this->assertSame([$student->id], $this->visibleIds());

        $this->makeBooking($task, 'pending');
        $this->assertSame([], $this->visibleIds());

        Task::whereKey($task->id)->update(['required_patients' => 2]); // e.g. the student raised it
        $this->assertSame([$student->id], $this->visibleIds());
    }
}
