<?php

namespace Tests\Feature\App\Waitlist;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\ContactTask;
use App\Models\Patient;
use App\Models\WaitlistEntry;
use App\Services\Admin\ContactService;
use App\Services\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

class WaitlistTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    private const URL = '/api/app/v1/patient/waitlist';

    private Booking $holder;

    /** One seat of «Composite filling», taken. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bookingWorld(1);
        $this->holder = $this->rawBooking($this->readyPatient());
    }

    private function join(Patient $patient, array $data = []): TestResponse
    {
        $this->asPatient($patient);

        return $this->postJson(self::URL, $data + ['treatment' => 'Composite filling', 'whatsapp_consent' => true]);
    }

    private function turn(Patient $patient): ?array
    {
        $this->asPatient($patient->fresh());

        return $this->getJson(self::URL)->assertOk()->json('turn');
    }

    private function confirm(Patient $patient): TestResponse
    {
        $id = WaitlistEntry::where('patient_id', $patient->id)->latest('id')->value('id');
        $this->asPatient($patient->fresh());

        return $this->postJson(self::URL."/{$id}/confirm");
    }

    /** The team presses «تم التواصل» on the offer. */
    private function contacted(Patient $patient): TestResponse
    {
        $id = ContactTask::where('patient_id', $patient->id)->where('kind', 'seat_offered')->latest('id')->value('id');
        $this->actingAsAdmin('support');

        return $this->postJson("/api/admin/contacts/{$id}/done");
    }

    private function searchTotal(): int
    {
        $this->asPatient($this->readyPatient());

        return $this->getJson('/api/app/v1/patient/doctors')->json('meta.total');
    }

    public function test_joining_needs_consent_once_and_one_turn_only(): void
    {
        $patient = $this->readyPatient();
        $this->join($patient, ['whatsapp_consent' => false])->assertStatus(422)->assertJsonPath('code', 'whatsapp_consent_required');
        $this->assertSame(0, WaitlistEntry::count());

        $this->join($patient)->assertCreated()->assertJsonPath('turn.status', 'waiting')->assertJsonPath('turn.doctor', null)->assertJsonPath('whatsapp_consent', true);
        $this->join($patient)->assertStatus(409)->assertJsonPath('code', 'already_waiting');

        $id = $this->turn($patient)['id'];
        $this->deleteJson(self::URL."/{$id}")->assertOk()->assertJsonPath('turn', null);
        $this->deleteJson(self::URL."/{$id}")->assertStatus(409);
        // The consent given before is enough now.
        $this->join($patient->fresh(), ['whatsapp_consent' => false])->assertCreated();
        $this->assertSame(0, Booking::where('patient_id', $patient->id)->count());
    }

    public function test_joining_follows_the_booking_rules(): void
    {
        $this->join($this->makePatient())->assertStatus(422)->assertJsonPath('code', 'medical_profile_required');
        $this->join($this->readyPatient(['booking_blocked_until' => now()->addDay()]))->assertStatus(403)->assertJsonPath('code', 'booking_blocked');
        $this->join($this->holder->patient)->assertStatus(409)->assertJsonPath('code', 'active_booking_exists');
        $this->join($this->readyPatient(), ['treatment' => 'Nonsense'])->assertStatus(422)->assertJsonPath('code', 'treatment_unknown');

        $this->task->update(['required_patients' => 2]);
        $this->join($this->readyPatient())->assertStatus(409)->assertJsonPath('code', 'seats_available');
        // No seat in that city: a turn is fine.
        $this->join($this->readyPatient(), ['city' => 'Elsewhere'])->assertCreated()->assertJsonPath('turn.status', 'waiting');
    }

    public function test_someone_elses_turn_is_a_404(): void
    {
        $this->join($this->readyPatient())->assertCreated();
        $id = WaitlistEntry::value('id');
        $this->asPatient($this->readyPatient());
        $this->deleteJson(self::URL."/{$id}")->assertNotFound();
        $this->postJson(self::URL."/{$id}/confirm")->assertNotFound();
    }

    public function test_a_freed_seat_goes_to_the_first_in_line_and_not_to_the_search(): void
    {
        [$first, $second] = [$this->readyPatient(), $this->readyPatient()];
        $this->join($first);
        $this->join($second);

        $this->act('reject', $this->holder)->assertOk();

        $this->assertSame('offered', $this->turn($first)['status']);
        $this->assertSame('Dr Omar', $this->turn($first)['doctor']['full_name']);
        $this->assertNull($this->turn($first)['offer_expires_at'], 'the 24 hours have not started');
        $this->assertSame('waiting', $this->turn($second)['status']);
        $this->assertSame(0, $this->searchTotal());
        $this->assertSame(0, $this->seatsRemaining());
        $this->book($this->readyPatient())->assertStatus(409)->assertJsonPath('code', 'task_unavailable');

        // The student hears nothing yet.
        $this->asDoctor();
        $this->assertSame(0, $this->getJson('/api/app/v1/bookings')->json('meta.counts.pending'));
    }

    public function test_the_24_hours_start_when_the_team_made_contact(): void
    {
        $this->freezeSecond();
        [$first, $second] = [$this->readyPatient(), $this->readyPatient()];
        $this->join($first);
        $this->join($second);
        $this->act('pcancel', $this->holder)->assertOk();

        $this->travel(5)->days();
        $this->artisan('waitlist:run')->assertSuccessful();
        $this->assertSame('offered', $this->turn($first)['status'], 'nobody contacted the patient yet');

        $this->contacted($first)->assertOk()->assertJsonPath('status', 'done');
        $this->contacted($first)->assertStatus(409);
        $this->assertSame(24 * 3600, $this->turn($first)['seconds_left']);
        $this->assertSame(1, AuditLog::where('action', 'contact_done')->count());

        $this->travel(24)->hours();
        $this->assertSame('lapsed', $this->turn($first)['status'], 'before the job runs too');
        $this->artisan('waitlist:run')->assertSuccessful();
        $this->assertSame('lapsed', $this->turn($first)['status']);
        $this->assertSame('offered', $this->turn($second)['status']);
        $this->assertSame(0, $first->fresh()->bookings()->where('status', 'cancelled')->count());
    }

    public function test_confirming_makes_an_ordinary_pending_booking(): void
    {
        $this->freezeSecond();
        $patient = $this->readyPatient();
        $this->join($patient);
        $this->confirm($patient)->assertStatus(409)->assertJsonPath('code', 'offer_not_open');
        $this->act('reject', $this->holder);

        $this->confirm($patient)->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('seconds_left', 48 * 3600)->assertJsonPath('doctor.phone', null);
        $this->assertSame(0, $this->seatsRemaining());
        $this->assertNull($this->turn($patient));
        $entry = WaitlistEntry::sole();
        $this->assertSame('confirmed', $entry->status);
        $this->assertNotNull($entry->booking_id);
        // Confirmed before the team wrote: that line is gone, the one for the student is there.
        $this->assertSame('cancelled', ContactTask::where('kind', 'seat_offered')->value('status'));
        $this->assertSame(1, ContactTask::where('kind', 'new_booking')->where('status', 'open')->count());
        $this->confirm($patient)->assertStatus(409);
    }

    public function test_a_late_confirmation_is_refused_and_the_seat_moves_on(): void
    {
        [$first, $second] = [$this->readyPatient(), $this->readyPatient()];
        $this->join($first);
        $this->join($second);
        $this->act('reject', $this->holder);
        $this->contacted($first);
        $this->travel(25)->hours();

        $this->confirm($first)->assertStatus(409)->assertJsonPath('code', 'offer_expired');
        $this->assertSame('offered', $this->turn($second)['status']);
        $this->join($first->fresh())->assertCreated();
        $this->assertSame('waiting', $this->turn($first)['status']);
    }

    public function test_leaving_an_offer_gives_it_to_the_next_one(): void
    {
        [$first, $second] = [$this->readyPatient(), $this->readyPatient()];
        $this->join($first);
        $this->join($second);
        $this->act('reject', $this->holder);

        $id = $this->turn($first)['id'];
        $this->deleteJson(self::URL."/{$id}")->assertOk()->assertJsonPath('turn', null);
        $this->assertSame('offered', $this->turn($second)['status']);

        $id = $this->turn($second)['id'];
        $this->deleteJson(self::URL."/{$id}")->assertOk();
        $this->assertSame(1, $this->searchTotal(), 'nobody waits: back in the search');
    }

    public function test_front_of_the_list_after_a_rejection_or_no_answer(): void
    {
        $early = $this->readyPatient();
        $this->join($early);
        $rejected = $this->holder->patient;
        $this->assertFalse($this->canQueueFirst($rejected));
        // The other doctor of the same treatment and city, also full.
        $other = $this->makeStudent($this->doctor->university);
        $sub = $this->makeSubscription($other, $this->sub->course);
        $task = $this->makeTask($sub, $this->sub->course->taskDefinitions[0], ['required_patients' => 1]);
        $theirs = $this->rawBooking($this->readyPatient(), task: $task);

        $this->act('reject', $this->holder); // the seat goes to $early
        $this->assertTrue($this->canQueueFirst($rejected));
        $late = $this->readyPatient();
        $this->join($late);
        $this->postFirst($rejected, $this->holder->id, false)->assertStatus(422)->assertJsonPath('code', 'whatsapp_consent_required');
        $this->postFirst($rejected, $this->holder->id)->assertCreated()->assertJsonPath('turn.priority', true)->assertJsonPath('turn.status', 'waiting');
        $this->assertFalse($this->canQueueFirst($rejected), 'once per booking');

        // Not the student who refused, even with a free seat.
        $this->task->update(['required_patients' => 2]);
        $this->artisan('waitlist:run');
        $this->assertSame('waiting', $this->turn($rejected)['status']);
        $this->assertSame('offered', $this->turn($late)['status']);

        // Before anybody else at the other student.
        $later = $this->readyPatient();
        $this->join($later);
        $this->act('reject', $theirs);
        $this->assertSame('offered', $this->turn($rejected)['status']);
        $this->assertSame('waiting', $this->turn($later)['status']);

        // An unanswered booking gives the same right.
        $this->travel(49)->hours();
        app(BookingService::class)->expire($theirs->id);
        $silent = $this->readyPatient();
        $expired = $this->rawBooking($silent, 'pending', ['expires_at' => now()->subMinute()]);
        $this->assertTrue($this->canQueueFirst($silent));
        $this->postFirst($silent, $expired->id)->assertCreated();
    }

    public function test_only_the_newest_rejected_booking_gives_the_front(): void
    {
        $patient = $this->holder->patient;
        $this->act('reject', $this->holder);
        $this->rawBooking($patient, 'cancelled', ['cancelled_by' => 'patient', 'cancelled_at' => now()]);
        $this->postFirst($patient, $this->holder->id)->assertStatus(409)->assertJsonPath('code', 'queue_first_unavailable');
        $this->postFirst($patient, 999)->assertStatus(409);
    }

    public function test_seats_that_appear_in_other_ways_are_offered(): void
    {
        $patient = $this->readyPatient();
        $this->join($patient);
        $this->asDoctor();
        $this->patchJson("/api/app/v1/tasks/{$this->task->id}", ['required_patients' => 2])->assertOk()
            ->assertJsonPath('seats_remaining', 1);
        $this->assertSame('offered', $this->turn($patient)['status']);
        // The offered seat can't be taken away.
        $this->asDoctor();
        $this->patchJson("/api/app/v1/tasks/{$this->task->id}", ['required_patients' => 1])->assertStatus(422);
    }

    public function test_an_offer_of_a_seat_that_is_gone_is_taken_back_without_losing_the_place(): void
    {
        $patient = $this->readyPatient();
        $this->join($patient);
        $this->act('reject', $this->holder);
        $this->doctor->forceFill(['card_visibility' => false])->save();

        $this->confirm($patient)->assertStatus(409)->assertJsonPath('code', 'offer_withdrawn');
        $this->assertSame('waiting', $this->turn($patient)['status']);

        $this->doctor->forceFill(['card_visibility' => true])->save();
        $this->artisan('waitlist:run');
        $this->assertSame('offered', $this->turn($patient)['status']);
        $this->doctor->forceFill(['card_visibility' => false])->save();
        $this->artisan('waitlist:run');
        $this->assertSame('waiting', $this->turn($patient)['status']);
        $this->assertSame(0, ContactTask::where('kind', 'seat_offered')->where('status', 'open')->count());
    }

    public function test_deleting_the_task_puts_the_patient_back_in_line(): void
    {
        $patient = $this->readyPatient();
        $this->join($patient);
        $this->holder->delete();
        $this->artisan('waitlist:run');
        $this->assertSame('offered', $this->turn($patient)['status']);

        $this->asDoctor();
        $this->deleteJson("/api/app/v1/tasks/{$this->task->id}")->assertSuccessful();
        $this->assertSame('waiting', $this->turn($patient)['status']);
    }

    public function test_booking_from_the_search_ends_the_turn(): void
    {
        [$patient, $next] = [$this->readyPatient(), $this->readyPatient()];
        $this->join($patient);
        $this->join($next);
        $this->act('reject', $this->holder);
        $canal = $this->makeTask($this->sub, $this->sub->course->taskDefinitions[1], ['required_patients' => 1]);

        $this->book($patient->fresh(), $canal->id)->assertCreated();
        $this->assertNull($this->turn($patient));
        $this->assertSame('offered', $this->turn($next)['status']);
    }

    public function test_a_patient_who_cant_book_now_is_passed_over_and_keeps_the_place(): void
    {
        [$blocked, $next] = [$this->readyPatient(), $this->readyPatient()];
        $this->join($blocked);
        $this->join($next);
        $blocked->forceFill(['booking_blocked_until' => now()->addDays(3)])->save();
        $this->act('reject', $this->holder);
        $this->assertSame('waiting', $this->turn($blocked)['status']);
        $this->assertSame('offered', $this->turn($next)['status']);
    }

    public function test_students_see_counts_without_patients(): void
    {
        $this->asDoctor();
        $url = "/api/app/v1/subscriptions/{$this->sub->id}";
        $this->assertSame(0, $this->getJson($url)->json('tasks.0.waiting_patients'));

        foreach (range(1, 4) as $i) {
            $this->join($this->readyPatient());
        }
        $this->join($this->readyPatient(), ['city' => 'Elsewhere']); // not this student's
        $this->asDoctor();
        $this->assertNull($this->getJson($url)->json('tasks.0.waiting_patients'), 'fewer than five');

        $named = $this->readyPatient(['full_name' => 'Huda Secret']);
        $this->join($named);
        $this->asDoctor();
        $answer = $this->getJson($url)->assertJsonPath('tasks.0.waiting_patients', 5)->assertJsonPath('available_templates.0.waiting_patients', 0);
        $this->assertStringNotContainsString('Huda', $answer->getContent());
        $this->assertSame(5, $this->getJson('/api/app/v1/courses/available')->json('data.0.templates.0.waiting_patients'));
        $this->assertSame(5, $this->getJson('/api/app/v1/courses/available')->json('data.0.waiting_patients'));

        $this->asDoctor($this->makeStudent(attributes: ['eligibility_status' => 'pending']));
        $this->getJson('/api/app/v1/courses/available')->assertForbidden();
    }

    public function test_the_contact_list(): void
    {
        $patient = $this->readyPatient(['full_name' => 'Huda Secret', 'phone' => '0944 812 093']);
        $this->join($patient);
        $this->act('reject', $this->holder);
        $this->confirm($patient);

        $this->actingAsAdmin('support');
        $before = Booking::orderBy('id')->get()->toArray();
        $list = $this->getJson('/api/admin/contacts')->assertOk()->assertJsonPath('open_count', 2);
        // The rejected patient (no consent: no link), then the student of the new booking.
        $this->assertSame(['booking_answered', 'new_booking'], array_column($list->json('data'), 'kind'));
        $list->assertJsonPath('data.0.whatsapp_url', null)->assertJsonPath('data.0.whatsapp_consent', false)
            ->assertJsonPath('data.1.recipient.phone', '0999111222')->assertJsonPath('data.1.doctor', null);
        $this->assertStringStartsWith('https://wa.me/963999111222?text=', $list->json('data.1.whatsapp_url'));
        $this->assertStringNotContainsString('Huda', $list->json('data.1.message'));
        $this->assertStringNotContainsString('Composite', $list->json('data.1.message'));

        $this->postJson('/api/admin/contacts/'.$list->json('data.1.id').'/done')->assertOk()->assertJsonPath('whatsapp_consent', true);
        $this->assertSame($before, Booking::orderBy('id')->get()->toArray(), 'no booking is changed');
        $this->getJson('/api/admin/contacts?status=done')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/contacts?kind=booking_answered')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/nav-badges')->assertJsonPath('open_contacts', 1);
    }

    public function test_phone_numbers_for_whatsapp(): void
    {
        foreach (['0944 812 093', '+963 944 812 093', '00963944812093', '944812093', '٠٩٤٤٨١٢٠٩٣'] as $phone) {
            $this->assertSame('963944812093', ContactService::internationalNumber($phone), $phone);
        }
        $this->assertNull(ContactService::internationalNumber('12'));
        $this->assertNull(ContactService::internationalNumber(null));
    }

    private function canQueueFirst(Patient $patient): bool
    {
        $this->asPatient($patient->fresh());

        return $this->getJson('/api/app/v1/patient/bookings')->assertOk()->json('data.0.can_queue_first');
    }

    private function postFirst(Patient $patient, int $bookingId, bool $consent = true): TestResponse
    {
        $this->asPatient($patient->fresh());

        return $this->postJson(self::URL, ['booking_id' => $bookingId, 'whatsapp_consent' => $consent]);
    }
}
