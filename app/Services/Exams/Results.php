<?php

namespace App\Services\Exams;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\GradingScale;
use App\Models\ResultPolicy;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Attendance\Calculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place results are worked out: subject grades, GPA with the optional-subject rule, attendance marks and
 * positions. `compute` reads the marks as they are now; `process` stores that as the class's result; `publish` shows
 * the stored result to the public.
 */
class Results
{
    public function __construct(private Papers $papers, private Calculator $attendance)
    {
    }

    /** @return array{subjects:array, rows:array, highest:array, summary:array, working_days:int, attendance_marks:float, grading:array} */
    public function compute(Exam $exam, SchoolClass $class, bool $withAttendance = true, bool $asEntered = false): array
    {
        $year = (string) $class->academic_year;
        $policy = ResultPolicy::forYear($year);
        $scale = $policy->scale()->load('rows');
        $subjects = $this->papers->subjects($exam, $class);
        $students = $this->papers->students($exam, $class);
        $takers = $this->papers->takers($class, $subjects, $students);
        $subjects = array_values(array_filter($subjects, fn ($s) => $takers[$s['id']] !== []));

        $marks = [];

        foreach (DB::table('exam_marks')->where('exam_id', $exam->id)->where('class_id', $class->id)->get(['student_id', 'subject_id', 'component_type_id', 'marks']) as $m) {
            $marks[$m->student_id][$m->subject_id][$m->component_type_id] = (float) $m->marks;
        }

        $absent = [];

        foreach (DB::table('exam_attendance')->where('exam_id', $exam->id)->where('class_id', $class->id)->where('present', false)->get(['student_id', 'subject_id']) as $a) {
            $absent[$a->student_id][$a->subject_id] = true;
        }

        $attendanceMarks = (float) $policy->attendance_marks;
        $present = [];
        $workingDays = 0;

        if ($withAttendance && $students->isNotEmpty()) {
            $session = ['from' => substr($year, 0, 4) . '-01-01', 'to' => substr($year, 0, 4) . '-12-31', 'class_ids' => [$class->id]];
            $present = $this->attendance->students($session);
            $workingDays = (int) $this->attendance->query($session)->distinct()->count('r.date');
        }

        // a 1st and a 2nd paper are one subject of the result, as in SSC and HSC
        $subjects = $this->units($subjects, $takers, $asEntered ? $this->marked($marks, $absent) : null);
        // the marks other exams add to this result (never when the exam is wanted exactly as entered)
        $shares = $asEntered ? [] : $this->shares($exam, $class, $students->pluck('id')->all());
        $own = 100 - array_sum(array_column($shares, 'percent'));
        $top = (float) $scale->rows->max('grade_point');
        $failGrade = (string) ($scale->rows->firstWhere('is_fail', true)?->grade ?? 'F');
        $rows = [];

        foreach ($students as $student) {
            $cells = [];
            $taken = [];
            $total = 0.0;
            $full = 0.0;

            foreach ($subjects as $s) {
                // the papers of the subject this student sits (one, unless it has a 1st and a 2nd)
                $sat = array_values(array_filter($s['papers'], fn ($p) => isset($takers[$p['id']][$student->id])));

                if (! $sat) {
                    continue;
                }

                $sum = [];          // mark part => marks of all papers together
                $missed = [];
                $complete = true;
                $papers = [];

                foreach ($sat as $p) {
                    $entered = $marks[$student->id][$p['id']] ?? [];
                    $away = isset($absent[$student->id][$p['id']]);
                    $mine = array_intersect_key($entered, array_flip(array_column($p['parts'], 'component')));
                    $complete = $complete && ($away || count($mine) === count($p['parts']));
                    $away && $missed[] = $p['name'];
                    $papers[] = ['name' => $p['name'], 'full' => $p['full'], 'mark' => $away || ! $mine ? null : round(array_sum($mine), 2), 'absent' => $away];

                    foreach ($away ? [] : $mine as $component => $value) {
                        $sum[$component] = ($sum[$component] ?? 0) + $value;
                    }
                }

                // the pass marks of a part are those of all the papers together
                $parts = $this->parts($sat);
                $isAbsent = count($missed) === count($sat);
                $of = array_sum(array_column($sat, 'full'));
                $cell = ['subject' => $s['name'], 'short' => $s['short'], 'optional' => $s['optional'], 'full' => $of, 'mark' => null, 'grade' => null, 'point' => null, 'fail' => false,
                    'absent' => $isAbsent, 'missed' => $missed, 'papers' => count($sat) > 1 ? $papers : [],
                    'parts' => array_map(fn ($p) => ['code' => $p['code'], 'full' => $p['full'], 'mark' => $sum[$p['component']] ?? null], $parts)];

                $mark = array_sum($sum);
                $cell['shares'] = [];

                if ($complete && $shares && $of > 0) {
                    // each exam as a fraction of its own full marks, weighed by its percentage
                    $weighted = $own * $mark / $of;
                    $weight = $own;
                    $lines = [['name' => $exam->name, 'percent' => round($own, 2), 'got' => round($mark / $of * 100, 1)]];

                    foreach ($shares as $share) {
                        $part = $this->fraction($share, array_column($sat, 'id'), array_column($s['papers'], 'id'), $student->id);

                        if ($part === false) {
                            continue;       // that exam had no paper of this subject: the others share its percentage
                        }

                        if ($part === null) {
                            $complete = false;

                            continue;
                        }

                        $weighted += $share['percent'] * $part;
                        $weight += $share['percent'];
                        $lines[] = ['name' => $share['name'], 'percent' => $share['percent'], 'got' => round($part * 100, 1)];
                    }

                    $mark = $weighted / $weight * $of;
                    $cell['shares'] = $complete ? $lines : [];
                }

                if ($complete) {
                    $grade = $scale->gradeFor($of > 0 ? $mark / $of * 100 : 0);
                    $partFail = $policy->require_component_pass && collect($parts)->contains(fn ($p) => ($sum[$p['component']] ?? 0) < $p['pass']);
                    // staying away from a paper fails the subject
                    $fail = (bool) $missed || $grade['is_fail'] || $partFail;
                    $cell = ['mark' => round($mark, 2), 'grade' => $fail ? $failGrade : $grade['grade'], 'point' => $fail ? 0.0 : $grade['point'], 'fail' => $fail] + $cell;
                    $total += $mark;
                }

                $full += $of;
                $cells[$s['id']] = $cell;
                $taken[] = $cell;
            }

            $result = $this->evaluate($taken, $policy, $scale, $top, $failGrade);
            $att = $present[$student->id] ?? null;
            $percent = $att && $att['percent'] !== null ? round($att['percent'], 1) : null;
            $extra = $attendanceMarks > 0 && $percent !== null ? round($percent / 100 * $attendanceMarks, 1) : 0.0;
            $days = $att ? round($att['attended_days'], 1) : 0;

            $rows[] = [
                'id' => $student->id, 'roll' => $student->roll_number, 'name' => $student->student_name, 'uid' => $student->student_id,
                'cells' => $cells, 'total' => round($total + $extra, 2), 'full' => $full + $attendanceMarks,
                'percent' => $full > 0 && $result['status'] !== 'Incomplete' ? round(($total + $extra) / ($full + $attendanceMarks) * 100, 2) : null,
                'gpa' => $result['gpa'], 'grade' => $result['grade'], 'failed' => $result['failed'], 'status' => $result['status'],
                'present' => $days == (int) $days ? (int) $days : $days, 'att_percent' => $percent, 'att_marks' => $extra, 'position' => null,
            ];
        }

        $this->rank($rows);

        $highest = [];

        foreach ($subjects as $s) {
            $values = array_filter(array_map(fn ($r) => $r['cells'][$s['id']]['mark'] ?? null, $rows), fn ($v) => $v !== null);
            $highest[$s['id']] = $values ? max($values) : null;
        }

        return [
            'subjects' => $subjects, 'rows' => $rows, 'highest' => $highest, 'summary' => $this->summary($rows),
            'working_days' => $workingDays, 'attendance_marks' => $attendanceMarks,
            'shares' => $shares ? [['name' => $exam->name, 'percent' => round($own, 2)], ...array_map(fn ($x) => ['name' => $x['name'], 'percent' => $x['percent']], $shares)] : [],
            'grading' => $scale->rows->map(fn ($r) => ['min' => (float) $r->min_percent, 'grade' => $r->grade, 'point' => (float) $r->grade_point])->all(),
        ];
    }

    /** the exams whose marks are added to this one, with what these students have in them */
    private function shares(Exam $exam, SchoolClass $class, array $studentIds): array
    {
        $wanted = collect($exam->shares ?? [])->keyBy('exam');

        if ($wanted->isEmpty()) {
            return [];
        }

        return Exam::forYear((string) $exam->academic_year)->whereIn('id', $wanted->keys())->where('is_class_test', false)->ordered()->get()->map(function ($source) use ($wanted, $class, $studentIds) {
            $marks = [];
            $absent = [];

            foreach (DB::table('exam_marks')->where('exam_id', $source->id)->whereIn('student_id', $studentIds)->get(['student_id', 'subject_id', 'component_type_id', 'marks']) as $m) {
                $marks[$m->student_id][$m->subject_id][$m->component_type_id] = (float) $m->marks;
            }

            foreach (DB::table('exam_attendance')->where('exam_id', $source->id)->whereIn('student_id', $studentIds)->where('present', false)->get(['student_id', 'subject_id']) as $a) {
                $absent[$a->student_id][$a->subject_id] = true;
            }

            return ['name' => $source->name, 'percent' => (float) $wanted[$source->id]['percent'], 'marks' => $marks, 'absent' => $absent,
                'held' => $this->marked($marks, $absent), 'papers' => array_column($this->papers->subjects($source, $class), null, 'id')];
        })->all();
    }

    /**
     * What a student got in one subject of an added exam, from 0 to 1.
     *
     * @return float|false|null  false: the exam had no paper of the subject; null: the student's marks are not all entered
     */
    private function fraction(array $share, array $sat, array $all, int $student): float|false|null
    {
        if (! array_intersect_key($share['held'], array_flip($all))) {
            return false;
        }

        $got = 0.0;
        $of = 0.0;

        foreach ($sat as $id) {
            // a paper of the subject that was not part of that exam does not count against anyone
            if (! isset($share['held'][$id], $share['papers'][$id])) {
                continue;
            }

            $paper = $share['papers'][$id];
            $mine = array_intersect_key($share['marks'][$student][$id] ?? [], array_flip(array_column($paper['parts'], 'component')));
            $away = isset($share['absent'][$student][$id]);

            if (! $away && count($mine) !== count($paper['parts'])) {
                return null;
            }

            $got += $away ? 0 : array_sum($mine);
            $of += $paper['full'];
        }

        return $of > 0 ? $got / $of : false;
    }

    /**
     * The subjects of the result: each with the paper or papers it is made of, under the id of the first.
     *
     * @param  array<int,bool>|null  $marked  given, a pair with marks in only one paper stays apart (a class test of that paper)
     */
    private function units(array $subjects, array &$takers, ?array $marked): array
    {
        $byId = array_column($subjects, null, 'id');
        $pairOf = [];

        foreach (Papers::pairs($subjects) as $pair) {
            if ($marked !== null && isset($marked[$pair['ids'][0]]) !== isset($marked[$pair['ids'][1]])) {
                continue;
            }

            $pairOf[$pair['ids'][0]] = $pairOf[$pair['ids'][1]] = $pair;
        }

        $units = [];

        foreach ($subjects as $s) {
            $pair = $pairOf[$s['id']] ?? null;
            $id = $pair ? $pair['ids'][0] : $s['id'];

            if (isset($units[$id])) {
                continue;
            }

            $papers = $pair ? [$byId[$pair['ids'][0]], $byId[$pair['ids'][1]]] : [$s];
            $units[$id] = ['id' => $id, 'name' => $pair['name'] ?? $s['name'], 'short' => $pair['name'] ?? $s['short'], 'optional' => $s['optional'],
                'full' => array_sum(array_column($papers, 'full')), 'parts' => $this->parts($papers), 'papers' => $papers];
        }

        return array_values($units);
    }

    /** the mark parts of several papers added up, part by part (CQ with CQ, MCQ with MCQ) */
    private function parts(array $papers): array
    {
        $out = [];

        foreach ($papers as $paper) {
            foreach ($paper['parts'] as $p) {
                $k = $p['component'];
                $out[$k] = isset($out[$k]) ? ['full' => $out[$k]['full'] + $p['full'], 'pass' => $out[$k]['pass'] + $p['pass']] + $out[$k] : $p;
            }
        }

        return array_values($out);
    }

    /** @return array<int,bool> the papers anyone of the class has a mark or an absence for */
    private function marked(array $marks, array $absent): array
    {
        $out = [];

        foreach ([...array_values($marks), ...array_values($absent)] as $mine) {
            foreach (array_keys($mine) as $subject) {
                $out[$subject] = true;
            }
        }

        return $out;
    }

    private function summary(array $rows): array
    {
        $count = fn (string $s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));
        $passed = $count('Passed');
        $failed = $count('Failed');

        return ['students' => count($rows), 'appeared' => $passed + $failed, 'passed' => $passed, 'failed' => $failed, 'incomplete' => $count('Incomplete'),
            'pass_rate' => $passed + $failed ? round($passed / ($passed + $failed) * 100, 1) : null];
    }

    /**
     * Optional ("4th") subject: with the above-threshold rule only the points above the threshold are added, and a fail
     * or a missing mark in it never fails the student.
     */
    private function evaluate(array $taken, ResultPolicy $policy, GradingScale $scale, float $top, string $failGrade): array
    {
        $sum = 0.0;
        $count = 0;
        $failed = 0;
        $extra = 0.0;
        $missing = false;

        foreach ($taken as $t) {
            $special = $t['optional'] && $policy->optional_rule === ResultPolicy::OPTIONAL_ABOVE;

            if ($t['mark'] === null) {
                $missing = $missing || ! $special;

                continue;
            }

            if ($special) {
                $extra = max($extra, max(0.0, $t['point'] - (float) $policy->optional_threshold));

                continue;
            }

            $count++;
            $sum += $t['point'];
            $failed += $t['fail'] ? 1 : 0;
        }

        if ($missing || $count === 0) {
            return ['gpa' => null, 'grade' => null, 'failed' => $failed, 'status' => 'Incomplete'];
        }

        if ($failed > 0) {
            return ['gpa' => 0.0, 'grade' => $failGrade, 'failed' => $failed, 'status' => 'Failed'];
        }

        $gpa = round(min($top, ($sum + $extra) / $count), 2);
        $letter = $scale->rows->where('is_fail', false)->sortByDesc('grade_point')->first(fn ($r) => (float) $r->grade_point <= $gpa + 0.00001)?->grade ?? $failGrade;

        return ['gpa' => $gpa, 'grade' => $letter, 'failed' => 0, 'status' => 'Passed'];
    }

    /** passed students first (by GPA, then total), then failed ones; equal results share a position; incomplete have none */
    private function rank(array &$rows): void
    {
        $order = array_keys(array_filter($rows, fn ($r) => $r['status'] !== 'Incomplete'));
        usort($order, fn ($a, $b) => [$rows[$a]['failed'], -$rows[$a]['gpa'], -$rows[$a]['total']] <=> [$rows[$b]['failed'], -$rows[$b]['gpa'], -$rows[$b]['total']]);
        $previous = null;
        $rank = 0;

        foreach ($order as $n => $i) {
            $key = "{$rows[$i]['failed']}|{$rows[$i]['gpa']}|{$rows[$i]['total']}";

            if ($key !== $previous) {
                $rank = $n + 1;
                $previous = $key;
            }

            $rows[$i]['position'] = $rank;
        }
    }

    // ------------------------------------------------------------------
    // processing and publishing
    // ------------------------------------------------------------------

    private function link(Exam $exam, SchoolClass $class): object
    {
        return DB::table('exam_classes')->where('exam_id', $exam->id)->where('class_id', $class->id)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['result' => 'This class does not sit this exam.']);
    }

    /** @return array summary of the stored result */
    public function process(Exam $exam, SchoolClass $class, ?User $by = null): array
    {
        return DB::transaction(function () use ($exam, $class, $by) {
            SchoolClass::whereKey($class->id)->lockForUpdate()->first();

            if ($this->link($exam, $class)->published_at) {
                throw ValidationException::withMessages(['result' => 'This result is published. Unpublish it before processing again.']);
            }

            $data = $this->compute($exam, $class);
            $now = now();
            DB::table('exam_results')->where('exam_id', $exam->id)->where('class_id', $class->id)->delete();
            // a student who moved here from another class of this exam keeps one result: the newest
            DB::table('exam_results')->where('exam_id', $exam->id)->whereIn('student_id', array_column($data['rows'], 'id'))->delete();

            foreach (array_chunk($data['rows'], 200) as $chunk) {
                DB::table('exam_results')->insert(array_map(fn ($r) => [
                    'exam_id' => $exam->id, 'class_id' => $class->id, 'student_id' => $r['id'], 'total' => $r['total'], 'full_marks' => $r['full'], 'percent' => $r['percent'],
                    'gpa' => $r['gpa'], 'grade' => $r['grade'], 'failed' => $r['failed'], 'status' => $r['status'], 'position' => $r['position'],
                    'data' => json_encode(['cells' => array_values($r['cells']), 'present' => $r['present'], 'att_percent' => $r['att_percent'], 'att_marks' => $r['att_marks'], 'working_days' => $data['working_days']], JSON_UNESCAPED_UNICODE),
                    'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }

            DB::table('exam_classes')->where('exam_id', $exam->id)->where('class_id', $class->id)->update(['processed_at' => $now, 'stale' => false, 'updated_at' => $now]);
            AuditLog::record($exam, 'exam.processed', ['class_id' => $class->id] + $data['summary'], $by?->id);

            return $data['summary'];
        });
    }

    /**
     * Publish a processed result. Incomplete students need the publisher's explicit agreement.
     */
    public function publish(Exam $exam, SchoolClass $class, User $by, bool $acceptIncomplete = false): void
    {
        DB::transaction(function () use ($exam, $class, $by, $acceptIncomplete) {
            SchoolClass::whereKey($class->id)->lockForUpdate()->first();
            $link = $this->link($exam, $class);
            $fail = fn (string $m) => throw ValidationException::withMessages(['result' => $m]);

            if (! $link->processed_at || $link->stale) {
                $fail($link->stale ? 'Marks changed after processing. Process the result again first.' : 'Process the result first.');
            }

            $incomplete = DB::table('exam_results')->where('exam_id', $exam->id)->where('class_id', $class->id)->where('status', 'Incomplete')->count();

            if ($incomplete && ! $acceptIncomplete) {
                $fail("{$incomplete} student(s) have incomplete marks. Confirm to publish anyway.");
            }

            DB::table('exam_classes')->where('id', $link->id)->update(['published_at' => now(), 'published_by' => $by->id, 'updated_at' => now()]);
            AuditLog::record($exam, 'exam.published', ['class_id' => $class->id, 'incomplete' => $incomplete], $by->id);
        });
    }

    public function unpublish(Exam $exam, SchoolClass $class, User $by): void
    {
        DB::transaction(function () use ($exam, $class, $by) {
            DB::table('exam_classes')->where('id', $this->link($exam, $class)->id)->update(['published_at' => null, 'published_by' => null, 'updated_at' => now()]);
            AuditLog::record($exam, 'exam.unpublished', ['class_id' => $class->id], $by->id);
        });
    }

    /**
     * The final exam's outcome per student, for promotion: [student id => ['status' => …, 'rank' => …]].
     *
     * @return array<int,array{status:string,rank:?int}>
     */
    public function forPromotion(SchoolClass $class): array
    {
        $exam = Exam::forYear((string) $class->academic_year)->where('is_final', true)->ordered()->get()
            ->first(fn ($e) => DB::table('exam_classes')->where('exam_id', $e->id)->where('class_id', $class->id)->exists());

        if (! $exam) {
            return [];
        }

        return collect($this->compute($exam, $class)['rows'])->mapWithKeys(fn ($r) => [$r['id'] => ['status' => $r['status'], 'rank' => $r['position']]])->all();
    }
}
