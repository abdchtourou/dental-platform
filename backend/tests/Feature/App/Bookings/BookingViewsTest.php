<?php

namespace Tests\Feature\App\Bookings;

use App\Models\Booking;
use App\Models\MedicalCondition;
use App\Models\PatientReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

/** What each side sees: formats, phones, lists, reports, leaks. */
class BookingViewsTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookingWorld(3);
    }

    private function patientWithConditions(string $email = 'huda.private@test.local')
    {
        $patient = $this->readyPatient(['full_name' => 'Huda', 'age' => 46, 'gender' => 'female', 'city' => 'Homs', 'phone' => '0988777666',
            'email' => $email, 'other_conditions_note' => 'Penicillin allergy']);
        $patient->medicalConditions()->attach([MedicalCondition::create(['name' => 'Diabetes'])->id, MedicalCondition::create(['name' => 'Asthma'])->id]);

        return $patient;
    }

    public function test_phones_appear_only_once_accepted_or_done(): void
    {
        $patient = $this->patientWithConditions();
        $booking = Booking::find($this->book($patient)->json('id'));

        $doctorView = fn () => $this->asDoctor()->getJson('/api/app/v1/bookings')->json('data.0.patient.phone');
        $patientView = fn () => $this->asPatient($patient)->getJson("/api/app/v1/patient/bookings/{$booking->id}")->json('doctor.phone');

        $this->assertNull($doctorView());
        $this->assertNull($patientView());

        $this->act('accept', $booking)->assertJsonPath('patient.phone', '0988777666');
        $this->assertSame('0988777666', $doctorView());
        $this->assertSame('0999111222', $patientView());

        $this->act('complete', $booking);
        $this->assertSame('0999111222', $patientView());

        $other = $this->rawBooking($patient, 'rejected', ['rejection_reason' => 'Not suitable']);
        $this->asPatient($patient)->getJson("/api/app/v1/patient/bookings/{$other->id}")
            ->assertJsonPath('doctor.phone', null)
            ->assertJsonPath('rejection_reason', 'Not suitable');
        $cancelled = $this->rawBooking($patient, 'cancelled', ['cancelled_by' => 'student', 'cancellation_reason' => 'Sick', 'cancelled_at' => now()]);
        $this->asPatient($patient)->getJson("/api/app/v1/patient/bookings/{$cancelled->id}")
            ->assertJsonPath('doctor.phone', null)
            ->assertJsonPath('cancelled_by', 'student')
            ->assertJsonPath('cancellation_reason', 'Sick');
    }

    public function test_patient_history(): void
    {
        $patient = $this->readyPatient();
        $this->travel(-3)->days();
        $old = $this->rawBooking($patient, 'done');
        $this->travelBack();
        $stale = $this->rawBooking($patient, 'pending', ['expires_at' => now()->subMinute(), 'created_at' => now()->subDays(2)]);
        $this->rawBooking($this->readyPatient(), 'accepted'); // someone else's

        $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $stale->id)           // newest first
            ->assertJsonPath('data.0.status', 'expired')        // past 48 h, job not run yet
            ->assertJsonPath('data.0.seconds_left', null)
            ->assertJsonPath('data.0.can_cancel', false)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonPath('data.1.can_report', true)
            ->assertJsonPath('meta.cancellations_this_month', 0)
            ->assertJsonPath('meta.cancellation_limit', 3);

        $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings?status=expired')->assertJsonCount(1, 'data');
        $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings?status=pending')->assertJsonCount(0, 'data');
        $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings?status=nope')->assertStatus(422);
        $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings?page_size=1')->assertJsonPath('meta.last_page', 2);
    }

    public function test_student_inbox(): void
    {
        $huda = $this->patientWithConditions();
        $this->travelTo('2026-11-25 09:00:00');
        $accepted = $this->rawBooking($this->readyPatient(), 'accepted');
        $this->travelTo('2026-11-25 10:00:00');
        $pending = Booking::find($this->book($huda)->json('id'));
        $this->rawBooking($this->readyPatient(), 'pending', ['expires_at' => now()->subMinute()]);
        $this->rawBooking($this->readyPatient(), 'rejected');
        $this->rawBooking($this->readyPatient(), 'accepted', task: $this->makeTask($this->makeSubscription($this->makeStudent($this->doctor->university), $this->sub->course), $this->sub->course->taskDefinitions[0])); // another doctor's

        $response = $this->asDoctor()->getJson('/api/app/v1/bookings')->assertOk()->assertJsonCount(4, 'data');
        $this->assertSame(['pending' => 1, 'accepted' => 1, 'done' => 0, 'rejected' => 1, 'cancelled' => 0, 'expired' => 1], $response->json('meta.counts'));

        $row = collect($response->json('data'))->firstWhere('id', $pending->id);
        $this->assertSame([
            'id' => $huda->id, 'full_name' => 'Huda', 'age' => 46, 'gender' => 'female', 'city' => 'Homs',
            'medical_conditions' => ['Diabetes', 'Asthma'], 'other_conditions_note' => 'Penicillin allergy', 'phone' => null,
        ], $row['patient']);
        $this->assertSame(48 * 3600, $row['seconds_left']);
        $this->assertSame('Composite filling', $row['task']['task_name']);

        $this->asDoctor()->getJson('/api/app/v1/bookings?status=pending')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pending->id);
        $this->asDoctor()->getJson('/api/app/v1/bookings?status=accepted')->assertJsonPath('data.0.id', $accepted->id);
    }

    public function test_lists_have_no_n_plus_one(): void
    {
        $count = function (callable $fn): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $fn();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $patient = $this->patientWithConditions();
        $more = fn (int $n) => collect(range(1, $n))->each(fn () => $this->rawBooking($this->patientWithConditions(uniqid('p').'@test.local'), 'done'));

        $this->rawBooking($patient, 'done');
        $this->rawBooking($patient, 'rejected'); // the newest one decides the place at the front: one more query
        $more(1);
        $studentFew = $count(fn () => $this->asDoctor()->getJson('/api/app/v1/bookings')->assertOk());
        $patientFew = $count(fn () => $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings')->assertOk());
        $more(8);
        foreach (range(1, 5) as $i) {
            $this->rawBooking($patient, 'rejected');
        }
        $this->assertSame($studentFew, $count(fn () => $this->asDoctor()->getJson('/api/app/v1/bookings')->assertOk()));
        $this->assertSame($patientFew, $count(fn () => $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings')->assertOk()));
    }

    public function test_report_rules(): void
    {
        $patient = $this->readyPatient();
        $report = fn (Booking $b, array $body = ['type' => 'student_no_show', 'note' => 'He did not come']) =>
            $this->asPatient($patient)->postJson("/api/app/v1/patient/bookings/{$b->id}/report", $body);

        foreach (['pending', 'rejected', 'cancelled', 'expired'] as $status) {
            $report($this->rawBooking($patient, $status))->assertStatus(409)->assertJsonPath('code', 'invalid_booking_state');
        }

        $accepted = $this->rawBooking($patient, 'accepted');
        $report($accepted)->assertCreated()->assertJsonPath('type', 'student_no_show')->assertJsonPath('status', 'open');
        $report($accepted)->assertStatus(409)->assertJsonPath('code', 'report_already_open');

        // Once an admin closed it, a new report may be filed.
        PatientReport::query()->update(['status' => 'closed']);
        $report($accepted, ['type' => 'other', 'note' => 'Again'])->assertCreated();

        $done = $this->rawBooking($patient, 'done');
        $report($done, ['type' => 'inappropriate_behavior', 'note' => 'Rude'])->assertCreated();
        $report($done, ['type' => 'no_show', 'note' => 'Old type'])->assertStatus(422)->assertJsonPath('field', 'type');
        $report($this->rawBooking($patient, 'done'), ['type' => 'other'])->assertStatus(422)->assertJsonPath('field', 'note');

        $row = PatientReport::where('booking_id', $done->id)->sole();
        $this->assertSame([$patient->id, $this->doctor->id], [$row->patient_id, $row->student_id]);

        // The admin queue reads it.
        $this->actingAsAdmin('support');
        $this->getJson('/api/admin/reports?status=open')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_no_private_data_leaks(): void
    {
        $patient = $this->patientWithConditions();
        $booking = Booking::find($this->book($patient)->json('id'));
        $this->act('accept', $booking);

        $bodies = [
            $this->asPatient($patient)->getJson('/api/app/v1/patient/bookings')->getContent(),
            $this->asPatient($patient)->getJson("/api/app/v1/patient/bookings/{$booking->id}")->getContent(),
            $this->act('complete', $booking)->getContent(),
            $this->asDoctor()->getJson('/api/app/v1/bookings')->getContent(),
        ];
        foreach ($bodies as $body) {
            foreach ([$this->doctor->email, 'UNI-SECRET-77', 'device-secret-9', 'huda.private@test.local', '"email"', 'university_number',
                'device_id', 'password', 'eligibility_status', 'card_visibility'] as $secret) {
                $this->assertStringNotContainsString($secret, $body);
            }
        }
    }
}
