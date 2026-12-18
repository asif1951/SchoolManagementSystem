<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The books the school chooses to list on the public website's Library page. */
    public function up(): void
    {
        Schema::table('lib_books', function (Blueprint $t) {
            $t->boolean('is_public')->default(false)->after('is_active');
            $t->index(['is_public', 'is_active', 'title'], 'lib_books_public_idx');
        });
    }

    public function down(): void
    {
        Schema::table('lib_books', function (Blueprint $t) {
            $t->dropIndex('lib_books_public_idx');
            $t->dropColumn('is_public');
        });
    }
};
