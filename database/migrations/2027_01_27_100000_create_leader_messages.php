<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The messages of the school's leaders (the chairman now, others can follow), one for each role. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leader_messages', function (Blueprint $t) {
            $t->id();
            $t->string('role', 30)->unique();
            $t->string('name', 150);
            $t->string('designation', 200)->nullable();
            $t->string('photo')->nullable();
            $t->text('message')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leader_messages');
    }
};
