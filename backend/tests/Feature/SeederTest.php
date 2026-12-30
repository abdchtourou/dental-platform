<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Admin;
use App\Models\Course;
use App\Models\MedicalCondition;
use App\Models\Student;
use App\Models\University;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedAs(string $environment, array $firstAdmin = []): void
    {
        $this->app['env'] = $environment;
        config(['seed.first_admin' => $firstAdmin + ['email' => null, 'password' => null, 'name' => 'Super Admin']]);
        // --force: outside local, db:seed asks for confirmation (as on a real server).
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
    }


    /**
     * SQLite treats an unknown double-quoted identifier as a STRING LITERAL, so
     * `where "academic_year" = '5th'` on a dropped column silently matches nothing instead of
     * failing (MySQL: "Unknown column"). This is how a seeder bug once passed every test and still
     * broke migrate:fresh --seed on MySQL. So: every quoted identifier (other than an
     * `as "alias"`) in every query the seeder runs must be a real table or column.
     */
    private function assertSeedOnlyUsesRealColumns(callable $seed): void
    {
        $known = [];
        foreach (Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            $known[$table] = true;
            foreach (Schema::getColumnListing($table) as $column) {
                $known[$column] = true;
            }
        }

        $unknown = [];
        DB::listen(function ($query) use (&$unknown, $known) {
            $sql = preg_replace('/\bas\s+"[^"]+"/i', '', $query->sql);
            preg_match_all('/"([^"]+)"/', $sql, $m);
            foreach ($m[1] as $identifier) {
                if (! isset($known[$identifier]) && ! str_starts_with($identifier, 'laravel_reserved_')) {
                    $unknown[$identifier] = $query->sql;
                }
            }
        });

        $seed();

        $this->assertSame([], $unknown, 'the seeder references columns that do not exist');
    }

    // ---- local -------------------------------------------------------------------------

    public function test_local_seeds_demo_accounts_and_data(): void
    {
        Storage::fake('documents');
        Storage::fake('task_images');
        $this->seedAs('local', ['email' => 'ignored@example.com', 'password' => 'a-very-long-password']);

        $this->assertEqualsCanonicalizing(
            ['admin@dental.com', 'auditor@dental.com', 'support@dental.com'],
            Admin::pluck('email')->all(),
        );
        $this->assertTrue(Hash::check('admin12345', Admin::where('email', 'admin@dental.com')->value('password')));
        $this->assertSame(3, University::count());
        $this->assertSame(7, Student::count());

        // One student per patient-directory case; only two of them are visible.
        $visible = collect(app(\App\Services\Patient\DoctorDirectoryService::class)->doctors([])['data']);
        $this->assertEqualsCanonicalizing(['Layla Darwish', 'Omar Khatib'], $visible->pluck('full_name')->all());
        $this->assertSame(2, $visible->firstWhere('full_name', 'Layla Darwish')['tasks_count']);
        $this->assertCount(4, Storage::disk('task_images')->allFiles());
        $this->assertNotNull(\App\Models\Patient::where('email', 'patient@dental.com')->value('medical_profile_completed_at'));
        $this->assertSame(4, MedicalCondition::count());
        $this->assertGreaterThan(0, \App\Models\ActivationAttempt::count());
        $this->assertGreaterThan(0, \App\Models\FraudAlert::count());

        // Only codes the real services produce (CardActivationService, config/activation.php, config/verifications.php).
        $failureCodes = ['RATE_LIMITED', 'NOT_VERIFIED', 'MANUAL_ENTRY_BLOCKED', 'CODE_INVALID', 'BATCH_NOT_DELIVERED', 'BATCH_DISABLED', 'UNIVERSITY_WRONG', 'PAUSED_UNIVERSITY', 'EXPIRED', 'USED_ALREADY', 'FREE_COURSE_FIRST', 'TOO_MANY_COURSES'];
        foreach (array_keys(trans('activation', [], 'ar')) as $code) {
            $this->assertTrue($code === 'SUCCESS' || in_array($code, $failureCodes, true), "lang/ar/activation.php has an unknown code {$code}");
        }
        $this->assertSame([], array_diff(\App\Models\ActivationAttempt::whereNotNull('failure_code')->distinct()->pluck('failure_code')->all(), $failureCodes));
        $this->assertSame(0, \App\Models\ActivationAttempt::whereIn('failure_code', config('activation.counted_failures'))->where('counted', false)->count());
        $this->assertSame([], array_diff(\App\Models\FraudAlert::distinct()->pluck('type')->all(), ['repeated_failures', 'device_frozen', 'device_many_failures', 'card_manual_blocked', 'same_card_multiple_accounts']));
        $this->assertSame([], array_diff(\App\Models\FraudAlert::whereNotNull('auto_action')->distinct()->pluck('auto_action')->all(), ['frozen_15m', 'manual_blocked_24h']));
        $this->assertSame(0, \App\Models\FraudAlert::whereNull('subject')->count());
        $this->assertSame([], array_diff(\App\Models\VerificationRequest::distinct()->pluck('document_type')->all(), config('verifications.student_document_types')));
        $this->assertDatabaseMissing('admins', ['email' => 'ignored@example.com']);
    }

    public function test_the_full_local_seed_uses_only_real_columns_and_is_idempotent(): void
    {
        Storage::fake('documents');
        Storage::fake('task_images');

        $this->assertSeedOnlyUsesRealColumns(fn () => $this->seedAs('local'));

        // The demo courses exist with the right years (looked up by academic_year_id).
        $courses = Course::with('university:id,prefix')->get()
            ->map(fn (Course $c) => $c->university->prefix.' '.$c->name.' '.$c->academic_year)->sort()->values()->all();
        $this->assertSame(['AL مداواة الأسنان 5th', 'DM تعويضات ثابتة 5th', 'DM جراحة الفم 4th', 'DM مداواة الأسنان 5th'], $courses);
        $this->assertSame(['4th', '5th'], AcademicYear::orderBy('sort_order')->pluck('code')->all());
        $this->assertSame(0, Student::whereNull('academic_year_id')->count());
        $this->assertSame(7, Student::where('academic_year_id', AcademicYear::idFor('5th'))->count());

        // A second run finds everything again (a where on a missing column would duplicate rows here).
        $counts = fn () => collect(['courses', 'course_task_definitions', 'students', 'subscriptions', 'tasks', 'bookings', 'patients', 'admins', 'universities', 'academic_years'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
        $before = $counts();
        $this->assertSeedOnlyUsesRealColumns(fn () => $this->seedAs('local'));
        $this->assertSame($before, $counts());
    }

    // ---- other environments ----------------------------------------------------------

    public function test_production_creates_only_the_env_super_admin(): void
    {
        $this->seedAs('production', ['email' => 'owner@clinic.example', 'password' => 'correct-horse-battery', 'name' => 'Owner']);

        $admin = Admin::sole();
        $this->assertSame('owner@clinic.example', $admin->email);
        $this->assertSame('Owner', $admin->full_name);
        $this->assertSame('super_admin', $admin->role);
        $this->assertTrue(Hash::check('correct-horse-battery', $admin->password));
        $this->assertNotSame('correct-horse-battery', $admin->password, 'stored hashed');

        // No demo data, no well-known accounts.
        $this->assertDatabaseMissing('admins', ['email' => 'admin@dental.com']);
        $this->assertSame(0, University::count());
        $this->assertSame(0, Student::count());
        $this->assertSame(4, MedicalCondition::count(), 'reference data only');
    }

    public static function invalidFirstAdmins(): array
    {
        return [
            'nothing set' => [[]],
            'no password' => [['email' => 'owner@clinic.example']],
            'no email' => [['password' => 'correct-horse-battery']],
            'short password' => [['email' => 'owner@clinic.example', 'password' => 'elevenchars']],
            'bad email' => [['email' => 'not-an-email', 'password' => 'correct-horse-battery']],
        ];
    }

    #[DataProvider('invalidFirstAdmins')]
    public function test_production_does_nothing_without_valid_env_vars(array $firstAdmin): void
    {
        $this->seedAs('production', $firstAdmin);

        $this->assertSame(0, Admin::count());
    }

    public function test_production_never_adds_a_second_super_admin_or_resets_a_password(): void
    {
        $this->seedAs('production', ['email' => 'owner@clinic.example', 'password' => 'correct-horse-battery']);
        $this->seedAs('production', ['email' => 'owner@clinic.example', 'password' => 'another-long-password']);
        $this->seedAs('staging', ['email' => 'second@clinic.example', 'password' => 'another-long-password']);

        $this->assertSame(1, Admin::count());
        $this->assertTrue(Hash::check('correct-horse-battery', Admin::sole()->password));
    }

    public function test_testing_environment_counts_as_non_local(): void
    {
        $this->seedAs('testing');

        $this->assertSame(0, Admin::count());
        $this->assertSame(0, University::count());
    }
}
