<?php

namespace Tests\Feature;

use App\Models\Accounts\Account;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use App\Models\Accounts\JournalLine;
use App\Models\Accounts\LedgerLock;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Accounts\Balances;
use App\Services\Accounts\Posting;
use App\Services\Accounts\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class AccountsLedgerTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private Posting $posting;
    private User $by;
    private FiscalYear $year;
    private Account $cash;
    private Account $due;
    private Account $income;
    private Account $salary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->posting = app(Posting::class);
        $this->by = $this->makeUser(User::ROLE_ADMIN);
        $this->year = FiscalYear::create(['name' => '2026-27', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->cash = $this->account('1001', 'asset', 'cash');
        $this->due = $this->account('1101', 'asset', 'student_receivable');
        $this->income = $this->account('4001', 'income');
        $this->salary = $this->account('5001', 'expense');
    }

    /** its own accounts, apart from the default chart the setup migration makes */
    private function account(string $code, string $type, ?string $key = null, array $over = []): Account
    {
        return Account::create($over + ['code' => "T{$code}", 'name_en' => "Account {$code}", 'type' => $type, 'system_key' => $key ? "test_{$key}" : null]);
    }

    private function data(array $over = [], $amount = '500.00', ?Account $dr = null, ?Account $cr = null): array
    {
        return $over + ['type' => 'fee', 'date' => '2026-08-10', 'narration' => 'Test',
            'lines' => [['account' => ($dr ?? $this->cash)->id, 'debit' => $amount], ['account' => ($cr ?? $this->income)->id, 'credit' => $amount]]];
    }

    private function refused(\Closure $work, string $says): void
    {
        try {
            $work();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($says, $e->validator->errors()->first('ledger'));

            return;
        }

        $this->fail("Not refused: {$says}");
    }

    private function nothingWritten(): void
    {
        $this->assertSame([0, 0, 0], [JournalEntry::count(), JournalLine::count(), (int) DB::table('voucher_sequences')->sum('last')]);
    }

    public function test_a_posted_entry_is_numbered_per_type_and_audited(): void
    {
        $a = $this->posting->record($this->data(), $this->by);
        $b = $this->posting->record($this->data(), $this->by);
        $c = $this->posting->record($this->data(['type' => 'expense'], 20, $this->salary, $this->cash), $this->by);

        $this->assertSame(['FEE-2026-0001', 'FEE-2026-0002', 'EXP-2026-0001'], [$a->voucher_no, $b->voucher_no, $c->voucher_no]);
        $this->assertSame(['posted', $this->year->id, $this->by->id], [$a->status, $a->fiscal_year_id, $a->created_by]);
        $log = AuditLog::forRecord($a)->where('event', 'acc.posted')->firstOrFail();
        $this->assertSame([$this->by->id, 'FEE-2026-0001', '500.00'], [$log->user_id, $log->changes['voucher_no'], $log->changes['lines'][0]['debit']]);

        // a new fiscal year starts its own series
        FiscalYear::create(['name' => '2027-28', 'starts_on' => '2027-07-01', 'ends_on' => '2028-06-30']);
        $this->assertSame('FEE-2027-0001', $this->posting->record($this->data(['date' => '2027-07-02']), $this->by)->voucher_no);
    }

    public function test_the_number_format_is_configurable(): void
    {
        Settings::put('voucher_format', '{PREFIX}/{YEAR}/{SEQ:6}');
        Settings::put('voucher_prefixes', ['fee' => 'MR']);

        $this->assertSame('MR/2026/000001', $this->posting->record($this->data(), $this->by)->voucher_no);
    }

    public function test_debits_must_equal_credits_to_the_paisa(): void
    {
        $lines = fn ($dr, $cr) => $this->data(['lines' => [['account' => $this->cash->id, 'debit' => $dr], ['account' => $this->income->id, 'credit' => $cr]]]);

        $this->refused(fn () => $this->posting->record($lines('100.00', '99.99'), $this->by), 'does not balance');
        $this->refused(fn () => $this->posting->record($lines('100.005', '100.005'), $this->by), 'not a valid amount');
        $this->refused(fn () => $this->posting->record($lines('-5', '-5'), $this->by), 'not a valid amount');
        $this->refused(fn () => $this->posting->record($lines(0, 0), $this->by), 'either a debit or a credit');
        $this->refused(fn () => $this->posting->record($this->data(['lines' => [['account' => $this->cash->id, 'debit' => 5, 'credit' => 5], ['account' => $this->income->id, 'credit' => 5]]]), $this->by), 'either a debit or a credit');
        $this->refused(fn () => $this->posting->record($this->data(['lines' => [['account' => $this->cash->id, 'debit' => 5]]]), $this->by), 'at least two lines');
        $this->nothingWritten();

        // amounts that trip floating point still balance exactly
        $three = $this->data(['lines' => [['account' => $this->cash->id, 'debit' => 0.1], ['account' => $this->cash->id, 'debit' => 0.2], ['account' => $this->income->id, 'credit' => '0.3']]]);
        $this->assertSame('posted', $this->posting->record($three, $this->by)->status);
    }

    public function test_bad_accounts_people_and_details_are_refused(): void
    {
        $heading = $this->account('1000', 'asset', null, ['is_group' => true]);
        $off = $this->account('1002', 'asset', null, ['is_active' => false]);

        $this->refused(fn () => $this->posting->record($this->data([], 5, $heading), $this->by), 'heading');
        $this->refused(fn () => $this->posting->record($this->data([], 5, $off), $this->by), 'switched off');
        $this->refused(fn () => $this->posting->record($this->data(['lines' => [['account' => 'no_such_key', 'debit' => 5], ['account' => $this->income->id, 'credit' => 5]]]), $this->by), 'does not exist');
        $bad = $this->data();
        $bad['lines'][0]['student_id'] = 999999;
        $this->refused(fn () => $this->posting->record($bad, $this->by), 'student who does not exist');
        $this->refused(fn () => $this->posting->record($this->data(['type' => 'gift']), $this->by), 'Unknown voucher type');
        $this->refused(fn () => $this->posting->record($this->data(['narration' => ' ']), $this->by), 'narration');
        $this->refused(fn () => $this->posting->record($this->data(['date' => '2026-02-30']), $this->by), 'valid date');
        $this->refused(fn () => $this->posting->record($this->data(['type' => 'reversal', 'reverses' => 1]), $this->by), 'reversing an entry');
        $this->nothingWritten();

        // modules may name system accounts instead of ids
        $byKey = $this->data(['lines' => [['account' => 'test_student_receivable', 'debit' => 5], ['account' => $this->income->id, 'credit' => 5]]]);
        $this->assertSame($this->due->id, $this->posting->record($byKey, $this->by)->lines[0]->account_id);
    }

    public function test_only_open_years_and_unlocked_periods_can_be_written(): void
    {
        $this->refused(fn () => $this->posting->record($this->data(['date' => '2026-06-30']), $this->by), 'no fiscal year');

        LedgerLock::create(['account_id' => $this->cash->id, 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-31', 'reason' => 'August reconciled']);
        $this->refused(fn () => $this->posting->record($this->data(), $this->by), 'locked');
        $this->assertSame('posted', $this->posting->record($this->data(['date' => '2026-09-01']), $this->by)->status);
        // another account, same dates
        $this->assertSame('posted', $this->posting->record($this->data([], 5, $this->due), $this->by)->status);

        $this->year->update(['closed_at' => now()]);
        $this->refused(fn () => $this->posting->record($this->data(['date' => '2026-09-02']), $this->by), 'closed');
        $this->assertSame(2, JournalEntry::count());
    }

    public function test_documents_move_through_draft_pending_approved_posted(): void
    {
        $approver = $this->makeUser(User::ROLE_ADMIN);
        $e = $this->posting->draft($this->data(['type' => 'expense'], 200, $this->salary, $this->cash), $this->by);
        $this->assertSame(['draft', null], [$e->status, $e->voucher_no]);

        $this->refused(fn () => $this->posting->post($e, $approver), 'approved');
        $this->refused(fn () => $this->posting->approve($e, $approver), 'pending');
        $this->posting->submit($e, $this->by);
        $this->refused(fn () => $this->posting->reject($e, $approver, ' '), 'why');
        $this->assertSame('draft', $this->posting->reject($e, $approver, 'Attach the bill')->status);
        $this->posting->submit($e, $this->by);
        $this->assertSame($approver->id, $this->posting->approve($e, $approver)->approved_by);
        $this->assertSame([], app(Balances::class)->of($this->year));          // nothing counts before posting
        $this->assertSame('EXP-2026-0001', $this->posting->post($e, $approver)->voucher_no);
        $this->refused(fn () => $this->posting->post($e, $approver), 'approved');

        $this->assertSame(['acc.drafted', 'acc.submitted', 'acc.rejected', 'acc.submitted', 'acc.approved', 'acc.posted'], AuditLog::forRecord($e)->orderBy('id')->pluck('event')->all());
    }

    public function test_a_period_locked_after_approval_still_stops_posting(): void
    {
        $e = $this->posting->approve($this->posting->submit($this->posting->draft($this->data(), $this->by), $this->by), $this->by);
        LedgerLock::create(['account_id' => $this->cash->id, 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-31', 'reason' => 'Reconciled']);

        $this->refused(fn () => $this->posting->post($e, $this->by), 'locked');
        $this->assertSame(['approved', null], [$e->fresh()->status, $e->fresh()->voucher_no]);
    }

    public function test_posted_records_cannot_be_edited_or_deleted(): void
    {
        $e = $this->posting->record($this->data(), $this->by);

        $attempts = [fn () => $e->update(['narration' => 'changed']), fn () => $e->delete(), fn () => $e->lines->first()->update(['debit' => 1]),
            fn () => $e->lines->first()->delete(), fn () => JournalEntry::create(['voucher_type' => 'fee'])];

        foreach ($attempts as $attempt) {
            try {
                $attempt();
                $this->fail('The ledger was changed outside the posting service.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('Test', $e->fresh()->narration);
        // and the database itself refuses a two-sided line
        $this->expectException(QueryException::class);
        DB::table('journal_lines')->insert(['journal_entry_id' => $e->id, 'account_id' => $this->cash->id, 'debit' => 1, 'credit' => 1]);
    }

    public function test_a_reversal_cancels_an_entry_exactly_once(): void
    {
        $e = $this->posting->record($this->data(['key' => 'receipt:7']), $this->by);
        $this->refused(fn () => $this->posting->record($this->data(['key' => 'receipt:7']), $this->by), 'already been recorded');
        $this->refused(fn () => $this->posting->reverse($e, $this->by, '  '), 'reason');
        $this->refused(fn () => $this->posting->reverse($e, $this->by, 'Wrong', '2026-08-09'), 'before');

        $r = $this->posting->reverse($e, $this->by, 'Wrong student', '2026-08-12');

        $this->assertSame(['REV-2026-0001', 'reversal', 'posted', $e->id], [$r->voucher_no, $r->voucher_type, $r->status, $r->reversed_entry_id]);
        $this->assertSame([['0.00', '500.00'], ['500.00', '0.00']], $r->lines->map(fn ($l) => [$l->debit, $l->credit])->all());
        // the original keeps its lines
        $this->assertSame(['reversed', '500.00'], [$e->fresh()->status, $e->fresh()->lines[0]->debit]);
        $this->refused(fn () => $this->posting->reverse($e, $this->by, 'again', '2026-08-12'), 'already been reversed');
        $this->refused(fn () => $this->posting->reverse($r, $this->by, 'undo', '2026-08-12'), 'cannot be reversed');
        $this->assertSame('0.00', app(Balances::class)->of($this->year)[$this->cash->id]['balance']);

        // the corrected entry may now be recorded under the same business key
        $this->assertSame('posted', $this->posting->record($this->data(['key' => 'receipt:7'], 450), $this->by)->status);
        $this->assertSame('450.00', app(Balances::class)->of($this->year)[$this->cash->id]['balance']);
    }

    public function test_balances_come_from_the_lines_signed_by_account_type(): void
    {
        $student = $this->makeStudent($this->makeClass());
        $this->posting->record($this->data(['type' => 'opening', 'date' => '2026-07-01'], 1000, $this->cash, $this->account('3001', 'equity')), $this->by);
        $raise = $this->data(['date' => '2026-07-05'], '1500.50', $this->due);
        $raise['lines'][0]['student_id'] = $student->id;
        $this->posting->record($raise, $this->by);
        $take = $this->data(['date' => '2026-08-05'], 600, $this->cash, $this->due);
        $take['lines'][1]['student_id'] = $student->id;
        $this->posting->record($take, $this->by);
        $this->posting->record($this->data(['type' => 'expense', 'date' => '2026-08-20'], 250, $this->salary, $this->cash), $this->by);

        $balances = app(Balances::class);
        $all = $balances->of($this->year);
        $this->assertSame(['opening' => '1000.00', 'debit' => '600.00', 'credit' => '250.00', 'balance' => '1350.00'], $all[$this->cash->id]);
        $this->assertSame('900.50', $all[$this->due->id]['balance']);
        $this->assertSame('1500.50', $all[$this->income->id]['balance']);          // income grows on the credit side
        $this->assertSame('250.00', $all[$this->salary->id]['balance']);

        $august = $balances->of($this->year, [$this->due->id, $this->cash->id], ['from' => '2026-08-01', 'to' => '2026-08-10']);
        $this->assertSame(['opening' => '1500.50', 'debit' => '0.00', 'credit' => '600.00', 'balance' => '900.50'], $august[$this->due->id]);
        $this->assertSame(['opening' => '1000.00', 'debit' => '600.00', 'credit' => '0.00', 'balance' => '1600.00'], $august[$this->cash->id]);
        $this->assertSame('900.50', $balances->of($this->year, [$this->due->id], ['student_id' => $student->id])[$this->due->id]['balance']);
        $this->assertArrayHasKey('ledger entries', $student->deletionBlockers());
    }

    public function test_the_demo_command_leaves_nothing_behind(): void
    {
        $this->artisan('accounts:ledger-demo')->expectsOutputToContain('rolled back')->doesntExpectOutputToContain('NOT refused')->assertSuccessful();

        $this->assertSame([0, 1], [JournalEntry::count(), FiscalYear::count()]);
        $this->assertSame(0, Account::where('code', 'like', 'DEMO-%')->count());
    }
}
