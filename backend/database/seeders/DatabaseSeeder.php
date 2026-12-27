<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\ActivationAttempt;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\Course;
use App\Models\FraudAlert;
use App\Models\MedicalCondition;
use App\Models\Patient;
use App\Models\PatientReport;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\Term;
use App\Models\University;
use App\Models\VerificationRequest;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * local:  demo accounts (fixed, well-known passwords) and demo data.
     * others: reference data (medical conditions) and, at most, one first super
     *         admin taken from ADMIN_EMAIL / ADMIN_PASSWORD / ADMIN_NAME.
     */
    public function run(): void
    {
        // Reference data in every environment (the migration inserts the same two rows).
        $this->seedAcademicYears();

        if (app()->environment('local')) {
            $this->seedLocal();

            return;
        }

        $this->seedMedicalConditions();
        $this->seedFirstSuperAdmin();
    }

    private function seedAcademicYears(): void
    {
        foreach ([['4th', 'السنة الرابعة', 4], ['5th', 'السنة الخامسة', 5]] as [$code, $name, $order]) {
            AcademicYear::firstOrCreate(['code' => $code], ['name_ar' => $name, 'sort_order' => $order, 'is_active' => true]);
        }
    }

    private function seedFirstSuperAdmin(): void
    {
        $email = trim((string) config('seed.first_admin.email'));
        $password = (string) config('seed.first_admin.password');
        $name = trim((string) config('seed.first_admin.name')) ?: 'Super Admin';
        $min = (int) config('seed.min_password_length');

        if ($email === '' || $password === '') {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD not set: no admin created.');

            return;
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->command?->warn('ADMIN_EMAIL is not a valid email address: no admin created.');

            return;
        }
        if (mb_strlen($password) < $min) {
            $this->command?->warn("ADMIN_PASSWORD must be at least {$min} characters: no admin created.");

            return;
        }
        if (Admin::where('role', 'super_admin')->exists()) {
            $this->command?->info('A super admin already exists: nothing to do.');

            return;
        }
        if (Admin::where('email', $email)->exists()) {
            $this->command?->warn("An admin with {$email} already exists (not a super admin): no admin created.");

            return;
        }

        Admin::create([
            'full_name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'super_admin',
        ]);

        $this->command?->info("First super admin {$email} created.");
    }

    private function seedMedicalConditions(): void
    {
        foreach (['السكري', 'الضغط', 'أمراض القلب', 'الحساسية'] as $name) {
            MedicalCondition::firstOrCreate(['name' => $name]);
        }
    }

    /** Local development only: well-known demo accounts and demo data. */
    private function seedLocal(): void
    {
        Admin::firstOrCreate(
            ['email' => 'admin@dental.com'],
            [
                'full_name' => 'Super Admin',
                'password' => Hash::make('admin12345'),
                'role' => 'super_admin',
            ]
        );

        $universities = [
            ['name' => 'جامعة دمشق', 'city' => 'دمشق', 'prefix' => 'DM'],
            ['name' => 'جامعة حلب', 'city' => 'حلب', 'prefix' => 'AL'],
            ['name' => 'جامعة حمص', 'city' => 'حمص', 'prefix' => 'HM'],
        ];

        foreach ($universities as $university) {
            University::firstOrCreate(['prefix' => $university['prefix']], $university);
        }

        // A running term, so the free course works in the demo.
        if (! Term::query()->exists()) {
            Term::create(['name_ar' => 'الفصل الحالي', 'starts_on' => now()->subDays(30)->toDateString(), 'ends_on' => now()->addDays(120)->toDateString()]);
        }

        $this->seedMedicalConditions();
        $this->seedDevData();
    }

    /**
     * Local-only data so the admin flows can be tried right after migrate:fresh --seed.
     */
    private function seedDevData(): void
    {
        foreach ([
            ['email' => 'auditor@dental.com', 'full_name' => 'Auditor', 'role' => 'auditor'],
            ['email' => 'support@dental.com', 'full_name' => 'Support Agent', 'role' => 'support'],
        ] as $admin) {
            Admin::firstOrCreate(
                ['email' => $admin['email']],
                $admin + ['password' => Hash::make('admin12345')]
            );
        }

        $university = University::where('prefix', 'DM')->first();

        $course = $university->courses()->firstOrCreate(
            ['name' => 'مداواة الأسنان', 'academic_year_id' => AcademicYear::idFor('5th')],
            ['description' => 'Restorative dentistry clinic']
        );

        foreach ([
            ['task_name' => 'حشوة كومبوزيت', 'patients_per_task' => 3],
            ['task_name' => 'معالجة لبية', 'patients_per_task' => 2],
            ['task_name' => 'تقليح', 'patients_per_task' => 4],
        ] as $task) {
            $course->taskDefinitions()->firstOrCreate(['task_name' => $task['task_name']], $task);
        }

        $university->cardTiers()->firstOrCreate(
            ['name' => 'مقرر واحد'],
            ['course_count' => 1, 'price' => 50000, 'office_commission' => 5000, 'validity_days' => $university->default_validity_days]
        );

        $university->offices()->firstOrCreate(
            ['name' => 'مكتبة الجامعة'],
            ['deal_type' => 'consignment']
        );

        // More courses: a second 5th-year course to pick, and a 4th-year one (not available to 5th-year students).
        $prosth = $university->courses()->firstOrCreate(
            ['name' => 'تعويضات ثابتة', 'academic_year_id' => AcademicYear::idFor('5th')],
            ['description' => 'Fixed prosthodontics']
        );
        foreach ([['task_name' => 'تاج خزفي', 'patients_per_task' => 2], ['task_name' => 'جسر ثابت', 'patients_per_task' => 1]] as $task) {
            $prosth->taskDefinitions()->firstOrCreate(['task_name' => $task['task_name']], $task);
        }
        $surgery = $university->courses()->firstOrCreate(
            ['name' => 'جراحة الفم', 'academic_year_id' => AcademicYear::idFor('4th')],
            ['description' => 'Oral surgery']
        );
        $surgery->taskDefinitions()->firstOrCreate(['task_name' => 'قلع بسيط'], ['patients_per_task' => 3]);

        $this->seedPendingVerification($university);
        $this->seedPatientWithReport($university, $course);
        $this->seedMonitoringData();
        $this->seedDirectoryCases($course);
        $this->seedBookings();
    }

    /**
     * Bookings in every status (docs/booking_rules.md). Patients' password: patient12345.
     *   patient@dental.com       Huda  accepted on Omar's task (+ open report)       [seedPatientWithReport]
     *   patient.sami@dental.com  Sami  accepted on Yara's only seat (Yara now full); history: done,
     *                                  rejected, cancelled by the student, expired
     *   patient.waiting@...      Ward  pending on Layla's task 1, 47 h left
     *   patient.mona@...         Mona  pending on Layla's task 2, about to expire (10 min)
     *   patient.cancels@...      Rana  2 of her own cancellations this month, no active booking
     *                                  (one more cancellation blocks her until the 1st of next month)
     */
    private function seedBookings(): void
    {
        if (Patient::where('email', 'patient.sami@dental.com')->exists()) {
            return;
        }

        $patient = fn (string $key, string $name, int $age, string $gender) => tap(Patient::create([
            'full_name' => $name, 'age' => $age, 'gender' => $gender, 'phone' => '09880'.str_pad((string) (crc32($key) % 100000), 5, '0'),
            'email' => "patient.{$key}@dental.com", 'password' => Hash::make('patient12345'), 'city' => 'دمشق',
            'medical_profile_completed_at' => now()->subDays(5),
        ]), fn (Patient $p) => $p->medicalConditions()->sync(MedicalCondition::orderBy('id')->limit(1)->pluck('id')));

        $sami = $patient('sami', 'Sami Nasser', 52, 'male');
        $ward = $patient('waiting', 'Ward Halabi', 23, 'female');
        $mona = $patient('mona', 'Mona Aziz', 37, 'female');
        $rana = $patient('cancels', 'Rana Kassab', 30, 'female');

        $taskOf = fn (string $email, int $index = 0) => Task::whereHas('subscription.student', fn ($q) => $q->where('email', $email))->orderBy('id')->skip($index)->firstOrFail();
        $omarTask = $taskOf('omar.student@dental.com');
        $laylaTask1 = $taskOf('doctor.visible@dental.com');
        $laylaTask2 = $taskOf('doctor.visible@dental.com', 1);
        $yaraTask = $taskOf('doctor.full@dental.com');

        $book = function (Task $task, Patient $p, string $status, array $extra = []) {
            $created = $extra['created_at'] ?? now()->subDays(3);

            return Booking::forceCreate($extra + [
                'task_id' => $task->id, 'patient_id' => $p->id, 'student_id' => $task->subscription->student_id,
                'status' => $status, 'expires_at' => $created->copy()->addHours((int) config('booking.pending_expiry_hours')),
                'created_at' => $created, 'updated_at' => now(),
            ]);
        };

        // Same calendar month (booking.business_timezone), however early in the month we seed.
        $monthStart = app(\App\Services\Booking\PatientCancellations::class)->currentMonth()[0];
        $thisMonth = fn (int $minutesAgo) => now()->subMinutes($minutesAgo)->max($monthStart);

        $book($yaraTask, $sami, 'accepted', ['responded_at' => now()->subHours(5), 'created_at' => now()->subHours(6)]);
        $book($laylaTask1, $sami, 'done', ['responded_at' => now()->subDays(9), 'created_at' => now()->subDays(10)]);
        $book($omarTask, $sami, 'rejected', ['rejection_reason' => 'الحالة لا تناسب متطلبات المقرر', 'responded_at' => now()->subDays(19), 'created_at' => now()->subDays(20)]);
        $book($laylaTask2, $sami, 'cancelled', ['cancelled_by' => 'student', 'cancelled_at' => now()->subDays(14), 'cancellation_reason' => 'اعتذار الطالب عن الموعد', 'responded_at' => now()->subDays(15), 'created_at' => now()->subDays(16)]);
        $book($omarTask, $sami, 'expired', ['created_at' => now()->subDays(30)]);

        $book($laylaTask1, $ward, 'pending', ['created_at' => now()->subHour()]);
        $book($laylaTask2, $mona, 'pending', ['created_at' => now()->subHours(48)->addMinutes(10)]); // 10 minutes left

        foreach ([[$omarTask, 30], [$laylaTask1, 20]] as [$task, $minutesAgo]) {
            $book($task, $rana, 'cancelled', ['cancelled_by' => 'patient', 'cancelled_at' => $thisMonth($minutesAgo),
                'cancellation_reason' => 'ظرف طارئ', 'created_at' => now()->subMinutes($minutesAgo + 60)]);
        }

        // Task status, filled_patients and course completion follow the bookings.
        foreach (Task::with('subscription')->get() as $task) {
            $task->syncStatus();
            app(\App\Services\Booking\CourseProgressService::class)->sync($task->subscription);
        }
    }

    /**
     * One student per patient-directory visibility case (see DoctorDirectoryService):
     *   doctor.visible@  Aleppo, 2 open tasks with placeholder photos      -> visible
     *   doctor.expired@  subscription expired                              -> hidden
     *   doctor.hidden@   card_visibility = false                           -> hidden
     *   doctor.unverified@ eligibility pending                             -> hidden
     *   doctor.full@     only task has every seat taken (pending booking)  -> hidden
     * (omar.student@ from seedPatientWithReport is visible too.) Password: student12345.
     */
    private function seedDirectoryCases(Course $damascusCourse): void
    {
        if (Student::where('email', 'doctor.visible@dental.com')->exists()) {
            return;
        }

        // A fresh database has no tasks: drop photos left on disk by an earlier seed.
        if (Task::whereHas('images')->doesntExist()) {
            Storage::disk(config('tasks.images.disk'))->deleteDirectory('tasks');
        }

        $aleppo = University::where('prefix', 'AL')->first();
        $aleppoCourse = $aleppo->courses()->firstOrCreate(
            ['name' => 'مداواة الأسنان', 'academic_year_id' => AcademicYear::idFor('5th')],
            ['description' => 'Restorative dentistry clinic']
        );
        foreach ([['task_name' => 'حشوة كومبوزيت', 'patients_per_task' => 3], ['task_name' => 'تقليح', 'patients_per_task' => 4]] as $task) {
            $aleppoCourse->taskDefinitions()->firstOrCreate(['task_name' => $task['task_name']], $task);
        }

        $make = function (string $key, string $name, University $university, array $student = [], array $subscription = []) {
            $s = Student::create($student + [
                'full_name' => $name,
                'university_number' => '2020-'.strtoupper($key),
                'university_id' => $university->id,
                'academic_year' => '5th',
                'phone' => '09990'.str_pad((string) crc32($key) % 100000, 5, '0'),
                'email' => "doctor.{$key}@dental.com",
                'password' => Hash::make('student12345'),
                'eligibility_status' => 'verified',
            ]);

            return Subscription::create($subscription + [
                'student_id' => $s->id, 'source' => Subscription::SOURCE_MANUAL, 'manual_reason' => 'print_error',
                'ticket_ref' => 'SEED-'.strtoupper($key), 'expires_at' => now()->addDays(120),
            ]);
        };
        $task = fn (Subscription $sub, int $index, string $description, ?int $required = null) => Task::create([
            'subscription_id' => $sub->id,
            'definition_id' => $sub->course->taskDefinitions()->orderBy('id')->skip($index)->value('id'),
            'description' => $description,
            'required_patients' => $required ?? $sub->course->taskDefinitions()->orderBy('id')->skip($index)->value('patients_per_task'),
        ]);

        $visible = $make('visible', 'Layla Darwish', $aleppo, subscription: ['course_id' => $aleppoCourse->id]);
        foreach ([[0, 'حشوة صنف ثاني على رحى سفلية', '#2563eb'], [1, 'تقليح وتنظيف كامل للفكين', '#16a34a']] as [$i, $description, $color]) {
            $t = $task($visible, $i, $description);
            foreach ([1, 2] as $n) {
                $path = 'tasks/'.Str::uuid().'.png';
                Storage::disk(config('tasks.images.disk'))->put($path, $this->placeholderTaskImage("TASK {$t->id} - PHOTO {$n}", $color));
                $t->images()->create(['path' => $path]);
            }
        }

        $expired = $make('expired', 'Rami Expired', $aleppo, subscription: ['course_id' => $aleppoCourse->id, 'expires_at' => now()->subDays(3)]);
        $task($expired, 0, 'حالة على رصيد منتهي الصلاحية');

        $hidden = $make('hidden', 'Nour Hidden', $damascusCourse->university, ['card_visibility' => false], ['course_id' => $damascusCourse->id]);
        $task($hidden, 0, 'حالة لطالب بطاقته مخفية');

        $unverified = $make('unverified', 'Khaled Unverified', $damascusCourse->university, ['eligibility_status' => 'pending'], ['course_id' => $damascusCourse->id]);
        $task($unverified, 0, 'حالة لطالب غير موثق');

        $full = $make('full', 'Yara Full', $damascusCourse->university, subscription: ['course_id' => $damascusCourse->id]);
        $fullTask = $task($full, 1, 'معالجة لبية - جميع المقاعد محجوزة', 1);
        // Its only seat is taken by an accepted booking (seedBookings).
    }

    private function placeholderTaskImage(string $label, string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        $img = imagecreatetruecolor(800, 600);
        imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
        $white = imagecolorallocate($img, 255, 255, 255);
        imagestring($img, 5, 40, 40, 'SAMPLE TASK PHOTO - DEV ONLY', $white);
        imagestring($img, 5, 40, 80, $label, $white);
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /**
     * Activation log and fraud alerts as the real activation service writes them
     * (App\Services\App\CardActivationService, config/activation.php): same failure codes,
     * alert types, subjects, auto actions and meta. Failed attempts only: a successful one
     * needs a real generated card.
     *
     *   Omar (verified): 5 wrong codes in 5 minutes on one device -> counted CODE_INVALID,
     *   repeated_failures at the 3rd, student + device frozen for 15 minutes at the 5th,
     *   then one RATE_LIMITED try during the freeze (logged, not counted). The freeze is over.
     *   Sara (pending verification): NOT_VERIFIED, not counted, no alert.
     */
    private function seedMonitoringData(): void
    {
        if (ActivationAttempt::exists()) {
            return;
        }

        $omar = Student::where('email', 'omar.student@dental.com')->first();
        $sara = Student::where('email', 'student@dental.com')->first();
        $window = (int) config('activation.window_minutes');
        $freeze = (int) config('activation.freeze_minutes');

        foreach ([
            [$omar, 'DM-000999', 'qr', 'CODE_INVALID', true, 'device-omar-1', 'android', 50],
            [$omar, 'DM-000999', 'manual', 'CODE_INVALID', true, 'device-omar-1', 'android', 49],
            [$omar, 'DM-000998', 'manual', 'CODE_INVALID', true, 'device-omar-1', 'android', 48],
            [$omar, 'DM-000998', 'manual', 'CODE_INVALID', true, 'device-omar-1', 'android', 47],
            [$omar, 'DM-000997', 'qr', 'CODE_INVALID', true, 'device-omar-1', 'android', 46],
            [$omar, 'DM-000997', 'qr', 'RATE_LIMITED', false, 'device-omar-1', 'android', 40],
            [$sara, 'DM-000123', 'qr', 'NOT_VERIFIED', false, 'device-sara-1', 'ios', 30],
            [$sara, 'DM-000123', 'manual', 'NOT_VERIFIED', false, 'device-sara-1', 'ios', 29],
        ] as [$student, $serial, $method, $failure, $counted, $device, $platform, $minutesAgo]) {
            ActivationAttempt::forceCreate([
                'student_id' => $student->id, 'card_id' => null, 'serial_input' => $serial, 'method' => $method,
                'success' => false, 'failure_code' => $failure, 'counted' => $counted, 'device_id' => $device,
                'platform' => $platform, 'ip' => '127.0.0.1',
                'created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo),
            ]);
        }

        $frozenUntil = now()->subMinutes(46)->addMinutes($freeze);
        $omar->forceFill(['failed_attempts' => 5, 'frozen_until' => $frozenUntil])->save();

        $alert = fn (array $row, int $minutesAgo) => FraudAlert::forceCreate($row + [
            'created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo),
        ]);
        $alert(['type' => 'repeated_failures', 'subject' => "student:{$omar->id}", 'student_id' => $omar->id, 'severity' => 'medium',
            'details' => "Student #{$omar->id} has 3 failed card activations in the last {$window} minutes.",
            'meta' => ['failures' => 3, 'window_minutes' => $window], 'auto_action' => null], 48);
        $alert(['type' => 'device_frozen', 'subject' => "student:{$omar->id}", 'student_id' => $omar->id, 'severity' => 'high',
            'details' => "Student #{$omar->id} frozen until {$frozenUntil->toDateTimeString()} after 5 failed activations.",
            'meta' => ['failures' => 5, 'frozen_until' => $frozenUntil->toIso8601String()], 'auto_action' => 'frozen_15m'], 46);
        $alert(['type' => 'device_frozen', 'subject' => 'device:device-omar-1', 'student_id' => $omar->id, 'severity' => 'high',
            'details' => "Device device-omar-1 frozen until {$frozenUntil->toDateTimeString()} after 5 failed activations.",
            'meta' => ['failures' => 5, 'frozen_until' => $frozenUntil->toIso8601String()], 'auto_action' => 'frozen_15m'], 46);
    }

    /**
     * A verified student with a (manual) subscription and one task, a patient with
     * medical conditions, a pending booking between them, and an open report.
     */
    private function seedPatientWithReport(University $university, Course $course): void
    {
        $student = Student::firstOrCreate(
            ['email' => 'omar.student@dental.com'],
            [
                'full_name' => 'Omar Khatib',
                'university_number' => '2020-05-0042',
                'university_id' => $university->id,
                'academic_year' => '5th',
                'phone' => '0999000222',
                'password' => Hash::make('student12345'),
                'eligibility_status' => 'verified',
            ]
        );

        $subscription = Subscription::firstOrCreate(
            ['student_id' => $student->id, 'course_id' => $course->id],
            ['source' => Subscription::SOURCE_MANUAL, 'manual_reason' => 'print_error', 'ticket_ref' => 'SEED-1', 'expires_at' => now()->addDays(180)]
        );

        $definition = $course->taskDefinitions()->first();
        $task = Task::firstOrCreate(
            ['subscription_id' => $subscription->id, 'definition_id' => $definition->id],
            ['description' => 'Class II composite, lower molar', 'required_patients' => $definition->patients_per_task]
        );

        $patient = Patient::firstOrCreate(
            ['email' => 'patient@dental.com'],
            [
                'full_name' => 'Huda Saleh', 'age' => 46, 'gender' => 'female', 'phone' => '0988000333',
                'password' => Hash::make('patient12345'), 'city' => 'دمشق',
                'other_conditions_note' => 'Allergic to penicillin',
                'medical_profile_completed_at' => now()->subDays(10),
            ]
        );
        $patient->medicalConditions()->syncWithoutDetaching(
            MedicalCondition::whereIn('name', ['السكري', 'الحساسية'])->pluck('id')
        );

        $booking = Booking::firstOrCreate(
            ['task_id' => $task->id, 'patient_id' => $patient->id],
            // Accepted (a patient may only report an accepted or done booking).
            ['student_id' => $student->id, 'status' => 'accepted', 'expires_at' => now()->addDay(), 'responded_at' => now()->subHours(20), 'created_at' => now()->subDay()]
        );

        PatientReport::firstOrCreate(
            ['booking_id' => $booking->id],
            [
                'patient_id' => $patient->id, 'student_id' => $student->id, 'type' => 'student_no_show',
                'note' => 'The student did not come to the appointment and did not answer calls.', 'status' => 'open',
            ]
        );
    }

    /**
     * One student waiting for verification, with a placeholder ID image on the
     * private `documents` disk (the real upload flow is part of the student app).
     */
    private function seedPendingVerification(University $university): void
    {
        $student = Student::firstOrCreate(
            ['email' => 'student@dental.com'],
            [
                'full_name' => 'Sara Haddad',
                'university_number' => '2021-05-1234',
                'university_id' => $university->id,
                'academic_year' => '5th',
                'phone' => '0999000111',
                'password' => Hash::make('student12345'),
                'eligibility_status' => 'pending',
            ]
        );

        $path = "verifications/student-{$student->id}-id.png";
        Storage::disk(config('verifications.document_disk'))->put($path, $this->placeholderIdImage($student));

        VerificationRequest::firstOrCreate(
            ['student_id' => $student->id, 'decision' => null],
            ['document_type' => 'university_card', 'document_path' => $path, 'submitted_at' => now()->subHours(3)]
        );
    }

    private function placeholderIdImage(Student $student): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        }

        $img = imagecreatetruecolor(600, 360);
        imagefill($img, 0, 0, imagecolorallocate($img, 236, 240, 245));
        $ink = imagecolorallocate($img, 30, 41, 59);
        imagerectangle($img, 10, 10, 589, 349, $ink);
        imagestring($img, 5, 30, 30, 'SAMPLE STUDENT ID - DEV ONLY', $ink);
        imagestring($img, 4, 30, 110, 'Name: '.$student->full_name, $ink);
        imagestring($img, 4, 30, 150, 'University no.: '.$student->university_number, $ink);
        imagestring($img, 4, 30, 190, 'Year: '.$student->academic_year, $ink);
        imagestring($img, 4, 30, 230, 'University id: '.$student->university_id, $ink);

        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }
}
