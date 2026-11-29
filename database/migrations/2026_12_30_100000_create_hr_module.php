<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The HR module: teachers and staff, their trainings, and the school's committees. Only new tables. */
return new class extends Migration
{
    public function up(): void
    {
        // every list the school may change: designations, training organizers, committee types, positions, categories
        Schema::create('hr_options', function (Blueprint $t) {
            $t->id();
            $t->string('group', 30);
            $t->string('name', 120);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('term_months')->nullable();     // committee types
            $t->unsignedSmallInteger('remind_days')->nullable();     // committee types
            $t->boolean('is_single')->default(false);                // positions only one member may hold
            $t->boolean('links_teacher')->default(false);            // member categories filled from teacher records
            $t->timestamps();
            $t->unique(['group', 'name']);
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->char('uid', 10)->unique();
            $t->string('kind', 10);                                  // teacher | staff
            $t->string('name_en', 150);
            $t->string('name_bn', 150)->nullable();
            $t->string('father_name', 150)->nullable();
            $t->string('mother_name', 150)->nullable();
            $t->date('date_of_birth')->nullable();
            $t->string('gender', 10);
            $t->string('religion', 40)->nullable();
            $t->string('nid', 17)->nullable()->unique();
            $t->string('phone', 20);
            $t->string('email', 150)->nullable();
            $t->string('present_address', 500)->nullable();
            $t->string('permanent_address', 500)->nullable();
            $t->string('photo')->nullable();
            $t->foreignId('designation_id')->constrained('hr_options')->restrictOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained('subjects')->restrictOnDelete();
            $t->date('joining_date');
            $t->json('education')->nullable();
            $t->string('mpo_index', 30)->nullable()->unique();
            $t->string('pay_grade', 30)->nullable();
            $t->decimal('basic_salary', 10, 2)->nullable();
            $t->decimal('mpo_amount', 10, 2)->nullable();
            $t->decimal('school_allowance', 10, 2)->nullable();
            $t->string('bank_name', 100)->nullable();
            $t->string('bank_branch', 100)->nullable();
            $t->string('bank_account_name', 150)->nullable();
            $t->string('bank_account_no', 40)->nullable();
            $t->string('signature')->nullable();                     // private disk
            $t->string('status', 12)->default('active');             // active | retired | transferred | resigned
            $t->date('left_on')->nullable();
            $t->string('leaving_reason', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['kind', 'status', 'name_en']);
        });

        Schema::create('employee_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->string('title', 150);
            $t->string('path');
            $t->string('file_name', 200);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('hr_trainings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->string('participant_type', 10);                      // teacher | staff
            $t->string('name', 150);
            $t->string('organizer', 120);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('duration', 60);
            $t->string('venue', 200)->nullable();
            $t->string('certificate')->nullable();                   // private disk
            $t->string('certificate_name', 200)->nullable();
            $t->boolean('is_master_trainer')->default(false);
            $t->timestamps();
            $t->index(['participant_type', 'name']);
        });

        Schema::create('committees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('type_id')->constrained('hr_options')->restrictOnDelete();
            $t->date('formed_on');
            $t->date('term_starts_on');
            $t->date('term_ends_on');
            $t->string('memo_no', 150)->nullable();                  // approval memo / board approval reference
            $t->string('approval_document')->nullable();
            $t->string('approval_document_name', 200)->nullable();
            $t->string('status', 10)->default('active');             // active | expired | dissolved
            $t->date('dissolved_on')->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamps();
            $t->index(['status', 'term_ends_on']);
        });

        Schema::create('committee_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('committee_id')->constrained('committees')->cascadeOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $t->string('name', 150);
            $t->string('photo')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('nid', 17)->nullable();
            $t->string('address', 500)->nullable();
            $t->foreignId('position_id')->constrained('hr_options')->restrictOnDelete();
            $t->foreignId('category_id')->constrained('hr_options')->restrictOnDelete();
            $t->date('left_on')->nullable();
            $t->timestamps();
        });

        Schema::create('committee_meetings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('committee_id')->constrained('committees')->cascadeOnDelete();
            $t->date('held_on');
            $t->text('agenda');
            $t->text('minutes')->nullable();
            $t->text('resolutions')->nullable();
            $t->string('document')->nullable();
            $t->string('document_name', 200)->nullable();
            $t->timestamps();
            $t->index(['committee_id', 'held_on']);
        });

        Schema::create('committee_attendance', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meeting_id')->constrained('committee_meetings')->cascadeOnDelete();
            $t->foreignId('member_id')->constrained('committee_members')->restrictOnDelete();
            $t->boolean('present');
            $t->unique(['meeting_id', 'member_id']);
        });

        $this->defaults();
    }

    /** starting lists; the school changes them under HR → HR Setup */
    private function defaults(): void
    {
        $now = now();
        $add = function (string $group, array $names, array $extra = []) use ($now) {
            foreach (array_values($names) as $i => $name) {
                DB::table('hr_options')->insert(['group' => $group, 'name' => $name, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now] + ($extra[$name] ?? []));
            }
        };

        $add('teacher_designation', ['Head Teacher', 'Assistant Head Teacher', 'Senior Teacher', 'Assistant Teacher', 'Lecturer']);
        $add('staff_designation', ['Office Assistant', 'Accountant', 'Librarian', 'Lab Assistant', 'Computer Operator', 'Guard']);
        $add('organizer', ['NCTB', 'NAEM', 'DSHE']);
        $add('committee_type', ['Managing Committee', 'Governing Body', 'Ad-hoc Committee'], [
            'Managing Committee' => ['term_months' => 24, 'remind_days' => 90],
            'Governing Body' => ['term_months' => 24, 'remind_days' => 90],
            'Ad-hoc Committee' => ['term_months' => 6, 'remind_days' => 45],
        ]);
        $add('position', ['President', 'Member Secretary', 'Member'], ['President' => ['is_single' => true], 'Member Secretary' => ['is_single' => true]]);
        $add('member_category', ['Guardian representative', 'Female guardian representative', 'Teacher representative', 'Donor member', 'Founder member', 'Nominated member', 'Head of institution'], [
            'Teacher representative' => ['links_teacher' => true], 'Head of institution' => ['links_teacher' => true],
        ]);
    }

    public function down(): void
    {
        foreach (['committee_attendance', 'committee_meetings', 'committee_members', 'committees', 'hr_trainings', 'employee_documents', 'employees', 'hr_options'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
