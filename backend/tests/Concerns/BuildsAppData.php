<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Models\Course;
use App\Models\CourseTaskDefinition;
use App\Models\Patient;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\University;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Small builders for the student / patient app tests (each test creates its own data). */
trait BuildsAppData
{
    protected function makeStudent(?University $university = null, array $attributes = []): Student
    {
        $university ??= $this->makeUniversity();
        $n = Str::random(6);

        return Student::forceCreate($attributes + [
            'full_name' => "Student {$n}",
            'university_number' => "UN-{$n}",
            'university_id' => $university->id,
            'academic_year' => '5th',
            'phone' => '09'.random_int(10000000, 99999999),
            'email' => "student-{$n}@test.local",
            'password' => Hash::make('password1'),
            'eligibility_status' => 'verified',
            'device_id' => "device-{$n}",
        ])->refresh();
    }

    /** @param  list<array{0:string,1:int}>  $templates  [task_name, patients_per_task] */
    protected function makeCourse(University $university, string $year = '5th', array $templates = [['Composite filling', 3], ['Root canal', 2]], array $attributes = []): Course
    {
        $course = Course::create($attributes + [
            'university_id' => $university->id,
            'name' => 'Course '.Str::random(5),
            'academic_year' => $year,
            'is_active' => true,
        ]);
        foreach ($templates as [$name, $patients]) {
            $course->taskDefinitions()->create(['task_name' => $name, 'patients_per_task' => $patients]);
        }

        return $course->load('taskDefinitions');
    }

    protected function makeSubscription(Student $student, ?Course $course = null, array $attributes = []): Subscription
    {
        return Subscription::create($attributes + [
            'student_id' => $student->id,
            'course_id' => $course?->id,
            'source' => 'manual',
            'manual_reason' => 'print_error',
            'ticket_ref' => 'T-'.Str::random(4),
            'expires_at' => now()->addDays(90),
            'held' => false,
        ])->refresh();
    }

    protected function makeTask(Subscription $subscription, CourseTaskDefinition $definition, array $attributes = []): Task
    {
        return Task::create($attributes + [
            'subscription_id' => $subscription->id,
            'definition_id' => $definition->id,
            'description' => 'A case description long enough',
            'required_patients' => $definition->patients_per_task,
            'filled_patients' => 0,
            'status' => 'open',
        ])->refresh();
    }

    protected function makePatient(array $attributes = []): Patient
    {
        $n = Str::random(6);

        return Patient::forceCreate($attributes + [
            'full_name' => "Patient {$n}", 'age' => 40, 'gender' => 'female', 'phone' => '0988'.random_int(100000, 999999),
            'email' => "patient-{$n}@test.local", 'password' => Hash::make('password1'), 'city' => 'Damascus',
        ])->refresh();
    }

    protected function makeBooking(Task $task, string $status = 'pending', ?Patient $patient = null): Booking
    {
        $patient ??= $this->makePatient();

        return Booking::create([
            'task_id' => $task->id,
            'patient_id' => $patient->id,
            'student_id' => $task->subscription->student_id,
            'status' => $status,
            'expires_at' => now()->addDay(),
        ]);
    }

    // ---- real image files (type detected from content, like a real upload) -----------------

    protected function realUpload(string $clientName, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $clientName, null, null, true);
    }

    protected function pngBytes(int $w = 60, int $h = 40, ?string $textChunk = null): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 200));
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();

        if ($textChunk !== null) {
            // A tEXt chunk right after IHDR (8-byte signature + 25-byte IHDR chunk).
            $data = "Comment\0".$textChunk;
            $chunk = pack('N', strlen($data)).'tEXt'.$data.pack('N', crc32('tEXt'.$data));
            $png = substr($png, 0, 33).$chunk.substr($png, 33);
        }

        return $png;
    }

    /**
     * A JPEG with an EXIF block: camera make, orientation and a GPS position.
     * Left half red, right half blue, so a rotation is visible in the pixels.
     */
    protected function jpegWithExif(int $w = 400, int $h = 200, int $orientation = 1, string $make = 'SecretPhone X'): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefilledrectangle($img, 0, 0, intdiv($w, 2) - 1, $h - 1, imagecolorallocate($img, 255, 0, 0));
        imagefilledrectangle($img, intdiv($w, 2), 0, $w - 1, $h - 1, imagecolorallocate($img, 0, 0, 255));
        ob_start();
        imagejpeg($img, null, 90);
        $jpeg = (string) ob_get_clean();

        $make .= "\0";
        if (strlen($make) % 2) {
            $make .= "\0";
        }
        $makeOffset = 8 + 2 + 12 * 3 + 4;
        $gpsOffset = $makeOffset + strlen($make);
        $latOffset = $gpsOffset + 2 + 12 * 2 + 4;

        $tiff = 'II'.pack('v', 42).pack('V', 8)
            .pack('v', 3)
            .pack('vvVV', 0x010F, 2, strlen($make), $makeOffset)          // Make
            .pack('vvV', 0x0112, 3, 1).pack('vv', $orientation, 0)       // Orientation
            .pack('vvVV', 0x8825, 4, 1, $gpsOffset)                       // GPS IFD pointer
            .pack('V', 0)
            .$make
            .pack('v', 2)
            .pack('vvV', 0x0001, 2, 2)."N\0\0\0"                          // GPSLatitudeRef
            .pack('vvVV', 0x0002, 5, 3, $latOffset)                       // GPSLatitude
            .pack('V', 0)
            .pack('V6', 33, 1, 30, 1, 0, 1);

        $app1 = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }
}
