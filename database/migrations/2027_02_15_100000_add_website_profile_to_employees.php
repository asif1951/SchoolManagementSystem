<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->string('experience', 500)->nullable();
            $t->string('whatsapp', 20)->nullable();
            // which private details the website profile shows; null = as before (contact only, if switched on)
            $t->json('website_fields')->nullable();
        });

        // until now the website offered WhatsApp on every published mobile: that stays so
        DB::table('employees')->where('website_contact', true)->update(['whatsapp' => DB::raw('phone')]);
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['experience', 'whatsapp', 'website_fields']));
    }
};
