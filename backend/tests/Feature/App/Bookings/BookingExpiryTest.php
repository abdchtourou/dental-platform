<?php

namespace Tests\Feature\App\Bookings;

use App\Events\BookingExpired;
use App\Models\Booking;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

class BookingExpiryTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookingWorld(3);
    }

    public function test_the_command_expires_due_pending_bookings_once(): void
    {
        Event::fake([BookingExpired::class]);
        $due = collect(range(1, 3))->map(fn () => $this->rawBooking($this->readyPatient(), 'pending', ['expires_at' => now()->subMinutes(5)]));
        $exactlyNow = $this->rawBooking($this->readyPatient(), 'pending', ['expires_at' => now()]);
        $notDue = $this->rawBooking($this->readyPatient(), 'pending', ['expires_at' => now()->addSecond()]);
        $accepted = $this->rawBooking($this->readyPatient(), 'accepted', ['expires_at' => now()->subDay()]);

        $this->artisan('bookings:expire')->expectsOutput('Expired 4 booking(s).')->assertSuccessful();

        foreach ([...$due, $exactlyNow] as $b) {
            $this->assertSame('expired', $b->fresh()->status);
            $this->assertNull($b->fresh()->cancelled_by);
        }
        $this->assertSame('pending', $notDue->fresh()->status);
        $this->assertSame('accepted', $accepted->fresh()->status, 'expires_at only matters while pending');
        Event::assertDispatchedTimes(BookingExpired::class, 4);

        $this->artisan('bookings:expire')->expectsOutput('Expired 0 booking(s).')->assertSuccessful();
        Event::assertDispatchedTimes(BookingExpired::class, 4);
    }

    public function test_it_is_scheduled_every_minute_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'bookings:expire'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_stale_pending_bookings_are_ignored_everywhere_before_the_job_runs(): void
    {
        $this->bookingWorld(1);
        $this->rawBooking($this->readyPatient(), 'pending', ['expires_at' => now()->subMinute()]);

        // Patient directory: the seat is free again.
        $this->asPatient($this->readyPatient());
        $this->getJson('/api/app/v1/patient/doctors')->assertJsonPath('data.0.tasks.0.seats_remaining', 1);
        // Student task screen.
        $this->asDoctor()->getJson("/api/app/v1/subscriptions/{$this->sub->id}")
            ->assertJsonPath('tasks.0.seats_remaining', 1)
            ->assertJsonPath('tasks.0.pending_count', 0);
        // Admin stats: not an active booking, counted as expired.
        $this->actingAsAdmin('support');
        $this->getJson('/api/admin/patients/stats')->assertJsonPath('active_bookings', 0)->assertJsonPath('expired_last_7_days', 1);
    }

    public function test_expiry_syncs_course_completion(): void
    {
        $this->bookingWorld(1);
        $this->rawBooking($this->readyPatient(), 'pending', ['expires_at' => now()->subMinute()]);
        $this->sub->update(['completed_at' => now()]); // stale

        $this->artisan('bookings:expire')->assertSuccessful();

        $this->assertSame('open', $this->task->fresh()->status);
        $this->assertNull($this->sub->fresh()->completed_at);
    }
}
