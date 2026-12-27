<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Teaching permission and recognition letters shown on the public website. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recognition_letters', function (Blueprint $t) {
            $t->id();
            $t->string('title', 255);
            $t->string('authority', 255)->nullable();
            $t->string('memo_no', 120)->nullable();
            $t->date('issued_on')->nullable();
            $t->string('file');
            $t->boolean('published')->default(true);
            $t->timestamps();

            $t->index(['published', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recognition_letters');
    }
};
