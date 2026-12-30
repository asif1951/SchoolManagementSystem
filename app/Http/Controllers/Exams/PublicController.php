<?php

namespace App\Http\Controllers\Exams;

use App\Services\Exams\PublicResults;
use App\Services\Translator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * The public result pages: one exam, the whole academic record, and class tests. Only what is published, and only to
 * someone who knows both the student ID and the date of birth. Wrong details always give the same answer.
 *
 * The three answers are given without a session (see routes/web.php): on the day of a result everyone asks at once.
 */
class PublicController extends Controller
{
    public function __construct(private PublicResults $results)
    {
    }

    public function index()
    {
        $exams = DB::table('exams as e')->whereExists(fn ($q) => $q->selectRaw('1')->from('exam_classes as c')->whereColumn('c.exam_id', 'e.id')->whereNotNull('c.published_at'))
            ->orderByDesc('e.academic_year')->orderByDesc('e.sort_order')->orderByDesc('e.id')->get(['e.id', 'e.name', 'e.academic_year']);

        return Inertia::render('PublicResult', ['page' => 'exam', 'exams' => $exams->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'year' => $e->academic_year])->all()]);
    }

    public function academic()
    {
        return Inertia::render('PublicResult', ['page' => 'academic']);
    }

    public function classTests()
    {
        return Inertia::render('PublicResult', ['page' => 'class-test']);
    }

    /**
     * Finds the student, asks for the answer and sends it. $answer gives null when there is nothing published.
     *
     * @param  \Closure(Collection, array): ?array  $answer
     */
    private function reply(Request $request, array $rules, string $none, \Closure $answer): JsonResponse
    {
        $d = $request->validate($rules + ['student_id' => ['required', 'string', 'max:30'], 'date_of_birth' => ['required', 'date_format:Y-m-d']]);

        if ($this->results->blocked($d['student_id'], $request->ip())) {
            return response()->json(['message' => 'Too many attempts. Please wait a minute and try again.'], 429)->header('Cache-Control', 'no-store');
        }

        $students = $this->results->enrollments($d['student_id'], $d['date_of_birth']);
        $data = $students->isEmpty() ? null : $answer($students, $d);

        if ($data === null) {
            $this->results->missed($d['student_id'], $request->ip());

            return response()->json(['message' => $none], 404)->header('Cache-Control', 'no-store');
        }

        return response()->json($request->cookie('publicLang') === 'bn' ? $this->bangla($data) : $data)->header('Cache-Control', 'no-store');
    }

    /** the answer for one exam */
    public function fetch(Request $request)
    {
        return $this->reply($request, ['exam' => ['required', 'integer']], 'No published result matches these details. Check the exam, student ID and date of birth.', function (Collection $students, array $d) {
            $row = $this->results->results($students, (int) $d['exam'])->first();

            return $row ? $this->card($row, $students[$row->student_id]) : null;
        });
    }

    /** every published exam of a year (the newest unless asked for another) */
    public function fetchAcademic(Request $request)
    {
        return $this->reply($request, ['year' => ['nullable', 'string', 'max:9']], 'No published result matches these details. Check the student ID and date of birth.', function (Collection $students, array $d) {
            $years = $this->results->years($students);

            if (! $years) {
                return null;
            }

            $year = in_array($d['year'] ?? null, $years, true) ? $d['year'] : $years[0];

            return ['years' => $years, 'year' => $year, 'results' => $this->results->results($students, null, $year)->map(fn ($r) => $this->card($r, $students[$r->student_id]))->all()];
        });
    }

    /** the published class tests of a year, a page at a time */
    public function fetchClassTests(Request $request)
    {
        $rules = ['year' => ['nullable', 'string', 'max:9'], 'subject' => ['nullable', 'integer'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000']];

        return $this->reply($request, $rules, 'No published class test matches these details. Check the student ID and date of birth.', function (Collection $students, array $d) {
            $choices = $this->results->testChoices($students);

            if ($choices->isEmpty()) {
                return null;
            }

            $years = $choices->pluck('year')->map(fn ($y) => (string) $y)->unique()->values()->all();
            $year = in_array($d['year'] ?? null, $years, true) ? $d['year'] : $years[0];
            $subjects = $choices->where('year', $year)->map(fn ($c) => ['id' => $c->subject_id, 'name' => $c->subject])->values();
            $subject = $subjects->contains('id', (int) ($d['subject'] ?? 0)) ? (int) $d['subject'] : null;
            $page = $this->results->tests($students, $year, $subject);
            $first = collect($page->items())->first();
            $student = $first ? $students[$first->student_id] : $students->first();

            return [
                'student' => ['name' => $student->name, 'name_bn' => $student->name_bn, 'code' => $student->code, 'roll' => $student->roll, 'class' => $first ? $this->label($first) : ''],
                'years' => $years, 'year' => $year, 'subjects' => $subjects->all(), 'subject' => $subject ?? '',
                'tests' => array_map(fn ($t) => [
                    'id' => $t->id, 'title' => $t->title, 'subject' => $t->subject, 'date' => substr($t->date, 0, 10), 'full' => (float) $t->full_marks, 'absent' => (bool) $t->absent,
                    'mark' => $t->marks === null ? null : (float) $t->marks, 'highest' => $t->highest === null ? null : (float) $t->highest, 'position' => $t->position === null ? null : (int) $t->position,
                ], $page->items()),
                'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total(),
            ];
        });
    }

    /** one exam's result as the page shows it */
    private function card(object $row, object $student): array
    {
        return [
            'student' => ['name' => $student->name, 'name_bn' => $student->name_bn, 'code' => $student->code, 'roll' => $student->roll, 'class' => $this->label($row), 'exam' => $row->exam, 'year' => $row->year],
            'subjects' => array_map(fn ($c) => ['name' => $c['subject'], 'full' => $c['full'], 'mark' => $c['mark'], 'grade' => $c['grade'], 'point' => $c['point'], 'absent' => $c['absent'], 'optional' => $c['optional']], json_decode($row->data, true)['cells']),
            'summary' => ['total' => (float) $row->total, 'full' => (float) $row->full_marks, 'percent' => $row->percent === null ? null : (float) $row->percent, 'gpa' => $row->gpa === null ? null : (float) $row->gpa,
                'grade' => $row->grade, 'status' => $row->status, 'position' => $row->position],
        ];
    }

    /** Classes, exams, tests and subjects in Bangla. A child's name is never sent out to be translated: the office's own Bangla or as it is. */
    private function bangla(array $answer): array
    {
        $texts = [];
        $this->words($answer, function (string $text) use (&$texts) {
            array_push($texts, ...Translator::segments($text));

            return $text;
        });
        [$known, $waiting] = Translator::lookup($texts);
        // the visitor is waiting for this answer, so what is new is asked for now (by one visitor at a time)
        if ($waiting && Translator::fill(40)) {
            [$known] = Translator::lookup($texts);
        }

        $this->words($answer, fn (string $text) => Translator::apply($text, $known));

        return $answer;
    }

    private function words(array &$node, \Closure $change, string $in = ''): void
    {
        foreach ($node as $key => &$value) {
            if (is_array($value)) {
                $this->words($value, $change, is_int($key) ? $in : $key);
            } elseif (is_string($value) && (in_array($key, ['class', 'exam', 'title', 'subject'], true) || ($key === 'name' && $in === 'subjects'))) {
                $value = $change($value);
            }
        }
    }
}
