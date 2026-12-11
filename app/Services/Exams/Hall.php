<?php

namespace App\Services\Exams;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\DuesService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The examination hall: admit cards, the seat plan and who sat which paper. */
class Hall
{
    public function __construct(private Papers $papers, private DuesService $dues, private Marks $marks)
    {
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function sits(Exam $exam, int $classId): void
    {
        DB::table('exam_classes')->where('exam_id', $exam->id)->where('class_id', $classId)->exists() || $this->fail('class', 'This class does not sit this exam.');
    }

    // ---- admit cards ----------------------------------------------------------------------------------------------

    /** every active student of the class with their dues and card */
    public function admitList(Exam $exam, SchoolClass $class): array
    {
        $cards = DB::table('exam_admit_cards')->where('exam_id', $exam->id)->where('class_id', $class->id)->get()->keyBy('student_id');

        return $this->papers->students($exam, $class)->where('status', 'active')->values()->map(function (Student $s) use ($cards) {
            $card = $cards[$s->id] ?? null;

            return ['id' => $s->id, 'roll' => $s->roll_number, 'name' => $s->student_name, 'code' => $s->student_id, 'dues' => $this->dues->for($s)['total'],
                'serial' => $card?->serial, 'issued_at' => $card?->issued_at, 'dues_note' => $card?->dues_note];
        })->all();
    }

    /**
     * Issue cards. A student with unpaid fees is skipped unless a reason is given.
     *
     * @return array{issued:int, held:int}
     */
    public function issue(Exam $exam, SchoolClass $class, array $studentIds, User $by, ?string $duesNote): array
    {
        $this->sits($exam, $class->id);
        $students = $this->papers->students($exam, $class)->where('status', 'active')->whereIn('id', $studentIds);
        $students->isNotEmpty() || $this->fail('students', 'Choose students of this class.');

        return DB::transaction(function () use ($exam, $class, $students, $by, $duesNote) {
            $have = DB::table('exam_admit_cards')->where('exam_id', $exam->id)->whereIn('student_id', $students->pluck('id'))->pluck('student_id')->flip();
            $rows = [];
            $held = 0;

            foreach ($students as $s) {
                if (isset($have[$s->id])) {
                    continue;
                }

                $due = $this->dues->for($s)['total'];

                if ($due > 0 && ! $duesNote) {
                    $held++;

                    continue;
                }

                $rows[] = ['exam_id' => $exam->id, 'class_id' => $class->id, 'student_id' => $s->id, 'serial' => sprintf('AC-%d-%06d', $exam->id, $s->id),
                    'dues_note' => $due > 0 ? mb_substr("Dues {$due}: {$duesNote}", 0, 255) : null, 'issued_by' => $by->id, 'issued_at' => now()];
            }

            // two people issuing at once cannot make two cards
            $issued = $rows ? DB::table('exam_admit_cards')->insertOrIgnore($rows) : 0;
            $issued && AuditLog::record($exam, 'exam.admit_issued', ['class_id' => $class->id, 'count' => $issued, 'with_dues_reason' => $duesNote], $by->id);

            return ['issued' => $issued, 'held' => $held];
        });
    }

    public function revoke(Exam $exam, SchoolClass $class, array $studentIds, User $by): int
    {
        $n = DB::table('exam_admit_cards')->where('exam_id', $exam->id)->where('class_id', $class->id)->whereIn('student_id', $studentIds)->delete();
        $n && AuditLog::record($exam, 'exam.admit_revoked', ['class_id' => $class->id, 'students' => array_values($studentIds)], $by->id);

        return $n;
    }

    // ---- seat plan ------------------------------------------------------------------------------------------------

    /**
     * Seat the students of the chosen classes in the chosen rooms, in the order the rooms were given. A room is filled
     * to its last seat, then the rest go to the next room, and so on. Two ways to decide who comes first:
     *  - together: class by class (a class fills a room, the rest of it moves on to the next room);
     *  - mix: one student of each class in turn, so every room holds a little of every class.
     * Inside a room, students of one class are kept apart: nobody has a classmate beside or in front of them
     * while another class still has students in that room. The exam's earlier plan is replaced.
     *
     * @return int students seated
     */
    public function arrange(Exam $exam, array $classIds, array $roomIds, User $by, string $mode = 'together'): int
    {
        $classes = SchoolClass::whereIn('id', $classIds)->whereIn('id', DB::table('exam_classes')->where('exam_id', $exam->id)->pluck('class_id'))->orderByClass()->orderBy('section')->get();
        $classes->isNotEmpty() || $this->fail('classes', 'Choose classes that sit this exam.');
        $position = array_flip(array_values($roomIds));
        $rooms = DB::table('exam_rooms')->whereIn('id', $roomIds)->where('is_active', true)->get()->sortBy(fn ($r) => $position[$r->id])->values();
        $rooms->isNotEmpty() || $this->fail('rooms', 'Choose at least one room.');

        $queues = [];

        foreach ($classes as $class) {
            $ids = $this->papers->students($exam, $class)->where('status', 'active')->pluck('id')->all();
            $ids && $queues[] = ['class' => $class->id, 'ids' => $ids];
        }

        $total = array_sum(array_map(fn ($q) => count($q['ids']), $queues));
        $capacity = $rooms->sum(fn ($r) => $r->bench_rows * $r->bench_columns * $r->per_bench);
        $total || $this->fail('classes', 'These classes have no active students.');
        $total <= $capacity || $this->fail('rooms', "{$total} students need seats but the chosen rooms hold {$capacity} (" . ($total - $capacity) . ' short). Choose another room.');

        $order = $mode === 'mix' ? $this->roundRobin($queues) : $this->oneAfterAnother($queues);

        return DB::transaction(function () use ($exam, $rooms, $order, $by, $total) {
            Exam::whereKey($exam->id)->lockForUpdate()->first();
            DB::table('exam_seats')->where('exam_id', $exam->id)->delete();
            $rows = [];

            foreach ($rooms as $room) {
                $take = array_splice($order, 0, $room->bench_rows * $room->bench_columns * $room->per_bench);

                foreach ($this->layout($room, $take) as $seat) {
                    $rows[] = ['exam_id' => $exam->id, 'room_id' => $room->id] + $seat;
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('exam_seats')->insert($chunk);
            }

            AuditLog::record($exam, 'exam.seats', ['students' => $total, 'rooms' => $rooms->pluck('name')->all()], $by->id);

            return $total;
        });
    }

    /** @return list<array{int,int}> [class id, student id], one class after the other */
    private function oneAfterAnother(array $queues): array
    {
        $out = [];

        foreach ($queues as $q) {
            foreach ($q['ids'] as $id) {
                $out[] = [$q['class'], $id];
            }
        }

        return $out;
    }

    /** @return list<array{int,int}> [class id, student id], one student of each class in turn */
    private function roundRobin(array $queues): array
    {
        $out = [];
        $turn = 0;

        while ($queues) {
            $turn %= count($queues);
            $out[] = [$queues[$turn]['class'], array_shift($queues[$turn]['ids'])];

            if (! $queues[$turn]['ids']) {
                array_splice($queues, $turn, 1);
            } else {
                $turn++;
            }
        }

        return $out;
    }

    /**
     * Put the students of one room on its seats, left to right, row by row. For each seat the class with most students
     * left is taken, but never the class of the seat on the left or the seat in front while another class is left.
     *
     * @param  list<array{int,int}>  $items  [class id, student id]
     * @return list<array{class_id:int,student_id:int,bench_row:int,bench_column:int,place:int}>
     */
    private function layout(object $room, array $items): array
    {
        $queue = [];

        foreach ($items as [$class, $student]) {
            $queue[$class][] = $student;
        }

        $grid = [];
        $out = [];
        $left = count($items);

        for ($r = 1; $r <= $room->bench_rows && $left; $r++) {
            for ($c = 1; $c <= $room->bench_columns && $left; $c++) {
                for ($p = 1; $p <= $room->per_bench && $left; $p++, $left--) {
                    $x = ($c - 1) * $room->per_bench + $p;
                    $near = [$grid[$r][$x - 1] ?? null, $grid[$r - 1][$x] ?? null];
                    $pick = null;
                    $best = 0;

                    foreach ($queue as $class => $ids) {
                        if ($ids && ! in_array($class, $near, true) && count($ids) > $best) {
                            [$pick, $best] = [$class, count($ids)];
                        }
                    }

                    if ($pick === null) {       // only classmates are left: nothing better can be done
                        foreach ($queue as $class => $ids) {
                            if (count($ids) > $best) {
                                [$pick, $best] = [$class, count($ids)];
                            }
                        }
                    }

                    $grid[$r][$x] = $pick;
                    $out[] = ['class_id' => $pick, 'student_id' => array_shift($queue[$pick]), 'bench_row' => $r, 'bench_column' => $c, 'place' => $p];
                }
            }
        }

        return $out;
    }

    /** seats of the exam with names, by room and bench */
    public function seats(Exam $exam, ?int $roomId = null, int|array|null $classId = null): \Illuminate\Support\Collection
    {
        return DB::table('exam_seats as x')->join('exam_rooms as r', 'r.id', '=', 'x.room_id')->join('students as s', 's.id', '=', 'x.student_id')->join('classes as c', 'c.id', '=', 'x.class_id')
            ->where('x.exam_id', $exam->id)->when($roomId, fn ($q) => $q->where('x.room_id', $roomId))->when($classId, fn ($q) => $q->whereIn('x.class_id', (array) $classId))
            ->orderBy('r.name')->orderBy('x.bench_row')->orderBy('x.bench_column')->orderBy('x.place')
            ->get(['x.room_id', 'r.name as room', 'x.bench_row', 'x.bench_column', 'x.place', 's.student_name as name', 's.student_id as code', 's.roll_number as roll', 'c.class_name', 'c.class_title', 'c.section', 'c.section_title', 'x.class_id', 'r.bench_columns', 'r.per_bench', 's.student_photo as photo'])
            ->each(function ($s) {
                $s->seat_no = ($s->bench_row - 1) * $s->bench_columns * $s->per_bench + ($s->bench_column - 1) * $s->per_bench + $s->place;
            });
    }

    // ---- attendance -----------------------------------------------------------------------------------------------

    /** present and absent counts of every exam of a year, from one grouped query each */
    public function overall(string $year): array
    {
        $exams = Exam::forYear($year)->ordered()->get();
        $counts = DB::table('exam_attendance')->whereIn('exam_id', $exams->pluck('id'))->groupBy('exam_id')
            ->selectRaw('exam_id, SUM(present) present, SUM(present = 0) absent, COUNT(DISTINCT student_id) students')->get()->keyBy('exam_id');

        return $exams->map(function (Exam $e) use ($counts) {
            $c = $counts[$e->id] ?? null;
            $present = (int) ($c->present ?? 0);
            $absent = (int) ($c->absent ?? 0);

            return ['id' => $e->id, 'name' => $e->name, 'students' => (int) ($c->students ?? 0), 'present' => $present, 'absent' => $absent,
                'percent' => $present + $absent ? round($present / ($present + $absent) * 100, 1) : null];
        })->all();
    }

    /**
     * One exam, class by class and subject by subject: who should sit, who sat, who was absent, what is not recorded.
     */
    public function classWise(Exam $exam, \Illuminate\Support\Collection $classes): array
    {
        $counts = DB::table('exam_attendance')->where('exam_id', $exam->id)->whereIn('class_id', $classes->pluck('id'))->groupBy('class_id', 'subject_id')
            ->selectRaw('class_id, subject_id, SUM(present) present, SUM(present = 0) absent')->get()->groupBy('class_id');
        $out = [];

        foreach ($classes as $class) {
            $subjects = $this->papers->subjects($exam, $class);
            $takers = $this->papers->takers($class, $subjects, $this->papers->students($exam, $class));
            $mine = ($counts[$class->id] ?? collect())->keyBy('subject_id');
            $lines = [];

            foreach ($subjects as $s) {
                $expected = count($takers[$s['id']]);

                if (! $expected) {
                    continue;
                }

                $present = (int) ($mine[$s['id']]->present ?? 0);
                $absent = (int) ($mine[$s['id']]->absent ?? 0);
                $lines[] = ['subject_id' => $s['id'], 'subject' => $s['name'], 'expected' => $expected, 'present' => $present, 'absent' => $absent, 'missing' => max(0, $expected - $present - $absent),
                    'percent' => $present + $absent ? round($present / ($present + $absent) * 100, 1) : null];
            }

            $sum = fn (string $k) => array_sum(array_column($lines, $k));
            $out[] = ['id' => $class->id, 'expected' => $sum('expected'), 'present' => $sum('present'), 'absent' => $sum('absent'), 'missing' => $sum('missing'),
                'percent' => $sum('present') + $sum('absent') ? round($sum('present') / ($sum('present') + $sum('absent')) * 100, 1) : null, 'subjects' => $lines];
        }

        return $out;
    }

    /**
     * Record who sat one paper.
     *
     * @param  array<int,bool>  $present  student id => present
     */
    public function attend(Exam $exam, SchoolClass $class, int $subjectId, array $present, User $by): int
    {
        $why = $this->marks->closed($by, $exam, $class);
        // hall attendance is taken during the exam, which may be before mark entry opens
        $why && ! ($exam->status === 'draft' && $by->canDo('exams.manage')) && $this->fail('attendance', $why);

        $subjects = $this->papers->subjects($exam, $class);
        $subject = collect($subjects)->firstWhere('id', $subjectId) ?? $this->fail('attendance', 'The class has no such subject.');
        $takers = $this->papers->takers($class, [$subject], $this->papers->students($exam, $class))[$subjectId];

        array_diff_key($present, $takers) === [] || $this->fail('attendance', 'A student on the list does not take this subject.');

        return DB::transaction(function () use ($exam, $class, $subjectId, $present, $by) {
            SchoolClass::whereKey($class->id)->lockForUpdate()->first();

            DB::table('exam_sheets')->where('exam_id', $exam->id)->where('class_id', $class->id)->where('subject_id', $subjectId)->whereNotNull('locked_at')->exists()
                && $this->fail('attendance', 'This subject is locked.');

            $absent = array_keys(array_filter($present, fn ($p) => ! $p));
            DB::table('exam_marks')->where('exam_id', $exam->id)->where('subject_id', $subjectId)->whereIn('student_id', $absent)->exists()
                && $this->fail('attendance', 'A student marked absent already has marks. Remove the marks first.');

            $now = now();
            DB::table('exam_attendance')->upsert(array_map(fn ($id) => ['exam_id' => $exam->id, 'class_id' => $class->id, 'student_id' => $id, 'subject_id' => $subjectId,
                'present' => (bool) $present[$id], 'recorded_by' => $by->id, 'created_at' => $now, 'updated_at' => $now], array_keys($present)),
                ['exam_id', 'student_id', 'subject_id'], ['present', 'recorded_by', 'updated_at']);

            // an open mark screen must reload, and a processed result is no longer current
            DB::table('exam_sheets')->where('exam_id', $exam->id)->where('class_id', $class->id)->where('subject_id', $subjectId)->increment('revision');
            DB::table('exam_classes')->where('exam_id', $exam->id)->where('class_id', $class->id)->whereNotNull('processed_at')->update(['stale' => true]);
            AuditLog::record($exam, 'exam.attendance', ['class_id' => $class->id, 'subject_id' => $subjectId, 'absent' => count($absent)], $by->id);

            return count($present);
        });
    }
}
