<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The "Why Study Here" points of the home page, written by the office; the three the page always had are kept. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_reasons', function (Blueprint $t) {
            $t->id();
            $t->string('text', 200);
            $t->unsignedSmallInteger('position')->default(0)->index();
            $t->timestamps();
        });

        $now = now();
        DB::table('study_reasons')->insert(array_map(
            fn ($text, $i) => ['text' => $text, 'position' => $i, 'created_at' => $now, 'updated_at' => $now],
            ['Experienced and dedicated teachers', 'Modern learning facilities', 'Safe and friendly environment'],
            [0, 1, 2],
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('study_reasons');
    }
};
