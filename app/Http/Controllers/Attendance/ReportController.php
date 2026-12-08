<?php

namespace App\Http\Controllers\Attendance;

use App\Jobs\ExportAttendanceReport;
use App\Models\BackgroundTask;
use App\Models\RoutinePeriod;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Services\Attendance\Access;
use App\Services\Attendance\Periods;
use App\Services\Attendance\Reports;
use App\Services\Attendance\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ReportController extends Controller
{
    /** larger exports are written in the background */
    private const AT_ONCE = 3000;

    public static function filtersFrom(Request $request, string $year): array
    {
        $f = ['year' => $year];

        foreach (['period', 'date', 'from', 'to', 'class_name', 'class_id', 'group_id', 'shift_id', 'student_id', 'subject_id', 'period_id', 'status'] as $k) {
            $v = $request->input($k);

            if (is_scalar($v) && (string) $v !== '') {
                $f[$k] = mb_substr((string) $v, 0, 60);
            }
        }

        // several sections or students at once: "3,5,8"
        foreach (['class_ids', 'student_ids'] as $k) {
            $v = $request->input($k);
            $ids = array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : explode(',', (string) $v)), fn ($i) => $i > 0)));

            if ($ids) {
                $f[$k] = array_slice($ids, 0, 200);
            }
        }

        foreach (['date', 'from', 'to'] as $k) {
            if (isset($f[$k]) && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$k]) || strtotime($f[$k]) === false)) {
                unset($f[$k]);
            }
        }

        return $f;
    }

    public function index(Request $request, Reports $reports, Periods $periods)
    {
        $user = $this->need($request, 'attendance.reports');
        $year = $this->year($request);
        $type = isset(Reports::TYPES[$request->input('type')]) ? $request->input('type') : 'students';
        $f = self::filtersFrom($request, $year);
        $classes = $this->classes($user, 'attendance.reports', $year);
        $report = $reports->build($user, $type, $f);

        // search, sort and page on the server: only one page travels
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 60);
        $sort = (string) $request->input('sort', '');
        $report = $reports->refine($report, $search, $sort, (string) $request->input('dir', 'asc'));
        [$report['rows'], $paging] = $this->slice($request, $report['rows'], 50);

        $ids = $classes->pluck('id');
        $periodWise = DB::table('attendance_sessions')->whereIn('class_id', $ids)->where('mode', 'period')->exists()
            || DB::table('attendance_modes')->where('mode', 'period')->exists();

        return Inertia::render('Attendance/Reports', [
            'year' => $year, 'years' => $this->years(), 'type' => $type, 'report' => $report,
            'pagination' => $paging,
            'types' => collect(Reports::TYPES)->filter(fn ($g) => $g !== 'period' || $periodWise)->all(),
            'filters' => $f + ['search' => $search, 'sort' => $sort, 'dir' => $request->input('dir', 'asc'), 'period' => $f['period'] ?? Settings::get('default_period')],
            'options' => [
                'threshold' => (float) Settings::get('low_threshold'),
                'classes' => $this->options($classes), 'parts' => $periods->parts($year),
                'groups' => StudyGroup::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
                'shifts' => Shift::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
                'subjects' => $periodWise ? DB::table('attendance_sessions as s')->whereIn('s.class_id', $ids)->whereNotNull('s.subject_id')->distinct()->orderBy('s.subject_name')->get(['s.subject_id as id', 's.subject_name as name'])->unique('id')->values() : [],
                'periods' => $periodWise ? RoutinePeriod::whereIn('id', DB::table('attendance_sessions')->whereIn('class_id', $ids)->whereNotNull('period_id')->distinct()->pluck('period_id'))->orderBy('starts_at')->get(['id', 'name']) : [],
                'students' => $this->picked($ids, $f),
            ],
            'canExport' => $user->canDo('attendance.export'), 'canPrint' => $user->canDo('attendance.print') || $user->canDo('attendance.reports'),
        ]);
    }

    /** the chosen students, so their names can be shown */
    private function picked($classIds, array $f): array
    {
        $wanted = $f['student_ids'] ?? (isset($f['student_id']) ? [(int) $f['student_id']] : []);

        return $wanted ? Student::whereIn('class_id', $classIds)->whereIn('id', $wanted)->orderBy('class_id')->orderBy('roll_number')
            ->get(['id', 'student_name', 'roll_number', 'student_id'])->all() : [];
    }

    /** students to pick for the student filter */
    public function students(Request $request)
    {
        $user = $this->need($request, 'attendance.reports');
        $q = trim((string) $request->input('q', ''));
        $classes = $this->classes($user, 'attendance.reports', $this->year($request));
        $labels = collect($this->options($classes))->pluck('label', 'id');

        return response()->json($q === '' ? [] : Student::whereIn('class_id', $classes->pluck('id'))
            ->where(fn ($w) => $w->where('student_name', 'like', "%{$q}%")->orWhere('student_id', 'like', "{$q}%")->orWhere('roll_number', $q))
            ->orderBy('class_id')->orderBy('roll_number')->limit(20)->get(['id', 'student_name', 'roll_number', 'student_id', 'class_id'])
            ->map(fn ($s) => $s->only(['id', 'student_name', 'roll_number', 'student_id']) + ['class' => $labels[$s->class_id] ?? '']));
    }

    public function export(Request $request, Reports $reports)
    {
        $user = $this->need($request, 'attendance.export');
        $year = $this->year($request);
        $type = isset(Reports::TYPES[$request->input('type')]) ? $request->input('type') : 'students';
        $format = $request->input('format') === 'csv' ? 'csv' : 'xlsx';
        $f = self::filtersFrom($request, $year);

        // exporting is limited to the classes the export permission covers
        $allowed = $this->classes($user, 'attendance.export', $year)->pluck('id')->map(fn ($i) => (int) $i);
        $asked = array_merge($f['class_ids'] ?? [], isset($f['class_id']) ? [(int) $f['class_id']] : []);
        abort_if(array_diff($asked, $allowed->all()) !== [], 403);

        // nothing chosen by someone who may export only some classes: just those
        if (Access::classIds($user, 'attendance.export') !== null && ! $asked) {
            $f['class_ids'] = $allowed->all() ?: [-1];
        }

        $refine = ['search' => mb_substr((string) $request->input('search', ''), 0, 60), 'sort' => (string) $request->input('sort', ''), 'dir' => (string) $request->input('dir', 'asc')];
        $report = $reports->refine($reports->build($user, $type, $f), ...$refine);

        $payload = ['type' => $type, 'filters' => $f, 'format' => $format, 'locale' => app()->getLocale()] + $refine;

        if (count($report['rows']) > self::AT_ONCE) {
            $task = BackgroundTask::queue('attendance_export', $user, $payload, count($report['rows']));
            ExportAttendanceReport::dispatch($task->id);

            return response()->json(['task' => $task->id]);
        }

        Storage::disk('local')->makeDirectory('exports');
        $file = Storage::disk('local')->path('exports/att-' . uniqid('', true) . ".{$format}");
        ExportAttendanceReport::write($report, $format, $file);

        // a single student's file carries their ID in its name
        $one = $this->picked($allowed, $f);
        $who = count($one) === 1 ? '-' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $one[0]->student_id) : '';

        return response()->download($file, "attendance-{$type}{$who}-{$report['range']['from']}-{$report['range']['to']}.{$format}")->deleteFileAfterSend();
    }

    public function task(Request $request, BackgroundTask $task)
    {
        abort_unless($task->type === 'attendance_export' && $task->user_id === $request->user()->id, 404);

        return response()->json($task->toProgress() + ['summary' => $task->summary, 'status' => $task->status]);
    }

    public function download(Request $request, BackgroundTask $task)
    {
        $this->need($request, 'attendance.export');
        abort_unless($task->type === 'attendance_export' && $task->user_id === $request->user()->id, 404);
        $file = $task->summary['file'] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file), 404);

        return Storage::disk('local')->download($file, $task->summary['name']);
    }
}
