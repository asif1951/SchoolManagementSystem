<?php

namespace App\Http\Controllers\Exams;

use App\Services\TabulationBuilder;
use App\Services\Translator;
use App\Support\Lists;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * The public Exam Routine page: one card per published (open) exam and class that has a routine; a draft is not shown.
 * A class drops off the day after its last paper (or when the office closes the exam) and comes back as soon as a new
 * date is set, so nothing has to be cleaned up by hand or by cron.
 */
class PublicRoutineController extends Controller
{
    public function index(Request $request, TabulationBuilder $school)
    {
        $today = now('Asia/Dhaka')->toDateString();

        // exam + class pairs that still have a paper today or later
        $running = fn () => DB::table('exam_schedules as es')
            ->join('exams as e', 'e.id', '=', 'es.exam_id')
            ->join('classes as c', 'c.id', '=', 'es.class_id')
            ->where('e.status', 'open')->where('c.status', 'active')
            ->groupBy('es.exam_id', 'es.class_id', 'e.name', 'e.academic_year', 'c.class_name', 'c.class_title', 'c.section', 'c.section_title')
            ->havingRaw('MAX(es.date) >= ?', [$today])
            ->select(['es.exam_id', 'es.class_id', 'e.name as exam', 'e.academic_year as year', 'c.class_name', 'c.class_title', 'c.section', 'c.section_title'])
            ->selectRaw('MIN(es.date) as first_date, MAX(es.date) as last_date, COUNT(*) as papers');

        $exams = DB::query()->fromSub($running(), 'r')->groupBy('exam_id', 'exam')
            ->selectRaw('exam_id as id, exam as name, COUNT(*) as total')->orderByRaw('MIN(first_date)')->get();

        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'exam' => $exams->contains('id', (int) $request->input('exam')) ? (string) (int) $request->input('exam') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';
        $also = Translator::sourcesLike($f['search']);

        $page = Lists::page($running()
            ->when($f['exam'] !== '', fn ($q) => $q->where('es.exam_id', $f['exam']))
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('c.class_name', 'like', $like)->orWhere('c.class_title', 'like', $like)->orWhere('e.name', 'like', $like)->orWhereIn('e.name', $also)))
            ->orderBy('first_date')->orderByClass('c.class_name')->orderBy('c.section')->orderBy('es.class_id'), 12);

        // the papers of the cards on this page, in one query
        $cards = collect($page->items());
        $papers = $cards->isEmpty() ? collect() : DB::table('exam_schedules as es')->join('subjects as s', 's.id', '=', 'es.subject_id')
            ->whereIn('es.exam_id', $cards->pluck('exam_id')->unique())->whereIn('es.class_id', $cards->pluck('class_id')->unique())
            ->orderBy('es.date')->orderByRaw('es.starts_at IS NULL, es.starts_at')->orderBy('s.name')
            ->get(['es.exam_id', 'es.class_id', 'es.date', 'es.starts_at', 'es.ends_at', 's.name'])
            ->groupBy(fn ($r) => "{$r->exam_id}-{$r->class_id}");

        $day = fn ($d) => Carbon::parse($d);
        $clock = fn ($t) => $t ? Carbon::parse($t)->format('h:i A') : null;
        $instructions = DB::table('exams')->whereIn('id', $cards->pluck('exam_id')->unique())->pluck('instructions', 'id');

        $page->through(fn ($r) => [
            'key' => "{$r->exam_id}-{$r->class_id}",
            'exam' => $r->exam, 'year' => $r->year, 'class' => $this->label($r),
            'from' => $day($r->first_date)->format('d M Y'), 'to' => $day($r->last_date)->format('d M Y'),
            'running' => $day($r->first_date)->toDateString() <= $today,
            'instructions' => $instructions[$r->exam_id] ?? null,
            'papers' => collect($papers->get("{$r->exam_id}-{$r->class_id}", []))->map(fn ($p) => [
                'date' => $day($p->date)->format('d M Y'), 'weekday' => $day($p->date)->format('l'),
                'time' => implode(' – ', array_filter([$clock($p->starts_at), $clock($p->ends_at)])) ?: '—',
                'subject' => $p->name,
            ])->values()->all(),
        ]);

        $info = $school->school();

        return Inertia::render('PublicExamRoutine', [
            'filters' => $f,
            'rows' => $page,
            'exams' => $exams->map(fn ($e) => ['id' => (string) $e->id, 'name' => $e->name, 'total' => (int) $e->total])->all(),
            'school' => ['name' => $info['name'], 'address' => $info['address'], 'color' => $info['color'], 'logo' => $info['logo'] ? '/storage/' . ltrim($info['logo'], '/') : null],
        ]);
    }
}
