<?php

namespace App\Http\Controllers\Exams;

use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Exams\Hall;
use App\Services\Exams\Marks;
use App\Services\Exams\Papers;
use App\Services\Exams\Reports;
use App\Services\Exams\Results;
use App\Services\TabulationBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Every printed exam document. The browser's print dialog saves them as PDF. */
class PrintController extends Controller
{
    /** the class as printed: name, shift and medium */
    private function heading(SchoolClass $class): array
    {
        return ['class' => $this->label($class), 'shift' => $class->shift_name, 'medium' => $class->medium_name];
    }

    private function paper(Request $request, string $default, TabulationBuilder $school, Exam $exam): array
    {
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return ['school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'], 'asked' => $asked,
            'orientation' => $asked === 'auto' ? $default : $asked, 'keep' => $request->except('orientation'), 'exam' => $exam];
    }

    public function admit(Request $request, TabulationBuilder $school, Papers $papers)
    {
        $user = $this->need($request, 'exams.manage');
        [$exam, $class] = $this->pair($request, $user);
        $cards = DB::table('exam_admit_cards')->where('exam_id', $exam->id)->where('class_id', $class->id)
            ->when($request->filled('student'), fn ($q) => $q->where('student_id', (int) $request->input('student')))->pluck('serial', 'student_id');
        abort_if($cards->isEmpty(), 404, 'No admit card has been issued yet.');
        $subjects = $papers->subjects($exam, $class);
        $students = $papers->students($exam, $class)->whereIn('id', $cards->keys())->values();
        $seats = DB::table('exam_seats as x')->join('exam_rooms as r', 'r.id', '=', 'x.room_id')->where('x.exam_id', $exam->id)->whereIn('x.student_id', $students->pluck('id'))->get(['x.student_id', 'r.name', 'x.bench_row', 'x.bench_column'])->keyBy('student_id');

        return view('print.exam-admit', $this->paper($request, 'portrait', $school, $exam) + [
            ...$this->heading($class), 'subjects' => $subjects, 'takers' => $papers->takers($class, $subjects, $students), 'students' => $students, 'cards' => $cards, 'seats' => $seats,
            'schedule' => DB::table('exam_schedules')->where('exam_id', $exam->id)->where('class_id', $class->id)->get()->keyBy('subject_id'),
        ]);
    }

    public function seats(Request $request, TabulationBuilder $school, Hall $hall)
    {
        $this->need($request, 'exams.manage');
        $exam = Exam::findOrFail((int) $request->input('exam'));
        $seats = $hall->seats($exam, $request->filled('room') ? (int) $request->input('room') : null);
        abort_if($seats->isEmpty(), 404, 'There is no seat plan yet.');

        return view('print.exam-seats',$this->paper($request, 'portrait', $school, $exam) + ['rooms' => $seats->groupBy('room')]);
    }

    /** one cut-out slip per seated student (name, roll, room and seat), for one class or all of them */
    public function tokens(Request $request, TabulationBuilder $school, Hall $hall)
    {
        $this->need($request, 'exams.manage');
        $exam = Exam::findOrFail((int) $request->input('exam'));
        $seats = $hall->seats($exam, null, $request->filled('class') ? (int) $request->input('class') : null);
        abort_if($seats->isEmpty(), 404, 'There is no seat plan yet.');
        $classes = SchoolClass::whereIn('id', $seats->pluck('class_id')->unique())->get()->sort([SchoolClass::class, 'compare'])->values();
        $headings = $classes->mapWithKeys(fn (SchoolClass $c) => [$c->id => $this->heading($c)]);
        $order = $classes->pluck('id')->flip();
        // handed out class by class, in roll order
        $tokens = $seats->sort(fn ($a, $b) => ($order[$a->class_id] <=> $order[$b->class_id]) ?: strnatcmp((string) $a->roll, (string) $b->roll))->values();

        return view('print.exam-tokens', $this->paper($request, 'portrait', $school, $exam) + ['tokens' => $tokens, 'headings' => $headings]);
    }

    public function blank(Request $request, TabulationBuilder $school, Marks $marks)
    {
        $user = $this->need($request, 'results.view');
        [$exam, $class] = $this->pair($request, $user, 'results.view');
        $sheet = $marks->sheet($user, $exam, $class, $request->filled('subject') ? [(int) $request->input('subject')] : null);
        abort_if(! $sheet['subjects'], 403);

        return view('print.exam-blank', $this->paper($request, 'portrait', $school, $exam) + [...$this->heading($class), 'subjects' => $sheet['subjects'], 'students' => collect($sheet['students'])]);
    }

    public function tabulation(Request $request, TabulationBuilder $school, Results $results)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        [$exam, $class] = $this->pair($request, $user, 'results.compile');
        $this->compiles($user, $class);
        $data = $results->compute($exam, $class);

        return view('print.exam-tabulation', $this->paper($request, 'landscape', $school, $exam) + [...$this->heading($class), 'r' => $data, 'sheets' => array_chunk($data['subjects'], 10)]);
    }

    public function marksheets(Request $request, TabulationBuilder $school, Results $results)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        [$exam, $class] = $this->pair($request, $user, 'results.compile');
        $this->compiles($user, $class);
        $data = $results->compute($exam, $class);
        $only = $request->filled('student') ? (int) $request->input('student') : null;
        $rows = collect($data['rows'])->when($only, fn ($c) => $c->where('id', $only))->values();
        abort_if($rows->isEmpty(), 404);

        return view('print.exam-marksheet', $this->paper($request, 'portrait', $school, $exam) + [
            ...$this->heading($class), 'r' => $data, 'rows' => $rows, 'students' => Student::withTrashed()->whereIn('id', $rows->pluck('id'))->get()->keyBy('id'),
        ]);
    }

    public function report(Request $request, TabulationBuilder $school, Reports $reports)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        $type = (string) $request->input('type');
        abort_unless(isset(Reports::TYPES[$type]) && ! Reports::TYPES[$type][1], 404);
        $exam = Exam::findOrFail((int) $request->input('exam'));
        $classes = $this->examClasses($user, $exam, 'results.compile');
        $classes = $request->filled('class') ? $classes->where('id', (int) $request->input('class')) : $classes;
        abort_if($classes->isEmpty(), 403);
        @set_time_limit(300);
        $table = $reports->table($type, $exam, $classes, fn (SchoolClass $c) => $this->label($c));

        return view('print.exam-report', $this->paper($request, count($table['columns']) > 7 ? 'landscape' : 'portrait', $school, $exam) + ['t' => $table]);
    }

    public function summary(Request $request, TabulationBuilder $school, Hall $hall)
    {
        $user = $this->need($request, 'results.view', 'exams.manage');
        $exam = Exam::findOrFail((int) $request->input('exam'));
        $classes = $this->examClasses($user, $exam, 'results.view');
        $classes = $request->filled('class') ? $classes->where('id', (int) $request->input('class'))->values() : $classes;
        abort_if($classes->isEmpty(), 403);
        $detail = $hall->classWise($exam, $classes);
        $rows = [];

        foreach ($detail as $d) {
            $name = $this->label($classes->firstWhere('id', $d['id']));

            foreach ($d['subjects'] as $s) {
                $rows[] = [$name, $s['subject'], $s['expected'], $s['present'], $s['absent'], $s['missing'], $s['percent'] === null ? '—' : $s['percent'] . '%'];
            }
        }

        return view('print.exam-report', $this->paper($request, 'portrait', $school, $exam) + ['t' => ['title' => 'Exam attendance', 'columns' => ['Class', 'Subject', 'Students', 'Present', 'Absent', 'Not recorded', 'Attendance'], 'rows' => $rows, 'left' => [0, 1]]]);
    }
}
