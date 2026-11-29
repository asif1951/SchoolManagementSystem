<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Models\SchoolClass;
use App\Services\Exams\Papers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Realistic marks for every class: a first terminal and a final examination, each subject out of 100, entered only for
 * the subjects a student actually takes. Each student has their own ability and each subject its own difficulty, and a
 * few students fail a subject. A class that already has marks for an examination is left alone.
 */
class MarksSeeder extends Seeder
{
    /** exam name => [average mark, is the final exam] */
    private const EXAMS = ['First Terminal Examination' => [61, false], 'Final Examination' => [66, true]];

    public function run(): void
    {
        $this->call(StudentSeeder::class);

        mt_srand(20260303);

        $year = (string) (config('demo.year') ?: now()->year);
        $papers = app(Papers::class);
        $now = now();
        $rows = 0;
        $order = 0;

        foreach (self::EXAMS as $name => [$average, $final]) {
            $exam = Exam::firstOrCreate(['academic_year' => $year, 'name' => $name], ['weight' => 50, 'sort_order' => ++$order, 'status' => 'open', 'is_final' => $final]);

            foreach (SchoolClass::query()->where('academic_year', $year)->orderBy('id')->get() as $class) {
                DB::table('exam_classes')->insertOrIgnore(['exam_id' => $exam->id, 'class_id' => $class->id, 'created_at' => $now, 'updated_at' => $now]);

                if (DB::table('exam_marks')->where('exam_id', $exam->id)->where('class_id', $class->id)->exists()) {
                    continue;
                }

                $subjects = $papers->subjects($exam, $class);
                $takers = $papers->takers($class, $subjects, $papers->students($exam, $class));
                $ability = [];
                $marks = [];
                $attendance = [];

                foreach ($subjects as $subject) {
                    $difficulty = $this->normal(0, 6);      // the same for the whole class

                    foreach (array_keys($takers[$subject['id']]) as $studentId) {
                        $ability[$studentId] ??= $this->normal($average, 11);
                        $mark = $ability[$studentId] + $difficulty + $this->normal(0, 7);

                        if (mt_rand(1, 100) <= 3) {         // an occasional failure
                            $mark = mt_rand(8, 32);
                        }

                        $key = ['exam_id' => $exam->id, 'class_id' => $class->id, 'student_id' => $studentId, 'subject_id' => $subject['id'], 'created_at' => $now, 'updated_at' => $now];
                        $marks[] = $key + ['component_type_id' => 0, 'marks' => round(max(3, min(99, $mark)), 1)];
                        $attendance[] = $key + ['present' => true];
                    }
                }

                DB::transaction(function () use ($marks, $attendance) {
                    foreach (array_chunk($marks, 1000) as $chunk) {
                        DB::table('exam_marks')->insert($chunk);
                    }

                    foreach (array_chunk($attendance, 1000) as $chunk) {
                        DB::table('exam_attendance')->insert($chunk);
                    }
                });

                $rows += count($marks);
            }
        }

        $this->command?->info("Marks: {$rows} subject marks entered for " . implode(' and ', array_keys(self::EXAMS)) . '.');
    }

    /** a normally distributed random number (Box–Muller), repeatable through mt_srand */
    private function normal(float $mean, float $sd): float
    {
        $u = max(1e-9, mt_rand() / mt_getrandmax());
        $v = mt_rand() / mt_getrandmax();

        return $mean + $sd * sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
    }
}
