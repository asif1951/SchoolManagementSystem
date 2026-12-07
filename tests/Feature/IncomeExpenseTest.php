<?php

namespace Tests\Feature;

use App\Models\Accounts\Account;
use App\Models\Accounts\CashAccount;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class IncomeExpenseTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-08-15 10:00:00');
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        FiscalYear::create(['name' => '2027-28', 'starts_on' => '2027-07-01', 'ends_on' => '2028-06-30', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function data(string $type, string $code, string $amount, array $extra = []): array
    {
        return $extra + ['type' => $type, 'date' => '2027-08-10', 'head_id' => Account::where('code', $code)->value('id'),
            'cash_id' => CashAccount::value('id'), 'amount' => $amount, 'narration' => "Entry {$amount}", 'token' => (string) Str::uuid()];
    }

    private function add(array $data)
    {
        return $this->actingAs($this->admin)->post(route('acc.money.store'), $data);
    }

    private function page(array $query, \Closure $check): void
    {
        $this->actingAs($this->admin)->get(route('acc.money', $query))->assertOk()->assertInertia(fn (Page $p) => $check($p->component('Accounts/Money')));
    }

    public function test_income_and_expense_are_recorded_totalled_and_filtered(): void
    {
        $this->add($this->data('income', '4400', '1000.50'))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->add($this->data('expense', '5200', '300'))->assertSessionHasNoErrors();

        $this->page([], fn (Page $p) => $p->where('totals.in', '1000.50')->where('totals.out', '300.00')->where('totals.net', '700.50')->has('rows.data', 2)
            ->has('breakdown.in', 1)->has('breakdown.out', 1));
        $this->page(['direction' => 'out'], fn (Page $p) => $p->has('rows.data', 1)->where('totals.in', '0.00')->where('rows.data.0.head', 'Utilities'));
        $this->page(['head' => Account::where('code', '4400')->value('id')], fn (Page $p) => $p->has('rows.data', 1)->where('totals.in', '1000.50'));
        $this->page(['search' => '300'], fn (Page $p) => $p->has('rows.data', 1));
        $this->page(['to' => '2027-08-09'], fn (Page $p) => $p->has('rows.data', 0));
        $this->page(['from' => 'all', 'to' => 'all'], fn (Page $p) => $p->has('rows.data', 2));
    }

    public function test_the_list_is_paged_by_the_server(): void
    {
        foreach (range(1, 23) as $i) {
            $this->add($this->data('expense', '5200', (string) $i))->assertSessionHasNoErrors();
        }

        $this->page([], fn (Page $p) => $p->has('rows.data', 20)->where('rows.total', 23));
        $this->page(['page' => 2], fn (Page $p) => $p->has('rows.data', 3));
    }

    public function test_an_entry_is_corrected_and_cancelled_by_reversal(): void
    {
        $this->add($this->data('expense', '5200', '300'));
        $first = JournalEntry::where('voucher_type', 'expense')->firstOrFail();

        $this->actingAs($this->admin)->put(route('acc.money.update', $first->id), $this->data('expense', '5200', '350'))->assertSessionHasNoErrors();
        $this->page([], fn (Page $p) => $p->where('totals.out', '350.00')->has('rows.data', 1));

        $second = JournalEntry::where('voucher_type', 'expense')->where('status', 'posted')->firstOrFail();
        $this->actingAs($this->admin)->delete(route('acc.money.destroy', $second->id), ['reason' => 'Wrong'])->assertSessionHas('success');
        $this->page([], fn (Page $p) => $p->where('totals.out', '0.00')->has('rows.data', 0));
        $this->page(['status' => 'cancelled'], fn (Page $p) => $p->has('rows.data', 2));
    }

    public function test_bad_entries_and_outsiders_are_refused(): void
    {
        $this->add($this->data('expense', '4400', '10'))->assertSessionHasErrors('head_id');      // an income head
        $this->add($this->data('expense', '5100', '10'))->assertSessionHasErrors('head_id');      // salary belongs to payroll
        $this->add($this->data('expense', '5200', '0'))->assertSessionHasErrors('amount');
        $this->add($this->data('expense', '5200', '10', ['date' => '2027-08-16']))->assertSessionHasErrors('date');

        $same = $this->data('expense', '5200', '10');
        $this->add($same)->assertSessionHasNoErrors();
        $this->add($same)->assertSessionHasErrors('ledger');                                       // sent twice

        $teacher = $this->makeUser(User::ROLE_TEACHER);
        $this->actingAs($teacher)->get(route('acc.money'))->assertForbidden();
        $this->actingAs($teacher)->post(route('acc.money.store'), $this->data('expense', '5200', '10'))->assertForbidden();
        $this->assertSame(1, JournalEntry::count());
    }
}
