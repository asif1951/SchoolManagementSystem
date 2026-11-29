<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts, section 1: the ledger. New tables only.
 *
 * `fiscal_years` and `accounts` hold just what the ledger needs; the Setup section adds their screens and default chart.
 * `ledger_locks` holds the periods that may no longer be written to (bank reconciliation will fill it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_years', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40)->unique();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->boolean('is_active')->default(false);
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['starts_on', 'ends_on']);
        });

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->string('code', 20)->unique();
            $t->string('name_en', 150);
            $t->string('name_bn', 150)->nullable();
            $t->string('type', 10);                                  // asset | liability | equity | income | expense
            $t->boolean('is_group')->default(false);                 // a heading: nothing is posted to it
            $t->boolean('is_active')->default(true);
            $t->string('system_key', 40)->nullable()->unique();      // the accounts automatic posting relies on
            $t->timestamps();
            $t->index(['type', 'code']);
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->string('voucher_no', 40)->nullable();                // given when posted, so posted numbers have no gaps
            $t->string('voucher_type', 12);
            $t->date('date');
            $t->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $t->string('narration', 500);
            $t->nullableMorphs('source');                            // the record this entry came from
            $t->string('posting_key', 80)->nullable()->unique();     // one live entry per business event
            $t->string('status', 10)->default('draft');              // draft | pending | approved | posted | reversed
            $t->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('posted_at')->nullable();
            // on a reversal: the entry it reverses (an entry can be reversed once)
            $t->foreignId('reversed_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['fiscal_year_id', 'voucher_type', 'voucher_no'], 'uniq_voucher_no');
            $t->index(['fiscal_year_id', 'status', 'date'], 'idx_journal_period');
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $t->decimal('debit', 15, 2)->default(0);
            $t->decimal('credit', 15, 2)->default(0);
            $t->foreignId('student_id')->nullable()->constrained('students')->restrictOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $t->string('narration', 255)->nullable();
            $t->timestamps();
            $t->index(['account_id', 'journal_entry_id'], 'idx_line_account');
            $t->index(['student_id', 'account_id'], 'idx_line_student');
            $t->index(['employee_id', 'account_id'], 'idx_line_employee');
        });

        // the database itself refuses a line that is not exactly one positive debit or one positive credit
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT chk_journal_line_side CHECK (debit >= 0 AND credit >= 0 AND (debit = 0) <> (credit = 0))');

        Schema::create('voucher_sequences', function (Blueprint $t) {
            $t->foreignId('fiscal_year_id')->constrained('fiscal_years')->restrictOnDelete();
            $t->string('voucher_type', 12);
            $t->unsignedInteger('last')->default(0);
            $t->primary(['fiscal_year_id', 'voucher_type']);
        });

        Schema::create('ledger_locks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('reason', 150);
            $t->nullableMorphs('source');
            $t->timestamps();
            $t->index(['account_id', 'starts_on', 'ends_on']);
        });

        Schema::create('account_settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->json('value');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['account_settings', 'ledger_locks', 'voucher_sequences', 'journal_lines', 'journal_entries', 'accounts', 'fiscal_years'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
