<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Former governing body members and former principals, as the public website shows them. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['ex_governing_members', 'ex_principals'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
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

                $t->index(['published', 'position', 'id'], "idx_{$table}_public");
                $t->index(['published', 'category', 'position'], "idx_{$table}_category");
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ex_governing_members');
        Schema::dropIfExists('ex_principals');
    }
};
