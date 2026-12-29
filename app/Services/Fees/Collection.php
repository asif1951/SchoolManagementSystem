<?php

namespace App\Services\Fees;

use App\Models\Accounts\FiscalYear;
use App\Models\AuditLog;
use App\Models\Fees\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\Posting;
use App\Services\Accounts\VoucherNumbers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Collecting money at the counter. quote() works out, under the fee rules, what the chosen dues cost today and how a
 * payment is shared among them; collect() does the same under locks, takes the money, posts it and makes the receipt.
 * The screen asks quote() for every figure it shows, so there is one set of rules.
 *
 * Choice: ['dues' => [ids], 'amount' => ?, 'amounts' => [due id => ?], 'discount' => ?, 'discount_reason', 'waive' => [ids],
 *          'waive_reason', 'advance' => ?]
 */
class Collection
{
    public function __construct(private Rules $rules, private Accounts $accounts, private Amounts $amounts, private Posting $posting, private VoucherNumbers $numbers, private Receipts $receipts)
    {
    }

    public static function mayDiscount(User $user, array $rules): bool
    {
        $roles = $rules['discount']['roles'] ?? [];

        return $rules['discount']['allow'] && $user->canDo('fees.discount') && (! $roles || $user->role === User::ROLE_ADMIN || in_array($user->role, $roles, true));
    }

    public function quote(Student $student, array $choice, User $by, bool $lock = false, ?string $lateOn = null): array
    {
        $on = now('Asia/Dhaka')->toDateString();
        $profile = Accounts::profile($student);
        $class = $student->schoolClass;
        $rules = $this->rules->for($class?->class_name);
        $open = $this->accounts->open($profile, $lateOn ?? $on, $lock);   // an online payment owes the late fee of the day it was begun
        $held = $this->accounts->advance($profile, $lock);
        $errors = [];
        $warnings = [];

        $wanted = array_map('intval', $choice['dues'] ?? []);
        $chosen = $open->whereIn('id', $wanted)->values();
        count($wanted) === $chosen->count() || $errors[] = 'Some of the chosen dues are no longer open. Choose again.';
        $order = $rules['partial']['order'];
        $order === 'priority' && $chosen = $chosen->sortBy([['sort_order', 'asc'], ['period_start', 'asc'], ['id', 'asc']])->values();

        // ---- late fee waivers -----------------------------------------------------------------------------------
        $waive = array_map('intval', $choice['waive'] ?? []);
        $rows = [];

        foreach ($chosen as $d) {
            $r = ['id' => $d->id, 'open' => $d->open, 'late' => $d->late, 'waived' => 0, 'discount' => 0, 'pay' => 0, 'late_pay' => 0, 'frozen' => 0, 'due' => $d,
                'rules' => $this->rules->for($d->class_name, (int) $d->fee_head_id)];

            if ($d->late > 0 && in_array($d->id, $waive, true)) {
                $by->canDo('fees.waive_late') || $errors[] = 'You may not waive late fees.';
                $r['rules']['late']['can_waive'] || $errors[] = "The late fee of {$d->head} cannot be waived.";
                $r['waived'] = $d->late;
                $r['late'] = 0;
            }

            $rows[] = $r;
        }

        array_sum(array_column($rows, 'waived')) === 0 || trim((string) ($choice['waive_reason'] ?? '')) !== '' || $errors[] = 'Give the reason for waiving the late fee.';

        // ---- discount ---------------------------------------------------------------------------------------------
        $may = self::mayDiscount($by, $rules);
        $caps = array_map(function ($r) {
            $rule = $r['rules']['discount'];
            $cap = ! $rule['allow'] ? 0 : ($rule['max_type'] === 'percent' ? (int) floor($r['open'] * (float) $rule['max_value'] / 100) : Money::paisa($rule['max_value']));

            return max(0, min($r['open'], $cap));
        }, $rows);
        $overall = $rules['discount']['max_type'] === 'percent' ? (int) floor(array_sum(array_column($rows, 'open')) * (float) $rules['discount']['max_value'] / 100) : Money::paisa($rules['discount']['max_value']);
        $maxDiscount = $may ? max(0, min($overall, array_sum($caps))) : 0;
        $discount = max(0, Money::paisa($choice['discount'] ?? 0));

        if ($discount > 0) {
            if (! $may) {
                $errors[] = 'A discount is not allowed here.';
            } elseif ($discount > $maxDiscount) {
                $errors[] = 'The discount may be at most ' . Money::taka($maxDiscount) . '.';
            } elseif ($rules['discount']['reason_required'] && trim((string) ($choice['discount_reason'] ?? '')) === '') {
                $errors[] = 'Give the reason for the discount.';
            }

            $left = min($discount, $maxDiscount);

            foreach ($rows as $i => &$r) {
                $r['discount'] = min($left, $caps[$i]);
                $left -= $r['discount'];
            }
            unset($r);
        }

        // ---- sharing the money ------------------------------------------------------------------------------------
        $need = array_sum(array_map(fn ($r) => $r['open'] - $r['discount'] + $r['late'], $rows));
        $lateFirst = (bool) $rules['partial']['late_first'];

        if ($order === 'manual') {
            $typed = $choice['amounts'] ?? [];
            $shares = array_map(fn ($r) => isset($typed[$r['id']]) && $typed[$r['id']] !== '' ? max(0, Money::paisa($typed[$r['id']])) : $r['open'] - $r['discount'] + $r['late'], $rows);

            foreach ($rows as $i => $r) {
                $shares[$i] <= $r['open'] - $r['discount'] + $r['late'] || $errors[] = "More than is due was entered for {$r['due']->head}, {$r['due']->period_label}.";
                $shares[$i] = min($shares[$i], $r['open'] - $r['discount'] + $r['late']);
            }

            $amount = array_sum($shares);

            foreach ($rows as $i => &$r) {
                $principal = $r['open'] - $r['discount'];
                $r['late_pay'] = $lateFirst ? min($shares[$i], $r['late']) : max(0, $shares[$i] - $principal);
                $r['pay'] = $shares[$i] - $r['late_pay'];
            }
            unset($r);
        } else {
            $typed = $choice['amount'] ?? null;
            $amount = $typed === null || $typed === '' ? $need : max(0, Money::paisa($typed));
            $amount <= $need || $errors[] = 'That is more than the chosen dues. Enter anything extra as an advance.';
            $left = min($amount, $need);

            if ($lateFirst) {
                foreach ($rows as &$r) {
                    $r['late_pay'] = min($left, $r['late']);
                    $left -= $r['late_pay'];
                }
                unset($r);
            }

            foreach ($rows as &$r) {
                $r['pay'] = min($left, $r['open'] - $r['discount']);
                $left -= $r['pay'];

                if (! $lateFirst) {
                    $r['late_pay'] = min($left, $r['late']);
                    $left -= $r['late_pay'];
                }
            }
            unset($r);
        }

        // ---- partial payment --------------------------------------------------------------------------------------
        $partial = $amount < $need;

        foreach ($rows as &$r) {
            $principalLeft = $r['open'] - $r['discount'] - $r['pay'];
            // a late fee left over after the fee itself is cleared stays owed
            $r['frozen'] = $principalLeft === 0 ? $r['late'] - $r['late_pay'] : 0;
            $r['after'] = $principalLeft + ($principalLeft === 0 ? $r['frozen'] : $r['late'] - $r['late_pay']);
            $got = $r['pay'] + $r['late_pay'];

            if ($got > 0 && $r['after'] > 0 && ! $r['rules']['partial']['allow']) {
                $errors[] = "{$r['due']->head}, {$r['due']->period_label} must be paid in full.";
            }
        }
        unset($r);

        $minimum = 0;

        if ($rows) {
            $minimum = match ($rules['partial']['min_type']) {
                'fixed' => min($need, Money::paisa($rules['partial']['min_value'])),
                'percent' => (int) ceil($need * (float) $rules['partial']['min_value'] / 100),
                default => 0,
            };

            if ($partial) {
                $rules['partial']['allow'] || $errors[] = 'Part payment is not allowed.';
                $amount >= $minimum || $errors[] = 'The payment must be at least ' . Money::taka($minimum) . '.';
                $amount > 0 || $errors[] = 'Enter the amount received.';
            }
        }

        // ---- a later month while earlier ones stay due ------------------------------------------------------------
        $after = collect($rows)->keyBy('id');
        $latest = collect($rows)->filter(fn ($r) => $r['due']->frequency === 'monthly' && $r['pay'] + $r['discount'] > 0)->max(fn ($r) => $r['due']->period_start);

        if ($latest && $rules['general']['later_month'] !== 'allow') {
            $earlier = $open->first(fn ($d) => $d->frequency === 'monthly' && $d->period_start < $latest && ($after[$d->id]['after'] ?? $d->open + $d->late) > 0);

            if ($earlier) {
                $message = "{$earlier->head} of {$earlier->period_label} is still due.";
                $rules['general']['later_month'] === 'block' ? $errors[] = "{$message} Earlier months are paid first." : $warnings[] = $message;
            }
        }

        // ---- advance ----------------------------------------------------------------------------------------------
        $advance = max(0, Money::paisa($choice['advance'] ?? 0));
        $monthly = $class ? $this->amounts->monthly($student, $class) : 0;
        $limit = $rules['advance']['allow'] ? max(0, $monthly * (int) $rules['advance']['max_months'] - $held) : 0;

        if ($advance > 0) {
            $unpaid = $open->contains(fn ($d) => ($after[$d->id]['after'] ?? $d->open + $d->late) > 0);

            if (! $rules['advance']['allow']) {
                $errors[] = 'Advance payment is not allowed.';
            } elseif ($unpaid) {
                $errors[] = 'An advance is taken only when nothing else stays due.';
            } elseif ($advance > $limit) {
                $errors[] = 'The advance may be at most ' . Money::taka($limit) . " ({$rules['advance']['max_months']} months, less what is already held).";
            }
        }

        $sum = fn (string $k) => array_sum(array_column($rows, $k));

        return ['rows' => $rows, 'errors' => array_values(array_unique($errors)), 'warnings' => $warnings, 'order' => $order, 'held' => $held,
            'totals' => ['open' => $sum('open'), 'late' => $sum('late'), 'waived' => $sum('waived'), 'discount' => $sum('discount'), 'need' => $need, 'pay' => $sum('pay'),
                'late_pay' => $sum('late_pay'), 'advance' => $advance, 'to_collect' => $sum('pay') + $sum('late_pay') + $advance,
                'remaining' => $open->sum(fn ($d) => $after[$d->id]['after'] ?? $d->open + $d->late), 'previous' => $open->sum(fn ($d) => $d->open + $d->late)],
            'limits' => ['minimum' => $minimum, 'discount' => $maxDiscount, 'advance' => $limit, 'may_discount' => $may,
                'may_waive' => $by->canDo('fees.waive_late'), 'partial' => (bool) $rules['partial']['allow'], 'may_advance' => (bool) $rules['advance']['allow']]];
    }

    /**
     * @param  array<int,array{method:int, amount:mixed, reference:?string}>  $payments
     */
    public function collect(Student $student, array $choice, array $payments, string $token, User $by, bool $confirmed = false, ?string $note = null, ?string $lateOn = null): Receipt
    {
        try {
            return DB::transaction(function () use ($student, $choice, $payments, $token, $by, $confirmed, $note, $lateOn) {
                // one collection at a time for a student
                $student = Student::query()->lockForUpdate()->findOrFail($student->id);
                ! DB::table('fee_receipts')->where('token', $token)->exists() || Money::fail('collect', 'This payment has already been saved.');
                $q = $this->quote($student, $choice, $by, lock: true, lateOn: $lateOn);
                $q['errors'] === [] || Money::fail('collect', $q['errors'][0]);
                $q['warnings'] === [] || $confirmed || Money::fail('collect', $q['warnings'][0] . ' Confirm to collect anyway.');

                $t = $q['totals'];
                $needed = $t['to_collect'];
                $needed > 0 || $t['discount'] > 0 || $t['waived'] > 0 || Money::fail('collect', 'There is nothing to record. Choose dues or enter an advance.');
                [$kept, $tendered, $change] = $this->money($payments, $needed);

                $on = now('Asia/Dhaka')->toDateString();
                $profile = Accounts::profile($student);
                $receipt = Receipt::create(['receipt_no' => 'tmp-' . Str::random(20), 'token' => $token, 'verify_code' => Str::random(32), 'student_id' => $student->id, 'profile_id' => $profile,
                    'date' => $on, 'fee_paid' => Money::taka($t['pay']), 'late_paid' => Money::taka($t['late_pay']), 'late_waived' => Money::taka($t['waived']), 'discount' => Money::taka($t['discount']),
                    'advance_in' => Money::taka($t['advance']), 'total' => Money::taka($needed), 'tendered' => Money::taka($tendered), 'change_given' => Money::taka($change),
                    'discount_reason' => $t['discount'] ? trim((string) ($choice['discount_reason'] ?? '')) : null, 'waive_reason' => $t['waived'] ? trim((string) $choice['waive_reason']) : null,
                    'note' => $note, 'collected_by' => $by->id, 'snapshot' => []]);

                $lines = [];
                $receivable = [];
                $discounts = [];

                foreach ($kept as $p) {
                    $lines[$p['account']] = ['account' => $p['account'], 'paisa' => ($lines[$p['account']]['paisa'] ?? 0) + $p['paisa']];
                }

                $lines = array_values(array_map(fn ($l) => ['account' => $l['account'], 'debit' => Money::taka($l['paisa'])], array_filter($lines, fn ($l) => $l['paisa'] > 0)));

                foreach ($q['rows'] as $r) {
                    if ($r['pay'] + $r['late_pay'] + $r['discount'] + $r['waived'] === 0) {
                        continue;
                    }

                    $d = $r['due'];
                    DB::table('fee_receipt_items')->insert(['fee_receipt_id' => $receipt->id, 'fee_due_id' => $d->id, 'kind' => 'fee', 'label' => $d->head, 'period_label' => $d->period_label,
                        'paid' => Money::taka($r['pay']), 'discount' => Money::taka($r['discount']), 'late_paid' => Money::taka($r['late_pay']), 'late_waived' => Money::taka($r['waived']),
                        'frozen_before' => $d->late_frozen]);
                    // while the fee itself is still open the late fee is worked out afresh each time
                    $frozen = $r['open'] - $r['discount'] - $r['pay'] === 0 ? $r['frozen'] : 0;
                    DB::table('fee_dues')->where('id', $d->id)->update(['paid' => Money::taka(Money::paisa($d->paid) + $r['pay']), 'discount' => Money::taka(Money::paisa($d->discount) + $r['discount']),
                        'late_paid' => Money::taka(Money::paisa($d->late_paid) + $r['late_pay']), 'late_waived' => Money::taka(Money::paisa($d->late_waived) + $r['waived']),
                        'late_frozen' => Money::taka($frozen), 'updated_at' => now()]);

                    $receivable[$d->student_id] = ($receivable[$d->student_id] ?? 0) + $r['pay'] + $r['discount'];
                    $r['discount'] > 0 && $discounts[$d->student_id] = ($discounts[$d->student_id] ?? 0) + $r['discount'];
                }

                foreach ($discounts as $id => $paisa) {
                    $lines[] = ['account' => 'discount_expense', 'debit' => Money::taka($paisa), 'student_id' => $id];
                }

                foreach (array_filter($receivable) as $id => $paisa) {
                    $lines[] = ['account' => 'student_receivable', 'credit' => Money::taka($paisa), 'student_id' => $id];
                }

                $t['late_pay'] > 0 && $lines[] = ['account' => 'late_fee_income', 'credit' => Money::taka($t['late_pay']), 'student_id' => $student->id];

                if ($t['advance'] > 0) {
                    $lines[] = ['account' => 'student_advance', 'credit' => Money::taka($t['advance']), 'student_id' => $student->id];
                    DB::table('fee_receipt_items')->insert(['fee_receipt_id' => $receipt->id, 'kind' => 'advance', 'label' => 'Advance payment', 'paid' => Money::taka($t['advance'])]);
                    DB::table('fee_advances')->insert(['profile_id' => $profile, 'student_id' => $student->id, 'amount' => Money::taka($t['advance']), 'kind' => 'received',
                        'fee_receipt_id' => $receipt->id, 'date' => $on, 'created_at' => now(), 'updated_at' => now()]);
                }

                foreach ($kept as $p) {
                    DB::table('fee_receipt_payments')->insert(['fee_receipt_id' => $receipt->id, 'payment_method_id' => $p['method'], 'account_id' => $p['account'],
                        'amount' => Money::taka($p['paisa']), 'reference' => $p['reference']]);
                }

                // a receipt that only waives a late fee moves no money, so it has nothing to post
                $entry = $lines ? $this->posting->record(['type' => 'fee', 'date' => $on, 'narration' => "Fee collection from {$student->student_name} ({$student->student_id})",
                    'source' => $receipt, 'key' => "receipt:{$receipt->id}", 'lines' => $lines], $by) : null;
                $year = $entry?->fiscalYear ?? FiscalYear::where('starts_on', '<=', $on)->where('ends_on', '>=', $on)->whereNull('closed_at')->first()
                    ?? Money::fail('collect', "There is no open fiscal year for {$on}.");

                $receipt->forceFill(['journal_entry_id' => $entry?->id, 'receipt_no' => $this->receipts->number($year),
                    'snapshot' => $this->receipts->snapshot($student, $by, $t['previous'], $t['remaining'], $this->accounts->advance($profile), $this->accounts->open($profile, $on))])->save();

                AuditLog::record($receipt, 'fee.collected', array_filter(['receipt_no' => $receipt->receipt_no, 'total' => $receipt->total, 'discount' => $t['discount'] ? $receipt->discount : null,
                    'discount_reason' => $receipt->discount_reason, 'late_waived' => $t['waived'] ? $receipt->late_waived : null, 'waive_reason' => $receipt->waive_reason]), $by->id);

                return $receipt;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            Money::fail('collect', 'This payment has already been saved.');
        }
    }

    /**
     * Check the money offered against what is needed. Change is given from cash only.
     *
     * @return array{0:array<int,array{method:int, account:int, paisa:int, reference:?string}>, 1:int, 2:int}  kept, tendered, change
     */
    private function money(array $payments, int $needed): array
    {
        $payments = array_values(array_filter($payments, fn ($p) => Money::paisa($p['amount'] ?? 0) > 0));
        $methods = DB::table('payment_methods as m')->join('cash_accounts as c', 'c.id', '=', 'm.cash_account_id')
            ->where('m.is_active', true)->where('c.is_active', true)->whereIn('m.id', array_column($payments, 'method'))
            ->get(['m.id', 'm.name', 'm.kind', 'm.reference', 'c.account_id'])->keyBy('id');
        $out = [];

        foreach ($payments as $p) {
            $m = $methods->get((int) $p['method']) ?? Money::fail('payments', 'Choose an active payment method.');
            $reference = trim((string) ($p['reference'] ?? ''));
            $m->reference === 'none' || $reference !== '' || Money::fail('payments', "{$m->name} needs the " . ($m->reference === 'cheque_number' ? 'cheque number' : 'transaction ID') . '.');
            $out[] = ['method' => (int) $m->id, 'account' => (int) $m->account_id, 'paisa' => Money::paisa($p['amount']), 'reference' => $reference ?: null, 'cash' => $m->kind === 'cash'];
        }

        $tendered = array_sum(array_column($out, 'paisa'));
        $tendered >= $needed || Money::fail('payments', 'The payment is ' . Money::taka($needed - $tendered) . ' short.');
        $change = $tendered - $needed;
        $change <= array_sum(array_column(array_filter($out, fn ($p) => $p['cash']), 'paisa')) || Money::fail('payments', 'Change can only be given from cash. Reduce the other amounts.');
        $left = $change;

        foreach ($out as &$p) {
            if ($p['cash'] && $left > 0) {
                $back = min($left, $p['paisa']);
                $p['paisa'] -= $back;
                $left -= $back;
            }
        }
        unset($p);

        return [array_values(array_filter($out, fn ($p) => $p['paisa'] > 0)), $tendered, $change];
    }
}
