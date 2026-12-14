<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The places of the campus tour on the public website. The first photo is the cover. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_places', function (Blueprint $t) {
            $t->id();
            $t->string('title', 255);
            $t->string('category', 30);
            $t->text('body')->nullable();
            $t->json('photos')->nullable();
            $t->string('video', 20)->nullable();          // the YouTube video id only
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('published')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['published', 'category', 'position'], 'idx_campus_public');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_places');
    }
};
