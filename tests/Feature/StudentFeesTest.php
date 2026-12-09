<?php

namespace Tests\Feature;

use App\Models\Accounts\Account;
use App\Models\Accounts\CashAccount;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\PaymentMethod;
use App\Models\AuditLog;
use App\Models\Fees\Cancellation;
use App\Models\Fees\Head;
use App\Models\Fees\Receipt;
use App\Models\Fees\Request as FeeRequest;
use App\Models\Fees\Waiver;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\Balances;
use App\Services\Accounts\Settings;
use App\Services\DuesService;
use App\Services\Fees\Accounts;
use App\Services\Fees\Rules;
use App\Services\Fees\Words;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class StudentFeesTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private User $cashier;
    private User $accountant;
    private User $head;
    private FiscalYear $year;
    private SchoolClass $class;
    private Student $rahim;
    private Student $karim;
    private Head $tuition;
    private Head $exam;
    private PaymentMethod $cash;
    private PaymentMethod $bkash;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-08-20 10:00:00');
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->cashier = $this->makeUser(User::ROLE_CASHIER);
        $this->accountant = $this->makeUser('accountant');
        $this->head = $this->makeUser('head_teacher');
        $this->year = FiscalYear::create(['name' => '2026-27', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->class = $this->makeClass('Class 8', 'A', 2026);
        $this->rahim = $this->makeStudent($this->class, 'Rahim Uddin');
        $this->karim = $this->makeStudent($this->class, 'Karim Ali');
        $this->tuition = Head::where('name_en', 'Tuition Fee')->firstOrFail();
        $this->exam = Head::where('name_en', 'Examination Fee')->firstOrFail();
        $this->cash = PaymentMethod::where('kind', 'cash')->firstOrFail();

        $ledger = Account::create(['code' => 'T-BK', 'name_en' => 'bKash', 'type' => 'asset']);
        $wallet = CashAccount::create(['type' => 'wallet', 'name' => 'bKash', 'account_id' => $ledger->id, 'wallet_provider' => 'bKash', 'account_number' => '017']);
        $this->bkash = PaymentMethod::where('kind', 'mobile_banking')->firstOrFail();
        $this->bkash->update(['cash_account_id' => $wallet->id, 'is_active' => true]);
        $this->amount($this->tuition, 1000);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- helpers ----------------------------------------------------------------------------------------------------

    private function ok($response)
    {
        return $response->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function amount(Head $head, $amount, array $scope = []): void
    {
        $this->ok($this->actingAs($this->accountant)->put(route('fee.setup.save'), $scope + ['session' => '2026', 'class_name' => 'Class 8', 'amounts' => [$head->id => $amount]]));
    }

    private function raise(string $month, array $over = [])
    {
        return $this->actingAs($this->accountant)->post(route('fee.generate.run'), $over + ['session' => '2026', 'classes' => [$this->class->id], 'heads' => [$this->tuition->id],
            'frequency' => 'monthly', 'month' => $month, 'due_date' => "{$month}-10", 'confirm' => true]);
    }

    private function rules(array $change): void
    {
        $rules = app(Rules::class)->global();

        foreach ($change as $group => $values) {
            $rules[$group] = array_replace($rules[$group], $values);
        }

        $this->ok($this->actingAs($this->accountant)->put(route('fee.rules.save'), ['rules' => $rules]));
        app(Rules::class)->forget();
    }

    private function due(Student $s, string $month): ?object
    {
        return DB::table('fee_dues')->where('student_id', $s->id)->where('period_key', "m:{$month}")->first();
    }

    private function quote(Student $s, array $choice, ?User $by = null): array
    {
        return $this->actingAs($by ?? $this->cashier)->postJson(route('fee.quote', $s), $choice + ['dues' => []])->assertOk()->json();
    }

    private function collect(Student $s, array $choice, array $payments, ?User $by = null, array $extra = [])
    {
        return $this->actingAs($by ?? $this->cashier)->post(route('fee.collect.store', $s), $choice + $extra + ['dues' => [], 'token' => (string) Str::uuid(), 'payments' => $payments]);
    }

    private function cashPay($amount): array
    {
        return [['method' => $this->cash->id, 'amount' => $amount, 'reference' => null]];
    }

    private function balance(string $key, ?Student $s = null): string
    {
        $id = Account::where('system_key', $key)->value('id');

        return app(Balances::class)->of($this->year, [$id], $s ? ['student_id' => $s->id] : [])[$id]['balance'];
    }

    /** the whole ledger always balances */
    private function assertBooksBalance(): void
    {
        $sum = DB::table('journal_lines')->selectRaw('SUM(debit) d, SUM(credit) c')->first();
        $this->assertSame((string) $sum->d, (string) $sum->c);
    }

    // ---- generation -------------------------------------------------------------------------------------------------

    public function test_dues_are_raised_once_with_waivers_and_posted(): void
    {
        $this->ok($this->actingAs($this->accountant)->post(route('fee.waivers.store'), ['student_id' => $this->karim->id, 'fee_head_id' => $this->tuition->id,
            'waiver_type_id' => DB::table('waiver_types')->value('id'), 'mode' => 'percent', 'value' => 25, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'reason' => 'Poor fund']));
        $waiver = Waiver::firstOrFail();
        $this->actingAs($this->accountant)->post(route('fee.waivers.decide', $waiver), ['approve' => true])->assertForbidden();
        $this->ok($this->actingAs($this->head)->post(route('fee.waivers.decide', $waiver), ['approve' => true]));

        // a preview writes nothing
        $this->ok($this->raise('2026-07', ['confirm' => false]))->assertSessionHas('generation', fn ($g) => $g['dues'] === 2 && $g['amount'] === '2000.00' && $g['waiver'] === '250.00');
        $this->assertSame(0, DB::table('fee_dues')->count());

        $this->ok($this->raise('2026-07'));
        $this->ok($this->raise('2026-07'))->assertSessionHas('generation', fn ($g) => $g['dues'] === 0);       // skipped the second time

        $this->assertSame(2, DB::table('fee_dues')->count());
        $this->assertSame(['1000.00', '250.00', '750.00'], array_values((array) DB::table('fee_dues')->where('student_id', $this->karim->id)->first(['amount', 'waiver', 'balance'])));
        $this->assertSame(['1750.00', '250.00', '750.00'], [$this->balance('student_receivable'), $this->balance('waiver_expense'), $this->balance('student_receivable', $this->karim)]);
        $income = app(Balances::class)->of($this->year, [$this->tuition->account_id])[$this->tuition->account_id]['balance'];
        $this->assertSame('2000.00', $income);
        $this->assertBooksBalance();
        $this->assertSame(750.0, app(DuesService::class)->for($this->karim)['total']);
    }

    public function test_amounts_follow_the_narrowest_setting_and_the_students_own(): void
    {
        $this->amount($this->tuition, 1200, ['section' => 'A']);
        $this->ok($this->actingAs($this->accountant)->post(route('fee.overrides.save'), ['student_id' => $this->karim->id, 'fee_head_id' => $this->tuition->id, 'amount' => 0]));
        $this->raise('2026-07');

        $this->assertSame('1200.00', $this->due($this->rahim, '2026-07')->amount);
        $this->assertNull($this->due($this->karim, '2026-07'));                                              // left out
    }

    public function test_a_one_time_fee_is_charged_once_and_needs_a_fiscal_year(): void
    {
        $admission = Head::where('name_en', 'Admission Fee')->firstOrFail();
        $this->amount($admission, 500);
        $data = ['frequency' => 'one_time', 'heads' => [$admission->id], 'due_date' => '2026-08-31'];
        $this->ok($this->raise('2026-07', $data));
        $this->ok($this->raise('2026-08', $data))->assertSessionHas('generation', fn ($g) => $g['dues'] === 0);
        $this->assertSame(2, DB::table('fee_dues')->count());

        Carbon::setTestNow('2028-01-01');
        $this->raise('2028-01')->assertSessionHasErrors('ledger');
        $this->assertNull($this->due($this->rahim, '2028-01'));
    }

    // ---- collection -------------------------------------------------------------------------------------------------

    public function test_collecting_with_two_methods_posts_and_makes_a_receipt(): void
    {
        $this->raise('2026-07');
        $this->raise('2026-08');
        $ids = DB::table('fee_dues')->where('student_id', $this->rahim->id)->orderBy('period_start')->pluck('id')->all();
        $pay = [['method' => $this->cash->id, 'amount' => '1500', 'reference' => null], ['method' => $this->bkash->id, 'amount' => '600', 'reference' => 'TX9']];

        $this->collect($this->rahim, ['dues' => $ids], [['method' => $this->bkash->id, 'amount' => 2000, 'reference' => '']])->assertSessionHasErrors('payments');
        $this->collect($this->rahim, ['dues' => $ids], $this->cashPay(1999))->assertSessionHasErrors('payments');
        $this->collect($this->rahim, ['dues' => $ids], [['method' => $this->bkash->id, 'amount' => 2100, 'reference' => 'T']])->assertSessionHasErrors('payments');   // change only from cash

        $token = (string) Str::uuid();
        $this->collect($this->rahim, ['dues' => $ids], $pay, null, ['token' => $token])->assertSessionHas('success')->assertRedirect();
        $this->collect($this->rahim, ['dues' => $ids], $pay, null, ['token' => $token])->assertSessionHasErrors('collect');

        $r = Receipt::firstOrFail();
        $this->assertSame(['MR-2026-000001', '2000.00', '2100.00', '100.00'], [$r->receipt_no, $r->total, $r->tendered, $r->change_given]);
        $this->assertSame(['1400.00', '600.00'], DB::table('fee_receipt_payments')->orderBy('id')->pluck('amount')->all());
        $this->assertSame(['1400.00', '0.00'], [$this->balance('cash'), $this->balance('student_receivable', $this->rahim)]);
        $this->assertSame(0, DB::table('fee_dues')->where('student_id', $this->rahim->id)->where('balance', '>', 0)->count());
        $this->assertSame('2000.00', $r->snapshot['previous_due']);
        $this->assertBooksBalance();
        $this->assertArrayHasKey('fee records', $this->rahim->deletionBlockers());
    }

    public function test_late_fee_part_payment_order_and_frozen_remainder(): void
    {
        $this->rules(['late' => ['enabled' => true, 'type' => 'fixed_once', 'value' => 50, 'grace_days' => 5], 'general' => ['later_month' => 'allow']]);
        $this->raise('2026-07');
        $this->raise('2026-08');
        [$july, $august] = [$this->due($this->rahim, '2026-07'), $this->due($this->rahim, '2026-08')];

        $q = $this->quote($this->rahim, ['dues' => [$july->id, $august->id], 'amount' => 1200]);
        $this->assertSame(['100.00', '2100.00'], [$q['totals']['late'], $q['totals']['need']]);
        // late fees first, then the oldest due
        $this->assertSame(['50.00', '1000.00', '50.00', '100.00'], [$q['rows'][$july->id]['late_pay'], $q['rows'][$july->id]['pay'], $q['rows'][$august->id]['late_pay'], $q['rows'][$august->id]['pay']]);

        $this->ok($this->collect($this->rahim, ['dues' => [$july->id, $august->id], 'amount' => 1200], $this->cashPay(1200)));
        $this->assertSame('900.00', $this->due($this->rahim, '2026-08')->balance);
        $this->assertSame('100.00', $this->balance('late_fee_income'));
        // a fixed late fee already paid is not charged again
        $this->assertSame('0.00', $this->quote($this->rahim, ['dues' => [$august->id]])['totals']['late']);

        // late fee paid last: clearing the fee leaves it owed
        $this->rules(['partial' => ['late_first' => false]]);
        $july = $this->due($this->karim, '2026-07');
        $this->ok($this->collect($this->karim, ['dues' => [$july->id], 'amount' => 1000], $this->cashPay(1000)));
        $this->assertSame(['50.00', '50.00'], [$this->due($this->karim, '2026-07')->late_frozen, $this->due($this->karim, '2026-07')->balance]);
        $this->ok($this->collect($this->karim, ['dues' => [$july->id]], $this->cashPay(50)));
        $this->assertSame('0.00', $this->due($this->karim, '2026-07')->balance);
        $this->assertBooksBalance();
    }

    public function test_late_fee_kinds_cap_and_overrides(): void
    {
        $this->raise('2026-07');                                   // due 10 July; today 20 August
        $due = DB::table('fee_dues as d')->join('classes as c', 'c.id', '=', 'd.class_id')->where('d.student_id', $this->rahim->id)->first(['d.*', 'c.class_name']);
        $late = function (array $over) {
            $this->rules(['late' => $over + ['enabled' => true, 'grace_days' => 0, 'max' => 0, 'heads' => []]]);

            return fn ($due) => app(Rules::class)->lateFee($due, '2026-08-20');
        };

        $this->assertSame(41000, $late(['type' => 'per_day', 'value' => 10])($due));
        $this->assertSame(20000, $late(['type' => 'per_month', 'value' => 100])($due));      // second month begun
        $this->assertSame(2500, $late(['type' => 'percent', 'value' => 2.5])($due));
        $this->assertSame(15000, $late(['type' => 'per_day', 'value' => 10, 'max' => 150])($due));
        $this->assertSame(0, $late(['type' => 'fixed_once', 'value' => 10, 'heads' => [$this->exam->id]])($due));
        $this->assertSame(0, $late(['type' => 'fixed_once', 'value' => 10, 'grace_days' => 60])($due));

        // a special rule of the class and head wins
        $late(['type' => 'fixed_once', 'value' => 10]);
        $this->ok($this->actingAs($this->accountant)->post(route('fee.rules.special'), ['class_name' => 'Class 8', 'fee_head_id' => $this->tuition->id, 'groups' => ['late'],
            'rules' => ['late' => ['enabled' => true, 'type' => 'fixed_once', 'value' => 77, 'grace_days' => 0, 'max' => 0, 'heads' => [], 'can_waive' => false]]]));
        app(Rules::class)->forget();
        $this->assertSame(7700, app(Rules::class)->lateFee($due, '2026-08-20'));
        $this->assertStringContainsString('cannot be waived', $this->quote($this->rahim, ['dues' => [$due->id], 'waive' => [$due->id], 'waive_reason' => 'x'], $this->accountant)['errors'][0]);
    }

    public function test_waiving_discount_and_their_permissions(): void
    {
        $this->rules(['late' => ['enabled' => true, 'value' => 50], 'discount' => ['max_type' => 'percent', 'max_value' => 10, 'roles' => []], 'general' => ['later_month' => 'allow']]);
        $this->raise('2026-07');
        $id = $this->due($this->rahim, '2026-07')->id;
        $choice = ['dues' => [$id], 'waive' => [$id], 'discount' => 100];

        // the cashier may neither waive nor discount
        $errors = implode(' ', $this->quote($this->rahim, $choice)['errors']);
        $this->assertStringContainsString('may not waive', $errors);
        $this->assertStringContainsString('discount is not allowed', $errors);

        $this->collect($this->rahim, $choice, $this->cashPay(900), $this->accountant)->assertSessionHasErrors('collect');          // reasons missing
        $this->assertStringContainsString('at most 100.00', implode(' ', $this->quote($this->rahim, ['dues' => [$id], 'discount' => 101, 'discount_reason' => 'x'], $this->accountant)['errors']));
        $this->ok($this->collect($this->rahim, $choice + ['waive_reason' => 'Illness', 'discount_reason' => 'Hardship'], $this->cashPay(900), $this->accountant));

        $r = Receipt::firstOrFail();
        $this->assertSame(['900.00', '100.00', '50.00', '0.00'], [$r->total, $r->discount, $r->late_waived, $this->due($this->rahim, '2026-07')->balance]);
        $this->assertSame(['100.00', '0.00'], [$this->balance('discount_expense'), $this->balance('late_fee_income')]);
        $this->assertSame('Illness', AuditLog::where('event', 'fee.collected')->first()->changes['waive_reason']);

        // limiting discounts to a role
        $this->rules(['discount' => ['roles' => ['head_teacher']]]);
        $this->assertFalse($this->quote($this->karim, ['dues' => []], $this->accountant)['limits']['may_discount']);
    }

    public function test_part_payment_limits_allocation_and_month_order(): void
    {
        $this->raise('2026-07');
        $this->raise('2026-08');
        [$july, $august] = [$this->due($this->rahim, '2026-07')->id, $this->due($this->rahim, '2026-08')->id];

        $this->rules(['partial' => ['allow' => false]]);
        $this->collect($this->rahim, ['dues' => [$july], 'amount' => 500], $this->cashPay(500))->assertSessionHasErrors('collect');
        $this->rules(['partial' => ['allow' => true, 'min_type' => 'percent', 'min_value' => 60]]);
        $this->collect($this->rahim, ['dues' => [$july], 'amount' => 500], $this->cashPay(500))->assertSessionHasErrors('collect');

        // August while July is due: warned, then blocked
        $this->rules(['partial' => ['min_type' => 'none'], 'general' => ['later_month' => 'warn']]);
        $this->collect($this->rahim, ['dues' => [$august]], $this->cashPay(1000))->assertSessionHasErrors('collect');
        $this->rules(['general' => ['later_month' => 'block']]);
        $this->collect($this->rahim, ['dues' => [$august]], $this->cashPay(1000), null, ['confirmed' => true])->assertSessionHasErrors('collect');
        $this->rules(['general' => ['later_month' => 'warn'], 'partial' => ['order' => 'manual']]);
        $q = $this->quote($this->rahim, ['dues' => [$july, $august], 'amounts' => [$july => 100, $august => 200]]);
        $this->assertSame(['300.00', '100.00', '200.00'], [$q['totals']['to_collect'], $q['rows'][$july]['pay'], $q['rows'][$august]['pay']]);
        $this->ok($this->collect($this->rahim, ['dues' => [$august]], $this->cashPay(1000), null, ['confirmed' => true]));
    }

    public function test_advance_is_limited_and_used_by_the_next_dues(): void
    {
        $this->raise('2026-07');
        $id = $this->due($this->rahim, '2026-07')->id;
        $this->rules(['advance' => ['max_months' => 3]]);

        $this->collect($this->rahim, ['advance' => 500], $this->cashPay(500))->assertSessionHasErrors('collect');                    // July still due
        $this->collect($this->rahim, ['dues' => [$id], 'advance' => 3001], $this->cashPay(4001))->assertSessionHasErrors('collect');
        $this->ok($this->collect($this->rahim, ['dues' => [$id], 'advance' => 1500], $this->cashPay(2500)));
        $this->assertSame(['1500.00', '150000'], [$this->balance('student_advance'), (string) app(Accounts::class)->advance(Accounts::profile($this->rahim))]);

        $this->raise('2026-08');
        $this->raise('2026-09');
        $this->assertSame(['0.00', '500.00'], [$this->due($this->rahim, '2026-08')->balance, $this->due($this->rahim, '2026-09')->balance]);
        $this->assertSame(['0.00', '500.00'], [$this->balance('student_advance'), $this->balance('student_receivable', $this->rahim)]);
        $statement = app(Accounts::class)->statement(Accounts::profile($this->rahim));
        $this->assertSame('500.00', $statement['balance']);
        $this->assertBooksBalance();
    }

    public function test_rounding_and_later_charges(): void
    {
        $this->rules(['general' => ['rounding' => 5]]);
        $this->amount($this->tuition, '1002.50');
        $this->raise('2026-07');

        $this->assertSame('1005.00', $this->due($this->rahim, '2026-07')->balance);
        $this->assertSame('2010.00', $this->balance('student_receivable'));
    }

    // ---- cancel and refund ------------------------------------------------------------------------------------------

    public function test_cancelling_a_receipt_needs_approval_and_reverses_everything(): void
    {
        $this->raise('2026-07');
        $id = $this->due($this->rahim, '2026-07')->id;
        $this->collect($this->rahim, ['dues' => [$id], 'amount' => 400], $this->cashPay(400));
        $first = Receipt::latest('id')->first();
        $this->collect($this->rahim, ['dues' => [$id]], $this->cashPay(600));
        $second = Receipt::latest('id')->first();

        $this->actingAs($this->cashier)->post(route('fee.receipt.cancel', $first), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->accountant)->post(route('fee.receipt.cancel', $first), ['reason' => 'x'])->assertSessionHasErrors('reason');      // a later one paid it too
        $this->ok($this->actingAs($this->accountant)->post(route('fee.receipt.cancel', $second), ['reason' => 'Wrong student']));
        $this->assertSame(['posted', '0.00'], [$second->fresh()->status, $this->due($this->rahim, '2026-07')->balance]);                          // nothing yet

        $q = FeeRequest::firstOrFail();
        $this->actingAs($this->cashier)->post(route('fee.requests.decide', $q), ['approve' => true])->assertForbidden();
        $this->ok($this->actingAs($this->head)->post(route('fee.requests.decide', $q), ['approve' => true]));

        $this->assertSame(['cancelled', '600.00', '400.00'], [$second->fresh()->status, $this->due($this->rahim, '2026-07')->balance, $this->balance('cash')]);
        $this->assertSame('reversed', $second->journalEntry->fresh()->status);
        $this->actingAs($this->head)->post(route('fee.requests.decide', $q), ['approve' => true])->assertSessionHasErrors('approval');
        $this->assertSame(2, Receipt::count());                                      // still visible
        $this->assertBooksBalance();
        $this->expectException(\LogicException::class);
        $second->delete();
    }

    public function test_refunds_of_advance_and_refundable_fees(): void
    {
        $this->raise('2026-07');
        $id = $this->due($this->rahim, '2026-07')->id;
        $this->collect($this->rahim, ['dues' => [$id], 'advance' => 800], $this->cashPay(1800));
        $receipt = Receipt::firstOrFail();
        $ask = ['student_id' => $this->rahim->id, 'method' => $this->cash->id, 'reason' => 'Leaving', 'item_id' => null];

        $this->actingAs($this->accountant)->post(route('fee.refunds.store'), $ask + ['amount' => 801])->assertSessionHasErrors('amount');
        $item = DB::table('fee_receipt_items')->where('kind', 'fee')->value('id');
        $this->actingAs($this->accountant)->post(route('fee.refunds.store'), ['item_id' => $item, 'amount' => 10] + $ask)->assertSessionHasErrors('amount');   // not refundable
        $this->ok($this->actingAs($this->accountant)->post(route('fee.refunds.store'), $ask + ['amount' => 800]));
        $this->actingAs($this->accountant)->post(route('fee.refunds.store'), $ask + ['amount' => 1])->assertSessionHasErrors('amount');            // already asked
        $this->ok($this->actingAs($this->head)->post(route('fee.requests.decide', FeeRequest::first()), ['approve' => true]));

        $this->assertSame(['0.00', '1000.00'], [$this->balance('student_advance'), $this->balance('cash')]);
        $this->actingAs($this->accountant)->post(route('fee.receipt.cancel', $receipt), ['reason' => 'x'])->assertSessionHasErrors('reason');       // advance gone

        $this->tuition->update(['refundable' => true]);
        $this->ok($this->actingAs($this->accountant)->post(route('fee.refunds.store'), ['item_id' => $item, 'amount' => 300] + $ask));
        $this->ok($this->actingAs($this->admin)->post(route('fee.requests.decide', FeeRequest::latest('id')->first()), ['approve' => true]));
        $this->assertSame('700.00', $this->balance('cash'));
        $this->assertBooksBalance();
    }

    // ---- cancelling wrongly raised dues -----------------------------------------------------------------------------

    private function askToCancel(array $data, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->accountant)->post(route('fee.cancellations.store'), $data + ['reason' => 'Raised by mistake']);
    }

    private function decideCancel(Cancellation $c, bool $approve = true, ?User $by = null, ?string $remarks = null)
    {
        return $this->actingAs($by ?? $this->head)->post(route('fee.cancellations.decide', $c), ['approve' => $approve, 'remarks' => $remarks]);
    }

    public function test_a_wrong_due_is_cancelled_through_approval_and_stays_visible(): void
    {
        $this->raise('2026-07');
        $due = $this->due($this->rahim, '2026-07');
        $data = ['kind' => 'student', 'student_id' => $this->rahim->id, 'dues' => [$due->id]];

        $this->askToCancel($data, $this->cashier)->assertForbidden();
        $this->askToCancel(['reason' => ''] + $data)->assertSessionHasErrors('reason');
        // another student's due is not taken along
        $this->askToCancel(['dues' => [$this->due($this->karim, '2026-07')->id]] + $data)->assertSessionHasErrors('dues');
        $this->ok($this->askToCancel($data));
        $this->askToCancel($data)->assertSessionHasErrors('dues');                                   // already waiting
        $this->assertSame('1000.00', $this->due($this->rahim, '2026-07')->balance);                  // nothing until approved

        $c = Cancellation::firstOrFail();
        $this->decideCancel($c, true, $this->accountant)->assertForbidden();
        $this->decideCancel($c, false)->assertSessionHasErrors('remarks');
        $this->ok($this->decideCancel($c));
        $this->decideCancel($c)->assertSessionHasErrors('approval');

        $row = DB::table('fee_dues')->find($due->id);
        $this->assertSame(['0.00', '1000.00'], [$row->balance, $row->amount]);                       // kept and marked
        $this->assertNotNull($row->cancelled_at);
        $income = app(Balances::class)->of($this->year, [$this->tuition->account_id])[$this->tuition->account_id]['balance'];
        $this->assertSame(['1000.00', '1000.00', '0.00'], [$income, $this->balance('student_receivable'), $this->balance('student_receivable', $this->rahim)]);
        $this->assertSame(1, AuditLog::where('event', 'fee.dues_cancelled')->count());
        $statement = app(Accounts::class)->statement(Accounts::profile($this->rahim));
        $this->assertSame('0.00', $statement['balance']);
        $this->assertStringContainsString('cancelled: Raised by mistake', $statement['rows'][0]['text']);
        $this->assertSame(0.0, app(DuesService::class)->for($this->rahim)['total']);
        $this->actingAs($this->cashier)->get(route('fee.collect', ['student' => $this->rahim->id]))->assertInertia(fn (Page $p) => $p->has('student.dues', 0)->has('student.cancelled', 1));

        // the period can be raised again, correctly
        $this->ok($this->raise('2026-07'))->assertSessionHas('generation', fn ($g) => $g['dues'] === 1);
        $this->assertSame('1000.00', $this->due($this->rahim, '2026-07')->balance);
        $this->assertBooksBalance();
    }

    public function test_a_batch_is_cancelled_with_waivers_and_advance_returned_and_paid_dues_left_out(): void
    {
        $this->ok($this->actingAs($this->accountant)->post(route('fee.waivers.store'), ['student_id' => $this->karim->id, 'fee_head_id' => $this->tuition->id,
            'waiver_type_id' => DB::table('waiver_types')->value('id'), 'mode' => 'percent', 'value' => 25, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'reason' => 'Poor fund']));
        $this->ok($this->actingAs($this->head)->post(route('fee.waivers.decide', Waiver::first()), ['approve' => true]));
        // Karim holds an advance that the wrong batch will use
        $this->ok($this->actingAs($this->accountant)->put(route('fee.setup.save'), ['session' => '2026', 'class_name' => 'Class 8', 'amounts' => [$this->tuition->id => 1000]])) ;
        $this->collect($this->karim, ['advance' => 500], $this->cashPay(500))->assertSessionHas('success');
        $this->raise('2026-07');
        $batch = ['kind' => 'batch', 'session' => '2026', 'class_id' => $this->class->id, 'period' => 'm:2026-07'];
        $this->assertSame('250.00', $this->balance('student_receivable', $this->karim));

        // a payment on one due keeps it out of the batch
        $this->collect($this->rahim, ['dues' => [$this->due($this->rahim, '2026-07')->id], 'amount' => 100], $this->cashPay(100));
        $this->actingAs($this->accountant)->get(route('fee.cancellations', ['session' => '2026', 'class_id' => $this->class->id, 'period' => 'm:2026-07']))
            ->assertInertia(fn (Page $p) => $p->component('Fees/Cancellations')->where('batch.check.dues', 1)->where('batch.check.received', 1)->where('batch.check.amount', '750.00'));
        $this->ok($this->askToCancel($batch));
        $c = Cancellation::firstOrFail();
        $this->actingAs($this->head)->getJson(route('fee.cancellations.items', $c))->assertOk()->assertJsonCount(1);
        $this->ok($this->decideCancel($c));

        $this->assertSame(['0.00', '500.00', '0.00'], [$this->balance('student_receivable', $this->karim), $this->balance('student_advance', $this->karim), $this->balance('waiver_expense')]);
        $this->assertSame(50000, app(Accounts::class)->advance(Accounts::profile($this->karim)));
        $this->assertSame('900.00', $this->due($this->rahim, '2026-07')->balance);
        $this->assertBooksBalance();

        // money that arrives between asking and approving protects the due
        $this->raise('2026-08');
        $this->ok($this->askToCancel(['period' => 'm:2026-08'] + $batch));
        $this->collect($this->rahim, ['dues' => [$this->due($this->rahim, '2026-08')->id], 'amount' => 100], $this->cashPay(100), null, ['confirmed' => true]);
        $c = Cancellation::latest('id')->first();
        $this->ok($this->decideCancel($c));
        $this->assertSame(1, $c->fresh()->dues);
        $this->assertNull($this->due($this->rahim, '2026-08')->cancelled_at);

        // once the receipt is cancelled, the due can go too
        $r = Receipt::latest('id')->first();
        $this->ok($this->actingAs($this->accountant)->post(route('fee.receipt.cancel', $r), ['reason' => 'x']));
        $this->ok($this->actingAs($this->head)->post(route('fee.requests.decide', FeeRequest::latest('id')->first()), ['approve' => true]));
        $this->ok($this->askToCancel(['kind' => 'student', 'student_id' => $this->rahim->id, 'dues' => [$this->due($this->rahim, '2026-08')->id]]));
        $this->ok($this->decideCancel(Cancellation::latest('id')->first()));
        $this->assertBooksBalance();
    }

    public function test_the_admission_head_is_protected(): void
    {
        $head = Head::where('system_key', 'admission')->firstOrFail();
        $data = ['name_en' => $head->name_en, 'account_id' => $head->account_id, 'frequency' => 'one_time', 'refundable' => false, 'is_active' => true];

        $this->actingAs($this->accountant)->delete(route('fee.heads.destroy', $head))->assertSessionHasErrors('head');
        $this->actingAs($this->accountant)->put(route('fee.heads.update', $head), ['is_active' => false] + $data)->assertSessionHasErrors('frequency');
        $this->ok($this->actingAs($this->accountant)->put(route('fee.heads.update', $head), ['name_en' => 'Admission'] + $data));
    }

    // ---- receipts, reports and screens ------------------------------------------------------------------------------

    public function test_printing_marks_duplicates_and_the_public_check_works(): void
    {
        $this->raise('2026-07');
        $this->collect($this->rahim, ['dues' => [$this->due($this->rahim, '2026-07')->id]], $this->cashPay(1000));
        $r = Receipt::firstOrFail();

        $this->actingAs($this->cashier)->get(route('fee.receipt', $r))->assertInertia(fn (Page $p) => $p->component('Fees/Receipt')->where('receipt.printed', false)
            ->where('data.words_en', 'Taka One Thousand Only')->has('data.items', 1));
        $this->actingAs($this->cashier)->postJson(route('fee.receipt.printed', $r))->assertJson(['duplicate' => false]);
        $this->actingAs($this->cashier)->postJson(route('fee.receipt.printed', $r))->assertJson(['duplicate' => true]);
        $this->assertSame([1, 1], [$r->fresh()->reprints, AuditLog::where('event', 'fee.reprint')->count()]);

        auth()->logout();
        $this->get(route('receipt.verify', $r->verify_code))->assertInertia(fn (Page $p) => $p->component('Fees/Verify')->where('receipt.number', $r->receipt_no)->where('receipt.amount', '1000.00'));
        $this->get('/verify/receipt/nothing')->assertInertia(fn (Page $p) => $p->where('receipt', null));
    }

    public function test_receipt_look_custom_size_and_copy_titles(): void
    {
        $data = \App\Services\Fees\Receipts::settings();
        unset($data['images']);
        $new = ['paper' => 'custom', 'custom_w' => 200, 'custom_h' => 120, 'font' => 11, 'border' => 'double', 'titles' => ['student' => 'GUARDIAN COPY', 'office' => 'SCHOOL COPY', 'bank' => 'BANK COPY']] + $data;
        $this->ok($this->actingAs($this->accountant)->put(route('fee.receipt-settings.save'), $new));
        $saved = \App\Services\Fees\Receipts::settings();
        $this->assertSame('custom', $saved['paper']);
        $this->assertSame('GUARDIAN COPY', $saved['titles']['student']);
        $this->actingAs($this->accountant)->put(route('fee.receipt-settings.save'), ['custom_w' => 5] + $new)->assertSessionHasErrors('custom_w');
    }

    public function test_receipt_settings_and_number_format(): void
    {
        Storage::fake('local');
        $data = \App\Services\Fees\Receipts::settings();
        unset($data['images']);
        $this->ok($this->actingAs($this->accountant)->put(route('fee.receipt-settings.save'), ['paper' => 't80', 'language' => 'both', 'prefix' => 'RC', 'format' => '{PREFIX}/{SEQ:3}'] + $data));
        $this->ok($this->actingAs($this->accountant)->post(route('fee.receipt-settings.signature'), ['who' => 'cashier', 'image' => UploadedFile::fake()->image('sign.png', 200, 80)]));
        $this->actingAs($this->accountant)->post(route('fee.receipt-settings.signature'), ['who' => 'cashier', 'image' => UploadedFile::fake()->create('x.pdf', 10)])->assertSessionHasErrors('image');

        $this->raise('2026-07');
        $this->collect($this->rahim, ['dues' => [$this->due($this->rahim, '2026-07')->id]], $this->cashPay(1000));
        $r = Receipt::firstOrFail();
        $this->assertSame('RC/001', $r->receipt_no);
        $this->actingAs($this->cashier)->get(route('fee.receipt', $r))->assertInertia(fn (Page $p) => $p->where('frame.settings.paper', 't80')->where('frame.signatures.cashier', fn ($v) => str_starts_with($v, 'data:image/png;base64,')));
    }

    public function test_due_slips_show_what_is_owed_with_the_chosen_copies(): void
    {
        $this->raise('2026-07');
        $this->raise('2026-08');

        $this->actingAs($this->cashier)->get(route('fee.collect', ['student' => $this->rahim->id]))->assertInertia(fn (Page $p) => $p
            ->where('student.month.total', '2000.00')->where('student.month.previous', '1000.00')->where('student.month.charged', '1000.00')
            ->where('student.month.due', '1000.00')->where('student.month.paid', '0.00'));
        // the usual copies of the receipt settings: office and student, as the memo with one line for each fee head
        $this->actingAs($this->cashier)->get(route('fee.slips', ['student' => $this->rahim->id]))->assertOk()
            ->assertSeeInOrder(['<p class="which">Office Copy</p>', '<p class="which">Student Copy</p>'], false)->assertDontSee('<p class="which">Bank Copy</p>', false)
            ->assertSee('Student Fees Memo')->assertSee('2,000')->assertSee('July, 2026; August, 2026')->assertSee('Two Thousand Taka')
            ->assertSee('Generated By : SoftNiiq')->assertDontSee('Karim Ali');
        $this->actingAs($this->cashier)->get(route('fee.slips', ['student' => $this->rahim->id, 'copies' => ['student', 'office', 'bank'], 'view' => 'month']))
            ->assertOk()->assertSee('<p class="which">Bank Copy</p>', false)->assertSee('(July 2026)');
        $this->actingAs($this->cashier)->get(route('fee.slips', ['student' => $this->rahim->id, 'dues' => [$this->due($this->rahim, '2026-08')->id], 'copies' => ['bank']]))
            ->assertOk()->assertSee('1,000')->assertDontSee('2,000')->assertDontSee('July, 2026');
        $this->actingAs($this->cashier)->get(route('fee.slips', ['class_id' => $this->class->id]))->assertOk()->assertSee('Rahim Uddin')->assertSee('Karim Ali');
        // every section of the class name
        $this->actingAs($this->cashier)->get(route('fee.slips', ['class_name' => $this->class->class_name, 'session' => $this->class->academic_year]))->assertOk()->assertSee('Rahim Uddin')->assertSee('Karim Ali');
        $this->actingAs($this->cashier)->get(route('fee.slips', ['class_name' => 'No Such Class']))->assertNotFound();
        $this->actingAs($this->makeUser(User::ROLE_TEACHER))->get(route('fee.slips', ['student' => $this->rahim->id]))->assertForbidden();
        $this->assertSame(0, Receipt::count());

        // the receipt keeps what stays due under each fee head
        $this->collect($this->rahim, ['dues' => [$this->due($this->rahim, '2026-07')->id]], $this->cashPay(1000));
        $left = Receipt::firstOrFail()->snapshot['remaining_items'];
        $this->assertSame(['August 2026', '1000.00'], [$left[0]['period'], $left[0]['amount']]);
    }

    public function test_automatic_monthly_entry_is_off_until_switched_on_and_never_charges_twice(): void
    {
        $this->artisan('fees:auto-generate')->assertSuccessful();
        $this->assertSame(0, DB::table('fee_dues')->count());

        $settings = ['enabled' => true, 'day' => 25, 'due_day' => 28, 'classes' => []];
        $this->actingAs($this->cashier)->put(route('fee.generate.auto'), $settings)->assertForbidden();
        $this->ok($this->actingAs($this->accountant)->put(route('fee.generate.auto'), $settings));
        $this->assertSame(0, DB::table('fee_dues')->count());                                              // the 25th has not come

        Carbon::setTestNow('2026-08-26 10:00:00');
        $this->artisan('fees:auto-generate')->assertSuccessful();
        $this->artisan('fees:auto-generate')->assertSuccessful();
        $this->assertSame(2, DB::table('fee_dues')->count());
        $this->assertSame('2026-08-28', $this->due($this->rahim, '2026-08')->due_date);
        $this->assertBooksBalance();
    }

    public function test_every_screen_opens_for_the_right_people(): void
    {
        $this->raise('2026-07');
        $teacher = $this->makeUser(User::ROLE_TEACHER);
        $pages = ['fee.collect' => 'Fees/Collect', 'fee.receipts' => 'Fees/ReceiptList', 'fee.generate' => 'Fees/Generate', 'fee.dues' => 'Fees/Dues', 'fee.ledger' => 'Fees/Ledger',
            'fee.waivers' => 'Fees/Waivers', 'fee.requests' => 'Fees/Requests', 'fee.heads' => 'Fees/Heads', 'fee.setup' => 'Fees/Setup', 'fee.rules' => 'Fees/Rules', 'fee.receipt-settings' => 'Fees/ReceiptSettings'];

        foreach ($pages as $route => $page) {
            $this->actingAs($this->admin)->get(route($route))->assertInertia(fn (Page $p) => $p->component($page));
            $this->actingAs($teacher)->get(route($route))->assertForbidden();
        }

        foreach (['fee.generate', 'fee.heads', 'fee.setup', 'fee.rules', 'fee.receipt-settings', 'fee.requests'] as $route) {
            $this->actingAs($this->cashier)->get(route($route))->assertForbidden();
        }

        $this->actingAs($this->cashier)->get(route('fee.collect', ['student' => $this->rahim->id]))->assertInertia(fn (Page $p) => $p->has('student.dues', 1)->where('student.dues.0.open', '1000.00'));
        $this->actingAs($this->cashier)->get(route('fee.collect', ['q' => 'Karim']))->assertInertia(fn (Page $p) => $p->has('found', 1));
        $this->actingAs($this->head)->get(route('fee.dues', ['session' => '2026', 'overdue' => 1]))->assertInertia(fn (Page $p) => $p->has('rows', 2)->where('totals.due', '2000.00'));
        $this->actingAs($this->head)->get(route('fee.ledger', ['student' => $this->rahim->id]))->assertInertia(fn (Page $p) => $p->where('statement.balance', '1000.00'));
        $this->actingAs($this->head)->get(route('fee.dues.print', ['session' => '2026']))->assertOk()->assertSee('Rahim Uddin');
        $this->actingAs($this->head)->get(route('fee.ledger.print', $this->rahim))->assertOk()->assertSee('Tuition Fee');
        $this->actingAs($this->admin)->get('/dashboard')->assertOk();
    }

    public function test_used_heads_and_reserved_accounts_are_protected(): void
    {
        $data = ['name_en' => 'Library', 'account_id' => $this->tuition->account_id, 'frequency' => 'yearly', 'refundable' => false, 'is_active' => true];
        $this->actingAs($this->accountant)->post(route('fee.heads.store'), ['account_id' => Account::where('system_key', 'student_advance')->value('id'), 'refundable' => true] + $data)->assertSessionHasErrors('account_id');
        $this->actingAs($this->accountant)->post(route('fee.heads.store'), ['account_id' => Account::where('system_key', 'refundable_deposits')->value('id')] + $data)->assertSessionHasErrors('account_id');
        $this->ok($this->actingAs($this->accountant)->post(route('fee.heads.store'), $data));
        $this->ok($this->actingAs($this->accountant)->delete(route('fee.heads.destroy', Head::where('name_en', 'Library')->first())));

        $this->raise('2026-07');
        $this->actingAs($this->accountant)->delete(route('fee.heads.destroy', $this->tuition))->assertSessionHasErrors('head');
        $this->actingAs($this->accountant)->put(route('fee.heads.update', $this->tuition), ['name_en' => 'Tuition Fee', 'frequency' => 'yearly'] + $data)->assertSessionHasErrors('account_id');
    }

    public function test_amounts_in_words(): void
    {
        $this->assertSame('Taka Twelve Lakh Thirty-Four Thousand Five Hundred Sixty-Seven and Fifty Paisa Only', Words::en(123456750));
        $this->assertSame('Taka Zero Only', Words::en(0));
        $this->assertSame('এক কোটি দুই লক্ষ তিন হাজার চার শত পাঁচ টাকা মাত্র', Words::bn(1020340500));
        $this->assertNotNull(Settings::get('voucher_format'));
    }
}
