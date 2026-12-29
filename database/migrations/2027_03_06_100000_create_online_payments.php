<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fees paid on the website. A row is written before the visitor leaves for the gateway, so money can never arrive that
 * nobody knows about; the receipt is made from it once the gateway itself confirms the payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payments', function (Blueprint $t) {
            $t->id();
            $t->char('token', 40)->unique();                     // the address of the payment's own page
            $t->string('tran_id', 30)->unique();                 // what the gateway knows it by
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->unsignedBigInteger('profile_id');
            $t->json('dues');                                    // the chosen dues
            $t->decimal('amount', 12, 2);
            $t->date('late_on');                                 // the late fee is that of the day the payment was begun
            $t->boolean('sandbox')->default(false);              // a test: never makes a receipt
            $t->string('status', 12)->default('started');        // started | checking | paid | attention | failed | cancelled | expired | refunded
            $t->string('problem', 255)->nullable();
            $t->string('gateway_url', 1000)->nullable();
            $t->decimal('received', 12, 2)->nullable();          // as the gateway confirmed it
            $t->decimal('charge', 12, 2)->nullable();            // what the gateway keeps
            $t->string('bank_tran_id', 80)->nullable();
            $t->string('card_type', 60)->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->foreignId('fee_receipt_id')->nullable()->unique()->constrained('fee_receipts')->restrictOnDelete();
            $t->timestamp('next_check_at')->nullable()->index();  // when the gateway is asked (again); empty: nothing left to ask
            $t->unsignedSmallInteger('checks')->default(0);
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['profile_id', 'id']);
            $t->index(['status', 'id']);
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
    }
};
