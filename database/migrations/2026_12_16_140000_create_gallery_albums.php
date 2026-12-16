<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gallery_albums', function (Blueprint $table) {
            $table->id();
            $table->string('name', 191)->unique();
            $table->timestamps();
        });

        // a photo without an album stays as it is and shows under "Other photos"
        Schema::table('galleries', fn (Blueprint $table) => $table->foreignId('album_id')->nullable()->constrained('gallery_albums')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('galleries', fn (Blueprint $table) => $table->dropConstrainedForeignId('album_id'));
        Schema::dropIfExists('gallery_albums');
    }
};
