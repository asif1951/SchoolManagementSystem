<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Library: two separate libraries over one book catalogue.
 *
 *  school   free books given to students (receive, distribute, return, damaged, lost)
 *  business a small bookshop (purchase, sale, returns, dues, income, expenses, profit)
 *
 * lib_stocks keeps one quantity per book per library; lib_movements is the ledger behind it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lib_terms', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 12);                           // category | type | income | expense | method
            $t->string('name', 100);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['kind', 'name']);
        });

        Schema::create('lib_books', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('title', 200);
            $t->string('author', 150)->nullable();
            $t->string('publisher', 150)->nullable();
            $t->string('isbn', 30)->nullable()->index();
            $t->string('edition', 30)->nullable();
            $t->foreignId('category_id')->nullable()->constrained('lib_terms')->nullOnDelete();
            $t->foreignId('type_id')->nullable()->constrained('lib_terms')->nullOnDelete();
            $t->string('class_name', 60)->nullable()->index();
            $t->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $t->foreignId('study_group_id')->nullable()->constrained('study_groups')->nullOnDelete();
            $t->decimal('purchase_price', 12, 2)->default(0);
            $t->decimal('sale_price', 12, 2)->default(0);
            $t->unsignedInteger('low_stock')->default(5);
            $t->boolean('in_school')->default(true);
            $t->boolean('in_business')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index('title');
        });

        Schema::create('lib_stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('book_id')->constrained('lib_books')->cascadeOnDelete();
            $t->string('scope', 8);                           // school | business
            $t->integer('qty')->default(0);
            $t->unique(['book_id', 'scope']);
        });

        Schema::create('lib_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('book_id')->constrained('lib_books')->cascadeOnDelete();
            $t->string('scope', 8);
            $t->string('kind', 20);                           // receive distribute return damaged lost purchase purchase_return sale sale_return transfer_in transfer_out adjust
            $t->integer('change');                            // signed; 0 for a book already out of the stock
            $t->integer('balance');
            $t->string('ref', 40)->nullable();                // the number of the record behind it
            $t->string('note', 200)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['scope', 'kind', 'created_at']);
            $t->index(['book_id', 'scope']);
        });

        Schema::create('lib_receives', function (Blueprint $t) {
            $t->id();
            $t->string('no', 30)->nullable()->unique();
            $t->foreignId('book_id')->constrained('lib_books')->restrictOnDelete();
            $t->unsignedInteger('qty');
            $t->string('source', 12);                         // government | donation | purchase | other
            $t->string('from_name', 150)->nullable();
            $t->date('received_on');
            $t->string('note', 200)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('received_on');
        });

        Schema::create('lib_distributions', function (Blueprint $t) {
            $t->id();
            $t->string('no', 30)->nullable()->unique();
            $t->foreignId('book_id')->constrained('lib_books')->restrictOnDelete();
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $t->string('session', 10);
            $t->unsignedInteger('qty')->default(1);
            $t->date('given_on');
            $t->string('status', 10)->default('issued');      // issued | returned | damaged | lost
            $t->date('closed_on')->nullable();
            $t->string('note', 200)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'given_on']);
            $t->index(['session', 'class_id']);
            $t->index(['student_id', 'book_id']);
        });

        Schema::create('lib_parties', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);                           // supplier | customer
            $t->string('name', 150);
            $t->string('party_type', 12)->nullable();         // customers: student | teacher | guardian | other
            $t->string('phone', 30)->nullable();
            $t->string('email', 120)->nullable();
            $t->string('address', 250)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['kind', 'name']);
        });

        Schema::create('lib_trades', function (Blueprint $t) {
            $t->id();
            $t->string('no', 30)->nullable()->unique();
            $t->string('kind', 10);                           // purchase | sale
            $t->foreignId('party_id')->nullable()->constrained('lib_parties')->nullOnDelete();
            $t->date('trade_date');
            $t->decimal('subtotal', 14, 2);
            $t->decimal('discount', 14, 2)->default(0);
            $t->decimal('total', 14, 2);
            $t->decimal('paid', 14, 2)->default(0);
            $t->decimal('returned', 14, 2)->default(0);       // value taken back by returns
            $t->string('note', 250)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['kind', 'trade_date']);
            $t->index(['kind', 'party_id']);
        });

        Schema::create('lib_trade_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trade_id')->constrained('lib_trades')->cascadeOnDelete();
            $t->foreignId('book_id')->constrained('lib_books')->restrictOnDelete();
            $t->unsignedInteger('qty');
            $t->unsignedInteger('returned_qty')->default(0);
            $t->decimal('price', 12, 2);
            $t->decimal('cost', 12, 2)->default(0);           // what the book cost when sold
            $t->decimal('amount', 14, 2);
        });

        Schema::create('lib_returns', function (Blueprint $t) {
            $t->id();
            $t->string('no', 30)->nullable()->unique();
            $t->foreignId('trade_id')->constrained('lib_trades')->restrictOnDelete();
            $t->string('kind', 10);                           // purchase | sale
            $t->date('return_date');
            $t->decimal('total', 14, 2);
            $t->decimal('refunded', 14, 2)->default(0);
            $t->string('note', 250)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['kind', 'return_date']);
        });

        Schema::create('lib_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('return_id')->constrained('lib_returns')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('lib_trade_items')->restrictOnDelete();
            $t->unsignedInteger('qty');
            $t->decimal('amount', 14, 2);
        });

        // every movement of money of the business
        Schema::create('lib_payments', function (Blueprint $t) {
            $t->id();
            $t->string('no', 30)->nullable()->unique();
            $t->string('kind', 12);                           // sale | purchase | refund_in | refund_out | income | expense
            $t->string('direction', 3);                       // in | out
            $t->decimal('amount', 14, 2);
            $t->date('paid_on');
            $t->foreignId('method_id')->nullable()->constrained('lib_terms')->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained('lib_parties')->nullOnDelete();
            $t->foreignId('trade_id')->nullable()->constrained('lib_trades')->nullOnDelete();
            $t->foreignId('term_id')->nullable()->constrained('lib_terms')->nullOnDelete();   // income / expense head
            $t->string('note', 250)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['kind', 'paid_on']);
            $t->index('paid_on');
        });

        Schema::create('lib_transfers', function (Blueprint $t) {
            $t->id();
            $t->string('no', 30)->nullable()->unique();
            $t->foreignId('book_id')->constrained('lib_books')->restrictOnDelete();
            $t->string('from_scope', 8);
            $t->string('to_scope', 8);
            $t->unsignedInteger('qty');
            $t->string('status', 10)->default('pending');     // pending | approved | rejected
            $t->string('note', 200)->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index('status');
        });

        $now = now();
        foreach ([['method', 'Cash'], ['method', 'Bank'], ['method', 'bKash'], ['category', 'Textbook'], ['category', 'Guide'], ['category', 'Stationery'], ['type', 'New'], ['type', 'Used'], ['income', 'Other income'], ['expense', 'Transport'], ['expense', 'Salary'], ['expense', 'Rent']] as [$k, $n]) {
            DB::table('lib_terms')->insert(['kind' => $k, 'name' => $n, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (['lib_transfers', 'lib_payments', 'lib_return_items', 'lib_returns', 'lib_trade_items', 'lib_trades', 'lib_parties', 'lib_distributions', 'lib_receives', 'lib_movements', 'lib_stocks', 'lib_books', 'lib_terms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
