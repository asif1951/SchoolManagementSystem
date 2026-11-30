<?php

namespace App\Services\Payroll;

use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use App\Models\AuditLog;
use App\Models\Hr\Employee;
use App\Models\Payroll\Loan;
use App\Models\Payroll\LoanReceipt;
use App\Models\User;
use App\Services\Accounts\Approval;
use App\Services\Accounts\Posting;
use App\Services\Accounts\VoucherNumbers;
use App\Services\Fees\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Advances and loans: asked for, approved (see Approval), and only then paid out and posted (staff advance against cash
 * or bank). Repaid by installments from salary, or in cash or by bank at any time, with a receipt.
 */
class Loans
{
    public const DOCUMENT = 'loan';

    public function __construct(private Posting $posting, private Approval $approval, private VoucherNumbers $numbers)
    {
    }

    private function method(int $id, ?string $reference): object
    {
        $method = DB::table('payment_methods as m')->join('cash_accounts as c', 'c.id', '=', 'm.cash_account_id')->where('m.id', $id)->where('m.is_active', true)
            ->where('c.is_active', true)->first(['m.id', 'm.name', 'm.reference', 'c.account_id']) ?? Money::fail('method', 'Choose an active payment method.');
        $method->reference === 'none' || trim((string) $reference) !== '' || Money::fail('reference', "{$method->name} needs a reference number.");

        return $method;
    }

    /** what has not been repaid yet, in paisa */
    public static function balance(object $loan): int
    {
        return $loan->status === 'approved' ? Money::paisa($loan->amount) - Money::paisa(DB::table('staff_loan_repayments')->where('staff_loan_id', $loan->id)->sum('amount')) : 0;
    }

    /**
     * The installments still to come from salary: from the first month not yet deducted, until the balance is gone.
     *
     * @return array<int,array{month:string, amount:string}>
     */
    public static function schedule(Loan $loan): array
    {
        $left = self::balance($loan);
        $step = Money::paisa($loan->installment);

        if ($left <= 0 || $step <= 0) {
            return [];
        }

        // the latest month a standing salary sheet has already taken an installment for (a reversed sheet holds no month)
        $taken = DB::table('staff_loan_repayments as r')->join('salary_items as i', 'i.id', '=', 'r.salary_item_id')->where('r.staff_loan_id', $loan->id)
            ->whereNotNull('i.held_month')->max('i.held_month');
        $from = max($loan->starts_month, now('Asia/Dhaka')->format('Y-m'), $taken ? CarbonImmutable::parse("{$taken}-01")->addMonth()->format('Y-m') : '');
        $month = CarbonImmutable::parse("{$from}-01");
        $out = [];

        while ($left > 0 && count($out) < 600) {
            $part = min($step, $left);
            $out[] = ['month' => $month->format('Y-m'), 'amount' => Money::taka($part)];
            $left -= $part;
            $month = $month->addMonth();
        }

        return $out;
    }

    /** @param array{employee_id:int, type:string, amount:mixed, installment:mixed, starts_month:string, reason:string, method:int, reference:?string, token:string} $d */
    public function request(array $d, User $by): Loan
    {
        try {
            return DB::transaction(function () use ($d, $by) {
                $e = Employee::query()->lockForUpdate()->findOrFail($d['employee_id']);
                $e->status === 'active' || Money::fail('employee_id', "{$e->name_en} no longer works here.");
                $amount = Money::paisa($d['amount']);
                $installment = Money::paisa($d['installment']);
                $amount > 0 || Money::fail('amount', 'Enter the amount.');
                $installment > 0 && $installment <= $amount || Money::fail('installment', 'The installment is more than zero and not more than the amount.');
                $method = $this->method((int) $d['method'], $d['reference'] ?? null);

                $loan = Loan::create(['employee_id' => $e->id, 'type' => $d['type'], 'amount' => Money::taka($amount), 'installment' => Money::taka($installment), 'starts_month' => $d['starts_month'],
                    'date' => now('Asia/Dhaka')->toDateString(), 'reason' => $d['reason'], 'payment_method_id' => $method->id, 'reference' => $d['reference'] ?? null, 'token' => $d['token'],
                    'status' => 'pending', 'needs_president' => Approval::needsPresident(self::DOCUMENT, $amount), 'created_by' => $by->id]);
                AuditLog::record($loan, 'pay.loan_asked', ['employee_id' => $e->id, 'amount' => $loan->amount, 'installment' => $loan->installment, 'president' => (bool) $loan->needs_president], $by->id);

                return $loan;
            });
        } catch (UniqueConstraintViolationException) {
            Money::fail('amount', 'This has already been saved.');
        }
    }

    /** one approval step; the last one pays it out and posts it. Returns pending, approved or rejected. */
    public function decide(Loan $loan, bool $approve, ?string $remarks, User $by): string
    {
        return DB::transaction(function () use ($loan, $approve, $remarks, $by) {
            Employee::query()->whereKey($loan->employee_id)->lockForUpdate()->first();
            $l = Loan::lockForUpdate()->findOrFail($loan->id);
            $l->status === 'pending' || Money::fail('approval', 'This one is not waiting for approval.');
            $result = $this->approval->decide($l, (bool) $l->needs_president, (int) $l->created_by, 'payroll.approve', $approve, $remarks, $by);

            if ($result === 'approved') {
                $e = Employee::findOrFail($l->employee_id);
                $e->status === 'active' || Money::fail('approval', "{$e->name_en} no longer works here. Reject it.");
                $method = $this->method((int) $l->payment_method_id, $l->reference);
                $today = now('Asia/Dhaka')->toDateString();
                $entry = $this->posting->record(['type' => 'salary', 'date' => $today, 'narration' => ucfirst($l->type) . " to {$e->name_en}: {$l->reason}", 'source' => $l, 'key' => "loan:{$l->id}", 'lines' => [
                    ['account' => 'staff_advance', 'debit' => $l->amount, 'employee_id' => $e->id],
                    ['account' => (int) $method->account_id, 'credit' => $l->amount, 'narration' => $l->reference],
                ]], $by);
                $l->update(['status' => 'approved', 'approved_on' => $today, 'journal_entry_id' => $entry->id]);
                AuditLog::record($l, 'pay.loan_approved', ['voucher' => $entry->voucher_no, 'amount' => $l->amount], $by->id);

                return $result;
            }

            $result === 'rejected' && $l->update(['status' => 'rejected', 'cancel_reason' => $remarks]);
            AuditLog::record($l, $result === 'rejected' ? 'pay.loan_rejected' : 'pay.loan_step', ['remarks' => $remarks], $by->id);

            return $result;
        });
    }

    /** change how it is repaid from now on */
    public function reschedule(Loan $loan, mixed $installment, string $startsMonth, User $by): void
    {
        DB::transaction(function () use ($loan, $installment, $startsMonth, $by) {
            $l = Loan::lockForUpdate()->findOrFail($loan->id);
            $l->status === 'approved' || Money::fail('installment', 'Only an approved advance or loan has a repayment plan to change.');
            $paisa = Money::paisa($installment);
            $paisa > 0 && $paisa <= Money::paisa($l->amount) || Money::fail('installment', 'The installment is more than zero and not more than the amount.');
            $old = ['installment' => $l->installment, 'starts_month' => $l->starts_month];
            $l->update(['installment' => Money::taka($paisa), 'starts_month' => $startsMonth]);
            AuditLog::record($l, 'pay.loan_changed', ['old' => $old, 'new' => ['installment' => $l->installment, 'starts_month' => $startsMonth]], $by->id);
        });
    }

    /** money returned in cash or by bank */
    public function repay(Loan $loan, mixed $amount, int $methodId, ?string $reference, string $token, User $by): LoanReceipt
    {
        try {
            return DB::transaction(function () use ($loan, $amount, $methodId, $reference, $token, $by) {
                $e = Employee::query()->lockForUpdate()->findOrFail($loan->employee_id);
                $l = Loan::lockForUpdate()->findOrFail($loan->id);
                $l->status === 'approved' || Money::fail('amount', 'Nothing is owed on this one.');
                ! DB::table('staff_loan_receipts')->where('token', $token)->exists() || Money::fail('amount', 'This repayment has already been saved.');
                $paisa = Money::paisa($amount);
                $left = self::balance($l);
                $paisa > 0 && $paisa <= $left || Money::fail('amount', 'The balance is ' . Money::taka($left) . '.');
                $method = $this->method($methodId, $reference);
                $today = now('Asia/Dhaka')->toDateString();
                $year = FiscalYear::where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->whereNull('closed_at')->first() ?? Money::fail('amount', "There is no open fiscal year for {$today}.");

                $receipt = LoanReceipt::create(['receipt_no' => $this->numbers->next($year, 'staffrcpt', '{PREFIX}-{YEAR}-{SEQ:4}', 'SR'), 'staff_loan_id' => $l->id, 'payment_method_id' => $method->id,
                    'reference' => $reference ?: null, 'amount' => Money::taka($paisa), 'balance_after' => Money::taka($left - $paisa), 'date' => $today, 'token' => $token, 'received_by' => $by->id]);
                $entry = $this->posting->record(['type' => 'salary', 'date' => $today, 'narration' => ucfirst($l->type) . " repaid by {$e->name_en} ({$receipt->receipt_no})", 'source' => $receipt, 'key' => "loan-repay:{$receipt->id}", 'lines' => [
                    ['account' => (int) $method->account_id, 'debit' => $receipt->amount, 'narration' => $reference],
                    ['account' => 'staff_advance', 'credit' => $receipt->amount, 'employee_id' => $e->id],
                ]], $by);
                $receipt->update(['journal_entry_id' => $entry->id]);
                DB::table('staff_loan_repayments')->insert(['staff_loan_id' => $l->id, 'staff_loan_receipt_id' => $receipt->id, 'amount' => $receipt->amount, 'date' => $today, 'created_at' => now(), 'updated_at' => now()]);
                AuditLog::record($l, 'pay.repaid', ['receipt' => $receipt->receipt_no, 'amount' => $receipt->amount, 'balance' => $receipt->balance_after, 'voucher' => $entry->voucher_no], $by->id);

                return $receipt;
            });
        } catch (UniqueConstraintViolationException) {
            Money::fail('amount', 'This repayment has already been saved.');
        }
    }

    /** a repayment entered by mistake: reversed, and the money is owed again */
    public function reverseRepayment(LoanReceipt $receipt, string $reason, User $by): void
    {
        $by->canDo('payroll.approve') || abort(403);
        trim($reason) !== '' || Money::fail('reason', 'Give the reason.');

        DB::transaction(function () use ($receipt, $reason, $by) {
            $l = Loan::findOrFail($receipt->staff_loan_id);
            Employee::query()->whereKey($l->employee_id)->lockForUpdate()->first();
            $r = LoanReceipt::lockForUpdate()->findOrFail($receipt->id);
            $r->reversed_at === null || Money::fail('reason', 'This repayment has already been reversed.');
            $this->posting->reverse(JournalEntry::findOrFail($r->journal_entry_id), $by, "Repayment {$r->receipt_no} reversed: {$reason}");
            DB::table('staff_loan_repayments')->insert(['staff_loan_id' => $l->id, 'staff_loan_receipt_id' => $r->id, 'amount' => '-' . $r->amount, 'date' => now('Asia/Dhaka')->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            $r->update(['reversed_at' => now(), 'reverse_reason' => $reason]);
            AuditLog::record($l, 'pay.repaid_undone', ['receipt' => $r->receipt_no, 'amount' => $r->amount, 'reason' => $reason], $by->id);
        });
    }

    /**
     * Drop one that is waiting (whoever manages payroll), or undo an approved one given by mistake before anything was
     * repaid (needs approval rights).
     */
    public function cancel(Loan $loan, string $reason, User $by): void
    {
        trim($reason) !== '' || Money::fail('reason', 'Give the reason.');

        DB::transaction(function () use ($loan, $reason, $by) {
            Employee::query()->whereKey($loan->employee_id)->lockForUpdate()->first();
            $l = Loan::lockForUpdate()->findOrFail($loan->id);

            if ($l->status === 'pending') {
                $by->canDo('payroll.manage') || $by->canDo('payroll.approve') || abort(403);
            } else {
                $by->canDo('payroll.approve') || abort(403);
                $l->status === 'approved' || Money::fail('reason', 'This one is already closed.');
                Money::paisa(DB::table('staff_loan_repayments')->where('staff_loan_id', $l->id)->sum('amount')) === 0 || Money::fail('reason', 'Money has been repaid on this one.');
                $planned = DB::table('salary_items as i')->join('salary_sheets as s', 's.id', '=', 'i.salary_sheet_id')->whereIn('s.status', ['draft', 'pending', 'rejected'])->where('i.employee_id', $l->employee_id)
                    ->pluck('i.detail')->contains(fn ($d) => collect(json_decode($d, true)['loans'] ?? [])->contains('loan', $l->id));
                ! $planned || Money::fail('reason', 'It is on a salary sheet that is not approved yet. Cancel or approve that sheet first.');
                $this->posting->reverse(JournalEntry::findOrFail($l->journal_entry_id), $by, "{$l->type} cancelled: {$reason}");
            }

            $l->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
            AuditLog::record($l, 'pay.loan_cancelled', ['reason' => $reason], $by->id);
        });
    }

    /**
     * What stands between the school and one person: salary approved and not yet paid, and advances and loans not yet
     * repaid. `net` is positive when the school owes the person.
     */
    public static function settlement(Employee $e): array
    {
        $salary = DB::table('salary_items as i')->join('salary_sheets as s', 's.id', '=', 'i.salary_sheet_id')->where('i.employee_id', $e->id)->where('s.status', 'approved')->whereColumn('i.paid', '<', 'i.net')
            ->orderBy('s.month')->get(['s.id as sheet', 's.title', 'i.net', 'i.paid'])->map(fn ($r) => (array) $r + ['due' => Money::taka(Money::paisa($r->net) - Money::paisa($r->paid))]);
        $loans = Loan::where('employee_id', $e->id)->where('status', 'approved')->orderBy('id')->get()
            ->map(fn (Loan $l) => ['id' => $l->id, 'type' => $l->type, 'date' => $l->approved_on, 'reason' => $l->reason, 'amount' => $l->amount, 'balance' => Money::taka(self::balance($l))])
            ->filter(fn ($l) => Money::paisa($l['balance']) > 0)->values();
        $owed = $salary->sum(fn ($r) => Money::paisa($r['due']));
        $owes = $loans->sum(fn ($l) => Money::paisa($l['balance']));

        return ['salary' => $salary->values(), 'loans' => $loans, 'salary_due' => Money::taka($owed), 'loan_due' => Money::taka($owes), 'net' => Money::taka($owed - $owes),
            // not yet approved: worth knowing before the person is settled
            'waiting' => DB::table('salary_items as i')->join('salary_sheets as s', 's.id', '=', 'i.salary_sheet_id')->where('i.employee_id', $e->id)->whereIn('s.status', ['draft', 'pending', 'rejected'])->pluck('s.title')
                ->merge(Loan::where('employee_id', $e->id)->where('status', 'pending')->get()->map(fn ($l) => ucfirst($l->type) . " of {$l->amount} waiting for approval"))->values()];
    }
}
