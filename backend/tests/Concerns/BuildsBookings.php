<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Models\Patient;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/** Helpers for the booking tests. Uses BuildsAppData. */
trait BuildsBookings
{
    protected Student $doctor;

    protected Subscription $sub;

    protected Task $task;

    /** A visible doctor with one open task needing $required patients. */
    protected function bookingWorld(int $required = 2, array $studentAttrs = []): void
    {
        $this->doctor = $this->makeStudent(attributes: $studentAttrs + [
            'full_name' => 'Dr Omar', 'phone' => '0999111222', 'email' => 'omar.private.'.strtolower(\Illuminate\Support\Str::random(5)).'@test.local',
            'university_number' => 'UNI-SECRET-77', 'device_id' => 'device-secret-9',
        ]);
        $course = $this->makeCourse($this->doctor->university, '5th', [['Composite filling', 3], ['Root canal', 2]]);
        $this->sub = $this->makeSubscription($this->doctor, $course);
        $this->task = $this->makeTask($this->sub, $course->taskDefinitions[0], ['required_patients' => $required]);
    }

    protected function readyPatient(array $attrs = []): Patient
    {
        return $this->makePatient($attrs + ['medical_profile_completed_at' => now()->subDay()]);
    }

    protected function asPatient(Patient $patient): static
    {
        Sanctum::actingAs($patient, ['*'], 'patient');

        return $this;
    }

    protected function asDoctor(?Student $student = null): static
    {
        Sanctum::actingAs($student ?? $this->doctor, ['*'], 'student');

        return $this;
    }

    protected function book(Patient $patient, ?int $taskId = null, array $headers = []): TestResponse
    {
        $this->asPatient($patient);

        return $this->postJson('/api/app/v1/patient/bookings', ['task_id' => $taskId ?? $this->task->id], $headers);
    }

    /** accept | reject | complete | scancel (student) | pcancel (patient) */
    protected function act(string $action, Booking $booking): TestResponse
    {
        if ($action === 'pcancel') {
            $this->asPatient($booking->patient);

            return $this->postJson("/api/app/v1/patient/bookings/{$booking->id}/cancel", ['reason' => 'Cannot make it']);
        }
        $this->asDoctor(Student::find($booking->student_id));

        return match ($action) {
            'accept' => $this->postJson("/api/app/v1/bookings/{$booking->id}/accept"),
            'reject' => $this->postJson("/api/app/v1/bookings/{$booking->id}/reject", ['reason' => 'Case does not fit the course']),
            'complete' => $this->postJson("/api/app/v1/bookings/{$booking->id}/complete"),
            'scancel' => $this->postJson("/api/app/v1/bookings/{$booking->id}/cancel", ['reason' => 'I cannot attend']),
        };
    }

    /** A booking straight in the database (any status), on $task (default: the world's task). */
    protected function rawBooking(Patient $patient, string $status = 'pending', array $attrs = [], ?Task $task = null): Booking
    {
        $task ??= $this->task;

        return Booking::forceCreate($attrs + [
            'task_id' => $task->id, 'patient_id' => $patient->id, 'student_id' => $task->subscription->student_id,
            'status' => $status, 'expires_at' => now()->addHours(48), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function seatsRemaining(): int
    {
        return $this->task->fresh()->seatsRemaining();
    }
}
