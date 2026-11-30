<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Models\Course;
use App\Models\CourseTaskDefinition;
use App\Models\Patient;
use App\Models\PatientReport;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\University;

/** Students, subscriptions, patients, bookings and reports for Phase 5/6 tests. */
trait BuildsPeople
{
    protected function student(University $university, array $attributes = []): Student
    {
        static $n = 0;
        $n++;

        return Student::forceCreate($attributes + [
            'full_name' => "Student {$n}", 'university_number' => "UN-{$n}", 'university_id' => $university->id,
            'academic_year' => '5th', 'phone' => "09990{$n}", 'email' => "st{$n}@test.local",
            'password' => bcrypt('secret-password'), 'eligibility_status' => 'verified',
        ])->refresh();
    }

    protected function course(University $university, array $attributes = []): Course
    {
        static $n = 0;
        $n++;

        $course = Course::create($attributes + ['university_id' => $university->id, 'name' => "Course {$n}", 'academic_year' => '5th']);
        CourseTaskDefinition::create(['course_id' => $course->id, 'task_name' => "Task {$n}", 'patients_per_task' => 2]);

        return $course->refresh();
    }

    protected function subscription(Student $student, Course $course, array $attributes = []): Subscription
    {
        return Subscription::create($attributes + [
            'student_id' => $student->id, 'course_id' => $course->id, 'source' => 'manual',
            'manual_reason' => 'print_error', 'ticket_ref' => 'T-1', 'expires_at' => now()->addDays(100),
        ]);
    }

    protected function patient(array $attributes = []): Patient
    {
        static $n = 0;
        $n++;

        return Patient::forceCreate($attributes + [
            'full_name' => "Patient {$n}", 'age' => 40, 'gender' => 'female', 'phone' => "09880{$n}",
            'email' => "pt{$n}@test.local", 'password' => bcrypt('secret-password'), 'city' => 'Damascus',
        ])->refresh();
    }

    protected function booking(Student $student, Patient $patient, array $attributes = []): Booking
    {
        $subscription = $student->subscriptions()->first()
            ?? $this->subscription($student, $this->course($student->university));
        $definition = CourseTaskDefinition::where('course_id', $subscription->course_id)->first();
        $task = Task::firstOrCreate(
            ['subscription_id' => $subscription->id, 'definition_id' => $definition->id],
            ['description' => 'Task', 'required_patients' => 2]
        );

        return Booking::create($attributes + [
            'task_id' => $task->id, 'patient_id' => $patient->id, 'student_id' => $student->id,
            'status' => 'pending', 'expires_at' => now()->addDay(),
        ]);
    }

    protected function report(Booking $booking, array $attributes = []): PatientReport
    {
        return PatientReport::create($attributes + [
            'booking_id' => $booking->id, 'patient_id' => $booking->patient_id, 'student_id' => $booking->student_id,
            'type' => 'student_no_show', 'note' => 'Did not show up', 'status' => 'open',
        ]);
    }
}
