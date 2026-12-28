<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The books each class reads in a session: the website's Book List page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_list_items', function (Blueprint $t) {
            $t->id();
            $t->string('academic_year', 10);
            $t->string('class_name', 100);
            $t->string('title', 255);
            $t->string('subject', 120)->nullable();
            $t->string('author', 255)->nullable();
            $t->string('publisher', 255)->nullable();
            $t->boolean('published')->default(true);
            $t->timestamps();

            $t->index(['published', 'academic_year', 'class_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_list_items');
    }
};
