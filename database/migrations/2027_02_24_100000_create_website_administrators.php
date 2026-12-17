<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The school's administrators, as the public website shows them. Nothing to do with login accounts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_administrators', function (Blueprint $t) {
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

            $t->index(['published', 'position', 'id'], 'idx_website_administrators_public');
            $t->index(['published', 'category', 'position'], 'idx_website_administrators_category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_administrators');
    }
};
