<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Applications are sent by email, not through a form on the website: the form, its applications and their files go. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('job_applications');
        Storage::disk('local')->deleteDirectory('job-applications');

        Schema::table('job_circulars', function (Blueprint $t) {
            $t->string('apply_email', 255)->nullable()->after('how_to_apply');
        });

        if (Schema::hasColumn('job_circulars', 'online_apply')) {
            Schema::table('job_circulars', fn (Blueprint $t) => $t->dropColumn('online_apply'));
        }
    }

    public function down(): void
    {
        Schema::table('job_circulars', function (Blueprint $t) {
            $t->dropColumn('apply_email');
            $t->boolean('online_apply')->default(false);
        });
    }
};
