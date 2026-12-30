<?php

namespace Tests\Feature\App;

use App\Events\ActivationFailed;
use App\Events\CardActivated;
use App\Models\ActivationAttempt;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Card;
use App\Models\CardTier;
use App\Models\Course;
use App\Models\FraudAlert;
use App\Models\LedgerEntry;
use App\Models\Office;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Term;
use App\Models\University;
use App\Services\Cards\CardCodeHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsBatches;
use Tests\Concerns\BuildsPeople;
use Tests\TestCase;

class CardActivationTest extends TestCase
{
    use BuildsBatches;
    use BuildsPeople;
    use RefreshDatabase;

    private University $uni;

    private CardTier $tier;

    private Office $consignment;

    private Office $prepaid;

    /** @var array<int, array{serial: string, activation: string, backup: string}> by serial_no */
    private array $codes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSecretsDisk();
        Storage::fake('card_exports');

        $this->uni = $this->makeUniversity(['prefix' => 'DM', 'name' => 'Damascus']);
        foreach (range(1, 6) as $_) {
            $this->course($this->uni);
        }
        $this->tier = CardTier::create(['university_id' => $this->uni->id, 'name' => 'Two courses', 'course_count' => 2, 'price' => 50000, 'office_commission' => 5000, 'validity_days' => 180]);
        $this->consignment = Office::create(['university_id' => $this->uni->id, 'name' => 'Kiosk', 'deal_type' => 'consignment']);
        $this->prepaid = Office::create(['university_id' => $this->uni->id, 'name' => 'Library', 'deal_type' => 'prepaid']);
    }

    /** Creates a batch and walks it to $stage ('generated', 'printed', 'delivered', 'disabled'). */
    private function batch(int $quantity = 5, string $stage = 'delivered', ?Office $office = null, ?University $university = null, ?CardTier $tier = null): Batch
    {
        $this->actingAsAdmin();
        $id = $this->createBatch($university ?? $this->uni, $tier ?? $this->tier, $quantity)->assertCreated()->json('id');
        foreach ($this->secretsOf($id) as [$no, $activation, $backup]) {
            $this->codes[$id][$no] = ['activation' => $activation, 'backup' => $backup];
        }
        if ($stage !== 'generated') {
            $this->postJson("/api/admin/batches/{$id}/export", ['format' => 'CSV'])->assertOk();
        }
        if (in_array($stage, ['delivered', 'disabled'])) {
            $this->postJson("/api/admin/batches/{$id}/deliver", ['office_id' => ($office ?? $this->consignment)->id])->assertOk();
        }
        if ($stage === 'disabled') {
            $this->postJson("/api/admin/batches/{$id}/disable", ['confirm' => true])->assertOk();
        }

        return Batch::find($id);
    }

    private function codeFor(Batch $batch, int $index = 0, string $kind = 'activation'): string
    {
        return array_values($this->codes[$batch->id])[$index][$kind];
    }

    private function serialFor(Batch $batch, int $index = 0): string
    {
        return Card::where('batch_id', $batch->id)->orderBy('serial_no')->skip($index)->value('serial');
    }

    private function verifiedStudent(array $attributes = []): Student
    {
        return $this->student($this->uni, $attributes);
    }

    private function activate(Student $student, string $serial, string $code, string $method = 'qr', string $device = 'device-1')
    {
        Sanctum::actingAs($student, ['*'], 'student');

        // Courses the student can still open, as many as the usual card of these tests.
        $held = $student->subscriptions()->pluck('course_id');
        $courses = Course::where('university_id', $this->uni->id)->whereNotIn('id', $held)->orderBy('id')->limit(2)->pluck('id')->all();

        return $this->postJson('/api/app/v1/activations', compact('serial', 'code', 'method') + ['device_id' => $device, 'course_ids' => $courses]);
    }

    // ---- success -------------------------------------------------------------------------

    public function test_qr_activation_creates_credits_and_consignment_ledger_entry(): void
    {
        Event::fake([CardActivated::class, ActivationFailed::class]);
        $batch = $this->batch(3);
        $student = $this->verifiedStudent(['failed_attempts' => 2]);
        $serial = $this->serialFor($batch);

        // Lower-case, short serial and a code with spaces/dashes in lower case still match.
        $code = strtolower(implode(' ', str_split($this->codeFor($batch), 6)));
        $response = $this->activate($student, 'dm-1', $code, 'qr', 'pixel-7')
            ->assertCreated()
            ->assertJsonPath('serial', $serial)
            ->assertJsonPath('tier', 'Two courses')
            ->assertJsonPath('course_count', 2)
            ->assertJsonCount(2, 'credits')
            ->assertJsonPath('message', trans('activation.SUCCESS', [], 'ar'));

        $card = Card::where('serial', $serial)->first();
        $this->assertSame($student->id, $card->activated_by);
        $this->assertSame('qr', $card->activation_method);
        $this->assertNotNull($card->activated_at);

        $subs = Subscription::where('card_id', $card->id)->get();
        $this->assertCount(2, $subs);
        $this->assertTrue($subs->every(fn ($s) => $s->source === 'card' && $s->course_id !== null && $s->student_id === $student->id));
        $this->assertEqualsWithDelta(now()->addDays(180)->getTimestamp(), $subs[0]->expires_at->getTimestamp(), 5);
        $this->assertSame($subs->pluck('id')->all(), array_column($response->json('credits'), 'subscription_id'));

        $entry = LedgerEntry::where('type', 'activation')->sole();
        $this->assertSame($this->consignment->id, $entry->office_id);
        $this->assertSame(45000, $entry->amount);
        $this->assertSame($serial, $entry->ref);

        $student->refresh();
        $this->assertSame(0, $student->failed_attempts);
        $this->assertSame('pixel-7', $student->device_id);

        $attempt = ActivationAttempt::sole();
        $this->assertTrue($attempt->success);
        $this->assertSame($card->id, $attempt->card_id);
        $this->assertSame($serial, $attempt->serial_input);
        $this->assertNotNull($attempt->ip);

        Event::assertDispatched(CardActivated::class, fn ($e) => $e->cardId === $card->id && $e->subscriptionIds === $subs->pluck('id')->all());
    }

    public function test_manual_activation_with_the_backup_code(): void
    {
        $batch = $this->batch(2);
        $student = $this->verifiedStudent();

        $this->activate($student, $this->serialFor($batch, 1), strtolower($this->codeFor($batch, 1, 'backup')), 'manual')
            ->assertCreated()->assertJsonCount(2, 'credits');

        $this->assertSame('manual', Card::where('serial', $this->serialFor($batch, 1))->value('activation_method'));
    }

    public function test_prepaid_office_gets_no_activation_entry(): void
    {
        $batch = $this->batch(2, 'delivered', $this->prepaid);
        $deliveryEntries = LedgerEntry::count(); // the delivery charge

        $this->activate($this->verifiedStudent(), $this->serialFor($batch), $this->codeFor($batch))->assertCreated();

        $this->assertSame($deliveryEntries, LedgerEntry::count());
        $this->assertSame(0, LedgerEntry::where('type', 'activation')->count());
    }

    public function test_activation_code_and_backup_code_are_not_interchangeable(): void
    {
        $batch = $this->batch(1);
        $student = $this->verifiedStudent();

        $this->activate($student, $this->serialFor($batch), $this->codeFor($batch, 0, 'backup'), 'qr')->assertStatus(422)->assertJsonPath('code', 'CODE_INVALID');
        $this->activate($student, $this->serialFor($batch), $this->codeFor($batch), 'manual')->assertStatus(422)->assertJsonPath('code', 'CODE_INVALID');
    }

    // ---- check, pick, open -----------------------------------------------------------------------

    /** Activates with the typed code and exactly these courses. */
    private function open(Student $student, string $code, array $courses, string $device = 'device-1')
    {
        Sanctum::actingAs($student, ['*'], 'student');

        return $this->postJson('/api/app/v1/activations', ['code' => $code, 'method' => 'manual', 'device_id' => $device, 'course_ids' => $courses]);
    }

    private function check(Student $student, string $code, string $device = 'device-1')
    {
        Sanctum::actingAs($student, ['*'], 'student');

        return $this->postJson('/api/app/v1/activations/check', ['code' => $code, 'method' => 'manual', 'device_id' => $device]);
    }

    /** @return list<int> the ids of the year's courses, $count of them */
    private function year(int $count): array
    {
        Course::where('university_id', $this->uni->id)->update(['is_active' => false]);

        return array_map(fn () => $this->course($this->uni)->id, range(1, $count));
    }

    private function cardOf(int $courses): string
    {
        $tier = CardTier::create(['university_id' => $this->uni->id, 'name' => "{$courses} courses", 'course_count' => $courses, 'price' => 50000, 'office_commission' => 5000, 'validity_days' => 180]);

        return $this->codeFor($this->batch(1, tier: $tier), 0, 'backup');
    }

    private function freeCourse(Student $student, int $courseId): Subscription
    {
        Term::create(['name_ar' => 'الفصل الأول', 'starts_on' => now()->subDays(30)->toDateString(), 'ends_on' => now()->addDays(60)->toDateString()]);
        Sanctum::actingAs($student, ['*'], 'student');

        return Subscription::find($this->putJson('/api/app/v1/free-course', ['course_id' => $courseId])->assertOk()->json('id'));
    }

    public function test_a_check_tells_the_courses_and_leaves_the_card_unused(): void
    {
        $this->year(3);
        $batch = $this->batch(1);
        $student = $this->verifiedStudent();

        foreach ([1, 2] as $_) {
            $this->check($student, strtolower($this->codeFor($batch, 0, 'backup')))->assertOk()
                ->assertExactJson(['serial' => $this->serialFor($batch), 'tier' => 'Two courses', 'course_count' => 2, 'free_course_id' => null]);
        }
        Sanctum::actingAs($student, ['*'], 'student');
        $this->postJson('/api/app/v1/activations/check', ['serial' => $this->serialFor($batch), 'code' => $this->codeFor($batch), 'method' => 'qr', 'device_id' => 'd'])->assertOk();

        $this->assertNull(Card::sole()->activated_by);
        $this->assertSame([0, 0, 0], [Subscription::count(), ActivationAttempt::count(), LedgerEntry::where('type', 'activation')->count()]);
    }

    public function test_failed_checks_count_and_a_passed_one_does_not_reset_them(): void
    {
        $batch = $this->batch(1);
        $student = $this->verifiedStudent();

        foreach (range(1, 4) as $i) {
            $this->check($student, "WRNG-WRNG-WRN{$i}")->assertStatus(422)->assertJsonPath('code', 'CODE_INVALID');
        }
        $this->check($student, $this->codeFor($batch, 0, 'backup'))->assertOk();
        $this->check($student, 'WRNG-WRNG-WRN5')->assertStatus(422);
        $this->check($student, $this->codeFor($batch, 0, 'backup'))->assertStatus(429)->assertJsonPath('code', 'RATE_LIMITED');
        $this->open($student, $this->codeFor($batch, 0, 'backup'), $this->year(2))->assertStatus(429);
        $this->assertSame(5, $student->refresh()->failed_attempts);
    }

    public function test_the_card_opens_the_picked_courses_together_and_once(): void
    {
        [$a, $b, $c] = $this->year(3);
        $batch = $this->batch(2);
        $student = $this->verifiedStudent();
        $code = $this->codeFor($batch, 1, 'backup');

        $response = $this->open($student, strtolower($code), [$c, $a])
            ->assertCreated()->assertJsonPath('serial', $this->serialFor($batch, 1))->assertJsonPath('course_count', 2);

        $this->assertSame([$c, $a], array_column($response->json('credits'), 'course_id'));
        $this->assertSame([$c, $a], Subscription::orderBy('id')->pluck('course_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame($this->serialFor($batch, 1), ActivationAttempt::sole()->serial_input);

        // Sent again (double tap, lost answer): nothing new is opened, and it is not counted as a wrong code.
        $this->open($student, $code, [$c, $a])->assertStatus(409)->assertJsonPath('code', 'course_already_held');
        $this->assertSame([2, 1], [Subscription::count(), ActivationAttempt::count()]);
        $this->open($this->verifiedStudent(), $code, [$a, $b])->assertStatus(409)->assertJsonPath('code', 'USED_ALREADY');
    }

    public function test_a_wrong_choice_leaves_the_card_unused(): void
    {
        [$a, $b, $closed] = $this->year(3);
        Course::whereKey($closed)->update(['is_active' => false]);
        $other = $this->course($this->makeUniversity(['prefix' => 'XX']))->id;
        $code = $this->codeFor($this->batch(1), 0, 'backup');
        $student = $this->verifiedStudent();

        $this->open($student, $code, [$a])->assertStatus(422)->assertJsonPath('code', 'course_count_mismatch')->assertJsonPath('course_count', 2);
        $this->open($student, $code, [$a, $closed])->assertStatus(422)->assertJsonPath('code', 'course_not_available');
        $this->open($student, $code, [$a, $other])->assertStatus(422)->assertJsonPath('code', 'course_not_available');
        $this->open($student, $code, [$a, $a])->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->open($student, $code, [])->assertStatus(422)->assertJsonPath('code', 'validation_failed');

        $this->assertNull(Card::sole()->activated_by);
        $this->assertSame([0, 0], [Subscription::count(), ActivationAttempt::count()]);
        $this->open($student, $code, [$a, $b])->assertCreated();
    }

    public function test_the_free_course_comes_first_and_is_not_counted_while_enough_are_locked(): void
    {
        [$a, $b, $c] = $this->year(3);
        $code = $this->cardOf(2);
        $student = $this->verifiedStudent();
        $term = Term::create(['name_ar' => 'الفصل', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addDays(60)->toDateString()]);

        $this->check($student, $code)->assertStatus(422)->assertJsonPath('code', 'FREE_COURSE_FIRST');
        $this->open($student, $code, [$b, $c])->assertStatus(422)->assertJsonPath('code', 'FREE_COURSE_FIRST');
        $this->assertSame(0, ActivationAttempt::where('counted', true)->count());

        $term->delete();
        $free = $this->freeCourse($student, $a);
        $this->check($student, $code)->assertOk()->assertJsonPath('free_course_id', null);
        $this->open($student, $code, [$a, $b])->assertStatus(409)->assertJsonPath('code', 'course_already_held');
        $this->open($student, $code, [$b, $c])->assertCreated();
        $this->assertSame('free', $free->refresh()->source);
    }

    public function test_a_card_for_the_whole_year_takes_the_free_course_in_with_its_tasks(): void
    {
        [$a, $b, $c] = $this->year(3);
        $code = $this->cardOf(3);
        $student = $this->verifiedStudent();
        $free = $this->freeCourse($student, $a);
        $booking = $this->booking($student, $this->patient());

        $this->check($student, $code)->assertOk()->assertJsonPath('free_course_id', $a);
        $credits = $this->open($student, $code, [$b, $a, $c])->assertCreated()->json('credits');

        $free->refresh();
        $this->assertContains($free->id, array_column($credits, 'subscription_id'));
        $this->assertSame(['card', Card::sole()->id, 3], [$free->source, (int) $free->card_id, $student->subscriptions()->count()]);
        $this->assertSame($free->id, (int) $booking->refresh()->task->subscription_id);
        $this->assertSame('pending', $booking->status);
        $this->assertEqualsWithDelta(now()->addDays(180)->getTimestamp(), $free->expires_at->getTimestamp(), 5);

        // The free course is used up: no second one this term, and the card course can't be swapped.
        $this->getJson('/api/app/v1/free-course')->assertOk()->assertJsonPath('can_choose', false)->assertJsonPath('can_change', false);
        $fresh = $this->course($this->uni)->id;
        $this->putJson('/api/app/v1/free-course', ['course_id' => $fresh])->assertStatus(409)->assertJsonPath('code', 'free_course_in_card');
    }

    public function test_a_short_card_never_shortens_the_free_course(): void
    {
        [$a, $b] = $this->year(2);
        $code = $this->cardOf(2);
        CardTier::where('course_count', 2)->update(['validity_days' => 10]);
        $student = $this->verifiedStudent();
        $free = $this->freeCourse($student, $a);
        $until = $free->expires_at->toDateTimeString();

        $this->open($student, $code, [$a, $b])->assertCreated();
        $this->assertSame($until, $free->refresh()->expires_at->toDateTimeString());
    }

    public function test_a_card_with_more_courses_than_are_left_is_refused_and_stays_valid(): void
    {
        [$a, $b, $c, $d] = $this->year(4);
        $code = $this->cardOf(3);
        $student = $this->verifiedStudent();
        $free = $this->freeCourse($student, $a);
        $this->subscription($student, Course::find($b));
        $this->subscription($student, Course::find($c));

        // One locked course and the free one: two, and the card opens three.
        $this->check($student, $code)->assertStatus(422)->assertJsonPath('code', 'TOO_MANY_COURSES')
            ->assertJsonPath('course_count', 3)->assertJsonPath('available', 2);
        $this->open($student, $code, [$a, $d, 999])->assertStatus(422)->assertJsonPath('code', 'TOO_MANY_COURSES');

        $this->assertNull(Card::sole()->activated_by);
        $this->assertSame(['TOO_MANY_COURSES', 'TOO_MANY_COURSES'], ActivationAttempt::pluck('failure_code')->all()); // recorded, not counted
        $this->assertSame(0, ActivationAttempt::where('counted', true)->count());

        // A free course on hold is not lifted by a card.
        $free->update(['held' => true]);
        $this->check($student, $this->cardOf(2))->assertStatus(422)->assertJsonPath('available', 1);
    }

    public function test_wrong_codes_without_a_serial_count_and_are_never_stored(): void
    {
        $batch = $this->batch(1);
        $student = $this->verifiedStudent();
        $course = $this->year(2);

        $this->open($student, $this->serialFor($batch), $course)->assertStatus(422)->assertJsonPath('code', 'CODE_INVALID'); // the visible number is not the code
        $this->open($student, $this->codeFor($batch), $course)->assertStatus(422); // the QR code is not the typed one
        foreach (range(3, 5) as $i) {
            $this->open($student, "WRNG-WRNG-WRN{$i}", $course)->assertStatus(422);
        }
        $this->open($student, $this->codeFor($batch, 0, 'backup'), $course)->assertStatus(429)->assertJsonPath('code', 'RATE_LIMITED');

        $this->assertSame(5, ActivationAttempt::where('counted', true)->count());
        $this->assertSame([''], ActivationAttempt::where('counted', true)->distinct()->pluck('serial_input')->all());
        $this->assertNull(Card::where('batch_id', $batch->id)->value('activated_by'));
    }

    public function test_an_unverified_student_and_a_scan_without_a_serial_are_refused(): void
    {
        $batch = $this->batch(1);
        $pending = $this->verifiedStudent(['eligibility_status' => 'pending']);
        $this->open($pending, $this->codeFor($batch, 0, 'backup'), $this->year(2))->assertStatus(403)->assertJsonPath('code', 'NOT_VERIFIED');

        Sanctum::actingAs($this->verifiedStudent(), ['*'], 'student');
        $this->postJson('/api/app/v1/activations', ['code' => $this->codeFor($batch), 'method' => 'qr', 'device_id' => 'd', 'course_ids' => [1]])->assertStatus(422)->assertJsonValidationErrors('serial');
    }

    // ---- each check ------------------------------------------------------------------------

    public function test_not_verified(): void
    {
        $batch = $this->batch(1);
        $pending = $this->verifiedStudent(['eligibility_status' => 'pending']);

        $this->activate($pending, $this->serialFor($batch), $this->codeFor($batch))
            ->assertStatus(403)->assertJsonPath('code', 'NOT_VERIFIED')->assertJsonPath('message', trans('activation.NOT_VERIFIED', [], 'ar'));

        $this->assertFalse(ActivationAttempt::sole()->counted);
        $this->assertNull(Card::where('serial', $this->serialFor($batch))->value('activated_by'));
    }

    public function test_code_invalid_for_wrong_code_unknown_serial_and_bad_format(): void
    {
        $batch = $this->batch(1);
        $student = $this->verifiedStudent();

        foreach ([[$this->serialFor($batch), 'WRONGCODE'], ['DM-999999', $this->codeFor($batch)], ['not a serial', 'x']] as [$serial, $code]) {
            $this->activate($student, $serial, $code)->assertStatus(422)->assertJsonPath('code', 'CODE_INVALID');
        }

        $attempts = ActivationAttempt::orderBy('id')->get();
        $this->assertTrue($attempts->every(fn ($a) => $a->counted && $a->card_id === null));
        $this->assertSame([$this->serialFor($batch), 'DM-999999', 'not a serial'], $attempts->pluck('serial_input')->all());
    }

    public function test_batch_not_delivered_and_disabled(): void
    {
        $student = $this->verifiedStudent();
        $generated = $this->batch(1, 'generated');
        $printed = $this->batch(1, 'printed');
        $disabled = $this->batch(1, 'disabled');

        $this->activate($student, $this->serialFor($generated), $this->codeFor($generated))->assertStatus(422)->assertJsonPath('code', 'BATCH_NOT_DELIVERED');
        $this->activate($student, $this->serialFor($printed), $this->codeFor($printed))->assertStatus(422)->assertJsonPath('code', 'BATCH_NOT_DELIVERED');
        $this->activate($student, $this->serialFor($disabled), $this->codeFor($disabled))->assertStatus(422)->assertJsonPath('code', 'BATCH_DISABLED');

        $this->assertFalse(ActivationAttempt::where('counted', true)->exists());
        $this->assertSame(3, ActivationAttempt::whereNotNull('card_id')->count(), 'the code matched, so the card is recorded');
    }

    public function test_university_wrong_and_paused(): void
    {
        $batch = $this->batch(2);
        $other = $this->verifiedStudent(['university_id' => $this->makeUniversity()->id]);

        $this->activate($other, $this->serialFor($batch), $this->codeFor($batch))->assertStatus(422)->assertJsonPath('code', 'UNIVERSITY_WRONG');

        $this->uni->update(['accepts_activation' => false]);
        $this->activate($this->verifiedStudent(), $this->serialFor($batch, 1), $this->codeFor($batch, 1))
            ->assertStatus(422)->assertJsonPath('code', 'PAUSED_UNIVERSITY');
        $this->assertFalse(ActivationAttempt::where('counted', true)->exists());
    }

    public function test_expired_only_when_a_deadline_is_configured(): void
    {
        $batch = $this->batch(2);
        $student = $this->verifiedStudent();
        $this->travel(40)->days();

        config(['cards.activation_deadline_days' => 30]);
        $this->activate($student, $this->serialFor($batch), $this->codeFor($batch))->assertStatus(422)->assertJsonPath('code', 'EXPIRED');

        config(['cards.activation_deadline_days' => null]); // default: off
        $this->activate($student, $this->serialFor($batch), $this->codeFor($batch))->assertCreated();
    }

    public function test_used_already_is_counted(): void
    {
        $batch = $this->batch(1);
        $this->activate($this->verifiedStudent(), $this->serialFor($batch), $this->codeFor($batch))->assertCreated();

        $second = $this->verifiedStudent();
        $this->activate($second, $this->serialFor($batch), $this->codeFor($batch))->assertStatus(409)->assertJsonPath('code', 'USED_ALREADY');

        $this->assertTrue(ActivationAttempt::latest('id')->first()->counted);
        $this->assertSame(1, $second->fresh()->failed_attempts);
        $this->assertSame(2, Subscription::count(), 'no second set of credits');
        $this->assertSame(1, LedgerEntry::where('type', 'activation')->count());
    }

    public function test_checks_run_in_the_documented_order(): void
    {
        $disabled = $this->batch(1, 'disabled');
        $delivered = $this->batch(1);
        $other = $this->makeUniversity();

        // 2 before 3: unverified + wrong code → NOT_VERIFIED.
        $this->activate($this->verifiedStudent(['eligibility_status' => 'rejected']), $this->serialFor($delivered), 'WRONG')->assertJsonPath('code', 'NOT_VERIFIED');
        // 3 before 4: wrong code on a disabled card → CODE_INVALID (batch state never revealed).
        $this->activate($this->verifiedStudent(), $this->serialFor($disabled), 'WRONG')->assertJsonPath('code', 'CODE_INVALID');
        // 4 before 5: disabled batch + wrong university → BATCH_DISABLED.
        $this->activate($this->verifiedStudent(['university_id' => $other->id]), $this->serialFor($disabled), $this->codeFor($disabled))->assertJsonPath('code', 'BATCH_DISABLED');
        // 5 before 6: wrong university + paused own university → UNIVERSITY_WRONG.
        $this->uni->update(['accepts_activation' => false]);
        $this->activate($this->verifiedStudent(['university_id' => $other->id]), $this->serialFor($delivered), $this->codeFor($delivered))->assertJsonPath('code', 'UNIVERSITY_WRONG');
        // 6 before 8: paused + already used → PAUSED_UNIVERSITY.
        Card::where('serial', $this->serialFor($delivered))->update(['activated_by' => $this->verifiedStudent()->id, 'activated_at' => now()]);
        $this->activate($this->verifiedStudent(), $this->serialFor($delivered), $this->codeFor($delivered))->assertJsonPath('code', 'PAUSED_UNIVERSITY');
    }

    public function test_validation_and_auth(): void
    {
        $student = $this->verifiedStudent();
        Sanctum::actingAs($student, ['*'], 'student');

        $this->postJson('/api/app/v1/activations', ['serial' => 'DM-1', 'code' => 'X', 'method' => 'nfc', 'device_id' => 'd'])->assertStatus(422)->assertJsonPath('field', 'method');
        $this->postJson('/api/app/v1/activations', ['serial' => 'DM-1', 'method' => 'qr', 'device_id' => 'd'])->assertStatus(422)->assertJsonPath('field', 'code');
        $this->postJson('/api/app/v1/activations', ['serial' => 'DM-1', 'code' => 'X', 'method' => 'qr'])->assertStatus(422)->assertJsonPath('field', 'device_id');
        $this->assertSame(0, ActivationAttempt::count(), 'invalid requests are not attempts');

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/app/v1/activations', ['serial' => 'DM-1', 'code' => 'X', 'method' => 'qr', 'device_id' => 'd'])->assertStatus(401);
        $this->actingAsAdmin();
        $this->postJson('/api/app/v1/activations', ['serial' => 'DM-1', 'code' => 'X', 'method' => 'qr', 'device_id' => 'd'])->assertStatus(401);
    }

    // ---- no enumeration ---------------------------------------------------------------------

    public function test_unknown_serial_and_wrong_code_look_identical_and_do_the_same_work(): void
    {
        $batch = $this->batch(1);
        $student = $this->verifiedStudent();

        $hasher = new class extends CardCodeHasher
        {
            public int $verifications = 0;

            public function verify(string $code, string $storedHash): bool
            {
                $this->verifications++;

                return parent::verify($code, $storedHash);
            }
        };
        $this->app->instance(CardCodeHasher::class, $hasher);

        $wrongCode = $this->activate($student, $this->serialFor($batch), 'AAAABBBBCCCCDDDDEEEEFFFF');
        $afterWrong = $hasher->verifications;
        $unknown = $this->activate($student, 'DM-999999', 'AAAABBBBCCCCDDDDEEEEFFFF');

        $this->assertSame($wrongCode->status(), $unknown->status());
        $this->assertSame($wrongCode->json(), $unknown->json());
        $this->assertSame(1, $afterWrong, 'one hash comparison for a wrong code');
        $this->assertSame(2, $hasher->verifications, 'and one (dummy) comparison for an unknown serial');
    }

    // ---- counting and freeze ----------------------------------------------------------------

    public function test_five_counted_failures_freeze_for_fifteen_minutes_from_the_fifth(): void
    {
        $batch = $this->batch(1);
        $student = $this->verifiedStudent();
        $serial = $this->serialFor($batch);

        foreach (range(1, 5) as $i) {
            $this->activate($student, $serial, "WRONG{$i}")->assertStatus(422)->assertJsonPath('code', 'CODE_INVALID');
            $this->travel(10)->seconds();
        }
        $student->refresh();
        $this->assertSame(5, $student->failed_attempts);
        $this->assertNotNull($student->frozen_until);

        // Even the right code is refused now.
        $this->activate($student, $serial, $this->codeFor($batch))
            ->assertStatus(429)
            ->assertJsonPath('code', 'RATE_LIMITED')
            ->assertJsonPath('retry_after', fn ($s) => $s > 850 && $s <= 900)
            ->assertHeader('Retry-After');

        // Attempts during the freeze are logged, not counted, and don't extend it.
        $this->travel(10)->minutes();
        $this->activate($student, $serial, 'WRONG6')->assertStatus(429)->assertJsonPath('retry_after', fn ($s) => $s > 240 && $s <= 300);
        $frozen = ActivationAttempt::where('failure_code', 'RATE_LIMITED')->get();
        $this->assertCount(2, $frozen);
        $this->assertTrue($frozen->every(fn ($a) => ! $a->counted));

        // The freeze ends 15 minutes after the 5th failure.
        $this->travel(5)->minutes();
        $this->activate($student, $serial, $this->codeFor($batch))->assertCreated();
        $this->assertSame(0, $student->fresh()->failed_attempts);
        $this->assertNull($student->fresh()->frozen_until);
    }

    public function test_non_counted_failures_never_freeze(): void
    {
        $disabled = $this->batch(1, 'disabled');
        $student = $this->verifiedStudent();

        foreach (range(1, 7) as $i) {
            $this->activate($student, $this->serialFor($disabled), $this->codeFor($disabled))->assertJsonPath('code', 'BATCH_DISABLED');
        }

        $this->assertSame(0, $student->fresh()->failed_attempts);
        $this->assertSame(0, ActivationAttempt::where('counted', true)->count());
    }

    public function test_the_device_freezes_too_across_accounts(): void
    {
        $batch = $this->batch(2);

        foreach (range(1, 5) as $i) { // five different students, one shared device
            $this->activate($this->verifiedStudent(), $this->serialFor($batch), "WRONG{$i}", 'qr', 'shared-phone')->assertJsonPath('code', 'CODE_INVALID');
        }

        $this->activate($this->verifiedStudent(), $this->serialFor($batch), $this->codeFor($batch), 'qr', 'shared-phone')->assertStatus(429);
        $this->activate($this->verifiedStudent(), $this->serialFor($batch), $this->codeFor($batch), 'qr', 'other-phone')->assertCreated();
    }

    public function test_a_success_resets_the_counter(): void
    {
        $batch = $this->batch(3);
        $student = $this->verifiedStudent();

        foreach (range(1, 4) as $i) {
            $this->activate($student, $this->serialFor($batch), "WRONG{$i}");
        }
        $this->activate($student, $this->serialFor($batch), $this->codeFor($batch))->assertCreated();
        foreach (range(1, 4) as $i) {
            $this->activate($student, $this->serialFor($batch, 1), "WRONG{$i}")->assertJsonPath('code', 'CODE_INVALID');
        }

        $this->activate($student, $this->serialFor($batch, 2), $this->codeFor($batch, 2))->assertCreated();
    }

    // ---- fraud alerts ------------------------------------------------------------------------

    public function test_repeated_failures_and_freeze_alerts_without_duplicates(): void
    {
        $batch = $this->batch(1);
        $student = $this->verifiedStudent();

        foreach (range(1, 2) as $i) {
            $this->activate($student, $this->serialFor($batch), "WRONG{$i}");
        }
        $this->assertSame(0, FraudAlert::count());

        $this->activate($student, $this->serialFor($batch), 'WRONG3');
        $this->assertSame(1, FraudAlert::where('type', 'repeated_failures')->where('student_id', $student->id)->where('status', 'open')->count());

        $this->activate($student, $this->serialFor($batch), 'WRONG4');
        $this->activate($student, $this->serialFor($batch), 'WRONG5'); // freeze starts
        $this->activate($student, $this->serialFor($batch), 'WRONG6'); // frozen

        $this->assertSame(1, FraudAlert::where('type', 'repeated_failures')->count(), 'no duplicate while open');
        $frozen = FraudAlert::where('type', 'device_frozen')->get()->keyBy('subject');
        $this->assertSame('frozen_15m', $frozen["student:{$student->id}"]->auto_action);
        $this->assertSame('frozen_15m', $frozen['device:device-1']->auto_action);
        $this->assertCount(2, $frozen);

        // Once reviewed, a new episode can raise a new alert.
        FraudAlert::where('type', 'repeated_failures')->update(['status' => 'reviewed']);
        $this->travel(16)->minutes();
        foreach (range(7, 9) as $i) {
            $this->activate($student, $this->serialFor($batch), "WRONG{$i}");
        }
        $this->assertSame(2, FraudAlert::where('type', 'repeated_failures')->count());
    }

    public function test_device_many_failures_alert(): void
    {
        // With the default freeze (5) a device can't reach 11 counted failures in 15 minutes:
        // the freeze fires first. Raise the freeze threshold to exercise the backstop alert.
        config(['activation.max_counted_failures' => 50]);
        $batch = $this->batch(1);

        foreach (range(1, 11) as $i) {
            $this->activate($this->verifiedStudent(), $this->serialFor($batch), "WRONG{$i}", 'qr', 'farm-phone');
        }

        $this->assertSame(1, FraudAlert::where('type', 'device_many_failures')->where('subject', 'device:farm-phone')->count());
    }

    public function test_same_card_tried_by_three_accounts(): void
    {
        $batch = $this->batch(1);
        $serial = $this->serialFor($batch);

        $this->activate($this->verifiedStudent(), $serial, 'WRONG', 'qr', 'a');
        $this->activate($this->verifiedStudent(), $serial, 'WRONG', 'qr', 'b');
        $this->assertSame(0, FraudAlert::where('type', 'same_card_multiple_accounts')->count());

        $this->activate($this->verifiedStudent(), $serial, $this->codeFor($batch), 'qr', 'c')->assertCreated();
        $this->activate($this->verifiedStudent(), $serial, $this->codeFor($batch), 'qr', 'd')->assertStatus(409);

        $alert = FraudAlert::where('type', 'same_card_multiple_accounts')->sole();
        $this->assertSame("serial:{$serial}", $alert->subject);
    }

    public function test_manual_entry_blocked_after_ten_failures_on_one_serial_but_qr_still_works(): void
    {
        $batch = $this->batch(1);
        $serial = $this->serialFor($batch);

        // 10 failures by several students on separate devices (each stays under its own freeze).
        foreach (range(1, 10) as $i) {
            $student = $this->verifiedStudent();
            $this->activate($student, $serial, "BAD-CODE-{$i}", 'manual', "dev-{$i}")->assertJsonPath('code', 'CODE_INVALID');
        }
        $this->assertSame(1, FraudAlert::where('type', 'card_manual_blocked')->where('subject', "serial:{$serial}")->count());

        $owner = $this->verifiedStudent();
        $this->activate($owner, $serial, $this->codeFor($batch, 0, 'backup'), 'manual', 'owner-phone')
            ->assertStatus(423)->assertJsonPath('code', 'MANUAL_ENTRY_BLOCKED')->assertJsonPath('retry_after', fn ($s) => $s > 86000);
        $this->assertFalse(ActivationAttempt::latest('id')->first()->counted);

        $this->activate($owner, $serial, $this->codeFor($batch), 'qr', 'owner-phone')->assertCreated();
    }

    public function test_manual_block_behaves_the_same_for_a_serial_that_does_not_exist(): void
    {
        $this->batch(1);

        foreach (range(1, 10) as $i) {
            $this->activate($this->verifiedStudent(), 'DM-777777', "BAD-{$i}", 'manual', "dev-{$i}");
        }

        $this->activate($this->verifiedStudent(), 'DM-777777', 'ANY', 'manual', 'x')->assertStatus(423)->assertJsonPath('code', 'MANUAL_ENTRY_BLOCKED');
    }

    public function test_manual_block_ends_after_24_hours(): void
    {
        $batch = $this->batch(1);
        $serial = $this->serialFor($batch);
        foreach (range(1, 10) as $i) {
            $this->activate($this->verifiedStudent(), $serial, "BAD-{$i}", 'manual', "dev-{$i}");
        }

        $this->travel(24)->hours();
        $this->travel(1)->minutes();
        $this->activate($this->verifiedStudent(), $serial, $this->codeFor($batch, 0, 'backup'), 'manual', 'later')->assertCreated();
    }

    // ---- leaks ---------------------------------------------------------------------------------

    public function test_no_code_or_hash_leaks_into_responses_logs_attempts_audits_or_events(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.json_encode($e->context);
        });
        $dispatched = [];
        Event::listen([CardActivated::class, ActivationFailed::class], function ($e) use (&$dispatched) {
            $dispatched[] = serialize($e);
        });

        $batch = $this->batch(3);
        $student = $this->verifiedStudent();
        $responses = [
            $this->activate($student, $this->serialFor($batch), $this->codeFor($batch))->getContent(),
            $this->activate($student, $this->serialFor($batch, 1), $this->codeFor($batch, 1, 'backup'), 'manual')->getContent(),
            $this->activate($student, $this->serialFor($batch, 2), substr($this->codeFor($batch, 2), 0, 23).'Z')->getContent(),
            $this->activate($student, $this->serialFor($batch), $this->codeFor($batch))->getContent(), // used already
        ];

        $cards = Card::all()->makeVisible(['activation_code_hash', 'backup_code_hash']);
        $needles = array_merge(
            array_merge(...array_map(fn ($c) => [$c['activation'], $c['backup'], str_replace('-', '', $c['backup'])], array_values($this->codes[$batch->id]))),
            $cards->pluck('activation_code_hash')->all(),
            $cards->pluck('backup_code_hash')->all(),
            [substr($this->codeFor($batch, 2), 0, 23).'Z'],
        );

        $haystacks = [
            'responses' => implode("\n", $responses),
            'attempts' => ActivationAttempt::all()->toJson(),
            'audit' => AuditLog::all()->toJson(),
            'alerts' => FraudAlert::all()->toJson(),
            'logs' => implode("\n", $logged),
            'events' => implode("\n", $dispatched),
        ];
        foreach ($haystacks as $where => $haystack) {
            foreach ($needles as $needle) {
                $this->assertStringNotContainsString($needle, $haystack, "secret leaked into {$where}");
            }
        }
    }
}
