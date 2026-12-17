<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The sections the office adds to the public About Us page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('about_sections', function (Blueprint $t) {
            $t->id();
            $t->string('title', 255);
            $t->text('body')->nullable();
            $t->string('photo')->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('published')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['published', 'position', 'id'], 'idx_about_sections_public');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('about_sections');
    }
};
