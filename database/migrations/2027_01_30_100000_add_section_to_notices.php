<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Where a notice shows on the home page: the Notices board ("main") or the Others Notice box ("other"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $t) {
            $t->string('section', 10)->default('main')->after('status');
            $t->index(['status', 'section', 'notice_date']);
        });

        // the Others Notice box always showed these six lines: they become real notices the office can edit
        $now = now();
        foreach (['Admission Notice', 'Exam Routine', 'Holiday List', 'Job Circular', 'Syllabus', 'Book List'] as $i => $title) {
            DB::table('notices')->insert([
                'title' => $title, 'description' => null, 'notice_date' => $now->copy()->subSeconds($i)->toDateString(), 'status' => 'published',
                'section' => 'other', 'featured' => false, 'created_at' => $now->copy()->subSeconds($i), 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $t) {
            $t->dropIndex(['status', 'section', 'notice_date']);
            $t->dropColumn('section');
        });
    }
};
