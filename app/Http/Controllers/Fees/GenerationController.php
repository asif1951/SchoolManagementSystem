<?php

namespace App\Http\Controllers\Fees;

use App\Models\Fees\Head;
use App\Services\Fees\Generator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class GenerationController extends Controller
{
    public function index(Request $request)
    {
        $this->need($request, 'fees.manage_structures');
        $classes = collect($this->classes());

        return Inertia::render('Fees/Generate', [
            'classes' => $classes, 'heads' => Head::where('is_active', true)->orderBy('sort_order')->get(['id', 'name_en', 'frequency']), 'frequencies' => Head::FREQUENCIES,
            'exams' => DB::table('exams')->orderByDesc('academic_year')->orderBy('sort_order')->get(['id', 'name', 'academic_year']),
            'today' => now('Asia/Dhaka')->toDateString(), 'result' => session('generation'),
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
}
