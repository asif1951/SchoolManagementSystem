<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // the photos of the home page slider: [{path, caption}], null while the school has not chosen any
        Schema::table('website_heroes', fn (Blueprint $table) => $table->json('slides')->nullable());
    }

    public function down(): void
    {
        Schema::table('website_heroes', fn (Blueprint $table) => $table->dropColumn('slides'));
    }
};
