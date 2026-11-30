<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\Booking;
use App\Models\Patient;
use App\Models\PatientReport;
use App\Models\Student;
use App\Models\Task;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

/** Privileged fields sent to endpoints that don't own them are ignored. */
class MassAssignmentTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    private const STUDENT_FIELDS = [
        'eligibility_status' => 'verified', 'rejection_reason' => 'x', 'card_visibility' => false, 'failed_attempts' => 99,
        'frozen_until' => '2030-01-01 00:00:00', 'device_id' => 'evil-device', 'id' => 999, 'created_at' => '2000-01-01',
    ];

    public function test_student_registration_ignores_status_fields(): void
    {
        $university = $this->makeUniversity();
        $this->postJson('/api/student/register', self::STUDENT_FIELDS + [
            'full_name' => 'Sara', 'university_number' => '1', 'university_id' => $university->id, 'academic_year' => '5th',
            'phone' => '0999', 'email' => 'sara@test.local', 'password' => 'password1',
        ])->assertCreated()->assertJsonPath('student.eligibility_status', 'pending');

        $s = Student::sole();
        $this->assertSame(['pending', null, true, 0, null, null], [$s->eligibility_status, $s->rejection_reason, $s->card_visibility, $s->failed_attempts, $s->frozen_until, $s->device_id]);
        $this->assertNotSame(999, $s->id);
    }

    public function test_patient_registration_and_profile_ignore_privileged_fields(): void
    {
        $privileged = ['booking_blocked_until' => '2030-01-01 00:00:00', 'medical_profile_completed_at' => '2020-01-01 00:00:00', 'password' => 'x'];
        $this->postJson('/api/patient/register', array_merge($privileged, ['password' => 'password1']) + [
            'full_name' => 'Huda', 'age' => 40, 'gender' => 'female', 'phone' => '0988', 'email' => 'huda@test.local', 'city' => 'Homs',
        ])->assertCreated();
        $p = Patient::sole();
        $this->assertNull($p->booking_blocked_until);
        $this->assertNull($p->medical_profile_completed_at);

        Sanctum::actingAs($p, ['*'], 'patient');
        $this->putJson('/api/app/v1/patient/profile', [
            'full_name' => 'Huda', 'age' => 40, 'gender' => 'female', 'phone' => '0988', 'city' => 'Homs', 'condition_ids' => [],
            'booking_blocked_until' => '2030-01-01 00:00:00', 'email' => 'evil@test.local', 'password' => 'newpassword1',
        ])->assertOk();
        $p->refresh();
        $this->assertNull($p->booking_blocked_until);
        $this->assertSame('huda@test.local', $p->email);
    }

    public function test_task_and_booking_endpoints_ignore_state_fields(): void
    {
        $this->bookingWorld(3);
        $this->asDoctor();
        $id = $this->postJson("/api/app/v1/subscriptions/{$this->sub->id}/tasks", [
            'definition_id' => $this->sub->course->taskDefinitions[1]->id, 'description' => 'A new case to treat', 'required_patients' => 1,
            'status' => 'closed', 'filled_patients' => 9, 'subscription_id' => 999,
        ])->assertCreated()->json('id');
        $task = Task::find($id);
        $this->assertSame(['open', 0, $this->sub->id], [$task->status, $task->filled_patients, $task->subscription_id]);

        $this->patchJson("/api/app/v1/tasks/{$id}", ['description' => 'Updated case text', 'status' => 'closed', 'filled_patients' => 5, 'definition_id' => 1])->assertOk();
        $this->assertSame(['open', 0], [$task->fresh()->status, $task->fresh()->filled_patients]);

        $patient = $this->readyPatient();
        $bookingId = $this->book($patient, $id)->assertCreated()->json('id');
        $b = Booking::find($bookingId);
        $this->asPatient($patient)->postJson('/api/app/v1/patient/bookings', ['task_id' => $id, 'status' => 'accepted'])->assertStatus(409);
        $this->assertSame('pending', $b->status);

        $this->asPatient($patient)->postJson("/api/app/v1/patient/bookings/{$bookingId}/cancel", ['reason' => 'Changed plans', 'cancelled_by' => 'student', 'status' => 'done'])->assertOk();
        $this->assertSame(['cancelled', 'patient'], [$b->fresh()->status, $b->fresh()->cancelled_by]);

        $done = $this->rawBooking($patient, 'done');
        $this->asPatient($patient)->postJson("/api/app/v1/patient/bookings/{$done->id}/report", ['type' => 'other', 'note' => 'Note here', 'status' => 'closed', 'student_id' => 999])->assertCreated();
        $this->assertSame(['open', $this->doctor->id], [PatientReport::sole()->status, PatientReport::sole()->student_id]);
    }

    public function test_admin_user_endpoints_ignore_fields_they_dont_own(): void
    {
        $this->actingAsAdmin();
        $id = $this->postJson('/api/admin/admins', [
            'full_name' => 'New', 'email' => 'new@test.local', 'role' => 'support', 'password' => 'a-long-password-1',
            'is_active' => false, 'mfa_enabled' => true, 'last_login_at' => '2020-01-01',
        ])->assertCreated()->json('id');
        $a = Admin::find($id);
        $this->assertSame([true, false, null], [$a->is_active, $a->mfa_enabled, $a->last_login_at]);

        $this->patchJson("/api/admin/admins/{$id}", ['full_name' => 'Renamed', 'email' => 'evil@test.local', 'password' => 'x', 'mfa_enabled' => true])->assertOk();
        $a->refresh();
        $this->assertSame(['Renamed', 'new@test.local', false], [$a->full_name, $a->email, $a->mfa_enabled]);
    }

    public function test_university_counters_are_not_writable(): void
    {
        $this->actingAsAdmin();
        $id = $this->postJson('/api/admin/universities', ['name' => 'U', 'city' => 'C', 'prefix' => 'QQ', 'prefix_locked' => true, 'next_serial' => 500])->assertCreated()->json('id');
        $this->patchJson("/api/admin/universities/{$id}", ['next_serial' => 9000, 'prefix_locked' => true])->assertOk();

        $u = University::find($id);
        $this->assertSame([false, 1], [(bool) $u->prefix_locked, (int) $u->next_serial]);
    }
}
