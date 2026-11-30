<?php

namespace Tests\Feature\Security;

use App\Models\Booking;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

/** Findings of the business-logic review (docs/security_review.md, section 11). */
class BusinessLogicAbuseTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    public function test_a_student_cannot_accept_new_patients_on_an_expired_or_held_credit(): void
    {
        $this->bookingWorld(3);
        $pending = $this->rawBooking($this->readyPatient(), 'pending');
        $accepted = $this->rawBooking($this->readyPatient(), 'accepted');

        foreach ([['held' => true], ['held' => false, 'expires_at' => now()->subMinute()]] as $state) {
            $this->sub->update($state);
            $this->act('accept', $pending)->assertStatus(409)->assertJsonPath('code', 'subscription_not_usable');
            $this->assertSame('pending', $pending->fresh()->status);
        }

        // Already-confirmed patients are still treated: completing stays possible.
        $this->act('complete', $accepted)->assertOk()->assertJsonPath('status', 'done');
    }

    public function test_a_university_in_use_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $used = $this->makeUniversity();
        $this->makeCourse($used);
        $empty = $this->makeUniversity();

        $this->deleteJson("/api/admin/universities/{$used->id}")->assertStatus(409)->assertJsonPath('code', 'university_in_use');
        $this->assertTrue(University::whereKey($used->id)->exists());
        $this->deleteJson("/api/admin/universities/{$empty->id}")->assertOk();
    }

    public function test_money_fields_are_bounded(): void
    {
        $this->actingAsAdmin();
        $u = $this->makeUniversity();
        $max = config('finance.max_amount');

        $this->postJson("/api/admin/universities/{$u->id}/tiers", ['name' => 'T', 'course_count' => 1, 'price' => $max + 1, 'office_commission' => 0])
            ->assertStatus(422)->assertJsonPath('field', 'price');
        $this->postJson("/api/admin/universities/{$u->id}/tiers", ['name' => 'T', 'course_count' => 1, 'price' => 1000, 'office_commission' => -1])
            ->assertStatus(422)->assertJsonPath('field', 'office_commission');
    }

    public function test_a_replayed_booking_request_never_creates_a_second_booking_after_a_cancel(): void
    {
        $this->bookingWorld(3);
        $patient = $this->readyPatient();
        $id = $this->book($patient, headers: ['Idempotency-Key' => 'abuse-replay-001'])->assertCreated()->json('id');
        $this->act('pcancel', Booking::find($id))->assertOk();

        // Same key again: the stored answer is replayed; nothing is booked.
        $this->book($patient, headers: ['Idempotency-Key' => 'abuse-replay-001'])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, Booking::count());
    }

    public function test_tokens_of_one_guard_never_reach_another_users_table(): void
    {
        // Same numeric id in two tables: a patient token must not act as student #1.
        $student = $this->makeStudent();
        $patient = $this->makePatient();
        $this->assertSame($student->id, $patient->id);
        $token = app(\App\Services\Auth\TokenIssuer::class)->issue($patient, 't');

        $this->withToken($token)->getJson('/api/student/me')->assertStatus(401);
        $this->withToken($token)->getJson('/api/app/v1/subscriptions')->assertStatus(401);
    }
}
