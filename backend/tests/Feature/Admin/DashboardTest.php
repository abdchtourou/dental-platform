<?php

namespace Tests\Feature\Admin;

use App\Models\Batch;
use App\Models\Card;
use App\Models\FraudAlert;
use App\Models\LedgerEntry;
use App\Models\Office;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsBatches;
use Tests\Concerns\BuildsPeople;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use BuildsBatches;
    use BuildsPeople;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        Storage::fake('card_exports');
    }

    /**
     * Builds a realistic picture:
     *  B1 delivered 10 (3 activated, 1 of them this month) · B2 printed 4 · B3 generated 5
     *  B4 delivered then disabled 6 (1 activated) · B5 generated then disabled 2
     */
    private function world(): array
    {
        $this->actingAsAdmin();
        [$u, $tier, $office] = $this->readyUniversity(['prefix' => 'DM', 'name' => 'Damascus']); // prepaid office
        $student = $this->student($u);

        $make = function (int $qty, array $steps) use ($u, $tier, $office) {
            $id = $this->createBatch($u, $tier, $qty)->json('id');
            if (in_array('export', $steps)) {
                $this->postJson("/api/admin/batches/{$id}/export", ['format' => 'CSV'])->assertOk();
            }
            if (in_array('deliver', $steps)) {
                $this->postJson("/api/admin/batches/{$id}/deliver", ['office_id' => $office->id])->assertOk();
            }
            if (in_array('disable', $steps)) {
                $this->postJson("/api/admin/batches/{$id}/disable", ['confirm' => true])->assertOk();
            }

            return $id;
        };

        $b1 = $make(10, ['export', 'deliver']);
        $make(4, ['export']);
        $make(5, []);
        $b4 = $make(6, ['export', 'deliver']);
        $make(2, ['disable']);

        $activate = function (int $batchId, int $count, $at) use ($student) {
            Card::where('batch_id', $batchId)->whereNull('activated_at')->orderBy('serial_no')->limit($count)->get()
                ->each(fn ($c) => $c->update(['activated_by' => $student->id, 'activated_at' => $at, 'activation_method' => 'qr']));
        };
        $activate($b1, 2, now()->subMonths(2));
        $activate($b1, 1, now());
        $activate($b4, 1, now()->subMonths(2));
        $this->postJson("/api/admin/batches/{$b4}/disable", ['confirm' => true])->assertOk();

        return [$u, $office, $student];
    }

    // ---- stats -----------------------------------------------------------------------

    public function test_stats_cards(): void
    {
        [$u, $office] = $this->world();
        // Office balance: B1 10×45,000 + B4 6×45,000 = 720,000; another office we owe 5,000.
        $owedBack = Office::create(['university_id' => $u->id, 'name' => 'Overpaid', 'deal_type' => 'prepaid']);
        LedgerEntry::create(['office_id' => $owedBack->id, 'type' => 'payment', 'amount' => -5000, 'receipt_no' => 'R-X']);
        $this->student($u, ['eligibility_status' => 'pending']);

        $this->actingAsAdmin('support');
        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.activations_this_month', 1)
            ->assertJsonPath('stats.owed_by_offices', 720000)
            ->assertJsonPath('stats.net_office_balance', 715000)
            ->assertJsonPath('stats.verified_students', 1)
            // delivered or disabled-after-delivery: B1 (10) + B4 (6) = 16 cards, 4 activated
            ->assertJsonPath('stats.activation_rate', ['rate' => 0.25, 'activated' => 4, 'delivered_cards' => 16]);
    }

    public function test_activation_rate_is_zero_without_delivered_cards(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.activation_rate', ['rate' => 0, 'activated' => 0, 'delivered_cards' => 0])
            ->assertJsonPath('stats.owed_by_offices', 0)
            ->assertJsonPath('needs_action', [])
            ->assertJsonPath('cards_pipeline', ['generated' => 0, 'printed' => 0, 'at_offices' => 0, 'activated' => 0])
            ->assertJsonPath('journey.selected', null)
            ->assertJsonPath('journey.universities', []);
    }

    // ---- pipeline, needs action, badges ------------------------------------------------

    public function test_pipeline_excludes_disabled_batches(): void
    {
        $this->world();

        $this->getJson('/api/admin/dashboard')
            ->assertJsonPath('cards_pipeline', ['generated' => 5, 'printed' => 4, 'at_offices' => 7, 'activated' => 3]);
    }

    public function test_needs_action_and_nav_badges(): void
    {
        [$u, $office, $student] = $this->world();
        VerificationRequest::create(['student_id' => $student->id, 'document_type' => 'id', 'document_path' => 'x.png', 'submitted_at' => now()]);
        FraudAlert::create(['type' => 't', 'severity' => 'low', 'details' => 'd']);
        FraudAlert::create(['type' => 't', 'severity' => 'low', 'details' => 'd', 'status' => 'reviewed']);
        $this->report($this->booking($student, $this->patient()));
        DB::table('ledger_entries')->where('office_id', $office->id)->update(['created_at' => now()->subDays(40)]); // overdue

        $this->actingAsAdmin('support');
        $items = collect($this->getJson('/api/admin/dashboard')->json('needs_action'))->keyBy('key');

        $this->assertSame(1, $items['pending_verifications']['count']);
        $this->assertSame('/api/admin/verifications?status=pending', $items['pending_verifications']['target']);
        $this->assertSame(1, $items['batches_to_export']['count']);
        $this->assertSame(1, $items['batches_to_deliver']['count']);
        $this->assertSame(1, $items['open_reports']['count']);
        $this->assertSame(1, $items['open_fraud_alerts']['count']);
        $this->assertSame(1, $items['overdue_offices']['count']);
        $this->assertTrue($items->every(fn ($i) => $i['label'] && $i['target']));

        $this->getJson('/api/admin/nav-badges')
            ->assertOk()
            ->assertExactJson([
                'pending_verifications' => 1, 'open_reports' => 1, 'open_fraud_alerts' => 1,
                'batches_to_export' => 1, 'overdue_offices' => 1, 'open_contacts' => 0,
            ]);
    }

    public function test_needs_action_omits_zero_items(): void
    {
        $this->world();
        FraudAlert::create(['type' => 't', 'severity' => 'low', 'details' => 'd']);

        $keys = collect($this->getJson('/api/admin/dashboard')->json('needs_action'))->pluck('key')->all();

        $this->assertEqualsCanonicalizing(['batches_to_export', 'batches_to_deliver', 'open_fraud_alerts'], $keys);
    }

    // ---- journey -----------------------------------------------------------------------

    public function test_journey_defaults_to_the_incomplete_university_with_most_progress(): void
    {
        [$damascus] = $this->world();                          // 7/7: it has activated cards
        $aleppo = $this->makeUniversity(['name' => 'Aleppo']); // 0/7
        [$homs] = $this->readyUniversity(['name' => 'Homs']);   // course + tier + office = 3/7

        $response = $this->getJson('/api/admin/dashboard')->assertOk();
        $list = collect($response->json('journey.universities'))->keyBy('name');

        $this->assertSame(7, $list['Damascus']['progress']);      // complete: not the default
        $this->assertSame('operating', $list['Damascus']['status']);
        $this->assertSame(0, $list['Aleppo']['progress']);
        $this->assertSame(3, $list['Homs']['progress']);
        $response->assertJsonPath('journey.selected.university.id', $homs->id)
            ->assertJsonPath('journey.selected.journey.next_step', 'batch')
            ->assertJsonPath('journey.selected.counts.offices', 1);

        $this->getJson("/api/admin/dashboard?university_id={$aleppo->id}")
            ->assertJsonPath('journey.selected.university.id', $aleppo->id)
            ->assertJsonPath('journey.selected.journey.progress', 0);
        $this->getJson('/api/admin/dashboard?university_id=999999')->assertStatus(422)->assertJsonPath('field', 'university_id');
    }

    public function test_journey_falls_back_to_the_first_university_when_all_are_complete(): void
    {
        [$damascus] = $this->world();

        $this->getJson('/api/admin/dashboard')->assertJsonPath('journey.selected.university.id', $damascus->id);
    }

    // ---- query count -------------------------------------------------------------------

    public function test_dashboard_and_badges_use_a_fixed_number_of_queries(): void
    {
        $this->actingAsAdmin();
        $emptyBadges = $this->countQueries(fn () => $this->getJson('/api/admin/nav-badges')->assertOk());
        $empty = $this->countQueries(fn () => $this->getJson('/api/admin/dashboard')->assertOk());

        // needs_action loads its first rows only for keys with a non-zero count, so compare
        // "some data" with "much more data" (same keys non-zero): no query per row (N+1).
        $this->world();
        $addData = function () {
            [, , $office] = $this->readyUniversity();
            LedgerEntry::create(['office_id' => $office->id, 'type' => 'delivery', 'amount' => 1000]);
            FraudAlert::create(['type' => 't', 'severity' => 'low', 'details' => 'd']);
        };
        $addData();
        $some = $this->countQueries(fn () => $this->getJson('/api/admin/dashboard')->assertOk());

        foreach (range(1, 8) as $i) {
            $addData();
        }

        $full = $this->countQueries(fn () => $this->getJson('/api/admin/dashboard')->assertOk());
        $fullBadges = $this->countQueries(fn () => $this->getJson('/api/admin/nav-badges')->assertOk());

        $this->assertSame($some, $full, 'dashboard query count must not depend on data size');
        $this->assertSame($emptyBadges, $fullBadges);
        // At most one rows query (+ its eager loads) per needs_action key on top of the empty dashboard.
        $this->assertLessThanOrEqual($empty + 12, $full);
        $this->assertLessThanOrEqual(30, $full);
    }

    // ---- roles -------------------------------------------------------------------------

    #[DataProvider('roles')]
    public function test_every_role_sees_dashboard_and_badges(string $role): void
    {
        $this->actingAsAdmin($role);

        $this->getJson('/api/admin/dashboard')->assertOk();
        $this->getJson('/api/admin/nav-badges')->assertOk();
    }

    public static function roles(): array
    {
        return [['super_admin'], ['auditor'], ['support']];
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
