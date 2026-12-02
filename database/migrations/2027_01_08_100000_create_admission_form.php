<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The admission form: one form for a new admission, an update of a student's details and a re-admission,
 * filled at the office (saved at once) or online from the public landing page (an application the office approves).
 *
 *   admission_form_settings  which fields the form shows and which are required, its title and the online switch
 *   online_applications      + kind (new | update | readmit), the fields the form has that the table did not
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_form_settings', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('title_bn', 150)->nullable();
            $table->text('intro')->nullable();                           // shown on the landing page and printed under the title
            $table->json('fields');                                      // field => {show: bool, required: bool}
            $table->boolean('online_enabled')->default(true);
            $table->json('online_kinds');                                // which of new / update / readmit can be sent online
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('online_applications', function (Blueprint $table) {
            $table->string('kind', 10)->default('new')->after('application_no');
            $table->string('blood_group', 5)->nullable()->after('religion');
            $table->text('permanent_address')->nullable()->after('present_address');
            $table->index(['kind', 'status'], 'idx_app_kind');
        });

        // an update of details is for no class
        DB::statement('ALTER TABLE online_applications MODIFY class_name VARCHAR(100) NULL');
    }

    public function down(): void
    {
        DB::table('online_applications')->whereNull('class_name')->update(['class_name' => '']);
        DB::statement('ALTER TABLE online_applications MODIFY class_name VARCHAR(100) NOT NULL');

        Schema::table('online_applications', function (Blueprint $table) {
            $table->dropIndex('idx_app_kind');
            $table->dropColumn(['kind', 'blood_group', 'permanent_address']);
        });

        Schema::dropIfExists('admission_form_settings');
    }
};
