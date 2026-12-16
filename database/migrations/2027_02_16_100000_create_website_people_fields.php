<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which private details the public profiles show: one choice for all teachers, one for all staff. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_people_fields', function (Blueprint $t) {
            $t->string('kind', 10)->primary();
            $t->json('fields');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_people_fields');
    }
};
