<?php

namespace App\Services\Payroll;

use App\Services\Accounts\Settings;
use App\Services\Fees\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each person earns in a month: basic and allowances, less unpaid leave, the structure's deductions and the
 * installments of advances and loans. The government (MPO) portion is carried along for information only.
 */
class Calculator
{
    public const SETTINGS = ['leave_base' => 'basic', 'leave_divisor' => '30'];

    public static function settings(): array
    {
        return array_replace(self::SETTINGS, Settings::get('payroll') ?? []);
    }

    /** people with a salary structure who were employed some part of the month */
    public function eligible(string $month): Collection
    {
        $start = "{$month}-01";
        $end = CarbonImmutable::parse($start)->endOfMonth()->toDateString();

        return DB::table('salary_structures as s')->join('employees as e', 'e.id', '=', 's.employee_id')->where('s.is_active', true)
            ->where(fn ($q) => $q->whereNull('e.joining_date')->orWhere('e.joining_date', '<=', $end))
            ->where(fn ($q) => $q->where('e.status', 'active')->orWhere('e.left_on', '>=', $start))
            ->orderBy('e.kind', 'desc')->orderBy('e.name_en')->orderBy('e.id')->get(['s.id as structure_id', 's.basic', 's.mpo_amount', 'e.id as employee_id', 'e.name_en']);
    }

    /**
     * The salary lines of these people for a month.
     *
     * @param  Collection  $people  rows of eligible()
     * @param  int  $sheetId  the sheet being calculated: its own planned installments do not count against it
     * @return array<int,array<string,mixed>>  employee id => the columns of a salary item (amounts as text), plus `short`
     */
    public function items(string $month, Collection $people, int $sheetId = 0): array
    {
        if ($people->isEmpty()) {
            return [];
        }

        $ids = $people->pluck('employee_id');
        $lines = DB::table('salary_structure_lines as l')->join('salary_heads as h', 'h.id', '=', 'l.salary_head_id')->whereIn('l.salary_structure_id', $people->pluck('structure_id'))
            ->where('h.is_active', true)->orderBy('h.sort_order')->orderBy('h.id')->get(['l.salary_structure_id', 'l.amount', 'h.id as head', 'h.name_en', 'h.name_bn', 'h.type', 'h.account_id'])->groupBy('salary_structure_id');
        $end = CarbonImmutable::parse("{$month}-01")->endOfMonth()->toDateString();
        // approved leave of unpaid types, the days that fall in the month
        $unpaid = DB::table('employee_leave_days as d')->join('employee_leaves as l', 'l.id', '=', 'd.leave_id')->join('leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->whereIn('l.employee_id', $ids)->where('l.status', 'approved')->where('t.is_paid', false)->whereBetween('d.date', ["{$month}-01", $end])
            ->groupBy('l.employee_id')->selectRaw('l.employee_id, SUM(d.days) AS days')->pluck('days', 'employee_id');
        $loans = $this->loans($ids->all(), $month, $sheetId);
        $set = self::settings();
        $divisor = $set['leave_divisor'] === 'month' ? (int) substr($end, 8, 2) : 30;
        $out = [];

        foreach ($people as $p) {
            $mine = $lines->get($p->structure_id, collect());
            $row = fn ($l) => ['head' => $l->head, 'name' => $l->name_en, 'name_bn' => $l->name_bn, 'account' => $l->account_id, 'amount' => Money::taka(Money::paisa($l->amount))];
            $allow = $mine->where('type', 'allowance')->values();
            $deduct = $mine->where('type', 'deduction')->values();
            $basic = Money::paisa($p->basic);
            $allowances = $allow->sum(fn ($l) => Money::paisa($l->amount));
            $days = (float) ($unpaid[$p->employee_id] ?? 0);
            $base = $set['leave_base'] === 'gross' ? $basic + $allowances : $basic;
            $leave = min($basic + $allowances, (int) round($base * $days / $divisor));
            $deductions = $deduct->sum(fn ($l) => Money::paisa($l->amount));
            $left = $basic + $allowances - $leave - $deductions;
            $short = $left < 0;                                          // the fixed deductions are more than was earned
            $advance = 0;
            $taken = [];

            foreach ($loans->get($p->employee_id, []) as $loan) {
                $take = min(Money::paisa($loan->installment), $loan->available, max(0, $left - $advance));

                if ($take > 0) {
                    $advance += $take;
                    $taken[] = ['loan' => $loan->id, 'type' => $loan->type, 'amount' => Money::taka($take)];
                }
            }

            $out[$p->employee_id] = ['employee_id' => $p->employee_id, 'name' => $p->name_en, 'short' => $short,
                'basic' => Money::taka($basic), 'allowances' => Money::taka($allowances), 'unpaid_days' => number_format($days, 1, '.', ''), 'leave_deduction' => Money::taka($leave),
                'deductions' => Money::taka($deductions), 'advance_deduction' => Money::taka($advance), 'net' => Money::taka(max(0, $left - $advance)), 'mpo_amount' => Money::taka(Money::paisa($p->mpo_amount)),
                'detail' => ['allowances' => $allow->map($row)->all(), 'deductions' => $deduct->map($row)->all(), 'loans' => $taken]];
        }

        return $out;
    }

    /**
     * Advances and loans that fall due in the month, per person, with what may still be taken: the balance less the
     * installments already planned on other sheets waiting for approval.
     */
    private function loans(array $employeeIds, string $month, int $sheetId): Collection
    {
        $loans = DB::table('staff_loans')->whereIn('employee_id', $employeeIds)->where('status', 'approved')->where('starts_month', '<=', $month)->orderBy('id')->get();

        if ($loans->isEmpty()) {
            return collect();
        }

        $repaid = DB::table('staff_loan_repayments')->whereIn('staff_loan_id', $loans->pluck('id'))->groupBy('staff_loan_id')->selectRaw('staff_loan_id, SUM(amount) AS a')->pluck('a', 'staff_loan_id');
        $planned = [];

        foreach (DB::table('salary_items as i')->join('salary_sheets as s', 's.id', '=', 'i.salary_sheet_id')->whereIn('s.status', ['draft', 'pending', 'rejected'])->where('s.id', '!=', $sheetId)
            ->whereIn('i.employee_id', $employeeIds)->where('i.advance_deduction', '>', 0)->pluck('i.detail') as $detail) {
            foreach (json_decode($detail, true)['loans'] ?? [] as $l) {
                $planned[$l['loan']] = ($planned[$l['loan']] ?? 0) + Money::paisa($l['amount']);
            }
        }

        return $loans->map(function ($l) use ($repaid, $planned) {
            $l->available = max(0, Money::paisa($l->amount) - Money::paisa($repaid[$l->id] ?? 0) - ($planned[$l->id] ?? 0));

            return $l;
        })->where('available', '>', 0)->groupBy('employee_id');
    }
}
