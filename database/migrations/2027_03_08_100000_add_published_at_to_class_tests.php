<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A class test is on the website (Result → Class Test Result) from the moment its teacher publishes it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_tests', fn (Blueprint $t) => $t->timestamp('published_at')->nullable()->after('full_marks'));
    }

    public function down(): void
    {
        Schema::table('class_tests', fn (Blueprint $t) => $t->dropColumn('published_at'));
    }
};
