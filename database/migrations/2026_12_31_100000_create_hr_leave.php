<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Leave management of teachers and staff (students' leave stays in the attendance module). */
return new class extends Migration
{
    private const ABILITIES = ['hr.leave', 'hr.leave_approve'];

    public function up(): void
    {
        // the designation that is the head of the school, and the committee position that approves the head's leave
        Schema::table('hr_options', fn (Blueprint $t) => $t->boolean('is_head')->default(false));
        DB::table('hr_options')->where('group', 'teacher_designation')->where('name', 'Head Teacher')->update(['is_head' => true]);
        DB::table('hr_options')->where('group', 'position')->where('name', 'President')->update(['is_head' => true]);

        Schema::create('leave_types', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 100)->unique();
            $t->string('name_bn', 100)->nullable();
            $t->string('applies_to', 10)->default('both');          // teacher | staff | both
            $t->decimal('days_per_year', 5, 1)->nullable();          // empty = no limit
            $t->string('gender', 10)->nullable();                    // empty = everyone
            $t->boolean('is_paid')->default(true);
            $t->boolean('needs_document')->default(false);
            $t->boolean('carry_forward')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('employee_leaves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->boolean('half_day')->default(false);
            $t->decimal('days', 5, 1);
            $t->string('reason', 1000);
            $t->string('document')->nullable();                      // private disk
            $t->string('document_name', 200)->nullable();
            $t->foreignId('substitute_id')->nullable()->constrained('employees')->restrictOnDelete();
            $t->string('status', 10)->default('pending');            // pending | approved | rejected | cancelled
            $t->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('source', 10)->default('office');             // office | dashboard
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('approver', 200)->nullable();                 // who approved: the head, or the committee President by name
            $t->string('remarks', 500)->nullable();
            $t->timestamps();
            $t->index(['status', 'starts_on']);
            $t->index(['employee_id', 'starts_on']);
        });

        // the working days a leave takes, one row each: year splits, monthly reports and "on leave today" read these
        Schema::create('employee_leave_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('leave_id')->constrained('employee_leaves')->cascadeOnDelete();
            $t->date('date');
            $t->decimal('days', 2, 1);
            $t->unique(['leave_id', 'date']);
            $t->index('date');
        });

        Schema::create('leave_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained('leave_types')->cascadeOnDelete();
            $t->unsignedSmallInteger('year');
            $t->decimal('entitled', 5, 1)->nullable();               // used and carried forward are worked out, never stored
            $t->timestamps();
            $t->unique(['employee_id', 'leave_type_id', 'year'], 'uniq_leave_balance');
        });

        $this->defaults();
        $this->headTeacherRole(true);
    }

    /** starting types; the school changes every value under HR → Leave Management → Leave Types */
    private function defaults(): void
    {
        $now = now();

        foreach ([
            ['Casual Leave', 'নৈমিত্তিক ছুটি', 20, null, true, false, false],
            ['Earned Leave', 'অর্জিত ছুটি', 15, null, true, false, true],
            ['Medical Leave', 'চিকিৎসা ছুটি', 15, null, true, true, false],
            ['Maternity Leave', 'মাতৃত্বকালীন ছুটি', 180, 'Female', true, true, false],
            ['Leave Without Pay', 'বিনা বেতনে ছুটি', null, null, false, false, false],
            ['Study Leave', 'শিক্ষা ছুটি', null, null, true, true, false],
            ['Special Leave', 'বিশেষ ছুটি', null, null, true, false, false],
        ] as $i => [$en, $bn, $days, $gender, $paid, $doc, $carry]) {
            DB::table('leave_types')->insert(['name_en' => $en, 'name_bn' => $bn, 'days_per_year' => $days, 'gender' => $gender, 'is_paid' => $paid, 'needs_document' => $doc,
                'carry_forward' => $carry, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** the existing Head Teacher role records and approves leave */
    private function headTeacherRole(bool $add): void
    {
        $role = DB::table('roles')->where('slug', 'head_teacher')->first();

        if ($role) {
            $have = json_decode($role->abilities, true) ?: [];
            $abilities = $add ? array_values(array_unique([...$have, ...self::ABILITIES])) : array_values(array_diff($have, self::ABILITIES));
            DB::table('roles')->where('id', $role->id)->update(['abilities' => json_encode($abilities), 'updated_at' => now()]);
            \Illuminate\Support\Facades\Cache::forget(\App\Models\Role::CACHE_KEY);
        }
    }

    public function down(): void
    {
        $this->headTeacherRole(false);

        foreach (['leave_balances', 'employee_leave_days', 'employee_leaves', 'leave_types'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('hr_options', fn (Blueprint $t) => $t->dropColumn('is_head'));
    }
};
