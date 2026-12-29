<?php

namespace App\Http\Controllers;

use App\Models\ClassRoutine;
use App\Models\Hr\Employee;
use App\Models\RoutinePeriod;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teaching\SyllabusChapter;
use App\Services\AcademicCalendar;
use App\Services\RoutineService;
use App\Services\Translator;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * The pages of the website's Academic menu that show what the school already keeps elsewhere: the published class
 * routines, the Academic Calendar, the Syllabus Master and the old teachers of HR; and Tuition Fees of the Student menu,
 * from Fee Setup. Nothing is typed again for them.
 */
class PublicAcademicController extends Controller
{
    private function text(Request $request, string $key, int $max = 100): string
    {
        return trim(mb_substr((string) $request->input($key, ''), 0, $max));
    }

    /** the asked session if it has something to show, else the running one, else the newest */
    private function session(Request $request, array $years): string
    {
        $asked = $this->text($request, 'year', 10);
        $now = (string) now('Asia/Dhaka')->year;

        return in_array($asked, $years, true) ? $asked : (in_array($now, $years, true) ? $now : ($years[0] ?? ''));
    }

    // ------------------------------------------------------------------
    // tuition fees (Student menu)
    // ------------------------------------------------------------------

    /** what one class pays, from Accounts → Fee Setup: only the fee heads in use, never anything of a student */
    public function fees(Request $request)
    {
        $set = fn () => DB::table('fee_amounts as a')->join('fee_heads as h', 'h.id', '=', 'a.fee_head_id')->where('h.is_active', true)->where('a.amount', '>', 0);
        $years = $set()->distinct()->orderByDesc('a.academic_year')->pluck('a.academic_year')->map(fn ($y) => (string) $y)->all();
        $year = $this->session($request, $years);
        $classes = $year === '' ? [] : SchoolClass::sortNames($set()->where('a.academic_year', $year)->distinct()->pluck('a.class_name'))->all();
        $class = $this->text($request, 'class');
        $class = in_array($class, $classes, true) ? $class : ($classes[0] ?? '');

        $rows = $class === '' ? collect() : $set()->where('a.academic_year', $year)->where('a.class_name', $class)
            ->leftJoin('study_groups as g', 'g.id', '=', 'a.study_group_id')->leftJoin('shifts as s', 's.id', '=', 'a.shift_id')
            ->orderBy('h.sort_order')->orderBy('h.id')->orderBy('a.section')->orderBy('a.study_group_id')->orderBy('a.shift_id')
            ->get(['a.id', 'a.fee_head_id', 'a.section', 'a.amount', 'h.name_en', 'h.name_bn', 'h.frequency', 'g.name as group_name', 's.name as shift_name']);

        return Inertia::render('PublicFees', [
            'filters' => ['year' => $year, 'class' => $class],
            'years' => $years,
            'classes' => array_map(fn ($c) => ['key' => $c, 'name' => $c], $classes),
            // one entry per fee; it has several amounts when a section, group or shift pays its own
            'fees' => $rows->groupBy('fee_head_id')->map(fn ($of) => [
                'id' => $of[0]->fee_head_id, 'name' => $of[0]->name_en, 'name_bn' => $of[0]->name_bn, 'type' => $of[0]->frequency,
                'amounts' => $of->map(fn ($r) => ['id' => $r->id, 'section' => $r->section, 'group' => $r->group_name, 'shift' => $r->shift_name, 'amount' => (float) $r->amount])->values(),
            ])->values(),
        ]);
    }

    // ------------------------------------------------------------------
    // class schedule
    // ------------------------------------------------------------------

    /** the published routine of one class at a time; drafts are never shown */
    public function schedule(Request $request, RoutineService $routines)
    {
        $published = fn () => SchoolClass::query()->where('status', 'active')->whereIn('id', ClassRoutine::whereNotNull('published_at')->select('class_id'));
        $years = $published()->distinct()->orderByDesc('academic_year')->pluck('academic_year')->map(fn ($y) => (string) $y)->all();
        $year = $this->session($request, $years);
        $classes = $year === '' ? collect() : SchoolClass::inSchoolOrder($published()->where('academic_year', $year)->with(['shift:id,name', 'medium:id,name'])->get());
        $class = $classes->firstWhere('id', (int) $request->input('class')) ?? $classes->first();

        return Inertia::render('PublicSchedule', [
            'filters' => ['year' => $year, 'class' => $class?->id ?? ''],
            'years' => $years,
            'classes' => $classes->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => collect([$c->full_label, $c->shift_name])->filter()->implode(' · ')])->values(),
            'routine' => $class ? $this->week($class, $routines) : null,
        ]);
    }

    private function week(SchoolClass $class, RoutineService $routines): array
    {
        $slots = collect(ClassRoutine::where('class_id', $class->id)->value('published_slots') ?? []);
        $subjects = Subject::whereIn('id', $slots->pluck('subject_id')->filter()->unique())->pluck('name', 'id');
        $teachers = Employee::names($slots->pluck('teacher_id'));

        return [
            'name' => $class->full_label,
            'shift_name' => $class->shift_name,
            'medium_name' => $class->medium_name,
            'days' => array_map(fn (int $d) => ['id' => $d, 'name' => RoutineService::DAYS[$d]['en']], $routines->workingDays()),
            'periods' => $routines->periodsForClass($class)->map(fn (RoutinePeriod $p) => [
                'id' => $p->id, 'name' => $p->name, 'time' => RoutinePeriod::clock($p->start) . ' – ' . RoutinePeriod::clock($p->end), 'is_break' => $p->is_break,
            ])->values(),
            // "day-period" => what is taught
            'cells' => (object) $slots->mapWithKeys(fn ($s) => ["{$s['day']}-{$s['period_id']}" => [
                'subject' => $subjects[$s['subject_id'] ?? 0] ?? ($s['label'] ?? null), 'teacher' => $teachers[$s['teacher_id'] ?? 0] ?? null,
            ]])->all(),
        ];
    }

    // ------------------------------------------------------------------
    // academic calendar and holidays
    // ------------------------------------------------------------------

    /**
     * What anyone may know of a range: not what is meant for teachers only, not an exam that is still a draft, and
     * never the office's notes.
     */
    private function publicEvents(AcademicCalendar $calendar, string $from, string $to): array
    {
        $events = array_filter($calendar->events($from, $to), fn ($e) => $e['audience'] !== 'teachers');
        $exams = array_filter(array_column($events, 'exam_id'));
        $drafts = $exams ? DB::table('exams')->whereIn('id', $exams)->where('status', 'draft')->pluck('id')->all() : [];
        $events = array_filter($events, fn ($e) => ! in_array($e['exam_id'], $drafts, true));

        $ids = array_unique(array_merge([], ...array_column($events, 'class_ids')));
        $names = $ids ? SchoolClass::whereIn('id', $ids)->pluck('class_name', 'id') : collect();

        return array_values(array_map(fn ($e) => [
            'key' => "{$e['id']}-{$e['starts_on']}", 'type' => $e['type'], 'title' => $e['title'], 'title_bn' => $e['title_bn'],
            'start_date' => $e['starts_on'], 'end_date' => $e['ends_on'], 'days' => (int) Carbon::parse($e['starts_on'])->diffInDays($e['ends_on']) + 1,
            'off' => $e['off'], 'tentative' => $e['tentative'],
            'for' => $e['audience'] === 'classes' ? SchoolClass::sortNames($names->only($e['class_ids'])->unique()->values())->implode(', ') : null,
        ], $events));
    }

    public function calendar(Request $request, AcademicCalendar $calendar)
    {
        $today = AcademicCalendar::today();
        $year = (int) substr($today, 0, 4);
        $month = $this->text($request, 'month', 7);
        $valid = preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m) && abs((int) $m[1] - $year) <= 1;
        $month = $valid ? $month : substr($today, 0, 7);
        $from = "{$month}-01";
        $to = Carbon::parse($from)->endOfMonth()->toDateString();

        return Inertia::render('PublicCalendar', [
            'filters' => ['month' => $month],
            // the months a visitor can go to
            'first_date' => ($year - 1) . '-01',
            'last_date' => ($year + 1) . '-12',
            'today_date' => $today,
            'events' => $this->publicEvents($calendar, $from, $to),
            'closed_dates' => $calendar->closedDays($from, $to),
        ]);
    }

    /** every day the school is closed in a year, in date order */
    public function holidays(Request $request, AcademicCalendar $calendar)
    {
        $now = (int) substr(AcademicCalendar::today(), 0, 4);
        $years = [(string) ($now + 1), (string) $now, (string) ($now - 1)];
        $year = $this->text($request, 'year', 4);
        $year = in_array($year, $years, true) ? $year : (string) $now;
        $search = $this->text($request, 'search');

        $all = collect($this->publicEvents($calendar, "{$year}-01-01", "{$year}-12-31"))->where('off', true);
        $also = Translator::sourcesLike($search);
        $found = $search === '' ? $all : $all->filter(fn ($e) => mb_stripos($e['title'], $search) !== false || mb_stripos((string) $e['title_bn'], $search) !== false || in_array($e['title'], $also, true));
        $found = $found->values();

        $perPage = 20;
        $page = min(max(1, (int) $request->input('page')), max(1, (int) ceil($found->count() / $perPage)));

        return Inertia::render('PublicHolidays', [
            'filters' => ['year' => $year, 'search' => $search],
            'years' => $years,
            'rows' => (new LengthAwarePaginator($found->forPage($page, $perPage)->values(), $found->count(), $perPage, $page, ['path' => $request->url()]))->withQueryString(),
            // the whole list, sent only when a visitor downloads or prints it
            'all' => Inertia::optional(fn () => $found),
            // the days of the week with no school
            'weekly' => array_values(array_map(fn ($d) => $d['en'], array_diff_key(RoutineService::DAYS, array_flip($calendar->weekdays())))),
        ]);
    }

    // ------------------------------------------------------------------
    // syllabus
    // ------------------------------------------------------------------

    /** the Syllabus Master, one subject of one class at a time */
    public function syllabus(Request $request)
    {
        $years = SyllabusChapter::query()->distinct()->orderByDesc('academic_year')->pluck('academic_year')->map(fn ($y) => (string) $y)->all();
        $year = $this->session($request, $years);
        $classes = SchoolClass::sortNames(SyllabusChapter::where('academic_year', $year)->distinct()->pluck('class_name'))->all();
        $class = $this->text($request, 'class');
        $class = in_array($class, $classes, true) ? $class : ($classes[0] ?? '');
        $set = fn () => SyllabusChapter::where('academic_year', $year)->where('class_name', $class);

        $counts = $class === '' ? collect() : $set()->selectRaw('subject_id, COUNT(*) as n')->groupBy('subject_id')->pluck('n', 'subject_id');
        $subjects = $counts->isEmpty() ? collect() : Subject::whereIn('id', $counts->keys())->orderBy('name')->get(['id', 'name']);
        $subject = $subjects->firstWhere('id', (int) $request->input('subject')) ?? $subjects->first();

        return Inertia::render('PublicSyllabus', [
            'filters' => ['year' => $year, 'class' => $class, 'subject' => $subject?->id ?? ''],
            'years' => $years,
            'classes' => array_map(fn ($c) => ['key' => $c, 'name' => $c], $classes),
            'subjects' => $subjects->map(fn (Subject $s) => ['id' => $s->id, 'name' => $s->name, 'total' => (int) $counts[$s->id]])->values(),
            'chapters' => $subject ? $set()->where('subject_id', $subject->id)->with('topics:id,chapter_id,name,position')->orderBy('position')->orderBy('id')->get()
                ->map(fn (SyllabusChapter $c) => ['id' => $c->id, 'name' => $c->name, 'topics' => $c->topics->pluck('name')]) : [],
        ]);
    }

    // ------------------------------------------------------------------
    // former teachers
    // ------------------------------------------------------------------

    /** teachers who have left and may be shown on the website; why they left and their contacts stay with the office */
    public function formerTeachers(Request $request)
    {
        $search = $this->text($request, 'search', 80);
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $also = Translator::sourcesLike($search);

        $query = Employee::query()->with(['designation:id,name', 'subject:id,name'])
            ->where('kind', 'teacher')->whereIn('status', array_keys(Employee::LEFT))->where('show_on_website', true)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)->orWhereIn('name_en', $also)
                ->orWhereHas('designation', fn ($d) => $d->where('name', 'like', $like)->orWhereIn('name', $also))
                ->orWhereHas('subject', fn ($s) => $s->where('name', 'like', $like)->orWhereIn('name', $also))))
            ->orderByDesc('left_on')->orderBy('name_en')->orderBy('id');

        return Inertia::render('PublicFormerTeachers', [
            'filters' => ['search' => $search],
            'rows' => Lists::page($query, 12)->through(fn (Employee $e) => [
                'id' => $e->id, 'name' => $e->name_en, 'photo' => $e->photo, 'designation' => $e->designation?->name, 'department' => $e->subject?->name,
                'from_year' => $e->joining_date?->format('Y'), 'to_year' => $e->left_on?->format('Y'),
            ]),
        ]);
    }
}
