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

        $students = $this->papers->students($exam, $class)->where('status', 'active')->values();
        $owed = $this->dues->raisedFor($students);

        return $students->map(function (Student $s) use ($cards, $owed) {
            $card = $cards[$s->id] ?? null;

            return ['id' => $s->id, 'roll' => $s->roll_number, 'name' => $s->student_name, 'code' => $s->student_id, 'dues' => $owed[$s->id] ?? 0.0,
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

        $owed = $this->dues->raisedFor($students);

        return DB::transaction(function () use ($exam, $class, $students, $by, $duesNote, $owed) {
            $have = DB::table('exam_admit_cards')->where('exam_id', $exam->id)->whereIn('student_id', $students->pluck('id'))->pluck('student_id')->flip();
            $rows = [];
            $held = 0;

            foreach ($students as $s) {
                if (isset($have[$s->id])) {
                    continue;
                }

                $due = $owed[$s->id] ?? 0.0;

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
     * Seat the students of the chosen classes in the chosen rooms, in the order the rooms were given. The classes already
     * seated that are not chosen keep their seats; only the chosen classes are placed (again), in the seats still free.
     * Three ways to decide who sits where:
     *  - together: class by class (a class fills a room, the rest of it moves on to the next room);
     *  - mix: one student of each class in turn, so every room holds a little of every class;
     *  - bench: the user says which class sits on which place of the bench (left, middle, right ...): every bench gets
     *    one student of the class of each place, row by row, room after room.
     * With together and mix, students of one class are kept apart: nobody has a classmate beside or in front of them
     * while another class still has students in that room.
     *
     * @param  list<list<int>>  $columns  bench mode: for each place of the bench, the classes sitting there
     * @return int students seated
     */
    public function arrange(Exam $exam, array $classIds, array $roomIds, User $by, string $mode = 'together', array $columns = []): int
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
        $total || $this->fail('classes', 'These classes have no active students.');

        return DB::transaction(function () use ($exam, $classes, $rooms, $queues, $columns, $mode, $by, $total) {
            Exam::whereKey($exam->id)->lockForUpdate()->first();

            // the chosen classes give back their old seats; the seats of the other classes stay taken
            DB::table('exam_seats')->where('exam_id', $exam->id)->whereIn('class_id', $classes->pluck('id'))->delete();
            $taken = [];

            foreach (DB::table('exam_seats')->where('exam_id', $exam->id)->whereIn('room_id', $rooms->pluck('id'))->get(['room_id', 'bench_row', 'bench_column', 'place', 'class_id']) as $s) {
                $taken[$s->room_id]["{$s->bench_row}.{$s->bench_column}.{$s->place}"] = (int) $s->class_id;
            }

            $cap = fn ($r) => $r->bench_rows * $r->bench_columns * $r->per_bench;
            $rows = [];

            if ($mode === 'bench') {
                $places = $this->placeQueues($classes, $queues, $columns, $rooms);
                $this->fitPlaces($places, $rooms, $taken);

                foreach ($rooms as $room) {
                    foreach ($this->benchLayout($room, $places, $taken[$room->id] ?? []) as $seat) {
                        $rows[] = ['exam_id' => $exam->id, 'room_id' => $room->id] + $seat;
                    }
                }
            } else {
                $free = $rooms->sum(fn ($r) => $cap($r) - count($taken[$r->id] ?? []));
                $total <= $free || $this->fail('rooms', "{$total} students need seats but the chosen rooms have {$free} free (" . ($total - $free) . ' short). Choose another room.');

                $order = $mode === 'mix' ? $this->roundRobin($queues) : $this->oneAfterAnother($queues);

                foreach ($rooms as $room) {
                    $take = array_splice($order, 0, $cap($room) - count($taken[$room->id] ?? []));

                    foreach ($this->layout($room, $take, $taken[$room->id] ?? []) as $seat) {
                        $rows[] = ['exam_id' => $exam->id, 'room_id' => $room->id] + $seat;
                    }
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('exam_seats')->insert($chunk);
            }

            AuditLog::record($exam, 'exam.seats', ['students' => count($rows), 'mode' => $mode, 'classes' => $classes->pluck('id')->all(), 'rooms' => $rooms->pluck('name')->all()], $by->id);

            return count($rows);
        });
    }

    /** the name of a place on the bench: left, middle, right … */
    public static function placeName(int $place, int $of): string
    {
        return match (true) {
            $of === 1 => 'the seat',
            $of === 2 => ['left', 'right'][$place - 1],
            $of === 3 => ['left', 'middle', 'right'][$place - 1],
            default => ['far left', 'middle left', 'middle right', 'far right'][$place - 1] ?? "seat {$place}",
        };
    }

    /**
     * Bench mode: the students waiting for each place of the bench, class after class in school order.
     *
     * @return array<int,list<array{int,int}>> place (1…) => [class id, student id]
     */
    private function placeQueues($classes, array $queues, array $columns, $rooms): array
    {
        ksort($columns);                    // the check on the request may hand the places back in another order
        $columns = array_values($columns);
        $of = count($columns);
        $max = (int) $rooms->max('per_bench');
        ($of >= 1 && $of <= $max) || $this->fail('columns', "Choose seats on the bench: the chosen rooms have up to {$max} seats on a bench.");

        $where = [];

        foreach ($columns as $i => $ids) {
            foreach ((array) $ids as $id) {
                isset($where[(int) $id]) && $this->fail('columns', 'A class can sit on one place of the bench only.');
                $where[(int) $id] = $i + 1;
            }
        }

        $byClass = collect($queues)->keyBy('class');
        $places = array_fill(1, $of, []);

        foreach ($classes as $class) {
            if (! $byClass->has($class->id)) {
                continue;
            }

            isset($where[$class->id]) || $this->fail('columns', 'Choose the place on the bench for every class.');

            foreach ($byClass[$class->id]['ids'] as $student) {
                $places[$where[$class->id]][] = [$class->id, $student];
            }
        }

        return $places;
    }

    /** every place of the bench must have enough free seats for the students waiting for it */
    private function fitPlaces(array $places, $rooms, array $taken): void
    {
        $of = count($places);

        foreach ($places as $p => $queue) {
            $free = 0;

            foreach ($rooms as $room) {
                if ($room->per_bench >= $p) {
                    $mine = collect($taken[$room->id] ?? [])->keys()->filter(fn ($k) => (int) substr($k, strrpos($k, '.') + 1) === $p)->count();
                    $free += $room->bench_rows * $room->bench_columns - $mine;
                }
            }

            count($queue) <= $free || $this->fail('rooms', 'The ' . self::placeName($p, $of) . ' seat has ' . count($queue) . " students but the chosen rooms have only {$free} benches free for it (" . (count($queue) - $free) . ' short). Choose another room or move a class to another place.');
        }
    }

    /**
     * Bench mode, one room: bench by bench (row by row), each place of the bench takes the next student waiting for it.
     *
     * @param  array<int,list<array{int,int}>>  $places  taken from as the room fills
     * @return list<array{class_id:int,student_id:int,bench_row:int,bench_column:int,place:int}>
     */
    private function benchLayout(object $room, array &$places, array $taken): array
    {
        $out = [];

        for ($r = 1; $r <= $room->bench_rows; $r++) {
            for ($c = 1; $c <= $room->bench_columns; $c++) {
                foreach ($places as $p => &$queue) {
                    if ($p > $room->per_bench || ! $queue || isset($taken["{$r}.{$c}.{$p}"])) {
                        continue;
                    }

                    [$class, $student] = array_shift($queue);
                    $out[] = ['class_id' => $class, 'student_id' => $student, 'bench_row' => $r, 'bench_column' => $c, 'place' => $p];
                }

                unset($queue);
            }
        }

        return $out;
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
     * Put the students of one room on its free seats, left to right, row by row. For each seat the class with most students
     * left is taken, but never the class of the seat on the left or the seat in front while another class is left.
     * Seats already taken by other classes are skipped, and count as neighbours.
     *
     * @param  list<array{int,int}>  $items  [class id, student id]
     * @param  array<string,int>  $taken  "row.bench.place" => class id of a seat already in use
     * @return list<array{class_id:int,student_id:int,bench_row:int,bench_column:int,place:int}>
     */
    private function layout(object $room, array $items, array $taken = []): array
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
                for ($p = 1; $p <= $room->per_bench && $left; $p++) {
                    $x = ($c - 1) * $room->per_bench + $p;

                    if (isset($taken["{$r}.{$c}.{$p}"])) {
                        $grid[$r][$x] = $taken["{$r}.{$c}.{$p}"];

                        continue;
                    }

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
                    $left--;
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
