<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admission fees become an ordinary fee head of Accounts (one place for the amounts, one receipt system), and wrongly
 * raised dues can be cancelled through approval. The earlier admission tables are kept as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_heads', function (Blueprint $t) {
            $t->string('system_key', 20)->nullable()->unique()->after('id');
        });
        $this->admissionHead();

        Schema::create('fee_cancellations', function (Blueprint $t) {
            $t->id();
            $t->string('title', 190);                            // what was asked, in words
            $t->string('reason', 255);
            $t->unsignedInteger('dues');
            $t->decimal('amount', 14, 2);                        // net fees to be cancelled
            $t->string('status', 10)->default('pending');        // pending | approved | rejected
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('remarks', 255)->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
        });

        Schema::create('fee_cancellation_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fee_cancellation_id')->constrained('fee_cancellations')->restrictOnDelete();
            $t->foreignId('fee_due_id')->constrained('fee_dues')->restrictOnDelete();
            $t->boolean('cancelled')->default(false);            // false after approval: money had come in meanwhile
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->unique(['fee_cancellation_id', 'fee_due_id'], 'uniq_fee_cancel_item');
        });

        Schema::table('fee_dues', function (Blueprint $t) {
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('fee_cancellation_id')->nullable()->constrained('fee_cancellations')->restrictOnDelete();
        });
        $this->balance('IF(cancelled_at IS NULL, amount - waiver - paid - discount + late_frozen, 0)');
    }

    private function balance(string $formula): void
    {
        DB::statement('ALTER TABLE fee_dues DROP INDEX idx_fee_open, DROP COLUMN balance');
        DB::statement("ALTER TABLE fee_dues ADD COLUMN balance DECIMAL(12,2) AS ({$formula}) STORED, ADD INDEX idx_fee_open (balance, due_date)");
    }

    private function admissionHead(): void
    {
        $account = DB::table('accounts')->where('code', '4110')->where('is_group', false)->value('id')
            ?? DB::table('accounts')->where('type', 'income')->where('is_group', false)->orderBy('code')->value('id');
        $head = DB::table('fee_heads')->where('name_en', 'Admission Fee')->value('id')
            ?? DB::table('fee_heads')->where('account_id', $account)->orderBy('id')->value('id');

        if ($head) {
            DB::table('fee_heads')->where('id', $head)->update(['system_key' => 'admission', 'frequency' => 'one_time', 'is_active' => true]);
        } elseif ($account) {
            $head = DB::table('fee_heads')->insertGetId(['system_key' => 'admission', 'name_en' => 'Admission Fee', 'name_bn' => 'ভর্তি ফি', 'account_id' => $account,
                'frequency' => 'one_time', 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()]);
        }

        // the amounts set in the Student Module become the class amounts of the head
        if ($head && Schema::hasTable('admission_fees')) {
            foreach (DB::table('admission_fees')->get() as $f) {
                DB::table('fee_amounts')->insertOrIgnore(['academic_year' => $f->academic_year, 'fee_head_id' => $head, 'class_name' => mb_substr($f->class_name, 0, 50),
                    'amount' => $f->amount, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $this->balance('amount - waiver - paid - discount + late_frozen');

        Schema::table('fee_dues', function (Blueprint $t) {
            $t->dropConstrainedForeignId('fee_cancellation_id');
            $t->dropColumn('cancelled_at');
        });
        Schema::dropIfExists('fee_cancellation_items');
        Schema::dropIfExists('fee_cancellations');
        Schema::table('fee_heads', function (Blueprint $t) {
            $t->dropUnique(['system_key']);
            $t->dropColumn('system_key');
        });
    }
};
