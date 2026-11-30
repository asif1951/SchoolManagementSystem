<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Advances and loans now need approval before they are paid, and can be repaid in cash or by bank as well as from
 * salary. `approval_steps` is the start of the Accounts approval workflow.
 */
return new class extends Migration
{
    public function up(): void
    {
        // who approved or rejected a document, step by step
        Schema::create('approval_steps', function (Blueprint $t) {
            $t->id();
            $t->morphs('subject');
            $t->string('step', 10);                                  // head | president
            $t->string('decision', 10);                              // approved | rejected
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->string('approver', 200);                             // the name as it stood; for the President, from the committee
            $t->string('remarks', 255)->nullable();
            $t->timestamp('created_at');
        });

        Schema::table('staff_loans', function (Blueprint $t) {
            $t->boolean('needs_president')->default(false);
            $t->date('approved_on')->nullable();                     // the day it was paid and posted
        });
        // those already made were paid and posted when entered
        DB::table('staff_loans')->where('status', 'active')->update(['status' => 'approved', 'approved_on' => DB::raw('date')]);

        // money returned in cash or by bank, with its receipt
        Schema::create('staff_loan_receipts', function (Blueprint $t) {
            $t->id();
            $t->string('receipt_no', 40)->unique();
            $t->foreignId('staff_loan_id')->constrained('staff_loans')->restrictOnDelete();
            $t->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $t->string('reference', 80)->nullable();
            $t->decimal('amount', 12, 2);
            $t->decimal('balance_after', 12, 2);
            $t->date('date');
            $t->string('token', 40)->unique();
            $t->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->timestamp('reversed_at')->nullable();
            $t->string('reverse_reason', 255)->nullable();
            $t->timestamps();
        });

        DB::statement('ALTER TABLE staff_loan_repayments MODIFY salary_item_id BIGINT UNSIGNED NULL');
        Schema::table('staff_loan_repayments', function (Blueprint $t) {
            $t->foreignId('staff_loan_receipt_id')->nullable()->constrained('staff_loan_receipts')->restrictOnDelete();
        });

        $this->president(true);
    }

    private function president(bool $add): void
    {
        if ($role = DB::table('roles')->where('slug', 'committee_president')->first()) {
            $have = json_decode($role->abilities, true) ?: [];
            $new = $add ? array_values(array_unique([...$have, 'accounts.president_approve'])) : array_values(array_diff($have, ['accounts.president_approve']));
            DB::table('roles')->where('id', $role->id)->update(['abilities' => json_encode($new), 'updated_at' => now()]);
        }

        Cache::forget(\App\Models\Role::CACHE_KEY);
    }

    public function down(): void
    {
        $this->president(false);
        Schema::table('staff_loan_repayments', fn (Blueprint $t) => $t->dropConstrainedForeignId('staff_loan_receipt_id'));
        Schema::dropIfExists('staff_loan_receipts');
        DB::table('staff_loans')->where('status', 'approved')->update(['status' => 'active']);
        Schema::table('staff_loans', fn (Blueprint $t) => $t->dropColumn(['needs_president', 'approved_on']));
        Schema::dropIfExists('approval_steps');
    }
};
