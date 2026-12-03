<?php

namespace App\Http\Controllers\Fees;

use App\Models\AuditLog;
use App\Models\Fees\Head;
use App\Services\Fees\AutoGeneration;
use App\Services\Fees\Generator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class GenerationController extends Controller
{
    public function index(Request $request, AutoGeneration $auto)
    {
        $this->need($request, 'fees.manage_structures');
        $classes = collect($this->classes());

        return Inertia::render('Fees/Generate', [
            'classes' => $classes, 'heads' => Head::where('is_active', true)->orderBy('sort_order')->get(['id', 'name_en', 'frequency']), 'frequencies' => Head::FREQUENCIES,
            'exams' => DB::table('exams')->orderByDesc('academic_year')->orderBy('sort_order')->get(['id', 'name', 'academic_year']),
            'today' => now('Asia/Dhaka')->toDateString(), 'result' => session('generation'),
            'auto' => $auto->settings(), 'autoLast' => $auto->last(),
            'history' => DB::table('fee_dues')->whereNull('cancelled_at')->groupBy('academic_year', 'period_key', 'period_label', 'due_date')->orderByRaw('MAX(created_at) DESC, period_key DESC')->limit(15)
                ->selectRaw('academic_year, period_label, due_date, COUNT(*) AS dues, COUNT(DISTINCT student_id) AS students, SUM(amount - waiver) AS amount, SUM(balance) AS balance, DATE(DATE_ADD(MAX(created_at), INTERVAL 6 HOUR)) AS raised')->get(),
        ]);
    }

    public function run(Request $request, Generator $generator)
    {
        $user = $this->need($request, 'fees.manage_structures');
        $d = $request->validate([
            'session' => ['required', 'string', 'max:10'], 'classes' => ['required', 'array', 'min:1', 'max:200'], 'classes.*' => ['integer'],
            'heads' => ['required', 'array', 'min:1'], 'heads.*' => ['integer'], 'frequency' => ['required', Rule::in(array_keys(Head::FREQUENCIES))],
            'month' => ['required_if:frequency,monthly', 'nullable', 'date_format:Y-m'], 'exam_id' => ['required_if:frequency,per_exam', 'nullable', 'integer', 'exists:exams,id'],
            'label' => ['required_if:frequency,custom', 'nullable', 'string', 'max:60'], 'due_date' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'confirm' => ['required', 'boolean'],
        ]);
        $heads = Head::whereIn('id', $d['heads'])->where('frequency', $d['frequency'])->pluck('id')->all();
        @set_time_limit(300);

        $result = $generator->run($d['session'], $d['classes'], $heads, $generator->period($d['session'], $d), $d['due_date'], $d['confirm'] ? $user : null);
        $message = $d['confirm'] ? "{$result['dues']} due(s) raised for {$result['students']} student(s)." : 'Preview only: nothing has been raised yet.';

        return back()->with('success', $message)->with('generation', $result + ['done' => $d['confirm']]);
    }

    /** automatic monthly entry: saved, and run at once when this month's day has already come */
    public function saveAuto(Request $request, AutoGeneration $auto)
    {
        $user = $this->need($request, 'fees.manage_structures');
        $d = $request->validate(['enabled' => ['required', 'boolean'], 'day' => ['required', 'integer', 'between:1,28'], 'due_day' => ['required', 'integer', 'between:1,28', 'gte:day'],
            'classes' => ['present', 'array', 'max:100'], 'classes.*' => ['string', 'exists:classes,class_name']],
            ['due_day.gte' => 'The last date of payment cannot be before the day of entry.']);
        $old = $auto->settings();
        $auto->save($d, $user);
        AuditLog::create(['user_id' => $user->id, 'event' => 'fee.settings', 'auditable_type' => 'fee_auto', 'auditable_id' => 0, 'label' => 'Automatic fee entry',
            'changes' => ['old' => $old, 'new' => $auto->settings()], 'ip' => $request->ip(), 'created_at' => now()]);
        @set_time_limit(300);
        $r = $auto->run();

        if ($r && $r['error']) {
            return back()->with('error', "Saved, but this month's fees were not raised: {$r['error']}");
        }

        return back()->with('success', $r ? "Saved. {$r['dues']} due(s) raised for {$r['month']}." : 'Saved.');
    }
}
