<?php

namespace Tests\Feature;

use App\Models\Accounts\Account;
use App\Models\Accounts\FiscalYear;
use App\Models\AuditLog;
use App\Models\Hr\Committee;
use App\Models\Hr\Employee;
use App\Models\Hr\LeaveType;
use App\Models\Payroll\Head;
use App\Models\Payroll\Loan;
use App\Models\Payroll\LoanReceipt;
use App\Models\Payroll\Payment;
use App\Models\Payroll\Sheet;
use App\Models\User;
use App\Services\Accounts\Balances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private User $accountant;
    private User $head;
    private Employee $rahim;
    private Employee $salma;
    private array $methods;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 10:00:00');
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->accountant = $this->makeUser('accountant');
        $this->head = $this->makeUser('head_teacher');
        $this->methods = $this->openBooks();
        $this->rahim = $this->person('Rahim Uddin', ['bank_name' => 'Sonali Bank', 'bank_account_no' => '0100999']);
        $this->salma = $this->person('Salma Begum');
        // Rahim: 15,000 + 6,000 house rent − 1,000 provident fund; MPO 12,500 for information
        $this->structure($this->rahim, 15000, ['House Rent Allowance' => 6000, 'Provident Fund' => 1000], 12500);
        $this->structure($this->salma, 9000);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function person(string $name, array $over = []): Employee
    {
        return Employee::create($over + ['kind' => 'teacher', 'name_en' => $name, 'joining_date' => '2020-01-01', 'status' => 'active']);
    }

    private function ok($response)
    {
        return $response->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function headId(string $name): int
    {
        return Head::where('name_en', $name)->value('id');
    }

    private function structure(Employee $e, $basic, array $lines = [], $mpo = 0, array $over = [])
    {
        $response = $this->actingAs($this->accountant)->put(route('pay.structures.save', $e), $over + ['basic' => $basic, 'mpo_amount' => $mpo, 'is_active' => true,
            'lines' => collect($lines)->mapWithKeys(fn ($v, $k) => [$this->headId($k) => $v])->all()]);

        return $response;
    }

    private function generate(string $month = '2026-11'): Sheet
    {
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheets.store'), ['month' => $month]));

        return Sheet::latest('id')->firstOrFail();
    }

    private function approve(Sheet $s)
    {
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheet.submit', $s)));

        return $this->actingAs($this->head)->post(route('pay.sheet.decide', $s), ['approve' => true]);
    }

    private function item(Sheet $s, Employee $e): ?object
    {
        return DB::table('salary_items')->where('salary_sheet_id', $s->id)->where('employee_id', $e->id)->first();
    }

    private function ask(Employee $e, $amount, $installment, string $from = '2026-11', array $over = [])
    {
        return $this->actingAs($this->accountant)->post(route('pay.loans.store'), $over + ['employee_id' => $e->id, 'type' => 'advance', 'amount' => $amount, 'installment' => $installment,
            'starts_month' => $from, 'reason' => 'Family need', 'method' => $this->methods['cash'], 'token' => (string) Str::uuid()]);
    }

    private function decideLoan(Loan $l, bool $approve = true, ?User $by = null, ?string $remarks = null)
    {
        return $this->actingAs($by ?? $this->head)->post(route('pay.loans.decide', $l), ['approve' => $approve, 'remarks' => $remarks]);
    }

    /** an advance asked for and approved, so it is paid and posted */
    private function loan(Employee $e, $amount, $installment, string $from = '2026-11')
    {
        $this->ok($this->ask($e, $amount, $installment, $from));

        return $this->decideLoan(Loan::latest('id')->firstOrFail());
    }

    private function repay(Loan $l, $amount, array $over = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->accountant)->post(route('pay.loans.repay', $l), $over + ['amount' => $amount, 'method' => $this->methods['cash'], 'token' => (string) Str::uuid()]);
    }

    private function unpaidLeave(Employee $e, array $dates, bool $paid = false, string $status = 'approved'): void
    {
        $type = LeaveType::where('is_paid', $paid)->firstOrFail();
        $id = DB::table('employee_leaves')->insertGetId(['employee_id' => $e->id, 'leave_type_id' => $type->id, 'starts_on' => $dates[0], 'ends_on' => end($dates), 'days' => count($dates),
            'reason' => 'x', 'status' => $status, 'source' => 'office', 'created_at' => now(), 'updated_at' => now()]);

        foreach ($dates as $d) {
            DB::table('employee_leave_days')->insert(['leave_id' => $id, 'date' => $d, 'days' => 1]);
        }
    }

    private function balance(string $key, ?Employee $e = null): string
    {
        $id = Account::where('system_key', $key)->value('id');
        $year = FiscalYear::firstOrFail();

        return app(Balances::class)->of($year, [$id], $e ? ['employee_id' => $e->id] : [])[$id]['balance'];
    }

    private function assertBooksBalance(): void
    {
        $sum = DB::table('journal_lines')->selectRaw('SUM(debit) d, SUM(credit) c')->first();
        $this->assertSame((string) $sum->d, (string) $sum->c);
    }

    public function test_a_sheet_deducts_unpaid_leave_and_installments_and_posts_on_approval(): void
    {
        $this->unpaidLeave($this->rahim, ['2026-11-03', '2026-11-04']);
        $this->unpaidLeave($this->rahim, ['2026-11-10'], paid: true);
        $this->unpaidLeave($this->salma, ['2026-11-05'], status: 'pending');
        $this->unpaidLeave($this->salma, ['2026-10-28']);                                     // another month
        $this->ok($this->loan($this->rahim, 5000, 2000));

        $sheet = $this->generate();
        $r = $this->item($sheet, $this->rahim);
        // 2 days of 15,000 / 30 = 1,000
        $this->assertSame(['15000.00', '6000.00', '2.0', '1000.00', '1000.00', '2000.00', '17000.00', '12500.00'],
            [$r->basic, $r->allowances, $r->unpaid_days, $r->leave_deduction, $r->deductions, $r->advance_deduction, $r->net, $r->mpo_amount]);
        $this->assertSame('9000.00', $this->item($sheet, $this->salma)->net);
        $this->assertSame('0.00', $this->balance('salary_expense'));                          // nothing before approval

        $this->ok($this->approve($sheet));

        // expense is what was earned: 20,000 for Rahim and 9,000 for Salma; the MPO portion is nowhere
        $this->assertSame(['29000.00', '26000.00', '1000.00', '3000.00'], [$this->balance('salary_expense'), $this->balance('salary_payable'), $this->balance('deductions_payable'), $this->balance('staff_advance', $this->rahim)]);
        $this->assertSame(['approved', '2026-11-30'], [$sheet->fresh()->status, DB::table('journal_entries')->where('id', $sheet->fresh()->journal_entry_id)->value('date')]);
        $this->assertSame('3000.00', $this->loanBalance());
        $this->assertSame(1, AuditLog::where('event', 'pay.approved')->count());
        $this->assertBooksBalance();
    }

    private function loanBalance(): string
    {
        $l = Loan::firstOrFail();

        return number_format($l->amount - DB::table('staff_loan_repayments')->where('staff_loan_id', $l->id)->sum('amount'), 2, '.', '');
    }

    public function test_installments_stop_at_the_balance_and_the_leave_rule_can_change(): void
    {
        $this->actingAs($this->accountant)->put(route('pay.settings'), ['leave_base' => 'gross', 'leave_divisor' => 'month']);
        $this->unpaidLeave($this->rahim, ['2026-11-03']);
        $this->ok($this->loan($this->rahim, 2500, 2000, '2026-10'));

        $october = $this->generate('2026-10');
        $november = $this->generate('2026-11');
        $this->assertSame('2000.00', $this->item($october, $this->rahim)->advance_deduction);
        $this->assertSame('500.00', $this->item($november, $this->rahim)->advance_deduction);       // what the other sheet has not planned
        $this->assertSame('700.00', $this->item($november, $this->rahim)->leave_deduction);         // 21,000 / 30 days

        $this->ok($this->approve($october));
        $this->ok($this->approve($november));
        $this->assertSame(['0.00', '0.00'], [$this->loanBalance(), $this->balance('staff_advance')]);
        $this->assertSame('0.00', $this->item($this->generate('2026-12'), $this->rahim)->advance_deduction);
    }

    public function test_a_person_is_on_one_sheet_a_month_and_changes_force_a_recalculation(): void
    {
        $this->actingAs($this->accountant)->post(route('pay.sheets.store'), ['month' => '2027-01'])->assertSessionHasErrors('month');
        $sheet = $this->generate();
        $this->actingAs($this->accountant)->post(route('pay.sheets.store'), ['month' => '2026-11'])->assertSessionHasErrors('month');

        // leaving someone off lets a later sheet take them
        $this->ok($this->actingAs($this->accountant)->delete(route('pay.sheet.remove', [$sheet, $this->item($sheet, $this->salma)->id])));
        $second = $this->generate();
        $this->assertNotNull($this->item($second, $this->salma));
        $this->assertStringContainsString('(2)', $second->title);

        $this->structure($this->rahim, 16000);
        $this->actingAs($this->accountant)->post(route('pay.sheet.submit', $sheet))->assertSessionHasErrors('sheet');
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheet.recalculate', $sheet)));
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheet.submit', $sheet)));

        // a change after sending is caught at approval too
        $this->unpaidLeave($this->rahim, ['2026-11-03']);
        $this->actingAs($this->head)->post(route('pay.sheet.decide', $sheet), ['approve' => true])->assertSessionHasErrors('sheet');
        $this->actingAs($this->head)->post(route('pay.sheet.decide', $sheet), ['approve' => false])->assertSessionHasErrors('remarks');
        $this->ok($this->actingAs($this->head)->post(route('pay.sheet.decide', $sheet), ['approve' => false, 'remarks' => 'Check leave']));
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheet.recalculate', $sheet)));
        $this->ok($this->approve($sheet));

        $this->actingAs($this->accountant)->post(route('pay.sheet.recalculate', $sheet))->assertSessionHasErrors('sheet');
        $this->actingAs($this->accountant)->post(route('pay.sheet.cancel', $sheet))->assertSessionHasErrors('sheet');
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheet.cancel', $second)));
        $this->assertNotNull($this->item($this->generate(), $this->salma));
    }

    public function test_deductions_larger_than_pay_are_refused(): void
    {
        $this->structure($this->salma, 100, ['Provident Fund' => 200])->assertSessionHasErrors('lines');
        $this->structure($this->salma, 1000, ['Provident Fund' => 900]);
        $this->unpaidLeave($this->salma, ['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06']);
        $sheet = $this->generate();
        $this->actingAs($this->accountant)->post(route('pay.sheet.submit', $sheet))->assertSessionHasErrors('sheet');
    }

    public function test_who_may_approve(): void
    {
        $sheet = $this->generate();
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheet.submit', $sheet)));
        $this->actingAs($this->accountant)->post(route('pay.sheet.decide', $sheet), ['approve' => true])->assertForbidden();
        $this->actingAs($this->makeUser(User::ROLE_CASHIER))->get(route('pay.sheets'))->assertForbidden();

        $finance = $this->makeUser(User::ROLE_FINANCE_HEAD);
        $own = $this->generate('2026-10');
        $this->ok($this->actingAs($finance)->post(route('pay.sheet.submit', $own)));
        $this->actingAs($finance)->post(route('pay.sheet.decide', $own), ['approve' => true])->assertSessionHasErrors('sheet');
        $this->ok($this->actingAs($this->head)->post(route('pay.sheet.decide', $own), ['approve' => true]));
    }

    public function test_salary_is_paid_in_parts_and_mistakes_are_reversed(): void
    {
        $this->ok($this->loan($this->salma, 1000, 500));
        $sheet = $this->generate();
        [$r, $s] = [$this->item($sheet, $this->rahim), $this->item($sheet, $this->salma)];
        $pay = fn (array $amounts, array $over = [], ?User $by = null) => $this->actingAs($by ?? $this->accountant)
            ->post(route('pay.sheet.pay', $sheet), $over + ['method' => $this->methods['cash'], 'amounts' => $amounts, 'token' => (string) Str::uuid()]);

        $pay([$r->id => 100])->assertSessionHasErrors('sheet');                                // not approved yet
        $this->ok($this->approve($sheet));

        $pay([$r->id => 20001])->assertSessionHasErrors('payment');
        $pay([$r->id => 100], ['method' => $this->methods['bkash']])->assertSessionHasErrors('reference');
        $token = (string) Str::uuid();
        $this->ok($pay([$r->id => 5000, $s->id => '8500'], ['token' => $token]));
        $pay([$r->id => 5000], ['token' => $token])->assertSessionHasErrors('payment');
        $this->ok($pay([$r->id => 15000], ['method' => $this->methods['bkash'], 'reference' => 'TX1']));
        $this->assertSame(['0.00', '20000.00', '8500.00'], [$this->balance('salary_payable'), $this->item($sheet, $this->rahim)->paid, $this->item($sheet, $this->salma)->paid]);

        $this->actingAs($this->head)->post(route('pay.sheet.reverse', $sheet), ['reason' => 'x'])->assertSessionHasErrors('sheet');     // paid
        $first = Payment::orderBy('id')->firstOrFail();
        $this->actingAs($this->accountant)->post(route('pay.payment.reverse', $first), ['reason' => 'x'])->assertForbidden();
        $this->ok($this->actingAs($this->head)->post(route('pay.payment.reverse', $first), ['reason' => 'Wrong method']));
        $this->actingAs($this->head)->post(route('pay.payment.reverse', $first), ['reason' => 'again'])->assertSessionHasErrors('payment');
        $this->ok($this->actingAs($this->head)->post(route('pay.payment.reverse', Payment::orderByDesc('id')->first()), ['reason' => 'x']));
        $this->assertSame('28500.00', $this->balance('salary_payable'));

        // now the sheet can be undone, and the installment goes back on the advance
        $this->ok($this->actingAs($this->head)->post(route('pay.sheet.reverse', $sheet), ['reason' => 'Wrong month']));
        $this->assertSame(['0.00', '0.00', '1000.00', '1000.00'], [$this->balance('salary_expense'), $this->balance('salary_payable'), $this->balance('staff_advance'), $this->loanBalance()]);
        $this->assertSame('500.00', $this->item($this->generate(), $this->salma)->advance_deduction);
        $this->assertBooksBalance();
    }

    public function test_an_advance_is_posted_only_when_approved(): void
    {
        $this->ask($this->salma, 1000, 2000)->assertSessionHasErrors('installment');
        $this->ask($this->salma, 1000, 500, '2026-11', ['method' => $this->methods['bkash']])->assertSessionHasErrors('reference');
        $token = (string) Str::uuid();
        $this->ok($this->ask($this->salma, 1000, 500, '2026-11', ['token' => $token]));
        $this->ask($this->salma, 1000, 500, '2026-11', ['token' => $token])->assertSessionHasErrors('amount');
        $loan = Loan::firstOrFail();

        // asked, not approved: nothing posted, nothing taken from salary, nothing to repay
        $this->assertSame(['pending', '0.00', 0], [$loan->status, $this->balance('staff_advance'), DB::table('journal_entries')->count()]);
        $this->assertSame('0.00', $this->item($this->generate('2026-10'), $this->salma)->advance_deduction);
        $this->repay($loan, 100)->assertSessionHasErrors('amount');

        $this->decideLoan($loan, true, $this->accountant)->assertForbidden();
        $this->decideLoan($loan, false)->assertSessionHasErrors('remarks');
        $this->ok($this->decideLoan($loan));
        $this->assertSame(['approved', '1000.00'], [$loan->fresh()->status, $this->balance('staff_advance', $this->salma)]);
        $this->decideLoan($loan)->assertSessionHasErrors('approval');

        $this->ok($this->ask($this->rahim, 700, 700));
        $second = Loan::latest('id')->firstOrFail();
        $this->ok($this->decideLoan($second, false, null, 'Not now'));
        $this->assertSame(['rejected', '1000.00'], [$second->fresh()->status, $this->balance('staff_advance')]);
        $this->assertSame(['pay.loan_asked', 'pay.loan_rejected'], AuditLog::forRecord($second)->orderBy('id')->pluck('event')->all());

        // a waiting request can be withdrawn
        $this->ok($this->ask($this->rahim, 300, 100));
        $third = Loan::latest('id')->firstOrFail();
        $this->ok($this->actingAs($this->accountant)->post(route('pay.loans.cancel', $third), ['reason' => 'Changed mind']));
        $this->decideLoan($third)->assertSessionHasErrors('approval');
        $this->assertBooksBalance();
    }

    public function test_above_the_threshold_the_committee_president_also_approves(): void
    {
        $president = $this->makeUser('committee_president');
        $this->actingAs($this->accountant)->put(route('pay.loans.rule'), ['threshold' => 5000])->assertForbidden();
        $this->ok($this->actingAs($this->admin)->put(route('pay.loans.rule'), ['threshold' => 5000]));

        // at the limit the head is enough
        $this->ok($this->loan($this->salma, 5000, 500));
        $this->assertSame('approved', Loan::latest('id')->first()->status);

        $this->ok($this->ask($this->rahim, 5001, 500));
        $big = Loan::latest('id')->first();
        $this->decideLoan($big, true, $president)->assertForbidden();                       // the head goes first
        $this->ok($this->decideLoan($big));
        $this->assertSame(['pending', '5000.00'], [$big->fresh()->status, $this->balance('staff_advance')]);
        $this->decideLoan($big)->assertForbidden();                                         // the head cannot give the second step
        $this->decideLoan($big, true, $president)->assertSessionHasErrors('approval');      // no President in a committee

        $option = fn (string $group, string $name) => DB::table('hr_options')->where('group', $group)->where('name', $name)->value('id');
        $committee = Committee::create(['type_id' => $option('committee_type', 'Managing Committee'), 'formed_on' => '2026-01-01', 'term_starts_on' => '2026-01-01', 'term_ends_on' => '2027-12-31', 'status' => 'active']);
        $committee->members()->create(['name' => 'Abdul Karim', 'position_id' => $option('position', 'President'), 'category_id' => $option('member_category', 'Founder member')]);

        $this->actingAs($president)->get(route('pay.loans'))->assertInertia(fn (Page $p) => $p->where('loans.data.0.next', 'president')->where('loans.data.0.mine_to_decide', true)->where('can.manage', false));
        $this->ok($this->decideLoan($big, true, $president));
        $this->assertSame(['approved', '10001.00'], [$big->fresh()->status, $this->balance('staff_advance')]);
        $this->assertSame(['Abdul Karim (Committee President)'], DB::table('approval_steps')->where('subject_id', $big->id)->where('step', 'president')->pluck('approver')->all());

        // a later change of the limit does not touch what was already asked
        $this->ok($this->actingAs($this->admin)->put(route('pay.loans.rule'), ['threshold' => null]));
        $this->ok($this->loan($this->salma, 9000, 500));
        $this->assertSame('approved', Loan::latest('id')->first()->status);
    }

    public function test_cash_repayment_posts_prints_and_shortens_the_schedule(): void
    {
        $this->ok($this->loan($this->salma, 3000, 1000, '2026-12'));
        $loan = Loan::firstOrFail();
        $months = fn () => $this->actingAs($this->accountant)->getJson(route('pay.loans.show', $loan))->json('schedule');
        $this->assertSame([['month' => '2026-12', 'amount' => '1000.00'], ['month' => '2027-01', 'amount' => '1000.00'], ['month' => '2027-02', 'amount' => '1000.00']], $months());

        $this->repay($loan, 3001)->assertSessionHasErrors('amount');
        $this->repay($loan, 500, ['method' => $this->methods['bkash']])->assertSessionHasErrors('reference');
        $this->repay($loan, 500, [], $this->head)->assertForbidden();
        $token = (string) Str::uuid();
        $this->ok($this->repay($loan, 1500, ['token' => $token]))->assertSessionHas('receipt');
        $this->repay($loan, 1500, ['token' => $token])->assertSessionHasErrors('amount');

        $r = LoanReceipt::firstOrFail();
        $this->assertStringStartsWith('SR-', $r->receipt_no);
        $this->assertSame(['1500.00', '1500.00'], [$r->amount, $r->balance_after]);
        // 3,000 paid out of cash and 1,500 back
        $this->assertSame(['1500.00', '-1500.00'], [$this->balance('staff_advance', $this->salma), $this->balance('cash')]);
        $this->assertSame([['month' => '2026-12', 'amount' => '1000.00'], ['month' => '2027-01', 'amount' => '500.00']], $months());
        $this->assertSame(1, AuditLog::where('event', 'pay.repaid')->count());
        $this->actingAs($this->accountant)->get(route('pay.loans.receipt', $r))->assertOk()->assertSee($r->receipt_no)->assertSee('Salma Begum');
        $this->actingAs($this->head)->post(route('pay.loans.cancel', $loan), ['reason' => 'x'])->assertSessionHasErrors('reason');      // repaid in part

        // a sheet planned before a repayment has to be worked out again
        $sheet = $this->generate('2026-12');
        $this->assertSame('1000.00', $this->item($sheet, $this->salma)->advance_deduction);
        $this->ok($this->repay($loan, 1000));
        $this->actingAs($this->accountant)->post(route('pay.sheet.submit', $sheet))->assertSessionHasErrors('sheet');
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheet.recalculate', $sheet)));
        $this->assertSame('500.00', $this->item($sheet, $this->salma)->advance_deduction);

        // a mistake is reversed and owed again
        $this->actingAs($this->accountant)->post(route('pay.loans.receipt.reverse', $r), ['reason' => 'x'])->assertForbidden();
        $this->ok($this->actingAs($this->head)->post(route('pay.loans.receipt.reverse', $r), ['reason' => 'Wrong person']));
        $this->actingAs($this->head)->post(route('pay.loans.receipt.reverse', $r), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->assertSame('2000.00', $this->balance('staff_advance', $this->salma));
        $this->assertBooksBalance();
    }

    public function test_the_final_settlement_of_someone_who_left(): void
    {
        $this->ok($this->loan($this->salma, 12000, 1000));
        // 9,000 less the 1,000 installment, approved and not paid
        $this->ok($this->approve($this->generate()));
        $this->salma->update(['status' => 'resigned', 'left_on' => '2026-11-30']);

        $this->actingAs($this->accountant)->get(route('pay.settlement'))->assertInertia(fn (Page $p) => $p->component('Payroll/Settlement')->where('left.0.name', 'Salma Begum')->where('left.0.loan', '11000.00')->where('left.0.salary', '8000.00'));
        $this->actingAs($this->accountant)->get(route('pay.settlement', ['employee' => $this->salma->id]))
            ->assertInertia(fn (Page $p) => $p->where('person.loan_due', '11000.00')->where('person.salary_due', '8000.00')->where('person.net', '-3000.00'));
        $this->actingAs($this->accountant)->get(route('pay.settlement.print', $this->salma))->assertOk()->assertSee('11000.00')->assertSee('Net payable by the employee');
        $this->actingAs($this->admin)->get(route('hr.people.show', ['teachers', $this->salma]))->assertInertia(fn (Page $p) => $p->where('owing.loan', '11000.00'));
        $this->actingAs($this->makeUser(User::ROLE_TEACHER))->get(route('pay.settlement'))->assertForbidden();

        // someone who has left can still repay, but cannot be given a new advance
        $this->ok($this->repay(Loan::first(), 11000));
        $this->actingAs($this->accountant)->get(route('pay.settlement', ['employee' => $this->salma->id]))->assertInertia(fn (Page $p) => $p->where('person.net', '8000.00')->has('person.loans', 0));
        $this->ask($this->salma, 100, 100)->assertSessionHasErrors('employee_id');
    }

    public function test_an_approved_advance_can_be_undone_before_any_repayment(): void
    {
        $this->ok($this->loan($this->salma, 1000, 500));
        $loan = Loan::firstOrFail();

        $this->ok($this->actingAs($this->accountant)->put(route('pay.loans.update', $loan), ['installment' => 250, 'starts_month' => '2026-12']));
        $this->assertSame('0.00', $this->item($this->generate(), $this->salma)->advance_deduction);

        $sheet = $this->generate('2026-12');
        $this->actingAs($this->head)->post(route('pay.loans.cancel', $loan), ['reason' => 'x'])->assertSessionHasErrors('reason');   // planned on a sheet
        $this->ok($this->actingAs($this->accountant)->post(route('pay.sheet.cancel', $sheet)));
        $this->actingAs($this->accountant)->post(route('pay.loans.cancel', $loan), ['reason' => 'x'])->assertForbidden();
        $this->ok($this->actingAs($this->head)->post(route('pay.loans.cancel', $loan), ['reason' => 'Entered twice']));
        $this->assertSame('0.00', $this->balance('staff_advance'));
        $this->assertBooksBalance();
    }

    public function test_who_is_on_a_sheet(): void
    {
        $left = $this->person('Gone Away', ['status' => 'resigned', 'left_on' => '2026-10-15']);
        $leaving = $this->person('Leaving Soon', ['status' => 'resigned', 'left_on' => '2026-11-15']);
        $new = $this->person('Joins Later', ['joining_date' => '2026-12-01']);
        $paused = $this->person('Not Included');

        foreach ([$left, $leaving, $new] as $e) {
            $this->structure($e, 1000);
        }

        $this->structure($paused, 1000, [], 0, ['is_active' => false]);
        $sheet = $this->generate();

        $this->assertEqualsCanonicalizing([$this->rahim->id, $this->salma->id, $leaving->id], DB::table('salary_items')->where('salary_sheet_id', $sheet->id)->pluck('employee_id')->all());
    }

    public function test_screens_prints_and_heads(): void
    {
        $sheet = $this->generate();
        $this->actingAs($this->accountant)->get(route('pay.sheet.advice', $sheet))->assertNotFound();      // not approved
        $this->ok($this->approve($sheet));

        foreach (['pay.sheets' => 'Payroll/Sheets', 'pay.structures' => 'Payroll/Structures', 'pay.loans' => 'Payroll/Loans', 'pay.heads' => 'Payroll/Heads'] as $route => $page) {
            $this->actingAs($this->accountant)->get(route($route))->assertInertia(fn (Page $p) => $p->component($page)->where('can.manage', true));
            $this->actingAs($this->makeUser(User::ROLE_TEACHER))->get(route($route))->assertForbidden();
        }

        $this->actingAs($this->head)->get(route('pay.sheet', $sheet))->assertInertia(fn (Page $p) => $p->component('Payroll/Sheet')->has('items', 2)->where('totals.net', '29000.00')->where('can.manage', false));
        $this->actingAs($this->accountant)->get(route('pay.sheet.payslips', $sheet))->assertOk()->assertSee('Rahim Uddin')->assertSee('12500.00')->assertSee('Salma Begum');
        $this->actingAs($this->accountant)->get(route('pay.sheet.advice', $sheet))->assertOk()->assertSee('0100999')->assertSee('20000.00')->assertSee('Salma Begum');

        $allowance = ['name_en' => 'Special', 'type' => 'allowance', 'is_active' => true, 'account_id' => Account::where('system_key', 'deductions_payable')->value('id')];
        $this->actingAs($this->accountant)->post(route('pay.heads.store'), $allowance)->assertSessionHasErrors('account_id');
        $this->ok($this->actingAs($this->accountant)->post(route('pay.heads.store'), ['account_id' => Account::where('system_key', 'salary_expense')->value('id')] + $allowance));
        $this->ok($this->actingAs($this->accountant)->delete(route('pay.heads.destroy', $this->headId('Special'))));
        $this->actingAs($this->accountant)->delete(route('pay.heads.destroy', $this->headId('Provident Fund')))->assertSessionHasErrors('head');
        $this->actingAs($this->head)->post(route('pay.heads.store'), $allowance)->assertForbidden();
    }
}
