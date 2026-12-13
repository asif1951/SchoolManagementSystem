<?php

namespace App\Http\Controllers\Exams;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamComponentType;
use App\Models\GradingScale;
use App\Models\ResultPolicy;
use App\Models\SchoolClass;
use App\Services\Exams\Papers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Create Exam and Config, and Exam List and Filter. */
class SetupController extends Controller
{
    private function fail(string $message, string $field = 'exam'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function published(Exam $exam): bool
    {
        return DB::table('exam_classes')->where('exam_id', $exam->id)->whereNotNull('published_at')->exists();
    }

    public function index(Request $request)
    {
        $this->need($request, 'exams.manage', 'exams.publish');
        $years = $this->years();
        $year = in_array((string) $request->input('year'), $years, true) ? (string) $request->input('year') : $years[0];
        $status = in_array($request->input('status'), ['draft', 'open', 'closed'], true) ? $request->input('status') : '';
        $search = mb_substr(trim((string) $request->input('search')), 0, 100);

        $exams = Exam::forYear($year)->when($status, fn ($q) => $q->where('status', $status))->when($search !== '', fn ($q) => $q->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->ordered()->get();
        $ids = $exams->pluck('id');
        $classes = DB::table('exam_classes')->whereIn('exam_id', $ids)->groupBy('exam_id')->selectRaw('exam_id, COUNT(*) n, COUNT(processed_at) processed, COUNT(published_at) published')->get()->keyBy('exam_id');
        $marks = DB::table('exam_marks')->whereIn('exam_id', $ids)->groupBy('exam_id')->selectRaw('exam_id, COUNT(*) n')->pluck('n', 'exam_id');

        return Inertia::render('Exams/List', [
            'years' => $years, 'filters' => ['year' => $year, 'status' => $status, 'search' => $search],
            'exams' => $exams->map(fn ($e) => [
                'id' => $e->id, 'name' => $e->name, 'status' => $e->status, 'is_class_test' => $e->is_class_test, 'adds' => collect($e->shares)->map(fn ($s) => ($exams->firstWhere('id', $s['exam'])?->name ?? Exam::find($s['exam'])?->name) . ' ' . $s['percent'] . '%')->implode(', '), 'is_final' => (bool) $e->is_final,
                'starts_on' => $e->starts_on?->toDateString(), 'ends_on' => $e->ends_on?->toDateString(),
                'classes' => (int) ($classes[$e->id]->n ?? 0), 'processed' => (int) ($classes[$e->id]->processed ?? 0), 'published' => (int) ($classes[$e->id]->published ?? 0), 'marks' => (int) ($marks[$e->id] ?? 0),
            ])->all(),
            'canManage' => $request->user()->canDo('exams.manage'),
        ]);
    }

    public function create(Request $request, Papers $papers)
    {
        $this->need($request, 'exams.manage');
        $exam = $request->filled('exam') ? Exam::findOrFail((int) $request->input('exam')) : null;
        $years = $this->years();
        $year = $exam?->academic_year ?? (in_array((string) $request->input('year'), $years, true) ? (string) $request->input('year') : $years[0]);
        $all = SchoolClass::inSchoolOrder(SchoolClass::where('academic_year', $year)->where('status', 'active')->get());
        $mine = $exam ? $this->examClasses($request->user(), $exam) : collect();
        $class = $mine->firstWhere('id', (int) $request->input('class'));
        $config = null;

        if ($class) {
            $schedule = DB::table('exam_schedules')->where('exam_id', $exam->id)->where('class_id', $class->id)->get()->keyBy('subject_id');
            $config = ['class_id' => $class->id, 'subjects' => array_map(fn ($s) => [
                'id' => $s['id'], 'name' => $s['name'], 'optional' => $s['optional'],
                'date' => isset($schedule[$s['id']]) ? substr($schedule[$s['id']]->date, 0, 10) : null, 'starts_at' => $schedule[$s['id']]->starts_at ?? null, 'ends_at' => $schedule[$s['id']]->ends_at ?? null,
                'parts' => array_values(array_filter($s['parts'], fn ($p) => $p['component'] !== 0)),
            ], $papers->subjects($exam, $class))];
        }

        ResultPolicy::forYear($year);

        return Inertia::render('Exams/Create', [
            'years' => $years, 'year' => $year,
            'exam' => $exam ? ['id' => $exam->id, 'name' => $exam->name, 'status' => $exam->status, 'weight' => (float) $exam->weight, 'sort_order' => $exam->sort_order, 'is_final' => (bool) $exam->is_final,
                'instructions' => $exam->instructions, 'starts_on' => $exam->starts_on?->toDateString(), 'ends_on' => $exam->ends_on?->toDateString(), 'class_ids' => $mine->pluck('id')->all(), 'shares' => $exam->shares ?? [], 'is_class_test' => $exam->is_class_test] : null,
            'exams' => Exam::forYear($year)->ordered()->get(['id', 'name', 'is_class_test']),
            'classes' => $this->classOptions($all), 'config' => $config,
            'types' => ExamComponentType::orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code', 'sort_order', 'is_active']),
            'scales' => GradingScale::with('rows')->orderBy('name')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'is_default' => $s->is_default,
                'rows' => $s->rows->map(fn ($r) => ['min_percent' => (float) $r->min_percent, 'grade' => $r->grade, 'grade_point' => (float) $r->grade_point, 'is_fail' => $r->is_fail])->values()]),
            'policy' => ResultPolicy::forYear($year)->only(['academic_year', 'require_component_pass', 'grading_scale_id', 'optional_rule', 'optional_threshold', 'attendance_marks']),
        ]);
    }

    private function details(Request $request, ?Exam $exam = null): array
    {
        $request->merge(['name' => trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('name')))]);
        $year = $exam?->academic_year ?? (string) $request->input('academic_year');

        return $request->validate([
            'academic_year' => [$exam ? 'sometimes' : 'required', 'string', 'regex:/^\d{4}(-\d{2,4})?$/'],
            'name' => ['required', 'string', 'max:100', Rule::unique('exams', 'name')->where('academic_year', $year)->ignore($exam?->id)],
            'weight' => ['required', 'numeric', 'between:0,100'],
            'sort_order' => ['nullable', 'integer', 'between:0,65000'],
            'is_final' => ['required', 'boolean'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'is_class_test' => ['sometimes', 'boolean'],
            'shares' => ['sometimes', 'array', 'max:20'],
            'shares.*.exam' => ['required', 'integer', 'distinct', Rule::exists('exams', 'id')->where('academic_year', $year)->where('is_class_test', false), Rule::notIn([$exam?->id])],
            'shares.*.percent' => ['required', 'numeric', 'gt:0', 'lt:100'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'required_with:starts_on'],
            'class_ids' => ['required', 'array', 'min:1', 'max:300'],
            'class_ids.*' => ['integer', 'distinct', Rule::exists('classes', 'id')->where('academic_year', $year)],
        ]);
    }

    private function write(Exam $exam, array $d): void
    {
        $classIds = $d['class_ids'];
        unset($d['class_ids'], $d['academic_year']);
        $d['sort_order'] = $d['sort_order'] ?? 0;
        $changed = false;

        // a class test is neither a final exam nor a result that other exams are added to
        if ($d['is_class_test'] ?? $exam->is_class_test) {
            $d['is_final'] = false;
            $d['shares'] = [];
        }

        if (array_key_exists('shares', $d)) {
            $new = collect($d['shares'])->map(fn ($s) => ['exam' => (int) $s['exam'], 'percent' => round((float) $s['percent'], 2)])->sortBy('exam')->values();
            $new->sum('percent') < 100 || $this->fail('The other exams must add up to less than 100%: this exam needs a share too.', 'shares');
            $changed = $new->all() != collect($exam->shares ?? [])->sortBy('exam')->values()->all();
            $changed && $exam->exists && $this->published($exam) && $this->fail('This result is published, so the marks added to it are locked. Unpublish first.', 'shares');
            $d['shares'] = $new->all() ?: null;
        }

        $exam->forceFill($d)->save();
        $changed && DB::table('exam_classes')->where('exam_id', $exam->id)->whereNotNull('processed_at')->update(['stale' => true]);
        $exam->wasChanged('is_class_test') && Exam::markStale($exam);
        // one final exam a year: promotion reads it
        if ($exam->is_final) {
            Exam::forYear($exam->academic_year)->where('id', '!=', $exam->id)->update(['is_final' => false]);
        }

        $have = DB::table('exam_classes')->where('exam_id', $exam->id)->pluck('class_id')->all();
        $gone = array_values(array_diff($have, $classIds));

        if ($gone) {
            if (DB::table('exam_marks')->where('exam_id', $exam->id)->whereIn('class_id', $gone)->exists() || DB::table('exam_classes')->where('exam_id', $exam->id)->whereIn('class_id', $gone)->whereNotNull('published_at')->exists()) {
                $this->fail('A class with marks or a published result cannot be removed from the exam.', 'class_ids');
            }

            foreach (['exam_classes', 'exam_schedules', 'exam_attendance', 'exam_sheets', 'exam_results', 'exam_admit_cards', 'exam_seats'] as $table) {
                DB::table($table)->where('exam_id', $exam->id)->whereIn('class_id', $gone)->delete();
            }

            DB::table('exam_papers')->where('exam_id', $exam->id)->whereIn('class_id', $gone)->delete();
        }

        $now = now();
        DB::table('exam_classes')->insertOrIgnore(array_map(fn ($id) => ['exam_id' => $exam->id, 'class_id' => $id, 'created_at' => $now, 'updated_at' => $now], array_values(array_diff($classIds, $have))));
        $exam->is_class_test || $this->takeParts($exam, array_values(array_diff($classIds, $have)));
    }

    private function partNamed(string $name): int
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $name !== '' || $this->fail('Write the name of the new mark part.', 'subjects');
        $type = ExamComponentType::where('name', $name)->first()
            ?? ExamComponentType::create(['name' => $name, 'sort_order' => (int) ExamComponentType::max('sort_order') + 1, 'is_active' => true]);
        $type->is_active || $type->update(['is_active' => true]);

        return $type->id;
    }

    /** a class joining an exam gets the mark parts and pass marks it already has in the year's other exams */
    private function takeParts(Exam $exam, array $classIds): void
    {
        $others = Exam::forYear($exam->academic_year)->where('id', '!=', $exam->id)->where('is_class_test', false)->pluck('id');
        $now = now();

        foreach ($classIds as $classId) {
            $source = DB::table('exam_papers')->whereIn('exam_id', $others)->where('class_id', $classId)->max('exam_id');

            if (! $source) {
                continue;
            }

            DB::table('exam_papers')->insert(DB::table('exam_papers')->where('exam_id', $source)->where('class_id', $classId)->get()
                ->map(fn ($p) => ['exam_id' => $exam->id, 'class_id' => $classId, 'subject_id' => $p->subject_id, 'component_type_id' => $p->component_type_id,
                    'full_marks' => $p->full_marks, 'pass_marks' => $p->pass_marks, 'sort_order' => $p->sort_order, 'created_at' => $now, 'updated_at' => $now])->all());
        }
    }

    public function store(Request $request)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $this->details($request);

        $exam = DB::transaction(function () use ($d, $user) {
            $exam = new Exam(['academic_year' => $d['academic_year']]);
            $exam->status = 'draft';
            $this->write($exam, $d);
            AuditLog::record($exam, 'exam.created', ['name' => $exam->name], $user->id);

            return $exam;
        });

        return redirect()->route('exam.create', ['exam' => $exam->id])->with('success', "Exam \"{$exam->name}\" created. Now set the dates and marks of each class.");
    }

    public function update(Request $request, Exam $exam)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $this->details($request, $exam);

        DB::transaction(function () use ($exam, $d, $user) {
            $this->write($exam, $d);
            AuditLog::record($exam, 'exam.updated', ['name' => $exam->name], $user->id);
        });

        return back()->with('success', 'The exam was saved.');
    }

    public function status(Request $request, Exam $exam)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $request->validate(['status' => ['required', 'in:draft,open,closed']]);

        if ($d['status'] === 'draft' && DB::table('exam_marks')->where('exam_id', $exam->id)->exists()) {
            $this->fail('Marks are already entered: close the exam instead of making it a draft.');
        }

        $before = $exam->status;
        $exam->update(['status' => $d['status']]);
        AuditLog::record($exam, 'exam.status', ['from' => $before, 'to' => $d['status']], $user->id);

        return back()->with('success', "\"{$exam->name}\" is now {$d['status']}.");
    }

    public function destroy(Request $request, Exam $exam)
    {
        $user = $this->need($request, 'exams.manage');

        if ($this->published($exam) || DB::table('exam_marks')->where('exam_id', $exam->id)->exists()) {
            $this->fail('An exam with marks or published results cannot be deleted. Close it instead.');
        }

        DB::transaction(function () use ($exam, $user) {
            AuditLog::record($exam, 'exam.deleted', ['name' => $exam->name, 'year' => $exam->academic_year], $user->id);
            $exam->delete();
        });

        return redirect()->route('exam.list')->with('success', 'The exam was deleted.');
    }

    /** dates, times and mark parts of one class's subjects, optionally copied to other classes of the exam */
    public function config(Request $request, Exam $exam)
    {
        $user = $this->need($request, 'exams.manage');
        $d = $request->validate([
            'class_id' => ['required', 'integer'], 'copy_to' => ['array', 'max:300'], 'copy_to.*' => ['integer'], 'all_exams' => ['sometimes', 'boolean'],
            'subjects' => ['required', 'array', 'max:60'], 'subjects.*.id' => ['required', 'integer', 'distinct'],
            'subjects.*.date' => ['nullable', 'date_format:Y-m-d'], 'subjects.*.starts_at' => ['nullable', 'date_format:H:i'], 'subjects.*.ends_at' => ['nullable', 'date_format:H:i'],
            'subjects.*.parts' => ['array', 'max:10'],
            'subjects.*.parts.*.component' => ['required_without:subjects.*.parts.*.name', 'nullable', 'integer', 'exists:exam_component_types,id'],
            'subjects.*.parts.*.name' => ['nullable', 'string', 'max:60'],
            'subjects.*.parts.*.full' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'subjects.*.parts.*.pass' => ['required', 'numeric', 'min:0'],
        ]);
        $classes = $this->examClasses($user, $exam)->keyBy('id');
        $source = $classes[$d['class_id']] ?? abort(404);
        $targets = collect([$source->id, ...($d['copy_to'] ?? [])])->unique()->map(fn ($id) => $classes[$id] ?? abort(422));

        // a part typed by name ("Assignment") becomes a mark part of the school, or is the one already called that
        foreach ($d['subjects'] as &$subject) {
            foreach ($subject['parts'] ?? [] as $i => $p) {
                if (empty($p['component'])) {
                    $subject['parts'][$i]['component'] = $this->partNamed((string) ($p['name'] ?? ''));
                }
            }
        }
        unset($subject);

        foreach ($d['subjects'] as $s) {
            $parts = $s['parts'] ?? [];
            count(array_unique(array_column($parts, 'component'))) === count($parts) || $this->fail('The same mark part is listed twice for a subject.', 'subjects');
            collect($parts)->contains(fn ($p) => $p['pass'] > $p['full']) && $this->fail('Pass marks cannot be more than full marks.', 'subjects');
            ! empty($s['starts_at']) && ! empty($s['ends_at']) && $s['ends_at'] <= $s['starts_at'] && $this->fail('A paper must end after it starts.', 'subjects');
        }

        // two papers of one class cannot be at the same time
        $timed = collect($d['subjects'])->filter(fn ($s) => ! empty($s['date']) && ! empty($s['starts_at']) && ! empty($s['ends_at']))->values();

        foreach ($timed as $i => $a) {
            foreach ($timed->slice($i + 1) as $b) {
                if ($a['date'] === $b['date'] && $a['starts_at'] < $b['ends_at'] && $b['starts_at'] < $a['ends_at'] && ! $this->differentGroups($source, $a['id'], $b['id'])) {
                    $this->fail("Two papers of this class overlap on {$a['date']}.", 'subjects');
                }
            }
        }

        // the same parts and pass marks in the year's other exams (never to or from a class test)
        $others = ($d['all_exams'] ?? false) && ! $exam->is_class_test
            ? Exam::forYear((string) $exam->academic_year)->where('id', '!=', $exam->id)->where('is_class_test', false)->ordered()->get()
            : collect();
        $kept = [];
        $reached = [];

        DB::transaction(function () use ($exam, $d, $targets, $source, $user, $others, &$kept, &$reached) {
            $now = now();

            foreach ($targets as $class) {
                $offered = collect($class->subjectPlan())->pluck('subject_id')->flip();

                foreach ($d['subjects'] as $s) {
                    if (! isset($offered[$s['id']])) {
                        $class->id === $source->id && abort(422, 'The class does not offer one of the subjects.');

                        continue;
                    }

                    $key = ['exam_id' => $exam->id, 'class_id' => $class->id, 'subject_id' => $s['id']];
                    $why = $this->writeParts($key, $s['parts'] ?? []);
                    $why && $this->fail($why === 'published'
                        ? "The result of {$this->label($class)} is published: unpublish it before changing marks or pass marks."
                        : "Marks are already entered for a subject of {$this->label($class)}: its mark parts and full marks cannot change (pass marks can).", 'subjects');

                    // dates are set in Exam Routine: they are only touched when a date is sent
                    if (array_key_exists('date', $s)) {
                        empty($s['date']) ? DB::table('exam_schedules')->where($key)->delete()
                            : DB::table('exam_schedules')->updateOrInsert($key, ['date' => $s['date'], 'starts_at' => $s['starts_at'] ?? null, 'ends_at' => $s['ends_at'] ?? null, 'created_at' => $now, 'updated_at' => $now]);
                    }

                    foreach ($others as $other) {
                        if (! DB::table('exam_classes')->where('exam_id', $other->id)->where('class_id', $class->id)->exists()) {
                            continue;
                        }

                        // one that cannot be changed is left as it is and named
                        $this->writeParts(['exam_id' => $other->id] + $key, $s['parts'] ?? []) ? $kept[$other->name] = true : $reached[$other->name] = true;
                    }
                }

                Exam::markStale($exam, [$class->id]);

                foreach ($others as $other) {
                    Exam::markStale($other, [$class->id]);
                }
            }

            AuditLog::record($exam, 'exam.configured', ['classes' => $targets->pluck('id')->values()->all()], $user->id);
        });

        $message = 'Saved for ' . $targets->count() . ($targets->count() === 1 ? ' class.' : ' classes.')
            . ($reached ? ' Same marks and pass marks in: ' . implode(', ', array_keys($reached)) . '.' : '');

        return $kept
            ? back()->with('error', $message . ' Some subjects were not changed in ' . implode(', ', array_keys($kept)) . ' (marks already entered or result published).')
            : back()->with('success', $message);
    }

    /**
     * The mark parts of one subject of one class in one exam. Changing parts or full marks under entered marks would
     * silently change results, so only pass marks may change then, and nothing once published.
     *
     * @param  array{exam_id:int,class_id:int,subject_id:int}  $key
     * @return string|null why it was left as it was
     */
    private function writeParts(array $key, array $parts): ?string
    {
        $old = DB::table('exam_papers')->where($key)->orderBy('component_type_id')->get(['component_type_id', 'full_marks', 'pass_marks'])
            ->map(fn ($p) => [(int) $p->component_type_id, (float) $p->full_marks, (float) $p->pass_marks])->all();
        $new = collect($parts)->sortBy('component')->map(fn ($p) => [(int) $p['component'], (float) $p['full'], (float) $p['pass']])->values()->all();

        if ($old === $new) {
            return null;
        }

        if (DB::table('exam_classes')->where('exam_id', $key['exam_id'])->where('class_id', $key['class_id'])->whereNotNull('published_at')->exists()) {
            return 'published';
        }

        $shape = fn (array $x) => array_map(fn ($p) => [$p[0], $p[1]], $x);

        if ($shape($old) !== $shape($new) && DB::table('exam_marks')->where($key)->exists()) {
            return 'marks';
        }

        $now = now();
        DB::table('exam_papers')->where($key)->delete();

        foreach (array_values($parts) as $i => $p) {
            DB::table('exam_papers')->insert($key + ['component_type_id' => $p['component'], 'full_marks' => $p['full'], 'pass_marks' => $p['pass'], 'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now]);
        }

        return null;
    }

    /** subjects limited to different study groups may share a time */
    private function differentGroups(SchoolClass $class, int $a, int $b): bool
    {
        $plan = collect($class->subjectPlan())->keyBy('subject_id');
        $x = $plan[$a]['group_ids'] ?? [];
        $y = $plan[$b]['group_ids'] ?? [];

        return ($x && $y && ! array_intersect($x, $y)) || (($plan[$a]['is_optional'] ?? false) && ($plan[$b]['is_optional'] ?? false));
    }

    public function policy(Request $request)
    {
        $this->need($request, 'exams.manage');
        $d = $request->validate([
            'academic_year' => ['required', 'string', 'max:10'], 'require_component_pass' => ['required', 'boolean'], 'grading_scale_id' => ['required', 'integer', 'exists:grading_scales,id'],
            'optional_rule' => ['required', Rule::in([ResultPolicy::OPTIONAL_NONE, ResultPolicy::OPTIONAL_ABOVE])], 'optional_threshold' => ['required', 'numeric', 'between:0,5'],
            'attendance_marks' => ['required', 'numeric', 'between:0,100'],
        ]);

        $examIds = Exam::forYear($d['academic_year'])->pluck('id');
        DB::table('exam_classes')->whereIn('exam_id', $examIds)->whereNotNull('published_at')->exists()
            && $this->fail('Results of this year are published, so the result rules are locked. Unpublish first.', 'policy');

        ResultPolicy::forYear($d['academic_year'])->update($d);
        DB::table('exam_classes')->whereIn('exam_id', $examIds)->whereNotNull('processed_at')->update(['stale' => true]);

        return back()->with('success', 'Result rules saved for ' . $d['academic_year'] . '.');
    }
}
