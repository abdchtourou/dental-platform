<?php

namespace Tests\Feature\App\Bookings;

use App\Models\Booking;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

/** 3 own cancellations per calendar month (Asia/Damascus, UTC+3) -> blocked until the 1st. */
class CancellationLimitTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookingWorld(5);
    }

    private function bookAndCancel(Patient $patient)
    {
        $id = $this->book($patient)->assertCreated()->json('id');

        return $this->asPatient($patient)->postJson("/api/app/v1/patient/bookings/{$id}/cancel", ['reason' => 'Changed my mind']);
    }

    public function test_the_third_cancellation_blocks_until_the_first_of_next_month(): void
    {
        Carbon::setTestNow('2026-11-10 12:00:00'); // UTC
        $patient = $this->readyPatient();

        $this->bookAndCancel($patient)->assertOk()->assertJsonPath('cancellations_this_month', 1)->assertJsonPath('booking_blocked_until', null);
        $this->bookAndCancel($patient)->assertOk()->assertJsonPath('cancellations_this_month', 2);
        $this->bookAndCancel($patient)->assertOk()
            ->assertJsonPath('cancellations_this_month', 3)
            ->assertJsonPath('limit', 3)
            // 2026-12-01 00:00 in Damascus = 2026-11-30 21:00 UTC
            ->assertJsonPath('booking_blocked_until', '2026-11-30T21:00:00.000000Z');

        $this->book($patient)->assertStatus(403)->assertJsonPath('code', 'booking_blocked')->assertJsonPath('blocked_until', '2026-11-30T21:00:00.000000Z');

        Carbon::setTestNow('2026-11-30 20:59:59');
        $this->book($patient)->assertStatus(403);

        Carbon::setTestNow('2026-11-30 21:00:00'); // the block ends by itself; no job needed
        $this->book($patient)->assertCreated();
        $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings')->assertJsonPath('meta.cancellations_this_month', 0);
    }

    public function test_the_month_is_counted_in_damascus_time(): void
    {
        $patient = $this->readyPatient();

        Carbon::setTestNow('2026-11-30 20:30:00'); // 23:30 in Damascus: still November
        $this->bookAndCancel($patient)->assertJsonPath('cancellations_this_month', 1);
        $this->bookAndCancel($patient)->assertJsonPath('cancellations_this_month', 2);

        Carbon::setTestNow('2026-11-30 21:00:01'); // 00:00:01 on 1 December in Damascus: a new month
        $this->bookAndCancel($patient)->assertJsonPath('cancellations_this_month', 1)->assertJsonPath('booking_blocked_until', null);
        $this->book($patient)->assertCreated();
    }

    public function test_student_cancellations_rejections_and_expiries_never_count(): void
    {
        $patient = $this->readyPatient();

        foreach (['scancel' => 'accepted', 'reject' => 'pending'] as $action => $status) {
            $booking = $this->rawBooking($patient, $status);
            $this->act($action, $booking)->assertOk();
        }
        $stale = $this->rawBooking($patient, 'pending', ['expires_at' => now()->subMinute()]);
        $this->artisan('bookings:expire')->assertSuccessful();
        $this->assertSame('expired', $stale->fresh()->status);
        $late = $this->rawBooking($patient, 'pending', ['expires_at' => now()->subMinute()]);
        $this->act('pcancel', $late)->assertStatus(409)->assertJsonPath('code', 'booking_expired'); // lazy expiry: not a cancellation

        $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings')->assertJsonPath('meta.cancellations_this_month', 0);
        $this->bookAndCancel($patient)->assertJsonPath('cancellations_this_month', 1);
    }

    public function test_cancelling_an_accepted_booking_counts_and_frees_the_seat(): void
    {
        $this->bookingWorld(1);
        $patient = $this->readyPatient();
        $booking = Booking::find($this->book($patient)->json('id'));
        $this->act('accept', $booking);
        $this->assertSame('closed', $this->task->fresh()->status);

        $this->act('pcancel', $booking)->assertOk()->assertJsonPath('status', 'cancelled')->assertJsonPath('cancellations_this_month', 1);
        $this->assertSame(['open', 1], [$this->task->fresh()->status, $this->seatsRemaining()]);
    }

    public function test_admin_screens_show_the_same_derived_numbers(): void
    {
        Carbon::setTestNow('2026-11-10 12:00:00');
        $patient = $this->readyPatient(['full_name' => 'Rana']);
        $this->bookAndCancel($patient);
        $this->bookAndCancel($patient);
        $this->rawBooking($patient, 'cancelled', ['cancelled_by' => 'patient', 'cancelled_at' => now()->subMonth()]); // October
        $this->bookAndCancel($patient);

        $this->actingAsAdmin('support');
        $row = collect($this->getJson('/api/admin/patients')->json('data'))->firstWhere('full_name', 'Rana');
        $this->assertSame(['count' => 3, 'limit' => 3, 'label' => '3/3'], $row['monthly_cancellations']);
        $this->assertTrue($row['cancellation_limit_reached']);
        $this->assertSame('2026-11-30T21:00:00.000000Z', $row['booking_blocked_until']);
        $this->assertSame('cancelled', $row['last_booking_status']);

        $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings')->assertJsonPath('meta.cancellations_this_month', 3);

        Carbon::setTestNow('2026-12-02 12:00:00');
        $this->actingAsAdmin('support');
        $row = collect($this->getJson('/api/admin/patients')->json('data'))->firstWhere('full_name', 'Rana');
        $this->assertSame(0, $row['monthly_cancellations']['count']);
        $this->assertNull($row['booking_blocked_until'], 'a block in the past is not shown');
    }

    public function test_student_detail_shows_effective_statuses_and_student_cancellations(): void
    {
        $patient = $this->readyPatient();
        $this->rawBooking($patient, 'pending', ['expires_at' => now()->subMinute()]);
        $this->rawBooking($this->readyPatient(), 'pending');
        $accepted = $this->rawBooking($this->readyPatient(), 'accepted');
        $this->act('scancel', $accepted);

        $this->actingAsAdmin('support');
        $this->getJson("/api/admin/students/{$this->doctor->id}")
            ->assertJsonPath('bookings_summary', ['total' => 3, 'cancelled' => 1, 'expired' => 1, 'pending' => 1])
            ->assertJsonPath('student_cancellations_this_month', 1);
    }
}
