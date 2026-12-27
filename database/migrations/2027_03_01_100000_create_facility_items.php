<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the website's Facilities pages show; `kind` says which page. The first photo is the cover. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_items', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 40);
            $t->string('title', 255);
            $t->text('body')->nullable();
            $t->json('photos')->nullable();
            $t->boolean('published')->default(true);
            $t->timestamps();

            $t->index(['kind', 'published', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_items');
    }
};
