<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A page of the website can be written as text, carry a file, or both. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_documents', function (Blueprint $t) {
            $t->text('body')->nullable()->after('title');
            $t->string('file')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('website_documents', function (Blueprint $t) {
            $t->dropColumn('body');
        });
    }
};
