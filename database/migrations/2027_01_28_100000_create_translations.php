<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // the Bangla of every piece of writing the public website shows: translated once, read from here after that
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 40)->unique();
            $table->text('source');
            $table->text('bn')->nullable();
            $table->boolean('manual')->default(false);
            $table->unsignedTinyInteger('tries')->default(0);
            $table->timestamp('tried_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
