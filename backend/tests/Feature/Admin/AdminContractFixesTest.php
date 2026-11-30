<?php

namespace Tests\Feature\Admin;

use App\Models\ActivationAttempt;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\FraudAlert;
use App\Models\LedgerEntry;
use App\Models\Office;
use App\Models\TaskImage;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsAppData;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

/** The admin-console contract fixes (../dental-admin-web/docs/backend_requests.md). */
class AdminContractFixesTest extends TestCase
{
    use BuildsAppData;
    use BuildsBatches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
    }

    // ---- #14 / #18 boolean query parameters ------------------------------------------------

    public function test_success_filter_accepts_true_false_1_0_in_any_case(): void
    {
        $this->actingAsAdmin('support');
        $student = $this->makeStudent();
        foreach ([true, false, false] as $i => $success) {
            ActivationAttempt::forceCreate(['student_id' => $student->id, 'serial_input' => "DM-00000{$i}", 'method' => 'qr', 'success' => $success, 'failure_code' => $success ? null : 'CODE_INVALID', 'device_id' => 'd1']);
        }

        foreach (['true' => 1, 'TRUE' => 1, '1' => 1, 'yes' => 1, 'false' => 2, 'False' => 2, '0' => 2, 'no' => 2] as $value => $expected) {
            $this->getJson("/api/admin/activation-attempts?success={$value}")->assertOk()->assertJsonPath('meta.total', $expected);
        }
        $this->getJson('/api/admin/activation-attempts?success=')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson('/api/admin/activation-attempts?success=maybe')->assertStatus(422)->assertJsonPath('field', 'success');
    }

    public function test_office_flags_accept_true_and_false(): void
    {
        $this->actingAsAdmin();
        [$u, , $office] = $this->readyUniversity();
        $owed = Office::create(['university_id' => $u->id, 'name' => 'Owes us nothing', 'deal_type' => 'prepaid']);
        LedgerEntry::forceCreate(['office_id' => $office->id, 'type' => 'delivery', 'amount' => 1000, 'created_at' => now()->subDays(60)]);
        LedgerEntry::create(['office_id' => $owed->id, 'type' => 'adjustment', 'amount' => -500, 'note' => 'refund']);

        $ids = fn (string $q) => collect($this->getJson("/api/admin/offices?{$q}")->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$office->id], $ids('overdue=true'));
        $this->assertSame([$owed->id], $ids('overdue=false'));
        $this->assertSame([$owed->id], $ids('credit_owed=true'));
        $this->assertSame([$office->id], $ids('credit_owed=false'));
        $this->assertSame($ids('overdue=1'), $ids('overdue=true'));
        $this->getJson('/api/admin/offices?overdue=sometimes')->assertStatus(422)->assertJsonPath('field', 'overdue');
    }

    // ---- #7 specific codes for the catalog rules ---------------------------------------------

    public function test_catalog_rules_have_specific_codes_and_arabic_messages(): void
    {
        $this->actingAsAdmin();
        [$u, $tier] = $this->readyUniversity();

        $this->postJson("/api/admin/universities/{$u->id}/tiers", ['name' => 'Big', 'course_count' => 5, 'price' => 100, 'office_commission' => 10])
            ->assertStatus(422)->assertJsonPath('code', 'course_count_too_high')->assertJsonPath('field', 'course_count')
            ->assertJsonPath('available', 1)->assertJsonPath('message', trans('admin.course_count_too_high', ['available' => 1], 'ar'));

        $this->createBatch($u, $tier, 3)->assertCreated();
        $this->putJson("/api/admin/tiers/{$tier->id}", ['price' => 60000])
            ->assertStatus(409)->assertJsonPath('code', 'tier_in_use')->assertJsonPath('message', trans('admin.tier_in_use', [], 'ar'));

        $course = $this->makeCourse($u);
        $student = $this->makeStudent($u);
        $this->makeTask($this->makeSubscription($student, $course), $course->taskDefinitions[0]);
        $this->putJson("/api/admin/courses/{$course->id}", ['tasks' => [['id' => $course->taskDefinitions[1]->id, 'task_name' => 'Root canal', 'patients_per_task' => 2]]])
            ->assertStatus(409)->assertJsonPath('code', 'task_in_use')->assertJsonPath('message', trans('admin.task_in_use', [], 'ar'));
    }

    public function test_every_admin_error_code_used_in_the_code_has_an_arabic_text(): void
    {
        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            preg_match_all("/AppError::admin\\('([a-z_]+)'(?:[^;]*?messageKey: (?:'([a-z_]+)'|\\\$visible \\? '([a-z_]+)' : '([a-z_]+)'))?/", $src, $m, PREG_SET_ORDER);
            foreach ($m as $match) {
                foreach (array_filter([$match[2] ?? null, $match[3] ?? null, $match[4] ?? null]) ?: [$match[1]] as $key) {
                    if (! \Illuminate\Support\Facades\Lang::has("admin.{$key}", 'ar')) {
                        $missing[] = $key;
                    }
                }
            }
            preg_match_all("/AppError::shared\\('([a-z_]+)'/", $src, $m);
            foreach ($m[1] as $key) {
                if (! \Illuminate\Support\Facades\Lang::has("app.{$key}", 'ar')) {
                    $missing[] = $key;
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)));
    }

    // ---- #8 course academic year -------------------------------------------------------------

    public function test_course_year_changes_only_while_no_subscription_uses_it_and_is_audited(): void
    {
        $admin = $this->actingAsAdmin();
        $u = $this->makeUniversity();
        $course = $this->makeCourse($u, '4th');

        $this->putJson("/api/admin/courses/{$course->id}", ['academic_year' => '5th'])->assertOk()->assertJsonPath('academic_year', '5th');
        $log = AuditLog::where('action', 'course.updated')->latest('id')->first();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame(['before' => '4th', 'after' => '5th'], ($log->payload ?? $log->changes ?? [])['academic_year'] ?? null);

        $this->putJson("/api/admin/courses/{$course->id}", ['academic_year' => '3rd'])->assertStatus(422)->assertJsonPath('field', 'academic_year');

        $this->makeSubscription($this->makeStudent($u), $course);
        $this->putJson("/api/admin/courses/{$course->id}", ['academic_year' => '4th'])
            ->assertStatus(409)->assertJsonPath('code', 'course_in_use')->assertJsonPath('field', 'academic_year')
            ->assertJsonPath('message', trans('admin.course_in_use', [], 'ar'));
        $this->assertSame('5th', $course->fresh()->academic_year);

        // Sending the same year (or other fields) is still fine once it is used.
        $this->putJson("/api/admin/courses/{$course->id}", ['academic_year' => '5th', 'description' => 'x'])->assertOk()->assertJsonPath('description', 'x');
    }

    // ---- #9 / #31 journey counts ---------------------------------------------------------------

    public function test_journey_has_activation_total_step_counts_and_waiting_batch_codes(): void
    {
        $this->actingAsAdmin();
        [$u, $tier, $office] = $this->readyUniversity();
        $generated = Batch::find($this->createBatch($u, $tier, 2)->json('id'));
        $printed = Batch::find($this->createBatch($u, $tier, 2)->json('id'));
        $printed->update(['state' => Batch::PRINTED, 'exported_at' => now()]);
        $delivered = Batch::find($this->createBatch($u, $tier, 3)->json('id'));
        $delivered->update(['state' => Batch::DELIVERED, 'exported_at' => now(), 'delivered_at' => now(), 'office_id' => $office->id]);
        $student = $this->makeStudent($u);
        $delivered->cards()->limit(2)->get()->each->update(['activated_by' => $student->id, 'activated_at' => now(), 'activation_method' => 'qr']);

        $journey = $this->getJson("/api/admin/universities/{$u->id}")->assertOk()
            ->assertJsonPath('counts.activations', 2)->assertJsonPath('journey.activations', 2)->json('journey');
        $steps = collect($journey['steps'])->keyBy('key');
        $this->assertSame([$generated->code], $steps['printed']['waiting_batches']);
        $this->assertSame([$printed->code], $steps['delivered']['waiting_batches']);
        $this->assertSame(2, $steps['printed']['count']);
        $this->assertSame(1, $steps['delivered']['count']);
        $this->assertSame(2, $steps['activation']['count']);

        $this->getJson("/api/admin/dashboard?university_id={$u->id}")
            ->assertJsonPath('journey.selected.journey.activations', 2)
            ->assertJsonPath('journey.selected.journey.steps.4.waiting_batches', [$generated->code]);
        $this->getJson('/api/admin/universities')->assertJsonPath('data.0.journey.activations', 2);
    }

    // ---- #12 / #16 verification document kind and Arabic hint ----------------------------------

    public function test_verification_detail_says_image_or_pdf(): void
    {
        Storage::fake(config('verifications.document_disk'));
        $this->actingAsAdmin();
        $disk = Storage::disk(config('verifications.document_disk'));
        $disk->put('v/a.png', $this->pngBytes());
        $disk->put('v/b.pdf', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF");

        $image = VerificationRequest::create(['student_id' => $this->makeStudent(null, ['eligibility_status' => 'pending'])->id, 'document_type' => 'university_card', 'document_path' => 'v/a.png', 'submitted_at' => now()]);
        $pdf = VerificationRequest::create(['student_id' => $this->makeStudent(null, ['eligibility_status' => 'pending'])->id, 'document_type' => 'registration_slip', 'document_path' => 'v/b.pdf', 'submitted_at' => now()]);
        $missing = VerificationRequest::create(['student_id' => $this->makeStudent(null, ['eligibility_status' => 'pending'])->id, 'document_type' => 'university_card', 'document_path' => 'v/gone.jpg', 'submitted_at' => now()]);

        $this->getJson("/api/admin/verifications/{$image->id}")->assertOk()
            ->assertJsonPath('document.kind', 'image')->assertJsonPath('document.mime', 'image/png')
            ->assertJsonPath('document.type', 'university_card')
            ->assertJsonPath('hint', fn ($h) => (bool) preg_match('/\p{Arabic}/u', $h))
            ->assertJsonMissingPath('document.path')->assertJsonMissingPath('document_path');
        $this->getJson("/api/admin/verifications/{$pdf->id}")->assertJsonPath('document.kind', 'pdf')->assertJsonPath('document.mime', 'application/pdf');
        $this->getJson("/api/admin/verifications/{$missing->id}")->assertJsonPath('document.kind', 'image')->assertJsonPath('document.mime', 'image/jpeg');
    }

    // ---- #13 fraud alerts -----------------------------------------------------------------------

    public function test_fraud_alerts_have_structured_fields_and_arabic_text(): void
    {
        $this->actingAsAdmin();
        $student = $this->makeStudent(null, ['full_name' => 'Omar K']);
        FraudAlert::create(['type' => 'device_frozen', 'subject' => 'device:dev-9', 'student_id' => $student->id, 'severity' => 'high',
            'details' => 'Device dev-9 frozen…', 'meta' => ['failures' => 5, 'frozen_until' => '2026-11-29T10:15:00+00:00'], 'auto_action' => 'frozen_15m']);
        FraudAlert::create(['type' => 'same_card_multiple_accounts', 'subject' => 'serial:DM-000123', 'severity' => 'high',
            'details' => '3 different students…', 'meta' => ['students' => 3, 'window_hours' => 24]]);
        FraudAlert::create(['type' => 'legacy_type', 'severity' => 'low', 'details' => 'old row without subject or meta']);

        $rows = collect($this->getJson('/api/admin/fraud-alerts')->assertOk()->json('data'))->keyBy('type');

        $frozen = $rows['device_frozen'];
        $this->assertSame(['id' => $student->id, 'full_name' => 'Omar K'], $frozen['student']);
        $this->assertSame(['type' => 'device', 'value' => 'dev-9'], $frozen['subject']);
        $this->assertSame('dev-9', $frozen['device_id']);
        $this->assertNull($frozen['serial']);
        $this->assertSame(5, $frozen['meta']['failures']);
        $this->assertSame('Device dev-9 frozen…', $frozen['details']);
        $this->assertStringContainsString('dev-9', $frozen['details_ar']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $frozen['details_ar']);

        $card = $rows['same_card_multiple_accounts'];
        $this->assertNull($card['student']);
        $this->assertSame('DM-000123', $card['serial']);
        $this->assertStringContainsString('DM-000123', $card['details_ar']);

        $legacy = $rows['legacy_type'];
        $this->assertNull($legacy['subject']);
        $this->assertSame([], $legacy['meta']);
        $this->assertSame(trans('admin.fraud.other', ['type' => 'legacy_type'], 'ar'), $legacy['details_ar']);

        $this->postJson("/api/admin/fraud-alerts/{$frozen['id']}/review", [])->assertOk()
            ->assertJsonPath('student.id', $student->id)->assertJsonPath('device_id', 'dev-9');
    }

    // ---- #21 / #25 / #22 student detail -------------------------------------------------------

    public function test_student_detail_lists_tasks_with_photo_ids_and_publication_state(): void
    {
        Storage::fake(config('tasks.images.disk'));
        $this->actingAsAdmin('support');
        $u = $this->makeUniversity();
        $course = $this->makeCourse($u);
        $student = $this->makeStudent($u, ['device_id' => 'dev-1']);
        $task = $this->makeTask($this->makeSubscription($student, $course), $course->taskDefinitions[0]);
        $photo = TaskImage::create(['task_id' => $task->id, 'path' => 'tasks/secret-name.png']);
        ActivationAttempt::forceCreate(['student_id' => $student->id, 'serial_input' => 'DM-000001', 'method' => 'qr', 'success' => false, 'failure_code' => 'CODE_INVALID', 'device_id' => 'dev-1', 'platform' => 'android']);

        $detail = $this->getJson("/api/admin/students/{$student->id}")->assertOk()
            ->assertJsonPath('published', true)
            ->assertJsonPath('tasks_count', 1)
            ->assertJsonPath('device_platform', 'android')
            ->assertJsonPath('pending_verification_id', null)
            ->assertJsonPath('tasks.0.id', $task->id)
            ->assertJsonPath('tasks.0.task_name', 'Composite filling')
            ->assertJsonPath('tasks.0.course', ['id' => $course->id, 'name' => $course->name])
            ->assertJsonPath('tasks.0.images.0.id', $photo->id)
            ->assertJsonPath('manual_credits.reasons.0', ['key' => 'qr_unreadable', 'label' => 'رمز QR لا يُقرأ'])
            ->json();

        // Only id + URL per photo: no storage path field, no other private field.
        $this->assertSame(['id', 'url'], array_keys($detail['tasks'][0]['images'][0]));
        $this->assertStringEndsWith('tasks/secret-name.png', $detail['tasks'][0]['images'][0]['url']);
        $this->assertSame(['id', 'subscription_id', 'course', 'task_name', 'description', 'required_patients', 'filled_patients', 'status', 'images', 'created_at'], array_keys($detail['tasks'][0]));
        $this->assertStringNotContainsString('password', json_encode($detail));

        // The id is usable by the removal endpoint.
        $this->deleteJson("/api/admin/task-images/{$photo->id}", ['reason' => 'Inappropriate photo'])->assertOk();
        $this->getJson("/api/admin/students/{$student->id}")->assertJsonPath('tasks.0.images', []);

        // Hidden card: not published. Pending verification: its id is given.
        $student->forceFill(['card_visibility' => false])->save();
        $this->getJson("/api/admin/students/{$student->id}")->assertJsonPath('published', false);
        $pending = $this->makeStudent($u, ['eligibility_status' => 'pending']);
        $request = VerificationRequest::create(['student_id' => $pending->id, 'document_type' => 'university_card', 'document_path' => 'x.png', 'submitted_at' => now()]);
        $this->getJson("/api/admin/students/{$pending->id}")
            ->assertJsonPath('pending_verification_id', $request->id)->assertJsonPath('published', false)
            ->assertJsonPath('tasks_count', 0)->assertJsonPath('device_platform', null);
    }

    // ---- #25 report task photos, #30 patients -------------------------------------------------

    public function test_report_detail_has_the_booked_task_photos_and_patients_show_the_last_student(): void
    {
        Storage::fake(config('tasks.images.disk'));
        $this->actingAsAdmin('support');
        $u = $this->makeUniversity();
        $course = $this->makeCourse($u);
        $student = $this->makeStudent($u, ['full_name' => 'Ahmad Hasan']);
        $task = $this->makeTask($this->makeSubscription($student, $course), $course->taskDefinitions[0]);
        $photo = TaskImage::create(['task_id' => $task->id, 'path' => 'tasks/p.png']);
        $patient = $this->makePatient();
        $booking = $this->makeBooking($task, 'accepted', $patient);
        $report = \App\Models\PatientReport::create(['booking_id' => $booking->id, 'patient_id' => $patient->id, 'student_id' => $student->id, 'type' => 'student_no_show', 'note' => 'n', 'status' => 'open']);

        $this->getJson("/api/admin/reports/{$report->id}")->assertOk()
            ->assertJsonPath('booking.id', $booking->id)
            ->assertJsonPath('booking.task.id', $task->id)
            ->assertJsonPath('booking.task.images.0.id', $photo->id);

        $rows = collect($this->getJson('/api/admin/patients')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(['id' => $student->id, 'full_name' => 'Ahmad Hasan'], $rows[$patient->id]['last_booking_student']);
        $this->assertSame('accepted', $rows[$patient->id]['last_booking_status']);
        $noBooking = $this->makePatient();
        $this->assertNull(collect($this->getJson('/api/admin/patients')->json('data'))->keyBy('id')[$noBooking->id]['last_booking_student']);
    }

    // ---- #24 overdue threshold, #26 dashboard, #27 roles, #2 me --------------------------------

    public function test_offices_expose_the_overdue_threshold(): void
    {
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();
        config(['finance.office_overdue_days' => 45]);

        $this->getJson("/api/admin/offices/{$office->id}")->assertJsonPath('overdue_after_days', 45);
        $this->getJson('/api/admin/offices')->assertJsonPath('data.0.overdue_after_days', 45);
    }

    public function test_needs_action_has_arabic_labels_and_first_rows(): void
    {
        $this->actingAsAdmin();
        [$u, $tier, $office] = $this->readyUniversity(['name' => 'Damascus']);
        $batch = Batch::find($this->createBatch($u, $tier, 2)->json('id'));
        LedgerEntry::forceCreate(['office_id' => $office->id, 'type' => 'delivery', 'amount' => 900, 'created_at' => now()->subDays(90)]);

        $items = collect($this->getJson('/api/admin/dashboard')->assertOk()->json('needs_action'))->keyBy('key');

        $this->assertSame(trans('admin.needs_action.batches_to_export', [], 'ar'), $items['batches_to_export']['label']);
        $this->assertSame([['id' => $batch->id, 'code' => $batch->code, 'university' => ['id' => $u->id, 'name' => 'Damascus'], 'quantity' => 2]], $items['batches_to_export']['items']);
        $this->assertSame('/api/admin/batches?filter=awaiting_print', $items['batches_to_export']['target']);
        $this->assertSame([['id' => $office->id, 'name' => 'Library', 'university' => ['id' => $u->id, 'name' => 'Damascus'], 'balance' => 900]], $items['overdue_offices']['items']);
        $this->assertTrue($items->every(fn ($i) => preg_match('/\p{Arabic}/u', $i['label']) && is_array($i['items'])));
    }

    public function test_roles_are_described_in_arabic_and_me_returns_the_admin_schema(): void
    {
        $admin = $this->actingAsAdmin();

        $row = $this->getJson('/api/admin/admins')->assertOk()->json('data.0');
        $this->assertSame('مدير عام', $row['role_label']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $row['role_description']);

        $me = $this->getJson('/api/admin/me')->assertOk()->json();
        foreach (['id', 'full_name', 'email', 'role', 'role_label', 'role_description', 'is_active', 'mfa_enabled', 'mfa_confirmed_at', 'last_login_at', 'created_at', 'updated_at'] as $key) {
            $this->assertArrayHasKey($key, $me['admin'], $key);
        }
        foreach (['password', 'mfa_secret', 'mfa_last_step'] as $secret) {
            $this->assertArrayNotHasKey($secret, $me['admin']);
        }
        $this->assertSame($admin->id, $me['admin']['id']);
        $this->assertSame('super_admin', $me['role']);
    }
}
