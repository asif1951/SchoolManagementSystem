<?php

namespace App\Services;

use App\Models\ClassTest;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\Homework\HomeworkService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Class tests. A teacher makes them for the subjects they teach; with `classtest.manage` for any class. Every "may
 * this person …" of the module is here.
 */
class ClassTests
{
    public const SHEET_SIZE = 50;

    public function __construct(private HomeworkService $classNames)
    {
    }

    public static function manages(User $u): bool
    {
        return $u->canDo('classtest.manage');
    }

    public function mayChange(User $u, ClassTest $test): bool
    {
        return self::manages($u) || ($test->teacher_id !== null && $test->teacher_id === $u->employeeId());
    }

    /**
     * The class and subject pairs of this year the user may make a test for.
     *
     * @return array<int,array{class_id:int,subject_id:int,class:string,subject:string,next:int}>
     */
    public function options(User $user): array
    {
        $year = substr(AcademicCalendar::today(), 0, 4);
        $current = fn ($q) => $q->join('classes as c', 'c.id', '=', 't.class_id')->where('c.academic_year', 'like', "{$year}%");

        if (self::manages($user)) {
            $pairs = $current(DB::table('class_subjects as t'))->get(['t.class_id', 't.subject_id']);
        } else {
            $me = $user->employeeId();
            $assigned = $current(DB::table('class_subject_teachers as t'))->where('t.teacher_id', $me)->whereNull('t.ends_on')->get(['t.class_id', 't.subject_id']);
            // a period in the class routine is enough too
            $routine = DB::table('class_routine_slots as s')->join('class_routines as t', 't.id', '=', 's.class_routine_id')->join('classes as c', 'c.id', '=', 't.class_id')
                ->where('c.academic_year', 'like', "{$year}%")->where('s.teacher_id', $me)->whereNotNull('s.subject_id')->distinct()->get(['t.class_id', 's.subject_id']);
            $pairs = $assigned->concat($routine)->unique(fn ($p) => "{$p->class_id}-{$p->subject_id}");
        }

        if ($pairs->isEmpty()) {
            return [];
        }

        $classes = $this->classNames->classes($pairs->pluck('class_id')->unique()->values()->all());
        $subjects = DB::table('subjects')->whereIn('id', $pairs->pluck('subject_id')->unique()->values()->all())->pluck('name', 'id');
        $made = DB::table('class_tests')->whereIn('class_id', array_keys($classes))->groupBy('class_id', 'subject_id')
            ->selectRaw('class_id, subject_id, COUNT(*) n')->get()->mapWithKeys(fn ($r) => ["{$r->class_id}-{$r->subject_id}" => (int) $r->n]);

        return $pairs->map(fn ($p) => [
            'class_id' => (int) $p->class_id, 'subject_id' => (int) $p->subject_id,
            'class' => $classes[$p->class_id]['label'] ?? '?', 'subject' => $subjects[$p->subject_id] ?? '?',
            'next' => ($made["{$p->class_id}-{$p->subject_id}"] ?? 0) + 1,
        ])->sort(fn ($a, $b) => SchoolClass::compareNames($a['class'], $b['class']) ?: strcmp($a['subject'], $b['subject']))->values()->all();
    }

    /** @param array{class_id:int,subject_id:int,title:string,date:string,full_marks:float} $d */
    public function create(User $user, array $d): ClassTest
    {
        $mine = collect($this->options($user))->contains(fn ($o) => $o['class_id'] === (int) $d['class_id'] && $o['subject_id'] === (int) $d['subject_id']);
        abort_unless($mine, 403, 'This is not your class or subject.');

        // made by the office: it belongs to the teacher of the subject
        $teacher = self::manages($user)
            ? DB::table('class_subject_teachers')->where('class_id', $d['class_id'])->where('subject_id', $d['subject_id'])->whereNull('ends_on')->orderBy('id')->value('teacher_id')
            : $user->employeeId();

        return ClassTest::create($d + ['teacher_id' => $teacher, 'created_by' => $user->id]);
    }

    /** @param array{title:string,date:string,full_marks:float} $d */
    public function update(User $user, ClassTest $test, array $d): void
    {
        abort_unless($this->mayChange($user, $test), 403);
        $highest = DB::table('class_test_marks')->where('class_test_id', $test->id)->max('marks');

        if ($highest !== null && (float) $d['full_marks'] < (float) $highest) {
            throw ValidationException::withMessages(['full_marks' => 'A student already has ' . (float) $highest . ': full marks cannot be less.']);
        }

        $test->update($d);
    }

    /** the students of the class in roll order (active ones, and any who already have a mark) */
    private function students(ClassTest $test)
    {
        return Student::query()->where('class_id', $test->class_id)->where(fn ($q) => $q->where('status', 'active')
            ->orWhereIn('id', DB::table('class_test_marks')->where('class_test_id', $test->id)->select('student_id')));
    }

    /** one page of the mark sheet */
    public function sheet(ClassTest $test, string $search): LengthAwarePaginator
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $query = $this->students($test)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('student_name', 'like', $like)->orWhere('student_id', 'like', $like)->orWhere('roll_number', $search)))
            ->orderBy('roll_no')->orderBy('student_name');
        $page = \App\Support\Lists::page($query->select(['id', 'student_id', 'student_name', 'roll_number', 'class_id']), self::SHEET_SIZE);
        $marks = DB::table('class_test_marks')->where('class_test_id', $test->id)->whereIn('student_id', $page->getCollection()->pluck('id')->all())->get()->keyBy('student_id');

        return $page->through(fn (Student $s) => [
            'id' => $s->id, 'roll' => $s->roll_number, 'name' => $s->student_name, 'code' => $s->student_id,
            'mark' => isset($marks[$s->id]) && $marks[$s->id]->marks !== null ? (float) $marks[$s->id]->marks : null,
            'absent' => (bool) ($marks[$s->id]->absent ?? false),
        ]);
    }

    /**
     * The result of a test: everyone with a mark, highest first, then the absent. Equal marks share a position
     * (1, 2, 2, 4). The position is counted over the whole class before a search narrows the list.
     */
    public function ranking(ClassTest $test, string $search = ''): \Illuminate\Database\Query\Builder
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $all = DB::table('class_test_marks as m')->join('students as st', 'st.id', '=', 'm.student_id')
            ->where('m.class_test_id', $test->id)->whereNull('st.deleted_at')
            ->select('st.id', 'st.student_id as code', 'st.student_name as name', 'st.roll_number as roll', 'st.roll_no', 'm.marks', 'm.absent')
            ->selectRaw('CASE WHEN m.absent THEN NULL ELSE RANK() OVER (ORDER BY m.absent, m.marks DESC) END as position');

        return DB::query()->fromSub($all, 'r')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('roll', $search)))
            ->orderBy('absent')->orderBy('position')->orderBy('roll_no')->orderBy('id');
    }

    public static function resultRow(object $r): array
    {
        return [
            'id' => $r->id, 'code' => $r->code, 'name' => $r->name, 'roll' => $r->roll, 'absent' => (bool) $r->absent,
            'mark' => $r->marks === null ? null : (float) $r->marks, 'position' => $r->position === null ? null : (int) $r->position,
        ];
    }

    /**
     * How far each test is: students, marks entered, absent, average and highest.
     *
     * @param  iterable<int,object{id:int,class_id:int}>  $tests
     * @return array<int,array{students:int,entered:int,absent:int,average:?float,highest:?float}>
     */
    public function stats(iterable $tests): array
    {
        $tests = collect($tests);

        if ($tests->isEmpty()) {
            return [];
        }

        $students = DB::table('students')->whereIn('class_id', $tests->pluck('class_id')->unique()->values()->all())->where('status', 'active')->whereNull('deleted_at')
            ->groupBy('class_id')->selectRaw('class_id, COUNT(*) n')->pluck('n', 'class_id');
        $marks = DB::table('class_test_marks')->whereIn('class_test_id', $tests->pluck('id')->all())->groupBy('class_test_id')
            ->selectRaw('class_test_id, COUNT(*) entered, SUM(absent) absent, AVG(marks) average, MAX(marks) highest')->get()->keyBy('class_test_id');

        return $tests->mapWithKeys(function ($t) use ($students, $marks) {
            $m = $marks[$t->id] ?? null;

            return [$t->id => [
                'students' => max((int) ($students[$t->class_id] ?? 0), (int) ($m->entered ?? 0)),
                'entered' => (int) ($m->entered ?? 0), 'absent' => (int) ($m->absent ?? 0),
                'average' => $m?->average === null ? null : round((float) $m->average, 1),
                'highest' => $m?->highest === null ? null : (float) $m->highest,
            ]];
        })->all();
    }

    /**
     * Save the changed rows of the sheet. A row with no mark and not absent is emptied.
     *
     * @param  array<int,array{student_id:int,mark?:mixed,absent?:bool}>  $rows
     */
    public function saveMarks(User $user, ClassTest $test, array $rows): int
    {
        abort_unless($this->mayChange($user, $test), 403);
        $ids = array_map(fn ($r) => (int) $r['student_id'], $rows);
        $names = $this->students($test)->whereIn('id', $ids)->pluck('student_name', 'id');
        $now = now();
        $put = [];
        $empty = [];

        foreach ($rows as $row) {
            $id = (int) $row['student_id'];

            if (! isset($names[$id])) {
                throw ValidationException::withMessages(['rows' => 'A student on the sheet is not in this class.']);
            }

            $absent = ! empty($row['absent']);
            $mark = $row['mark'] ?? null;
            $mark = $absent || $mark === '' ? null : $mark;

            if ($mark !== null && ($mark < 0 || $mark > $test->full_marks)) {
                throw ValidationException::withMessages(['rows' => "{$names[$id]}: the mark must be between 0 and {$test->full_marks}."]);
            }

            if (! $absent && $mark === null) {
                $empty[] = $id;
            } else {
                $put[] = ['class_test_id' => $test->id, 'student_id' => $id, 'marks' => $mark === null ? null : round((float) $mark, 2), 'absent' => $absent, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        DB::transaction(function () use ($test, $put, $empty) {
            $empty && DB::table('class_test_marks')->where('class_test_id', $test->id)->whereIn('student_id', $empty)->delete();
            $put && DB::table('class_test_marks')->upsert($put, ['class_test_id', 'student_id'], ['marks', 'absent', 'updated_at']);
        });

        return count($put) + count($empty);
    }
}
