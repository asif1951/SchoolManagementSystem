<?php

namespace App\Http\Controllers\Attendance;

use App\Models\SchoolClass;
use App\Services\Attendance\Access;
use App\Services\Attendance\Calculator;
use App\Services\Attendance\Register;
use App\Services\Attendance\Settings;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TakeController extends Controller
{
    public function index(Request $request, Register $register, Calculator $calc)
    {
        $user = $this->need($request, 'attendance.view', 'attendance.take');

        // a person who only reports goes where their work is
        $year = $this->year($request);
        $date = $this->date($request);
        $classes = $this->classes($user, $user->canDo('attendance.take') ? 'attendance.take' : 'attendance.view', $request->filled('year') ? $year : substr($date, 0, 4));
        $class = $request->filled('class') ? SchoolClass::findOrFail((int) $request->input('class')) : null;
        $sheet = null;

        if ($class) {
            abort_unless(Access::can($user, 'attendance.view', $class->id) || Access::can($user, 'attendance.take', $class->id), 403);
            $sheet = $register->sheet($user, $class, $date, $request->filled('period') ? (int) $request->input('period') : null);
        }

        // the overview: every class of the day, narrowed and paged here on the server
        $cards = [];
        $overview = null;
        $paging = null;
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 60);
        $state = in_array($request->input('state'), ['pending', 'partial', 'taken', 'closed', 'none'], true) ? $request->input('state') : '';

        if (! $class) {
            $status = $register->status($classes, $date);
            $all = collect($this->options($classes))->map(fn ($c) => $c + ['status' => $status[$c['id']]]);
            $limits = [];

            foreach ($classes as $c) {
                $limit = Access::subjectLimit($user, 'attendance.view', $c->id);

                if ($limit !== null) {
                    $limits[$c->id] = $limit;
                }
            }

            $overview = [
                'classes' => $all->count(), 'states' => (object) $all->countBy(fn ($c) => $c['status']['state'])->all(),
                'totals' => $calc->totals(['from' => $date, 'to' => $date, 'class_ids' => $classes->pluck('id')->all() ?: [0], 'subject_limits' => $limits]),
            ];
            $matching = $all
                ->when($state !== '', fn ($c) => $c->filter(fn ($x) => $x['status']['state'] === $state))
                ->when($search !== '', fn ($c) => $c->filter(fn ($x) => mb_stripos($x['label'] . ' ' . $x['teacher'], $search) !== false));
            [$cards, $paging] = $this->slice($request, $matching->values()->all(), 24);
        }

        $labels = collect($this->options($classes))->pluck('label', 'id');

        return Inertia::render('Attendance/Take', [
            'year' => substr($date, 0, 4), 'years' => $this->years(), 'date' => $date,
            'classes' => $cards, 'overview' => $overview, 'pagination' => $paging, 'filters' => ['search' => $search, 'state' => $state],
            'classInfo' => $class ? $this->options(collect([$class]))[0] : null,
            'sheet' => $sheet,
            'conflicts' => ! $class && $user->canDo('attendance.settings')
                ? collect($register->conflicts(null, substr($date, 0, 4) . '-01-01', substr($date, 0, 4) . '-12-31', 20))
                    ->map(fn ($c) => $c + ['class' => $labels[$c['class_id']] ?? '?'])->all() : [],
            'defaultStatus' => Settings::get('default_status'),
        ]);
    }

    public function store(Request $request, Register $register)
    {
        $this->need($request, 'attendance.take', 'attendance.edit', 'attendance.edit_old');
        $d = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'period_id' => ['nullable', 'integer'],
            'revision' => ['nullable', 'integer'],
            'entries' => ['required', 'array', 'max:1000'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.status' => ['nullable', 'in:present,absent,late,leave'],
            'entries.*.remark' => ['nullable', 'string', 'max:255'],
        ]);

        $session = $register->save($request->user(), SchoolClass::findOrFail($d['class_id']), $d['date'], $d['period_id'] ?? null, $d['entries'], $d['revision'] ?? null);

        return back()->with('success', __($session->revision > 1 ? 'attendance.msg.updated' : 'attendance.msg.saved'));
    }
}
