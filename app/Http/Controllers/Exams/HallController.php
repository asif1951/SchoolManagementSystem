<?php

namespace App\Http\Controllers\Exams;

use App\Services\Exams\Hall;
use App\Services\Exams\Marks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Admit Card Issue, Exam Seat Plan and Exam Summary. */
class HallController extends Controller
{
    public function __construct(private Hall $hall)
    {
    }

    public function admit(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user);

        return Inertia::render('Exams/Admit', $props + ['students' => $exam && $class ? $this->hall->admitList($exam, $class) : null]);
    }

    private function students(Request $request): array
    {
        return $request->validate(['exam' => ['required', 'integer'], 'class' => ['required', 'integer'], 'students' => ['required', 'array', 'min:1', 'max:1000'], 'students.*' => ['integer'], 'dues_note' => ['nullable', 'string', 'max:200']]);
    }

    public function issue(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $this->students($request);
        [$exam, $class] = $this->pair($request, $user);
        $r = $this->hall->issue($exam, $class, $d['students'], $user, trim((string) ($d['dues_note'] ?? '')) ?: null);
        $message = "{$r['issued']} admit card(s) issued." . ($r['held'] ? " {$r['held']} held back because of unpaid fees." : '');

        return back()->with($r['held'] && ! $r['issued'] ? 'error' : 'success', $message);
    }

    public function revoke(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $this->students($request);
        [$exam, $class] = $this->pair($request, $user);

        return back()->with('success', $this->hall->revoke($exam, $class, $d['students'], $user) . ' admit card(s) withdrawn.');
    }

    public function seats(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        ['exam' => $exam, 'props' => $props] = $this->picker($request, $user);
        $labels = collect($props['classes'])->pluck('label', 'id');
        $selected = collect((array) $request->input('classes', []))->map(fn ($i) => (int) $i)->filter(fn ($i) => $labels->has($i))->unique()->values()->all();
        $term = trim((string) $request->input('q'));
        $rooms = DB::table('exam_rooms')->get()->sort(fn ($a, $b) => strnatcasecmp($a->name, $b->name))->values();

        // seated students of each room and class, and the active students of each class (for the live preview)
        $perRoom = $exam ? DB::table('exam_seats')->where('exam_id', $exam->id)->groupBy('room_id', 'class_id')->selectRaw('room_id, class_id, COUNT(*) n')->get()->groupBy('room_id') : collect();
        $counts = $exam ? DB::table('students')->whereIn('class_id', $labels->keys())->where('status', 'active')->groupBy('class_id')->selectRaw('class_id, COUNT(*) n')->pluck('n', 'class_id') : collect();

        $plan = $rooms->filter(fn ($r) => $perRoom->has($r->id))->map(fn ($r) => [
            'room_id' => $r->id, 'room' => $r->name, 'count' => $perRoom[$r->id]->sum('n'), 'capacity' => $r->bench_rows * $r->bench_columns * $r->per_bench,
            'classes' => $perRoom[$r->id]->map(fn ($g) => ['id' => (int) $g->class_id, 'label' => $labels[$g->class_id] ?? '', 'n' => (int) $g->n])->sortBy(fn ($g) => $labels->keys()->search($g['id']))->values(),
        ])->values();

        $seatedByClass = $perRoom->flatten(1)->groupBy('class_id')->map(fn ($g) => (int) $g->sum('n'));
        // for each class that has seats: how many, and in which rooms; and who holds which place of the bench in each room
        $roomName = $rooms->pluck('name', 'id');
        $done = $exam ? $perRoom->flatten(1)->groupBy('class_id')->map(fn ($g) => ['n' => (int) $g->sum('n'), 'rooms' => $g->map(fn ($x) => $roomName[$x->room_id] ?? '')->filter()->values()->all()]) : collect();
        $used = $exam ? DB::table('exam_seats')->where('exam_id', $exam->id)->groupBy('room_id', 'class_id', 'place')->selectRaw('room_id, class_id, place, COUNT(*) n')->get()
            ->map(fn ($u) => [(int) $u->room_id, (int) $u->class_id, (int) $u->place, (int) $u->n])->values() : collect();


        $rows = $exam
            ? DB::table('exam_seats as x')->join('exam_rooms as r', 'r.id', '=', 'x.room_id')->join('students as s', 's.id', '=', 'x.student_id')->join('classes as c', 'c.id', '=', 'x.class_id')
                ->where('x.exam_id', $exam->id)->when($selected, fn ($q) => $q->whereIn('x.class_id', $selected))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.student_name', 'like', "%{$term}%")->orWhere('s.roll_number', 'like', "{$term}%")->orWhere('r.name', 'like', "%{$term}%")))
                ->orderByClass('c.class_name')->orderBy('c.section')->orderByRaw('CAST(s.roll_number AS UNSIGNED)')->orderBy('s.student_name')
                ->select(['x.class_id', 's.roll_number as roll', 's.student_name as name', 'r.name as room', 'x.bench_row', 'x.bench_column', 'x.place', 'r.bench_columns', 'r.per_bench'])
                ->paginate(25)->withQueryString()->onEachSide(1)
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 25);

        $rows->setCollection($rows->getCollection()->map(fn ($s) => [
            'class' => $labels[$s->class_id] ?? '', 'roll' => $s->roll, 'name' => $s->name, 'room' => $s->room,
            'row' => $s->bench_row, 'bench' => $s->bench_column, 'place' => $s->place,
            'seat' => ($s->bench_row - 1) * $s->bench_columns * $s->per_bench + ($s->bench_column - 1) * $s->per_bench + $s->place,
        ]));

        return Inertia::render('Exams/Seats', $props + [
            'rooms' => $rooms,
            'counts' => (object) $counts->all(),
            'plan' => $plan,
            'done' => (object) $done->all(),
            'used' => $used,
            // the classes that have seats, for printing their seat tokens
            'seated' => $labels->filter(fn ($l, $id) => $seatedByClass->has($id))->map(fn ($l, $id) => ['id' => (int) $id, 'label' => $l, 'count' => $seatedByClass[$id]])->values(),
            'rows' => $rows,
            'selected' => $selected,
            'filters' => ['q' => $term],
        ]);
    }

    public function room(Request $request)
    {
        $this->need($request, 'exams.manage');
        $d = $request->validate([
            'id' => ['nullable', 'integer', 'exists:exam_rooms,id'],
            'name' => ['required', 'string', 'max:60', Rule::unique('exam_rooms', 'name')->ignore((int) $request->input('id'))],
            'bench_rows' => ['required', 'integer', 'between:1,40'], 'bench_columns' => ['required', 'integer', 'between:1,12'], 'per_bench' => ['required', 'integer', 'between:1,4'], 'is_active' => ['required', 'boolean'],
        ]);
        $id = $d['id'] ?? null;
        unset($d['id']);

        if ($id && DB::table('exam_seats')->where('room_id', $id)->exists()) {
            $old = DB::table('exam_rooms')->find($id);

            if ($old->bench_rows != $d['bench_rows'] || $old->bench_columns != $d['bench_columns'] || $old->per_bench != $d['per_bench']) {
                return back()->withErrors(['room' => 'Students are seated in this room. Clear those seat plans before changing its size.']);
            }
        }

        $id ? DB::table('exam_rooms')->where('id', $id)->update($d + ['updated_at' => now()]) : DB::table('exam_rooms')->insert($d + ['created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'The room was saved.');
    }

    public function destroyRoom(Request $request, int $room)
    {
        $this->need($request, 'exams.manage');

        if (DB::table('exam_seats')->where('room_id', $room)->exists()) {
            return back()->withErrors(['room' => 'This room is used in a seat plan. Switch it off instead.']);
        }

        DB::table('exam_rooms')->where('id', $room)->delete();

        return back()->with('success', 'The room was deleted.');
    }

    public function arrange(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $request->validate(['exam' => ['required', 'integer', 'exists:exams,id'], 'classes' => ['required', 'array', 'min:1', 'max:300'], 'classes.*' => ['integer'], 'rooms' => ['required', 'array', 'min:1', 'max:200'], 'rooms.*' => ['integer'], 'mode' => ['nullable', 'in:together,mix,bench'], 'columns' => ['nullable', 'array', 'max:4'], 'columns.*' => ['array', 'max:300'], 'columns.*.*' => ['integer']]);
        $n = $this->hall->arrange(\App\Models\Exam::findOrFail($d['exam']), $d['classes'], $d['rooms'], $user, $d['mode'] ?? 'together', $d['columns'] ?? []);

        return back()->with('success', "{$n} students were seated.");
    }

    public function clear(Request $request)
    {
        $this->need($request, 'exams.manage');
        $d = $request->validate(['exam' => ['required', 'integer', 'exists:exams,id']]);
        DB::table('exam_seats')->where('exam_id', $d['exam'])->delete();

        return back()->with('success', 'The seat plan was cleared.');
    }

    public function summary(Request $request, Marks $marks)
    {
        $user = $this->need($request, 'results.view', 'exams.manage');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user, 'results.view');
        $classes = $exam ? $this->examClasses($user, $exam, 'results.view') : collect();
        $detail = $exam ? $this->hall->classWise($exam, $class ? collect([$class]) : $classes) : [];
        $sheet = null;
        $subjectId = (int) $request->input('subject');

        if ($exam && $class && $subjectId) {
            $full = $marks->sheet($user, $exam, $class, [$subjectId]);
            $subject = $full['subjects'][0] ?? null;
            abort_unless($subject, 403);
            $saved = DB::table('exam_attendance')->where('exam_id', $exam->id)->where('class_id', $class->id)->where('subject_id', $subjectId)->pluck('present', 'student_id');
            $sheet = ['subject_id' => $subjectId, 'subject' => $subject['name'],
                'can' => (\App\Services\Exams\Access::subject($user, $class, $subjectId, 'results.enter') || $user->canDo('exams.manage')) && ! $subject['locked'],
                'students' => collect($full['students'])->whereIn('id', $subject['takers'])->map(fn ($s) => $s + ['present' => isset($saved[$s['id']]) ? (bool) $saved[$s['id']] : null])->values()];
        }

        return Inertia::render('Exams/Summary', $props + [
            // the whole-school figures are for those who see the whole school
            'overall' => $user->canDo('exams.manage') || $user->classScope('results.view') === null ? $this->hall->overall($props['year']) : null,
            'detail' => collect($detail)->map(fn ($d) => $d + ['label' => $this->label($classes->firstWhere('id', $d['id']))])->all(), 'sheet' => $sheet,
        ]);
    }

    public function attendance(Request $request)
    {
        $user = $this->need($request, 'results.enter', 'exams.manage');
        $d = $request->validate(['exam' => ['required', 'integer'], 'class' => ['required', 'integer'], 'subject' => ['required', 'integer'], 'rows' => ['required', 'array', 'min:1', 'max:1000'], 'rows.*.student_id' => ['required', 'integer'], 'rows.*.present' => ['required', 'boolean']]);
        [$exam, $class] = $this->pair($request, $user, 'results.view');
        abort_unless($user->canDo('exams.manage') || \App\Services\Exams\Access::subject($user, $class, $d['subject'], 'results.enter'), 403);
        $this->hall->attend($exam, $class, $d['subject'], collect($d['rows'])->mapWithKeys(fn ($r) => [(int) $r['student_id'] => (bool) $r['present']])->all(), $user);

        return back()->with('success', 'Exam attendance saved.');
    }
}
