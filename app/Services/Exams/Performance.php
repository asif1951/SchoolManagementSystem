<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Attendance\Calculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A student's performance in one class: the days attended and the attendance percentage of a date range, and the marks of
 * every class test and exam chosen. Only subjects the class actually has marks for are listed, so a test of one subject
 * is shown as a test of one subject.
 */
class Performance
{
    public function __construct(private Results $results, private Calculator $attendance)
    {
    }

    /** the class tests and exams that have marks for this class */
    public function exams(SchoolClass $class): Collection
    {
        return Exam::forYear((string) $class->academic_year)->ordered()
            ->whereIn('id', DB::table('exam_marks')->where('class_id', $class->id)->distinct()->pluck('exam_id'))->get(['id', 'name', 'academic_year']);
    }

    /** the class's students in roll order: active ones, and any who already have marks here */
    public function students(SchoolClass $class, string $search = ''): Collection
    {
        $marked = DB::table('exam_marks')->where('class_id', $class->id)->distinct()->pluck('student_id');

        return Student::query()->where('class_id', $class->id)->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $marked))
            ->get(['id', 'student_id', 'student_name', 'roll_number', 'father_name', 'mother_name', 'student_photo'])
            ->when($search !== '', fn ($c) => $c->filter(fn ($s) => mb_stripos($s->student_name, $search) !== false
                || str_starts_with((string) $s->student_id, $search) || (string) $s->roll_number === $search))
            ->sortBy(fn ($s) => [blank($s->roll_number) ? 1 : 0, (int) preg_replace('/\D/', '', (string) $s->roll_number), $s->student_name])->values();
    }

    /**
     * One card for each of the given students.
     *
     * @return array<int,array<string,mixed>>
     */
    public function cards(SchoolClass $class, Collection $exams, Collection $students, string $from, string $to): array
    {
        if ($students->isEmpty()) {
            return [];
        }

        $attendance = $this->attendance->students(['from' => $from, 'to' => $to, 'class_ids' => [$class->id], 'student_ids' => $students->pluck('id')->all()]);
        // each exam is worked out once for the whole class
        $sheets = $exams->map(function ($exam) use ($class) {
            $data = $this->results->compute($exam, $class, false, true);

            return ['exam' => $exam, 'highest' => $data['highest'], 'rows' => collect($data['rows'])->keyBy('id')];
        });

        return $students->map(function ($student) use ($attendance, $sheets) {
            $tests = [];
            $got = 0.0;
            $full = 0.0;

            foreach ($sheets as $sheet) {
                $subjects = [];
                $mine = 0.0;
                $of = 0.0;

                foreach ($sheet['rows'][$student->id]['cells'] ?? [] as $id => $c) {
                    // no one in the class has a mark: the subject was not part of this test
                    if ($sheet['highest'][$id] === null) {
                        continue;
                    }

                    $subjects[] = ['name' => $c['subject'], 'full' => $c['full'], 'mark' => $c['mark'], 'absent' => $c['absent'], 'grade' => $c['grade'], 'fail' => $c['fail'], 'highest' => $sheet['highest'][$id]];

                    if ($c['mark'] !== null) {
                        $mine += $c['mark'];
                        $of += $c['full'];
                    }
                }

                if ($of > 0) {
                    $tests[] = ['id' => $sheet['exam']->id, 'name' => $sheet['exam']->name, 'subjects' => $subjects, 'total' => round($mine, 2), 'full' => round($of, 2), 'percent' => round($mine / $of * 100, 1)];
                    $got += $mine;
                    $full += $of;
                }
            }

            return [
                'id' => $student->id, 'roll' => $student->roll_number, 'name' => $student->student_name, 'uid' => $student->student_id,
                'father' => $student->father_name, 'mother' => $student->mother_name, 'photo' => $student->student_photo,
                'attendance' => $this->days($attendance[$student->id] ?? null), 'tests' => $tests,
                'total' => round($got, 2), 'full' => round($full, 2), 'percent' => $full > 0 ? round($got / $full * 100, 1) : null,
            ];
        })->all();
    }

    /** @return array{days:float, present:float, absent:float, late:int, leave:int, percent:?float}|null null = never taken */
    private function days(?array $a): ?array
    {
        if (! $a || ! $a['days']) {
            return null;
        }

        return [
            'days' => round($a['days'], 1), 'present' => round($a['attended_days'], 1),
            'absent' => round(max(0, $a['days'] - $a['attended_days'] - $a['daily']['leave']), 1),
            'late' => $a['daily']['late'], 'leave' => $a['daily']['leave'],
            'percent' => $a['percent'] === null ? null : round($a['percent'], 1),
        ];
    }
}
