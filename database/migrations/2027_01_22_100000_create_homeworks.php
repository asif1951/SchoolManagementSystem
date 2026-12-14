<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Homework: one per class, subject and day, given for the subjects the routine has that day. */
return new class extends Migration
{
    private const GRANTS = ['teacher' => ['homework.own'], 'head_teacher' => ['homework.own', 'homework.manage']];

    public function up(): void
    {
        Schema::create('homeworks', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->foreignId('teacher_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->text('body');
            $t->date('due_on')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['date', 'class_id', 'subject_id'], 'uniq_homework');
            $t->index(['teacher_id', 'date'], 'idx_homework_teacher');
            $t->index(['class_id', 'subject_id', 'date'], 'idx_homework_class');
        });

        $this->roles(fn (array $has, array $give) => array_merge($has, $give));
    }

    public function down(): void
    {
        $this->roles(fn (array $has, array $give) => array_diff($has, $give));
        Schema::dropIfExists('homeworks');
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
