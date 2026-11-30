<?php

namespace Tests\Feature\Admin;

use App\Events\ReportActionTaken;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\MedicalCondition;
use App\Models\PatientReport;
use App\Models\University;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPeople;
use Tests\TestCase;

class PatientReportTest extends TestCase
{
    use BuildsPeople;
    use RefreshDatabase;

    private University $university;

    protected function setUp(): void
    {
        parent::setUp();
        $this->university = $this->makeUniversity(['name' => 'Damascus']);
    }

    // ---- patients ------------------------------------------------------------------

    public function test_stats(): void
    {
        $this->actingAsAdmin('support');
        $student = $this->student($this->university);
        $a = $this->patient();
        $this->patient();

        $this->booking($student, $a, ['status' => 'pending']);
        $this->booking($student, $a, ['status' => 'accepted']);
        $this->booking($student, $a, ['status' => 'done']);
        $this->booking($student, $a, ['status' => 'expired', 'expires_at' => now()->subDays(2)]);
        $this->booking($student, $a, ['status' => 'expired', 'expires_at' => now()->subDays(9)]); // outside the window
        $open = $this->booking($student, $a, ['status' => 'cancelled']);
        $this->report($open);
        $this->report($open, ['status' => 'closed']);

        $this->getJson('/api/admin/patients/stats')
            ->assertOk()
            ->assertExactJson(['registered_patients' => 2, 'active_bookings' => 2, 'expired_last_7_days' => 1, 'open_reports' => 1]);
    }

    public function test_patient_list_rows(): void
    {
        $this->actingAsAdmin('support');
        $student = $this->student($this->university);
        $patient = $this->patient(['full_name' => 'Huda', 'city' => 'Homs', 'other_conditions_note' => 'Penicillin']);
        $patient->medicalConditions()->attach([
            MedicalCondition::create(['name' => 'Diabetes'])->id,
            MedicalCondition::create(['name' => 'Heart disease'])->id,
        ]);
        $this->booking($student, $patient, ['status' => 'done', 'created_at' => now()->subDays(3)]);
        // The count is derived from bookings: only the patient's OWN cancellations this month.
        $own = ['status' => 'cancelled', 'cancelled_by' => 'patient', 'cancelled_at' => now()];
        $this->booking($student, $patient, $own + ['created_at' => now()->subDays(2)]);
        $this->booking($student, $patient, $own + ['created_at' => now()->subDays(2)]);
        $this->booking($student, $patient, ['status' => 'cancelled', 'cancelled_by' => 'student', 'cancelled_at' => now(), 'created_at' => now()->subDays(2)]);
        $this->booking($student, $patient, ['status' => 'cancelled', 'cancelled_by' => 'patient', 'cancelled_at' => now()->subMonths(2), 'created_at' => now()->subMonths(2)]);
        $this->booking($student, $patient, $own + ['created_at' => now()->subDay()]);
        $calm = $this->patient(['full_name' => 'Ali']);
        $this->booking($student, $calm, ['status' => 'expired', 'expires_at' => now()->subHour(), 'created_at' => now()->subDays(3)]);
        $this->booking($student, $calm, ['status' => 'rejected', 'created_at' => now()->subDays(3)]);

        $rows = collect($this->getJson('/api/admin/patients')->assertOk()->json('data'))->keyBy('full_name');

        $this->assertSame('Homs', $rows['Huda']['city']);
        $this->assertEqualsCanonicalizing(['Diabetes', 'Heart disease'], $rows['Huda']['medical_alerts']);
        $this->assertSame('Penicillin', $rows['Huda']['other_conditions_note']);
        $this->assertSame('cancelled', $rows['Huda']['last_booking_status']);
        $this->assertSame(['count' => 3, 'limit' => 3, 'label' => '3/3'], $rows['Huda']['monthly_cancellations']);
        $this->assertTrue($rows['Huda']['cancellation_limit_reached']);

        $this->assertSame([], $rows['Ali']['medical_alerts']);
        $this->assertSame('rejected', $rows['Ali']['last_booking_status']);
        $this->assertSame(['count' => 0, 'limit' => 3, 'label' => '0/3'], $rows['Ali']['monthly_cancellations']);
        $this->assertFalse($rows['Ali']['cancellation_limit_reached']);
        $this->assertArrayNotHasKey('password', $rows['Ali']);

        $this->getJson('/api/admin/patients?q=Huda')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/patients?q=Homs')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/patients?page_size=1')->assertJsonPath('meta.last_page', 2);
    }

    public function test_patient_list_has_no_n_plus_one(): void
    {
        $this->actingAsAdmin();
        $student = $this->student($this->university);
        $condition = MedicalCondition::create(['name' => 'Diabetes']);
        $make = function (int $n) use ($student, $condition) {
            foreach (range(1, $n) as $i) {
                $p = $this->patient();
                $p->medicalConditions()->attach($condition->id);
                $this->booking($student, $p);
            }
        };

        $make(2);
        $few = $this->countQueries(fn () => $this->getJson('/api/admin/patients')->assertOk());
        $make(10);
        $many = $this->countQueries(fn () => $this->getJson('/api/admin/patients')->assertOk());

        $this->assertSame($few, $many);
    }

    // ---- reports ----------------------------------------------------------------------

    public function test_report_list_and_detail(): void
    {
        $this->actingAsAdmin('support');
        $student = $this->student($this->university, ['full_name' => 'Omar']);
        $patient = $this->patient(['full_name' => 'Huda']);
        $booking = $this->booking($student, $patient, ['status' => 'accepted']);
        $old = $this->report($booking, ['created_at' => now()->subDays(2), 'status' => 'closed']);
        $new = $this->report($booking, ['note' => 'Rude on the phone', 'type' => 'behaviour']);

        $this->getJson('/api/admin/reports')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('open_count', 1)
            ->assertJsonPath('data.0.id', $new->id) // newest first
            ->assertJsonPath('data.0.patient', ['id' => $patient->id, 'full_name' => 'Huda'])
            ->assertJsonPath('data.0.student', ['id' => $student->id, 'full_name' => 'Omar'])
            ->assertJsonPath('data.0.booking', ['id' => $booking->id, 'status' => 'accepted']);
        $this->getJson('/api/admin/reports?status=closed')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $old->id);
        $this->getJson('/api/admin/reports?status=other')->assertStatus(422)->assertJsonPath('field', 'status');

        $this->getJson("/api/admin/reports/{$new->id}")
            ->assertOk()
            ->assertJsonPath('note', 'Rude on the phone')
            ->assertJsonPath('type', 'behaviour')
            ->assertJsonPath('student.university.name', 'Damascus')
            ->assertJsonPath('student.card_visibility', true)
            ->assertJsonPath('booking.status', 'accepted')
            ->assertJsonPath('actions', []);
    }

    public function test_warn_keeps_report_open_and_records_the_action(): void
    {
        Event::fake([ReportActionTaken::class]);
        $admin = $this->actingAsAdmin('support');
        $report = $this->report($this->booking($this->student($this->university), $this->patient()));

        $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => 'warn'])
            ->assertOk()
            ->assertJsonPath('status', 'open')
            ->assertJsonPath('actions.0.action', 'WARN')
            ->assertJsonPath('actions.0.admin_id', $admin->id)
            ->assertJsonPath('actions.0.admin_name', $admin->full_name)
            ->assertJsonPath('actions.0.at', fn ($v) => $v !== null)
            ->assertJsonPath('student.card_visibility', true);

        // A second WARN is fine: the report is still open.
        $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => 'WARN'])->assertOk()->assertJsonCount(2, 'actions');

        Event::assertDispatchedTimes(ReportActionTaken::class, 2);
        $this->assertSame(2, AuditLog::where('action', 'report.action_taken')->count());
    }

    public function test_hide_card_hides_the_student_and_closes(): void
    {
        Event::fake([ReportActionTaken::class]);
        $this->actingAsAdmin('auditor');
        $student = $this->student($this->university);
        $report = $this->report($this->booking($student, $this->patient()));

        $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => 'HIDE_CARD'])
            ->assertOk()
            ->assertJsonPath('status', 'closed')
            ->assertJsonPath('student.card_visibility', false);

        $this->assertFalse($student->fresh()->card_visibility);
        Event::assertDispatched(ReportActionTaken::class, fn ($e) => $e->action === 'HIDE_CARD' && $e->studentId === $student->id);
    }

    public function test_close_closes_and_any_action_on_a_closed_report_is_409(): void
    {
        Event::fake([ReportActionTaken::class]);
        $this->actingAsAdmin();
        $student = $this->student($this->university);
        $report = $this->report($this->booking($student, $this->patient()));

        $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => 'CLOSE'])
            ->assertOk()->assertJsonPath('status', 'closed')->assertJsonPath('student.card_visibility', true);

        foreach (['WARN', 'HIDE_CARD', 'CLOSE'] as $action) {
            $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => $action])
                ->assertStatus(409)->assertJsonPath('code', 'report_closed');
        }

        $this->assertCount(1, $report->fresh()->actions);
        $this->assertTrue($student->fresh()->card_visibility, 'a refused HIDE_CARD must not hide the card');
        Event::assertDispatchedTimes(ReportActionTaken::class, 1);
    }

    public function test_invalid_action_is_422(): void
    {
        $this->actingAsAdmin();
        $report = $this->report($this->booking($this->student($this->university), $this->patient()));

        foreach (['CANCEL_BOOKING', 'DELETE', '', null] as $action) {
            $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => $action])
                ->assertStatus(422)->assertJsonPath('field', 'action');
        }
        $this->assertNull($report->fresh()->actions);
    }

    public function test_report_actions_never_touch_the_booking(): void
    {
        $this->actingAsAdmin();
        $booking = $this->booking($this->student($this->university), $this->patient(), ['status' => 'accepted']);
        $before = DB::table('bookings')->where('id', $booking->id)->first();

        foreach ([['WARN'], ['HIDE_CARD']] as [$action]) {
            $report = $this->report($booking);
            $this->travel(1)->minutes();
            $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => $action])->assertOk();
        }

        $this->assertEquals($before, DB::table('bookings')->where('id', $booking->id)->first());
    }

    public function test_no_admin_route_can_change_a_booking(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/admin'));

        $bookingWrites = $routes->filter(fn ($r) => str_contains($r->uri(), 'booking')
            && array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']));

        $this->assertCount(0, $bookingWrites, 'Hard rule: no admin endpoint may cancel, delete or edit a booking');
    }

    // ---- roles -----------------------------------------------------------------------

    public static function roles(): array
    {
        return [['super_admin'], ['auditor'], ['support']];
    }

    #[DataProvider('roles')]
    public function test_every_role_can_use_patient_and_report_endpoints(string $role): void
    {
        Event::fake([ReportActionTaken::class]);
        $this->actingAsAdmin($role);
        $report = $this->report($this->booking($this->student($this->university), $this->patient()));

        $this->getJson('/api/admin/patients/stats')->assertOk();
        $this->getJson('/api/admin/patients')->assertOk();
        $this->getJson('/api/admin/reports')->assertOk();
        $this->getJson("/api/admin/reports/{$report->id}")->assertOk();
        $this->postJson("/api/admin/reports/{$report->id}/actions", ['action' => 'CLOSE'])->assertOk();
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
