<?php

namespace Tests\Feature\App;

use App\Services\Booking\CourseProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/** config/booking.php seat rules, Task::syncStatus() and CourseProgressService::sync(). */
class SeatRulesTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    public function test_seats_and_filled_counts_follow_the_configured_statuses(): void
    {
        $student = $this->makeStudent();
        $course = $this->makeCourse($student->university, '5th', [['Filling', 5]]);
        $task = $this->makeTask($this->makeSubscription($student, $course), $course->taskDefinitions[0], ['required_patients' => 5]);

        foreach (['pending', 'accepted', 'done', 'rejected', 'cancelled', 'expired'] as $status) {
            $this->makeBooking($task, $status);
        }

        $this->assertSame(3, $task->seatsInUse());
        $this->assertSame(2, $task->seatsRemaining());
        $this->assertSame(2, $task->syncStatus()->filled_patients);
        $this->assertSame('open', $task->status);
    }

    public function test_a_task_closes_iff_filled_reaches_required(): void
    {
        $student = $this->makeStudent();
        $course = $this->makeCourse($student->university, '5th', [['Filling', 3]]);
        $task = $this->makeTask($this->makeSubscription($student, $course), $course->taskDefinitions[0], ['required_patients' => 2]);

        $this->makeBooking($task, 'accepted');
        $this->makeBooking($task, 'pending');
        $this->assertSame('open', $task->syncStatus()->status, 'pending does not fill');

        $task->bookings()->where('status', 'pending')->update(['status' => 'done']);
        $this->assertSame('closed', $task->syncStatus()->status);
        $this->assertSame(2, $task->fresh()->filled_patients);

        $task->bookings()->where('status', 'done')->update(['status' => 'cancelled']);
        $this->assertSame('open', $task->syncStatus()->status);
        $this->assertSame(1, $task->fresh()->filled_patients);
    }

    public function test_course_progress(): void
    {
        $service = app(CourseProgressService::class);
        $student = $this->makeStudent();
        $course = $this->makeCourse($student->university, '5th', [['A', 1], ['B', 1]]);
        $sub = $this->makeSubscription($student, $course);

        $this->assertNull($service->sync($sub)->completed_at, 'no tasks: not completed');

        $a = $this->makeTask($sub, $course->taskDefinitions[0]);
        $b = $this->makeTask($sub, $course->taskDefinitions[1]);
        $this->makeBooking($a, 'done');
        $a->syncStatus();
        $this->assertNull($service->sync($sub)->completed_at, 'one task still open');

        $this->makeBooking($b, 'accepted');
        $b->syncStatus();
        $completedAt = $service->sync($sub)->completed_at;
        $this->assertNotNull($completedAt);

        $this->travel(5)->minutes();
        $this->assertEquals($completedAt, $service->sync($sub->fresh())->completed_at, 'kept, not re-stamped');

        $b->bookings()->update(['status' => 'cancelled']);
        $b->syncStatus();
        $this->assertNull($service->sync($sub->fresh())->completed_at, 'a reopened task clears it');
    }
}
