<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Batch;
use App\Models\FraudAlert;
use App\Models\Office;
use App\Models\PatientReport;
use App\Models\TaskImage;
use App\Models\VerificationRequest;
use App\Support\AdminApiSchemas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBatches;
use Tests\Support\SchemaValidator;
use Tests\TestCase;

/**
 * Every admin route answers exactly what its OpenAPI schema (AdminApiSchemas) says: the
 * real responses are checked field by field, so a missing, extra or mistyped field fails.
 */
class AdminResponseSchemaTest extends TestCase
{
    use BuildsAppData;
    use BuildsBatches;
    use RefreshDatabase;

    private SchemaValidator $validator;

    /** @var array<string, true> operations checked in this test */
    private array $checked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        Storage::fake('card_exports');
        Storage::fake(config('verifications.document_disk'));
        Storage::fake(config('tasks.images.disk'));
        $this->validator = new SchemaValidator(AdminApiSchemas::components());
    }

    private function check(string $operation, TestResponse $response): TestResponse
    {
        $declared = AdminApiSchemas::OPERATIONS[$operation] ?? null;
        $this->assertNotNull($declared, "{$operation} is not in AdminApiSchemas::OPERATIONS");
        $status = array_key_first($declared['responses']);
        $schema = $declared['responses'][$status];

        $response->assertStatus($status);
        $errors = $this->validator->validate(json_decode($response->getContent()), ['$ref' => "#/components/schemas/{$schema}"]);
        $this->assertSame([], $errors, "{$operation} does not match {$schema}:\n".implode("\n", $errors)."\n".$response->getContent());
        $this->checked[$operation] = true;

        return $response;
    }

    public function test_the_validator_rejects_undocumented_missing_and_mistyped_fields(): void
    {
        $badges = ['pending_verifications' => 0, 'open_reports' => 0, 'open_fraud_alerts' => 0, 'batches_to_export' => 0, 'overdue_offices' => 0, 'open_contacts' => 0];
        $ref = ['$ref' => '#/components/schemas/NavBadges'];

        $this->assertSame([], $this->validator->validate(json_decode(json_encode($badges)), $ref));
        $this->assertNotSame([], $this->validator->validate(json_decode(json_encode($badges + ['extra' => 1])), $ref));
        $this->assertNotSame([], $this->validator->validate(json_decode(json_encode(array_slice($badges, 1))), $ref));
        $this->assertNotSame([], $this->validator->validate(json_decode(json_encode(['overdue_offices' => '0'] + $badges)), $ref));
    }

    public function test_every_admin_route_has_a_typed_answer(): void
    {
        $missing = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/admin')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $key = strtolower($method).' /'.substr($route->uri(), 4);
                if (! isset(AdminApiSchemas::OPERATIONS[$key])) {
                    $missing[] = $key;
                }
            }
        }
        $this->assertSame([], $missing);

        $components = AdminApiSchemas::components();
        foreach (AdminApiSchemas::OPERATIONS as $key => $op) {
            foreach ([...array_values($op['responses']), $op['request'] ?? null] as $name) {
                if ($name !== null && ! in_array($name, ['text/csv', 'binary'], true)) {
                    $this->assertArrayHasKey($name, $components, "{$key} → {$name}");
                }
            }
        }
    }

    public function test_real_admin_answers_match_their_schemas(): void
    {
        config(['cards.large_batch_threshold' => 5]);
        $boss = $this->actingAsAdmin('super_admin', ['full_name' => 'Boss']);
        $second = $this->makeAdmin('auditor', ['full_name' => 'Auditor']);

        // ---- academic years (admin + public)
        $yearId = $this->check('post /admin/academic-years', $this->postJson('/api/admin/academic-years', ['code' => '3rd', 'name_ar' => 'السنة الثالثة', 'sort_order' => 3]))->json('id');
        $this->check('patch /admin/academic-years/{academicYear}', $this->patchJson("/api/admin/academic-years/{$yearId}", ['is_active' => 'false']));
        $this->check('get /admin/academic-years', $this->getJson('/api/admin/academic-years'));

        // ---- terms (free course)
        $termId = $this->check('post /admin/terms', $this->postJson('/api/admin/terms', ['name_ar' => 'الفصل الأول', 'starts_on' => now()->subDays(3)->toDateString(), 'ends_on' => now()->addDays(90)->toDateString()]))->json('id');
        $this->check('patch /admin/terms/{term}', $this->patchJson("/api/admin/terms/{$termId}", ['ends_on' => now()->addDays(100)->toDateString()]));
        $this->check('get /admin/terms', $this->getJson('/api/admin/terms'));
        $freeStudent = $this->makeStudent();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($freeStudent, ['*'], 'student');
        $this->check('get /app/v1/free-course', $this->getJson('/api/app/v1/free-course'));
        $this->putJson('/api/app/v1/free-course', ['course_id' => $this->makeCourse($freeStudent->university)->id])->assertOk();
        $this->check('get /app/v1/free-course', $this->getJson('/api/app/v1/free-course'));
        $this->app['auth']->forgetGuards();
        $this->check('get /app/v1/academic-years', $this->withHeaders(['Authorization' => ''])->getJson('/api/app/v1/academic-years'));
        $this->check('get /app/v1/universities', $this->withHeaders(['Authorization' => ''])->getJson('/api/app/v1/universities'));
        Sanctum::actingAs($boss, ['*'], 'admin');

        // ---- catalog
        $uniId = $this->check('post /admin/universities', $this->postJson('/api/admin/universities', ['name' => 'Damascus University', 'city' => 'Damascus', 'prefix' => 'DM']))->json('id');
        $this->check('put /admin/universities/{university}', $this->putJson("/api/admin/universities/{$uniId}", ['city' => 'دمشق']));
        $this->check('patch /admin/universities/{university}', $this->patchJson("/api/admin/universities/{$uniId}", ['accepts_activation' => 'true']));
        $courseId = $this->check('post /admin/universities/{university}/courses', $this->postJson("/api/admin/universities/{$uniId}/courses", [
            'name' => 'Endodontics', 'academic_year' => '5th', 'tasks' => [['task_name' => 'Root canal', 'patients_per_task' => 2], ['task_name' => 'Filling', 'patients_per_task' => 3]],
        ]))->json('id');
        $this->check('put /admin/courses/{course}', $this->putJson("/api/admin/courses/{$courseId}", ['description' => 'وصف', 'academic_year' => '4th']));
        $this->putJson("/api/admin/courses/{$courseId}", ['academic_year' => '5th'])->assertOk();
        $tierId = $this->check('post /admin/universities/{university}/tiers', $this->postJson("/api/admin/universities/{$uniId}/tiers", ['name' => 'One course', 'course_count' => 1, 'price' => 50000, 'office_commission' => 5000]))->json('id');
        $this->check('put /admin/tiers/{tier}', $this->putJson("/api/admin/tiers/{$tierId}", ['name' => 'مقرر واحد']));
        $officeId = $this->check('post /admin/universities/{university}/offices', $this->postJson("/api/admin/universities/{$uniId}/offices", ['name' => 'Library', 'deal_type' => 'consignment']))->json('id');
        $this->check('put /admin/offices/{office}', $this->putJson("/api/admin/offices/{$officeId}", ['name' => 'Main library']));
        $spareUni = $this->postJson('/api/admin/universities', ['name' => 'Spare', 'city' => 'Homs', 'prefix' => 'SP'])->json('id');

        // ---- batches
        $request = ['university_id' => $uniId, 'tier_id' => $tierId, 'quantity' => 3];
        $this->check('post /admin/batches/preview', $this->postJson('/api/admin/batches/preview', $request));
        $batchId = $this->check('post /admin/batches', $this->postJson('/api/admin/batches', $request))->json('id');
        $exportUrl = $this->check('post /admin/batches/{batch}/export', $this->postJson("/api/admin/batches/{$batchId}/export", ['format' => 'csv']))->json('download_url');
        $download = $this->get($exportUrl)->assertOk();
        $this->assertStringStartsWith('text/csv', $download->headers->get('Content-Type'));
        $this->checked['get /admin/batches/{batch}/download'] = true;
        $this->check('post /admin/batches/{batch}/deliver', $this->postJson("/api/admin/batches/{$batchId}/deliver", ['office_id' => $officeId]));
        $large = $this->postJson('/api/admin/batches', ['quantity' => 5] + $request)->assertCreated()->json('id');
        Sanctum::actingAs($second, ['*'], 'admin');
        $this->check('post /admin/batches/{batch}/approve', $this->postJson("/api/admin/batches/{$large}/approve"));
        Sanctum::actingAs($boss, ['*'], 'admin');
        $stuck = $this->postJson('/api/admin/batches', ['quantity' => 2] + $request)->json('id');
        Batch::whereKey($stuck)->update(['state' => Batch::GENERATING]);
        \App\Models\Card::where('batch_id', $stuck)->delete();
        $this->check('post /admin/batches/{batch}/retry-generation', $this->postJson("/api/admin/batches/{$stuck}/retry-generation"));
        $this->check('post /admin/batches/{batch}/disable', $this->postJson("/api/admin/batches/{$large}/disable", ['confirm' => true, 'reason' => 'test']));
        $this->check('get /admin/batches', $this->getJson('/api/admin/batches'));
        $this->check('get /admin/batches/{batch}', $this->getJson("/api/admin/batches/{$batchId}"));

        // ---- students, tasks, photos, cards
        $university = \App\Models\University::find($uniId);
        $course = \App\Models\Course::with('taskDefinitions')->find($courseId);
        $student = $this->makeStudent($university, ['full_name' => 'Sara Haddad', 'device_id' => 'dev-1']);
        $subscription = $this->makeSubscription($student, $course);
        $task = $this->makeTask($subscription, $course->taskDefinitions[0]);
        $photo = TaskImage::create(['task_id' => $task->id, 'path' => 'tasks/a.png']);
        TaskImage::create(['task_id' => $task->id, 'path' => 'tasks/b.png']);
        $card = Batch::find($batchId)->cards()->first();
        $card->update(['activated_by' => $student->id, 'activated_at' => now(), 'activation_method' => 'qr']);
        \App\Models\ActivationAttempt::forceCreate(['student_id' => $student->id, 'card_id' => $card->id, 'serial_input' => $card->serial, 'method' => 'qr', 'success' => true, 'device_id' => 'dev-1', 'platform' => 'ios']);
        \App\Models\ActivationAttempt::forceCreate(['student_id' => $student->id, 'serial_input' => 'DM-999999', 'method' => 'manual', 'success' => false, 'failure_code' => 'CODE_INVALID', 'counted' => true, 'device_id' => 'dev-1']);

        $this->check('get /admin/cards/{serial}', $this->getJson("/api/admin/cards/{$card->serial}"));
        $this->check('get /admin/cards/{serial}', $this->getJson('/api/admin/cards/'.Batch::find($batchId)->cards()->skip(1)->first()->serial));
        $this->check('get /admin/students', $this->getJson('/api/admin/students'));
        $this->check('get /admin/students/{student}', $this->getJson("/api/admin/students/{$student->id}"));
        $this->check('delete /admin/task-images/{taskImage}', $this->deleteJson("/api/admin/task-images/{$photo->id}", ['reason' => 'Not a dental photo']));
        $this->check('post /admin/students/{student}/manual-credits', $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $this->makeCourse($university)->id, 'reason' => 'qr_unreadable', 'ticket_ref' => 'T-1']));
        $this->check('post /admin/students/{student}/card-visibility', $this->postJson("/api/admin/students/{$student->id}/card-visibility", ['visible' => 'false', 'reason' => 'check']));
        $mover = $this->makeStudent($university);
        $this->makeSubscription($mover, $course);
        $this->check('post /admin/students/{student}/change-university', $this->postJson("/api/admin/students/{$mover->id}/change-university", ['university_id' => $spareUni]));

        // ---- offices & finance
        $this->check('get /admin/universities/{university}/offices', $this->getJson("/api/admin/universities/{$uniId}/offices"));
        $this->check('get /admin/offices', $this->getJson('/api/admin/offices?overdue=false'));
        $this->check('get /admin/offices/{office}', $this->getJson("/api/admin/offices/{$officeId}"));
        $this->check('post /admin/offices/{office}/payments', $this->postJson("/api/admin/offices/{$officeId}/payments", ['amount' => '١٠٠٠', 'receipt_no' => 'R-1']));
        $this->check('post /admin/offices/{office}/adjustments', $this->postJson("/api/admin/offices/{$officeId}/adjustments", ['amount' => -500, 'reason' => 'correction', 'ref' => 'X']));
        $this->check('get /admin/offices/{office}/ledger', $this->getJson("/api/admin/offices/{$officeId}/ledger"));

        // ---- verification
        Storage::disk(config('verifications.document_disk'))->put('v/doc.png', $this->pngBytes());
        $pending = $this->makeStudent($university, ['eligibility_status' => 'pending']);
        $verification = VerificationRequest::create(['student_id' => $pending->id, 'document_type' => 'university_card', 'document_path' => 'v/doc.png', 'submitted_at' => now()]);
        $this->check('get /admin/verifications', $this->getJson('/api/admin/verifications'));
        $documentUrl = $this->check('get /admin/verifications/{verification}', $this->getJson("/api/admin/verifications/{$verification->id}"))->json('document.url');
        $this->assertSame('image/png', $this->get($documentUrl)->assertOk()->headers->get('Content-Type'));
        $this->checked['get /admin/verifications/{verification}/document'] = true;
        $this->check('post /admin/verifications/{verification}/decision', $this->postJson("/api/admin/verifications/{$verification->id}/decision", ['decision' => 'rejected', 'reason' => 'image_unclear']));

        // ---- patients & reports
        $patient = $this->makePatient(['full_name' => 'Huda']);
        $booking = $this->makeBooking($task, 'accepted', $patient);
        $report = PatientReport::create(['booking_id' => $booking->id, 'patient_id' => $patient->id, 'student_id' => $student->id, 'type' => 'student_no_show', 'note' => 'no show', 'status' => 'open']);
        $this->makePatient();
        $this->check('get /admin/patients/stats', $this->getJson('/api/admin/patients/stats'));
        $this->check('get /admin/patients', $this->getJson('/api/admin/patients'));
        $this->check('get /admin/reports', $this->getJson('/api/admin/reports'));
        $this->check('get /admin/reports/{report}', $this->getJson("/api/admin/reports/{$report->id}"));
        $this->check('post /admin/reports/{report}/actions', $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => 'warn']));

        // ---- monitoring
        FraudAlert::create(['type' => 'device_frozen', 'subject' => 'device:dev-1', 'student_id' => $student->id, 'severity' => 'high', 'details' => 'Device dev-1 frozen', 'meta' => ['failures' => 5, 'frozen_until' => now()->toIso8601String()], 'auto_action' => 'frozen_15m']);
        $legacy = FraudAlert::create(['type' => 'old_type', 'severity' => 'low', 'details' => 'legacy']);
        $this->check('get /admin/activation-attempts', $this->getJson('/api/admin/activation-attempts?success=false'));
        $this->check('get /admin/activation-attempts', $this->getJson('/api/admin/activation-attempts?success=true'));
        $this->check('get /admin/fraud-alerts', $this->getJson('/api/admin/fraud-alerts'));
        $this->check('post /admin/fraud-alerts/{alert}/review', $this->postJson("/api/admin/fraud-alerts/{$legacy->id}/review", ['note' => 'ok']));

        // ---- contacts
        $contact = \App\Models\ContactTask::create(['kind' => 'new_booking', 'student_id' => $student->id]);
        $this->check('get /admin/contacts', $this->getJson('/api/admin/contacts'));
        $this->check('post /admin/contacts/{contact}/done', $this->postJson("/api/admin/contacts/{$contact->id}/done"));

        // ---- dashboard (overdue office, items in every needs_action list)
        \App\Models\LedgerEntry::forceCreate(['office_id' => $officeId, 'type' => 'delivery', 'amount' => 900000, 'created_at' => now()->subDays(90)]);
        Office::whereKey($officeId)->update(['last_settlement_at' => now()->subDays(60)]);
        VerificationRequest::create(['student_id' => $this->makeStudent($university, ['eligibility_status' => 'pending'])->id, 'document_type' => 'registration_slip', 'document_path' => 'v/x.pdf', 'submitted_at' => now()]);
        $this->postJson('/api/admin/batches', $request)->assertCreated(); // generated: to export
        $printed = $this->postJson('/api/admin/batches', $request)->json('id');
        $this->postJson("/api/admin/batches/{$printed}/export", ['format' => 'csv'])->assertOk();
        $dashboard = $this->check('get /admin/dashboard', $this->getJson('/api/admin/dashboard'));
        $this->assertCount(6, $dashboard->json('needs_action'));
        $this->check('get /admin/dashboard', $this->getJson("/api/admin/dashboard?university_id={$spareUni}"));
        $this->check('get /admin/nav-badges', $this->getJson('/api/admin/nav-badges'));
        $this->check('get /admin/universities', $this->getJson('/api/admin/universities'));
        $this->check('get /admin/universities/{university}', $this->getJson("/api/admin/universities/{$uniId}"));
        $this->check('get /admin/universities/{university}/courses', $this->getJson("/api/admin/universities/{$uniId}/courses"));
        $this->check('get /admin/universities/{university}/tiers', $this->getJson("/api/admin/universities/{$uniId}/tiers"));
        $empty = $this->postJson('/api/admin/universities', ['name' => 'Empty', 'city' => 'X', 'prefix' => 'EM'])->json('id');
        $this->check('delete /admin/universities/{university}', $this->deleteJson("/api/admin/universities/{$empty}"));

        // ---- panel users
        $this->check('get /admin/admins', $this->getJson('/api/admin/admins'));
        $newId = $this->check('post /admin/admins', $this->postJson('/api/admin/admins', ['full_name' => 'Support One', 'email' => 'support1@test.local', 'role' => 'support', 'password' => 'a-long-password-1']))->json('id');
        $this->check('patch /admin/admins/{admin}', $this->patchJson("/api/admin/admins/{$newId}", ['is_active' => 'false']));
        $this->check('post /admin/admins/{admin}/mfa/reset', $this->postJson("/api/admin/admins/{$second->id}/mfa/reset", ['reason' => 'lost phone']));
        $this->check('get /admin/me', $this->getJson('/api/admin/me'));

        // ---- sign-in shapes with real tokens
        $this->app['auth']->forgetGuards();
        $pw = 'a-long-password-1';
        $plain = $this->makeAdmin('support', ['email' => 'plain@test.local', 'password' => Hash::make($pw)]);
        $token = $this->check('post /admin/login', $this->postJson('/api/admin/login', ['email' => 'plain@test.local', 'password' => $pw]))->json('token');
        $this->check('post /admin/me/password', $this->withToken($token)->postJson('/api/admin/me/password', ['current_password' => $pw, 'new_password' => 'another-long-password-2']));
        $this->check('post /admin/logout', $this->withToken($token)->postJson('/api/admin/logout'));
        $this->app['auth']->forgetGuards();

        $mfaAdmin = $this->makeAdmin('super_admin', ['email' => 'mfa@test.local', 'password' => Hash::make($pw)]);
        $setupToken = $this->postJson('/api/admin/login', ['email' => 'mfa@test.local', 'password' => $pw])->json('token');
        $secret = $this->check('post /admin/mfa/setup', $this->withToken($setupToken)->postJson('/api/admin/mfa/setup'))->json('secret');
        $code = fn (int $offset = 0) => app(Google2FA::class)->oathTotp($secret, intdiv(now()->getTimestamp(), 30) + $offset);
        $fullToken = $this->check('post /admin/mfa/confirm', $this->withToken($setupToken)->postJson('/api/admin/mfa/confirm', ['code' => $code()]))->json('token');
        $this->app['auth']->forgetGuards();
        $challenge = $this->check('post /admin/login', $this->postJson('/api/admin/login', ['email' => 'mfa@test.local', 'password' => $pw]))->json('challenge');
        $this->travel(31)->seconds();
        $sessionToken = $this->check('post /admin/login/mfa', $this->postJson('/api/admin/login/mfa', ['challenge' => $challenge, 'code' => $code()]))->json('token');
        $this->app['auth']->forgetGuards();
        $this->travel(31)->seconds();
        $this->check('delete /admin/mfa', $this->withToken($sessionToken)->deleteJson('/api/admin/mfa', ['code' => $code()]));
        $this->app['auth']->forgetGuards();
        $this->check('post /admin/logout-all', $this->withToken($fullToken)->postJson('/api/admin/logout-all'));
        $this->app['auth']->forgetGuards();

        config(['admin.mfa_enforced' => true]);
        $enforced = $this->makeAdmin('super_admin', ['email' => 'enforced@test.local', 'password' => Hash::make($pw)]);
        $setup = $this->check('post /admin/login', $this->postJson('/api/admin/login', ['email' => 'enforced@test.local', 'password' => $pw]));
        $this->assertTrue($setup->json('mfa_setup_required'));

        // Every operation of the catalogue was exercised.
        $this->assertSame([], array_values(array_diff(array_keys(AdminApiSchemas::OPERATIONS), array_keys($this->checked))));
    }
}
