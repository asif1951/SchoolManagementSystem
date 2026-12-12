<?php

namespace App\Http\Controllers\Exams;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Services\AcademicCalendar;
use App\Services\RoutineService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Exam Routine: the date and time of every paper of an exam, all classes together or one class.
 * The same rows "Create Exam and Config" fills; here they can be read, filtered and changed one by one.
 * A paper set on an off day (weekly off or a calendar holiday) is flagged. Filtering and paging on the server.
 */
class RoutineController extends Controller
{
    public function __construct(private AcademicCalendar $calendar)
    {
    }

    private function fail(string $message, string $field = 'date'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function index(Request $request)
    {
        $user = $this->need($request, 'exams.manage', 'exams.publish', 'results.view');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user, 'results.view');
        $selected = $this->chosen($request, collect($props['classes'])->pluck('id'), $class?->id);

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('date')) ? $request->input('date') : '';
        $term = trim((string) $request->input('q'));
        $allowed = $exam ? collect($props['classes'])->pluck('id') : collect();

        $query = DB::table('exam_schedules as es')
            ->join('subjects as s', 's.id', '=', 'es.subject_id')
            ->join('classes as c', 'c.id', '=', 'es.class_id')
            ->where('es.exam_id', $exam?->id ?? 0)
            ->whereIn('es.class_id', $allowed)
            ->when($selected, fn ($q) => $q->whereIn('es.class_id', $selected))
            ->when($date !== '', fn ($q) => $q->whereDate('es.date', $date))
            ->when($term !== '', fn ($q) => $q->where('s.name', 'like', "%{$term}%"))
            ->orderBy('es.date')->orderByRaw('es.starts_at IS NULL, es.starts_at')
            ->orderByClass('c.class_name')->orderBy('c.section')->orderBy('s.name')
            ->select(['es.id', 'es.class_id', 'es.subject_id', 'es.date', 'es.starts_at', 'es.ends_at', 's.name as subject',
                      'c.class_name', 'c.class_title', 'c.section', 'c.section_title']);

        $paged = $query->paginate(20)->withQueryString()->onEachSide(1);
        $paged->setCollection($paged->getCollection()->map(function ($r) {
            $d = Carbon::parse($r->date);
            $day = $this->calendar->day($d->toDateString(), (int) $r->class_id);

            return [
                'id' => $r->id, 'class_id' => (int) $r->class_id, 'subject_id' => (int) $r->subject_id,
                'date' => $d->toDateString(), 'date_label' => $d->format('d M Y'), 'weekday' => RoutineService::DAYS[$d->dayOfWeek]['en'],
                'starts_at' => $r->starts_at, 'ends_at' => $r->ends_at, 'time' => $this->time($r->starts_at, $r->ends_at),
                'class' => $this->label($r), 'subject' => $r->subject,
                'off' => $day['working'] ? null : $day['reason'],
            ];
        }));

        $manage = $user->canDo('exams.manage');
        $classes = $exam ? $this->examClasses($user, $exam, 'results.view') : collect();

        $view = $request->input('view') === 'list' ? 'list' : 'class';

        return Inertia::render('Exams/Routine', $props + [
            'view' => $view,
            'sheets' => $view === 'class' && $exam ? $this->sheets($request, $exam, $classes, $selected, $date, $term) : null,
            // the classes the sheets page through (to jump to one), and the school's name, address and logo for the paper's head
            'order' => $view === 'class' && $exam ? ($selected ? $classes->whereIn('id', $selected) : $classes)->map(fn ($c) => $this->label($c))->values()->all() : [],
            'school' => $view === 'class' && $exam ? $this->paperHead() : null,
            'rows' => $paged,
            'filters' => ['date' => $date, 'q' => $term],
            'selected' => $selected,
            'stats' => $exam ? $this->stats($exam, $selected ? collect($selected) : $allowed) : null,
            // papers that already have a date, so "Add paper" can offer to change them instead of making a second one
            'scheduled' => $manage && $exam ? $this->scheduled($exam, $allowed) : (object) [],
            // the subjects each class offers, for adding a paper (only for those who may)
            'subjects' => $manage ? $classes->mapWithKeys(fn ($c) => [$c->id => collect($c->subjectPlan())->map(fn ($s) => ['id' => (int) $s['subject_id'], 'name' => $s['name']])->values()->all()]) : (object) [],
            'can' => ['manage' => $manage],
        ]);
    }

    /**
     * The class-wise routine: one sheet per class (one class a page, paged on the server) with every paper of the class in
     * date order, the subjects still without a date, and the off days flagged.
     */
    private function sheets(Request $request, Exam $exam, $classes, array $selected, string $date, string $term): LengthAwarePaginator
    {
        $ordered = $selected ? $classes->whereIn('id', $selected)->values() : $classes->values();
        $per = 1;
        $page = max(1, $request->integer('cpage', 1));
        $slice = $ordered->slice(($page - 1) * $per, $per)->values();

        $papers = DB::table('exam_schedules as es')->join('subjects as s', 's.id', '=', 'es.subject_id')
            ->where('es.exam_id', $exam->id)->whereIn('es.class_id', $slice->pluck('id'))
            ->when($date !== '', fn ($q) => $q->whereDate('es.date', $date))
            ->when($term !== '', fn ($q) => $q->where('s.name', 'like', "%{$term}%"))
            ->orderBy('es.date')->orderByRaw('es.starts_at IS NULL, es.starts_at')->orderBy('s.name')
            ->get(['es.id', 'es.class_id', 'es.subject_id', 'es.date', 'es.starts_at', 'es.ends_at', 's.name'])
            ->groupBy('class_id');
        $dated = DB::table('exam_schedules')->where('exam_id', $exam->id)->whereIn('class_id', $slice->pluck('id'))->get(['class_id', 'subject_id'])->groupBy('class_id');

        $items = $slice->map(function (SchoolClass $class) use ($papers, $dated) {
            $rows = collect($papers->get($class->id, []))->map(function ($r) use ($class) {
                $d = Carbon::parse($r->date);
                $day = $this->calendar->day($d->toDateString(), $class->id);

                return [
                    'id' => $r->id, 'subject_id' => (int) $r->subject_id, 'subject' => $r->name, 'date' => $d->toDateString(), 'date_label' => $d->format('d M Y'),
                    'weekday' => RoutineService::DAYS[$d->dayOfWeek]['en'], 'starts_at' => $r->starts_at, 'ends_at' => $r->ends_at,
                    'time' => $this->time($r->starts_at, $r->ends_at), 'off' => $day['working'] ? null : $day['reason'],
                ];
            })->values()->all();

            $have = collect($dated->get($class->id, []))->pluck('subject_id')->map(fn ($i) => (int) $i)->all();
            $plan = collect($class->subjectPlan());

            return [
                'class_id' => $class->id, 'class' => $this->label($class), 'shift' => $class->shift_name, 'rows' => $rows,
                'total' => $plan->count(), 'dated' => count($have),
                'missing' => $plan->reject(fn ($s) => in_array((int) $s['subject_id'], $have, true))->pluck('name')->values()->all(),
                'first' => $rows ? $rows[0]['date_label'] : null, 'last' => $rows ? end($rows)['date_label'] : null,
            ];
        })->all();

        return (new LengthAwarePaginator($items, $ordered->count(), $per, $page, ['path' => $request->url(), 'pageName' => 'cpage']))->withQueryString()->onEachSide(1);
    }

    private function paperHead(): array
    {
        $s = app(\App\Services\TabulationBuilder::class)->school();

        return ['name' => $s['name'], 'address' => $s['address'], 'phone' => $s['phone'], 'color' => $s['color'], 'logo' => $s['logo'] ? '/storage/' . ltrim($s['logo'], '/') : null];
    }

    // ------------------------------------------------------------------
    // create the whole routine of one class on one page
    // ------------------------------------------------------------------

    public function create(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user);

        $papers = [];
        $window = null;
        $off = [];
        $busy = [];
        $sources = [];

        if ($exam && $class) {
            $saved = DB::table('exam_schedules')->where('exam_id', $exam->id)->where('class_id', $class->id)->get()->keyBy('subject_id');
            $papers = collect($class->subjectPlan())->map(function ($s) use ($saved) {
                $r = $saved->get($s['subject_id']);

                return [
                    'subject_id' => (int) $s['subject_id'], 'name' => $s['name'], 'optional' => (bool) ($s['is_optional'] ?? false),
                    'date' => $r ? Carbon::parse($r->date)->toDateString() : '',
                    'starts_at' => $r && $r->starts_at ? substr($r->starts_at, 0, 5) : '', 'ends_at' => $r && $r->ends_at ? substr($r->ends_at, 0, 5) : '',
                ];
            })->values()->all();

            // the days the calendar on screen covers: the exam's own dates (or the next weeks), widened to any date already set
            $dates = $saved->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString());
            $from = Carbon::parse($exam->starts_on ?? $dates->min() ?? now('Asia/Dhaka'))->subDays(7);
            $to = Carbon::parse($exam->ends_on ?? $dates->max() ?? $from->copy()->addDays(40))->addDays(14);
            $dates->isNotEmpty() && $dates->min() < $from->toDateString() && $from = Carbon::parse($dates->min())->subDays(3);
            $dates->isNotEmpty() && $dates->max() > $to->toDateString() && $to = Carbon::parse($dates->max())->addDays(3);
            $from->diffInDays($to) < 35 && $to = $from->copy()->addDays(35);
            $from->diffInDays($to) > 150 && $to = $from->copy()->addDays(150);

            $window = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
            $off = $this->offDaysOf($window['from'], $window['to'], $class->id);
            $busy = $this->busyOf($exam, $class->id, $window['from'], $window['to']);
            $sources = $this->sourcesOf($user, $exam, $class->id);
        }

        return Inertia::render('Exams/RoutineCreate', $props + [
            'papers' => $papers, 'window' => $window, 'off' => (object) $off, 'busy' => (object) $busy, 'sources' => $sources,
            'examDates' => $exam ? ['from' => $exam->starts_on?->toDateString(), 'to' => $exam->ends_on?->toDateString()] : null,
        ]);
    }

    /** date => reason, for the days of a range with no school for the class */
    private function offDaysOf(string $from, string $to, int $classId): array
    {
        return collect($this->calendar->daysFor($from, $to, $classId))->reject(fn ($d) => $d['working'])->map(fn ($d) => $d['reason'] ?: 'Off day')->all();
    }

    /**
     * date => the papers other classes of the same exam have that day: [{class, papers: ["Bangla 10:00–12:00", …]}].
     * One query for the whole range, so the page can show at once who else sits an exam on a day.
     */
    private function busyOf(Exam $exam, int $classId, string $from, string $to): array
    {
        $rows = DB::table('exam_schedules as es')->join('subjects as s', 's.id', '=', 'es.subject_id')
            ->where('es.exam_id', $exam->id)->where('es.class_id', '!=', $classId)->whereBetween('es.date', [$from, $to])
            ->orderBy('es.date')->orderByRaw('es.starts_at IS NULL, es.starts_at')
            ->get(['es.class_id', 'es.date', 'es.starts_at', 'es.ends_at', 's.name']);
        if ($rows->isEmpty()) {
            return [];
        }

        $labels = SchoolClass::query()->whereIn('id', $rows->pluck('class_id')->unique())->get()->sort([SchoolClass::class, 'compare'])
            ->mapWithKeys(fn ($c) => [$c->id => $this->label($c)]);
        $clock = fn ($r) => $r->starts_at ? ' ' . substr($r->starts_at, 0, 5) . ($r->ends_at ? '–' . substr($r->ends_at, 0, 5) : '') : '';

        return $rows->groupBy(fn ($r) => Carbon::parse($r->date)->toDateString())->map(function ($day) use ($labels, $clock) {
            $byClass = $day->groupBy('class_id');

            return $labels->keys()->filter(fn ($id) => $byClass->has($id))->map(fn ($id) => [
                'class' => $labels[$id], 'papers' => $byClass[$id]->map(fn ($r) => $r->name . $clock($r))->values()->all(),
            ])->values()->all();
        })->all();
    }

    /**
     * the other classes of the exam to copy a routine from: they already have a routine and offer exactly the same
     * subjects as this class (same subjects, same total), so every paper has a place. [{id, label, count}] in school order
     */
    private function sourcesOf($user, Exam $exam, int $classId): array
    {
        $counts = DB::table('exam_schedules')->where('exam_id', $exam->id)->where('class_id', '!=', $classId)->groupBy('class_id')->selectRaw('class_id, COUNT(*) n')->pluck('n', 'class_id');
        if ($counts->isEmpty()) {
            return [];
        }

        $offered = DB::table('class_subjects')->whereIn('class_id', $counts->keys()->push($classId))->get(['class_id', 'subject_id'])
            ->groupBy('class_id')->map(fn ($r) => $r->pluck('subject_id')->map(fn ($i) => (int) $i)->unique()->sort()->values()->all());
        $mine = $offered->get($classId, []);

        return $this->examClasses($user, $exam)->filter(fn ($c) => $counts->has($c->id) && $mine && ($offered->get($c->id, []) === $mine))
            ->map(fn ($c) => ['id' => $c->id, 'label' => $this->label($c), 'count' => (int) $counts[$c->id]])->values()->all();
    }

    /** the papers of one class, for copying them into another class's form */
    public function source(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $request->validate(['exam_id' => ['required', 'integer'], 'class_id' => ['required', 'integer']]);
        $exam = Exam::findOrFail($d['exam_id']);
        $this->examClasses($user, $exam)->firstWhere('id', (int) $d['class_id']) ?? abort(403);

        return response()->json(DB::table('exam_schedules')->where('exam_id', $exam->id)->where('class_id', $d['class_id'])
            ->get(['subject_id', 'date', 'starts_at', 'ends_at'])
            ->map(fn ($r) => ['subject_id' => (int) $r->subject_id, 'date' => Carbon::parse($r->date)->toDateString(),
                'starts_at' => $r->starts_at ? substr($r->starts_at, 0, 5) : '', 'ends_at' => $r->ends_at ? substr($r->ends_at, 0, 5) : ''])->values());
    }

    /** asked by the page for dates outside the days it already knows: which are off for the class, and who else has an exam */
    public function days(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $request->validate(['exam_id' => ['required', 'integer'], 'class_id' => ['required', 'integer', 'exists:classes,id'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $exam = Exam::findOrFail($d['exam_id']);
        $this->examClasses($user, $exam)->firstWhere('id', (int) $d['class_id']) ?? abort(403);

        return response()->json([
            'off' => (object) $this->offDaysOf($d['from'], $d['to'], (int) $d['class_id']),
            'busy' => (object) $this->busyOf($exam, (int) $d['class_id'], $d['from'], $d['to']),
        ]);
    }

    /** save the papers of one class together: every subject that has a date is added or changed, the rest is left as it is */
    public function bulk(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $request->validate([
            'exam_id' => ['required', 'integer'], 'class_id' => ['required', 'integer'],
            'papers' => ['required', 'array', 'min:1', 'max:80'],
            'papers.*.subject_id' => ['required', 'integer', 'distinct'],
            'papers.*.date' => ['nullable', 'date_format:Y-m-d'],
            'papers.*.starts_at' => ['nullable', 'date_format:H:i'],
            'papers.*.ends_at' => ['nullable', 'date_format:H:i'],
        ]);

        $exam = Exam::findOrFail($d['exam_id']);
        $class = $this->examClasses($user, $exam)->firstWhere('id', (int) $d['class_id']) ?? abort(403);
        $plan = collect($class->subjectPlan())->keyBy('subject_id');
        $names = $plan->map(fn ($s) => $s['name']);

        $rows = [];                                   // position in the request => a paper that has a date
        foreach ($d['papers'] as $i => $p) {
            $plan->has((int) $p['subject_id']) || $this->fail('This class does not offer that subject.', "papers.{$i}.date");
            if (empty($p['date'])) {
                continue;
            }
            $from = $p['starts_at'] ?? null;
            $to = $p['ends_at'] ?? null;
            $from && $to && $to <= $from && $this->fail("{$names[$p['subject_id']]}: a paper must end after it starts.", "papers.{$i}.ends_at");
            $rows[$i] = ['subject_id' => (int) $p['subject_id'], 'date' => $p['date'], 'starts_at' => $from ?: null, 'ends_at' => $to ?: null];
        }
        $rows || $this->fail('Give at least one subject a date.', 'papers');

        // papers already saved for subjects this request does not touch also count when looking for two at the same time
        $others = DB::table('exam_schedules')->where('exam_id', $exam->id)->where('class_id', $class->id)
            ->whereNotIn('subject_id', collect($rows)->pluck('subject_id'))->get(['subject_id', 'date', 'starts_at', 'ends_at'])
            ->map(fn ($k) => ['subject_id' => (int) $k->subject_id, 'date' => Carbon::parse($k->date)->toDateString(), 'starts_at' => substr((string) $k->starts_at, 0, 5), 'ends_at' => substr((string) $k->ends_at, 0, 5)])
            ->all();

        foreach ($rows as $i => $r) {
            if ($r['starts_at'] && $r['ends_at']) {
                foreach ($others as $o) {
                    if ($o['date'] === $r['date'] && $o['starts_at'] && $o['ends_at'] && $r['starts_at'] < $o['ends_at'] && $o['starts_at'] < $r['ends_at']
                        && ! $this->differentGroups($class, $r['subject_id'], $o['subject_id'])) {
                        $this->fail("{$names[$r['subject_id']]} overlaps {$names[$o['subject_id']]} on " . Carbon::parse($r['date'])->format('d M') . '.', "papers.{$i}.starts_at");
                    }
                }
            }
            $others[] = $r;
        }

        $offDays = 0;
        DB::transaction(function () use ($rows, $exam, $class, &$offDays) {
            foreach ($rows as $r) {
                DB::table('exam_schedules')->updateOrInsert(
                    ['exam_id' => $exam->id, 'class_id' => $class->id, 'subject_id' => $r['subject_id']],
                    ['date' => $r['date'], 'starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at'], 'updated_at' => now()],
                );
                $this->calendar->day($r['date'], $class->id)['working'] || $offDays++;
            }
        });
        AuditLog::record($exam, 'exam.routine.bulk', ['class' => $class->id, 'papers' => count($rows)], $user->id);

        $msg = 'Routine of ' . $this->label($class) . ' saved: ' . count($rows) . ' subject' . (count($rows) === 1 ? '' : 's') . '.';
        $offDays && $msg .= " Note: {$offDays} " . ($offDays === 1 ? 'paper falls' : 'papers fall') . ' on an off day.';

        return redirect()->route('exam.routine', ['exam' => $exam->id, 'classes' => [$class->id], 'view' => 'class'])->with('success', $msg);
    }

    /** take every paper of one class off the routine */
    public function destroyClass(Request $request, int $class)
    {
        $user = $this->need($request, 'exams.manage');
        $exam = Exam::findOrFail((int) $request->validate(['exam_id' => ['required', 'integer']])['exam_id']);
        $school = $this->examClasses($user, $exam)->firstWhere('id', $class) ?? abort(403);

        $n = DB::table('exam_schedules')->where('exam_id', $exam->id)->where('class_id', $class)->delete();
        AuditLog::record($exam, 'exam.routine.cleared', ['class' => $class, 'papers' => $n], $user->id);

        return back()->with('success', "The routine of {$this->label($school)} was cleared ({$n} paper" . ($n === 1 ? '' : 's') . ').');
    }

    /** the classes ticked on the screen (classes[]; the old single class= still works), only those the user may see */
    private function chosen(Request $request, $allowed, ?int $single): array
    {
        $ids = collect((array) $request->input('classes', []))->map(fn ($i) => (int) $i)->when($single, fn ($c) => $c->push($single))->unique()->values();
        $ids->diff($allowed->map(fn ($i) => (int) $i))->isNotEmpty() && abort(403);

        return $ids->all();
    }

    /** class id => subject id => its schedule row */
    private function scheduled(Exam $exam, $classIds): array
    {
        return DB::table('exam_schedules')->where('exam_id', $exam->id)->whereIn('class_id', $classIds)
            ->get(['id', 'class_id', 'subject_id', 'date', 'starts_at', 'ends_at'])
            ->groupBy('class_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($r) => [$r->subject_id => [
                'id' => $r->id, 'date' => Carbon::parse($r->date)->toDateString(), 'date_label' => Carbon::parse($r->date)->format('d M Y'),
                'starts_at' => $r->starts_at ? substr($r->starts_at, 0, 5) : '', 'ends_at' => $r->ends_at ? substr($r->ends_at, 0, 5) : '',
            ]])->all())->all();
    }

    /**
     * Print: one page per class (class-wise). One class when chosen, else every class of the exam the user may see.
     * Every paper of the class is printed, dated ones in order, subjects still without a date listed at the end.
     */
    public function print(Request $request, \App\Services\TabulationBuilder $school)
    {
        $user = $this->need($request, 'exams.manage', 'exams.publish', 'results.view');
        $exam = Exam::findOrFail($request->integer('exam'));
        $classes = $this->examClasses($user, $exam, 'results.view');

        $ids = $this->chosen($request, $classes->pluck('id'), $request->filled('class') ? $request->integer('class') : null);
        $ids && $classes = $classes->whereIn('id', $ids)->values();

        $schedule = DB::table('exam_schedules as es')->join('subjects as s', 's.id', '=', 'es.subject_id')
            ->where('es.exam_id', $exam->id)->whereIn('es.class_id', $classes->pluck('id'))
            ->orderBy('es.date')->orderByRaw('es.starts_at IS NULL, es.starts_at')->orderBy('s.name')
            ->get(['es.class_id', 'es.subject_id', 'es.date', 'es.starts_at', 'es.ends_at', 's.name'])
            ->groupBy('class_id');

        $sheets = $classes->map(function (SchoolClass $class) use ($schedule) {
            $rows = collect($schedule->get($class->id, []))->map(function ($r) use ($class) {
                $d = Carbon::parse($r->date);
                $day = $this->calendar->day($d->toDateString(), $class->id);

                return ['date' => $d->format('d M Y'), 'weekday' => RoutineService::DAYS[$d->dayOfWeek]['en'], 'time' => $this->time($r->starts_at, $r->ends_at),
                        'subject' => $r->name, 'off' => $day['working'] ? null : $day['reason']];
            })->values()->all();

            $dated = collect($schedule->get($class->id, []))->pluck('subject_id')->map(fn ($i) => (int) $i)->all();
            $missing = collect($class->subjectPlan())->reject(fn ($s) => in_array((int) $s['subject_id'], $dated, true))->pluck('name')->values()->all();

            return ['class' => $this->label($class), 'shift' => $class->shift_name, 'rows' => $rows, 'missing' => $missing];
        });

        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view('print.exam-routine', [
            'sheets' => $sheets, 'exam' => $exam, 'school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'],
            'asked' => $asked, 'orientation' => $asked === 'auto' ? 'portrait' : $asked, 'keep' => $request->except('orientation'),
        ]);
    }

    /** papers with a date, papers still without one, and the first and last day */
    private function stats(Exam $exam, $classIds): array
    {
        $offered = DB::table('class_subjects')->whereIn('class_id', $classIds)->count();
        $row = DB::table('exam_schedules')->where('exam_id', $exam->id)->whereIn('class_id', $classIds)
            ->selectRaw('COUNT(*) n, MIN(date) first, MAX(date) last')->first();

        return [
            'scheduled' => (int) $row->n,
            'missing' => max(0, $offered - (int) $row->n),
            'first' => $row->first ? Carbon::parse($row->first)->format('d M Y') : null,
            'last' => $row->last ? Carbon::parse($row->last)->format('d M Y') : null,
        ];
    }

    private function time(?string $from, ?string $to): string
    {
        $clock = fn ($t) => $t ? Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('h:i A') : null;

        return trim(($clock($from) ?? '') . ($to ? ' – ' . $clock($to) : ''), ' –') ?: '—';
    }

    // ------------------------------------------------------------------
    // add, change, delete one paper
    // ------------------------------------------------------------------

    private function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i'],
        ];
    }

    public function store(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $request->validate($this->rules() + ['exam_id' => ['required', 'integer'], 'class_id' => ['required', 'integer'], 'subject_id' => ['required', 'integer']]);

        $exam = Exam::findOrFail($d['exam_id']);
        $class = $this->examClasses($user, $exam)->firstWhere('id', $d['class_id']) ?? abort(403);
        $subject = collect($class->subjectPlan())->firstWhere('subject_id', $d['subject_id']) ?? $this->fail('This class does not offer that subject.', 'subject_id');

        $key = ['exam_id' => $exam->id, 'class_id' => $class->id, 'subject_id' => $d['subject_id']];
        DB::table('exam_schedules')->where($key)->exists() && $this->fail("{$subject['name']} already has a date in this exam. Change that row instead.", 'subject_id');
        $this->check($class, $exam, (int) $d['subject_id'], $d);

        $id = DB::table('exam_schedules')->insertGetId($key + $this->times($d) + ['created_at' => now(), 'updated_at' => now()]);
        AuditLog::record($exam, 'exam.routine.added', ['schedule' => $id, 'class' => $class->id, 'subject' => $subject['name'], 'date' => $d['date']], $user->id);

        return back()->with('success', "{$subject['name']} for {$this->label($class)} set on " . Carbon::parse($d['date'])->format('d M Y') . '.' . $this->offNote($d['date'], $class->id));
    }

    public function update(Request $request, int $schedule)
    {
        $user = $this->need($request, 'exams.manage');
        [$row, $exam, $class] = $this->row($user, $schedule);
        $d = $request->validate($this->rules());
        $this->check($class, $exam, (int) $row->subject_id, $d, $row->id);

        DB::table('exam_schedules')->where('id', $row->id)->update($this->times($d) + ['updated_at' => now()]);
        AuditLog::record($exam, 'exam.routine.changed', ['schedule' => $row->id, 'before' => [$row->date, $row->starts_at, $row->ends_at], 'after' => [$d['date'], $d['starts_at'] ?? null, $d['ends_at'] ?? null]], $user->id);

        $subject = DB::table('subjects')->where('id', $row->subject_id)->value('name');

        return back()->with('success', "{$subject} for {$this->label($class)} moved to " . Carbon::parse($d['date'])->format('d M Y') . '.' . $this->offNote($d['date'], $class->id));
    }

    public function destroy(Request $request, int $schedule)
    {
        $user = $this->need($request, 'exams.manage');
        [$row, $exam, $class] = $this->row($user, $schedule);
        $subject = DB::table('subjects')->where('id', $row->subject_id)->value('name');

        DB::table('exam_schedules')->where('id', $row->id)->delete();
        AuditLog::record($exam, 'exam.routine.removed', ['schedule' => $row->id, 'class' => $class->id, 'subject' => $subject, 'date' => $row->date], $user->id);

        return back()->with('success', "{$subject} for {$this->label($class)} was taken off the routine.");
    }

    /** a row the user may change: its exam and class (a class outside the user's reach is refused) */
    private function row($user, int $id): array
    {
        $row = DB::table('exam_schedules')->where('id', $id)->first() ?? abort(404);
        $exam = Exam::findOrFail($row->exam_id);
        $class = $this->examClasses($user, $exam)->firstWhere('id', (int) $row->class_id) ?? abort(403);

        return [$row, $exam, $class];
    }

    private function times(array $d): array
    {
        return ['date' => $d['date'], 'starts_at' => $d['starts_at'] ?? null ?: null, 'ends_at' => $d['ends_at'] ?? null ?: null];
    }

    /** the same rules as Create Exam and Config: a paper ends after it starts, and two papers of a class do not overlap */
    private function check(SchoolClass $class, Exam $exam, int $subjectId, array $d, ?int $except = null): void
    {
        $from = $d['starts_at'] ?? null;
        $to = $d['ends_at'] ?? null;
        $from && $to && $to <= $from && $this->fail('A paper must end after it starts.', 'ends_at');

        if (! $from || ! $to) {
            return;
        }

        $others = DB::table('exam_schedules as es')->join('subjects as s', 's.id', '=', 'es.subject_id')
            ->where('es.exam_id', $exam->id)->where('es.class_id', $class->id)->whereDate('es.date', $d['date'])
            ->when($except, fn ($q) => $q->where('es.id', '!=', $except))
            ->whereNotNull('es.starts_at')->whereNotNull('es.ends_at')
            ->get(['es.subject_id', 'es.starts_at', 'es.ends_at', 's.name']);

        foreach ($others as $o) {
            if ($from < substr($o->ends_at, 0, 5) && substr($o->starts_at, 0, 5) < $to && ! $this->differentGroups($class, $subjectId, (int) $o->subject_id)) {
                $this->fail("It overlaps {$o->name} (" . $this->time($o->starts_at, $o->ends_at) . ') of the same class.', 'starts_at');
            }
        }
    }

    /** subjects limited to different study groups, or two optional subjects, may share a time (as in Create Exam and Config) */
    private function differentGroups(SchoolClass $class, int $a, int $b): bool
    {
        $plan = collect($class->subjectPlan())->keyBy('subject_id');
        $x = $plan[$a]['group_ids'] ?? [];
        $y = $plan[$b]['group_ids'] ?? [];

        return ($x && $y && ! array_intersect($x, $y)) || (($plan[$a]['is_optional'] ?? false) && ($plan[$b]['is_optional'] ?? false));
    }

    /** saved, but worth knowing: the day is off for the class */
    private function offNote(string $date, int $classId): string
    {
        $day = $this->calendar->day($date, $classId);

        return $day['working'] ? '' : " Note: that day is off ({$day['reason']}).";
    }
}
