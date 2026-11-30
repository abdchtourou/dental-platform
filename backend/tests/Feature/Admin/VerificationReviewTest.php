<?php

namespace Tests\Feature\Admin;

use App\Events\VerificationDecided;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\University;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VerificationReviewTest extends TestCase
{
    use RefreshDatabase;

    private University $university;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        $this->university = $this->makeUniversity(['name' => 'Damascus']);
    }

    private function pendingRequest(string $name = 'Sara', int $hoursAgo = 1, array $extra = []): VerificationRequest
    {
        static $n = 0;
        $n++;

        $student = Student::forceCreate([
            'full_name' => $name, 'university_number' => "2021-{$n}", 'university_id' => $this->university->id,
            'academic_year' => '5th', 'phone' => '0999', 'email' => "s{$n}@test.local", 'password' => 'x',
            'eligibility_status' => 'pending',
        ]);

        $path = "verifications/s{$n}.png";
        Storage::disk('documents')->put($path, UploadedFile::fake()->image('id.png', 60, 40)->getContent());

        return VerificationRequest::create($extra + [
            'student_id' => $student->id, 'document_type' => 'university_id',
            'document_path' => $path, 'submitted_at' => now()->subHours($hoursAgo),
        ]);
    }

    // ---- list ----------------------------------------------------------------------

    public function test_pending_list_is_oldest_first_with_count_and_no_document(): void
    {
        $this->actingAsAdmin('auditor');
        $newer = $this->pendingRequest('Newer', 1);
        $older = $this->pendingRequest('Older', 5);
        $decided = $this->pendingRequest('Done', 9, ['decision' => 'approved', 'decided_at' => now()]);

        $response = $this->getJson('/api/admin/verifications')
            ->assertOk()
            ->assertJsonPath('pending_count', 2)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $older->id)
            ->assertJsonPath('data.0.student.full_name', 'Older')
            ->assertJsonPath('data.0.university', ['id' => $this->university->id, 'name' => 'Damascus'])
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.1.id', $newer->id);

        $body = $response->getContent();
        $this->assertStringNotContainsString('document', $body);
        $this->assertStringNotContainsString('verifications/s', $body);
        $this->assertStringNotContainsString('signature', $body);

        $this->getJson('/api/admin/verifications?status=APPROVED')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $decided->id)
            ->assertJsonPath('pending_count', 2);
        $this->getJson('/api/admin/verifications?status=nope')->assertStatus(422)->assertJsonPath('field', 'status');
    }

    public function test_list_search_by_name_or_university_number(): void
    {
        $this->actingAsAdmin();
        $this->pendingRequest('Sara Haddad');
        $this->pendingRequest('Omar');

        $this->getJson('/api/admin/verifications?q=Haddad')->assertJsonPath('meta.total', 1);
    }

    // ---- detail & document -----------------------------------------------------------

    public function test_detail_has_student_fields_signed_document_and_next_id(): void
    {
        $this->actingAsAdmin();
        $first = $this->pendingRequest('First', 5);
        $second = $this->pendingRequest('Second', 1);

        $response = $this->getJson("/api/admin/verifications/{$first->id}")
            ->assertOk()
            ->assertJsonPath('student.full_name', 'First')
            ->assertJsonPath('student.academic_year', '5th')
            ->assertJsonPath('student.university_number', $first->student->university_number)
            ->assertJsonPath('university.name', 'Damascus')
            ->assertJsonPath('document.type', 'university_id')
            ->assertJsonPath('hint', config('verifications.review_hint'))
            ->assertJsonPath('next_id', $second->id)
            ->assertJsonMissingPath('document_path');

        $url = $response->json('document.url');
        $this->assertStringContainsString("/api/admin/verifications/{$first->id}/document?", $url);
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringNotContainsString('verifications/s', parse_url($url, PHP_URL_QUERY));

        $this->getJson("/api/admin/verifications/{$second->id}")->assertJsonPath('next_id', $first->id);

        // The link works without a token and serves the image.
        $this->app['auth']->forgetGuards();
        $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_issuing_a_document_link_is_audited_but_file_requests_are_not(): void
    {
        $admin = $this->actingAsAdmin('auditor');
        $request = $this->pendingRequest();

        $this->getJson('/api/admin/verifications')->assertOk(); // list: no link, no audit
        $this->assertSame(0, AuditLog::where('action', 'verification.document_viewed')->count());

        $url = $this->getJson("/api/admin/verifications/{$request->id}")->json('document.url');
        $this->get($url)->assertOk();
        $this->get($url)->assertOk();

        $log = AuditLog::where('action', 'verification.document_viewed')->sole();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('verification_request', $log->entity);
        $this->assertSame($request->id, $log->entity_id);
        $this->assertSame($request->student_id, $log->payload['student_id']);
        $this->assertStringNotContainsString('signature', json_encode($log->payload), 'the link itself is never logged');

        $this->getJson("/api/admin/verifications/{$request->id}");
        $this->assertSame(2, AuditLog::where('action', 'verification.document_viewed')->count());
    }

    public function test_document_link_expires_and_cannot_be_tampered(): void
    {
        $this->actingAsAdmin();
        $request = $this->pendingRequest();
        $other = $this->pendingRequest();
        $url = $this->getJson("/api/admin/verifications/{$request->id}")->json('document.url');

        $this->get(str_replace("verifications/{$request->id}/", "verifications/{$other->id}/", $url))
            ->assertStatus(403)->assertJsonPath('code', 'invalid_or_expired_link');
        $this->get(preg_replace('/signature=[0-9a-f]+/', 'signature=00', $url))
            ->assertStatus(403)->assertJsonPath('code', 'invalid_or_expired_link');
        $this->get("/api/admin/verifications/{$request->id}/document")
            ->assertStatus(403);

        $this->get($url)->assertOk(); // reusable within its lifetime

        $this->travel(config('verifications.document_url_ttl') + 1)->minutes();
        $this->get($url)->assertStatus(403)->assertJsonPath('code', 'invalid_or_expired_link');
    }

    public function test_document_link_of_admin_who_lost_access_stops_working(): void
    {
        $admin = $this->actingAsAdmin('auditor');
        $request = $this->pendingRequest();
        $url = $this->getJson("/api/admin/verifications/{$request->id}")->json('document.url');

        $admin->forceFill(['role' => 'support'])->save();

        $this->get($url)->assertStatus(403)->assertJsonPath('code', 'forbidden');
    }

    public function test_unsafe_file_types_are_forced_to_download(): void
    {
        $this->actingAsAdmin();
        $request = $this->pendingRequest();
        Storage::disk('documents')->put('verifications/evil.html', '<script>alert(1)</script>');
        $request->forceFill(['document_path' => 'verifications/evil.html'])->save();

        $url = $this->getJson("/api/admin/verifications/{$request->id}")->json('document.url');

        $response = $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
    }

    public function test_pdf_documents_are_downloaded_and_images_shown_inline(): void
    {
        $this->actingAsAdmin();
        $request = $this->pendingRequest();
        $url = fn () => $this->getJson("/api/admin/verifications/{$request->id}")->json('document.url');

        Storage::disk('documents')->put('verifications/slip.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $request->forceFill(['document_path' => 'verifications/slip.pdf'])->save();
        $pdf = $this->get($url())->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment', $pdf->headers->get('Content-Disposition'));

        Storage::disk('documents')->put('verifications/card.png', \Illuminate\Http\UploadedFile::fake()->image('x.png', 10, 10)->getContent());
        $request->forceFill(['document_path' => 'verifications/card.png'])->save();
        $this->get($url())->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Disposition', 'inline');
    }

    // ---- decisions -------------------------------------------------------------------

    public function test_approve_verifies_student_and_fires_event(): void
    {
        Event::fake([VerificationDecided::class]);
        $admin = $this->actingAsAdmin('auditor');
        $request = $this->pendingRequest('First', 5);
        $next = $this->pendingRequest('Second', 1);

        $this->postJson("/api/admin/verifications/{$request->id}/decision", ['decision' => 'approved', 'reason' => 'name_mismatch'])
            ->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('reason', null) // a reason is ignored on approval
            ->assertJsonPath('student.eligibility_status', 'verified')
            ->assertJsonPath('next_id', $next->id)
            ->assertJsonPath('pending_count', 1);

        $request->refresh();
        $this->assertSame($admin->id, $request->decided_by);
        $this->assertNotNull($request->decided_at);
        $this->assertSame('verified', $request->student->eligibility_status);
        $this->assertNull($request->student->rejection_reason);

        Event::assertDispatched(VerificationDecided::class, fn ($e) => $e->verificationId === $request->id && $e->decision === 'approved');
        $this->assertSame(1, AuditLog::where('action', 'verification.decided')->where('actor_id', $admin->id)->count());
    }

    public function test_reject_with_reason_sets_student_rejection_reason(): void
    {
        Event::fake([VerificationDecided::class]);
        $this->actingAsAdmin();
        $request = $this->pendingRequest();

        $this->postJson("/api/admin/verifications/{$request->id}/decision", ['decision' => 'rejected', 'reason' => 'document_expired'])
            ->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('reason', 'document_expired')
            ->assertJsonPath('student.eligibility_status', 'rejected')
            ->assertJsonPath('next_id', null);

        $this->assertSame('document_expired', $request->student->fresh()->rejection_reason);
        $this->assertSame('document_expired', AuditLog::where('action', 'verification.decided')->sole()->reason);
        Event::assertDispatched(VerificationDecided::class, fn ($e) => $e->reason === 'document_expired');
    }

    public static function badRejections(): array
    {
        return [
            'no reason' => [['decision' => 'rejected']],
            'empty reason' => [['decision' => 'rejected', 'reason' => '']],
            'unknown reason' => [['decision' => 'rejected', 'reason' => 'looks_fake']],
            'bad decision' => [['decision' => 'maybe']],
            'no decision' => [[]],
        ];
    }

    #[DataProvider('badRejections')]
    public function test_invalid_decisions_are_422_and_change_nothing(array $body): void
    {
        Event::fake([VerificationDecided::class]);
        $this->actingAsAdmin();
        $request = $this->pendingRequest();

        $this->postJson("/api/admin/verifications/{$request->id}/decision", $body)
            ->assertStatus(422)->assertJsonPath('code', 'validation_failed');

        $this->assertNull($request->fresh()->decision);
        $this->assertSame('pending', $request->student->fresh()->eligibility_status);
        Event::assertNotDispatched(VerificationDecided::class);
    }

    public function test_second_decision_is_409(): void
    {
        Event::fake([VerificationDecided::class]);
        $this->actingAsAdmin();
        $request = $this->pendingRequest();

        $this->postJson("/api/admin/verifications/{$request->id}/decision", ['decision' => 'approved'])->assertOk();

        $this->actingAsAdmin('auditor');
        $this->postJson("/api/admin/verifications/{$request->id}/decision", ['decision' => 'rejected', 'reason' => 'image_unclear'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'verification_already_decided');

        $this->assertSame('verified', $request->student->fresh()->eligibility_status);
        $this->assertSame(1, AuditLog::where('action', 'verification.decided')->count());
        Event::assertDispatchedTimes(VerificationDecided::class, 1);
    }

    public function test_event_is_not_fired_when_the_transaction_rolls_back(): void
    {
        Event::fake([VerificationDecided::class]);
        $this->actingAsAdmin();
        $request = $this->pendingRequest();
        // Make the student update fail inside the decision transaction.
        Student::updating(fn () => throw new \RuntimeException('simulated failure'));

        $this->postJson("/api/admin/verifications/{$request->id}/decision", ['decision' => 'approved'])->assertStatus(500);

        $this->assertNull($request->fresh()->decision);
        Event::assertNotDispatched(VerificationDecided::class);
    }

    // ---- roles -----------------------------------------------------------------------

    public function test_support_cannot_see_or_decide_verifications(): void
    {
        $this->actingAsAdmin('support');
        $request = $this->pendingRequest();

        $this->getJson('/api/admin/verifications')->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->getJson("/api/admin/verifications/{$request->id}")->assertStatus(403);
        $this->postJson("/api/admin/verifications/{$request->id}/decision", ['decision' => 'approved'])->assertStatus(403);

        $this->assertNull($request->fresh()->decision);
    }

    public function test_super_admin_and_auditor_can_review(): void
    {
        foreach (['super_admin', 'auditor'] as $role) {
            $this->actingAsAdmin($role);
            $request = $this->pendingRequest();
            $this->getJson('/api/admin/verifications')->assertOk();
            $this->postJson("/api/admin/verifications/{$request->id}/decision", ['decision' => 'approved'])->assertOk();
        }
    }
}
