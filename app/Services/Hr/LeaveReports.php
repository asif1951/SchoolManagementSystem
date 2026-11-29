<?php

namespace App\Services\Hr;

use App\Models\Hr\Employee;
use App\Models\Hr\Leave;
use App\Models\Hr\LeaveType;
use App\Services\AcademicCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The leave reports, each as one table the screen and the print page both show. */
class LeaveReports
{
    public const TYPES = ['history' => 'Individual leave history', 'period' => 'Monthly / yearly leave report', 'balance' => 'Leave balance report', 'today' => 'On leave today'];

    public function __construct(private Balances $balances, private Leaves $leaves)
    {
    }

    /**
     * @param  array{year:int, month:?int, kind:?string, employee:?int}  $f
     * @return array{title:string, note:string, columns:array<int,string>, rows:array<int,array>, left:array<int,int>}|null  null = choose a person first
     */
    public function build(string $type, array $f): ?array
    {
        $table = fn (string $note, array $columns, $rows, array $left = [0]) => ['title' => self::TYPES[$type], 'note' => $note, 'columns' => $columns, 'rows' => collect($rows)->values()->all(), 'left' => $left];
        $n = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
        $who = fn (?string $k) => $k === 'teacher' ? 'Teachers' : ($k === 'staff' ? 'Staff' : 'Teachers and staff');

        if ($type === 'history') {
            $e = $f['employee'] ? Employee::find($f['employee']) : null;

            if (! $e) {
                return null;
            }

            $rows = Leave::with('type')->where('employee_id', $e->id)->where('starts_on', '<=', "{$f['year']}-12-31")->where('ends_on', '>=', "{$f['year']}-01-01")->orderBy('starts_on')->get()
                ->map(fn (Leave $l) => [$l->type->name_en, $l->starts_on->toDateString(), $l->ends_on->toDateString(), $n($l->days), ucfirst($l->status), $l->approver ?? '', $l->reason, $l->remarks ?? '']);

            return $table("{$e->name_en} ({$e->uid}) · {$f['year']}", ['Leave type', 'From', 'To', 'Days', 'Status', 'Decided by', 'Reason', 'Remarks'], $rows, [0, 5, 6, 7]);
        }

        if ($type === 'today') {
            $rows = collect($this->leaves->today())->map(fn ($r) => [$r['name'], ucfirst($r['kind']), $r['designation'], $r['type'] . ($r['half'] ? ' (half day)' : ''), $r['until'], $r['substitute'] ?? '']);

            return $table(AcademicCalendar::today(), ['Name', 'Section', 'Designation', 'Leave type', 'Until', 'Substitute'], $rows, [0, 2, 3, 5]);
        }

        if ($type === 'period') {
            $from = Carbon::create($f['year'], $f['month'] ?: 1, 1);
            $to = $f['month'] ? $from->copy()->endOfMonth() : Carbon::create($f['year'], 12, 31);
            $rows = DB::table('employee_leave_days as d')->join('employee_leaves as l', 'l.id', '=', 'd.leave_id')->join('employees as e', 'e.id', '=', 'l.employee_id')
                ->join('leave_types as t', 't.id', '=', 'l.leave_type_id')->leftJoin('hr_options as o', 'o.id', '=', 'e.designation_id')
                ->where('l.status', 'approved')->whereBetween('d.date', [$from->toDateString(), $to->toDateString()])->when($f['kind'], fn ($q, $k) => $q->where('e.kind', $k))
                ->groupBy('e.id', 'e.name_en', 'o.name', 't.id', 't.name_en', 't.is_paid')->orderBy('e.name_en')->orderBy('t.name_en')
                ->get([DB::raw('e.name_en, o.name AS designation, t.name_en AS type, t.is_paid, SUM(d.days) AS days, MIN(d.date) AS first, MAX(d.date) AS last')]);
            $total = $rows->sum('days');
            $unpaid = $rows->where('is_paid', 0)->sum('days');

            return $table(($f['month'] ? $from->format('F Y') : (string) $f['year']) . ' · ' . $who($f['kind']) . " · {$n($total)} day(s) approved, {$n($unpaid)} unpaid",
                ['Name', 'Designation', 'Leave type', 'Paid', 'First day', 'Last day', 'Days'],
                $rows->map(fn ($r) => [$r->name_en, $r->designation, $r->type, $r->is_paid ? 'Yes' : 'No', substr($r->first, 0, 10), substr($r->last, 0, 10), $n($r->days)]), [0, 1, 2]);
        }

        // balance
        $people = Employee::with('designation:id,name')->where('status', 'active')->when($f['kind'], fn ($q, $k) => $q->where('kind', $k))->when($f['employee'], fn ($q, $id) => $q->whereKey($id))->orderBy('name_en')->get();
        $this->balances->ensure($f['year'], $people);
        $all = $this->balances->of($people->pluck('id')->all(), $f['year']);
        $types = LeaveType::orderBy('sort_order')->orderBy('id')->get()->keyBy('id');
        $rows = [];

        foreach ($people as $e) {
            foreach ($types as $id => $t) {
                if ($b = $all[$e->id][$id] ?? null) {
                    $rows[] = [$e->name_en, $e->designation?->name, $t->name_en, $n($b['entitled']), $n($b['carried']), $n($b['used']), $n($b['pending']), $b['remaining'] === null ? 'No limit' : $n($b['remaining'])];
                }
            }
        }

        return $table("{$f['year']} · " . $who($f['kind']), ['Name', 'Designation', 'Leave type', 'Entitled', 'Carried forward', 'Used', 'Pending', 'Remaining'], $rows, [0, 1, 2]);
    }
}
