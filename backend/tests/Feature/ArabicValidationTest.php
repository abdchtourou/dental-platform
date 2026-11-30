<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/** Validation errors on every API route group are Arabic, with Arabic field names, in the unified shape. */
class ArabicValidationTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    private function assertArabic($response, string $field, string $expected): void
    {
        $response->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('field', $field);
        $this->assertSame($expected, $response->json("errors.{$field}.0"));
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $response->json('message'));
        $this->assertDoesNotMatchRegularExpression('/\b(field|must|required|invalid)\b/i', $response->json('message'));
    }

    public function test_auth_routes(): void
    {
        $this->assertArabic($this->postJson('/api/student/register', []), 'full_name', 'حقل الاسم الكامل مطلوب.');
        $this->assertArabic($this->postJson('/api/patient/login', ['email' => 'not-an-email', 'password' => 'x']), 'email', 'يجب أن يكون البريد الإلكتروني عنوان بريد إلكتروني صحيحاً.');
        $this->assertArabic($this->postJson('/api/admin/login', ['email' => 'a@b.co']), 'password', 'حقل كلمة المرور مطلوب.');

        $u = $this->makeUniversity();
        $this->assertArabic($this->postJson('/api/student/register', [
            'full_name' => 'S', 'university_number' => '1', 'university_id' => $u->id, 'academic_year' => '5th', 'phone' => '0', 'email' => 'sara@xx.co', 'password' => 'Sara@XX.co',
        ]), 'password', 'يجب ألا تكون كلمة المرور مطابقة للبريد الإلكتروني.');
    }

    public function test_summary_message_counts_the_other_errors_in_arabic(): void
    {
        $response = $this->postJson('/api/student/register', []);
        $this->assertSame('حقل الاسم الكامل مطلوب. (و 6 أخطاء أخرى)', $response->json('message'));
    }

    public function test_student_app_routes(): void
    {
        $student = $this->makeStudent();
        $course = $this->makeCourse($student->university);
        $sub = $this->makeSubscription($student, $course);
        Sanctum::actingAs($student, ['*'], 'student');

        $this->assertArabic($this->postJson("/api/app/v1/subscriptions/{$sub->id}/tasks", [
            'definition_id' => $course->taskDefinitions[0]->id, 'description' => 'short', 'required_patients' => 1,
        ]), 'description', 'يجب أن يكون عدد أحرف الوصف 10 أحرف على الأقل.');
        $this->assertArabic($this->postJson('/api/app/v1/activations', ['serial' => 'X', 'code' => 'Y', 'method' => 'fax', 'device_id' => 'd']),
            'method', 'قيمة طريقة التفعيل المختارة غير صالحة.');
        $this->assertArabic($this->postJson('/api/app/v1/bookings/1/reject', []), 'reason', 'حقل السبب مطلوب.');
    }

    public function test_patient_app_routes(): void
    {
        Sanctum::actingAs($this->makePatient(), ['*'], 'patient');

        $this->assertArabic($this->putJson('/api/app/v1/patient/profile', [
            'full_name' => 'H', 'age' => 130, 'gender' => 'female', 'phone' => '0', 'city' => 'C', 'condition_ids' => [],
        ]), 'age', 'يجب ألا تتجاوز قيمة العمر 120.');
        $this->assertArabic($this->getJson('/api/app/v1/patient/doctors?page_size=51'), 'page_size', 'يجب ألا تتجاوز قيمة حجم الصفحة 50.');
        $this->assertArabic($this->postJson('/api/app/v1/patient/bookings', []), 'task_id', 'حقل الحالة السريرية مطلوب.');
    }

    public function test_admin_routes(): void
    {
        $this->actingAsAdmin();

        $this->assertArabic($this->postJson('/api/admin/universities', ['name' => 'U', 'city' => 'C', 'prefix' => 'lower']), 'prefix', 'صيغة البادئة غير صحيحة.');
        $this->assertArabic($this->postJson('/api/admin/admins', ['full_name' => 'A', 'email' => 'a@x.co', 'role' => 'king', 'password' => 'a-long-password-1']),
            'role', 'قيمة الدور المختارة غير صالحة.');
    }

    public function test_every_rule_and_field_used_by_a_controller_has_an_arabic_translation(): void
    {
        $rules = [];
        $fields = [];
        foreach (File::allFiles(app_path('Http/Controllers')) as $file) {
            $php = $file->getContents();
            preg_match_all("/'([a-z_.*]+)' => (?:\\[|'|\\\$this->|\"|config)/", $php, $m);
            $fields = array_merge($fields, $m[1]);
            preg_match_all("/'((?:[a-z_]+(?::[^'|]*)?\\|?)+)'/", $php, $r);
            foreach ($r[1] as $chain) {
                foreach (explode('|', $chain) as $rule) {
                    $rules[] = explode(':', $rule)[0];
                }
            }
        }
        $known = trans('validation', [], 'ar');
        $ruleNames = array_keys(trans('validation', [], 'en'));
        $meta = ['sometimes', 'nullable', 'bail', 'password', 'current_password']; // also field names
        $missingRules = array_values(array_unique(array_filter($rules, fn ($r) => in_array($r, $ruleNames, true) && ! in_array($r, $meta, true) && ! array_key_exists($r, $known))));
        $this->assertSame([], $missingRules, 'rules without an Arabic message');

        $request = array_filter(array_unique($fields), fn ($f) => ! str_contains($f, '.') || str_ends_with($f, '.*'));
        $ignore = ['message', 'data', 'meta', 'success', 'url_path', 'download_url', 'download_path', 'revoked_tokens', 'logged_out', 'filename', 'content', 'total', 'none', 'self', 'one_time', 'inline', 'nosniff', 'forbidden', 'id', 'admin', 'batch', 'tasks.*', 'condition_ids.*', 'images.*', 'retry_after', 'expires_at', 'created_at', 'verified', 'rejected', 'pending', 'open', 'closed', 'accepted', 'last_page', 'filter', 'url', 'credit_owed', 'overdue', 'confirm'];
        $missing = array_values(array_filter($request, fn ($f) => ! in_array($f, $ignore, true) && ! array_key_exists($f, $known['attributes'])));
        $this->assertSame([], $missing, 'request fields without an Arabic name');
    }
}
