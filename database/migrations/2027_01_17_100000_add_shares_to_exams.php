<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The marks other exams add to an exam's result: [{"exam": id, "percent": 30}]. The exam itself counts for the rest of
 * the hundred. Empty: the result is of this exam alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', fn (Blueprint $t) => $t->json('shares')->nullable());
    }

    public function down(): void
    {
        Schema::table('exams', fn (Blueprint $t) => $t->dropColumn('shares'));
    }
};
