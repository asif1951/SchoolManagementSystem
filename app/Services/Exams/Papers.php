<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What a class is examined in (its subjects and the mark parts of each) and which student sits which subject. */
class Papers
{
    public const FULL = 100;

    public const PASS = 33;

    /**
     * The subjects of a class with their mark parts for the exam. A subject without configured parts is one part out of
     * 100 with pass mark 33.
     *
     * @return array<int,array{id:int,name:string,short:string,optional:bool,group_ids:array,full:float,parts:array}>
     */
    public function subjects(Exam $exam, SchoolClass $class): array
    {
        $plan = collect($class->subjectPlan());
        $short = DB::table('subjects')->whereIn('id', $plan->pluck('subject_id'))->pluck('short_name', 'id');
        $parts = DB::table('exam_papers as p')->join('exam_component_types as c', 'c.id', '=', 'p.component_type_id')
            ->where('p.exam_id', $exam->id)->where('p.class_id', $class->id)->orderBy('p.sort_order')->orderBy('c.sort_order')
            ->get(['p.subject_id', 'p.component_type_id', 'p.full_marks', 'p.pass_marks', 'c.name', 'c.code'])->groupBy('subject_id');

        return $plan->map(function ($p) use ($parts, $short) {
            $mine = isset($parts[$p['subject_id']])
                ? $parts[$p['subject_id']]->map(fn ($x) => ['component' => (int) $x->component_type_id, 'name' => $x->name, 'code' => $x->code ?: $x->name, 'full' => (float) $x->full_marks, 'pass' => (float) $x->pass_marks])->values()->all()
                : [['component' => 0, 'name' => 'Marks', 'code' => 'Marks', 'full' => (float) self::FULL, 'pass' => (float) self::PASS]];

            return ['id' => $p['subject_id'], 'name' => $p['name'], 'short' => $short[$p['subject_id']] ?? null ?: $p['name'], 'optional' => $p['is_optional'], 'group_ids' => $p['group_ids'],
                'full' => array_sum(array_column($mine, 'full')), 'parts' => $mine];
        })->values()->all();
    }

    /** @return Collection<int,Student> the students of the class in roll order (active ones, and any who already have marks) */
    public function students(Exam $exam, SchoolClass $class): Collection
    {
        $marked = DB::table('exam_marks')->where('exam_id', $exam->id)->where('class_id', $class->id)->distinct()->pluck('student_id');

        return Student::query()->where('class_id', $class->id)->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $marked))
            ->get(['id', 'student_id', 'student_name', 'roll_number', 'study_group_id', 'student_photo', 'class_id', 'status', 'father_name', 'mother_name', 'academic_year', 'profile_id'])
            ->sortBy(fn ($s) => [blank($s->roll_number) ? 1 : 0, (int) preg_replace('/\D/', '', (string) $s->roll_number), $s->student_name])->values();
    }

    /**
     * Which students take which subject: their group's subjects, and the optional subjects they chose.
     *
     * @return array<int,array<int,bool>> subject id => [student id => true]
     */
    public function takers(SchoolClass $class, array $subjects, Collection $students): array
    {
        $chosen = [];

        foreach (DB::table('student_optional_subjects')->whereIn('student_id', $students->pluck('id'))->get(['student_id', 'subject_id']) as $r) {
            $chosen[$r->student_id][$r->subject_id] = true;
        }

        $out = [];

        foreach ($subjects as $s) {
            $out[$s['id']] = [];

            foreach ($students as $student) {
                $group = $student->study_group_id ?? $class->study_group_id;
                $inGroup = $s['group_ids'] === [] || ($group !== null && in_array((int) $group, $s['group_ids'], true));

                if ($inGroup && (! $s['optional'] || isset($chosen[$student->id][$s['id']]))) {
                    $out[$s['id']][$student->id] = true;
                }
            }
        }

        return $out;
    }
}
