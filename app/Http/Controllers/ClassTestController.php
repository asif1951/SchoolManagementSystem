<?php

namespace App\Http\Controllers;

use App\Models\ClassTest;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AcademicCalendar;
use App\Services\ClassTests;
use App\Services\Homework\HomeworkService;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Class tests and their marks. */
class ClassTestController extends Controller
{
    public function __construct(private ClassTests $tests, private HomeworkService $classNames)
    {
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->canDo('classtest.own') || $user->canDo('classtest.manage'), 403);

        return $user;
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    public function index(Request $request)
    {
        $user = $this->user($request);
        $manages = ClassTests::manages($user);
        $f = [
            'class' => $request->integer('class') ?: null,
            'subject' => $request->integer('subject') ?: null,
            'teacher' => $manages ? ($request->integer('teacher') ?: null) : null,
            'state' => in_array($request->input('state'), ['pending', 'done'], true) ? $request->input('state') : null,
            'website' => in_array($request->input('website'), ['yes', 'no'], true) ? $request->input('website') : null,
            'from' => $this->date($request->input('from')),
            'to' => $this->date($request->input('to')),
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
        ];
        $me = $user->employeeId();
        $mine = fn () => DB::table('class_tests as t')->when(! $manages, fn ($q) => $q->where('t.teacher_id', $me));
        // students of the class still without a mark or an "absent"
        $missing = 'EXISTS (SELECT 1 FROM students st WHERE st.class_id = t.class_id AND st.status = ? AND st.deleted_at IS NULL
            AND NOT EXISTS (SELECT 1 FROM class_test_marks m WHERE m.class_test_id = t.id AND m.student_id = st.id))';

        $query = $mine()
            ->leftJoin('subjects as s', 's.id', '=', 't.subject_id')->leftJoin('employees as e', 'e.id', '=', 't.teacher_id')
            ->when($f['class'], fn ($q) => $q->where('t.class_id', $f['class']))
            ->when($f['subject'], fn ($q) => $q->where('t.subject_id', $f['subject']))
            ->when($f['teacher'], fn ($q) => $q->where('t.teacher_id', $f['teacher']))
            ->when($f['from'], fn ($q) => $q->where('t.date', '>=', $f['from']))
            ->when($f['to'], fn ($q) => $q->where('t.date', '<=', $f['to']))
            ->when($f['search'] !== '', fn ($q) => $q->where('t.title', 'like', '%' . addcslashes($f['search'], '%_\\') . '%'))
            ->when($f['state'] === 'pending', fn ($q) => $q->whereRaw($missing, ['active']))
            ->when($f['state'] === 'done', fn ($q) => $q->whereRaw("NOT {$missing}", ['active']))
            ->when($f['website'], fn ($q, $v) => $v === 'yes' ? $q->whereNotNull('t.published_at') : $q->whereNull('t.published_at'))
            ->orderByDesc('t.date')->orderByDesc('t.id')
            ->select('t.id', 't.title', 't.date', 't.full_marks', 't.published_at', 't.class_id', 's.name as subject', 'e.name_en as teacher');

        $page = Lists::page($query, 20);
        $stats = $this->tests->stats($page->getCollection());
        $classes = $this->classNames->classes($mine()->distinct()->pluck('t.class_id')->all());

        $page->through(fn ($t) => [
            'id' => $t->id, 'title' => $t->title, 'date' => substr($t->date, 0, 10), 'full' => (float) $t->full_marks,
            'class' => $classes[$t->class_id]['label'] ?? '?', 'subject' => $t->subject, 'teacher' => $t->teacher, 'published' => $t->published_at !== null,
        ] + $stats[$t->id]);

        return Inertia::render('ClassTest/Index', [
            'manages' => $manages,
            'today' => AcademicCalendar::today(),
            'options' => $this->tests->options($user),
            'filters' => array_map(fn ($v) => $v ?? '', $f),
            'rows' => $page,
            'classes' => collect($classes)->map(fn ($c, $id) => ['id' => $id, 'label' => $c['label']])
                ->sort(fn ($a, $b) => SchoolClass::compareNames($a['label'], $b['label']))->values(),
            'subjects' => $mine()->join('subjects as s', 's.id', '=', 't.subject_id')->distinct()->orderBy('s.name')->get(['s.id', 's.name']),
            'teachers' => $manages ? \App\Models\Hr\Employee::teacherOptions()->all() : [],
        ]);
    }

    private function details(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'date' => ['required', 'date_format:Y-m-d'],
            'full_marks' => ['required', 'numeric', 'gt:0', 'max:1000'],
        ], ['title.required' => 'Give the test a name.', 'full_marks.required' => 'Write the full marks.']);
    }

    public function store(Request $request)
    {
        $user = $this->user($request);
        $d = $this->details($request) + $request->validate(['class_id' => ['required', 'integer'], 'subject_id' => ['required', 'integer']]);
        $test = $this->tests->create($user, $d);

        return redirect()->route('class-tests.show', $test->id)->with('success', 'Class test created. Now write the marks.');
    }

    public function show(Request $request, ClassTest $test)
    {
        $user = $this->user($request);
        abort_unless($this->tests->mayChange($user, $test), 403);
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 60);

        return Inertia::render('ClassTest/Marks', [
            'test' => [
                'id' => $test->id, 'title' => $test->title, 'date' => $test->date->toDateString(), 'full' => $test->full_marks, 'published' => $test->published_at !== null,
                'class' => $this->classNames->classes([$test->class_id])[$test->class_id]['label'] ?? '?',
                'subject' => DB::table('subjects')->where('id', $test->subject_id)->value('name'),
            ],
            'search' => $search,
            'stats' => $this->tests->stats([$test])[$test->id],
            'students' => $this->tests->sheet($test, $search),
        ]);
    }

    /** what the result page and its print say about the test */
    private function heading(ClassTest $test): array
    {
        return [
            'class' => $this->classNames->classes([$test->class_id])[$test->class_id]['label'] ?? '?',
            'subject' => DB::table('subjects')->where('id', $test->subject_id)->value('name'),
        ];
    }

    public function result(Request $request, ClassTest $test)
    {
        abort_unless($this->tests->mayChange($this->user($request), $test), 403);
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 60);

        return Inertia::render('ClassTest/Result', [
            'test' => ['id' => $test->id, 'title' => $test->title, 'date' => $test->date->toDateString(), 'full' => $test->full_marks, 'published' => $test->published_at !== null] + $this->heading($test),
            'search' => $search,
            'stats' => $this->tests->stats([$test])[$test->id],
            'students' => Lists::page($this->tests->ranking($test, $search), ClassTests::SHEET_SIZE)->through(ClassTests::resultRow(...)),
        ]);
    }

    public function printResult(Request $request, ClassTest $test, \App\Services\TabulationBuilder $school)
    {
        abort_unless($this->tests->mayChange($this->user($request), $test), 403);
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view('print.class-test-result', $this->heading($test) + [
            'test' => $test, 'rows' => $this->tests->ranking($test)->get()->map(ClassTests::resultRow(...)),
            'school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'],
            'asked' => $asked, 'orientation' => $asked === 'auto' ? 'portrait' : $asked,
        ]);
    }

    public function update(Request $request, ClassTest $test)
    {
        $this->tests->update($this->user($request), $test, $this->details($request));

        return back()->with('success', 'The class test was saved.');
    }

    /** puts the marks on the website (Result → Class Test Result) or takes them off */
    public function publish(Request $request, ClassTest $test)
    {
        abort_unless($this->tests->mayChange($this->user($request), $test), 403);
        $publish = $request->validate(['published' => ['required', 'boolean']])['published'];

        if ($publish && ! DB::table('class_test_marks')->where('class_test_id', $test->id)->exists()) {
            return back()->with('error', 'Enter the marks first, then publish.');
        }

        $test->forceFill(['published_at' => $publish ? ($test->published_at ?? now()) : null])->save();

        return back()->with('success', $publish ? 'Published: students can now see their marks on the website.' : 'Taken off the website.');
    }

    public function marks(Request $request, ClassTest $test)
    {
        $user = $this->user($request);
        $d = $request->validate([
            'rows' => ['required', 'array', 'max:' . ClassTests::SHEET_SIZE],
            'rows.*.student_id' => ['required', 'integer', 'distinct'],
            'rows.*.mark' => ['nullable', 'numeric'],
            'rows.*.absent' => ['nullable', 'boolean'],
        ]);
        $saved = $this->tests->saveMarks($user, $test, $d['rows']);

        return response()->json(['saved' => $saved, 'stats' => $this->tests->stats([$test])[$test->id]]);
    }

    public function destroy(Request $request, ClassTest $test)
    {
        abort_unless($this->tests->mayChange($this->user($request), $test), 403);
        $test->delete();

        return redirect()->route('class-tests')->with('success', 'The class test was deleted.');
    }
}
