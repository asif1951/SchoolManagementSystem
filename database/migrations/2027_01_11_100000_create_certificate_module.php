<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Certificate Management.
 *
 *  cert_types       what kinds of certificate the school gives, with the usual wording
 *  cert_templates   saved designs
 *  cert_batches     one run of issuing; it keeps its own copy of the design
 *  cert_issues      one certificate given to one person, with its number and delivery state
 *  cert_deliveries  every change of the delivery state
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cert_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('code', 6)->unique();                 // the start of every number: TST-2026-00001
            $table->string('audience', 10);                      // student | teacher | staff | other
            $table->string('title', 150);                        // printed as the heading
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['audience', 'name'], 'idx_cert_types_audience');
        });

        Schema::create('cert_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('type_id')->nullable()->constrained('cert_types')->cascadeOnDelete();   // none: for every type
            $table->string('name', 100);
            $table->json('layout');
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type_id', 'name'], 'idx_cert_templates_type');
        });

        Schema::create('cert_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('type_id')->constrained('cert_types')->restrictOnDelete();
            $table->string('template_name', 100);
            $table->json('layout');
            $table->date('issue_date');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('cert_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('cert_batches')->restrictOnDelete();
            $table->foreignId('type_id')->constrained('cert_types')->restrictOnDelete();
            $table->string('number', 30)->unique();
            $table->string('audience', 10);
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('person_name', 150);
            $table->string('person_code', 40)->default('');
            $table->string('person_detail', 200)->default('');
            $table->json('data');
            $table->date('issue_date');
            $table->char('token', 40)->unique();                 // the address of the online copy
            $table->boolean('link_enabled')->default(true);
            $table->string('delivery_status', 10)->default('pending');   // pending | ready | delivered
            $table->string('delivery_method', 10)->nullable();
            $table->string('delivered_to', 150)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->unsignedInteger('print_count')->default(0);
            $table->timestamp('last_printed_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['type_id', 'issue_date'], 'idx_cert_issues_type');
            $table->index(['delivery_status', 'id'], 'idx_cert_issues_delivery');
            $table->index('issue_date', 'idx_cert_issues_date');
            $table->index(['audience', 'person_id'], 'idx_cert_issues_person');
        });

        Schema::create('cert_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('cert_issues')->cascadeOnDelete();
            $table->string('status', 10);
            $table->string('method', 10)->nullable();
            $table->string('recipient', 150)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        $this->usualTypes();
    }

    public function down(): void
    {
        foreach (['cert_deliveries', 'cert_issues', 'cert_batches', 'cert_templates', 'cert_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** the kinds most schools give; each can be changed, switched off or deleted (while unused) */
    private function usualTypes(): void
    {
        $child = '{name}, {son_daughter} of {father} and {mother}';
        $types = [
            ['Student Certificate', 'STC', 'student', 'Student Certificate', "This is to certify that {$child}, is a student of {class_section}, roll {roll}, in the session {session} at {school_name}. {His_Her} student ID is {id}."],
            ['Testimonial', 'TST', 'student', 'Testimonial', "This is to certify that {$child}, was a student of {class_section}, roll {roll}, session {session}. To the best of my knowledge {he_she} bears a good moral character and did not take part in any activity against the discipline of the institution.\nI wish {him_her} every success in life."],
            ['Character Certificate', 'CHC', 'student', 'Character Certificate', "This is to certify that {$child}, of {class_section}, roll {roll}, is known to me. {He_She} is well behaved and of good moral character."],
            ['Transfer Certificate', 'TRC', 'student', 'Transfer Certificate', "This is to certify that {$child}, was a student of {class_section}, roll {roll}, session {session}. {He_She} is leaving this institution, and we have no objection to {his_her} admission elsewhere."],
            ['Appreciation Certificate', 'APC', 'student', 'Certificate of Appreciation', "This certificate is proudly presented to {name} of {class_section} in recognition of {note}."],
            ['Teacher Certificate', 'TEC', 'teacher', 'Teacher Certificate', "This is to certify that {name} has been serving {school_name} as {designation} since {joining_date}. We appreciate {his_her} dedication to teaching."],
            ['Experience Certificate', 'EXP', 'staff', 'Experience Certificate', "This is to certify that {name} has worked at {school_name} as {designation} since {joining_date}. During this time {he_she} performed {his_her} duties sincerely.\nWe wish {him_her} a bright future."],
            ['Achievement Certificate', 'ACH', 'other', 'Certificate of Achievement', "This certificate is proudly awarded to {name} for {note}."],
        ];

        $now = now();

        DB::table('cert_types')->insert(array_map(fn ($t) => [
            'name' => $t[0], 'code' => $t[1], 'audience' => $t[2], 'title' => $t[3], 'body' => $t[4], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $types));
    }
};
