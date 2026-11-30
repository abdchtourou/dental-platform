<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Card;
use App\Models\Subscription;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsBatches;
use Tests\Concerns\BuildsPeople;
use Tests\TestCase;

class StudentSupportTest extends TestCase
{
    use BuildsBatches;
    use BuildsPeople;
    use RefreshDatabase;

    private University $university;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        $this->university = $this->makeUniversity(['name' => 'Damascus', 'prefix' => 'DM']);
    }

    // ---- list ------------------------------------------------------------------------

    public function test_list_search_filters_and_pagination(): void
    {
        $this->actingAsAdmin('support');
        $other = $this->makeUniversity(['name' => 'Aleppo']);
        $this->student($this->university, ['full_name' => 'Sara Haddad', 'university_number' => '2021-777', 'phone' => '0933111222']);
        $this->student($this->university, ['full_name' => 'Omar', 'eligibility_status' => 'pending']);
        $this->student($other, ['full_name' => 'Lina', 'eligibility_status' => 'rejected']);

        $this->getJson('/api/admin/students')
            ->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonStructure(['data' => [['id', 'full_name', 'university' => ['id', 'name'], 'university_number', 'phone', 'eligibility_status']]]);

        $this->getJson('/api/admin/students?q=Haddad')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/students?q=2021-777')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/students?q=0933111')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/students?status=pending')->assertJsonPath('data.0.full_name', 'Omar');
        $this->getJson("/api/admin/students?university_id={$other->id}")->assertJsonPath('data.0.full_name', 'Lina');
        $this->getJson('/api/admin/students?status=nope')->assertStatus(422)->assertJsonPath('field', 'status');
        $this->getJson('/api/admin/students?page_size=2&page=2')->assertJsonCount(1, 'data');
    }

    // ---- detail ----------------------------------------------------------------------

    public function test_detail_shows_support_fields_and_subscriptions(): void
    {
        $this->actingAsAdmin('support');
        $student = $this->student($this->university, [
            'device_id' => 'device-abc', 'failed_attempts' => 3, 'frozen_until' => now()->addHour(),
            'card_visibility' => false, 'eligibility_status' => 'rejected', 'rejection_reason' => 'name_mismatch',
        ]);
        $endo = $this->course($this->university, ['name' => 'Endo']);
        $perio = $this->course($this->university, ['name' => 'Perio']);

        // One subscription from a real card, one manual.
        $tier = \App\Models\CardTier::create(['university_id' => $this->university->id, 'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 10, 'validity_days' => 180]);
        $this->actingAsAdmin();
        $batchId = $this->createBatch($this->university, $tier, 2)->json('id');
        $card = Card::where('batch_id', $batchId)->orderBy('serial_no')->first();
        $this->subscription($student, $endo, ['source' => 'card', 'card_id' => $card->id, 'manual_reason' => null, 'ticket_ref' => null]);
        $this->subscription($student, $perio, ['expires_at' => now()->subDay(), 'held' => true]);

        $patient = $this->patient();
        foreach (['pending', 'pending', 'done', 'cancelled'] as $status) {
            $this->booking($student, $patient, ['status' => $status]);
        }

        $this->actingAsAdmin('support');
        $response = $this->getJson("/api/admin/students/{$student->id}")
            ->assertOk()
            ->assertJsonPath('university', ['id' => $this->university->id, 'name' => 'Damascus'])
            ->assertJsonPath('device_id', 'device-abc')
            ->assertJsonPath('failed_attempts', ['count' => 3, 'max' => 5, 'label' => '3/5'])
            ->assertJsonPath('card_visibility', false)
            ->assertJsonPath('eligibility_status', 'rejected')
            ->assertJsonPath('rejection_reason', 'name_mismatch')
            ->assertJsonPath('frozen_until', fn ($v) => $v !== null)
            ->assertJsonPath('bookings_summary', ['total' => 4, 'cancelled' => 1, 'done' => 1, 'pending' => 2])
            ->assertJsonPath('manual_credits', ['count' => 1, 'your_cap' => 2, 'you_can_grant' => true, 'reasons' => \App\Services\Admin\StudentService::manualCreditReasons()])
            ->assertJsonCount(2, 'subscriptions');

        $subs = collect($response->json('subscriptions'))->keyBy(fn ($s) => $s['course']['name']);
        $this->assertSame('card', $subs['Endo']['source']);
        $this->assertSame('DM-000001', $subs['Endo']['card_serial']);
        $this->assertNull($subs['Endo']['ticket_ref']);
        $this->assertSame('manual', $subs['Perio']['source']);
        $this->assertSame('print_error', $subs['Perio']['manual_reason']);
        $this->assertSame('T-1', $subs['Perio']['ticket_ref']);
        $this->assertTrue($subs['Perio']['held']);
        $this->assertTrue($subs['Perio']['expired']);

        $body = $response->getContent();
        foreach (['password', 'secret-password', 'code_hash', 'activation_code', 'backup_code'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $body);
        }
    }

    public function test_detail_has_no_n_plus_one(): void
    {
        $this->actingAsAdmin();
        $student = $this->student($this->university);
        $patient = $this->patient();

        $this->subscription($student, $this->course($this->university));
        $this->booking($student, $patient);
        $few = $this->countQueries(fn () => $this->getJson("/api/admin/students/{$student->id}")->assertOk());

        foreach (range(1, 8) as $i) {
            $this->subscription($student, $this->course($this->university));
            $this->booking($student, $patient, ['status' => $i % 2 ? 'done' : 'rejected']);
        }
        $many = $this->countQueries(fn () => $this->getJson("/api/admin/students/{$student->id}")->assertOk()->assertJsonCount(9, 'subscriptions'));

        $this->assertSame($few, $many);
    }

    // ---- manual credits -----------------------------------------------------------

    public function test_manual_credit_creates_a_manual_subscription(): void
    {
        $admin = $this->actingAsAdmin('auditor');
        $student = $this->student($this->university);
        $course = $this->course($this->university, ['name' => 'Endo']);

        $this->postJson("/api/admin/students/{$student->id}/manual-credits", [
            'course_id' => $course->id, 'reason' => 'qr_unreadable', 'ticket_ref' => 'ZD-1234',
        ])->assertCreated()
            ->assertJsonPath('subscription.course', ['id' => $course->id, 'name' => 'Endo'])
            ->assertJsonPath('subscription.source', 'manual')
            ->assertJsonPath('subscription.manual_reason', 'qr_unreadable')
            ->assertJsonPath('subscription.ticket_ref', 'ZD-1234')
            ->assertJsonPath('manual_credits', ['count' => 1, 'your_cap' => null]);

        $sub = Subscription::sole();
        $this->assertNull($sub->card_id);
        $this->assertFalse($sub->held);
        $this->assertEqualsWithDelta(now()->addDays(180)->getTimestamp(), $sub->expires_at->getTimestamp(), 5);

        $log = AuditLog::where('action', 'student.manual_credit_granted')->sole();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('qr_unreadable', $log->reason);
        $this->assertSame('ZD-1234', $log->payload['ticket_ref']);
    }

    public function test_validity_days_come_from_config(): void
    {
        config(['students.manual_credit_validity_days' => 30]);
        $this->actingAsAdmin();
        $student = $this->student($this->university);

        $this->postJson("/api/admin/students/{$student->id}/manual-credits", [
            'course_id' => $this->course($this->university)->id, 'reason' => 'damaged_card', 'ticket_ref' => 'T',
        ])->assertCreated();

        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), Subscription::sole()->expires_at->getTimestamp(), 5);
    }

    public static function badCredits(): array
    {
        return [
            'no reason' => [['ticket_ref' => 'T'], 'reason'],
            'unknown reason' => [['reason' => 'lost_card', 'ticket_ref' => 'T'], 'reason'],
            'no ticket' => [['reason' => 'print_error'], 'ticket_ref'],
            'no course' => [['reason' => 'print_error', 'ticket_ref' => 'T', 'course_id' => null], 'course_id'],
        ];
    }

    #[DataProvider('badCredits')]
    public function test_manual_credit_validation(array $body, string $field): void
    {
        $this->actingAsAdmin();
        $student = $this->student($this->university);
        $course = $this->course($this->university);

        $this->postJson("/api/admin/students/{$student->id}/manual-credits", $body + ['course_id' => $course->id])
            ->assertStatus(422)->assertJsonPath('field', $field);
        $this->assertSame(0, Subscription::count());
    }

    public function test_course_must_belong_to_the_university_and_be_active(): void
    {
        $this->actingAsAdmin();
        $student = $this->student($this->university);
        $foreign = $this->course($this->makeUniversity());
        $inactive = $this->course($this->university, ['is_active' => false]);

        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $foreign->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertStatus(422)->assertJsonPath('code', 'course_not_in_university');
        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => 999999, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertStatus(422)->assertJsonPath('code', 'course_not_in_university');
        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $inactive->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertStatus(422)->assertJsonPath('code', 'course_inactive');

        $this->assertSame(0, Subscription::count());
    }

    public function test_course_already_held_is_409_but_expired_one_can_be_renewed(): void
    {
        $this->actingAsAdmin();
        $student = $this->student($this->university);
        $held = $this->course($this->university);
        $expired = $this->course($this->university);
        $this->subscription($student, $held, ['source' => 'card', 'manual_reason' => null, 'ticket_ref' => null]);
        $this->subscription($student, $expired, ['source' => 'card', 'manual_reason' => null, 'ticket_ref' => null, 'expires_at' => now()->subMinute()]);

        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $held->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertStatus(409)->assertJsonPath('code', 'course_already_held');
        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $expired->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertCreated();
    }

    public function test_support_is_capped_at_two_manual_credits_per_student(): void
    {
        $student = $this->student($this->university);
        $courses = collect(range(1, 4))->map(fn () => $this->course($this->university));
        $grant = fn ($course) => $this->postJson("/api/admin/students/{$student->id}/manual-credits", [
            'course_id' => $course->id, 'reason' => 'print_error', 'ticket_ref' => "T-{$course->id}",
        ]);

        $this->actingAsAdmin('support');
        $grant($courses[0])->assertCreated()->assertJsonPath('manual_credits', ['count' => 1, 'your_cap' => 2]);
        $grant($courses[1])->assertCreated()->assertJsonPath('manual_credits.count', 2);
        $grant($courses[2])
            ->assertStatus(403)
            ->assertJsonPath('code', 'manual_credit_cap_reached')
            ->assertJsonPath('cap', 2)->assertJsonPath('count', 2)
            ->assertJsonPath('message', trans('admin.manual_credit_cap_reached', ['count' => 2, 'cap' => 2], 'ar'));

        // Another support agent hits the same cap: it's per student, not per agent.
        $this->actingAsAdmin('support');
        $grant($courses[2])->assertStatus(403);
        $this->getJson("/api/admin/students/{$student->id}")->assertJsonPath('manual_credits.you_can_grant', false);

        // Auditor and super admin are not capped.
        $this->actingAsAdmin('auditor');
        $grant($courses[2])->assertCreated();
        $this->actingAsAdmin('super_admin');
        $grant($courses[3])->assertCreated();

        $this->assertSame(4, Subscription::where('source', 'manual')->count());
    }

    public function test_cap_counts_manual_credits_from_any_admin_but_not_card_ones(): void
    {
        $student = $this->student($this->university);
        $this->subscription($student, $this->course($this->university), ['source' => 'card', 'manual_reason' => null, 'ticket_ref' => null]);
        $this->subscription($student, $this->course($this->university)); // manual, granted earlier by anyone

        $this->actingAsAdmin('support');
        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $this->course($this->university)->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertCreated()->assertJsonPath('manual_credits.count', 2);
        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $this->course($this->university)->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertStatus(403);
    }

    public function test_cap_comes_from_the_permissions_config(): void
    {
        config(['admin_permissions.limits.manual_credits_per_student.support' => 1]);
        $student = $this->student($this->university);

        $this->actingAsAdmin('support');
        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $this->course($this->university)->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])->assertCreated();
        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $this->course($this->university)->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])->assertStatus(403);
    }

    public function test_student_verified_is_shown_but_not_required(): void
    {
        $this->actingAsAdmin('support');
        $pending = $this->student($this->university, ['eligibility_status' => 'pending']);
        $verified = $this->student($this->university);

        $this->getJson("/api/admin/students/{$pending->id}")->assertJsonPath('student_verified', false);
        $this->getJson("/api/admin/students/{$verified->id}")->assertJsonPath('student_verified', true);

        $this->postJson("/api/admin/students/{$pending->id}/manual-credits", ['course_id' => $this->course($this->university)->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertCreated()->assertJsonPath('student_verified', false);
        $this->postJson("/api/admin/students/{$verified->id}/manual-credits", ['course_id' => $this->course($this->university)->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])
            ->assertCreated()->assertJsonPath('student_verified', true);
    }

    // ---- card visibility ----------------------------------------------------------

    public function test_card_visibility_can_be_toggled_and_is_audited(): void
    {
        $admin = $this->actingAsAdmin('auditor');
        $student = $this->student($this->university, ['card_visibility' => false]); // e.g. after HIDE_CARD

        $this->postJson("/api/admin/students/{$student->id}/card-visibility", ['visible' => true, 'reason' => 'Report resolved by phone'])
            ->assertOk()->assertExactJson(['student_id' => $student->id, 'card_visibility' => true]);
        $this->assertTrue($student->fresh()->card_visibility);

        $log = AuditLog::where('action', 'student.card_visibility_changed')->sole();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('Report resolved by phone', $log->reason);
        $this->assertSame(['before' => ['card_visibility' => false], 'after' => ['card_visibility' => true]], $log->payload);

        $this->postJson("/api/admin/students/{$student->id}/card-visibility", ['visible' => false])
            ->assertOk()->assertJsonPath('card_visibility', false);
    }

    public function test_card_visibility_409_when_nothing_changes(): void
    {
        $this->actingAsAdmin();
        $student = $this->student($this->university); // visible by default

        $this->postJson("/api/admin/students/{$student->id}/card-visibility", ['visible' => true])
            ->assertStatus(409)->assertJsonPath('code', 'card_visibility_unchanged');
        $this->postJson("/api/admin/students/{$student->id}/card-visibility", [])
            ->assertStatus(422)->assertJsonPath('field', 'visible');
        $this->assertSame(0, AuditLog::count());
    }

    #[DataProvider('roles')]
    public function test_card_visibility_roles(string $role): void
    {
        $this->actingAsAdmin($role);
        $student = $this->student($this->university);

        $response = $this->postJson("/api/admin/students/{$student->id}/card-visibility", ['visible' => false]);

        $role === 'support'
            ? $response->assertStatus(403)->assertJsonPath('code', 'forbidden')
            : $response->assertOk();
        $this->assertSame($role === 'support', $student->fresh()->card_visibility);
    }

    // ---- change university --------------------------------------------------------

    public function test_change_university_holds_all_subscriptions(): void
    {
        $admin = $this->actingAsAdmin('support');
        $student = $this->student($this->university);
        $this->subscription($student, $this->course($this->university));
        $this->subscription($student, $this->course($this->university), ['source' => 'card', 'manual_reason' => null, 'ticket_ref' => null, 'held' => true]);
        $target = $this->makeUniversity(['name' => 'Homs']);

        $this->postJson("/api/admin/students/{$student->id}/change-university", ['university_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('university', ['id' => $target->id, 'name' => 'Homs'])
            ->assertJsonPath('from_university_id', $this->university->id)
            ->assertJsonPath('held_count', 2);

        $this->assertSame($target->id, $student->fresh()->university_id);
        $this->assertSame(2, Subscription::where('held', true)->count());
        $this->assertSame(2, Subscription::count(), 'subscriptions are held, never deleted');

        $log = AuditLog::where('action', 'student.university_changed')->sole();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame(['from_university_id' => $this->university->id, 'to_university_id' => $target->id, 'held_count' => 2], $log->payload);
    }

    public function test_change_university_without_subscriptions_just_moves(): void
    {
        $this->actingAsAdmin();
        $student = $this->student($this->university);
        $target = $this->makeUniversity();

        $this->postJson("/api/admin/students/{$student->id}/change-university", ['university_id' => $target->id])
            ->assertOk()->assertJsonPath('held_count', 0);
        $this->assertSame($target->id, $student->fresh()->university_id);
    }

    public function test_change_university_validation(): void
    {
        $this->actingAsAdmin();
        $student = $this->student($this->university);

        $this->postJson("/api/admin/students/{$student->id}/change-university", ['university_id' => $this->university->id])
            ->assertStatus(422)->assertJsonPath('code', 'same_university')->assertJsonPath('field', 'university_id');
        $this->postJson("/api/admin/students/{$student->id}/change-university", ['university_id' => 999999])
            ->assertStatus(422)->assertJsonPath('field', 'university_id');
        $this->postJson("/api/admin/students/{$student->id}/change-university", [])
            ->assertStatus(422)->assertJsonPath('field', 'university_id');

        $this->assertSame(0, AuditLog::count());
    }

    // ---- roles & hard rule ---------------------------------------------------------

    public static function roles(): array
    {
        return [['super_admin'], ['auditor'], ['support']];
    }

    #[DataProvider('roles')]
    public function test_every_role_can_use_student_support(string $role): void
    {
        $this->actingAsAdmin($role);
        $student = $this->student($this->university);

        $this->getJson('/api/admin/students')->assertOk();
        $this->getJson("/api/admin/students/{$student->id}")->assertOk();
        $this->postJson("/api/admin/students/{$student->id}/manual-credits", ['course_id' => $this->course($this->university)->id, 'reason' => 'print_error', 'ticket_ref' => 'T'])->assertCreated();
        $this->postJson("/api/admin/students/{$student->id}/change-university", ['university_id' => $this->makeUniversity()->id])->assertOk();
    }

    private function countQueries(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
