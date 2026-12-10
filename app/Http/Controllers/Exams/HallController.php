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
        $seats = $exam ? $this->hall->seats($exam) : collect();

        $labels = collect($props['classes'])->pluck('label', 'id');

        return Inertia::render('Exams/Seats', $props + [
            'rooms' => DB::table('exam_rooms')->orderBy('name')->get(),
            // the classes that have seats, for printing their seat tokens
            'seated' => $seats->groupBy('class_id')->map(fn ($g, $id) => ['id' => (int) $id, 'label' => $labels[$id] ?? trim($g->first()->class_name . ' ' . $g->first()->section), 'count' => $g->count()])
                ->sortBy('label', SORT_NATURAL)->values(),
            'plan' => $seats->groupBy('room_id')->map(fn ($g) => ['room_id' => $g->first()->room_id, 'room' => $g->first()->room, 'count' => $g->count(),
                'classes' => $g->groupBy('class_id')->map(fn ($c) => trim($c->first()->class_name . ' ' . $c->first()->section) . ': ' . $c->count())->values(),
                'seats' => $g->map(fn ($s) => ['row' => $s->bench_row, 'column' => $s->bench_column, 'place' => $s->place, 'roll' => $s->roll, 'name' => $s->name, 'class' => trim("{$s->class_name} {$s->section}")])->values()])->values(),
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
        $d = $request->validate(['exam' => ['required', 'integer', 'exists:exams,id'], 'classes' => ['required', 'array', 'min:1', 'max:300'], 'classes.*' => ['integer'], 'rooms' => ['required', 'array', 'min:1', 'max:200'], 'rooms.*' => ['integer']]);
        $n = $this->hall->arrange(\App\Models\Exam::findOrFail($d['exam']), $d['classes'], $d['rooms'], $user);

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
