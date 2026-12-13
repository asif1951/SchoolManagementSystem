<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A class test is kept for the student's performance; it is never added to another exam's result. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', fn (Blueprint $t) => $t->boolean('is_class_test')->default(false));
    }

    public function down(): void
    {
        Schema::table('exams', fn (Blueprint $t) => $t->dropColumn('is_class_test'));
    }
};
