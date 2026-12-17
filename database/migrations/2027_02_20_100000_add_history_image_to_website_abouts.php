<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('website_abouts', 'history_image')) {
            Schema::table('website_abouts', fn (Blueprint $t) => $t->string('history_image')->nullable()->after('school_history'));
        }
    }

    public function down(): void
    {
        Schema::table('website_abouts', fn (Blueprint $t) => $t->dropColumn('history_image'));
    }
};
