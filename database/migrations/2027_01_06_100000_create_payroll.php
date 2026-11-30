<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Accounts, section 4: payroll. New tables only. */
return new class extends Migration
{
    private const ROLES = [
        'accountant' => ['payroll.view', 'payroll.manage'],
        'finance_head' => ['payroll.view', 'payroll.manage', 'payroll.approve'],
        'head_teacher' => ['payroll.view', 'payroll.approve'],
        'committee_president' => ['payroll.view'],
    ];

    public function up(): void
    {
        // allowances and deductions; basic salary is part of every structure
        Schema::create('salary_heads', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 100)->unique();
            $t->string('name_bn', 100)->nullable();
            $t->string('type', 10);                                  // allowance | deduction
            $t->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('salary_structures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->unique()->constrained('employees')->restrictOnDelete();
            $t->decimal('basic', 12, 2);                             // paid by the school
            $t->decimal('mpo_amount', 12, 2)->default(0);            // paid by the government: shown, never paid or posted here
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('salary_structure_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('salary_structure_id')->constrained('salary_structures')->cascadeOnDelete();
            $t->foreignId('salary_head_id')->constrained('salary_heads')->restrictOnDelete();
            $t->decimal('amount', 12, 2);
            $t->unique(['salary_structure_id', 'salary_head_id'], 'uniq_structure_head');
        });

        Schema::create('salary_sheets', function (Blueprint $t) {
            $t->id();
            $t->char('month', 7);                                    // 2026-11
            $t->string('title', 150);
            $t->string('status', 10)->default('draft');              // draft | pending | approved | rejected | cancelled | reversed
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('remarks', 255)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->timestamps();
            $t->index(['month', 'status']);
        });

        Schema::create('salary_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('salary_sheet_id')->constrained('salary_sheets')->restrictOnDelete();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->char('held_month', 7)->nullable();                   // set while the sheet stands: a person is paid once a month
            $t->decimal('basic', 12, 2);
            $t->decimal('allowances', 12, 2)->default(0);
            $t->decimal('unpaid_days', 5, 1)->default(0);
            $t->decimal('leave_deduction', 12, 2)->default(0);
            $t->decimal('deductions', 12, 2)->default(0);
            $t->decimal('advance_deduction', 12, 2)->default(0);
            $t->decimal('net', 12, 2);
            $t->decimal('paid', 12, 2)->default(0);
            $t->decimal('mpo_amount', 12, 2)->default(0);
            $t->json('detail');                                      // the heads and installments as they were
            $t->timestamps();
            $t->unique(['employee_id', 'held_month'], 'uniq_salary_month');
        });
        DB::statement('ALTER TABLE salary_items ADD CONSTRAINT chk_salary_item CHECK (net >= 0 AND paid >= 0 AND paid <= net)');

        Schema::create('salary_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('salary_sheet_id')->constrained('salary_sheets')->restrictOnDelete();
            $t->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $t->string('reference', 80)->nullable();
            $t->string('token', 40)->unique();                       // a second submit of the same form is refused
            $t->date('date');
            $t->decimal('total', 14, 2);
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('paid_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('reversed_at')->nullable();
            $t->string('reverse_reason', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('salary_payment_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('salary_payment_id')->constrained('salary_payments')->restrictOnDelete();
            $t->foreignId('salary_item_id')->constrained('salary_items')->restrictOnDelete();
            $t->decimal('amount', 12, 2);
        });

        // advances and loans to teachers and staff, repaid from salary
        Schema::create('staff_loans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->string('type', 8);                                   // advance | loan
            $t->decimal('amount', 12, 2);
            $t->decimal('installment', 12, 2);
            $t->char('starts_month', 7);
            $t->date('date');
            $t->string('reason', 255);
            $t->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $t->string('reference', 80)->nullable();
            $t->string('token', 40)->unique();
            $t->string('status', 10)->default('active');             // active | cancelled
            $t->string('cancel_reason', 255)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'status']);
        });

        // money taken back from salary (negative when the sheet is reversed)
        Schema::create('staff_loan_repayments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_loan_id')->constrained('staff_loans')->restrictOnDelete();
            $t->foreignId('salary_item_id')->constrained('salary_items')->restrictOnDelete();
            $t->decimal('amount', 12, 2);
            $t->date('date');
            $t->timestamps();
        });

        $this->heads();
        $this->roles(true);
    }

    private function heads(): void
    {
        $expense = DB::table('accounts')->where('system_key', 'salary_expense')->value('id');
        $payable = DB::table('accounts')->where('system_key', 'deductions_payable')->value('id');

        if (! $expense || ! $payable) {
            return;
        }

        foreach ([['House Rent Allowance', 'বাড়ি ভাড়া ভাতা', 'allowance'], ['Medical Allowance', 'চিকিৎসা ভাতা', 'allowance'], ['Transport Allowance', 'যাতায়াত ভাতা', 'allowance'],
            ['Provident Fund', 'ভবিষ্য তহবিল', 'deduction'], ['Income Tax', 'আয়কর', 'deduction'], ['Welfare Fund', 'কল্যাণ তহবিল', 'deduction']] as $i => [$en, $bn, $type]) {
            DB::table('salary_heads')->insert(['name_en' => $en, 'name_bn' => $bn, 'type' => $type, 'account_id' => $type === 'allowance' ? $expense : $payable,
                'sort_order' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function roles(bool $add): void
    {
        foreach (self::ROLES as $slug => $abilities) {
            if ($role = DB::table('roles')->where('slug', $slug)->first()) {
                $have = json_decode($role->abilities, true) ?: [];
                $new = $add ? array_values(array_unique([...$have, ...$abilities])) : array_values(array_diff($have, $abilities));
                DB::table('roles')->where('id', $role->id)->update(['abilities' => json_encode($new), 'updated_at' => now()]);
            }
        }

        Cache::forget(\App\Models\Role::CACHE_KEY);
    }

    public function down(): void
    {
        $this->roles(false);

        foreach (['staff_loan_repayments', 'staff_loans', 'salary_payment_items', 'salary_payments', 'salary_items', 'salary_sheets', 'salary_structure_lines', 'salary_structures', 'salary_heads'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
