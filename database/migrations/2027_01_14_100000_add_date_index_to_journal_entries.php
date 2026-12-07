<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Income & Expense page reads the journal by date across fiscal years. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', fn (Blueprint $t) => $t->index('date', 'idx_journal_date'));
    }

    public function down(): void
    {
        Schema::table('journal_entries', fn (Blueprint $t) => $t->dropIndex('idx_journal_date'));
    }
};
