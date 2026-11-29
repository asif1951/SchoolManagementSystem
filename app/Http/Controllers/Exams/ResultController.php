<?php

namespace App\Http\Controllers\Exams;

use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Exams\Access;
use App\Services\Exams\Marks;
use App\Services\Exams\Reports;
use App\Services\Exams\Results;
use App\Support\SheetStream;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

/** Exam wise result, class wise result, per student result, report generation, import and export. */
class ResultController extends Controller
{
    public function __construct(private Results $results)
    {
    }

    public function examWise(Request $request)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        ['exam' => $exam, 'props' => $props] = $this->picker($request, $user, 'results.compile');
        $rows = [];

        if ($exam) {
            $classes = $this->examClasses($user, $exam, 'results.compile');
            $links = DB::table('exam_classes')->where('exam_id', $exam->id)->get()->keyBy('class_id');
            $stats = DB::table('exam_results')->where('exam_id', $exam->id)->groupBy('class_id')
                ->selectRaw("class_id, COUNT(*) students, SUM(status = 'Passed') passed, SUM(status = 'Failed') failed, SUM(status = 'Incomplete') incomplete, SUM(status = 'Passed' AND gpa >= 5) top, MAX(total) highest, AVG(CASE WHEN status != 'Incomplete' THEN gpa END) gpa")->get()->keyBy('class_id');

            $rows = $classes->map(function ($c) use ($links, $stats) {
                $l = $links[$c->id];
                $s = $stats[$c->id] ?? null;
                $appeared = $s ? $s->passed + $s->failed : 0;

                return ['id' => $c->id, 'label' => $this->label($c), 'processed_at' => $l->processed_at, 'published_at' => $l->published_at, 'stale' => (bool) $l->stale,
                    'students' => $s?->students, 'passed' => $s?->passed, 'failed' => $s?->failed, 'incomplete' => $s?->incomplete, 'top' => $s?->top, 'highest' => $s ? (float) $s->highest : null,
                    'gpa' => $s && $s->gpa !== null ? round($s->gpa, 2) : null, 'pass_rate' => $appeared ? round($s->passed / $appeared * 100, 1) : null];
            })->all();
        }

        return Inertia::render('Exams/ExamResult', $props + ['rows' => $rows, 'can' => ['process' => $user->canDo('exams.publish') || $user->canDo('exams.manage'), 'publish' => $user->canDo('exams.publish')]]);
    }

    public function classWise(Request $request)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user, 'results.compile');
        $result = null;
        $state = null;

        if ($exam && $class) {
            $this->compiles($user, $class);
            $result = $this->results->compute($exam, $class);
            $state = DB::table('exam_classes')->where('exam_id', $exam->id)->where('class_id', $class->id)->first(['processed_at', 'published_at', 'stale']);
        }

        return Inertia::render('Exams/ClassResult', $props + ['result' => $result, 'state' => $state, 'can' => ['process' => $user->canDo('exams.publish') || $user->canDo('exams.manage'), 'publish' => $user->canDo('exams.publish')]]);
    }

    /** process, publish or unpublish one or many classes of an exam */
    public function action(Request $request)
    {
        $user = $this->need($request, 'exams.publish', 'exams.manage');
        $d = $request->validate(['exam' => ['required', 'integer', 'exists:exams,id'], 'action' => ['required', 'in:process,publish,unpublish'], 'classes' => ['required', 'array', 'min:1', 'max:300'], 'classes.*' => ['integer'], 'accept_incomplete' => ['boolean']]);
        abort_if($d['action'] !== 'process' && ! $user->canDo('exams.publish'), 403);
        $exam = Exam::findOrFail($d['exam']);
        $classes = $this->examClasses($user, $exam)->whereIn('id', $d['classes']);
        abort_if($classes->isEmpty(), 422);
        @set_time_limit(300);
        $done = 0;
        $problems = [];

        // each class on its own: one that cannot be done does not stop the others
        foreach ($classes as $class) {
            try {
                match ($d['action']) {
                    'process' => $this->results->process($exam, $class, $user),
                    'publish' => $this->results->publish($exam, $class, $user, (bool) ($d['accept_incomplete'] ?? false)),
                    'unpublish' => $this->results->unpublish($exam, $class, $user),
                };
                $done++;
            } catch (ValidationException $e) {
                $problems[] = $this->label($class) . ': ' . $e->validator->errors()->first();
            }
        }

        if (! $done) {
            return back()->withErrors(['result' => implode(' ', array_slice($problems, 0, 3))]);
        }

        $word = ['process' => 'processed', 'publish' => 'published', 'unpublish' => 'unpublished'][$d['action']];

        return back()->with($problems ? 'error' : 'success', "{$done} class(es) {$word}." . ($problems ? ' Not done: ' . implode(' ', array_slice($problems, 0, 3)) : ''));
    }

    public function student(Request $request)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        $search = mb_substr(trim((string) $request->input('search')), 0, 60);
        $scope = $user->canDo('exams.manage') || $user->canDo('exams.publish') ? null : $user->classScope('results.compile');
        $mine = fn ($q) => $scope === null ? $q : $q->whereIn('class_id', $scope);
        $found = [];

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $found = $mine(Student::query())->with('schoolClass')->where(fn ($q) => $q->where('student_name', 'like', $like)->orWhere('student_id', $search)->orWhere('roll_number', $search))
                ->orderByDesc('academic_year')->orderBy('class_id')->limit(30)->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->student_name, 'code' => $s->student_id, 'roll' => $s->roll_number, 'year' => $s->academic_year, 'class' => $s->schoolClass ? $this->label($s->schoolClass) : ''])->all();
        }

        $student = null;
        $exams = [];

        if ($request->filled('student')) {
            $s = $mine(Student::query())->findOrFail((int) $request->input('student'));
            $student = ['id' => $s->id, 'name' => $s->student_name, 'code' => $s->student_id, 'roll' => $s->roll_number, 'class' => $s->schoolClass ? $this->label($s->schoolClass) : '', 'year' => $s->academic_year];
            $ids = DB::table('exam_marks')->where('student_id', $s->id)->distinct()->get(['exam_id', 'class_id'])->concat(DB::table('exam_results')->where('student_id', $s->id)->get(['exam_id', 'class_id']))->unique('exam_id');
            $classes = SchoolClass::whereIn('id', $ids->pluck('class_id'))->get()->keyBy('id');

            foreach (Exam::whereIn('id', $ids->pluck('exam_id'))->orderBy('academic_year')->orderBy('sort_order')->orderBy('id')->get() as $exam) {
                $class = $classes[$ids->firstWhere('exam_id', $exam->id)->class_id] ?? null;

                if (! $class || ($scope !== null && ! in_array($class->id, $scope, true))) {
                    continue;
                }

                $row = collect($this->results->compute($exam, $class)['rows'])->firstWhere('id', $s->id);
                $state = DB::table('exam_classes')->where('exam_id', $exam->id)->where('class_id', $class->id)->first(['published_at']);
                $row && $exams[] = ['id' => $exam->id, 'class_id' => $class->id, 'name' => $exam->name, 'year' => $exam->academic_year, 'published' => (bool) $state?->published_at,
                    'cells' => array_values($row['cells'])] + array_intersect_key($row, array_flip(['total', 'full', 'percent', 'gpa', 'grade', 'status', 'position', 'att_percent']));
            }
        }

        return Inertia::render('Exams/StudentResult', ['search' => $search, 'found' => $found, 'student' => $student, 'exams' => $exams]);
    }

    public function reports(Request $request)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        ['props' => $props] = $this->picker($request, $user, 'results.compile');

        return Inertia::render('Exams/Reports', $props + ['types' => Reports::TYPES]);
    }

    // ---- import ---------------------------------------------------------------------------------------------------

    public function import(Request $request, Marks $marks)
    {
        $user = $this->need($request, 'results.enter');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user, 'results.view');

        return Inertia::render('Exams/Import', $props + ['blocked' => $exam && $class ? $this->blocked($marks->sheet($user, $exam, $class)) : null]);
    }

    /** why marks cannot be brought into this class's sheet at the moment, or null */
    private function blocked(array $sheet): ?string
    {
        return match (true) {
            (bool) $sheet['closed'] => $sheet['closed'],
            ! collect($sheet['subjects'])->contains('editable', true) => 'There is no subject you can enter marks for in this class: they are locked, or they are not yours.',
            default => null,
        };
    }

    /** the columns of an import or marks file: subject (and part, when a subject has several) */
    private function columns(array $sheet): array
    {
        $out = [];

        foreach ($sheet['subjects'] as $s) {
            foreach ($s['parts'] as $p) {
                $out[] = ['title' => count($s['parts']) > 1 || $p['component'] ? "{$s['name']} [{$p['code']}]" : $s['name'], 'subject' => $s['id'], 'component' => $p['component'], 'full' => $p['full']];
            }
        }

        return $out;
    }

    public function template(Request $request, Marks $marks)
    {
        $user = $this->need($request, 'results.enter');
        [$exam, $class] = $this->pair($request, $user, 'results.view');
        $sheet = $marks->sheet($user, $exam, $class);

        if ($why = $this->blocked($sheet)) {
            return redirect()->route('exam.results.import', ['exam' => $exam->id, 'class' => $class->id])->with('error', $why);
        }

        $sheet['subjects'] = array_values(array_filter($sheet['subjects'], fn ($s) => $s['editable']));
        $columns = $this->columns($sheet);
        $takes = collect($sheet['subjects'])->mapWithKeys(fn ($s) => [$s['id'] => array_flip($s['takers'])]);
        $values = json_decode(json_encode($sheet['marks']), true);
        $absent = json_decode(json_encode($sheet['absent']), true);

        $rows = (function () use ($sheet, $columns, $takes, $values, $absent) {
            yield array_merge(['Roll', 'Student ID', 'Name'], array_column($columns, 'title'));

            foreach ($sheet['students'] as $s) {
                yield array_merge([(string) $s['roll'], (string) $s['code'], $s['name']], array_map(fn ($c) => ! isset($takes[$c['subject']][$s['id']]) ? '-'
                    : (isset($absent[$c['subject']][$s['id']]) ? 'AB' : (string) ($values[$c['subject']][$s['id']][$c['component']] ?? '')), $columns));
            }
        })();

        return $this->download($rows, 'xlsx', "marks-{$exam->id}-{$class->id}");
    }

    /** read a marks file and say what it would change; nothing is saved (saving goes through the mark entry rules) */
    public function preview(Request $request, Marks $marks)
    {
        $user = $this->need($request, 'results.enter');
        $request->validate(['exam' => ['required', 'integer'], 'class' => ['required', 'integer'], 'file' => ['required', 'file', 'max:5120', Rule::file()->extensions(['xlsx', 'csv', 'txt'])]]);
        [$exam, $class] = $this->pair($request, $user, 'results.view');
        $sheet = $marks->sheet($user, $exam, $class);

        if ($sheet['closed']) {
            return response()->json(['message' => $sheet['closed']], 422);
        }

        $columns = collect($this->columns($sheet))->keyBy(fn ($c) => mb_strtolower($c['title']));
        $subjects = collect($sheet['subjects'])->keyBy('id');
        $byCode = collect($sheet['students'])->keyBy(fn ($s) => (string) $s['code']);
        $byRoll = collect($sheet['students'])->keyBy(fn ($s) => ltrim((string) $s['roll'], '0'));
        $values = json_decode(json_encode($sheet['marks']), true);
        $absent = json_decode(json_encode($sheet['absent']), true);
        $head = null;
        $changes = [];
        $errors = [];
        $unchanged = 0;
        $seen = [];

        try {
            foreach (SheetStream::rows($request->file('file')->getRealPath()) as $n => $cells) {
                $cells = array_values($cells);

                if ($head === null) {
                    $head = [];

                    foreach ($cells as $i => $title) {
                        $key = mb_strtolower(trim($title));
                        in_array($key, ['roll', 'student id'], true) && $head[$key] = $i;

                        if (isset($columns[$key])) {
                            $head['columns'][$i] = $columns[$key];
                        } elseif (! in_array($key, ['roll', 'student id', 'name', ''], true)) {
                            $errors[] = ['row' => $n, 'reason' => "Unknown column \"{$title}\". Use the template of this class."];
                        }
                    }

                    if (empty($head['columns']) || (! isset($head['roll']) && ! isset($head['student id']))) {
                        return response()->json(['message' => 'The first row needs Roll or Student ID, and the subject columns of the template.'], 422);
                    }

                    continue;
                }

                if ($n > 1500) {
                    return response()->json(['message' => 'The file has too many rows for one class.'], 422);
                }

                $code = isset($head['student id']) ? trim((string) ($cells[$head['student id']] ?? '')) : '';
                $roll = isset($head['roll']) ? ltrim(trim((string) ($cells[$head['roll']] ?? '')), '0') : '';
                $student = $code !== '' ? ($byCode[$code] ?? null) : ($byRoll[$roll] ?? null);

                if (! $student) {
                    $errors[] = ['row' => $n, 'reason' => 'No student of this class has ' . ($code !== '' ? "ID {$code}" : "roll {$roll}") . '.'];

                    continue;
                }

                if (isset($seen[$student['id']])) {
                    $errors[] = ['row' => $n, 'reason' => "{$student['name']} is in the file twice."];

                    continue;
                }

                $seen[$student['id']] = true;
                $per = [];

                foreach ($head['columns'] as $i => $column) {
                    $raw = strtoupper(trim((string) ($cells[$i] ?? '')));

                    if ($raw === '' || $raw === '-') {
                        continue;                       // an empty cell changes nothing
                    }

                    $subject = $subjects[$column['subject']];
                    $problem = match (true) {
                        ! in_array($student['id'], $subject['takers'], true) => "{$student['name']} does not take {$subject['name']}",
                        ! $subject['editable'] => "{$subject['name']} is locked or not yours",
                        $raw !== 'AB' && (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > $column['full']) => "{$student['name']}: {$column['title']} \"{$raw}\" must be AB or 0–{$column['full']}",
                        default => null,
                    };

                    if ($problem) {
                        $errors[] = ['row' => $n, 'reason' => $problem];

                        continue;
                    }

                    $per[$column['subject']][$column['component']] = $raw;
                }

                foreach ($per as $subjectId => $parts) {
                    $isAbsent = in_array('AB', $parts, true);
                    $now = $isAbsent ? [] : array_map('floatval', $parts);
                    $same = $isAbsent ? isset($absent[$subjectId][$student['id']])
                        : ! isset($absent[$subjectId][$student['id']]) && collect($now)->every(fn ($v, $c) => isset($values[$subjectId][$student['id']][$c]) && abs($values[$subjectId][$student['id']][$c] - $v) < 0.001);

                    if ($same) {
                        $unchanged++;

                        continue;
                    }

                    $changes[$subjectId][] = ['student_id' => $student['id'], 'absent' => $isAbsent, 'marks' => (object) $now];
                }
            }
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'subjects' => collect($changes)->map(fn ($rows, $id) => ['id' => $id, 'name' => $subjects[$id]['name'], 'revision' => $subjects[$id]['revision'], 'rows' => $rows])->values(),
            'unchanged' => $unchanged, 'errors' => array_slice($errors, 0, 200), 'error_count' => count($errors),
        ]);
    }

    // ---- export ---------------------------------------------------------------------------------------------------

    public function export(Request $request)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        ['props' => $props] = $this->picker($request, $user, 'results.compile');

        return Inertia::render('Exams/Export', $props);
    }

    private function download(iterable $rows, string $format, string $name)
    {
        Storage::disk('local')->makeDirectory('exports');
        $path = Storage::disk('local')->path('exports/exam-' . bin2hex(random_bytes(8)) . ".{$format}");
        $format === 'csv' ? SheetStream::writeCsv($rows, $path) : SheetStream::writeXlsx($rows, $path, 'Results');

        return response()->download($path, "{$name}.{$format}")->deleteFileAfterSend();
    }

    public function file(Request $request)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        $d = $request->validate(['exam' => ['required', 'integer', 'exists:exams,id'], 'class' => ['nullable', 'integer'], 'content' => ['required', 'in:result,subjects'], 'format' => ['required', 'in:xlsx,csv']]);
        $exam = Exam::findOrFail($d['exam']);
        $classes = $this->examClasses($user, $exam, 'results.compile');

        if (! empty($d['class'])) {
            $classes = $classes->where('id', $d['class']);
        }

        $classes = $classes->filter(fn ($c) => Access::compile($user, $c));
        abort_if($classes->isEmpty(), 403);
        @set_time_limit(300);

        $rows = (function () use ($classes, $exam, $d) {
            if ($d['content'] === 'result') {
                yield ['Class', 'Roll', 'Student ID', 'Name', 'Total', 'Full marks', 'Percent', 'GPA', 'Grade', 'Failed subjects', 'Status', 'Position'];
            } else {
                yield ['Class', 'Roll', 'Student ID', 'Name', 'Subject', 'Marks', 'Full marks', 'Grade', 'Grade point', 'Absent'];
            }

            foreach ($classes as $class) {
                foreach ($this->results->compute($exam, $class)['rows'] as $r) {
                    $who = [$this->label($class), (string) $r['roll'], (string) $r['uid'], $r['name']];

                    if ($d['content'] === 'result') {
                        yield [...$who, (string) $r['total'], (string) $r['full'], (string) ($r['percent'] ?? ''), (string) ($r['gpa'] ?? ''), (string) $r['grade'], (string) $r['failed'], $r['status'], (string) ($r['position'] ?? '')];
                    } else {
                        foreach ($r['cells'] as $c) {
                            yield [...$who, $c['subject'], (string) ($c['mark'] ?? ''), (string) $c['full'], (string) $c['grade'], (string) ($c['point'] ?? ''), $c['absent'] ? 'Yes' : ''];
                        }
                    }
                }
            }
        })();

        return $this->download($rows, $d['format'], 'result-' . $exam->academic_year . '-' . $exam->id);
    }
}
