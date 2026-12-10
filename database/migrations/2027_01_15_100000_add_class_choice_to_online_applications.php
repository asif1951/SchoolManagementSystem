<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The online admission form asks what the office form asks: the exact class (so medium, shift and section), a roll and a reason. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_applications', function (Blueprint $table) {
            $table->foreignId('class_id')->nullable()->after('class_name')->constrained('classes')->nullOnDelete();
            $table->string('roll_number', 50)->nullable()->after('class_id');
            $table->string('change_reason', 500)->nullable()->after('roll_number');
        });
    }

    public function down(): void
    {
        Schema::table('online_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_id');
            $table->dropColumn(['roll_number', 'change_reason']);
        });
    }
};
