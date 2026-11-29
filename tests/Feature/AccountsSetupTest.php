<?php

namespace Tests\Feature;

use App\Models\Accounts\Account;
use App\Models\Accounts\CashAccount;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use App\Models\Accounts\PaymentMethod;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Accounts\Balances;
use App\Services\Accounts\Posting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class AccountsSetupTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-08-15 10:00:00');
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function id(string $key): int
    {
        return Account::where('system_key', $key)->value('id');
    }

    private function code(string $code): Account
    {
        return Account::where('code', $code)->firstOrFail();
    }

    /** a successful save always says so: a failed request has no success message */
    private function ok($response): void
    {
        $response->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function year(string $from = '2026-07-01', string $to = '2027-06-30'): FiscalYear
    {
        $this->actingAs($this->admin)->post(route('acc.years.store'), ['name' => substr($from, 0, 4) . '-' . substr($to, 2, 2), 'starts_on' => $from, 'ends_on' => $to])->assertSessionHasNoErrors();

        return FiscalYear::where('starts_on', $from)->firstOrFail();
    }

    private function opening(FiscalYear $year, array $rows)
    {
        return $this->actingAs($this->admin)->put(route('acc.opening.save'), ['year' => $year->id,
            'rows' => array_map(fn ($r) => ['account' => $this->id($r[0]), 'debit' => $r[1], 'credit' => $r[2]], $rows)]);
    }

    private function post_(string $type, string $date, string $dr, string $cr, $amount, array $extra = []): JournalEntry
    {
        return app(Posting::class)->record(['type' => $type, 'date' => $date, 'narration' => 'x',
            'lines' => [['account' => $dr, 'debit' => $amount] + $extra, ['account' => $cr, 'credit' => $amount] + $extra]], $this->admin);
    }

    private function balance(FiscalYear $year, string $key, array $filter = []): string
    {
        return app(Balances::class)->of($year, [$this->id($key)], $filter)[$this->id($key)]['balance'];
    }

    public function test_the_default_chart_and_methods_are_there(): void
    {
        foreach (['cash', 'student_receivable', 'student_advance', 'late_fee_income', 'waiver_expense', 'salary_expense', 'salary_payable', 'staff_advance', 'retained_surplus'] as $key) {
            $this->assertNotNull($this->id($key), $key);
        }

        $this->assertSame(5, Account::whereNull('parent_id')->distinct()->count('type'));
        $this->assertSame(0, Account::from('accounts as a')->join('accounts as p', 'p.id', '=', 'a.parent_id')->whereColumn('p.type', '!=', 'a.type')->count());
        $this->assertSame(['Cash'], PaymentMethod::where('is_active', true)->pluck('name')->all());
        $this->assertSame(5, PaymentMethod::count());
    }

    public function test_every_screen_opens_and_only_for_the_right_people(): void
    {
        $pages = ['acc.chart' => 'Accounts/Chart', 'acc.years' => 'Accounts/Years', 'acc.opening' => 'Accounts/Opening', 'acc.cash' => 'Accounts/Cash', 'acc.methods' => 'Accounts/Methods'];
        $head = $this->makeUser('head_teacher');
        $teacher = $this->makeUser(User::ROLE_TEACHER);

        foreach ($pages as $route => $page) {
            $this->actingAs($this->admin)->get(route($route))->assertInertia(fn (Page $p) => $p->component($page)->where('can.setup', true));
            $this->actingAs($head)->get(route($route))->assertInertia(fn (Page $p) => $p->component($page)->where('can.setup', false)->where('can.close', false));
            $this->actingAs($teacher)->get(route($route))->assertForbidden();
        }

        $this->year();

        foreach ($pages as $route => $page) {
            $this->actingAs($this->makeUser('accountant'))->get(route($route))->assertOk();
        }

        // seeing is not changing
        $cash = CashAccount::firstOrFail();
        $this->actingAs($head)->post(route('acc.chart.store'), [])->assertForbidden();
        $this->actingAs($head)->post(route('acc.years.store'), [])->assertForbidden();
        $this->actingAs($head)->put(route('acc.opening.save'), [])->assertForbidden();
        $this->actingAs($head)->put(route('acc.cash.update', $cash), [])->assertForbidden();
        $this->actingAs($head)->delete(route('acc.methods.destroy', PaymentMethod::firstOrFail()))->assertForbidden();
        $this->actingAs($head)->post(route('acc.years.close', FiscalYear::firstOrFail()))->assertForbidden();
        $this->actingAs($this->makeUser('committee_president'))->get(route('acc.chart'))->assertOk();
    }

    public function test_the_chart_keeps_its_shape_and_system_accounts_are_protected(): void
    {
        $this->actingAs($this->admin);
        $expenses = $this->code('5000');
        $new = ['code' => '5910', 'name_en' => '  Cleaning   supplies ', 'name_bn' => 'পরিচ্ছন্নতা', 'type' => 'expense', 'parent_id' => $expenses->id, 'is_group' => false, 'is_active' => true];

        $this->ok($this->post(route('acc.chart.store'), $new));
        $a = $this->code('5910');
        $this->assertSame('Cleaning supplies', $a->name_en);
        $this->assertSame(1, AuditLog::forRecord($a)->where('event', 'acc.account_saved')->count());

        $this->post(route('acc.chart.store'), $new)->assertSessionHasErrors('code');
        $this->post(route('acc.chart.store'), ['code' => '5920', 'parent_id' => $this->code('4000')->id] + $new)->assertSessionHasErrors('parent_id');   // another type
        $this->post(route('acc.chart.store'), ['code' => '5920', 'parent_id' => $a->id] + $new)->assertSessionHasErrors('parent_id');                    // not a heading
        $this->put(route('acc.chart.update', $expenses), ['code' => '5000', 'name_en' => 'Expenses', 'type' => 'expense', 'parent_id' => $expenses->id, 'is_group' => true, 'is_active' => true])
            ->assertSessionHasErrors('parent_id');

        // changes are audited with old and new values
        $this->ok($this->put(route('acc.chart.update', $a), ['name_en' => 'Cleaning'] + $new));
        $log = AuditLog::forRecord($a)->orderByDesc('id')->first();
        $this->assertSame(['Cleaning supplies', 'Cleaning'], [$log->changes['old']['name_en'], $log->changes['new']['name_en']]);

        $system = $this->code('1210');
        $this->delete(route('acc.chart.destroy', $system))->assertSessionHasErrors('account');
        $keep = ['code' => '1210', 'name_en' => 'Fees due', 'type' => 'asset', 'parent_id' => $system->parent_id, 'is_group' => false];
        $this->put(route('acc.chart.update', $system), $keep + ['is_active' => false])->assertSessionHasErrors('is_active');
        $this->ok($this->put(route('acc.chart.update', $system), $keep + ['is_active' => true]));                                                           // renaming is fine

        // an account with entries is neither deleted nor retyped
        $this->year('2027-07-01', '2028-06-30');
        app(Posting::class)->record(['type' => 'expense', 'date' => '2027-08-01', 'narration' => 'x', 'lines' => [['account' => $a->id, 'debit' => 5], ['account' => 'cash', 'credit' => 5]]], $this->admin);
        $this->delete(route('acc.chart.destroy', $a))->assertSessionHasErrors('account');
        $this->put(route('acc.chart.update', $a), ['type' => 'asset', 'parent_id' => null] + $new)->assertSessionHasErrors('type');
        $this->put(route('acc.chart.update', $a), ['is_group' => true] + $new)->assertSessionHasErrors('is_group');
        $this->delete(route('acc.chart.destroy', $expenses))->assertSessionHasErrors('account');                                                          // has accounts under it

        $unused = $this->code('5210');
        $this->ok($this->delete(route('acc.chart.destroy', $unused)));
        $this->assertNull(Account::find($unused->id));
    }

    public function test_cash_bank_and_wallet_accounts_get_their_own_ledger_account(): void
    {
        $this->actingAs($this->admin);
        $bank = ['type' => 'bank', 'name' => 'Sonali current', 'account_id' => null, 'bank_name' => 'Sonali Bank', 'branch' => 'Sadar', 'account_name' => 'School Fund', 'account_number' => '0123-456', 'routing_number' => '200270000', 'is_active' => true];

        $this->post(route('acc.cash.store'), ['routing_number' => '12'] + $bank)->assertSessionHasErrors('routing_number');
        $this->post(route('acc.cash.store'), ['bank_name' => ''] + $bank)->assertSessionHasErrors('bank_name');
        $this->ok($this->post(route('acc.cash.store'), $bank));
        $this->ok($this->post(route('acc.cash.store'), ['type' => 'wallet', 'name' => 'bKash merchant', 'wallet_provider' => 'bKash', 'account_number' => '01700000000', 'is_active' => true, 'bank_name' => 'ignored']));

        $sonali = CashAccount::where('name', 'Sonali current')->firstOrFail();
        $bkash = CashAccount::where('name', 'bKash merchant')->firstOrFail();
        $this->assertSame([$this->id('bank_group'), 'asset', '1121'], [$sonali->account->parent_id, $sonali->account->type, $sonali->account->code]);
        $this->assertSame([$this->id('wallet_group'), null], [$bkash->account->parent_id, $bkash->bank_name]);

        // a ledger account serves one cash account only, and must be an asset
        $this->post(route('acc.cash.store'), ['name' => 'Other', 'account_id' => $sonali->account_id] + $bank)->assertSessionHasErrors('account_id');
        $this->post(route('acc.cash.store'), ['name' => 'Other', 'account_id' => $this->code('4100')->id] + $bank)->assertSessionHasErrors('account_id');

        // payment methods: only to the right kind of account, and active only when linked
        $cheque = PaymentMethod::where('kind', 'cheque')->firstOrFail();
        $data = ['name' => 'Cheque', 'kind' => 'cheque', 'reference' => 'cheque_number', 'is_active' => true];
        $this->put(route('acc.methods.update', $cheque), $data + ['cash_account_id' => null])->assertSessionHasErrors('cash_account_id');
        $this->put(route('acc.methods.update', $cheque), $data + ['cash_account_id' => $bkash->id])->assertSessionHasErrors('cash_account_id');
        $this->ok($this->put(route('acc.methods.update', $cheque), $data + ['cash_account_id' => $sonali->id]));

        $this->put(route('acc.cash.update', $sonali), ['is_active' => false, 'account_id' => null] + $bank)->assertSessionHasErrors('is_active');
        $this->delete(route('acc.cash.destroy', $sonali))->assertSessionHasErrors('cash');
        $this->put(route('acc.chart.update', $sonali->account), ['code' => '1121', 'name_en' => 'x', 'type' => 'asset', 'parent_id' => $sonali->account->parent_id, 'is_group' => false, 'is_active' => false])
            ->assertSessionHasErrors('is_active');

        $this->ok($this->delete(route('acc.cash.destroy', $bkash)));
        $this->assertNotNull(Account::find($bkash->account_id));                    // the ledger account stays
        $this->ok($this->delete(route('acc.methods.destroy', $cheque)));
    }

    public function test_fiscal_years_do_not_overlap_and_one_is_active(): void
    {
        $a = $this->year('2027-07-01', '2028-06-30');
        $this->assertTrue($a->is_active);
        $this->post(route('acc.years.store'), ['name' => 'x', 'starts_on' => '2028-06-30', 'ends_on' => '2029-06-29'])->assertSessionHasErrors('starts_on');
        $this->post(route('acc.years.store'), ['name' => 'x', 'starts_on' => '2029-01-01', 'ends_on' => '2028-01-01'])->assertSessionHasErrors('ends_on');
        $this->post(route('acc.years.store'), ['name' => 'x', 'starts_on' => '2030-01-01', 'ends_on' => '2033-01-01'])->assertSessionHasErrors('ends_on');

        $b = $this->year('2028-07-01', '2029-06-30');
        $this->assertFalse($b->is_active);
        $this->ok($this->post(route('acc.years.activate', $b)));
        $this->assertSame([false, true], [$a->fresh()->is_active, $b->fresh()->is_active]);

        $this->post_('income', '2027-08-01', 'cash', 'other_income', 10);
        $this->put(route('acc.years.update', $a), ['name' => $a->name, 'starts_on' => '2027-07-02', 'ends_on' => '2028-06-30'])->assertSessionHasErrors('starts_on');
        $this->ok($this->put(route('acc.years.update', $a), ['name' => 'Renamed', 'starts_on' => '2027-07-01', 'ends_on' => '2028-06-30']));
        $this->delete(route('acc.years.destroy', $a))->assertSessionHasErrors('year');
        $this->ok($this->delete(route('acc.years.destroy', $b)));
    }

    public function test_opening_balances_must_balance_and_are_corrected_by_reversal(): void
    {
        $year = $this->year();

        $this->opening($year, [['cash', '500.00', null], ['general_fund', null, '499.99']])->assertSessionHasErrors('ledger');
        $this->assertSame(0, JournalEntry::count());

        $this->ok($this->opening($year, [['cash', '500', null], ['general_fund', null, '500'], ['salary_payable', '', '']]));
        $this->assertSame(['opening' => '500.00', 'debit' => '0.00', 'credit' => '0.00', 'balance' => '500.00'], app(Balances::class)->of($year)[$this->id('cash')]);

        // corrected: the earlier entry is reversed, and the correction does not count twice
        $this->ok($this->opening($year, [['cash', '750.50', null], ['general_fund', null, '750.50']]));
        $this->assertSame(['opening' => '750.50', 'debit' => '0.00', 'credit' => '0.00', 'balance' => '750.50'], app(Balances::class)->of($year)[$this->id('cash')]);
        $this->assertSame(['750.50', '750.50'], [$this->balance($year, 'cash', ['from' => '2027-01-01']), $this->balance($year, 'general_fund')]);
        $this->assertSame(['posted', 'reversal', 'reversed'], JournalEntry::get()->map(fn ($e) => $e->voucher_type === 'reversal' ? 'reversal' : $e->status)->sort()->values()->all());
        $this->get(route('acc.opening', ['year' => $year->id]))->assertInertia(fn (Page $p) => $p->where('opening.source', 'entered')->where('opening.lines.' . $this->id('cash') . '.debit', '750.50'));

        $this->ok($this->opening($year, []));                                       // cleared
        $this->assertSame('0.00', $this->balance($year, 'cash'));
    }

    public function test_closing_a_year_carries_balances_forward_and_locks_it(): void
    {
        $old = $this->year();
        $student = $this->makeStudent($this->makeClass());
        $this->opening($old, [['cash', '1000', null], ['general_fund', null, '1000']]);
        $this->post_('fee', '2026-08-01', 'student_receivable', 'other_income', 900, ['student_id' => $student->id]);
        $this->post_('fee', '2026-09-01', 'cash', 'student_receivable', 600, ['student_id' => $student->id]);
        $this->post_('expense', '2026-10-01', 'salary_expense', 'cash', 250);

        $this->post(route('acc.years.close', $old))->assertSessionHasErrors('year');           // no next year yet
        $new = $this->year('2027-07-01', '2028-06-30');

        $draft = app(Posting::class)->draft(['type' => 'journal', 'date' => '2027-06-01', 'narration' => 'x', 'lines' => [['account' => 'cash', 'debit' => 1], ['account' => 'other_income', 'credit' => 1]]], $this->admin);
        $this->post(route('acc.years.close', $old))->assertSessionHasErrors('year');           // something not posted
        app(Posting::class)->post(app(Posting::class)->approve(app(Posting::class)->submit($draft, $this->admin), $this->admin), $this->admin);

        $this->opening($new, [['cash', '1', null], ['general_fund', null, '1']]);
        $this->post(route('acc.years.close', $old))->assertSessionHasErrors('year');           // typed opening in the next year
        $this->opening($new, []);

        $this->ok($this->actingAs($this->admin)->post(route('acc.years.close', $old)));

        $this->assertNotNull($old->fresh()->closed_at);
        $this->assertSame([false, true], [$old->fresh()->is_active, $new->fresh()->is_active]);
        $this->assertSame('1351.00', $this->balance($new, 'cash'));
        $this->assertSame('300.00', $this->balance($new, 'student_receivable', ['student_id' => $student->id]));
        $this->assertSame('1000.00', $this->balance($new, 'general_fund'));
        $this->assertSame('651.00', $this->balance($new, 'retained_surplus'));                  // 901 income − 250 spent
        $this->assertSame([], array_intersect_key(app(Balances::class)->of($new), array_flip([$this->id('other_income'), $this->id('salary_expense')])));
        $this->assertSame('1351.00', $this->balance($old, 'cash'));                             // the closed year still reads the same

        $this->post(route('acc.years.close', $old))->assertSessionHasErrors('year');
        $this->put(route('acc.years.update', $old), ['name' => 'x', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30'])->assertSessionHasErrors('name');
        $this->opening($old, [])->assertSessionHasErrors('ledger');
        $this->opening($new, [])->assertSessionHasErrors('ledger');                             // carried balances are not typed over
        $this->post(route('acc.years.close', $new))->assertSessionHasErrors('year');           // not ended
        $this->get(route('acc.opening', ['year' => $new->id]))->assertInertia(fn (Page $p) => $p->where('opening.source', 'carried'));
    }

    public function test_voucher_numbering_can_be_changed(): void
    {
        $this->year('2027-07-01', '2028-06-30');
        $prefixes = JournalEntry::TYPES;

        $this->put(route('acc.numbering'), ['format' => '{PREFIX}-{YEAR}', 'prefixes' => $prefixes])->assertSessionHasErrors('format');
        $this->put(route('acc.numbering'), ['format' => '{PREFIX}-{SEQ}', 'prefixes' => ['fee' => 'EXP'] + $prefixes])->assertSessionHasErrors('prefixes');
        $this->ok($this->put(route('acc.numbering'), ['format' => '{PREFIX}/{YEAR}/{SEQ:5}', 'prefixes' => ['income' => 'IN'] + $prefixes]));

        $this->assertSame('IN/2027/00001', $this->post_('income', '2027-08-01', 'cash', 'other_income', 5)->voucher_no);
        $this->assertSame(1, AuditLog::where('event', 'acc.settings')->count());
    }
}
