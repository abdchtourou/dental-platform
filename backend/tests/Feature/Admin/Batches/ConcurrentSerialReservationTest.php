<?php

namespace Tests\Feature\Admin\Batches;

use App\Services\Cards\BatchExportStore;
use App\Services\Cards\BatchSecretStore;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Real concurrency checks (opt-in): serial ranges, deliver, export, payments, verification
 * decisions, the support manual-credit cap, report actions, the last super admin and fraud reviews.
 *
 * SQLite (used by the normal suite) ignores lockForUpdate, so these tests run
 * several PHP processes in parallel against a SEPARATE, throwaway MySQL database:
 *
 *   mysql -uroot -p -e "CREATE DATABASE dental_platform_concurrency_test"
 *   CONCURRENCY_TEST_DB=dental_platform_concurrency_test php artisan test --group=concurrency
 *
 * The database is wiped (migrate:fresh) on every test. Never point it at real data.
 */
#[Group('concurrency')]
class ConcurrentSerialReservationTest extends TestCase
{
    private const PROCESSES = 8;

    private const BATCHES_PER_PROCESS = 6;

    private Connection $db;

    private string $database;

    private int $adminId;

    private int $universityId;

    private int $tierId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->database = (string) env('CONCURRENCY_TEST_DB');
        if ($this->database === '') {
            $this->markTestSkipped('Set CONCURRENCY_TEST_DB to a throwaway MySQL database to run this test.');
        }

        config(['database.connections.concurrency' => array_merge(config('database.connections.mysql'), ['database' => $this->database])]);
        $this->db = DB::connection('concurrency');
        Artisan::call('migrate:fresh', ['--database' => 'concurrency', '--force' => true]);

        $now = now();
        $this->adminId = $this->db->table('admins')->insertGetId(['full_name' => 'SA', 'email' => 'sa@concurrency.test', 'password' => Hash::make('x'), 'role' => 'super_admin', 'created_at' => $now, 'updated_at' => $now]);
        $this->universityId = $this->db->table('universities')->insertGetId(['name' => 'Concurrency U', 'city' => 'X', 'prefix' => 'CC', 'created_at' => $now, 'updated_at' => $now]);
        $this->tierId = $this->db->table('card_tiers')->insertGetId(['university_id' => $this->universityId, 'name' => 'T', 'course_count' => 1, 'price' => 100, 'office_commission' => 10, 'validity_days' => 180, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function test_parallel_creations_get_disjoint_contiguous_ranges(): void
    {
        $results = $this->runParallel(fn () => ['create', $this->universityId, $this->tierId, self::BATCHES_PER_PROCESS]);

        foreach ($results as $i => $result) {
            $this->assertSame(0, $result->exitCode(), "process {$i} failed: ".substr($result->errorOutput().$result->output(), 0, 500));
        }

        $ranges = $this->db->table('batches')->orderBy('serial_start')->get(['serial_start', 'quantity'])
            ->map(fn ($b) => [(int) $b->serial_start, (int) $b->serial_start + (int) $b->quantity - 1])->all();

        $this->assertCount(self::PROCESSES * self::BATCHES_PER_PROCESS, $ranges);
        $this->assertSame(1, $ranges[0][0]);
        for ($i = 1; $i < count($ranges); $i++) {
            $this->assertSame($ranges[$i - 1][1] + 1, $ranges[$i][0], 'ranges overlap or leave a gap at index '.$i);
        }

        $nextSerial = (int) $this->db->table('universities')->where('id', $this->universityId)->value('next_serial');
        $this->assertSame(end($ranges)[1] + 1, $nextSerial);
        $this->assertSame(count($ranges), $this->db->table('batches')->distinct()->count('code'));
    }

    public function test_parallel_deliveries_of_one_batch_create_exactly_one_ledger_entry(): void
    {
        $officeId = $this->db->table('offices')->insertGetId(['university_id' => $this->universityId, 'name' => 'Prepaid', 'deal_type' => 'prepaid', 'created_at' => now(), 'updated_at' => now()]);
        $batchId = $this->insertBatch('printed', ['exported_at' => now()]);

        $results = $this->runParallel(fn () => ['deliver', $batchId, $officeId]);

        $this->assertExactlyOneWinner($results, 'invalid_batch_state');
        $this->assertSame(1, $this->db->table('ledger_entries')->count());
        $this->assertSame(50 * (100 - 10), (int) $this->db->table('ledger_entries')->value('amount'));
        $this->assertSame(1, $this->db->table('audit_logs')->where('action', 'batch.delivered')->count());
        $this->assertSame('delivered', $this->db->table('batches')->where('id', $batchId)->value('state'));
    }

    public function test_parallel_exports_of_one_batch_succeed_exactly_once(): void
    {
        $batchId = $this->insertBatch('generated');
        $secrets = app(BatchSecretStore::class);
        $exports = app(BatchExportStore::class);
        $secrets->put($batchId, [[1, 'TESTACTIVATIONCODE000001', 'TEST-BACK-UP01']]); // dummy codes, real disk

        try {
            $results = $this->runParallel(fn () => ['export', $batchId]);

            $this->assertExactlyOneWinner($results, 'batch_already_exported');
            $this->assertSame(1, $this->db->table('audit_logs')->where('action', 'batch.exported')->count());
            $this->assertSame('printed', $this->db->table('batches')->where('id', $batchId)->value('state'));
            $this->assertFalse($secrets->exists($batchId), 'secrets deleted after the winning export');
            $this->assertTrue($exports->exists($batchId), 'losers must not delete the winner\'s file');
        } finally {
            $secrets->delete($batchId);
            $exports->delete($batchId);
        }
    }

    public function test_parallel_payments_with_the_same_receipt_succeed_exactly_once(): void
    {
        // Two different offices, so the office row lock does not serialize them:
        // only the unique index on receipt_no can stop the duplicate.
        $officeA = $this->db->table('offices')->insertGetId(['university_id' => $this->universityId, 'name' => 'A', 'deal_type' => 'prepaid', 'created_at' => now(), 'updated_at' => now()]);
        $officeB = $this->db->table('offices')->insertGetId(['university_id' => $this->universityId, 'name' => 'B', 'deal_type' => 'prepaid', 'created_at' => now(), 'updated_at' => now()]);

        $results = $this->runParallel(fn (int $i) => ['payment', $i % 2 ? $officeA : $officeB, 1000, 'RCPT-RACE-1']);

        $this->assertExactlyOneWinner($results, 'receipt_already_used');
        $this->assertSame(1, $this->db->table('ledger_entries')->where('receipt_no', 'RCPT-RACE-1')->count());
        $this->assertSame(1, $this->db->table('audit_logs')->where('action', 'office.payment_recorded')->count());
        $this->assertSame(1, $this->db->table('offices')->whereNotNull('last_settlement_at')->count(), 'losers must not touch last_settlement_at');
    }

    public function test_parallel_decisions_on_one_request_succeed_exactly_once(): void
    {
        $now = now();
        $studentId = $this->db->table('students')->insertGetId([
            'full_name' => 'Race', 'university_number' => 'R-1', 'university_id' => $this->universityId, 'academic_year_id' => $this->yearId(),
            'phone' => '0', 'email' => 'race@concurrency.test', 'password' => 'x', 'eligibility_status' => 'pending',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $requestId = $this->db->table('verification_requests')->insertGetId([
            'student_id' => $studentId, 'document_type' => 'university_id', 'document_path' => 'none.png',
            'submitted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $results = $this->runParallel(fn (int $i) => ['decide', $requestId, $i % 2 ? 'approved' : 'rejected']);

        $this->assertExactlyOneWinner($results, 'verification_already_decided');
        $decision = $this->db->table('verification_requests')->where('id', $requestId)->value('decision');
        $status = $this->db->table('students')->where('id', $studentId)->value('eligibility_status');
        $this->assertSame($decision === 'approved' ? 'verified' : 'rejected', $status, 'student state must match the winning decision');
        $this->assertSame(1, $this->db->table('audit_logs')->where('action', 'verification.decided')->count());
    }

    public function test_parallel_manual_credits_by_support_never_exceed_the_cap(): void
    {
        $supportId = $this->insertAdmin('support');
        $studentId = $this->insertStudent();
        $courseIds = [];
        for ($i = 0; $i < self::PROCESSES; $i++) { // a different course per request: only the cap can refuse
            $courseIds[] = $this->db->table('courses')->insertGetId(['university_id' => $this->universityId, 'name' => "C{$i}", 'academic_year_id' => $this->yearId(), 'created_at' => now(), 'updated_at' => now()]);
        }

        $results = $this->runParallel(fn (int $i) => ['credit', $studentId, $courseIds[$i]], $supportId);

        $wins = count(array_filter($results, fn ($r) => $r->exitCode() === 0));
        foreach ($results as $i => $r) {
            $this->assertNotSame(1, $r->exitCode(), "process {$i} crashed: ".substr($r->errorOutput(), 0, 400));
            if ($r->exitCode() === 3) {
                $this->assertSame('manual_credit_cap_reached', trim($r->output()));
            }
        }
        $this->assertSame(2, $wins, 'exactly the cap (2) may succeed');
        $this->assertSame(2, $this->db->table('subscriptions')->where('student_id', $studentId)->where('source', 'manual')->count());
    }

    public function test_parallel_closing_actions_on_one_report_succeed_exactly_once(): void
    {
        $reportId = $this->insertReport();

        $results = $this->runParallel(fn (int $i) => ['report', $reportId, $i % 2 ? 'CLOSE' : 'HIDE_CARD']);

        $this->assertExactlyOneWinner($results, 'report_closed');
        $actions = json_decode($this->db->table('patient_reports')->where('id', $reportId)->value('actions'), true);
        $this->assertCount(1, $actions);
        $this->assertSame('closed', $this->db->table('patient_reports')->where('id', $reportId)->value('status'));
    }

    public function test_parallel_warnings_are_all_recorded(): void
    {
        // WARN keeps the report open, so every request succeeds; without the row lock
        // concurrent read-modify-write of the actions JSON would lose entries.
        $reportId = $this->insertReport();

        $results = $this->runParallel(fn () => ['report', $reportId, 'WARN']);

        foreach ($results as $i => $r) {
            $this->assertSame(0, $r->exitCode(), "process {$i}: ".substr($r->errorOutput().$r->output(), 0, 400));
        }
        $actions = json_decode($this->db->table('patient_reports')->where('id', $reportId)->value('actions'), true);
        $this->assertCount(self::PROCESSES, $actions, 'no WARN may be lost');
    }

    public function test_simultaneous_cross_demotions_keep_one_super_admin(): void
    {
        // Exactly two active super admins: the setUp admin becomes an auditor.
        $this->db->table('admins')->where('id', $this->adminId)->update(['role' => 'auditor']);
        $a = $this->insertAdmin('super_admin', 'a');
        $b = $this->insertAdmin('super_admin', 'b');

        // Half the requests: A demotes B. The other half: B demotes A. Each process loaded
        // its acting admin before the race, like a request authenticated a moment earlier.
        $results = $this->runParallelAs(function (int $i) use ($a, $b) {
            [$actor, $target] = $i % 2 ? [$a, $b] : [$b, $a];

            return [$actor, ['demote', $target]];
        });

        foreach ($results as $i => $r) {
            $this->assertContains($r->exitCode(), [0, 3], "process {$i} crashed: ".substr($r->errorOutput(), 0, 400));
            if ($r->exitCode() === 3) {
                $this->assertSame('last_super_admin', trim($r->output()), "process {$i}");
            }
        }
        $this->assertGreaterThanOrEqual(1, count(array_filter($results, fn ($r) => $r->exitCode() === 0)));
        $this->assertSame(1, $this->db->table('admins')->where('role', 'super_admin')->where('is_active', true)->count(),
            'at least (and here exactly) one active super admin must remain');
    }

    public function test_parallel_reviews_of_one_fraud_alert_succeed_exactly_once(): void
    {
        $alertId = $this->db->table('fraud_alerts')->insertGetId(['type' => 't', 'severity' => 'high', 'details' => 'd', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        $results = $this->runParallel(fn () => ['review', $alertId]);

        $this->assertExactlyOneWinner($results, 'alert_already_reviewed');
        $this->assertSame('reviewed', $this->db->table('fraud_alerts')->where('id', $alertId)->value('status'));
        $this->assertSame(1, $this->db->table('audit_logs')->where('action', 'fraud_alert.reviewed')->count());
    }

    public function test_parallel_activations_of_one_card_succeed_exactly_once(): void
    {
        [$cardId, $serial, $code, $officeId] = $this->insertDeliveredCard('consignment');
        $students = array_map(fn () => $this->insertStudent(), range(1, self::PROCESSES));

        $results = $this->runParallel(fn (int $i) => ['activate', $students[$i], $serial, $code, "device-{$i}"]);

        $this->assertExactlyOneWinner($results, 'USED_ALREADY');
        $winner = $this->db->table('cards')->where('id', $cardId)->value('activated_by');
        $this->assertContains((int) $winner, $students);
        $this->assertSame(2, $this->db->table('subscriptions')->where('card_id', $cardId)->count(), 'exactly one set of credits (course_count = 2)');
        $this->assertSame(1, $this->db->table('ledger_entries')->where('office_id', $officeId)->where('type', 'activation')->count());
        $this->assertSame(self::PROCESSES, $this->db->table('activation_attempts')->count(), 'every attempt recorded');
        $this->assertSame(1, $this->db->table('activation_attempts')->where('success', true)->count());
    }

    public function test_parallel_wrong_codes_never_exceed_five_counted_failures(): void
    {
        [, $serial] = $this->insertDeliveredCard('consignment');
        $studentId = $this->insertStudent();

        $results = $this->runParallel(fn (int $i) => ['activate', $studentId, $serial, "WRONGCODE{$i}", "device-{$i}"]);

        foreach ($results as $i => $r) {
            $this->assertSame(3, $r->exitCode(), "process {$i}: ".substr($r->errorOutput().$r->output(), 0, 300));
            $this->assertContains(trim($r->output()), ['CODE_INVALID', 'RATE_LIMITED']);
        }
        $counted = $this->db->table('activation_attempts')->where('student_id', $studentId)->where('counted', true)->count();
        $this->assertSame(5, $counted, 'never more than 5 counted failures');
        $this->assertSame(self::PROCESSES - 5, $this->db->table('activation_attempts')->where('failure_code', 'RATE_LIMITED')->count());
        $this->assertSame(5, (int) $this->db->table('students')->where('id', $studentId)->value('failed_attempts'));
    }

    // ---- helpers -------------------------------------------------------------

    /** A delivered card with a known activation code; returns [card id, serial, code, office id]. */
    private function insertDeliveredCard(string $dealType): array
    {
        $now = now();
        $this->db->table('card_tiers')->where('id', $this->tierId)->update(['course_count' => 2]);
        $officeId = $this->db->table('offices')->insertGetId(['university_id' => $this->universityId, 'name' => 'O', 'deal_type' => $dealType, 'created_at' => $now, 'updated_at' => $now]);
        $batchId = $this->insertBatch('delivered', ['exported_at' => $now, 'delivered_at' => $now, 'office_id' => $officeId]);

        $code = 'KNOWNCODE234567ABCDEFGHJK';
        $hasher = app(\App\Services\Cards\CardCodeHasher::class);
        $cardId = $this->db->table('cards')->insertGetId([
            'batch_id' => $batchId, 'serial_no' => 1, 'serial' => 'CC-000001',
            'activation_code_hash' => $hasher->hash($code), 'backup_code_hash' => $hasher->hash('BACKUP-CODE-0001'),
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return [$cardId, 'CC-000001', $code, $officeId];
    }

    /** Like runParallel, but each process picks its own acting admin: fn ($i) => [$adminId, [mode, ...args]]. */
    private function runParallelAs(callable $plan): array
    {
        $env = $this->childEnv();
        $script = base_path('tests/Support/concurrency_create_batches.php');
        $startAt = (string) (microtime(true) + 2.0);

        $results = Process::pool(function ($pool) use ($env, $script, $startAt, $plan) {
            for ($i = 0; $i < self::PROCESSES; $i++) {
                [$adminId, $modeArgs] = $plan($i);
                $mode = array_shift($modeArgs);
                $pool->env($env)->timeout(120)->command([PHP_BINARY, $script, $mode, $adminId, $startAt, ...$modeArgs]);
            }
        })->start()->wait()->collect()->all();

        $this->assertCount(self::PROCESSES, $results);

        return array_values($results);
    }

    private function insertAdmin(string $role, string $suffix = ''): int
    {
        return $this->db->table('admins')->insertGetId(['full_name' => $role.$suffix, 'email' => "{$role}{$suffix}@concurrency.test", 'password' => Hash::make('x'), 'role' => $role, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function childEnv(): array
    {
        return [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => $this->database,
            'QUEUE_CONNECTION' => 'null',   // card generation is not under test here
            'CARD_HASH_KEY' => config('cards.hash_key'),
            'LARGE_BATCH_THRESHOLD' => '100000',
        ];
    }

    private function insertStudent(): int
    {
        static $n = 0;
        $n++;

        return $this->db->table('students')->insertGetId([
            'full_name' => "S{$n}", 'university_number' => "N{$n}", 'university_id' => $this->universityId, 'academic_year_id' => $this->yearId(),
            'phone' => '0', 'email' => "s{$n}@concurrency.test", 'password' => 'x', 'eligibility_status' => 'verified',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertReport(): int
    {
        $now = now();
        $studentId = $this->insertStudent();
        $courseId = $this->db->table('courses')->insertGetId(['university_id' => $this->universityId, 'name' => 'C', 'academic_year_id' => $this->yearId(), 'created_at' => $now, 'updated_at' => $now]);
        $definitionId = $this->db->table('course_task_definitions')->insertGetId(['course_id' => $courseId, 'task_name' => 'T', 'patients_per_task' => 2, 'created_at' => $now, 'updated_at' => $now]);
        $subscriptionId = $this->db->table('subscriptions')->insertGetId(['student_id' => $studentId, 'course_id' => $courseId, 'source' => 'manual', 'expires_at' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        $taskId = $this->db->table('tasks')->insertGetId(['subscription_id' => $subscriptionId, 'definition_id' => $definitionId, 'description' => 'T', 'required_patients' => 2, 'created_at' => $now, 'updated_at' => $now]);
        $patientId = $this->db->table('patients')->insertGetId(['full_name' => 'P', 'age' => 30, 'gender' => 'male', 'phone' => '0', 'email' => 'p'.$studentId.'@concurrency.test', 'password' => 'x', 'city' => 'X', 'created_at' => $now, 'updated_at' => $now]);
        $bookingId = $this->db->table('bookings')->insertGetId(['task_id' => $taskId, 'patient_id' => $patientId, 'student_id' => $studentId, 'status' => 'pending', 'expires_at' => $now->copy()->addDay(), 'created_at' => $now, 'updated_at' => $now]);

        return $this->db->table('patient_reports')->insertGetId(['booking_id' => $bookingId, 'patient_id' => $patientId, 'student_id' => $studentId, 'type' => 'student_no_show', 'note' => 'x', 'status' => 'open', 'created_at' => $now, 'updated_at' => $now]);
    }

    private function insertBatch(string $state, array $extra = []): int
    {
        $id = $this->db->table('batches')->insertGetId($extra + [
            'code' => 'tmp', 'university_id' => $this->universityId, 'tier_id' => $this->tierId,
            'quantity' => 50, 'serial_start' => 1, 'state' => $state, 'created_by' => $this->adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->db->table('batches')->where('id', $id)->update(['code' => sprintf('B-%04d', $id)]);

        return $id;
    }

    public function test_parallel_course_picks_on_two_credits_of_one_student_succeed_exactly_once(): void
    {
        $now = now();
        $studentId = $this->insertStudent();
        $courseId = $this->db->table('courses')->insertGetId(['university_id' => $this->universityId, 'name' => 'Pick me', 'academic_year_id' => $this->yearId(), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $subs = [];
        foreach ([1, 2] as $i) {
            $subs[] = $this->db->table('subscriptions')->insertGetId(['student_id' => $studentId, 'course_id' => null, 'source' => 'card', 'expires_at' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        }

        // Processes alternate between the two credits: without the student-row lock, one pick
        // per credit can pass the "already held" check at the same time.
        $results = $this->runParallel(fn ($i) => ['pick', $studentId, $subs[$i % 2], $courseId]);

        $codes = array_map(fn ($r) => $r->exitCode(), $results);
        foreach ($results as $i => $result) {
            $this->assertNotSame(1, $result->exitCode(), "process {$i} crashed: ".substr($result->errorOutput(), 0, 500));
            if ($result->exitCode() === 3) {
                $this->assertContains(trim($result->output()), ['course_already_held', 'course_already_chosen'], "process {$i} refused for the wrong reason");
            }
        }
        $this->assertSame(1, count(array_filter($codes, fn ($c) => $c === 0)), 'exactly one pick may succeed; exit codes: '.implode(',', $codes));
        $this->assertSame(1, $this->db->table('subscriptions')->where('student_id', $studentId)->where('course_id', $courseId)->count());
    }

    public function test_parallel_adds_of_one_template_succeed_exactly_once(): void
    {
        $now = now();
        $studentId = $this->insertStudent();
        $courseId = $this->db->table('courses')->insertGetId(['university_id' => $this->universityId, 'name' => 'C', 'academic_year_id' => $this->yearId(), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $subscriptionId = $this->db->table('subscriptions')->insertGetId(['student_id' => $studentId, 'course_id' => $courseId, 'source' => 'card', 'expires_at' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);

        // Three rounds, one template each, so the race really happens.
        foreach (['A', 'B', 'C'] as $name) {
            $definitionId = $this->db->table('course_task_definitions')->insertGetId(['course_id' => $courseId, 'task_name' => $name, 'patients_per_task' => 2, 'created_at' => $now, 'updated_at' => $now]);

            $results = $this->runParallel(fn () => ['addtask', $studentId, $subscriptionId, $definitionId]);

            $this->assertExactlyOneWinner($results, 'task_already_added');
            $this->assertSame(1, $this->db->table('tasks')->where('subscription_id', $subscriptionId)->where('definition_id', $definitionId)->count());
        }
    }

    // ---- bookings (Phase 11): lock order patient -> student -> subscription -> task -> booking ----

    public function test_parallel_bookings_of_the_last_seat_succeed_exactly_once(): void
    {
        [, $taskId] = $this->insertBookableTask(3);
        foreach (range(1, 2) as $i) { // 2 of 3 seats already held
            $this->insertBooking($taskId, $this->insertPatient(), 'accepted');
        }
        $patients = array_map(fn () => $this->insertPatient(), range(1, self::PROCESSES));

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn ($i) => ['book', $patients[$i], $taskId]));

        $this->assertExactlyOneWinner($results, 'task_unavailable');
        $holding = $this->db->table('bookings')->where('task_id', $taskId)
            ->where(fn ($q) => $q->whereIn('status', ['accepted', 'done'])->orWhere(fn ($p) => $p->where('status', 'pending')->where('expires_at', '>', now())))
            ->count();
        $this->assertSame(3, $holding, 'seats never go negative');
    }

    public function test_one_patient_booking_eight_tasks_at_once_gets_exactly_one(): void
    {
        $patientId = $this->insertPatient();
        $tasks = array_map(fn () => $this->insertBookableTask(2)[1], range(1, self::PROCESSES)); // 8 different doctors

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn ($i) => ['book', $patientId, $tasks[$i]]));

        $this->assertExactlyOneWinner($results, 'active_booking_exists');
        $this->assertSame(1, $this->db->table('bookings')->where('patient_id', $patientId)->count());
    }

    public function test_accept_vs_reject_of_one_pending_booking(): void
    {
        [$studentId, $taskId] = $this->insertBookableTask(2);
        $bookingId = $this->insertBooking($taskId, $this->insertPatient(), 'pending');

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn ($i) => [$i % 2 ? 'reject' : 'accept', $studentId, $bookingId]));

        $this->assertExactlyOneWinner($results, 'invalid_booking_state');
        $this->assertFilledMatchesReality($taskId);
    }

    public function test_accept_vs_patient_cancel_of_one_pending_booking(): void
    {
        [$studentId, $taskId] = $this->insertBookableTask(2);
        $patientId = $this->insertPatient();
        $bookingId = $this->insertBooking($taskId, $patientId, 'pending');

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn ($i) => $i % 2 ? ['pcancel', $patientId, $bookingId] : ['accept', $studentId, $bookingId]));

        $this->assertExactlyOneWinner($results, 'invalid_booking_state');
        $this->assertFilledMatchesReality($taskId);
    }

    public function test_student_cancel_vs_patient_cancel_of_one_accepted_booking(): void
    {
        [$studentId, $taskId] = $this->insertBookableTask(2);
        $patientId = $this->insertPatient();
        $bookingId = $this->insertBooking($taskId, $patientId, 'accepted');

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn ($i) => $i % 2 ? ['pcancel', $patientId, $bookingId] : ['scancel', $studentId, $bookingId]));

        $this->assertExactlyOneWinner($results, 'invalid_booking_state');
        $this->assertSame('cancelled', $this->db->table('bookings')->where('id', $bookingId)->value('status'));
        $this->assertLessThanOrEqual(1, $this->db->table('bookings')->where('patient_id', $patientId)->where('cancelled_by', 'patient')->count());
        $this->assertFilledMatchesReality($taskId);
    }

    /**
     * Decision 4: two bookings accepted at the same moment fill the last two tasks of a course
     * (default mode all_templates: one task per template). Meanwhile the admin-side recompute
     * runs over the same course. The course ends up complete, each booking is accepted exactly
     * once, filled counts match, and InnoDB reports no deadlock.
     */
    public function test_two_bookings_finishing_the_last_two_tasks_complete_the_course_once(): void
    {
        $now = now();
        $studentId = $this->insertStudent();
        $courseId = $this->db->table('courses')->insertGetId(['university_id' => $this->universityId, 'name' => 'Finish', 'academic_year_id' => $this->yearId(), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $subscriptionId = $this->db->table('subscriptions')->insertGetId(['student_id' => $studentId, 'course_id' => $courseId, 'source' => 'manual', 'expires_at' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        $bookings = [];
        $taskIds = [];
        foreach (['A', 'B'] as $name) {
            $definitionId = $this->db->table('course_task_definitions')->insertGetId(['course_id' => $courseId, 'task_name' => $name, 'patients_per_task' => 3, 'created_at' => $now, 'updated_at' => $now]);
            $taskIds[] = $taskId = $this->db->table('tasks')->insertGetId(['subscription_id' => $subscriptionId, 'definition_id' => $definitionId, 'description' => "Last task {$name}", 'required_patients' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $bookings[] = $this->insertBooking($taskId, $this->insertPatient(), 'pending');
        }

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn ($i) => match ($i % 4) {
            3 => ['recompute', $courseId],
            default => ['accept', $studentId, $bookings[$i % 2]],
        }));

        $codes = [];
        foreach ($results as $i => $result) {
            $this->assertNotSame(1, $result->exitCode(), "process {$i} crashed: ".substr($result->errorOutput(), 0, 500));
            if ($result->exitCode() === 3) {
                $this->assertSame('invalid_booking_state', trim($result->output()), "process {$i} refused for the wrong reason");
            }
            $codes[] = $result->exitCode();
        }
        // 6 accept calls (3 per booking) + 2 recomputes: exactly one accept per booking wins.
        $this->assertSame(4, count(array_filter($codes, fn ($c) => $c === 0)), 'exit codes: '.implode(',', $codes));
        foreach ($bookings as $bookingId) {
            $this->assertSame('accepted', $this->db->table('bookings')->where('id', $bookingId)->value('status'));
        }
        foreach ($taskIds as $taskId) {
            $this->assertFilledMatchesReality($taskId);
        }
        $this->assertNotNull($this->db->table('subscriptions')->where('id', $subscriptionId)->value('completed_at'), 'the course must end up complete');
    }

    public function test_the_expiry_command_running_in_parallel_expires_each_booking_once(): void
    {
        $taskIds = array_map(fn () => $this->insertBookableTask(5)[1], range(1, 6));
        foreach (range(1, 30) as $i) {
            $this->insertBooking($taskIds[$i % 6], $this->insertPatient(), 'pending', now()->subMinutes($i));
        }

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn () => ['expire']));

        $total = 0;
        foreach ($results as $i => $result) {
            $this->assertSame(0, $result->exitCode(), "process {$i} failed: ".substr($result->errorOutput(), 0, 500));
            $total += (int) trim($result->output());
        }
        $this->assertSame(30, $total, 'each booking expired by exactly one process');
        $this->assertSame(30, $this->db->table('bookings')->where('status', 'expired')->count());
    }

    // ---- admin MFA (Phase 12B): lock order challenge -> admin -> recovery code ----------------

    public function test_one_totp_code_used_by_parallel_challenges_succeeds_once(): void
    {
        [$adminId, $secret] = $this->insertMfaAdmin();
        $challenges = array_map(fn () => $this->insertChallenge($adminId), range(1, self::PROCESSES));
        $code = app(\PragmaRX\Google2FA\Google2FA::class)->oathTotp($secret, intdiv(time(), 30));

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn ($i) => ['mfa', $challenges[$i], $code, '-']));

        $this->assertExactlyOneWinner($results, 'mfa_code_invalid');
        $this->assertSame(1, $this->db->table('personal_access_tokens')->count());
    }

    public function test_one_recovery_code_used_by_parallel_challenges_succeeds_once(): void
    {
        [$adminId] = $this->insertMfaAdmin();
        $plain = 'ABCDE-FGH23';
        $this->db->table('admin_mfa_recovery_codes')->insert([
            'admin_id' => $adminId, 'code_hash' => hash_hmac('sha256', 'ABCDEFGH23', (string) config('app.key')), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $challenges = array_map(fn () => $this->insertChallenge($adminId), range(1, self::PROCESSES));

        $results = $this->withoutDeadlocks(fn () => $this->runParallel(fn ($i) => ['mfa', $challenges[$i], '-', $plain]));

        $this->assertExactlyOneWinner($results, 'mfa_code_invalid');
        $this->assertSame(1, $this->db->table('admin_mfa_recovery_codes')->whereNotNull('used_at')->count());
        $this->assertSame(1, $this->db->table('personal_access_tokens')->count());
    }

    /** @return array{0:int,1:string} */
    private function insertMfaAdmin(): array
    {
        $secret = app(\PragmaRX\Google2FA\Google2FA::class)->generateSecretKey(32);
        $id = $this->db->table('admins')->insertGetId([
            'full_name' => 'MFA', 'email' => 'mfa'.uniqid().'@concurrency.test', 'password' => Hash::make('x'), 'role' => 'super_admin',
            'is_active' => true, 'mfa_enabled' => true, 'mfa_secret' => \Illuminate\Support\Facades\Crypt::encryptString($secret),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, $secret];
    }

    private function insertChallenge(int $adminId): string
    {
        $plain = \Illuminate\Support\Str::random(64);
        $this->db->table('admin_mfa_challenges')->insert([
            'admin_id' => $adminId, 'token_hash' => hash('sha256', $plain), 'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $plain;
    }

    /** Runs $fn and asserts InnoDB detected no deadlock meanwhile (the 3-attempt retry would hide one). */
    private function withoutDeadlocks(callable $fn): array
    {
        $deadlocks = fn () => (int) $this->db->selectOne("select count from information_schema.innodb_metrics where name = 'lock_deadlocks'")->count;
        $before = $deadlocks();
        $results = $fn();
        $this->assertSame($before, $deadlocks(), 'InnoDB reported a deadlock during the race');

        return $results;
    }

    private function assertFilledMatchesReality(int $taskId): void
    {
        $filled = $this->db->table('bookings')->where('task_id', $taskId)->whereIn('status', ['accepted', 'done'])->count();
        $task = $this->db->table('tasks')->where('id', $taskId)->first();
        $this->assertSame($filled, (int) $task->filled_patients);
        $this->assertSame($filled >= (int) $task->required_patients ? 'closed' : 'open', $task->status);
    }

    /** A verified, visible doctor with one open task. @return array{0:int,1:int} [student_id, task_id] */
    private function insertBookableTask(int $required): array
    {
        $now = now();
        $studentId = $this->insertStudent();
        $courseId = $this->db->table('courses')->insertGetId(['university_id' => $this->universityId, 'name' => 'C', 'academic_year_id' => $this->yearId(), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $definitionId = $this->db->table('course_task_definitions')->insertGetId(['course_id' => $courseId, 'task_name' => 'T', 'patients_per_task' => 5, 'created_at' => $now, 'updated_at' => $now]);
        $subscriptionId = $this->db->table('subscriptions')->insertGetId(['student_id' => $studentId, 'course_id' => $courseId, 'source' => 'manual', 'expires_at' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        $taskId = $this->db->table('tasks')->insertGetId(['subscription_id' => $subscriptionId, 'definition_id' => $definitionId, 'description' => 'Race task', 'required_patients' => $required, 'created_at' => $now, 'updated_at' => $now]);

        return [$studentId, $taskId];
    }

    /** Id of the 5th year (inserted by the academic_years migration). */
    private function yearId(): int
    {
        return (int) $this->db->table('academic_years')->where('code', '5th')->value('id');
    }

    private function insertPatient(): int
    {
        static $n = 0;
        $n++;

        return $this->db->table('patients')->insertGetId([
            'full_name' => "P{$n}", 'age' => 30, 'gender' => 'female', 'phone' => '0', 'email' => "p{$n}.".uniqid().'@concurrency.test',
            'password' => 'x', 'city' => 'X', 'medical_profile_completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertBooking(int $taskId, int $patientId, string $status, $expiresAt = null): int
    {
        $studentId = $this->db->table('tasks')->join('subscriptions', 'subscriptions.id', '=', 'tasks.subscription_id')->where('tasks.id', $taskId)->value('subscriptions.student_id');

        return $this->db->table('bookings')->insertGetId([
            'task_id' => $taskId, 'patient_id' => $patientId, 'student_id' => $studentId, 'status' => $status,
            'expires_at' => $expiresAt ?? now()->addHours(48), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<\Illuminate\Contracts\Process\ProcessResult> */
    private function runParallel(callable $args, ?int $adminId = null): array
    {
        $env = $this->childEnv();
        $script = base_path('tests/Support/concurrency_create_batches.php');
        $startAt = (string) (microtime(true) + 2.0);

        $results = Process::pool(function ($pool) use ($env, $script, $startAt, $args, $adminId) {
            for ($i = 0; $i < self::PROCESSES; $i++) {
                $modeArgs = $args($i);
                $mode = array_shift($modeArgs);
                $pool->env($env)->timeout(120)->command([PHP_BINARY, $script, $mode, $adminId ?? $this->adminId, $startAt, ...$modeArgs]);
            }
        })->start()->wait()->collect()->all();

        $this->assertCount(self::PROCESSES, $results);

        return array_values($results);
    }

    private function assertExactlyOneWinner(array $results, string $expectedRefusal): void
    {
        $codes = array_map(fn ($r) => $r->exitCode(), $results);

        foreach ($results as $i => $result) {
            $this->assertNotSame(1, $result->exitCode(), "process {$i} crashed: ".substr($result->errorOutput(), 0, 500));
            if ($result->exitCode() === 3) {
                $this->assertSame($expectedRefusal, trim($result->output()), "process {$i} refused for the wrong reason");
            }
        }

        $this->assertSame(1, count(array_filter($codes, fn ($c) => $c === 0)), 'exactly one request may succeed; exit codes: '.implode(',', $codes));
    }
}
