<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mark parts are offered as CQ, MCQ, Practical, Viva. "Written" is switched off (not deleted: marks may hang off it);
 * it can be switched on again under Result rules.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['CQ', 'MCQ', 'Practical', 'Viva'] as $i => $name) {
            DB::table('exam_component_types')->where('name', $name)->update(['sort_order' => $i + 1, 'is_active' => true]);
        }

        DB::table('exam_component_types')->where('name', 'Written')->update(['sort_order' => 5, 'is_active' => false]);
    }

    public function down(): void
    {
        DB::table('exam_component_types')->where('name', 'Written')->update(['sort_order' => 1, 'is_active' => true]);
    }
};
