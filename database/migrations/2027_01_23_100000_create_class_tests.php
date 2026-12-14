<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Class tests a teacher makes for one class and subject, with the marks. They are kept apart from the exams (which
 * carry admit cards, seats and published results) and are shown with them in Student Performance.
 */
return new class extends Migration
{
    private const GRANTS = ['teacher' => ['classtest.own'], 'head_teacher' => ['classtest.own', 'classtest.manage'], 'exam_controller' => ['classtest.manage']];

    public function up(): void
    {
        Schema::create('class_tests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $t->foreignId('teacher_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('title', 150);
            $t->date('date');
            $t->decimal('full_marks', 6, 2);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['class_id', 'date'], 'idx_class_test_class');
            $t->index(['teacher_id', 'date'], 'idx_class_test_teacher');
            $t->index('date', 'idx_class_test_date');
        });

        Schema::create('class_test_marks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_test_id')->constrained('class_tests')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->decimal('marks', 6, 2)->nullable();                  // empty: the student was absent
            $t->boolean('absent')->default(false);
            $t->timestamps();

            $t->unique(['class_test_id', 'student_id'], 'uniq_class_test_mark');
            $t->index('student_id', 'idx_class_test_student');
        });

        $this->roles(fn (array $has, array $give) => array_merge($has, $give));
    }

    public function down(): void
    {
        $this->roles(fn (array $has, array $give) => array_diff($has, $give));
        Schema::dropIfExists('class_test_marks');
        Schema::dropIfExists('class_tests');
    }

    private function roles(\Closure $change): void
    {
        foreach (self::GRANTS as $slug => $give) {
            $role = DB::table('roles')->where('slug', $slug)->first();
            $has = $role ? (json_decode((string) $role->abilities, true) ?: []) : [];

            if ($role && ! in_array('*', $has, true)) {
                DB::table('roles')->where('id', $role->id)->update(['abilities' => json_encode(array_values(array_unique($change($has, $give)))), 'updated_at' => now()]);
            }
        }
    }
};
