<?php

namespace Tests\Feature\App\Bookings;

use App\Events\BookingAccepted;
use App\Events\BookingCancelled;
use App\Events\BookingCompleted;
use App\Events\BookingExpired;
use App\Events\BookingRejected;
use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

/** The full state machine of docs/booking_rules.md. */
class BookingTransitionsTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookingWorld(2);
    }

    /** [from, action, expected status after | null = 409 invalid_booking_state] */
    public static function matrix(): array
    {
        $valid = [
            'pending' => ['accept' => 'accepted', 'reject' => 'rejected', 'pcancel' => 'cancelled'],
            'accepted' => ['complete' => 'done', 'scancel' => 'cancelled', 'pcancel' => 'cancelled'],
        ];
        $cases = [];
        foreach (Booking::STATUSES as $from) {
            foreach (['accept', 'reject', 'complete', 'scancel', 'pcancel'] as $action) {
                $cases["{$from} -> {$action}"] = [$from, $action, $valid[$from][$action] ?? null];
            }
        }

        return $cases;
    }

    #[DataProvider('matrix')]
    public function test_state_machine(string $from, string $action, ?string $to): void
    {
        $booking = $this->rawBooking($this->readyPatient(), $from, $from === 'expired' ? ['expires_at' => now()->subDay()] : []);

        $response = $this->act($action, $booking);

        if ($to === null) {
            $response->assertStatus(409)->assertJsonPath('code', 'invalid_booking_state')->assertJsonPath('status', $from);
            $this->assertSame($from, $booking->fresh()->status);

            return;
        }

        $response->assertOk()->assertJsonPath('status', $to);
        $fresh = $booking->fresh();
        $this->assertSame($to, $fresh->status);
        match ($action) {
            'accept' => $this->assertNotNull($fresh->responded_at),
            'reject' => $this->assertSame('Case does not fit the course', $fresh->rejection_reason),
            'scancel' => $this->assertSame(['student', 'I cannot attend'], [$fresh->cancelled_by, $fresh->cancellation_reason]),
            'pcancel' => $this->assertSame(['patient', 'Cannot make it'], [$fresh->cancelled_by, $fresh->cancellation_reason]),
            default => null,
        };
    }

    public static function actions(): array
    {
        return [['accept'], ['reject'], ['complete'], ['scancel'], ['pcancel']];
    }

    #[DataProvider('actions')]
    public function test_any_action_on_a_pending_booking_past_48h_expires_it(string $action): void
    {
        Event::fake([BookingExpired::class]);
        $booking = $this->rawBooking($this->readyPatient(), 'pending', ['expires_at' => now()->subSecond()]);

        $this->act($action, $booking)->assertStatus(409)->assertJsonPath('code', 'booking_expired')->assertJsonPath('status', 'expired');

        $this->assertSame('expired', $booking->fresh()->status, 'the lazy expiry is committed, not rolled back');
        $this->assertNull($booking->fresh()->cancelled_by, 'an expiry never counts as a cancellation');
        Event::assertDispatchedTimes(BookingExpired::class, 1);
    }

    public function test_the_48h_boundary(): void
    {
        $this->travelTo('2026-11-25 10:00:00');
        $booking = $this->book($this->readyPatient())->assertCreated()->json('id');
        $booking = Booking::find($booking);

        $this->travelTo('2026-11-27 09:59:59');
        $this->assertSame(1, $booking->fresh()->secondsLeft());
        $this->assertSame(1, $this->seatsRemaining(), 'still holding its seat one second before');

        $this->travelTo('2026-11-27 10:00:00');
        $this->assertSame(2, $this->seatsRemaining(), 'free at exactly 48 h');
        $this->act('accept', $booking)->assertStatus(409)->assertJsonPath('code', 'booking_expired');
    }

    public function test_seats_task_status_and_course_completion_follow_every_transition(): void
    {
        config(['booking.course_completion_mode' => 'added_tasks']); // the course has 2 templates, one task: old rule (all_templates: CourseCompletionTest)
        $this->bookingWorld(1); // one task needing one patient: closing it completes the course
        $state = fn () => [$this->seatsRemaining(), $this->task->fresh()->status, $this->task->fresh()->filled_patients, $this->sub->fresh()->completed_at !== null];

        $a = Booking::find($this->book($this->readyPatient())->json('id'));
        $this->assertSame([0, 'open', 0, false], $state(), 'pending: seat held, not filled');

        $this->act('reject', $a)->assertOk();
        $this->assertSame([1, 'open', 0, false], $state(), 'rejected: seat freed');

        $b = Booking::find($this->book($this->readyPatient())->json('id'));
        $this->act('accept', $b)->assertOk();
        $this->assertSame([0, 'closed', 1, true], $state(), 'accepted: filled, task closed, course completed');

        $this->act('scancel', $b)->assertOk();
        $this->assertSame([1, 'open', 0, false], $state(), 'student cancel: reopened, completion cleared');

        $c = Booking::find($this->book($this->readyPatient())->json('id'));
        $this->act('accept', $c)->assertOk();
        $this->act('complete', $c)->assertOk();
        $this->assertSame([0, 'closed', 1, true], $state(), 'done: seat stays used');

        $d = $this->rawBooking($this->readyPatient(), 'accepted');
        $this->task->syncStatus();
        $this->act('pcancel', $d)->assertOk();
        $this->assertSame([0, 'closed', 1, true], $state(), 'patient cancel of another booking: no change to the done one');
    }

    public function test_events(): void
    {
        Event::fake([BookingAccepted::class, BookingCancelled::class, BookingCompleted::class, BookingRejected::class]);
        $patient = $this->readyPatient();

        $b = $this->rawBooking($patient);
        $this->act('accept', $b);
        $this->act('complete', $b);
        $c = $this->rawBooking($patient);
        $this->act('reject', $c);
        $d = $this->rawBooking($patient, 'accepted');
        $this->act('scancel', $d);
        $e = $this->rawBooking($patient);
        $this->act('pcancel', $e);

        Event::assertDispatchedTimes(BookingAccepted::class, 1);
        Event::assertDispatchedTimes(BookingCompleted::class, 1);
        Event::assertDispatchedTimes(BookingRejected::class, 1);
        Event::assertDispatchedTimes(BookingCancelled::class, 2);
    }

    public function test_invalid_transitions_fire_no_event(): void
    {
        $events = [BookingAccepted::class, BookingCancelled::class, BookingCompleted::class, BookingExpired::class, BookingRejected::class];
        Event::fake($events);
        $this->act('complete', $this->rawBooking($this->readyPatient()))->assertStatus(409);
        foreach ($events as $event) {
            Event::assertNotDispatched($event);
        }
    }

    public function test_reasons_are_required(): void
    {
        $booking = $this->rawBooking($this->readyPatient(), 'accepted');

        $this->asDoctor()->postJson("/api/app/v1/bookings/{$booking->id}/cancel", [])->assertStatus(422)->assertJsonPath('field', 'reason');
        $this->asDoctor()->postJson("/api/app/v1/bookings/{$booking->id}/reject", ['reason' => 'x'])->assertStatus(422)->assertJsonPath('field', 'reason');
        $this->asPatient($booking->patient)->postJson("/api/app/v1/patient/bookings/{$booking->id}/cancel", ['reason' => str_repeat('a', 501)])
            ->assertStatus(422)->assertJsonPath('field', 'reason');
        $this->assertSame('accepted', $booking->fresh()->status);
    }

    public function test_other_peoples_bookings_are_404(): void
    {
        $booking = $this->rawBooking($this->readyPatient());
        $otherDoctor = $this->makeStudent($this->doctor->university);
        $otherPatient = $this->readyPatient();

        foreach (['accept' => [], 'reject' => ['reason' => 'Nope nope'], 'complete' => [], 'cancel' => ['reason' => 'Nope nope']] as $path => $body) {
            $this->asDoctor($otherDoctor)->postJson("/api/app/v1/bookings/{$booking->id}/{$path}", $body)->assertStatus(404)->assertJsonPath('code', 'not_found');
        }
        $this->asPatient($otherPatient)->getJson("/api/app/v1/patient/bookings/{$booking->id}")->assertStatus(404);
        $this->asPatient($otherPatient)->postJson("/api/app/v1/patient/bookings/{$booking->id}/cancel", ['reason' => 'Not mine'])->assertStatus(404);
        $this->asPatient($otherPatient)->postJson("/api/app/v1/patient/bookings/{$booking->id}/report", ['type' => 'other', 'note' => 'Not mine'])->assertStatus(404);
        $this->asDoctor()->postJson('/api/app/v1/bookings/999999/accept')->assertStatus(404);

        $this->assertSame('pending', $booking->fresh()->status);
    }
}
