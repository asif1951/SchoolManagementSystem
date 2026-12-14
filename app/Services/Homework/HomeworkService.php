<?php

namespace App\Services\Homework;

use App\Models\Homework;
use App\Models\RoutinePeriod;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AcademicCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Homework follows the routine: on a day, homework can be given only for the subjects a class has that day. A teacher
 * gives it for their own periods; with `homework.manage` it can be given for anyone's.
 */
class HomeworkService
{
    /** how far back a teacher may still write, and how far ahead */
    public const DAYS_BACK = 7;
    public const DAYS_AHEAD = 30;

    public function __construct(private AcademicCalendar $calendar)
    {
    }

    public static function manages(User $u): bool
    {
        return $u->canDo('homework.manage');
    }

    public function open(User $u, string $date): bool
    {
        if (self::manages($u)) {
            return true;
        }

        $today = Carbon::parse(AcademicCalendar::today());

        return $date >= $today->copy()->subDays(self::DAYS_BACK)->toDateString() && $date <= $today->copy()->addDays(self::DAYS_AHEAD)->toDateString();
    }

    /**
     * The routine cells of a date: the published copy of a class when it has one, else its draft.
     *
     * @return Collection<int,array{class_id:int,subject_id:int,period_id:int,teacher_id:?int}>
     */
    public function slots(string $date): Collection
    {
        $routines = DB::table('class_routines as r')->join('classes as c', 'c.id', '=', 'r.class_id')
            ->where('c.academic_year', 'like', substr($date, 0, 4) . '%')
            ->get(['r.id', 'r.class_id', 'r.published_slots']);

        // which weekday's routine each class runs on this date (none: the school is closed for it)
        $dayOf = $routines->mapWithKeys(fn ($r) => [(int) $r->class_id => $this->calendar->routineDay($date, (int) $r->class_id)])->filter(fn ($d) => $d !== null);
        $open = $routines->filter(fn ($r) => $dayOf->has((int) $r->class_id));

        $drafts = $open->whereNull('published_slots')->pluck('class_id', 'id');
        $cells = $drafts->isEmpty() ? collect() : DB::table('class_routine_slots')->whereIn('class_routine_id', $drafts->keys()->all())
            ->whereIn('day', $dayOf->unique()->values()->all())->whereNotNull('subject_id')
            ->get(['class_routine_id', 'day', 'period_id', 'subject_id', 'teacher_id'])
            ->map(fn ($s) => ['class_id' => (int) $drafts[$s->class_routine_id]] + (array) $s);

        $published = $open->whereNotNull('published_slots')->flatMap(fn ($r) => collect(json_decode($r->published_slots, true))
            ->map(fn ($s) => ['class_id' => (int) $r->class_id] + $s));

        return $cells->concat($published)
            ->filter(fn ($s) => ! empty($s['subject_id']) && (int) $s['day'] === $dayOf[$s['class_id']])
            ->map(fn ($s) => ['class_id' => (int) $s['class_id'], 'subject_id' => (int) $s['subject_id'], 'period_id' => (int) $s['period_id'],
                'teacher_id' => empty($s['teacher_id']) ? null : (int) $s['teacher_id']])
            ->values();
    }

    /**
     * One entry per class and subject of the day, whether or not homework is given yet.
     *
     * @return Collection<string,array{class_id:int,subject_id:int,periods:array<int,int>,teachers:array<int,int>,row:?object}>
     */
    private function entries(string $date): Collection
    {
        $entries = [];

        foreach ($this->slots($date) as $s) {
            $key = "{$s['class_id']}-{$s['subject_id']}";
            $entries[$key] ??= ['class_id' => $s['class_id'], 'subject_id' => $s['subject_id'], 'periods' => [], 'teachers' => [], 'row' => null];
            $entries[$key]['periods'][] = $s['period_id'];

            if ($s['teacher_id']) {
                $entries[$key]['teachers'][$s['teacher_id']] = $s['teacher_id'];
            }
        }

        // homework already given stays visible even if the routine has changed since
        foreach (DB::table('homeworks')->where('date', $date)->get() as $row) {
            $key = "{$row->class_id}-{$row->subject_id}";
            $entries[$key] ??= ['class_id' => (int) $row->class_id, 'subject_id' => (int) $row->subject_id, 'periods' => [],
                'teachers' => $row->teacher_id ? [(int) $row->teacher_id => (int) $row->teacher_id] : [], 'row' => null];
            $entries[$key]['row'] = $row;
        }

        return collect($entries);
    }

    private function mine(array $entry, int $me): bool
    {
        return isset($entry['teachers'][$me]);
    }

    /**
     * The day's screen: one page of cards, and the totals of everything that matches.
     *
     * @param  array{teacher:?int,class:?int,subject:?int,status:string}  $filters
     */
    public function day(User $user, string $date, array $filters, int $page, int $perPage = 12): array
    {
        $all = $this->entries($date);
        $manages = self::manages($user);
        $me = $user->employeeId();
        $teacher = $manages ? $filters['teacher'] : $me;

        $visible = $all->when($teacher, fn ($c) => $c->filter(fn ($e) => $this->mine($e, $teacher)));
        $classIds = $visible->pluck('class_id')->unique()->values();
        $classes = $this->classes($all->pluck('class_id')->unique()->values()->all());
        $subjectIds = $visible->pluck('subject_id')->unique()->values()->all();
        $visible = $visible->when($filters['class'], fn ($c) => $c->where('class_id', $filters['class']))
            ->when($filters['subject'], fn ($c) => $c->where('subject_id', $filters['subject']));

        $total = $visible->count();
        $given = $visible->whereNotNull('row')->count();

        $visible = match ($filters['status']) {
            'pending' => $visible->whereNull('row'),
            'given' => $visible->whereNotNull('row'),
            default => $visible,
        };

        $periods = RoutinePeriod::whereIn('id', $all->pluck('periods')->flatten()->unique()->values()->all())->get()->keyBy('id');
        $start = fn ($e) => collect($e['periods'])->map(fn ($id) => $periods[$id]->start ?? null)->filter()->min() ?? '99:99';

        $sorted = $visible->sort(fn ($a, $b) => ($start($a) <=> $start($b))
            ?: SchoolClass::compareNames($classes[$a['class_id']]['label'] ?? '', $classes[$b['class_id']]['label'] ?? ''))->values();

        $last = max(1, (int) ceil($sorted->count() / $perPage));
        $page = min(max(1, $page), $last);
        $shown = $sorted->forPage($page, $perPage)->values();

        $subjects = DB::table('subjects')->whereIn('id', $shown->pluck('subject_id')->unique()->values()->all())->pluck('name', 'id');
        $teacherIds = $shown->flatMap(fn ($e) => [...array_values($e['teachers']), $e['row']?->teacher_id])->filter()->unique()->values()->all();
        $names = DB::table('employees')->whereIn('id', $teacherIds)->pluck('name_en', 'id');
        $previous = $this->previous($date, $shown);
        $nextDates = $this->nextClassDates($date, $shown);
        $open = $this->open($user, $date);

        $cards = $shown->map(function ($e) use ($classes, $subjects, $names, $periods, $previous, $nextDates, $all, $manages, $me, $open) {
            $key = "{$e['class_id']}-{$e['subject_id']}";
            $class = $classes[$e['class_id']] ?? ['label' => '?', 'level' => ''];
            $row = $e['row'];
            $canWrite = $open && ($manages || $this->mine($e, $me));

            return [
                'key' => $key, 'class_id' => $e['class_id'], 'subject_id' => $e['subject_id'],
                'class' => $class['label'], 'subject' => $subjects[$e['subject_id']] ?? '?',
                'periods' => collect($e['periods'])->map(fn ($id) => $periods[$id] ?? null)->filter()->sortBy('starts_at')
                    ->map(fn ($p) => $p->name . ' · ' . RoutinePeriod::clock($p->start))->values()->all(),
                'teacher' => collect($row?->teacher_id ? [$row->teacher_id] : array_values($e['teachers']))->map(fn ($id) => $names[$id] ?? null)->filter()->implode(', '),
                'can_write' => $canWrite,
                'homework' => $row ? $this->present($row) : null,
                'previous' => $previous[$key] ?? null,
                'next_class' => $nextDates[$key] ?? null,
                // the other sections of the same class that have this subject today and still wait for homework
                'sections' => $canWrite ? $all->filter(fn ($o) => $o['subject_id'] === $e['subject_id'] && $o['class_id'] !== $e['class_id'] && ! $o['row']
                        && ($classes[$o['class_id']]['level'] ?? null) === $class['level'] && ($manages || $this->mine($o, $me)))
                    ->map(fn ($o) => ['id' => $o['class_id'], 'label' => $classes[$o['class_id']]['label']])->values()->all() : [],
            ];
        })->values()->all();

        return [
            'cards' => $cards,
            'summary' => ['total' => $total, 'given' => $given],
            'paging' => ['page' => $page, 'per_page' => $perPage, 'count' => $sorted->count()],
            'subjectOptions' => DB::table('subjects')->whereIn('id', $subjectIds)->orderBy('name')->get(['id', 'name'])->all(),
            'classOptions' => $classIds->map(fn ($id) => ['id' => $id, 'label' => $classes[$id]['label'] ?? '?'])
                ->sort(fn ($a, $b) => SchoolClass::compareNames($a['label'], $b['label']))->values()->all(),
        ];
    }

    /** @return array<int,array{label:string,level:string}> */
    public function classes(array $ids): array
    {
        return DB::table('classes as c')->leftJoin('study_groups as g', 'g.id', '=', 'c.study_group_id')->leftJoin('shifts as s', 's.id', '=', 'c.shift_id')
            ->whereIn('c.id', $ids)
            ->get(['c.id', 'c.class_name', 'c.class_title', 'c.section', 'c.section_title', 'c.academic_year', 'g.name as group', 's.name as shift'])
            ->mapWithKeys(fn ($c) => [(int) $c->id => [
                'label' => implode(' · ', array_filter([trim(($c->class_title ?: $c->class_name) . ' ' . ($c->section_title ?: $c->section)), $c->group, $c->shift])),
                'level' => "{$c->academic_year}|{$c->class_name}",
            ]])->all();
    }

    private function present(object $row): array
    {
        return ['id' => (int) $row->id, 'body' => $row->body, 'due_on' => $row->due_on ? substr((string) $row->due_on, 0, 10) : null];
    }

    /** the homework each of these classes had last in the subject, before the date */
    private function previous(string $date, Collection $entries): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        $latest = DB::table('homeworks')->where('date', '<', $date)
            ->whereIn('class_id', $entries->pluck('class_id')->unique()->values()->all())
            ->whereIn('subject_id', $entries->pluck('subject_id')->unique()->values()->all())
            ->groupBy('class_id', 'subject_id')->select('class_id', 'subject_id', DB::raw('MAX(date) as last_date'));

        return DB::table('homeworks as h')->joinSub($latest, 'l', fn ($j) => $j->on('h.class_id', 'l.class_id')->on('h.subject_id', 'l.subject_id')->on('h.date', 'l.last_date'))
            ->get(['h.class_id', 'h.subject_id', 'h.date', 'h.body'])
            ->mapWithKeys(fn ($r) => ["{$r->class_id}-{$r->subject_id}" => ['date' => substr((string) $r->date, 0, 10), 'body' => $r->body]])->all();
    }

    /** the next day each class has the subject again (the usual due date) */
    private function nextClassDates(string $date, Collection $entries): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        $routines = DB::table('class_routines')->whereIn('class_id', $entries->pluck('class_id')->unique()->values()->all())->get(['id', 'class_id', 'published_slots']);
        $drafts = $routines->whereNull('published_slots')->pluck('class_id', 'id');
        $weekdays = [];

        $cells = $drafts->isEmpty() ? [] : DB::table('class_routine_slots')->whereIn('class_routine_id', $drafts->keys()->all())
            ->whereNotNull('subject_id')->get(['class_routine_id', 'day', 'subject_id']);

        foreach ($cells as $s) {
            $weekdays[$drafts[$s->class_routine_id] . '-' . $s->subject_id][(int) $s->day] = true;
        }

        foreach ($routines->whereNotNull('published_slots') as $r) {
            foreach (json_decode($r->published_slots, true) as $s) {
                if (! empty($s['subject_id'])) {
                    $weekdays["{$r->class_id}-{$s['subject_id']}"][(int) $s['day']] = true;
                }
            }
        }

        $from = Carbon::parse($date)->addDay()->toDateString();
        $to = Carbon::parse($date)->addDays(21)->toDateString();
        $calendar = [];
        $out = [];

        foreach ($entries as $e) {
            $key = "{$e['class_id']}-{$e['subject_id']}";
            $calendar[$e['class_id']] ??= $this->calendar->daysFor($from, $to, $e['class_id']);

            foreach ($calendar[$e['class_id']] as $day => $info) {
                if (isset($weekdays[$key][$info['routine_day'] ?? -1])) {
                    $out[$key] = $day;
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Give or change the homework of a class, and of other sections with it.
     *
     * @param  array{date:string,class_id:int,subject_id:int,body:string,due_on:?string,also?:array<int,int>}  $d
     * @return array<string,array{id:int,body:string,due_on:?string}>  "class-subject" => homework
     */
    public function save(User $user, array $d): array
    {
        $date = $d['date'];
        abort_unless($this->open($user, $date), 403, 'This date is closed for homework.');

        $entries = $this->entries($date);
        $manages = self::manages($user);
        $me = $user->employeeId();
        $targets = [];

        foreach (array_unique([(int) $d['class_id'], ...array_map('intval', $d['also'] ?? [])]) as $classId) {
            $key = "{$classId}-" . (int) $d['subject_id'];
            $entry = $entries[$key] ?? null;

            if (! $entry) {
                throw ValidationException::withMessages(['body' => 'The routine has no class of this subject on this day.']);
            }

            abort_unless($manages || $this->mine($entry, $me), 403, 'This is not your class.');
            $targets[$key] = $entry;
        }

        return DB::transaction(function () use ($targets, $d, $date, $user, $me) {
            $saved = [];

            foreach ($targets as $key => $entry) {
                $teacher = isset($entry['teachers'][$me]) ? $me : (reset($entry['teachers']) ?: null);
                $row = Homework::firstOrNew(['date' => $date, 'class_id' => $entry['class_id'], 'subject_id' => $entry['subject_id']]);
                $row->exists || $row->fill(['created_by' => $user->id]);
                $row->fill(['body' => trim($d['body']), 'due_on' => $d['due_on'] ?? null, 'teacher_id' => $teacher])->save();
                $saved[$key] = ['id' => $row->id, 'body' => $row->body, 'due_on' => $row->due_on?->toDateString()];
            }

            return $saved;
        });
    }

    public function delete(User $user, Homework $homework): void
    {
        abort_unless(self::manages($user) || ($homework->teacher_id === $user->employeeId() && $this->open($user, $homework->date->toDateString())), 403);
        $homework->delete();
    }
}
