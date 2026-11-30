<?php

namespace App\Services\Payroll;

use App\Models\Accounts\JournalEntry;
use App\Models\AuditLog;
use App\Models\Hr\Employee;
use App\Models\Payroll\Loan;
use App\Models\User;
use App\Services\Accounts\Posting;
use App\Services\Fees\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Advances and loans: paid out at once (staff advance against cash or bank), repaid by installments from salary. */
class Loans
{
    public function __construct(private Posting $posting)
    {
    }

    /** @param array{employee_id:int, type:string, amount:mixed, installment:mixed, starts_month:string, reason:string, method:int, reference:?string, token:string} $d */
    public function give(array $d, User $by): Loan
    {
        try {
            return DB::transaction(function () use ($d, $by) {
                $e = Employee::query()->lockForUpdate()->findOrFail($d['employee_id']);
                $e->status === 'active' || Money::fail('employee_id', "{$e->name_en} no longer works here.");
                $amount = Money::paisa($d['amount']);
                $installment = Money::paisa($d['installment']);
                $amount > 0 || Money::fail('amount', 'Enter the amount.');
                $installment > 0 && $installment <= $amount || Money::fail('installment', 'The installment is more than zero and not more than the amount.');
                $method = DB::table('payment_methods as m')->join('cash_accounts as c', 'c.id', '=', 'm.cash_account_id')->where('m.id', $d['method'])->where('m.is_active', true)
                    ->where('c.is_active', true)->first(['m.id', 'm.name', 'm.reference', 'c.account_id']) ?? Money::fail('method', 'Choose an active payment method.');
                $method->reference === 'none' || trim((string) ($d['reference'] ?? '')) !== '' || Money::fail('reference', "{$method->name} needs a reference number.");

                $today = now('Asia/Dhaka')->toDateString();
                $loan = Loan::create(['employee_id' => $e->id, 'type' => $d['type'], 'amount' => Money::taka($amount), 'installment' => Money::taka($installment), 'starts_month' => $d['starts_month'],
                    'date' => $today, 'reason' => $d['reason'], 'payment_method_id' => $method->id, 'reference' => $d['reference'] ?? null, 'token' => $d['token'], 'status' => 'active', 'created_by' => $by->id]);
                $entry = $this->posting->record(['type' => 'salary', 'date' => $today, 'narration' => ucfirst($d['type']) . " to {$e->name_en}: {$d['reason']}", 'source' => $loan, 'key' => "loan:{$loan->id}", 'lines' => [
                    ['account' => 'staff_advance', 'debit' => $loan->amount, 'employee_id' => $e->id],
                    ['account' => (int) $method->account_id, 'credit' => $loan->amount, 'narration' => $d['reference'] ?? null],
                ]], $by);
                $loan->update(['journal_entry_id' => $entry->id]);
                AuditLog::record($loan, 'pay.loan_given', ['employee_id' => $e->id, 'amount' => $loan->amount, 'installment' => $loan->installment, 'voucher' => $entry->voucher_no], $by->id);

                return $loan;
            });
        } catch (UniqueConstraintViolationException) {
            Money::fail('amount', 'This has already been saved.');
        }
    }

    /** change how it is repaid from now on */
    public function reschedule(Loan $loan, mixed $installment, string $startsMonth, User $by): void
    {
        DB::transaction(function () use ($loan, $installment, $startsMonth, $by) {
            $l = Loan::lockForUpdate()->findOrFail($loan->id);
            $l->status === 'active' || Money::fail('installment', 'This one is cancelled.');
            $paisa = Money::paisa($installment);
            $paisa > 0 && $paisa <= Money::paisa($l->amount) || Money::fail('installment', 'The installment is more than zero and not more than the amount.');
            $old = ['installment' => $l->installment, 'starts_month' => $l->starts_month];
            $l->update(['installment' => Money::taka($paisa), 'starts_month' => $startsMonth]);
            AuditLog::record($l, 'pay.loan_changed', ['old' => $old, 'new' => ['installment' => $l->installment, 'starts_month' => $startsMonth]], $by->id);
        });
    }

    /** one given by mistake, before anything was taken from salary */
    public function cancel(Loan $loan, string $reason, User $by): void
    {
        $by->canDo('payroll.approve') || abort(403);
        trim($reason) !== '' || Money::fail('reason', 'Give the reason.');

        DB::transaction(function () use ($loan, $reason, $by) {
            Employee::query()->whereKey($loan->employee_id)->lockForUpdate()->first();
            $l = Loan::lockForUpdate()->findOrFail($loan->id);
            $l->status === 'active' || Money::fail('reason', 'This one is already cancelled.');
            Money::paisa(DB::table('staff_loan_repayments')->where('staff_loan_id', $l->id)->sum('amount')) === 0 || Money::fail('reason', 'Money has been taken back from salary on this one.');
            $planned = DB::table('salary_items as i')->join('salary_sheets as s', 's.id', '=', 'i.salary_sheet_id')->whereIn('s.status', ['draft', 'pending', 'rejected'])->where('i.employee_id', $l->employee_id)
                ->pluck('i.detail')->contains(fn ($d) => collect(json_decode($d, true)['loans'] ?? [])->contains('loan', $l->id));
            ! $planned || Money::fail('reason', 'It is on a salary sheet that is not approved yet. Cancel or approve that sheet first.');
            $this->posting->reverse(JournalEntry::findOrFail($l->journal_entry_id), $by, "{$l->type} cancelled: {$reason}");
            $l->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
            AuditLog::record($l, 'pay.loan_cancelled', ['reason' => $reason], $by->id);
        });
    }
}
