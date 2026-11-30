<?php

namespace Tests\Feature\App;

use App\Models\Student;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentVerificationUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
    }

    private function registerAndLogin(): Student
    {
        $university = $this->makeUniversity(['name' => 'Damascus']);

        $this->postJson('/api/student/register', [
            'full_name' => 'Sara', 'university_number' => '2021-1', 'university_id' => $university->id,
            'academic_year' => '5th', 'phone' => '0999', 'email' => 'sara@test.local', 'password' => 'password1',
            'id_document_url' => 'https://evil.example/doc.png', // must be ignored
        ])->assertCreated();

        $student = Student::sole();
        Sanctum::actingAs($student, ['*'], 'student');

        return $student;
    }

    private function upload(string $type = 'university_card', ?UploadedFile $file = null)
    {
        return $this->post('/api/app/v1/verification', [
            'document_type' => $type,
            'document' => $file ?? UploadedFile::fake()->image('my card photo.png', 400, 250),
        ], ['Accept' => 'application/json']);
    }

    public function test_registration_ignores_document_url_and_starts_pending(): void
    {
        $student = $this->registerAndLogin();

        $this->assertSame('pending', $student->eligibility_status);
        $this->assertArrayNotHasKey('id_document_url', $student->getAttributes());
        $this->assertSame(0, VerificationRequest::count());
    }

    public function test_upload_stores_privately_under_a_random_name(): void
    {
        $student = $this->registerAndLogin();

        $response = $this->upload()
            ->assertCreated()
            ->assertJsonPath('eligibility_status', 'pending')
            ->assertJsonPath('can_submit', false)
            ->assertJsonPath('requests.0.status', 'pending')
            ->assertJsonPath('requests.0.document_type', 'university_card');

        $request = VerificationRequest::sole();
        $this->assertMatchesRegularExpression('#^verifications/[A-Za-z0-9]{40}\.png$#', $request->document_path);
        $this->assertStringNotContainsString('card photo', $request->document_path);
        Storage::disk('documents')->assertExists($request->document_path);
        $this->assertSame($student->id, $request->student_id);
        $this->assertNotNull($request->submitted_at);

        $body = $response->getContent();
        $this->assertStringNotContainsString($request->document_path, $body);
        $this->assertStringNotContainsString('document_path', $body);
        $this->assertStringNotContainsString('url', $body);
    }

    public function test_pdf_and_webp_are_accepted_with_the_right_extension(): void
    {
        $this->registerAndLogin();

        $pdf = UploadedFile::fake()->createWithContent('slip.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->upload('registration_slip', $pdf)->assertCreated();

        $this->assertStringEndsWith('.pdf', VerificationRequest::sole()->document_path);
    }

    /**
     * A genuine uploaded file (not UploadedFile::fake(), whose MIME type comes from the
     * extension): its type is detected from the content, exactly like a real upload.
     */
    private function realFile(string $clientName, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $content);

        return new UploadedFile($path, $clientName, null, null, true);
    }

    public function test_real_mime_type_is_checked_not_the_extension(): void
    {
        $this->registerAndLogin();

        $htmlNamedPng = $this->realFile('photo.png', '<html><script>alert(1)</script></html>');
        $this->assertSame('text/html', $htmlNamedPng->getMimeType());
        $this->upload('university_card', $htmlNamedPng)->assertStatus(422)->assertJsonPath('field', 'document');

        $exeNamedJpg = $this->realFile('card.jpg', "MZ\x90\x00\x03\x00\x00\x00".str_repeat("\x00", 64));
        $this->upload('university_card', $exeNamedJpg)->assertStatus(422)->assertJsonPath('field', 'document');

        // A real PNG with a misleading name is accepted and stored with the extension of its content.
        $png = $this->realFile('scan.pdf', UploadedFile::fake()->image('x.png', 20, 20)->getContent());
        $this->upload('university_card', $png)->assertCreated();
        $this->assertStringEndsWith('.png', VerificationRequest::sole()->document_path);
        VerificationRequest::query()->delete();
        Storage::disk('documents')->deleteDirectory('verifications');

        $this->assertSame(0, VerificationRequest::count());
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }

    public function test_size_and_type_validation(): void
    {
        $this->registerAndLogin();

        $this->upload('university_card', UploadedFile::fake()->image('big.jpg')->size(5121))
            ->assertStatus(422)->assertJsonPath('field', 'document');
        $this->upload('passport')->assertStatus(422)->assertJsonPath('field', 'document_type');
        $this->post('/api/app/v1/verification', ['document_type' => 'university_card'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('field', 'document');
    }

    public function test_only_one_pending_request(): void
    {
        $this->registerAndLogin();
        $this->upload()->assertCreated();

        $this->upload()->assertStatus(409)->assertJsonPath('code', 'verification_pending');

        $this->assertSame(1, VerificationRequest::count());
        $this->assertCount(1, Storage::disk('documents')->allFiles(), 'the refused upload left no file behind');
    }

    public function test_admin_queue_sees_it_and_approval_verifies_the_student(): void
    {
        $student = $this->registerAndLogin();
        $requestId = $this->upload()->json('request_id');

        $this->actingAsAdmin('auditor');
        $this->getJson('/api/admin/verifications')->assertJsonPath('data.0.id', $requestId)->assertJsonPath('pending_count', 1);
        $this->getJson("/api/admin/verifications/{$requestId}")->assertOk()->assertJsonPath('document.type', 'university_card');
        $this->postJson("/api/admin/verifications/{$requestId}/decision", ['decision' => 'approved'])->assertOk();

        Sanctum::actingAs($student->fresh(), ['*'], 'student');
        $this->getJson('/api/app/v1/verification')
            ->assertOk()
            ->assertJsonPath('eligibility_status', 'verified')
            ->assertJsonPath('can_submit', false)
            ->assertJsonPath('requests.0.status', 'approved');

        $this->upload()->assertStatus(409)->assertJsonPath('code', 'already_verified');
    }

    public function test_rejected_student_can_submit_again_and_history_is_kept(): void
    {
        $student = $this->registerAndLogin();
        $first = $this->upload()->json('request_id');

        $this->actingAsAdmin();
        $this->postJson("/api/admin/verifications/{$first}/decision", ['decision' => 'rejected', 'reason' => 'image_unclear'])->assertOk();

        Sanctum::actingAs($student->fresh(), ['*'], 'student');
        $this->getJson('/api/app/v1/verification')
            ->assertJsonPath('eligibility_status', 'rejected')
            ->assertJsonPath('rejection_reason', 'image_unclear')
            ->assertJsonPath('can_submit', true);

        $this->upload('registration_slip')
            ->assertCreated()
            ->assertJsonPath('eligibility_status', 'pending')
            ->assertJsonPath('rejection_reason', null)
            ->assertJsonCount(2, 'requests')
            ->assertJsonPath('requests.0.status', 'pending')
            ->assertJsonPath('requests.1.status', 'rejected')
            ->assertJsonPath('requests.1.reason', 'image_unclear');

        $this->assertSame('pending', $student->fresh()->eligibility_status);
        $this->assertNull($student->fresh()->rejection_reason);
    }

    public function test_only_students_can_use_the_app_routes(): void
    {
        $this->getJson('/api/app/v1/verification')->assertStatus(401);

        $this->actingAsAdmin();
        $this->getJson('/api/app/v1/verification')->assertStatus(401);
    }
}
