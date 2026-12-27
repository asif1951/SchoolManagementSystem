<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The letters table now holds every document of the website's Information menu; `kind` says which page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('recognition_letters', 'website_documents');

        Schema::table('website_documents', function (Blueprint $t) {
            $t->string('kind', 40)->default('teaching-permission')->after('id');
            $t->index(['kind', 'published', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::table('website_documents', function (Blueprint $t) {
            $t->dropIndex(['kind', 'published', 'issued_on']);
            $t->dropColumn('kind');
        });

        Schema::rename('website_documents', 'recognition_letters');
    }
};
