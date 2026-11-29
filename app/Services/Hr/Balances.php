<?php

namespace App\Services\Hr;

use App\Models\Hr\Employee;
use App\Models\Hr\LeaveType;
use App\Services\AcademicCalendar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Leave balances. A row per person, type and year keeps what the person is entitled to; used days come from the approved
 * leaves and what was carried forward from the year before, so neither can go out of step with the applications.
 * Rows are made at the start of a year (command hr:leave-balances) and, in any case, the first time they are needed.
 */
class Balances
{
    private function year(): int
    {
        return (int) substr(AcademicCalendar::today(), 0, 4);
    }

    /**
     * Make the missing rows of a year for current people; from this year on the entitlement follows the leave type, while
     * earlier years stay as they were.
     *
     * @param  Collection<int,Employee>|null  $people  everyone current when not given
     */
    public function ensure(int $year, ?Collection $people = null): int
    {
        $people ??= Employee::where('status', 'active')->get(['id', 'kind', 'gender', 'joining_date']);
        $types = LeaveType::where('is_active', true)->get();
        $have = DB::table('leave_balances')->where('year', $year)->whereIn('employee_id', $people->pluck('id'))->get(['employee_id', 'leave_type_id'])
            ->mapWithKeys(fn ($r) => ["{$r->employee_id}-{$r->leave_type_id}" => true]);
        $now = now();
        $rows = [];

        foreach ($people as $p) {
            if (! $p->joining_date || (int) $p->joining_date->format('Y') > $year) {
                continue;
            }

            foreach ($types as $t) {
                if (! isset($have["{$p->id}-{$t->id}"]) && $t->fits($p)) {
                    $rows[] = ['employee_id' => $p->id, 'leave_type_id' => $t->id, 'year' => $year, 'entitled' => $t->days_per_year, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('leave_balances')->insertOrIgnore($chunk);
        }

        if ($year >= $this->year()) {
            foreach ($types as $t) {
                DB::table('leave_balances')->where('year', $year)->where('leave_type_id', $t->id)->whereIn('employee_id', $people->pluck('id'))->update(['entitled' => $t->days_per_year]);
            }
        }

        return count($rows);
    }

    /** days of leaves in a status, summed by person, type and year: "employee-type" => [year => days] */
    private function taken(array $employeeIds, string $status, ?int $exceptLeave = null): array
    {
        $out = [];
        $rows = DB::table('employee_leave_days as d')->join('employee_leaves as l', 'l.id', '=', 'd.leave_id')->whereIn('l.employee_id', $employeeIds)->where('l.status', $status)
            ->when($exceptLeave, fn ($q) => $q->where('l.id', '!=', $exceptLeave))
            ->groupBy('l.employee_id', 'l.leave_type_id', DB::raw('YEAR(d.date)'))->get([DB::raw('l.employee_id, l.leave_type_id, YEAR(d.date) AS y, SUM(d.days) AS n')]);

        foreach ($rows as $r) {
            $out["{$r->employee_id}-{$r->leave_type_id}"][(int) $r->y] = (float) $r->n;
        }

        return $out;
    }

    /**
     * The balances of a year. entitled and remaining are null for a type without a limit.
     *
     * @return array<int,array<int,array{entitled:?float, carried:float, used:float, pending:float, remaining:?float}>> employee id => type id => figures
     */
    public function of(array $employeeIds, int $year, ?int $exceptLeave = null): array
    {
        $carry = LeaveType::pluck('carry_forward', 'id');
        $used = $this->taken($employeeIds, 'approved', $exceptLeave);
        $pending = $this->taken($employeeIds, 'pending', $exceptLeave);
        $out = [];
        $chains = DB::table('leave_balances')->whereIn('employee_id', $employeeIds)->where('year', '<=', $year)->orderBy('year')->get()->groupBy(fn ($r) => "{$r->employee_id}-{$r->leave_type_id}");

        foreach ($chains as $key => $rows) {
            $left = 0.0;
            $previous = null;

            foreach ($rows as $r) {
                // carried forward only from the year directly before
                $carried = $carry[$r->leave_type_id] && $previous === $r->year - 1 ? $left : 0.0;
                $spent = $used[$key][$r->year] ?? 0.0;
                $remaining = $r->entitled === null ? null : (float) $r->entitled + $carried - $spent;
                $left = max(0.0, (float) $remaining);
                $previous = $r->year;

                if ($r->year === $year) {
                    $out[$r->employee_id][$r->leave_type_id] = ['entitled' => $r->entitled === null ? null : (float) $r->entitled, 'carried' => $carried, 'used' => $spent,
                        'pending' => $pending[$key][$year] ?? 0.0, 'remaining' => $remaining];
                }
            }
        }

        return $out;
    }
}
