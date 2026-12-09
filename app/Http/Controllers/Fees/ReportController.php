<?php

namespace App\Http\Controllers\Fees;

use App\Models\Student;
use App\Services\Fees\Accounts;
use App\Services\Fees\Receipts;
use App\Services\Fees\Rules;
use App\Services\TabulationBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Student Due List and Student Ledger, on screen and printed. */
class ReportController extends Controller
{
    private function filters(Request $request): array
    {
        $classes = collect($this->classes());
        $f = $request->validate(['session' => ['nullable', 'string', 'max:10'], 'class_name' => ['nullable', 'string', 'max:50'], 'class_id' => ['nullable', 'integer'], 'overdue' => ['nullable', 'boolean']]);

        return [($f['session'] ?? null) ?: ($classes->first()['session'] ?? (string) now()->year), $f['class_name'] ?? '', (int) ($f['class_id'] ?? 0), (bool) ($f['overdue'] ?? false), $classes];
    }

    /** one row per student of the filter who owes something (with earlier years' dues) */
    private function rows(string $session, string $className, int $classId, bool $overdue, Rules $rules): array
    {
        $today = now('Asia/Dhaka')->toDateString();
        $dues = DB::table('students as s')->join('classes as c', 'c.id', '=', 's.class_id')
            ->join('fee_dues as d', 'd.profile_id', '=', DB::raw('COALESCE(s.profile_id, s.id)'))->leftJoin('classes as dc', 'dc.id', '=', 'd.class_id')
            ->whereNull('s.deleted_at')->where('s.academic_year', $session)->where('d.balance', '>', 0)
            ->when($className !== '', fn ($q) => $q->where('c.class_name', $className))->when($classId, fn ($q) => $q->where('c.id', $classId))
            ->when($overdue, fn ($q) => $q->where('d.due_date', '<', $today))
            ->orderByClass('c.class_name')->orderBy('c.section')->orderBy('c.id')->orderByRaw('CAST(s.roll_number AS UNSIGNED)')->orderBy('s.id')
            ->get(['d.*', 's.id as sid', 's.student_name', 's.student_id as code', 's.roll_number', 's.guardian_phone', 's.father_phone', 'c.class_name as now_class', 'c.section', 'dc.class_name']);
        $advance = DB::table('fee_advances')->groupBy('profile_id')->selectRaw('profile_id, SUM(amount) AS a')->pluck('a', 'profile_id');
        $out = [];

        foreach ($dues as $d) {
            $row = &$out[$d->sid];
            $row ??= ['id' => $d->sid, 'code' => $d->code, 'name' => $d->student_name, 'roll' => $d->roll_number, 'class' => trim("{$d->now_class} {$d->section}"),
                'phone' => $d->guardian_phone ?: $d->father_phone, 'items' => 0, 'oldest' => $d->due_date, 'overdue' => 0, 'due' => 0, 'late' => 0, 'advance' => (int) round(100 * ($advance[$d->profile_id] ?? 0))];
            $balance = (int) round($d->balance * 100);
            $late = $rules->lateFee($d, $today);
            $row['items']++;
            $row['oldest'] = min($row['oldest'], $d->due_date);
            $row['due'] += $balance;
            // a frozen late fee is already part of the balance
            $row['late'] += $balance > (int) round($d->late_frozen * 100) ? $late : 0;
            $d->due_date < $today && $row['overdue'] += $balance;
            unset($row);
        }

        return array_values($out);
    }

    private function money(array $rows): array
    {
        $keys = ['overdue', 'due', 'late', 'advance'];
        $totals = array_combine($keys, array_map(fn ($k) => $this->taka((int) array_sum(array_column($rows, $k))), $keys));

        return [array_map(fn ($r) => array_replace($r, array_combine($keys, array_map(fn ($k) => $this->taka($r[$k]), $keys))), $rows), $totals];
    }

    public function dues(Request $request, Rules $rules)
    {
        $this->need($request, 'fees.reports', 'fees.view');
        [$session, $className, $classId, $overdue, $classes] = $this->filters($request);
        [$rows, $totals] = $this->money($this->rows($session, $className, $classId, $overdue, $rules));

        return Inertia::render('Fees/Dues', ['copies' => ['all' => Receipts::COPIES, 'usual' => Receipts::settings()['copies']],'rows' => $rows, 'totals' => $totals, 'classes' => $classes, 'filters' => ['session' => $session, 'class_name' => $className, 'class_id' => $classId ?: '', 'overdue' => $overdue]]);
    }

    private function sheet(Request $request, TabulationBuilder $school, string $view, array $data)
    {
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view($view, $data + ['school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'], 'asked' => $asked,
            'orientation' => $asked === 'auto' ? 'portrait' : $asked, 'keep' => $request->except('orientation')]);
    }

    public function printDues(Request $request, Rules $rules, TabulationBuilder $school)
    {
        $this->need($request, 'fees.reports', 'fees.view');
        [$session, $className, $classId, $overdue, $classes] = $this->filters($request);
        [$rows, $totals] = $this->money($this->rows($session, $className, $classId, $overdue, $rules));
        $who = $classId ? ($classes->firstWhere('id', $classId)['label'] ?? '') : ($className ?: 'All classes');

        return $this->sheet($request, $school, 'print.fee-dues', compact('rows', 'totals', 'session', 'who', 'overdue'));
    }

    public function ledger(Request $request, Accounts $accounts)
    {
        $this->need($request, 'fees.reports', 'fees.view');
        $student = $request->filled('student') ? Student::with('schoolClass')->find((int) $request->input('student')) : null;

        return Inertia::render('Fees/Ledger', ['q' => (string) $request->input('q', ''), 'found' => $student ? [] : $this->search((string) $request->input('q', '')),
            'student' => $student ? $this->brief($student) : null, 'statement' => $student ? $accounts->statement(Accounts::profile($student)) : null]);
    }

    public function printLedger(Request $request, Student $student, Accounts $accounts, TabulationBuilder $school)
    {
        $this->need($request, 'fees.reports', 'fees.view');

        return $this->sheet($request, $school, 'print.fee-ledger', ['s' => $this->brief($student->loadMissing('schoolClass')), 'statement' => $accounts->statement(Accounts::profile($student))]);
    }
}
