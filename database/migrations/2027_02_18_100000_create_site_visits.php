<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // one row a day, however many people come
        Schema::create('site_visits', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('visitors')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
