<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts, section 3: student fees. New tables only. The tables of the earlier fee screens (fee_structures,
 * fee_payments, fee_payment_logs, student_fee_policies) are left as they are, with whatever they hold.
 */
return new class extends Migration
{
    private const ROLES = [
        'accountant' => ['fees.view', 'fees.view_dues', 'fees.collect', 'fees.discount', 'fees.manage_structures', 'fees.reverse', 'fees.reports', 'fees.waive_late'],
        'finance_head' => ['fees.approve', 'fees.waive_late'],
        'head_teacher' => ['fees.view', 'fees.view_dues', 'fees.reports', 'fees.approve'],
    ];

    public function up(): void
    {
        Schema::create('fee_heads', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 100)->unique();
            $t->string('name_bn', 100)->nullable();
            $t->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $t->string('frequency', 10);                         // monthly | one_time | yearly | per_exam | custom
            $t->boolean('refundable')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);  // also the priority when a payment is split by head
            $t->timestamps();
        });

        // the amount of a head for a class in a session; the narrowest matching row wins
        Schema::create('fee_amounts', function (Blueprint $t) {
            $t->id();
            $t->string('academic_year', 10);
            $t->foreignId('fee_head_id')->constrained('fee_heads')->restrictOnDelete();
            $t->string('class_name', 50);
            $t->string('section', 50)->default('');              // '' = every section
            $t->unsignedBigInteger('study_group_id')->default(0); // 0 = every group
            $t->unsignedBigInteger('shift_id')->default(0);       // 0 = every shift
            $t->decimal('amount', 12, 2);
            $t->timestamps();
            $t->unique(['academic_year', 'fee_head_id', 'class_name', 'section', 'study_group_id', 'shift_id'], 'uniq_fee_amount');
        });

        // one student's own amount for a head (a route's transport fee, or 0 to leave the student out)
        Schema::create('fee_overrides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->foreignId('fee_head_id')->constrained('fee_heads')->restrictOnDelete();
            $t->decimal('amount', 12, 2);
            $t->string('note', 150)->nullable();
            $t->timestamps();
            $t->unique(['student_id', 'fee_head_id']);
        });

        // fee rules for one class, one head or both, replacing whole groups of the school-wide rules
        Schema::create('fee_rule_overrides', function (Blueprint $t) {
            $t->id();
            $t->string('class_name', 50)->default('');
            $t->unsignedBigInteger('fee_head_id')->default(0);
            $t->json('rules');
            $t->timestamps();
            $t->unique(['class_name', 'fee_head_id']);
        });

        Schema::create('waiver_types', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('fee_waivers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('profile_id');                // the person, so it follows them into the next class
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->foreignId('fee_head_id')->constrained('fee_heads')->restrictOnDelete();
            $t->foreignId('waiver_type_id')->constrained('waiver_types')->restrictOnDelete();
            $t->string('mode', 8);                               // percent | fixed
            $t->decimal('value', 12, 2);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('reason', 255);
            $t->string('status', 10)->default('pending');        // pending | approved | rejected | ended
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('remarks', 255)->nullable();
            $t->timestamps();
            $t->index(['profile_id', 'status']);
            $t->index(['status', 'id']);
        });

        // what a student was charged: one row per head per period
        Schema::create('fee_dues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->unsignedBigInteger('profile_id');
            $t->foreignId('fee_head_id')->constrained('fee_heads')->restrictOnDelete();
            $t->unsignedBigInteger('class_id');
            $t->string('academic_year', 10);
            $t->string('period_key', 40);
            $t->string('period_label', 80);
            $t->date('period_start');
            $t->date('due_date');
            $t->decimal('amount', 12, 2);
            $t->decimal('waiver', 12, 2)->default(0);
            $t->decimal('paid', 12, 2)->default(0);              // money and advance applied to the fee itself
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('late_paid', 12, 2)->default(0);
            $t->decimal('late_waived', 12, 2)->default(0);
            $t->decimal('late_frozen', 12, 2)->default(0);       // late fee still owed after the fee itself was cleared
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['student_id', 'fee_head_id', 'period_key'], 'uniq_fee_due');
            $t->index(['profile_id', 'period_start']);
            $t->index(['class_id', 'academic_year']);
        });
        DB::statement('ALTER TABLE fee_dues ADD COLUMN balance DECIMAL(12,2) AS (amount - waiver - paid - discount + late_frozen) STORED, ADD INDEX idx_fee_open (balance, due_date)');
        DB::statement('ALTER TABLE fee_dues ADD CONSTRAINT chk_fee_due CHECK (amount >= 0 AND waiver >= 0 AND paid >= 0 AND discount >= 0 AND late_frozen >= 0 AND waiver + paid + discount <= amount)');

        Schema::create('fee_receipts', function (Blueprint $t) {
            $t->id();
            $t->string('receipt_no', 40)->unique();
            $t->string('token', 40)->unique();                   // the form that made it: a second submit is refused
            $t->string('verify_code', 32)->unique();
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->unsignedBigInteger('profile_id');
            $t->date('date');
            $t->decimal('fee_paid', 12, 2)->default(0);
            $t->decimal('late_paid', 12, 2)->default(0);
            $t->decimal('late_waived', 12, 2)->default(0);
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('advance_in', 12, 2)->default(0);
            $t->decimal('total', 12, 2);                         // money received
            $t->decimal('tendered', 12, 2);
            $t->decimal('change_given', 12, 2)->default(0);
            $t->string('discount_reason', 255)->nullable();
            $t->string('waive_reason', 255)->nullable();
            $t->string('note', 255)->nullable();
            $t->json('snapshot');                                // the student and balances as they were, for reprints
            $t->string('status', 10)->default('posted');         // posted | cancelled
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('collected_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('printed_at')->nullable();
            $t->unsignedSmallInteger('reprints')->default(0);
            $t->timestamps();
            $t->index(['profile_id', 'id']);
            $t->index(['date', 'collected_by']);
        });

        Schema::create('fee_receipt_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fee_receipt_id')->constrained('fee_receipts')->restrictOnDelete();
            $t->foreignId('fee_due_id')->nullable()->constrained('fee_dues')->restrictOnDelete();
            $t->string('kind', 8);                               // fee | advance
            $t->string('label', 150);
            $t->string('period_label', 80)->nullable();
            $t->decimal('paid', 12, 2)->default(0);
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('late_paid', 12, 2)->default(0);
            $t->decimal('late_waived', 12, 2)->default(0);
            $t->decimal('frozen_before', 12, 2)->default(0);     // restored if the receipt is cancelled
        });

        Schema::create('fee_receipt_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fee_receipt_id')->constrained('fee_receipts')->restrictOnDelete();
            $t->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $t->unsignedBigInteger('account_id');                // where the money went at the time
            $t->decimal('amount', 12, 2);                        // kept, after change
            $t->string('reference', 80)->nullable();
        });

        // advance money in and out, per person
        Schema::create('fee_advances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('profile_id');
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->decimal('amount', 12, 2);                        // + received, − used or refunded
            $t->string('kind', 10);                              // received | used | refunded | cancelled
            $t->unsignedBigInteger('fee_receipt_id')->nullable();
            $t->unsignedBigInteger('fee_due_id')->nullable();
            $t->date('date');
            $t->timestamps();
            $t->index('profile_id');
        });

        // cancellations and refunds waiting for, or given, approval
        Schema::create('fee_requests', function (Blueprint $t) {
            $t->id();
            $t->string('type', 8);                               // cancel | refund
            $t->unsignedBigInteger('profile_id');
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->foreignId('fee_receipt_id')->nullable()->constrained('fee_receipts')->restrictOnDelete();
            $t->foreignId('fee_receipt_item_id')->nullable()->constrained('fee_receipt_items')->restrictOnDelete();
            $t->decimal('amount', 12, 2);
            $t->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->restrictOnDelete();
            $t->string('reference', 80)->nullable();
            $t->string('reason', 255);
            $t->string('status', 10)->default('pending');        // pending | approved | rejected
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('remarks', 255)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->timestamps();
            $t->index(['status', 'id']);
        });

        $now = now();
        foreach (['Poor Fund', 'Merit', 'Sibling', 'Staff Child', 'Freedom Fighter Quota', 'Custom'] as $name) {
            DB::table('waiver_types')->insert(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->heads();
        $this->roles(true);
    }

    /** the usual heads, linked to the default chart; the school sets the amounts */
    private function heads(): void
    {
        $now = now();

        foreach ([['Tuition Fee', 'বেতন', '4100', 'monthly'], ['Admission Fee', 'ভর্তি ফি', '4110', 'one_time'], ['Examination Fee', 'পরীক্ষা ফি', '4120', 'per_exam'],
            ['Transport Fee', 'পরিবহন ফি', '4130', 'monthly'], ['Session Fee', 'সেশন ফি', '4140', 'yearly']] as $i => [$en, $bn, $code, $frequency]) {
            if ($account = DB::table('accounts')->where('code', $code)->where('is_group', false)->value('id')) {
                DB::table('fee_heads')->insert(['name_en' => $en, 'name_bn' => $bn, 'account_id' => $account, 'frequency' => $frequency, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    private function roles(bool $add): void
    {
        foreach (self::ROLES as $slug => $abilities) {
            if ($role = DB::table('roles')->where('slug', $slug)->first()) {
                $have = json_decode($role->abilities, true) ?: [];
                $new = $add ? array_values(array_unique([...$have, ...$abilities])) : array_values(array_diff($have, ['fees.approve', 'fees.waive_late']));
                DB::table('roles')->where('id', $role->id)->update(['abilities' => json_encode($new), 'updated_at' => now()]);
            }
        }

        Cache::forget(\App\Models\Role::CACHE_KEY);
    }

    public function down(): void
    {
        $this->roles(false);

        foreach (['fee_requests', 'fee_advances', 'fee_receipt_payments', 'fee_receipt_items', 'fee_receipts', 'fee_dues', 'fee_waivers', 'waiver_types',
            'fee_rule_overrides', 'fee_overrides', 'fee_amounts', 'fee_heads'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
