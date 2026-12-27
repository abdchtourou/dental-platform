<?php

namespace Tests\Feature\Security;

use App\Models\Booking;
use App\Models\TaskImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBookings;
use Tests\TestCase;

/**
 * IDOR: every student / patient route with an id answers 404 when the record belongs
 * to someone else, and changes nothing. The route list is read from the router: a new
 * app route with an id fails this test until it is added to CASES (or EXCLUDED).
 */
class IdorTest extends TestCase
{
    use BuildsAppData, BuildsBookings, RefreshDatabase;

    /** "METHOD uri" => [guard, body]. Ids are filled from the owner's records. */
    private const CASES = [
        'GET api/app/v1/subscriptions/{subscription}' => ['student', []],
        'POST api/app/v1/subscriptions/{subscription}/course' => ['student', ['course_id' => 'COURSE']],
        'POST api/app/v1/subscriptions/{subscription}/tasks' => ['student', ['definition_id' => 'DEF2', 'description' => 'Trying to add to someone else', 'required_patients' => 1]],
        'PATCH api/app/v1/tasks/{task}' => ['student', ['description' => 'Hijacked description text']],
        'DELETE api/app/v1/tasks/{task}' => ['student', []],
        'POST api/app/v1/tasks/{task}/images' => ['student', ['images' => 'FILE']],
        'DELETE api/app/v1/tasks/{task}/images/{image}' => ['student', []],
        'POST api/app/v1/bookings/{booking}/accept' => ['student', []],
        'POST api/app/v1/bookings/{booking}/reject' => ['student', ['reason' => 'Not mine to reject']],
        'POST api/app/v1/bookings/{booking}/cancel' => ['student', ['reason' => 'Not mine to cancel']],
        'POST api/app/v1/bookings/{booking}/complete' => ['student', []],
        'GET api/app/v1/patient/bookings/{booking}' => ['patient', []],
        'POST api/app/v1/patient/bookings/{booking}/cancel' => ['patient', ['reason' => 'Not mine to cancel']],
        'POST api/app/v1/patient/bookings/{booking}/report' => ['patient', ['type' => 'other', 'note' => 'Not my booking']],
        'POST api/app/v1/patient/waitlist/{entry}/confirm' => ['patient', []],
        'DELETE api/app/v1/patient/waitlist/{entry}' => ['patient', []],
    ];

    /** Id routes that are not "owned" records, with the reason. */
    private const EXCLUDED = [
        'GET api/app/v1/patient/doctors/{student}' => 'public directory: visibility rules, tested in PatientDirectoryTest',
    ];

    public function test_the_case_table_covers_every_app_route_with_an_id(): void
    {
        $routes = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/app/') && str_contains($route->uri(), '{')) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $routes[] = "{$method} {$route->uri()}";
                }
            }
        }

        $this->assertEqualsCanonicalizing(array_merge(array_keys(self::CASES), array_keys(self::EXCLUDED)), $routes);
    }

    public function test_another_users_records_are_404_and_untouched(): void
    {
        Storage::fake('task_images');
        $this->bookingWorld(3);
        $owner = $this->doctor;
        $intruder = $this->makeStudent($owner->university);
        $this->makeSubscription($intruder, $this->sub->course);
        $unassigned = $this->makeSubscription($owner); // for the course pick
        $image = TaskImage::create(['task_id' => $this->task->id, 'path' => 'tasks/x.png']);
        $patient = $this->readyPatient();
        $booking = $this->rawBooking($patient, 'accepted');
        $entry = \App\Models\WaitlistEntry::create(['patient_id' => $patient->id, 'task_name' => 'Root canal'])->refresh();
        $otherPatient = $this->readyPatient();

        $ids = [
            'subscription' => fn ($uri) => str_contains($uri, '/course') ? $unassigned->id : $this->sub->id,
            'task' => fn () => $this->task->id,
            'image' => fn () => $image->id,
            'booking' => fn () => $booking->id,
            'entry' => fn () => $entry->id,
        ];
        $before = [
            'tasks' => $this->task->fresh()->toArray(),
            'booking' => $booking->fresh()->toArray(),
            'images' => TaskImage::count(),
            'entry' => $entry->toArray(),
            'unassigned' => $unassigned->fresh()->course_id,
        ];

        foreach (self::CASES as $key => [$guard, $body]) {
            [$method, $uri] = explode(' ', $key);
            $url = '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => $ids[$m[1]]($uri), $uri);
            $body = array_map(fn ($v) => match ($v) {
                'COURSE' => $this->sub->course_id, 'DEF2' => $this->sub->course->taskDefinitions[1]->id, default => $v,
            }, $body);

            $this->app['auth']->forgetGuards();
            Sanctum::actingAs($guard === 'student' ? $intruder : $otherPatient, ['*'], $guard);
            $response = ($body['images'] ?? null) === 'FILE'
                ? $this->post($url, ['images' => [\Illuminate\Http\UploadedFile::fake()->image('a.png', 20, 20)]], ['Accept' => 'application/json'])
                : $this->json($method, $url, $body);
            $response->assertStatus(404)->assertJsonPath('code', 'not_found');
        }

        $this->assertSame($before['tasks'], $this->task->fresh()->toArray());
        $this->assertSame($before['booking'], $booking->fresh()->toArray());
        $this->assertSame($before['images'], TaskImage::count());
        $this->assertSame($before['entry'], $entry->fresh()->toArray());
        $this->assertNull($unassigned->fresh()->course_id);
        $this->assertSame(1, $this->sub->tasks()->count());
        $this->assertSame(0, \App\Models\PatientReport::count());
        $this->assertSame(1, Booking::count());
    }
}
