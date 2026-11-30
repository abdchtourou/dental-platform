<?php

namespace Tests\Feature\Admin\Finance;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\LedgerEntry;
use App\Models\Office;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsBatches;
use Tests\TestCase;

class OfficeFinanceTest extends TestCase
{
    use BuildsBatches;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        Storage::fake('card_exports');
    }

    private function entry(Office $office, string $type, int $amount, ?string $at = null, array $extra = []): LedgerEntry
    {
        $entry = LedgerEntry::create($extra + ['office_id' => $office->id, 'type' => $type, 'amount' => $amount]);
        if ($at) {
            DB::table('ledger_entries')->where('id', $entry->id)->update(['created_at' => $at]); // test setup only
        }

        return $entry;
    }

    // ---- balance & overdue -------------------------------------------------------

    public function test_balance_is_the_sum_of_signed_entries(): void
    {
        $this->actingAsAdmin('support'); // reads are open to every role
        [, , $office] = $this->readyUniversity();

        $this->entry($office, 'delivery', 450000);
        $this->entry($office, 'delivery', 90000);
        $this->entry($office, 'payment', -300000);
        $this->entry($office, 'adjustment', -15000);

        $this->getJson("/api/admin/offices/{$office->id}")
            ->assertOk()
            ->assertJsonPath('balance', 450000 + 90000 - 300000 - 15000);

        $this->getJson("/api/admin/universities/{$office->university_id}/offices")
            ->assertOk()
            ->assertJsonPath('0.balance', 225000);
    }

    public function test_office_without_entries_has_zero_balance_and_is_not_overdue(): void
    {
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();

        $this->getJson("/api/admin/offices/{$office->id}")
            ->assertJsonPath('balance', 0)
            ->assertJsonPath('overdue', false)
            ->assertJsonPath('days_since_settlement', null);
    }

    public function test_overdue_uses_last_settlement_or_oldest_entry(): void
    {
        config(['finance.office_overdue_days' => 30]);
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();

        // Never paid: measured from the oldest ledger entry.
        $this->entry($office, 'delivery', 1000, now()->subDays(29)->toDateTimeString());
        $this->getJson("/api/admin/offices/{$office->id}")->assertJsonPath('overdue', false);

        $this->travel(2)->days(); // oldest entry is now 31 days old
        $this->getJson("/api/admin/offices/{$office->id}")
            ->assertJsonPath('overdue', true)
            ->assertJsonPath('days_since_settlement', 31);

        // A recent settlement resets the clock even though the balance is still positive.
        $office->forceFill(['last_settlement_at' => now()->subDays(5)])->save();
        $this->getJson("/api/admin/offices/{$office->id}")
            ->assertJsonPath('overdue', false)
            ->assertJsonPath('days_since_settlement', 5);

        // Old settlement + positive balance → overdue.
        $office->forceFill(['last_settlement_at' => now()->subDays(45)])->save();
        $this->getJson("/api/admin/offices/{$office->id}")->assertJsonPath('overdue', true);

        // Nothing owed → never overdue, however old.
        $this->entry($office, 'payment', -1000);
        $this->getJson("/api/admin/offices/{$office->id}")
            ->assertJsonPath('balance', 0)
            ->assertJsonPath('overdue', false);
    }

    public function test_overdue_days_come_from_config(): void
    {
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();
        $this->entry($office, 'delivery', 1000, now()->subDays(10)->toDateTimeString());

        config(['finance.office_overdue_days' => 7]);
        $this->getJson("/api/admin/offices/{$office->id}")->assertJsonPath('overdue', true);

        config(['finance.office_overdue_days' => 30]);
        $this->getJson("/api/admin/offices/{$office->id}")->assertJsonPath('overdue', false);
    }

    public function test_office_list_filters_overdue_and_paginates(): void
    {
        $this->actingAsAdmin();
        [, , $late] = $this->readyUniversity(['name' => 'Aleppo']);
        [, , $fine] = $this->readyUniversity();
        [, , $empty] = $this->readyUniversity();
        $this->entry($late, 'delivery', 5000, now()->subDays(60)->toDateTimeString());
        $this->entry($fine, 'delivery', 5000);

        $this->getJson('/api/admin/offices')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonStructure(['data' => [['id', 'name', 'deal_type', 'balance', 'overdue', 'university' => ['id', 'name']]]]);

        $this->getJson('/api/admin/offices?overdue=1')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $late->id);
        $this->getJson('/api/admin/offices?overdue=0')
            ->assertJsonPath('meta.total', 2);
        $this->getJson("/api/admin/offices?university_id={$late->university_id}")
            ->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/offices?page_size=2&page=2')
            ->assertJsonCount(1, 'data');
    }

    public function test_credit_owed_flag_and_filter(): void
    {
        $this->actingAsAdmin();
        [, , $overpaid] = $this->readyUniversity();
        [, , $owes] = $this->readyUniversity();
        [, , $even] = $this->readyUniversity();
        $this->entry($overpaid, 'delivery', 1000);
        $this->entry($overpaid, 'payment', -1500, extra: ['receipt_no' => 'R-OP']);
        $this->entry($owes, 'delivery', 1000);

        $this->getJson("/api/admin/offices/{$overpaid->id}")
            ->assertJsonPath('balance', -500)->assertJsonPath('credit_owed', true)->assertJsonPath('overdue', false);
        $this->getJson("/api/admin/offices/{$owes->id}")->assertJsonPath('credit_owed', false);
        $this->getJson("/api/admin/offices/{$even->id}")->assertJsonPath('credit_owed', false);
        $this->getJson("/api/admin/universities/{$overpaid->university_id}/offices")->assertJsonPath('0.credit_owed', true);

        $this->getJson('/api/admin/offices?credit_owed=1')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $overpaid->id)->assertJsonPath('data.0.credit_owed', true);
        $this->getJson('/api/admin/offices?credit_owed=0')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/admin/offices?credit_owed=maybe')->assertStatus(422)->assertJsonPath('field', 'credit_owed');
    }

    public function test_office_list_has_no_n_plus_one(): void
    {
        $this->actingAsAdmin();
        [$uni] = $this->readyUniversity();
        $make = function (int $n) use ($uni) {
            foreach (range(1, $n) as $i) {
                [, , $office] = $this->readyUniversity();
                $this->entry($office, 'delivery', 1000);
                $this->entry($office, 'payment', -500);
                // Also grow the per-university list.
                $extra = Office::create(['university_id' => $uni->id, 'name' => "Extra {$i}", 'deal_type' => 'prepaid']);
                $this->entry($extra, 'delivery', 300);
            }
        };

        $make(2);
        $fewFiltered = $this->countQueries(fn () => $this->getJson('/api/admin/offices?credit_owed=0&overdue=0')->assertOk());
        $few = $this->countQueries(fn () => $this->getJson('/api/admin/offices')->assertOk());
        $fewUni = $this->countQueries(fn () => $this->getJson("/api/admin/universities/{$uni->id}/offices")->assertOk()->assertJsonCount(3));

        $make(10);
        $manyFiltered = $this->countQueries(fn () => $this->getJson('/api/admin/offices?credit_owed=0&overdue=0')->assertOk());
        $many = $this->countQueries(fn () => $this->getJson('/api/admin/offices')->assertOk());
        $this->assertSame($fewFiltered, $manyFiltered);
        $manyUni = $this->countQueries(fn () => $this->getJson("/api/admin/universities/{$uni->id}/offices")->assertOk()->assertJsonCount(13));

        $this->assertSame($few, $many);
        $this->assertSame($fewUni, $manyUni);
    }

    // ---- ledger ------------------------------------------------------------------

    public function test_ledger_shows_summary_and_entries_newest_first(): void
    {
        $admin = $this->actingAsAdmin();
        [$u, $tier, $office] = $this->readyUniversity(); // prepaid office

        // Two delivered batches (10 + 5 cards) and one only printed (not received).
        foreach ([10, 5, 7] as $i => $qty) {
            $id = $this->createBatch($u, $tier, $qty)->json('id');
            $this->postJson("/api/admin/batches/{$id}/export", ['format' => 'CSV'])->assertOk();
            if ($i < 2) {
                $this->postJson("/api/admin/batches/{$id}/deliver", ['office_id' => $office->id])->assertOk();
            }
        }
        $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => 100000, 'receipt_no' => 'R-1'])->assertCreated();

        $this->getJson("/api/admin/offices/{$office->id}/ledger")
            ->assertOk()
            ->assertJsonPath('office.university.id', $u->id)
            ->assertJsonPath('office.deal_type', 'prepaid')
            ->assertJsonPath('office.cards_received', 15)
            ->assertJsonPath('office.balance', 15 * 45000 - 100000)
            ->assertJsonPath('office.last_settlement_at', fn ($v) => $v !== null)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.type', 'payment')
            ->assertJsonPath('data.0.amount', -100000)
            ->assertJsonPath('data.0.receipt_no', 'R-1')
            ->assertJsonPath('data.0.created_by', ['id' => $admin->id, 'full_name' => $admin->full_name])
            ->assertJsonPath('data.1.type', 'delivery')
            ->assertJsonPath('data.2.amount', 10 * 45000);
    }

    // ---- payments ----------------------------------------------------------------

    public function test_payment_appends_negative_entry_and_sets_settlement(): void
    {
        $admin = $this->actingAsAdmin('auditor');
        [, , $office] = $this->readyUniversity();
        $this->entry($office, 'delivery', 450000);

        $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => 200000, 'receipt_no' => 'rc-1001'])
            ->assertCreated()
            ->assertJsonPath('entry.type', 'payment')
            ->assertJsonPath('entry.amount', -200000)
            ->assertJsonPath('entry.receipt_no', 'RC-1001')
            ->assertJsonPath('balance', 250000)
            ->assertJsonPath('overpayment', false);

        $this->assertNotNull($office->fresh()->last_settlement_at);
        $log = AuditLog::where('action', 'office.payment_recorded')->sole();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame(250000, $log->payload['balance_after']);
    }

    public function test_payment_accepts_arabic_indic_digits(): void
    {
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();

        $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => '١٢٬٥٠٠', 'receipt_no' => 'إيصال-٤٥٦'])
            ->assertCreated()
            ->assertJsonPath('entry.amount', -12500)
            ->assertJsonPath('entry.receipt_no', 'إيصال-456');

        $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => '۳۰۰', 'receipt_no' => '۷۸۹'])
            ->assertCreated()->assertJsonPath('entry.amount', -300)->assertJsonPath('entry.receipt_no', '789');

        // Latin and Arabic spellings of the same receipt are the same receipt.
        $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => 1, 'receipt_no' => '789'])
            ->assertStatus(409)->assertJsonPath('code', 'receipt_already_used');
    }

    public static function badAmounts(): array
    {
        return [[0], [-50], ['12.5'], ['abc'], [null], ['']];
    }

    #[DataProvider('badAmounts')]
    public function test_payment_amount_must_be_positive_integer(mixed $amount): void
    {
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();

        $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => $amount, 'receipt_no' => 'R-9'])
            ->assertStatus(422)->assertJsonPath('field', 'amount');
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_receipt_no_is_required_and_unique_across_offices(): void
    {
        $this->actingAsAdmin();
        [, , $a] = $this->readyUniversity();
        [, , $b] = $this->readyUniversity();

        $this->postJson("/api/admin/offices/{$a->id}/payments", ['amount' => 100])
            ->assertStatus(422)->assertJsonPath('field', 'receipt_no');

        $this->postJson("/api/admin/offices/{$a->id}/payments", ['amount' => 100, 'receipt_no' => 'R-77'])->assertCreated();
        $this->postJson("/api/admin/offices/{$b->id}/payments", ['amount' => 100, 'receipt_no' => ' r-77 '])
            ->assertStatus(409)
            ->assertJsonPath('code', 'receipt_already_used')
            ->assertJsonPath('field', 'receipt_no');

        $this->assertSame(1, LedgerEntry::count());
        $this->assertNull($b->fresh()->last_settlement_at);
    }

    public function test_overpayment_is_allowed_and_flagged(): void
    {
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();
        $this->entry($office, 'delivery', 1000);

        $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => 1500, 'receipt_no' => 'R-OVER'])
            ->assertCreated()
            ->assertJsonPath('balance', -500)
            ->assertJsonPath('overpayment', true);
    }

    public function test_payment_idempotent_replay(): void
    {
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();
        $headers = ['Idempotency-Key' => 'pay-office-0001'];

        $first = $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => 700, 'receipt_no' => 'R-1'], $headers)->assertCreated();
        $second = $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => 700, 'receipt_no' => 'R-1'], $headers)
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, LedgerEntry::count());

        // Without the key, the same receipt is refused instead of double-counted.
        $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => 700, 'receipt_no' => 'R-1'])
            ->assertStatus(409);
    }

    // ---- adjustments -------------------------------------------------------------

    public function test_adjustments_are_signed_and_audited_with_reason(): void
    {
        $admin = $this->actingAsAdmin('auditor');
        [, , $office] = $this->readyUniversity();
        $this->entry($office, 'delivery', 90000);

        $this->postJson("/api/admin/offices/{$office->id}/adjustments", ['amount' => '-٩٠٠٠٠', 'reason' => 'Credit for 2 unactivated cards of disabled batch B-0002', 'ref' => 'B-0002'])
            ->assertCreated()
            ->assertJsonPath('entry.type', 'adjustment')
            ->assertJsonPath('entry.amount', -90000)
            ->assertJsonPath('entry.ref', 'B-0002')
            ->assertJsonPath('entry.note', 'Credit for 2 unactivated cards of disabled batch B-0002')
            ->assertJsonPath('balance', 0);

        $this->postJson("/api/admin/offices/{$office->id}/adjustments", ['amount' => 2500, 'reason' => 'Late fee agreed by phone'])
            ->assertCreated()->assertJsonPath('balance', 2500);

        $logs = AuditLog::where('action', 'office.adjustment_posted')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame('Late fee agreed by phone', $logs[1]->reason);
        $this->assertSame($admin->id, $logs[1]->actor_id);

        // Adjustments don't count as a settlement.
        $this->assertNull($office->fresh()->last_settlement_at);
    }

    public function test_adjustment_validation(): void
    {
        $this->actingAsAdmin();
        [, , $office] = $this->readyUniversity();

        $this->postJson("/api/admin/offices/{$office->id}/adjustments", ['amount' => 0, 'reason' => 'x'])
            ->assertStatus(422)->assertJsonPath('field', 'amount');
        $this->postJson("/api/admin/offices/{$office->id}/adjustments", ['amount' => 100])
            ->assertStatus(422)->assertJsonPath('field', 'reason');
        $this->postJson("/api/admin/offices/{$office->id}/adjustments", ['amount' => '1.5', 'reason' => 'x'])
            ->assertStatus(422)->assertJsonPath('field', 'amount');

        $this->assertSame(0, LedgerEntry::count());
    }

    // ---- append-only -------------------------------------------------------------

    public function test_ledger_entries_cannot_be_edited_or_deleted(): void
    {
        [, , $office] = $this->readyUniversity();
        $entry = $this->entry($office, 'payment', -100, extra: ['receipt_no' => 'R-LOCK']);

        try {
            $entry->update(['amount' => -1]);
            $this->fail('update must throw');
        } catch (\LogicException) {
        }
        try {
            $entry->delete();
            $this->fail('delete must throw');
        } catch (\LogicException) {
        }

        $this->assertSame(-100, (int) $entry->fresh()->amount);
    }

    public function test_no_route_edits_or_deletes_ledger_entries(): void
    {
        $ledgerRoutes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => str_contains($r->uri(), 'ledger') || str_contains($r->uri(), 'payments') || str_contains($r->uri(), 'adjustments'))
            ->flatMap(fn ($r) => $r->methods())
            ->unique()->values()->all();

        $this->assertEqualsCanonicalizing(['GET', 'HEAD', 'POST'], $ledgerRoutes);
    }

    // ---- disable hint (decision 1) -------------------------------------------------

    public function test_disable_hint_only_for_delivered_prepaid_batches(): void
    {
        $this->actingAsAdmin();
        [$u, $tier, $prepaid] = $this->readyUniversity();
        $consignment = Office::create(['university_id' => $u->id, 'name' => 'Kiosk', 'deal_type' => 'consignment']);

        $deliver = function (Office $office) use ($u, $tier) {
            $id = $this->createBatch($u, $tier, 4)->json('id');
            $this->postJson("/api/admin/batches/{$id}/export", ['format' => 'CSV'])->assertOk();
            $this->postJson("/api/admin/batches/{$id}/deliver", ['office_id' => $office->id])->assertOk();

            return $id;
        };

        $prepaidBatch = $deliver($prepaid);
        $this->postJson("/api/admin/batches/{$prepaidBatch}/disable", ['confirm' => true])
            ->assertJsonPath('unactivated_cards', 4)
            ->assertJsonPath('suggested_adjustment', -4 * 45000);
        $this->assertSame(1, LedgerEntry::count(), 'the suggestion is never posted automatically');

        $consignmentBatch = $deliver($consignment);
        $this->postJson("/api/admin/batches/{$consignmentBatch}/disable", ['confirm' => true])
            ->assertOk()->assertJsonMissingPath('unactivated_cards')->assertJsonMissingPath('suggested_adjustment');

        $printedOnly = $this->createBatch($u, $tier, 2)->json('id');
        $this->postJson("/api/admin/batches/{$printedOnly}/export", ['format' => 'CSV'])->assertOk();
        $this->postJson("/api/admin/batches/{$printedOnly}/disable", ['confirm' => true])
            ->assertOk()->assertJsonMissingPath('suggested_adjustment');

        // Finance follows the suggestion by hand.
        $this->postJson("/api/admin/offices/{$prepaid->id}/adjustments", ['amount' => -180000, 'reason' => 'Disabled batch '.Batch::find($prepaidBatch)->code])
            ->assertCreated()->assertJsonPath('balance', 0);
    }

    // ---- roles -------------------------------------------------------------------

    public static function roles(): array
    {
        return ['super_admin' => ['super_admin', true], 'auditor' => ['auditor', true], 'support' => ['support', false]];
    }

    #[DataProvider('roles')]
    public function test_role_matrix(string $role, bool $canWrite): void
    {
        [, , $office] = $this->readyUniversity();
        $this->actingAsAdmin($role);

        $this->getJson('/api/admin/offices')->assertOk();
        $this->getJson("/api/admin/offices/{$office->id}")->assertOk();
        $this->getJson("/api/admin/offices/{$office->id}/ledger")->assertOk();

        $pay = $this->postJson("/api/admin/offices/{$office->id}/payments", ['amount' => 10, 'receipt_no' => "R-{$role}"]);
        $adj = $this->postJson("/api/admin/offices/{$office->id}/adjustments", ['amount' => 10, 'reason' => 'x']);

        if ($canWrite) {
            $pay->assertCreated();
            $adj->assertCreated();
        } else {
            $pay->assertStatus(403)->assertJsonPath('code', 'forbidden');
            $adj->assertStatus(403)->assertJsonPath('code', 'forbidden');
            $this->assertSame(0, LedgerEntry::count());
        }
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
