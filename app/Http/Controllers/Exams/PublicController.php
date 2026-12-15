<?php

namespace App\Http\Controllers\Exams;

use App\Models\Student;
use App\Models\WebsiteHero;
use App\Services\Translator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * The public result page. Only published results, and only to someone who knows both the student ID and the date of
 * birth. Wrong details always give the same answer.
 */
class PublicController extends Controller
{
    public function index()
    {
        $exams = DB::table('exams as e')->join('exam_classes as c', 'c.exam_id', '=', 'e.id')->whereNotNull('c.published_at')
            ->distinct()->orderByDesc('e.academic_year')->orderByDesc('e.sort_order')->orderByDesc('e.id')->get(['e.id', 'e.name', 'e.academic_year', 'e.sort_order']);

        return Inertia::render('PublicResult', ['hero' => WebsiteHero::first(), 'exams' => $exams->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'year' => $e->academic_year])->all()]);
    }

    public function fetch(Request $request)
    {
        $d = $request->validate(['exam' => ['required', 'integer'], 'student_id' => ['required', 'string', 'max:30'], 'date_of_birth' => ['required', 'date_format:Y-m-d']]);

        $students = Student::query()->where('student_id', trim($d['student_id']))->whereDate('date_of_birth', $d['date_of_birth'])->pluck('id');
        $row = $students->isEmpty() ? null : DB::table('exam_results as r')
            ->join('exam_classes as ec', fn ($j) => $j->on('ec.exam_id', '=', 'r.exam_id')->on('ec.class_id', '=', 'r.class_id'))
            ->whereNotNull('ec.published_at')->where('r.exam_id', $d['exam'])->whereIn('r.student_id', $students)->first('r.*');

        if (! $row) {
            return response()->json(['message' => 'No published result matches these details. Check the exam, student ID and date of birth.'], 404);
        }

        $student = Student::with('schoolClass')->find($row->student_id);
        $exam = DB::table('exams')->find($row->exam_id);
        $class = \App\Models\SchoolClass::find($row->class_id);
        $data = json_decode($row->data, true);

        $answer = [
            'student' => ['name' => $student->student_name, 'code' => $student->student_id, 'roll' => $student->roll_number, 'class' => $class ? $this->label($class) : '', 'exam' => $exam->name, 'year' => $exam->academic_year],
            'subjects' => array_map(fn ($c) => ['name' => $c['subject'], 'full' => $c['full'], 'mark' => $c['mark'], 'grade' => $c['grade'], 'point' => $c['point'], 'absent' => $c['absent'], 'optional' => $c['optional']], $data['cells']),
            'summary' => ['total' => (float) $row->total, 'full' => (float) $row->full_marks, 'percent' => $row->percent === null ? null : (float) $row->percent, 'gpa' => $row->gpa === null ? null : (float) $row->gpa,
                'grade' => $row->grade, 'status' => $row->status, 'position' => $row->position],
        ];

        if ($request->cookie('publicLang') === 'bn') {
            $answer = $this->bangla($answer, $student->profile?->name_bn);
        }

        return response()->json($answer)->header('Cache-Control', 'no-store');
    }

    /** The class, exam and subjects in Bangla. A child's name is never sent out to be translated: the office's own Bangla or as it is. */
    private function bangla(array $answer, ?string $name): array
    {
        $texts = [$answer['student']['class'], $answer['student']['exam'], ...array_column($answer['subjects'], 'name')];
        $segments = array_merge([], ...array_map(Translator::segments(...), array_map('strval', $texts)));
        [$known, $waiting] = Translator::lookup($segments);
        // the visitor is waiting for this answer, so what is new is asked for now
        if ($waiting && Translator::fill(40)) {
            [$known] = Translator::lookup($segments);
        }

        foreach (['class', 'exam'] as $key) {
            $answer['student'][$key] = Translator::apply((string) $answer['student'][$key], $known);
        }
        foreach ($answer['subjects'] as &$subject) {
            $subject['name'] = Translator::apply((string) $subject['name'], $known);
        }
        $answer['student']['name'] = filled($name) ? $name : $answer['student']['name'];

        return $answer;
    }
}
