<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Exam duty: which teachers watch which room on which exam day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_invigilators', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('room_id')->constrained('exam_rooms')->cascadeOnDelete();
            $t->foreignId('teacher_id')->constrained('employees')->cascadeOnDelete();
            $t->date('date');
            $t->timestamps();
            $t->unique(['exam_id', 'room_id', 'teacher_id', 'date'], 'uniq_exam_duty');
            $t->index(['date', 'teacher_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_invigilators');
    }
};
