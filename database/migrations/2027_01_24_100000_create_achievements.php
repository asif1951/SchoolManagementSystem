<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The school's achievements, shown on the public website. The first photo is the cover. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievements', function (Blueprint $t) {
            $t->id();
            $t->string('title', 255);
            $t->date('date');
            $t->text('body')->nullable();
            $t->json('photos')->nullable();
            $t->boolean('published')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['published', 'date'], 'idx_achievement_public');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('achievements');
    }
};
