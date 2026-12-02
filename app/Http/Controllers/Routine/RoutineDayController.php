<?php

namespace App\Http\Controllers\Routine;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CalendarEvent;
use App\Models\ClassRoutine;
use App\Models\Hr\Employee;
use App\Models\RoutinePeriod;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Services\AcademicCalendar;
use App\Services\CalendarEditor;
use App\Services\RoutineService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The routine by date, and the days on which it does not run.
 *
 *   Daily routine  every class (or one) for a range of dates: on a school day the periods of the weekday whose
 *                  routine runs that day, on an off day the reason. Worked out from the weekly off days and the
 *                  Academic Calendar, so an off date entered anywhere changes the routine at once.
 *   Off days       the weekly off days, and the dated off days and extra school days (make-up days). They are
 *                  Academic Calendar entries, so attendance and the teaching plan follow them as well.
 *
 * Filtering and pagination are done here, never in the browser.
 */
class RoutineDayController extends Controller
{
    /** the calendar entries this screen manages: off days, and make-up days that open a day that would be off */
    public const TYPES = ['holiday', 'vacation', 'closure', 'makeup'];

    private const MAX_RANGE_DAYS = 62;

    public function __construct(
        private RoutineService $routines,
        private AcademicCalendar $calendar,
        private CalendarEditor $editor,
    ) {
    }

    private function authorizeRead(Request $r): void
    {
        $u = $r->user();
        abort_unless($u->canDo('routine.view') || $u->canDo('routine.manage') || $u->canDo('calendar.view') || $u->canDo('calendar.manage'), 403);
    }

    private function canManage(Request $r): bool
    {
        return $r->user()->canDo('routine.manage') || $r->user()->canDo('calendar.manage');
    }

    private function authorizeManage(Request $r): void
    {
        abort_unless($this->canManage($r), 403);
    }

    private function years(): array
    {
        return SchoolClass::query()->distinct()->orderByDesc('academic_year')->pluck('academic_year')->map(fn ($y) => (string) $y)->all() ?: [(string) now()->year];
    }

    /** the active classes of a session, in natural order (Class 2 before Class 10) */
    private function classesOf(string $year)
    {
        return SchoolClass::query()->where('academic_year', $year)->where('status', 'active')
            ->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->class_name, $b->class_name) ?: strnatcasecmp((string) $a->section, (string) $b->section))
            ->values();
    }

    private function typeLabels(): array
    {
        return collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => CalendarEvent::TYPES[$t][0]])->all();
    }

    private function dayNames(): array
    {
        return collect(RoutineService::WEEK_ORDER)->map(fn ($d) => ['id' => $d] + RoutineService::DAYS[$d])->all();
    }

    // ------------------------------------------------------------------
    // daily routine
    // ------------------------------------------------------------------

    public function daily(Request $request)
    {
        $this->authorizeRead($request);

        $years = $this->years();
        $year = in_array((string) $request->input('session'), $years, true) ? (string) $request->input('session') : $years[0];

        $from = $this->date($request->input('from')) ?? AcademicCalendar::today();
        $to = $this->date($request->input('to')) ?? Carbon::parse($from)->addDays(6)->toDateString();
        $to < $from && [$from, $to] = [$to, $from];
        $clipped = Carbon::parse($from)->diffInDays($to) >= self::MAX_RANGE_DAYS;
        $clipped && $to = Carbon::parse($from)->addDays(self::MAX_RANGE_DAYS - 1)->toDateString();

        $status = in_array($request->input('status'), ['working', 'off'], true) ? $request->input('status') : '';
        $classes = $this->classesOf($year);
        $classId = $request->integer('class_id') ?: null;
        $chosen = $classId ? $classes->where('id', $classId)->values() : $classes;

        // one judgement per class and date; class-only events make two classes differ on the same day
        $rows = [];
        $counts = ['all' => 0, 'working' => 0, 'off' => 0];

        foreach ($chosen as $class) {
            foreach ($this->calendar->daysFor($from, $to, $class->id) as $date => $day) {
                $counts['all']++;
                $counts[$day['working'] ? 'working' : 'off']++;

                if ($status === '' || ($status === 'working') === $day['working']) {
                    $rows[] = ['date' => $date, 'class' => $class, 'day' => $day];
                }
            }
        }

        // by date: one school day after another, every class under it; by class: rows are already class by class
        $by = $request->input('by') === 'class' ? 'class' : 'date';
        $by === 'date' && usort($rows, fn ($a, $b) => strcmp($a['date'], $b['date']));

        $perPage = 10;
        $page = max(1, $request->integer('page', 1));
        $slice = array_slice($rows, ($page - 1) * $perPage, $perPage);

        $grids = [];                                        // the published routine of each class on the page, read once
        $items = array_map(function ($r) use (&$grids) {
            $class = $r['class'];
            $day = $r['day'];
            $grids[$class->id] ??= $this->published($class);

            return $this->dayRow($r['date'], $class, $day, $grids[$class->id]);
        }, $slice);

        $paginator = (new LengthAwarePaginator($items, count($rows), $perPage, $page, [
            'path' => route('routine.daily'),
            'query' => array_filter(['session' => $year, 'from' => $from, 'to' => $to, 'class_id' => $classId, 'status' => $status ?: null, 'by' => $by === 'class' ? 'class' : null]),
        ]))->onEachSide(1);

        return Inertia::render('Routine/Daily', [
            'rows' => $paginator,
            'years' => $years,
            'classes' => $classes->map(fn ($c) => ['id' => $c->id, 'label' => $c->full_label])->values(),
            'counts' => $counts,
            'filters' => ['session' => $year, 'from' => $from, 'to' => $to, 'class_id' => $classId ? (string) $classId : '', 'status' => $status, 'by' => $by],
            'clipped' => $clipped,
            'maxDays' => self::MAX_RANGE_DAYS,
            'types' => $this->typeLabels(),
            'days' => $this->dayNames(),
            'can' => ['manage' => $this->canManage($request), 'edit_routine' => $request->user()->canDo('routine.manage')],
        ]);
    }

    /**
     * Print: one page per class (class-wise), dates down the side and that class's periods across.
     * The same filters as the screen; "all classes" prints every class, each on its own page.
     */
    public function dailyPrint(Request $request, \App\Services\TabulationBuilder $school)
    {
        $this->authorizeRead($request);

        $years = $this->years();
        $year = in_array((string) $request->input('session'), $years, true) ? (string) $request->input('session') : $years[0];
        $from = $this->date($request->input('from')) ?? AcademicCalendar::today();
        $to = $this->date($request->input('to')) ?? Carbon::parse($from)->addDays(6)->toDateString();
        $to < $from && [$from, $to] = [$to, $from];
        Carbon::parse($from)->diffInDays($to) >= self::MAX_RANGE_DAYS && $to = Carbon::parse($from)->addDays(self::MAX_RANGE_DAYS - 1)->toDateString();
        $status = in_array($request->input('status'), ['working', 'off'], true) ? $request->input('status') : '';

        $classes = $this->classesOf($year);
        $classId = $request->integer('class_id') ?: null;
        $classId && $classes = $classes->where('id', $classId)->values();
        abort_if($classes->isEmpty(), 404);

        $sheets = $classes->map(function (SchoolClass $class) use ($from, $to, $status) {
            $grid = $this->published($class);
            $rows = [];

            foreach ($this->calendar->daysFor($from, $to, $class->id) as $date => $day) {
                if ($status === '' || ($status === 'working') === $day['working']) {
                    $rows[] = $this->dayRow($date, $class, $day, $grid);
                }
            }

            return ['class' => $class->full_label, 'shift' => $class->shift_name, 'periods' => $grid['periods'], 'published' => $grid['published'], 'rows' => $rows];
        });

        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';
        $widest = $sheets->max(fn ($s) => count($s['periods']));

        return view('print.routine-daily', [
            'sheets' => $sheets, 'school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'],
            'asked' => $asked, 'orientation' => $asked === 'auto' ? ($widest > 5 ? 'landscape' : 'portrait') : $asked,
            'keep' => $request->except('orientation'), 'examTypes' => [], 'examValue' => '',
            'range' => Carbon::parse($from)->format('d M Y') . ($from === $to ? '' : ' – ' . Carbon::parse($to)->format('d M Y')),
            'sessionLabel' => $year,
        ]);
    }

    /** the published routine of a class: its periods and "weekday-period" => subject and teacher (reads only, creates nothing) */
    private function published(SchoolClass $class): array
    {
        $routine = ClassRoutine::where('class_id', $class->id)->first();
        $slots = collect($routine?->published_slots ?? []);
        $subjects = Subject::whereIn('id', $slots->pluck('subject_id')->filter()->unique())->pluck('name', 'id');
        $teachers = Employee::names($slots->pluck('teacher_id'));
        $cells = [];

        foreach ($slots as $s) {
            $cells[$s['day'] . '-' . $s['period_id']] = [
                'subject' => ($s['subject_id'] ?? null) ? ($subjects[$s['subject_id']] ?? null) : (($s['label'] ?? null) ?: null),
                'teacher' => ($s['teacher_id'] ?? null) ? ($teachers[$s['teacher_id']] ?? null) : null,
            ];
        }

        return [
            'published' => (bool) $routine?->is_published,
            'periods' => $this->routines->periodsForClass($class)->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'is_break' => (bool) $p->is_break,
                'time' => RoutinePeriod::clock($p->start) . ' – ' . RoutinePeriod::clock($p->end),
            ])->values()->all(),
            'cells' => $cells,
        ];
    }

    private function dayRow(string $date, SchoolClass $class, array $day, array $grid): array
    {
        $d = Carbon::parse($date);
        $row = [
            'key' => "{$date}-{$class->id}",
            'date' => $date,
            'date_label' => $d->format('d M Y'),
            'weekday' => RoutineService::DAYS[$d->dayOfWeek]['en'],
            'class_id' => $class->id,
            'class' => $class->full_label,
            'working' => $day['working'],
            'reason' => $day['reason'],
            'type' => $day['type'],
            'tentative' => $day['tentative'],
            'exam' => $day['exam'],
            'follows' => null,
            'published' => $grid['published'],
            'periods' => [],
        ];

        if (! $day['working']) {
            return $row;
        }

        $routineDay = $day['routine_day'];
        $routineDay !== $d->dayOfWeek && $row['follows'] = RoutineService::DAYS[$routineDay]['en'];

        $row['periods'] = array_map(function ($p) use ($grid, $routineDay) {
            $cell = $grid['cells']["{$routineDay}-{$p['id']}"] ?? null;

            return ['id' => $p['id'], 'name' => $p['name'], 'time' => $p['time'], 'is_break' => $p['is_break'],
                    'subject' => $cell['subject'] ?? null, 'teacher' => $cell['teacher'] ?? null];
        }, $grid['periods']);

        return $row;
    }

    private function date($value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->toDateString() === $value ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ------------------------------------------------------------------
    // off days
    // ------------------------------------------------------------------

    public function offDays(Request $request)
    {
        $this->authorizeRead($request);

        $years = $this->years();
        $year = max(2000, min(2100, $request->integer('year') ?: (int) substr(AcademicCalendar::today(), 0, 4)));
        $type = in_array($request->input('type'), self::TYPES, true) ? $request->input('type') : '';
        $classId = $request->integer('class_id') ?: null;
        $term = trim((string) $request->input('q'));
        $start = "{$year}-01-01";
        $end = "{$year}-12-31";

        $query = CalendarEvent::query()
            ->where(fn ($q) => $q->where('off', true)->orWhere('type', 'makeup'))
            ->where('audience', '!=', 'teachers')
            // a one-time entry that touches the year, or a yearly one that has begun and is not skipped this year
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('repeat', 'none')->where('starts_on', '<=', $end)->where('ends_on', '>=', $start))
                ->orWhere(fn ($w) => $w->where('repeat', '!=', 'none')->where('starts_on', '<=', $end)
                    ->where(fn ($s) => $s->whereNull('skip_years')->orWhereJsonDoesntContain('skip_years', $year))))
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$term}%")->orWhere('title_bn', 'like', "%{$term}%")))
            // one class: the whole-school entries and the ones that name that class
            ->when($classId, fn ($q) => $q->where(fn ($w) => $w->where('audience', 'all')
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('calendar_event_class')
                    ->whereColumn('calendar_event_class.event_id', 'calendar_events.id')->where('calendar_event_class.class_id', $classId))))
            ->orderByRaw("CASE WHEN `repeat` = 'none' THEN starts_on ELSE DATE_FORMAT(starts_on, CONCAT(?, '-%m-%d')) END", [$year])
            ->orderBy('id');

        $paged = $query->paginate(15)->withQueryString()->onEachSide(1);

        $classIds = \Illuminate\Support\Facades\DB::table('calendar_event_class')->whereIn('event_id', $paged->getCollection()->pluck('id'))->get()->groupBy('event_id');
        $labels = SchoolClass::whereIn('id', $classIds->flatten()->pluck('class_id')->unique())->get()->mapWithKeys(fn ($c) => [$c->id => $c->full_label]);

        $paged->setCollection($paged->getCollection()->map(function (CalendarEvent $e) use ($year, $classIds, $labels) {
            $starts = $e->starts_on;
            $ends = $e->ends_on;

            if ($e->repeat !== 'none') {                    // show the dates of the chosen year
                $length = $starts->diffInDays($ends);
                $starts = $starts->copy()->setYear($year);
                $ends = $starts->copy()->addDays($length);
            }

            $ids = $classIds->get($e->id, collect())->pluck('class_id')->map(fn ($i) => (int) $i)->values()->all();

            return [
                'id' => $e->id, 'type' => $e->type, 'type_label' => CalendarEvent::TYPES[$e->type][0] ?? $e->type,
                'title' => $e->title, 'title_bn' => $e->title_bn, 'note' => $e->note,
                'starts_on' => $starts->toDateString(), 'ends_on' => $ends->toDateString(),
                'range' => $starts->equalTo($ends) ? $starts->format('d M Y') : $starts->format('d M') . ' – ' . $ends->format('d M Y'),
                'days' => (int) $starts->diffInDays($ends) + 1,
                'audience' => $e->audience, 'class_ids' => $ids, 'classes' => array_values(array_filter(array_map(fn ($i) => $labels[$i] ?? null, $ids))),
                'repeat' => $e->repeat, 'follows_day' => $e->follows_day,
                'follows' => $e->follows_day !== null ? RoutineService::DAYS[$e->follows_day]['en'] : null,
                'exam' => (bool) $e->exam_id,
            ];
        }));

        $sessionYear = in_array((string) $year, $years, true) ? (string) $year : $years[0];

        return Inertia::render('Routine/OffDays', [
            'rows' => $paged,
            'filters' => ['year' => (string) $year, 'type' => $type, 'class_id' => $classId ? (string) $classId : '', 'q' => $term],
            'types' => $this->typeLabels(),
            'classes' => $this->classesOf($sessionYear)->map(fn ($c) => ['id' => $c->id, 'label' => $c->full_label])->values(),
            'days' => $this->dayNames(),
            'workingDays' => $this->routines->workingDays(),
            'can' => ['manage' => $this->canManage($request)],
        ]);
    }

    public function saveWeekly(Request $request)
    {
        $this->authorizeManage($request);
        $d = $request->validate(['off' => ['present', 'array', 'max:6'], 'off.*' => ['integer', 'between:0,6']]);

        $this->routines->setWorkingDays(array_values(array_diff(range(0, 6), array_map('intval', $d['off']))));
        $this->calendar->changed();
        AuditLog::record($request->user(), 'routine.offdays', ['off' => $d['off']]);

        $names = collect($d['off'])->map(fn ($i) => RoutineService::DAYS[(int) $i]['en'])->implode(', ');

        return back()->with('success', $names !== '' ? "Weekly off days saved: {$names}." : 'Weekly off days saved: none.');
    }

    private function rules(): array
    {
        return [
            'type' => ['required', Rule::in(self::TYPES)],
            'title' => ['required', 'string', 'max:150'],
            'title_bn' => ['nullable', 'string', 'max:150'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'audience' => ['required', Rule::in(['all', 'classes'])],
            'class_ids' => ['nullable', 'array', 'max:400'], 'class_ids.*' => ['integer', 'exists:classes,id'],
            'note' => ['nullable', 'string', 'max:500'],
            'repeat' => ['nullable', Rule::in(['none', 'english'])],
            'follows_day' => ['nullable', 'integer', 'between:0,6'],
        ];
    }

    public function store(Request $request)
    {
        $this->authorizeManage($request);
        $event = $this->editor->save($this->validated($request), $request->user());

        return back()->with('success', $this->savedMessage($event, 'added'));
    }

    public function update(Request $request, CalendarEvent $event)
    {
        $this->authorizeManage($request);
        $this->ownEntry($event);
        $d = $this->validated($request);

        // a yearly entry: the form shows the dates in the year being looked at, which must not become the year the
        // series starts (earlier years would lose it). Keep the first year, take the new day, month and length.
        if ($event->repeat !== 'none' && $d['repeat'] !== 'none') {
            $start = Carbon::parse($d['starts_on']);
            $length = (int) $start->diffInDays(Carbon::parse(($d['ends_on'] ?? null) ?: $d['starts_on']));
            $first = $start->copy()->setYear($event->starts_on->year);
            $d['starts_on'] = $first->toDateString();
            $d['ends_on'] = $first->copy()->addDays($length)->toDateString();
        }

        $event = $this->editor->save($d, $request->user(), $event);

        return back()->with('success', $this->savedMessage($event, 'updated'));
    }

    public function destroy(Request $request, CalendarEvent $event)
    {
        $this->authorizeManage($request);
        $this->ownEntry($event);
        $title = $event->title;
        $this->editor->delete($event, $request->user());

        return back()->with('success', "“{$title}” was deleted. The routine runs on those dates again.");
    }

    private function validated(Request $request): array
    {
        $d = $request->validate($this->rules());
        $d['tentative'] = false;
        $d['class_ids'] = $d['audience'] === 'classes' ? ($d['class_ids'] ?? []) : [];
        $d['repeat'] = in_array($d['type'], ['holiday', 'vacation'], true) ? ($d['repeat'] ?? 'none') : 'none';

        return $d;
    }

    /** only the kinds of entry this screen shows may be changed from it (not exams, events, meetings…) */
    private function ownEntry(CalendarEvent $event): void
    {
        abort_unless(in_array($event->type, self::TYPES, true) && ! $event->exam_id, 404);
    }

    private function savedMessage(CalendarEvent $event, string $verb): string
    {
        $days = $event->starts_on->diffInDays($event->ends_on) + 1;
        $what = $event->type === 'makeup' ? 'School opens' : 'No classes';
        $when = $days > 1 ? "{$days} days from {$event->starts_on->format('d M Y')}" : $event->starts_on->format('d M Y');

        return "“{$event->title}” {$verb}. {$what} on {$when}; the routine is updated.";
    }
}
