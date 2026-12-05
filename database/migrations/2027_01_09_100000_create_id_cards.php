<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ID cards for students, teachers and staff. Only new tables.
 *
 *   id_card_designs  the designs a school saves and uses again
 *   id_card_batches  one run of issuing: the design is copied into it, so editing a design never changes old cards
 *   id_cards         one card per person, with the person's details as they were printed (the history)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('id_card_designs', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('type', 10);                                   // student | teacher | staff
            $t->json('layout');
            $t->boolean('is_default')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['type', 'name']);
        });

        Schema::create('id_card_batches', function (Blueprint $t) {
            $t->id();
            $t->string('type', 10);
            $t->foreignId('design_id')->nullable()->constrained('id_card_designs')->nullOnDelete();
            $t->string('design_name', 100);
            $t->json('layout');
            $t->date('issue_date');
            $t->date('valid_until')->nullable();
            $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('id_cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('id_card_batches')->restrictOnDelete();
            $t->string('serial', 20)->unique();
            $t->string('type', 10);
            $t->unsignedBigInteger('person_id');                      // students.id (the session's record) or employees.id
            $t->string('person_name', 150);
            $t->string('person_code', 20)->nullable();
            $t->string('person_detail', 200)->nullable();             // class and roll, or designation
            $t->json('data');
            $t->unsignedInteger('print_count')->default(0);
            $t->timestamp('last_printed_at')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->string('void_reason')->nullable();
            $t->timestamps();
            $t->index(['type', 'person_id']);
            $t->index('person_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_cards');
        Schema::dropIfExists('id_card_batches');
        Schema::dropIfExists('id_card_designs');
    }
};
