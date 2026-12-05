<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('blood_group', 5)->nullable()->after('religion');
        });

        $this->addLineToSavedDesigns();
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('blood_group'));
    }

    /**
     * Teacher and staff designs that were saved before get a "Blood" line under their last detail line. A design is
     * touched only when it has no blood group yet, still has such a line and the place under it is free.
     */
    private function addLineToSavedDesigns(): void
    {
        foreach (DB::table('id_card_designs')->whereIn('type', ['teacher', 'staff'])->get(['id', 'layout']) as $design) {
            $layout = json_decode($design->layout, true);
            $elements = $layout['front']['elements'] ?? [];

            if (! $elements || str_contains($design->layout, '{blood_group}')) {
                continue;
            }

            $values = array_values(array_filter($elements, fn ($e) => ($e['type'] ?? '') === 'text'
                && preg_match('/^\{(id|department|phone|joining_date|dob)\}$/', (string) ($e['text'] ?? ''))));

            if (count($values) < 2) {
                continue;
            }

            usort($values, fn ($a, $b) => $b['y'] <=> $a['y']);
            [$last, $before] = $values;
            $step = $last['y'] - $before['y'];
            $label = collect($elements)->first(fn ($e) => ($e['type'] ?? '') === 'text' && $e['x'] < $last['x'] && abs($e['y'] - $last['y']) < 4);

            if (! $label || $step < $last['h'] || $step > 80) {
                continue;
            }

            $top = $last['y'] + $step;
            $bottom = $top + $last['h'];
            $left = $label['x'];
            $right = $last['x'] + $last['w'];
            // anything already there (a photo, a QR code, the footer) keeps its place
            $taken = collect($elements)->contains(fn ($e) => empty($e['hidden']) && $e['y'] < $bottom - 2 && $e['y'] + $e['h'] > $top + 2
                && $e['x'] < $right - 2 && $e['x'] + $e['w'] > $left + 2 && ($e['h'] < 400));

            if ($taken) {
                continue;
            }

            $layout['front']['elements'][] = ['id' => 'bloodlabel', 'y' => $top, 'text' => 'Blood', 'needs' => 'blood_group'] + $label;
            $layout['front']['elements'][] = ['id' => 'bloodvalue', 'y' => $top, 'text' => '{blood_group}', 'needs' => ''] + $last;

            DB::table('id_card_designs')->where('id', $design->id)->update(['layout' => json_encode($layout)]);
        }
    }
};
