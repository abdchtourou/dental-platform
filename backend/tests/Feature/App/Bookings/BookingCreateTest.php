<?php

namespace Tests\Feature\App\Bookings;

use App\Events\BookingCreated;
use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

class BookingCreateTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookingWorld(2);
    }

    public function test_a_patient_books_a_seat_for_48_hours(): void
    {
        Event::fake([BookingCreated::class]);
        Carbon::setTestNow('2026-11-25 10:00:00');
        $patient = $this->readyPatient();

        $this->book($patient)
            ->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('status_label', trans('booking.status.pending', [], 'ar'))
            ->assertJsonPath('task.task_name', 'Composite filling')
            ->assertJsonPath('doctor.full_name', 'Dr Omar')
            ->assertJsonPath('doctor.phone', null)
            ->assertJsonPath('seconds_left', 48 * 3600)
            ->assertJsonPath('can_cancel', true)
            ->assertJsonPath('can_report', false);

        $booking = Booking::sole();
        $this->assertSame($this->doctor->id, $booking->student_id);
        $this->assertSame('2026-11-27 10:00:00', $booking->expires_at->toDateTimeString());
        $this->assertSame(1, $this->seatsRemaining());
        Event::assertDispatched(BookingCreated::class, fn ($e) => $e->booking->id === $booking->id);
    }

    public function test_rules_are_checked_in_order(): void
    {
        $patient = $this->makePatient(['booking_blocked_until' => now()->addDay()]); // blocked AND no medical form
        $this->rawBooking($patient, 'accepted', task: $this->makeTask($this->sub, $this->sub->course->taskDefinitions[1]));  // AND an active booking

        $this->book($patient, 999999)
            ->assertStatus(403)
            ->assertJsonPath('code', 'booking_blocked')
            ->assertJsonPath('blocked_until', $patient->booking_blocked_until->toJSON());

        $patient->forceFill(['booking_blocked_until' => now()->subMinute()])->save(); // a past block is over
        $this->book($patient, 999999)->assertStatus(422)->assertJsonPath('code', 'medical_profile_required');

        $patient->forceFill(['medical_profile_completed_at' => now()])->save();
        $this->book($patient, 999999)->assertStatus(409)->assertJsonPath('code', 'active_booking_exists');

        Booking::query()->delete();
        $this->book($patient, 999999)->assertStatus(404)->assertJsonPath('code', 'task_not_found');
        $this->book($patient)->assertCreated();
    }

    public function test_hidden_doctors_and_subscriptions_give_404(): void
    {
        $patient = $this->readyPatient();
        $cases = [
            'card hidden' => fn () => $this->doctor->forceFill(['card_visibility' => false])->save(),
            'unverified' => fn () => $this->doctor->forceFill(['eligibility_status' => 'pending'])->save(),
            'held' => fn () => $this->sub->update(['held' => true]),
            'expired credit' => fn () => $this->sub->update(['expires_at' => now()->subMinute()]),
        ];

        foreach ($cases as $label => $break) {
            $break();
            $this->book($patient)->assertStatus(404)->assertJsonPath('code', 'task_not_found');
            $this->doctor->forceFill(['card_visibility' => true, 'eligibility_status' => 'verified'])->save();
            $this->sub->update(['held' => false, 'expires_at' => now()->addDays(30)]);
        }
        $this->assertSame(0, Booking::count());
    }

    public function test_full_or_closed_tasks_give_409(): void
    {
        $this->rawBooking($this->readyPatient(), 'pending');
        $this->rawBooking($this->readyPatient(), 'accepted');

        $this->book($this->readyPatient())->assertStatus(409)->assertJsonPath('code', 'task_unavailable');

        Booking::query()->delete();
        $this->task->update(['status' => 'closed']);
        $this->book($this->readyPatient())->assertStatus(409)->assertJsonPath('code', 'task_unavailable');
    }

    public function test_pending_past_expiry_holds_no_seat_and_is_not_active_even_before_the_job(): void
    {
        $this->bookingWorld(1);
        $late = $this->readyPatient();
        $this->rawBooking($late, 'pending', ['expires_at' => now()->subSecond()]);  // the job hasn't run

        $this->assertSame(1, $this->seatsRemaining());

        // Another patient gets the seat...
        $this->book($this->readyPatient())->assertCreated();
        // ...and the late patient may book elsewhere (their stale booking is not active).
        $other = $this->makeTask($this->sub, $this->sub->course->taskDefinitions[1]);
        $this->book($late, $other->id)->assertCreated();
    }

    public function test_one_active_booking_per_patient(): void
    {
        $patient = $this->readyPatient();
        $other = $this->makeTask($this->sub, $this->sub->course->taskDefinitions[1]);

        foreach (['pending', 'accepted'] as $status) {
            $active = $this->rawBooking($patient, $status, task: $other);
            $this->book($patient)->assertStatus(409)->assertJsonPath('code', 'active_booking_exists');
            $active->delete();
        }
        foreach (['done', 'rejected', 'cancelled', 'expired'] as $status) {
            $this->rawBooking($patient, $status, task: $other);
        }
        $this->book($patient)->assertCreated();
    }

    public function test_idempotent_replay(): void
    {
        $patient = $this->readyPatient();
        $first = $this->book($patient, headers: ['Idempotency-Key' => 'book-0001-abc'])->assertCreated();

        $replay = $this->book($patient, headers: ['Idempotency-Key' => 'book-0001-abc'])
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('id'), $replay->json('id'));
        $this->assertSame(1, Booking::count());

        // Same key, different body.
        $this->book($patient, $this->makeTask($this->sub, $this->sub->course->taskDefinitions[1])->id, ['Idempotency-Key' => 'book-0001-abc'])
            ->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reused');

        // Keys are scoped per user: another patient may use the same string.
        $this->book($this->readyPatient(), headers: ['Idempotency-Key' => 'book-0001-abc'])->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(2, Booking::count());
        $this->assertDatabaseHas('idempotency_keys', ['owner_type' => 'patient', 'owner_id' => $patient->id, 'key' => 'book-0001-abc']);
    }

    public function test_a_failed_booking_is_not_stored_for_replay(): void
    {
        $patient = $this->readyPatient(['medical_profile_completed_at' => null]);
        $this->book($patient, headers: ['Idempotency-Key' => 'book-0002-abc'])->assertStatus(422);

        $patient->forceFill(['medical_profile_completed_at' => now()])->save();
        $this->book($patient, headers: ['Idempotency-Key' => 'book-0002-abc'])->assertCreated();
    }

    public function test_validation(): void
    {
        $this->asPatient($this->readyPatient());
        $this->postJson('/api/app/v1/patient/bookings', [])->assertStatus(422)->assertJsonPath('field', 'task_id');
    }
}
