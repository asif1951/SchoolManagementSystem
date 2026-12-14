<?php

namespace App\Http\Controllers\Exams;

use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Exams\Performance;
use App\Services\TabulationBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;

/** Student performance: attendance and class test marks, on screen and printed for one student or a whole class. */
class PerformanceController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private Performance $performance)
    {
    }

    public function index(Request $request)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        $chosen = $this->chosen($request, $user);
        $class = $chosen['class'];
        $search = mb_substr(trim((string) $request->input('search')), 0, 60);
        $students = null;

        if ($class) {
            $all = $this->performance->students($class, $search);
            $page = max(1, (int) $request->input('page', 1));
            $page = min($page, max(1, (int) ceil($all->count() / self::PER_PAGE)));
            // only the students on this page are worked out in full
            $cards = $this->performance->cards($class, $chosen['exams'], $all->forPage($page, self::PER_PAGE)->values(), $chosen['from'], $chosen['to']);
            $students = (new LengthAwarePaginator($cards, $all->count(), self::PER_PAGE, $page, ['path' => $request->url()]))->withQueryString();
        }

        return Inertia::render('Exams/Performance', [
            'years' => $chosen['years'], 'year' => $chosen['year'], 'classes' => $this->classOptions($chosen['classes']), 'classId' => $class?->id,
            'available' => $chosen['available']->map(fn ($e) => ['id' => $e->id, 'name' => $e->name])->values(),
            'filters' => ['from' => $chosen['from'], 'to' => $chosen['to'], 'search' => $search, 'exams' => $chosen['picked']],
            'students' => $students,
        ]);
    }

    /** one page for each student (or the one asked for), or the class on one list */
    public function print(Request $request, TabulationBuilder $school)
    {
        $user = $this->need($request, 'results.compile', 'exams.publish');
        $chosen = $this->chosen($request, $user);
        $class = $chosen['class'];
        abort_unless($class, 404);
        $students = $this->performance->students($class);
        $request->filled('student') && $students = $students->where('id', (int) $request->input('student'))->values();
        abort_if($students->isEmpty(), 404, 'There is no student to print.');
        @set_time_limit(300);

        $list = $request->input('mode') === 'list';
        $exams = $chosen['exams'];
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view('print.exam-performance', [
            'school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'], 'asked' => $asked,
            'orientation' => $asked === 'auto' ? ($list && $exams->count() > 4 ? 'landscape' : 'portrait') : $asked, 'keep' => $request->except('orientation'),
            'list' => $list, 'exams' => $exams, 'year' => $chosen['year'], 'class' => $this->label($class), 'from' => $chosen['from'], 'to' => $chosen['to'],
            'cards' => $this->performance->cards($class, $exams, $students, $chosen['from'], $chosen['to']),
        ]);
    }

    /** year → class → date range and tests, with only the classes this user may see the whole result of */
    private function chosen(Request $request, User $user): array
    {
        $years = $this->years();
        $now = (string) now('Asia/Dhaka')->year;
        $year = in_array((string) $request->input('year'), $years, true) ? (string) $request->input('year') : (in_array($now, $years, true) ? $now : $years[0]);
        $scope = $user->canDo('exams.manage') || $user->canDo('exams.publish') ? null : $user->classScope('results.compile');
        $classes = SchoolClass::query()->where('academic_year', $year)->when($scope !== null, fn ($q) => $q->whereIn('id', $scope))
            ->get()->sort([SchoolClass::class, 'compare'])->values();
        $class = null;

        if ($request->filled('class')) {
            $class = $classes->firstWhere('id', (int) $request->input('class'));
            abort_unless($class, 403);
        }

        $date = fn (string $key, string $default) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input($key)) && strtotime((string) $request->input($key)) !== false
            ? (string) $request->input($key) : $default;
        $from = $date('from', substr($year, 0, 4) . '-01-01');
        $to = $date('to', substr($year, 0, 4) . '-12-31');
        $from > $to && [$from, $to] = [$to, $from];

        $available = $class ? $this->performance->exams($class) : collect();

        if ($class && \Illuminate\Support\Facades\DB::table('class_tests')->where('class_id', $class->id)->whereBetween('date', [$from, $to])->exists()) {
            $available = $available->toBase()->push((object) ['id' => Performance::CLASS_TESTS, 'name' => 'Class Tests']);
        }

        $picked = $available->pluck('id')->intersect(array_map('intval', (array) $request->input('exams', [])))->values()->all();

        return [
            'years' => $years, 'year' => $year, 'classes' => $classes, 'class' => $class, 'from' => $from, 'to' => $to, 'available' => $available, 'picked' => $picked,
            // nothing picked means all of them
            'exams' => $picked ? $available->whereIn('id', $picked)->values() : $available,
        ];
    }
}
