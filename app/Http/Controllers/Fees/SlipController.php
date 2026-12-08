<?php

namespace App\Http\Controllers\Fees;

use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Fees\Accounts;
use App\Services\Fees\PaySlips;
use App\Services\Fees\Receipts;
use App\Services\TabulationBuilder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Due slips (student, school and bank copy, as chosen) of one student or of a whole class, as a page to print or save as PDF. */
class SlipController extends Controller
{
    public function print(Request $request, PaySlips $slips, TabulationBuilder $school, Accounts $accounts)
    {
        $this->need($request, 'fees.view', 'fees.collect');
        $f = $request->validate([
            'student' => ['required_without:class_id', 'nullable', 'integer'], 'class_id' => ['nullable', 'integer'],
            'dues' => ['nullable', 'array', 'max:300'], 'dues.*' => ['integer'],
            'copies' => ['nullable', 'array'], 'copies.*' => [Rule::in(array_keys(Receipts::COPIES))],
            'bank' => ['nullable', 'integer'], 'view' => ['nullable', 'in:head,month'],
        ]);

        if (! empty($f['student'])) {
            $students = Student::with('schoolClass')->whereKey($f['student'])->get();
            $students->isNotEmpty() || abort(404);
            $only = isset($f['dues']) ? array_map('intval', $f['dues']) : null;
            $title = $students->first()->student_name;
        } else {
            $class = SchoolClass::findOrFail($f['class_id']);
            $students = Student::with('schoolClass')->where('class_id', $class->id)->where('status', 'active')->orderByRaw('CAST(roll_number AS UNSIGNED)')->limit(500)->get();
            $only = null;
            $title = trim("{$class->class_name} {$class->section}");
        }

        @set_time_limit(180);
        $banks = $slips->banks();
        $bank = $banks->firstWhere('id', (int) ($f['bank'] ?? 0)) ?? $banks->first();
        // nothing chosen: the copies set under Receipt Settings
        $copies = array_values(array_intersect(array_keys(Receipts::COPIES), $f['copies'] ?? Receipts::settings()['copies']));
        $byHead = ($f['view'] ?? 'head') === 'head';
        // every student's dues in one query
        $open = $accounts->openFor($students->map(fn (Student $s) => Accounts::profile($s))->all(), now('Asia/Dhaka')->toDateString())->groupBy('profile_id');
        $details = $school->school();

        return view('print.fee-slip', [
            'school' => $details, 'title' => $title, 'banks' => $banks, 'bank' => $bank, 'copies' => $copies,
            // the order they stand on the page
            'labels' => ['office' => 'Office Copy', 'student' => 'Student Copy', 'bank' => 'Bank Copy'],
            'heads' => Receipts::heads(),
            'slips' => $students->map(fn (Student $s) => $slips->of($s, $only, $byHead, $open->get(Accounts::profile($s), collect())->values()))->filter()->values(),
            'byHead' => $byHead, 'collector' => $request->user()->name,
            'keep' => array_intersect_key($f, array_flip(['student', 'class_id', 'dues'])),
            'date' => now('Asia/Dhaka')->format('d/m/Y'),
        ]);
    }
}
