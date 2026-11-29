<?php

namespace App\Http\Controllers\Hr;

use App\Models\Hr\Employee;
use App\Models\Hr\Leave;
use App\Models\Hr\LeaveType;
use App\Services\AcademicCalendar;
use App\Services\Hr\Files;
use App\Services\Hr\LeaveReports;
use App\Services\Hr\Leaves;
use App\Services\TabulationBuilder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Leave Management: types, applications, approval, balances and reports. */
class LeaveController extends Controller
{
    public function __construct(private Leaves $leaves)
    {
    }

    private function people(bool $withOld = false)
    {
        return Employee::when(! $withOld, fn ($q) => $q->where('status', 'active'))->orderByDesc('kind')->orderBy('name_en')
            ->get(['id', 'uid', 'name_en', 'kind', 'gender', 'status']);
    }

    private function year(Request $request): int
    {
        $now = (int) substr(AcademicCalendar::today(), 0, 4);
        $y = (int) $request->input('year', $now);

        return $y >= 2000 && $y <= $now + 1 ? $y : $now;
    }

    private function line(Leave $l, ?bool $decides = null): array
    {
        return ['id' => $l->id, 'employee_id' => $l->employee_id, 'name' => $l->employee->name_en, 'uid' => $l->employee->uid, 'kind' => $l->employee->kind, 'type' => $l->type->name_en,
            'starts_on' => $l->starts_on->toDateString(), 'ends_on' => $l->ends_on->toDateString(), 'half_day' => $l->half_day, 'days' => $l->days, 'reason' => $l->reason, 'document' => $l->document_name,
            'substitute' => $l->substitute?->name_en, 'status' => $l->status, 'remarks' => $l->remarks, 'approver' => $l->approver, 'source' => $l->source,
            'applied_by' => $l->applier?->name, 'applied_on' => $l->created_at?->copy()->timezone('Asia/Dhaka')->toDateString()] + ($decides === null ? [] : ['can_decide' => $decides]);
    }

    private function list(Request $request, string $status)
    {
        return Leave::with(['employee.designation', 'type', 'substitute:id,name_en', 'applier:id,name'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(20)->withQueryString();
    }

    // ---- application -------------------------------------------------------------------------------------------------

    public function apply(Request $request)
    {
        $user = $this->need($request, 'hr.leave', 'hr.leave_approve');
        $may = $user->canDo('hr.leave');

        return Inertia::render('Hr/LeaveApply', [
            'people' => $may ? $this->people() : [],
            'types' => LeaveType::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
            'recent' => $this->list($request, 'all')->through(fn ($l) => $this->line($l)),
            'canApply' => $may,
        ]);
    }

    public function preview(Request $request)
    {
        $this->need($request, 'hr.leave');
        $d = $request->validate(['employee_id' => ['required', 'integer', 'exists:employees,id'], 'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'], 'half_day' => ['nullable', 'boolean']]);

        if (! empty($d['starts_on']) && ! empty($d['ends_on']) && $d['ends_on'] > date('Y-m-d', strtotime($d['starts_on'] . ' +1 year'))) {
            throw ValidationException::withMessages(['ends_on' => 'A leave cannot be longer than a year.']);
        }

        return response()->json($this->leaves->preview(Employee::findOrFail($d['employee_id']), LeaveType::findOrFail($d['leave_type_id']), $d['starts_on'] ?? null, $d['ends_on'] ?? null, (bool) ($d['half_day'] ?? false)));
    }

    public function store(Request $request)
    {
        $user = $this->need($request, 'hr.leave');
        $d = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'], 'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01'], 'half_day' => ['required', 'boolean'],
            'ends_on' => ['required_unless:half_day,1', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:' . date('Y-m-d', strtotime((strtotime((string) $request->input('starts_on')) ? $request->input('starts_on') : 'today') . ' +1 year'))],
            'reason' => ['required', 'string', 'max:1000'], 'substitute_id' => ['nullable', 'integer', 'exists:employees,id'],
            'document' => ['nullable', ...Files::DOCUMENT_RULES],
        ]);
        $leave = $this->leaves->apply($user, Employee::findOrFail($d['employee_id']), $d, $request->file('document'));

        return back()->with('success', "Leave application saved: {$leave->days} day(s), waiting for approval.");
    }

    public function cancel(Request $request, Leave $leave)
    {
        $user = $this->need($request, 'hr.leave', 'hr.leave_approve');
        $this->leaves->cancel($user, $leave);

        return back()->with('success', 'The application was cancelled.');
    }

    public function document(Request $request, Leave $leave, Files $files)
    {
        $this->need($request, 'hr.leave', 'hr.leave_approve', 'hr.committees');

        return $files->download($leave->document, $leave->document_name);
    }

    // ---- approval ----------------------------------------------------------------------------------------------------

    public function approval(Request $request, \App\Services\Hr\Balances $balances)
    {
        $user = $this->need($request, 'hr.leave_approve', 'hr.committees');
        $status = in_array($request->input('status'), ['pending', 'approved', 'rejected', 'cancelled', 'all'], true) ? $request->input('status') : 'pending';
        $page = $this->list($request, $status);
        $pending = collect($page->items())->where('status', 'pending');
        $figures = [];

        foreach ($pending->groupBy(fn ($l) => (int) $l->starts_on->format('Y')) as $year => $group) {
            $people = $group->pluck('employee')->unique('id')->values();
            $balances->ensure((int) $year, $people);
            $all = $balances->of($people->pluck('id')->all(), (int) $year);

            foreach ($group as $l) {
                $figures[$l->id] = $all[$l->employee_id][$l->leave_type_id] ?? null;
            }
        }

        $president = $this->leaves->president();

        return Inertia::render('Hr/LeaveApproval', [
            'status' => $status, 'president' => $president?->name,
            'leaves' => $page->through(fn (Leave $l) => $this->line($l, $this->leaves->mayDecide($user, $l->employee)) + ['head' => $this->leaves->isHead($l->employee), 'balance' => $figures[$l->id] ?? null]),
        ]);
    }

    public function decide(Request $request, Leave $leave)
    {
        $user = $this->need($request, 'hr.leave_approve', 'hr.committees');
        $d = $request->validate(['status' => ['required', 'in:approved,rejected'], 'remarks' => ['nullable', 'string', 'max:500']]);
        $this->leaves->decide($user, $leave, $d['status'], $d['remarks'] ?? null);

        return back()->with('success', "The leave was {$d['status']}.");
    }

    // ---- balances and reports ----------------------------------------------------------------------------------------

    private function filters(Request $request): array
    {
        $month = (int) $request->input('month');

        return ['year' => $this->year($request), 'month' => $month >= 1 && $month <= 12 ? $month : null,
            'kind' => in_array($request->input('kind'), ['teacher', 'staff'], true) ? $request->input('kind') : null, 'employee' => (int) $request->input('employee') ?: null];
    }

    public function balance(Request $request, LeaveReports $reports)
    {
        $this->need($request, 'hr.leave', 'hr.leave_approve');
        $f = $this->filters($request);

        return Inertia::render('Hr/LeaveReports', ['type' => 'balance', 'types' => [], 'filters' => $f, 'table' => $reports->build('balance', $f), 'people' => $this->people(), 'balancePage' => true]);
    }

    public function reports(Request $request, LeaveReports $reports)
    {
        $this->need($request, 'hr.leave', 'hr.leave_approve');
        $type = isset(LeaveReports::TYPES[(string) $request->input('type')]) ? $request->input('type') : 'period';
        $f = $this->filters($request);

        return Inertia::render('Hr/LeaveReports', ['type' => $type, 'types' => LeaveReports::TYPES, 'filters' => $f, 'table' => $reports->build($type, $f), 'people' => $this->people(true), 'balancePage' => false]);
    }

    public function print(Request $request, LeaveReports $reports, TabulationBuilder $school)
    {
        $this->need($request, 'hr.leave', 'hr.leave_approve');
        $type = (string) $request->input('type');
        abort_unless(isset(LeaveReports::TYPES[$type]), 404);
        $table = $reports->build($type, $this->filters($request));
        abort_unless($table, 404);
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view('print.hr-leave', ['school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'], 'asked' => $asked,
            'orientation' => $asked === 'auto' ? (count($table['columns']) > 7 ? 'landscape' : 'portrait') : $asked, 'keep' => $request->except('orientation'), 't' => $table]);
    }

    public function today(Request $request)
    {
        $this->need($request, 'hr.view', 'hr.leave', 'hr.leave_approve');

        return response()->json($this->leaves->today());
    }

    // ---- leave types -------------------------------------------------------------------------------------------------

    public function types(Request $request)
    {
        $this->need($request, 'hr.manage');

        return Inertia::render('Hr/LeaveTypes', ['types' => LeaveType::orderBy('sort_order')->orderBy('id')->get()]);
    }

    private function saveType(Request $request, LeaveType $type)
    {
        $this->need($request, 'hr.manage');
        $this->tidy($request, 'name_en', 'name_bn');
        $d = $request->validate([
            'name_en' => ['required', 'string', 'max:100', Rule::unique('leave_types', 'name_en')->ignore((int) $type->id)], 'name_bn' => ['nullable', 'string', 'max:100'],
            'applies_to' => ['required', 'in:teacher,staff,both'], 'days_per_year' => ['nullable', 'numeric', 'between:0,730', 'multiple_of:0.5'], 'gender' => ['nullable', 'in:Male,Female,Other'],
            'is_paid' => ['required', 'boolean'], 'needs_document' => ['required', 'boolean'], 'carry_forward' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'between:0,65000'],
        ]);
        $d['sort_order'] = $d['sort_order'] ?? ((int) LeaveType::max('sort_order') + 1);
        $type->fill($d)->save();

        return back()->with('success', "\"{$type->name_en}\" saved.");
    }

    public function storeType(Request $request)
    {
        return $this->saveType($request, new LeaveType());
    }

    public function updateType(Request $request, LeaveType $type)
    {
        return $this->saveType($request, $type);
    }

    public function destroyType(Request $request, LeaveType $type)
    {
        $this->need($request, 'hr.manage');

        if (Leave::where('leave_type_id', $type->id)->exists()) {
            return back()->withErrors(['type' => "\"{$type->name_en}\" has applications. Switch it off instead."]);
        }

        $type->delete();

        return back()->with('success', 'Deleted.');
    }
}
