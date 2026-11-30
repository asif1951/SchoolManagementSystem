<?php

namespace App\Services\Payroll;

use App\Models\Accounts\JournalEntry;
use App\Models\AuditLog;
use App\Models\Payroll\Payment;
use App\Models\Payroll\Sheet;
use App\Models\User;
use App\Services\Accounts\Posting;
use App\Services\Fees\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Salary sheets, from generation to payment.
 *
 *   generate → draft → submit → pending → approve (posts salary expense against salary payable) → pay
 *                                       → reject (with remarks; recalculate and submit again)
 *
 * A draft or rejected sheet may be cancelled. An approved sheet or a payment made by mistake is reversed.
 */
class Sheets
{
    public function __construct(private Calculator $calculator, private Posting $posting)
    {
    }

    private function locked(Sheet $sheet, array $in, string $problem): Sheet
    {
        $s = Sheet::lockForUpdate()->findOrFail($sheet->id);
        in_array($s->status, $in, true) || Money::fail('sheet', $problem);

        return $s;
    }

    private function note(Sheet $s, string $event, User $by, array $more = []): void
    {
        AuditLog::record($s, $event, ['month' => $s->month, 'status' => $s->status] + $more, $by->id);
    }

    private function totals(int $sheetId): array
    {
        $r = DB::table('salary_items')->where('salary_sheet_id', $sheetId)->selectRaw('COUNT(*) AS people, COALESCE(SUM(net), 0) AS net')->first();

        return ['people' => (int) $r->people, 'net' => (string) $r->net];
    }

    /** a sheet for everyone not yet on one for the month */
    public function generate(string $month, User $by): Sheet
    {
        $month <= now('Asia/Dhaka')->format('Y-m') || Money::fail('month', 'A salary sheet cannot be made for a month that has not begun.');

        try {
            return DB::transaction(function () use ($month, $by) {
                $held = DB::table('salary_items')->where('held_month', $month)->lockForUpdate()->pluck('employee_id')->flip();
                $people = $this->calculator->eligible($month)->reject(fn ($p) => isset($held[$p->employee_id]))->values();
                $people->isNotEmpty() || Money::fail('month', 'Everyone with a salary structure is already on a sheet for this month, or nobody has one.');
                $name = CarbonImmutable::parse("{$month}-01")->format('F Y');
                $n = Sheet::where('month', $month)->count();
                $sheet = Sheet::create(['month' => $month, 'title' => "Salary for {$name}" . ($n ? ' (' . ($n + 1) . ')' : ''), 'status' => 'draft', 'created_by' => $by->id]);
                $this->fill($sheet, $this->calculator->items($month, $people, $sheet->id));
                $this->note($sheet, 'pay.generated', $by, $this->totals($sheet->id));

                return $sheet;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            Money::fail('month', 'A sheet for this month was just made by someone else.');
        }
    }

    private function fill(Sheet $sheet, array $items): void
    {
        $rows = array_map(fn ($i) => array_diff_key($i, ['name' => 1, 'short' => 1]) + ['salary_sheet_id' => $sheet->id, 'held_month' => $sheet->month, 'created_at' => now(), 'updated_at' => now()],
            array_values($items));

        foreach (array_chunk(array_map(fn ($r) => array_replace($r, ['detail' => json_encode($r['detail'])]), $rows), 200) as $chunk) {
            DB::table('salary_items')->insert($chunk);
        }
    }

    /** work a draft or rejected sheet out again from today's structures, leave and advances */
    public function recalculate(Sheet $sheet, User $by): void
    {
        DB::transaction(function () use ($sheet, $by) {
            $s = $this->locked($sheet, ['draft', 'rejected'], 'Only a draft or rejected sheet can be worked out again.');
            $on = DB::table('salary_items')->where('salary_sheet_id', $s->id)->pluck('employee_id');
            $people = $this->calculator->eligible($s->month)->whereIn('employee_id', $on)->values();
            // lines of an unapproved sheet are working figures, not yet a financial record
            DB::table('salary_items')->where('salary_sheet_id', $s->id)->delete();
            $this->fill($s, $this->calculator->items($s->month, $people, $s->id));
            $s->update(['status' => 'draft', 'remarks' => null]);
            $this->note($s, 'pay.recalculated', $by, $this->totals($s->id));
        });
    }

    /** leave a person off a draft sheet */
    public function remove(Sheet $sheet, int $itemId, User $by): void
    {
        DB::transaction(function () use ($sheet, $itemId, $by) {
            $s = $this->locked($sheet, ['draft'], 'People can be removed from a draft only.');
            $item = DB::table('salary_items')->where('salary_sheet_id', $s->id)->where('id', $itemId)->first() ?? abort(404);
            DB::table('salary_items')->where('id', $item->id)->delete();
            $this->note($s, 'pay.removed', $by, ['employee_id' => $item->employee_id]);
        });
    }

    public function cancel(Sheet $sheet, User $by): void
    {
        DB::transaction(function () use ($sheet, $by) {
            $s = $this->locked($sheet, ['draft', 'rejected'], 'Only a draft or rejected sheet can be cancelled.');
            DB::table('salary_items')->where('salary_sheet_id', $s->id)->update(['held_month' => null]);
            $s->update(['status' => 'cancelled']);
            $this->note($s, 'pay.cancelled', $by);
        });
    }

    /** the stored lines must still be what today's records give */
    private function assertCurrent(Sheet $s): void
    {
        $items = DB::table('salary_items')->where('salary_sheet_id', $s->id)->get();
        $items->isNotEmpty() || Money::fail('sheet', 'There is nobody on this sheet.');
        $fresh = $this->calculator->items($s->month, $this->calculator->eligible($s->month)->whereIn('employee_id', $items->pluck('employee_id'))->values(), $s->id);

        foreach ($items as $i) {
            $f = $fresh[$i->employee_id] ?? null;
            $same = $f && ! $f['short'] && collect(['basic', 'allowances', 'leave_deduction', 'deductions', 'advance_deduction', 'net'])->every(fn ($k) => Money::paisa($i->{$k}) === Money::paisa($f[$k]));

            if (! $same) {
                $name = DB::table('employees')->where('id', $i->employee_id)->value('name_en');
                Money::fail('sheet', $f && $f['short'] ? "{$name}'s deductions are more than the salary. Correct the structure and recalculate."
                    : "{$name}'s salary, leave or advance has changed. Recalculate the sheet.");
            }
        }
    }

    public function submit(Sheet $sheet, User $by): void
    {
        DB::transaction(function () use ($sheet, $by) {
            $s = $this->locked($sheet, ['draft'], 'Only a draft can be sent for approval.');
            $this->assertCurrent($s);
            $s->update(['status' => 'pending', 'submitted_by' => $by->id]);
            $this->note($s, 'pay.submitted', $by, $this->totals($s->id));
        });
    }

    public function decide(Sheet $sheet, bool $approve, ?string $remarks, User $by): void
    {
        DB::transaction(function () use ($sheet, $approve, $remarks, $by) {
            $s = $this->locked($sheet, ['pending'], 'This sheet is not waiting for approval.');
            $by->canDo('payroll.approve') || abort(403);
            $by->id !== (int) $s->submitted_by || $by->role === User::ROLE_ADMIN || Money::fail('sheet', 'Someone else must approve a sheet you sent.');

            if (! $approve) {
                trim((string) $remarks) !== '' || Money::fail('remarks', 'Say why it is rejected.');
                $s->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'remarks' => $remarks]);
                $this->note($s, 'pay.rejected', $by, ['remarks' => $remarks]);

                return;
            }

            $this->assertCurrent($s);
            $entry = $this->post($s, $by);
            $s->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'remarks' => $remarks, 'journal_entry_id' => $entry?->id]);
            $this->note($s, 'pay.approved', $by, $this->totals($s->id) + ['voucher' => $entry?->voucher_no]);
        }, 3);
    }

    /** salary expense against what is owed: to the person, to each deduction account, and off their advance */
    private function post(Sheet $s, User $by): ?JournalEntry
    {
        // the expense belongs to the month worked, but is never dated ahead of today
        $date = min(CarbonImmutable::parse("{$s->month}-01")->endOfMonth()->toDateString(), now('Asia/Dhaka')->toDateString());
        $lines = [];
        $items = DB::table('salary_items')->where('salary_sheet_id', $s->id)->orderBy('id')->get();

        foreach ($items as $i) {
            $detail = json_decode($i->detail, true);
            $line = function (string|int $account, string $side, int $paisa) use (&$lines, $i) {
                $paisa > 0 && $lines[] = ['account' => $account, $side => Money::taka($paisa), 'employee_id' => $i->employee_id];
            };

            // unpaid leave was not earned: it comes off the basic salary first, then the allowances
            $leave = Money::paisa($i->leave_deduction);
            $take = function (int $paisa) use (&$leave) {
                $off = min($leave, $paisa);
                $leave -= $off;

                return $paisa - $off;
            };
            $line('salary_expense', 'debit', $take(Money::paisa($i->basic)));

            foreach ($detail['allowances'] as $a) {
                $line((int) $a['account'], 'debit', $take(Money::paisa($a['amount'])));
            }

            foreach ($detail['deductions'] as $d) {
                $line((int) $d['account'], 'credit', Money::paisa($d['amount']));
            }

            $line('staff_advance', 'credit', Money::paisa($i->advance_deduction));
            $line('salary_payable', 'credit', Money::paisa($i->net));

            foreach ($detail['loans'] as $l) {
                DB::table('staff_loan_repayments')->insert(['staff_loan_id' => $l['loan'], 'salary_item_id' => $i->id, 'amount' => $l['amount'], 'date' => $date, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // a whole month of unpaid leave for everyone leaves nothing to post
        return $lines ? $this->posting->record(['type' => 'salary', 'date' => $date, 'narration' => "{$s->title}: {$items->count()} person(s)", 'source' => $s, 'key' => "salary:{$s->id}", 'lines' => $lines], $by) : null;
    }

    /** undo an approved sheet nothing has been paid on */
    public function reverse(Sheet $sheet, string $reason, User $by): void
    {
        $by->canDo('payroll.approve') || abort(403);
        trim($reason) !== '' || Money::fail('reason', 'Give the reason.');

        DB::transaction(function () use ($sheet, $reason, $by) {
            $s = $this->locked($sheet, ['approved'], 'Only an approved sheet can be reversed.');
            ! DB::table('salary_items')->where('salary_sheet_id', $s->id)->where('paid', '>', 0)->exists() || Money::fail('sheet', 'Salary has been paid from this sheet. Reverse the payments first.');
            $s->journal_entry_id && $this->posting->reverse(JournalEntry::findOrFail($s->journal_entry_id), $by, "{$s->title} reversed: {$reason}");

            foreach (DB::table('staff_loan_repayments as r')->join('salary_items as i', 'i.id', '=', 'r.salary_item_id')->where('i.salary_sheet_id', $s->id)
                ->groupBy('r.staff_loan_id', 'r.salary_item_id')->selectRaw('r.staff_loan_id, r.salary_item_id, SUM(r.amount) AS a')->get() as $r) {
                Money::paisa($r->a) > 0 && DB::table('staff_loan_repayments')->insert(['staff_loan_id' => $r->staff_loan_id, 'salary_item_id' => $r->salary_item_id, 'amount' => '-' . $r->a,
                    'date' => now('Asia/Dhaka')->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::table('salary_items')->where('salary_sheet_id', $s->id)->update(['held_month' => null]);
            $s->update(['status' => 'reversed', 'remarks' => $reason]);
            $this->note($s, 'pay.reversed', $by, ['reason' => $reason]);
        });
    }

    /**
     * Pay salaries of an approved sheet by one method.
     *
     * @param  array<int,mixed>  $amounts  salary item id => amount
     */
    public function pay(Sheet $sheet, int $methodId, array $amounts, ?string $reference, string $token, User $by): Payment
    {
        try {
            return DB::transaction(function () use ($sheet, $methodId, $amounts, $reference, $token, $by) {
                $s = $this->locked($sheet, ['approved'], 'Salary is paid from an approved sheet only.');
                ! DB::table('salary_payments')->where('token', $token)->exists() || Money::fail('payment', 'This payment has already been saved.');
                $method = DB::table('payment_methods as m')->join('cash_accounts as c', 'c.id', '=', 'm.cash_account_id')->where('m.id', $methodId)->where('m.is_active', true)
                    ->where('c.is_active', true)->first(['m.id', 'm.name', 'm.reference', 'c.account_id']) ?? Money::fail('method', 'Choose an active payment method.');
                $method->reference === 'none' || trim((string) $reference) !== '' || Money::fail('reference', "{$method->name} needs the " . ($method->reference === 'cheque_number' ? 'cheque number' : 'transaction ID') . '.');

                $amounts = array_filter(array_map(fn ($a) => Money::paisa($a), $amounts));
                $amounts || Money::fail('payment', 'Choose whom to pay.');
                $items = DB::table('salary_items as i')->join('employees as e', 'e.id', '=', 'i.employee_id')->where('i.salary_sheet_id', $s->id)->whereIn('i.id', array_keys($amounts))
                    ->lockForUpdate()->get(['i.id', 'i.employee_id', 'i.net', 'i.paid', 'e.name_en']);
                $items->count() === count($amounts) || Money::fail('payment', 'Some of these are not on this sheet.');

                foreach ($items as $i) {
                    $left = Money::paisa($i->net) - Money::paisa($i->paid);
                    $amounts[$i->id] > 0 && $amounts[$i->id] <= $left || Money::fail('payment', "{$i->name_en} is owed " . Money::taka($left) . '.');
                }

                $total = array_sum($amounts);
                $today = now('Asia/Dhaka')->toDateString();
                $payment = Payment::create(['salary_sheet_id' => $s->id, 'payment_method_id' => $method->id, 'reference' => $reference ?: null, 'token' => $token, 'date' => $today,
                    'total' => Money::taka($total), 'paid_by' => $by->id]);
                $lines = [];

                foreach ($items as $i) {
                    DB::table('salary_payment_items')->insert(['salary_payment_id' => $payment->id, 'salary_item_id' => $i->id, 'amount' => Money::taka($amounts[$i->id])]);
                    DB::table('salary_items')->where('id', $i->id)->update(['paid' => Money::taka(Money::paisa($i->paid) + $amounts[$i->id]), 'updated_at' => now()]);
                    $lines[] = ['account' => 'salary_payable', 'debit' => Money::taka($amounts[$i->id]), 'employee_id' => $i->employee_id];
                }

                $lines[] = ['account' => (int) $method->account_id, 'credit' => Money::taka($total), 'narration' => $reference];
                $entry = $this->posting->record(['type' => 'salary', 'date' => $today, 'narration' => "{$s->title} paid by {$method->name}: {$items->count()} person(s)",
                    'source' => $payment, 'key' => "salary-pay:{$payment->id}", 'lines' => $lines], $by);
                $payment->update(['journal_entry_id' => $entry->id]);
                $this->note($s, 'pay.paid', $by, ['voucher' => $entry->voucher_no, 'total' => $payment->total, 'method' => $method->name, 'people' => $items->count()]);

                return $payment;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            Money::fail('payment', 'This payment has already been saved.');
        }
    }

    public function reversePayment(Payment $payment, string $reason, User $by): void
    {
        $by->canDo('payroll.approve') || abort(403);
        trim($reason) !== '' || Money::fail('reason', 'Give the reason.');

        DB::transaction(function () use ($payment, $reason, $by) {
            $s = Sheet::lockForUpdate()->findOrFail($payment->salary_sheet_id);
            $p = Payment::lockForUpdate()->findOrFail($payment->id);
            $p->reversed_at === null || Money::fail('payment', 'This payment has already been reversed.');
            $this->posting->reverse(JournalEntry::findOrFail($p->journal_entry_id), $by, "Salary payment reversed: {$reason}");

            foreach (DB::table('salary_payment_items')->where('salary_payment_id', $p->id)->get() as $row) {
                $paid = Money::paisa(DB::table('salary_items')->where('id', $row->salary_item_id)->lockForUpdate()->value('paid'));
                DB::table('salary_items')->where('id', $row->salary_item_id)->update(['paid' => Money::taka(max(0, $paid - Money::paisa($row->amount))), 'updated_at' => now()]);
            }

            $p->update(['reversed_at' => now(), 'reverse_reason' => $reason]);
            $this->note($s, 'pay.payment_undone', $by, ['total' => $p->total, 'reason' => $reason]);
        });
    }
}
