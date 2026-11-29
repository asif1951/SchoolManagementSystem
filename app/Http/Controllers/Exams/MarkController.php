<?php

namespace App\Http\Controllers\Exams;

use App\Services\Exams\Marks;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Mark Entry (one subject), Class Wise Mark Entry (all subjects) and the blank mark sheet. */
class MarkController extends Controller
{
    public function __construct(private Marks $marks)
    {
    }

    public function entry(Request $request)
    {
        $user = $this->need($request, 'results.view');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user, 'results.view');
        $subjects = [];
        $sheet = null;
        $subjectId = (int) $request->input('subject') ?: null;

        if ($exam && $class) {
            $full = $subjectId ? $this->marks->sheet($user, $exam, $class, [$subjectId]) : null;
            $subjects = collect($this->marks->sheet($user, $exam, $class)['subjects'])->map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'locked' => $s['locked']])->all();

            if ($subjectId) {
                abort_unless($full['subjects'], 403);
                $sheet = $full;
            }
        }

        return Inertia::render('Exams/MarkEntry', $props + ['mode' => 'single', 'subjects' => $subjects, 'subjectId' => $subjectId, 'sheet' => $sheet]);
    }

    public function classEntry(Request $request)
    {
        $user = $this->need($request, 'results.view');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user, 'results.view');

        return Inertia::render('Exams/MarkEntry', $props + ['mode' => 'class', 'subjects' => [], 'subjectId' => null, 'sheet' => $exam && $class ? $this->marks->sheet($user, $exam, $class) : null]);
    }

    public function save(Request $request)
    {
        $user = $this->need($request, 'results.enter');
        $d = $request->validate([
            'exam' => ['required', 'integer'], 'class' => ['required', 'integer'],
            'subjects' => ['required', 'array', 'min:1', 'max:60'], 'subjects.*.id' => ['required', 'integer', 'distinct'], 'subjects.*.revision' => ['required', 'integer', 'min:0'],
            'subjects.*.rows' => ['required', 'array', 'min:1', 'max:1000'], 'subjects.*.rows.*.student_id' => ['required', 'integer'],
            'subjects.*.rows.*.absent' => ['boolean'], 'subjects.*.rows.*.marks' => ['array', 'max:10'], 'subjects.*.rows.*.marks.*' => ['nullable', 'numeric'],
        ]);
        [$exam, $class] = $this->pair($request, $user, 'results.view');
        $n = $this->marks->save($user, $exam, $class, collect($d['subjects'])->keyBy('id')->all());

        return back()->with('success', "Marks saved ({$n} " . ($n === 1 ? 'entry' : 'entries') . ').');
    }

    public function lock(Request $request)
    {
        $user = $this->need($request, 'results.lock', 'results.unlock');
        $d = $request->validate(['exam' => ['required', 'integer'], 'class' => ['required', 'integer'], 'subjects' => ['required', 'array', 'min:1', 'max:60'], 'subjects.*' => ['integer'], 'lock' => ['required', 'boolean']]);
        [$exam, $class] = $this->pair($request, $user, 'results.view');

        foreach (array_unique($d['subjects']) as $subject) {
            $this->marks->lock($user, $exam, $class, (int) $subject, (bool) $d['lock']);
        }

        return back()->with('success', $d['lock'] ? 'Locked. The marks can no longer be changed.' : 'Unlocked.');
    }

    public function blank(Request $request)
    {
        $user = $this->need($request, 'results.view');
        ['exam' => $exam, 'class' => $class, 'props' => $props] = $this->picker($request, $user, 'results.view');

        return Inertia::render('Exams/Blank', $props + [
            'subjects' => $exam && $class ? collect($this->marks->sheet($user, $exam, $class)['subjects'])->map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'students' => count($s['takers']), 'parts' => array_column($s['parts'], 'code')])->all() : [],
        ]);
    }
}
