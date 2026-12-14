<?php

namespace App\Http\Controllers;

use App\Models\Homework;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AcademicCalendar;
use App\Services\Homework\HomeworkService;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Homework, given day by day from the class routine. */
class HomeworkController extends Controller
{
    public function __construct(private HomeworkService $homework)
    {
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->canDo('homework.own') || $user->canDo('homework.manage'), 403);

        return $user;
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    public function index(Request $request, AcademicCalendar $calendar)
    {
        $user = $this->user($request);
        $today = AcademicCalendar::today();
        $date = $this->date($request->input('date')) ?? $today;
        $manages = HomeworkService::manages($user);
        $status = in_array($request->input('status'), ['pending', 'given'], true) ? $request->input('status') : '';
        $filters = ['teacher' => $manages ? ($request->integer('teacher') ?: null) : null, 'class' => $request->integer('class') ?: null,
            'subject' => $request->integer('subject') ?: null, 'status' => $status];
        $day = $calendar->day($date);
        $data = $this->homework->day($user, $date, $filters, $request->integer('page', 1));
        $paging = $data['paging'];
        // the same pager as the other lists of the system: its links keep the date and the filters
        $pager = (new LengthAwarePaginator($data['cards'], $paging['count'], $paging['per_page'], $paging['page'],
            ['path' => route('homework'), 'query' => $request->except('page')]))->toArray();
        unset($data['paging'], $pager['data']);

        return Inertia::render('Homework/Index', [
            'date' => $date,
            'today' => $today,
            'closed' => $day['working'] ? null : $day['reason'],
            'manages' => $manages,
            'hasRecord' => $user->employeeId() > 0,
            'teachers' => $manages ? \App\Models\Hr\Employee::teacherOptions()->all() : [],
            'filters' => $filters,
            ...$data,
            'pager' => $pager,
        ]);
    }

    /** everything given so far */
    public function history(Request $request)
    {
        $user = $this->user($request);
        $manages = HomeworkService::manages($user);
        $f = [
            'class' => $request->integer('class') ?: null,
            'subject' => $request->integer('subject') ?: null,
            'teacher' => $manages ? ($request->integer('teacher') ?: null) : null,
            'from' => $this->date($request->input('from')),
            'to' => $this->date($request->input('to')),
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
        ];
        $me = $user->employeeId();

        // a teacher's list is their own
        $mine = fn () => DB::table('homeworks as h')->when(! $manages, fn ($q) => $q->where('h.teacher_id', $me));

        $query = $mine()
            ->leftJoin('subjects as s', 's.id', '=', 'h.subject_id')->leftJoin('employees as e', 'e.id', '=', 'h.teacher_id')
            ->when($f['class'], fn ($q) => $q->where('h.class_id', $f['class']))
            ->when($f['subject'], fn ($q) => $q->where('h.subject_id', $f['subject']))
            ->when($f['teacher'], fn ($q) => $q->where('h.teacher_id', $f['teacher']))
            ->when($f['from'], fn ($q) => $q->where('h.date', '>=', $f['from']))
            ->when($f['to'], fn ($q) => $q->where('h.date', '<=', $f['to']))
            ->when($f['search'] !== '', fn ($q) => $q->where('h.body', 'like', '%' . addcslashes($f['search'], '%_\\') . '%'))
            ->orderByDesc('h.date')->orderByDesc('h.id')
            ->select('h.id', 'h.date', 'h.due_on', 'h.body', 'h.class_id', 'h.teacher_id', 's.name as subject', 'e.name_en as teacher');

        $page = Lists::page($query, 20);
        $classes = $this->homework->classes($mine()->distinct()->pluck('h.class_id')->all());

        $page->through(fn ($r) => [
            'id' => $r->id, 'date' => substr($r->date, 0, 10), 'due_on' => $r->due_on ? substr($r->due_on, 0, 10) : null, 'body' => $r->body,
            'class' => $classes[$r->class_id]['label'] ?? '?', 'subject' => $r->subject, 'teacher' => $r->teacher,
            'can_delete' => $manages || ((int) $r->teacher_id === $me && $this->homework->open($user, substr($r->date, 0, 10))),
        ]);

        return Inertia::render('Homework/List', [
            'manages' => $manages,
            'filters' => array_map(fn ($v) => $v ?? '', $f),
            'rows' => $page,
            'classes' => collect($classes)->map(fn ($c, $id) => ['id' => $id, 'label' => $c['label']])
                ->sort(fn ($a, $b) => SchoolClass::compareNames($a['label'], $b['label']))->values(),
            'subjects' => $mine()->join('subjects as s', 's.id', '=', 'h.subject_id')->distinct()->orderBy('s.name')->get(['s.id', 's.name']),
            'teachers' => $manages ? \App\Models\Hr\Employee::teacherOptions()->all() : [],
        ]);
    }

    public function save(Request $request)
    {
        $user = $this->user($request);
        $d = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'class_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'body' => ['required', 'string', 'max:2000'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'also' => ['nullable', 'array', 'max:30'],
            'also.*' => ['integer'],
        ], ['body.required' => 'Write the homework first.', 'due_on.after_or_equal' => 'The due date cannot be before the class.']);

        return response()->json(['saved' => $this->homework->save($user, $d)]);
    }

    public function destroy(Request $request, Homework $homework)
    {
        $this->homework->delete($this->user($request), $homework);

        return $request->header('X-Inertia') ? back()->with('success', 'Homework deleted.') : response()->json(['ok' => true]);
    }
}
