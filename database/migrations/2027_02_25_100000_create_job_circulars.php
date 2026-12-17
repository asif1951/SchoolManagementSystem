<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Job circulars of the public website, and the applications sent in for them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_circulars', function (Blueprint $t) {
            $t->id();
            $t->string('title', 255);
            $t->string('department', 255)->nullable();
            $t->string('job_type', 30);
            $t->unsignedSmallInteger('vacancy')->nullable();
            $t->string('gender', 20)->default('Any');
            $t->string('age_limit', 100)->nullable();
            $t->string('experience', 255)->nullable();
            $t->string('salary', 255)->nullable();
            $t->string('location', 255)->nullable();
            $t->string('fee', 100)->nullable();
            $t->string('interview', 255)->nullable();
            $t->text('education')->nullable();
            $t->text('responsibilities')->nullable();
            $t->text('requirements')->nullable();
            $t->text('how_to_apply')->nullable();
            $t->date('deadline');
            $t->string('file')->nullable();
            $t->boolean('online_apply')->default(true);
            $t->boolean('published')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['published', 'deadline']);
        });

        Schema::create('job_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_circular_id')->constrained()->restrictOnDelete();
            $t->string('application_no', 20)->unique();
            $t->string('name', 255);
            $t->string('phone', 30);
            $t->string('email', 255)->nullable();
            $t->string('address', 500)->nullable();
            $t->string('education', 500);
            $t->string('experience', 500)->nullable();
            $t->text('message')->nullable();
            // both on the private disk
            $t->string('cv');
            $t->string('photo')->nullable();
            $t->string('status', 20)->default('new');
            $t->text('note')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();

            $t->index(['status', 'id']);
            $t->index(['job_circular_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_circulars');
    }
};
