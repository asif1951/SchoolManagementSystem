<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The governing body as the public website shows it. Separate from HR's committee records, which hold private details. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governing_members', function (Blueprint $t) {
            $t->id();
            $t->string('name', 255);
            $t->string('category', 30);
            $t->string('designation', 255)->nullable();
            $t->string('contribution', 255)->nullable();
            $t->string('since', 50)->nullable();
            $t->text('body')->nullable();
            $t->string('photo')->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('published')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['published', 'position', 'id'], 'idx_governing_members_public');
            $t->index(['published', 'category', 'position'], 'idx_governing_members_category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('governing_members');
    }
};
