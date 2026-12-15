<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The website has one notice list: the "Others Notice" box was only a smaller view of it. The six placeholder lines the
 * previous step put there are removed; any notice the office wrote itself stays and shows with the others.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notices')->where('section', 'other')->whereNull('description')->whereNull('attachment')
            ->whereIn('title', ['Admission Notice', 'Exam Routine', 'Holiday List', 'Job Circular', 'Syllabus', 'Book List'])->delete();

        Schema::table('notices', function (Blueprint $t) {
            $t->dropIndex(['status', 'section', 'notice_date']);
            $t->dropColumn('section');
            $t->index(['status', 'notice_date']);
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $t) {
            $t->dropIndex(['status', 'notice_date']);
            $t->string('section', 10)->default('main')->after('status');
            $t->index(['status', 'section', 'notice_date']);
        });
    }
};
