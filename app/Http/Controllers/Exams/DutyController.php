<?php

namespace App\Http\Controllers\Exams;

use App\Models\Exam;
use App\Models\Hr\Employee;
use App\Services\Exams\Duty;
use App\Services\TabulationBuilder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Exam Duty: which teachers watch which room on each day of an exam. */
class DutyController extends Controller
{
    public function __construct(private Duty $duty)
    {
    }

    private function when(string $date): string
    {
        return Carbon::parse($date)->format('d M Y');
    }

    public function index(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        ['exam' => $exam, 'props' => $props] = $this->picker($request, $user);
        $labels = collect($props['classes'])->pluck('label', 'id');
        $days = $exam ? $this->duty->days($exam) : collect();

        $date = (string) $request->input('date');
        $date = $days->has($date) ? $date : ($days->keys()->first(fn ($d) => $d >= now('Asia/Dhaka')->toDateString()) ?? $days->keys()->first());

        $roomRows = DB::table('exam_rooms')->get()->sort(fn ($a, $b) => strnatcasecmp($a->name, $b->name))->values();
        $names = $roomRows->pluck('name', 'id');
        $sitting = $exam && $date ? $this->duty->rooms($exam->id, $date) : [];
        $duties = $exam && $date ? DB::table('exam_invigilators as i')->join('employees as e', 'e.id', '=', 'i.teacher_id')->where('i.exam_id', $exam->id)->whereDate('i.date', $date)
            ->orderBy('e.name_en')->get(['i.id', 'i.room_id', 'i.teacher_id', 'e.name_en as name'])->groupBy('room_id') : collect();
        $onDay = $date ? $this->duty->onDay($date) : collect();

        $cards = $roomRows->filter(fn ($r) => isset($sitting[$r->id]) || $duties->has($r->id))->map(function ($r) use ($sitting, $duties, $onDay, $names, $labels) {
            $s = $sitting[$r->id] ?? ['classes' => [], 'from' => null, 'to' => null];

            return [
                'room_id' => $r->id, 'room' => $r->name, 'capacity' => $r->bench_rows * $r->bench_columns * $r->per_bench,
                'classes' => collect($s['classes'])->map(fn ($n, $id) => ['label' => $labels[$id] ?? '', 'n' => $n])->values(),
                'time' => $this->time($s['from'], $s['to']),
                'duties' => collect($duties[$r->id] ?? [])->map(fn ($d) => ['id' => (int) $d->id, 'teacher_id' => (int) $d->teacher_id, 'name' => $d->name])->values(),
                // teachers already watching another room at the same time
                'busy' => (object) $this->duty->busy($onDay, $r->id, $s['from'], $s['to'], $names),
            ];
        })->values();

        $others = $roomRows->filter(fn ($r) => $r->is_active && ! $cards->contains('room_id', $r->id))->map(function ($r) use ($onDay, $names) {
            return ['room_id' => $r->id, 'room' => $r->name, 'capacity' => $r->bench_rows * $r->bench_columns * $r->per_bench, 'classes' => [], 'time' => '', 'duties' => [],
                'busy' => (object) $this->duty->busy($onDay, $r->id, null, null, $names)];
        })->values();

        return Inertia::render('Exams/Duty', $props + [
            'days' => $days->map(fn ($ids, $d) => ['date' => $d, 'label' => Carbon::parse($d)->format('d M'), 'weekday' => Carbon::parse($d)->format('l'),
                'classes' => collect($ids)->map(fn ($i) => $labels[$i] ?? null)->filter()->values()])->values(),
            'date' => $date,
            'cards' => $cards,
            'others' => $others,
            'teachers' => $exam ? Employee::teachers()->orderBy('name_en')->get(['id', 'name_en'])->map(fn ($t) => ['id' => $t->id, 'name' => $t->name_en])->values() : [],
            'noSeats' => $exam && $date && ! $sitting,
        ]);
    }

    private function time(?string $from, ?string $to): string
    {
        $clock = fn ($t) => Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('h:i A');

        return $from && $to ? $clock($from) . ' – ' . $clock($to) : '';
    }

    public function add(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $request->validate(['exam' => ['required', 'integer', 'exists:exams,id'], 'date' => ['required', 'date_format:Y-m-d'], 'room' => ['required', 'integer'], 'teacher' => ['required', 'integer']]);
        $message = $this->duty->add(Exam::findOrFail($d['exam']), $d['date'], $d['room'], $d['teacher'], $user);

        return back()->with('success', $message);
    }

    public function remove(Request $request, int $duty)
    {
        $user = $this->need($request, 'exams.manage');
        $row = DB::table('exam_invigilators')->where('id', $duty)->first() ?? abort(404);
        $message = $this->duty->remove(Exam::findOrFail($row->exam_id), $duty, $user);

        return back()->with('success', $message);
    }

    /** one page for each exam day (or the day asked for): room, classes, hours and teachers, with a place to sign */
    public function print(Request $request, TabulationBuilder $school)
    {
        $this->need($request, 'exams.manage');
        $exam = Exam::findOrFail((int) $request->input('exam'));
        $labels = collect($this->classOptions($this->examClasses($request->user(), $exam)))->pluck('label', 'id');
        $days = $this->duty->days($exam);
        $only = (string) $request->input('date');
        $rooms = DB::table('exam_rooms')->get()->sort(fn ($a, $b) => strnatcasecmp($a->name, $b->name))->values();
        $duties = DB::table('exam_invigilators as i')->join('employees as e', 'e.id', '=', 'i.teacher_id')->where('i.exam_id', $exam->id)->orderBy('e.name_en')
            ->get(['i.room_id', 'i.date', 'e.name_en as name', 'e.phone'])->groupBy(fn ($r) => substr((string) $r->date, 0, 10));

        $sheets = $days->filter(fn ($ids, $d) => ! $only || $d === $only)->map(function ($ids, $d) use ($exam, $rooms, $duties, $labels) {
            $sitting = $this->duty->rooms($exam->id, $d);
            $byRoom = collect($duties[$d] ?? [])->groupBy('room_id');

            return ['date' => Carbon::parse($d)->format('d M Y'), 'weekday' => Carbon::parse($d)->format('l'),
                'classes' => collect($ids)->map(fn ($i) => $labels[$i] ?? null)->filter()->values()->all(),
                'rows' => $rooms->filter(fn ($r) => isset($sitting[$r->id]) || $byRoom->has($r->id))->map(fn ($r) => [
                    'room' => $r->name,
                    'classes' => collect($sitting[$r->id]['classes'] ?? [])->map(fn ($n, $id) => ($labels[$id] ?? '') . ': ' . $n)->implode(' · '),
                    'time' => $this->time($sitting[$r->id]['from'] ?? null, $sitting[$r->id]['to'] ?? null),
                    'teachers' => collect($byRoom[$r->id] ?? [])->pluck('name')->all(),
                ])->values()->all()];
        })->values();

        abort_if($sheets->isEmpty(), 404, 'No exam day found.');
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view('print.exam-duty', ['sheets' => $sheets, 'exam' => $exam, 'school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'],
            'asked' => $asked, 'orientation' => $asked === 'auto' ? 'portrait' : $asked, 'keep' => $request->except('orientation'), 'watermark' => true]);
    }
}
