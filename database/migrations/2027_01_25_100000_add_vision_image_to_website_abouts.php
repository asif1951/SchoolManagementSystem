<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('website_abouts', 'vision_image')) {
            Schema::table('website_abouts', fn (Blueprint $t) => $t->string('vision_image')->nullable()->after('vision'));
        }
    }

    public function down(): void
    {
        Schema::table('website_abouts', fn (Blueprint $t) => $t->dropColumn('vision_image'));
    }
};
