<?php

namespace App\Services\Accounts;

use App\Models\Accounts\Account;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\LedgerLock;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** For trying the ledger before its screens exist. It works inside one transaction that is always rolled back. */
class LedgerDemo
{
    public function __construct(private Posting $posting, private Balances $balances)
    {
    }

    public function run(Command $out): void
    {
        $by = User::where('role', User::ROLE_ADMIN)->orderBy('id')->first() ?? throw new RuntimeException('There is no administrator account.');
        DB::beginTransaction();

        try {
            $year = FiscalYear::create(['name' => 'DEMO 1990-91', 'starts_on' => '1990-07-01', 'ends_on' => '1991-06-30']);
            $make = fn (string $code, string $name, string $type) => Account::create(['code' => "DEMO-{$code}", 'name_en' => $name, 'type' => $type]);
            [$cash, $due, $income] = [$make('1', 'Cash', 'asset'), $make('2', 'Student Receivable', 'asset'), $make('3', 'Tuition Fee Income', 'income')];
            $entry = fn (string $type, string $date, string $note, Account $dr, Account $cr, $amount, $credit = null) => ['type' => $type, 'date' => $date, 'narration' => $note,
                'lines' => [['account' => $dr->id, 'debit' => $amount], ['account' => $cr->id, 'credit' => $credit ?? $amount]]];
            $refused = function (string $what, \Closure $try) use ($out) {
                try {
                    $try();
                    $out->error("NOT refused: {$what}");
                } catch (ValidationException $e) {
                    $out->line("  <info>refused</info> {$what}: " . $e->validator->errors()->first());
                }
            };
            $show = function (string $title) use ($out, $year, $cash, $due, $income) {
                $b = $this->balances->of($year, [$cash->id, $due->id, $income->id]);
                $out->table([$title, 'Debit', 'Credit', 'Balance'], collect([$cash, $due, $income])->map(fn ($a) => [$a->name_en, $b[$a->id]['debit'], $b[$a->id]['credit'], $b[$a->id]['balance']])->all());
            };

            $out->info('1. Posting');
            $a = $this->posting->record($entry('fee', '1990-07-05', 'July fee raised', $due, $income, '1500.00'), $by);
            $b = $this->posting->record($entry('fee', '1990-07-10', 'July fee received', $cash, $due, '1000.00'), $by);
            $out->line("  posted {$a->voucher_no} and {$b->voucher_no}");
            $show('After two entries');

            $out->info('2. What is refused');
            $refused('an unbalanced entry', fn () => $this->posting->record($entry('journal', '1990-07-11', 'x', $cash, $income, '100.00', '99.99'), $by));
            $refused('a date with no fiscal year', fn () => $this->posting->record($entry('journal', '1989-01-01', 'x', $cash, $income, 1), $by));
            LedgerLock::create(['account_id' => $cash->id, 'starts_on' => '1990-07-01', 'ends_on' => '1990-07-31', 'reason' => 'July reconciled']);
            $refused('writing to a reconciled period', fn () => $this->posting->record($entry('income', '1990-07-20', 'x', $cash, $income, 50), $by));

            $out->info('3. Correcting by reversal');
            $r = $this->posting->reverse($b, $by, 'Received from the wrong student', '1990-08-01');
            $out->line("  {$r->voucher_no} reverses {$b->voucher_no}; the original is now \"{$b->fresh()->status}\"");
            $refused('reversing it again', fn () => $this->posting->reverse($b, $by, 'again', '1990-08-02'));
            $show('After the reversal');

            $out->info('4. Approval steps and year closing');
            $d = $this->posting->draft($entry('expense', '1990-08-05', 'Stationery', $income, $cash, 200), $by);
            $refused('posting a draft', fn () => $this->posting->post($d, $by));
            $p = $this->posting->post($this->posting->approve($this->posting->submit($d, $by), $by), $by);
            $out->line("  draft → pending → approved → posted as {$p->voucher_no}");
            $year->update(['closed_at' => now()]);
            $refused('writing to a closed year', fn () => $this->posting->record($entry('journal', '1990-09-01', 'x', $cash, $income, 1), $by));
        } finally {
            DB::rollBack();
            $out->comment('Everything above was rolled back: your data is unchanged.');
        }
    }
}
