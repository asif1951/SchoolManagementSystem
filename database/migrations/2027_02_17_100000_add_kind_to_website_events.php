<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_events', function (Blueprint $table) {
            // news | event (already held) | upcoming (still to come; joins News & Events once its day is over)
            $table->string('kind', 10)->default('event')->index();
        });

        DB::table('website_events')->where('event_date', '>=', now()->toDateString())->update(['kind' => 'upcoming']);
    }

    public function down(): void
    {
        Schema::table('website_events', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
