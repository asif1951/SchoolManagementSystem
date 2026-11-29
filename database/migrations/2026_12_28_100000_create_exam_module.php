<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Exam Module. Marks are kept per exam, student, subject and mark part. The rows of the old `results` table are
 * COPIED into the new tables (one exam per year and old exam type, closed and unpublished); the old table is left
 * exactly as it was, as the archive. If any row cannot be carried over, the migration stops.
 */
return new class extends Migration
{
    private const OLD_NAMES = ['first_terminal' => 'First Terminal Examination', 'second_terminal' => 'Second Terminal Examination', 'final' => 'Final Examination', 'model_test' => 'Model Test'];

    public function up(): void
    {
        $this->checkHistory();

        Schema::table('exams', function (Blueprint $t) {
            $t->boolean('is_final')->default(false);                   // the exam promotion reads
            $t->string('instructions', 1000)->nullable();              // printed on admit cards
        });

        Schema::create('exam_classes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $t->timestamp('processed_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('stale')->default(false);                      // marks changed after the result was processed
            $t->timestamps();
            $t->unique(['exam_id', 'class_id']);
        });

        Schema::create('exam_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->date('date');
            $t->string('starts_at', 5)->nullable();
            $t->string('ends_at', 5)->nullable();
            $t->timestamps();
            $t->unique(['exam_id', 'class_id', 'subject_id'], 'uniq_exam_schedule');
        });

        Schema::create('exam_marks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $t->unsignedBigInteger('component_type_id')->default(0);  // 0 = the whole subject
            $t->decimal('marks', 6, 2);
            $t->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['exam_id', 'student_id', 'subject_id', 'component_type_id'], 'uniq_exam_mark');
            $t->index(['exam_id', 'class_id', 'subject_id'], 'idx_exam_mark_sheet');
        });

        // who sat each subject: written by hall attendance and by mark entry
        Schema::create('exam_attendance', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->boolean('present');
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['exam_id', 'student_id', 'subject_id'], 'uniq_exam_attendance');
            $t->index(['exam_id', 'class_id', 'subject_id'], 'idx_exam_attendance');
        });

        // one mark sheet per exam, class and subject: its revision stops stale saves, its lock stops changes
        Schema::create('exam_sheets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->unsignedInteger('revision')->default(0);
            $t->timestamp('locked_at')->nullable();
            $t->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['exam_id', 'class_id', 'subject_id'], 'uniq_exam_sheet');
        });

        // the processed result: what was published stays as it was published
        Schema::create('exam_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->decimal('total', 8, 2);
            $t->decimal('full_marks', 8, 2);
            $t->decimal('percent', 5, 2)->nullable();
            $t->decimal('gpa', 4, 2)->nullable();
            $t->string('grade', 10)->nullable();
            $t->unsignedSmallInteger('failed')->default(0);
            $t->string('status', 12);                                 // Passed | Failed | Incomplete
            $t->unsignedInteger('position')->nullable();
            $t->json('data');                                         // the subject lines
            $t->timestamps();
            $t->unique(['exam_id', 'student_id']);
            $t->index(['exam_id', 'class_id', 'position']);
            $t->index(['exam_id', 'status']);
        });

        Schema::create('exam_admit_cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->string('serial', 30)->unique();
            $t->string('dues_note', 255)->nullable();                 // why it was issued although fees were unpaid
            $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('issued_at');
            $t->unique(['exam_id', 'student_id']);
        });

        Schema::create('exam_rooms', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->unsignedTinyInteger('bench_rows');
            $t->unsignedTinyInteger('bench_columns');
            $t->unsignedTinyInteger('per_bench')->default(2);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('exam_seats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('room_id')->constrained('exam_rooms')->restrictOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $t->unsignedTinyInteger('bench_row');
            $t->unsignedTinyInteger('bench_column');
            $t->unsignedTinyInteger('place');
            $t->unique(['exam_id', 'student_id']);
            $t->unique(['exam_id', 'room_id', 'bench_row', 'bench_column', 'place'], 'uniq_exam_seat');
        });

        try {
            $this->copyHistory();
        } catch (Throwable $e) {
            $this->down();      // leave the database as it was, so the migration can simply be run again

            throw $e;
        }
    }

    /** stop, before any change, if an old mark could not be carried over */
    private function checkHistory(): void
    {
        $unknown = DB::table('results as r')->leftJoin('subjects as s', 's.name', '=', 'r.subject')->whereNull('s.id')->distinct()->pluck('r.subject');

        if ($unknown->isNotEmpty()) {
            throw new RuntimeException('Old marks use subjects that are not in the subject list: ' . $unknown->implode(', ') . '. Add them under Subjects, then migrate again.');
        }

        $twice = DB::table('results')->groupBy('student_id', 'subject', 'exam_type', 'academic_year')->havingRaw('COUNT(*) > 1')->select('student_id')->get()->count();

        if ($twice) {
            throw new RuntimeException("{$twice} old marks exist twice for the same student, subject and exam (in two classes). Remove the wrong ones, then migrate again.");
        }
    }

    private function copyHistory(): void
    {
        $old = DB::table('results')->count();

        if (! $old) {
            return;
        }

        DB::transaction(function () use ($old) {
            $now = now();

            foreach (DB::table('results')->select('academic_year', 'exam_type')->distinct()->orderBy('academic_year')->get() as $set) {
                $name = self::OLD_NAMES[$set->exam_type] ?? ucwords(str_replace('_', ' ', $set->exam_type));
                $examId = DB::table('exams')->where(['academic_year' => $set->academic_year, 'name' => $name])->value('id')
                    ?? DB::table('exams')->insertGetId(['academic_year' => $set->academic_year, 'name' => $name, 'weight' => 0, 'status' => 'closed',
                        'sort_order' => array_search($set->exam_type, array_keys(self::OLD_NAMES), true) ?: 0, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('exams')->where('id', $examId)->update(['is_final' => $set->exam_type === 'final']);
                $where = [$set->academic_year, $set->exam_type];
                $stamp = $now->format('Y-m-d H:i:s');

                DB::insert("INSERT INTO exam_classes (exam_id, class_id, created_at, updated_at)
                    SELECT DISTINCT ?, class_id, '{$stamp}', '{$stamp}' FROM results WHERE academic_year = ? AND exam_type = ?
                    AND class_id NOT IN (SELECT class_id FROM exam_classes WHERE exam_id = ?)", [$examId, ...$where, $examId]);
                DB::insert('INSERT INTO exam_marks (exam_id, class_id, student_id, subject_id, component_type_id, marks, entered_by, created_at, updated_at)
                    SELECT ?, r.class_id, r.student_id, s.id, 0, r.marks, r.entered_by, r.created_at, r.updated_at FROM results r JOIN subjects s ON s.name = r.subject
                    WHERE r.academic_year = ? AND r.exam_type = ?', [$examId, ...$where]);
                DB::insert('INSERT INTO exam_attendance (exam_id, class_id, student_id, subject_id, present, created_at, updated_at)
                    SELECT exam_id, class_id, student_id, subject_id, 1, created_at, updated_at FROM exam_marks WHERE exam_id = ?', [$examId]);
                // read the groups, then write them: MySQL strict mode rejects an all-empty MAX(date) inside INSERT … SELECT
                $sheets = DB::table('results as r')->join('subjects as s', 's.name', '=', 'r.subject')->where(['r.academic_year' => $set->academic_year, 'r.exam_type' => $set->exam_type])
                    ->groupBy('r.class_id', 's.id')->selectRaw('r.class_id, s.id AS subject_id, MIN(r.is_locked) AS locked, MAX(r.locked_at) AS locked_at, MAX(r.locked_by) AS locked_by')->get();

                foreach ($sheets->chunk(500) as $chunk) {
                    DB::table('exam_sheets')->insert($chunk->map(fn ($x) => ['exam_id' => $examId, 'class_id' => $x->class_id, 'subject_id' => $x->subject_id, 'revision' => 1,
                        'locked_at' => $x->locked ? ($x->locked_at ?: $now) : null, 'locked_by' => $x->locked ? $x->locked_by : null, 'created_at' => $now, 'updated_at' => $now])->values()->all());
                }
            }

            $copied = DB::table('exam_marks')->count();

            if ($copied !== $old) {
                throw new RuntimeException("Old marks were not copied completely ({$copied} of {$old}). The old table is unchanged.");
            }
        });
    }

    public function down(): void
    {
        foreach (['exam_seats', 'exam_rooms', 'exam_admit_cards', 'exam_results', 'exam_sheets', 'exam_attendance', 'exam_marks', 'exam_schedules', 'exam_classes'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('exams', fn (Blueprint $t) => $t->dropColumn(['is_final', 'instructions']));
    }
};
