<?php

namespace App\Services\Fees;

use App\Models\User;
use App\Services\Accounts\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Automatic entry of the monthly fees: from the chosen day of each month, the month's dues of the chosen classes are
 * raised through the Generator, so students already charged are skipped and running it again does no harm. Off until
 * someone who manages fees switches it on; the ledger entries are made in that person's name.
 */
class AutoGeneration
{
    private const KEY = 'fee_auto';

    private const DEFAULTS = ['enabled' => false, 'day' => 1, 'due_day' => 10, 'classes' => [], 'by' => null];

    public function __construct(private Generator $generator)
    {
    }

    /** @return array{enabled:bool, day:int, due_day:int, classes:array<int,string>, by:?int}  classes: names, empty = all */
    public function settings(): array
    {
        return array_replace(self::DEFAULTS, Settings::get(self::KEY) ?? []);
    }

    public function save(array $d, User $by): void
    {
        Settings::put(self::KEY, ['enabled' => (bool) $d['enabled'], 'day' => (int) $d['day'], 'due_day' => (int) $d['due_day'],
            'classes' => array_values($d['classes'] ?? []), 'by' => $by->id]);
    }

    /** @return array{at:string, month:string, dues:int, students:int, amount:string, error:?string}|null */
    public function last(): ?array
    {
        return Settings::get('fee_auto_last');
    }

    /** raise this month's monthly fees if it is time; null when switched off or before the chosen day */
    public function run(): ?array
    {
        $s = $this->settings();
        $now = now('Asia/Dhaka');

        if (! $s['enabled'] || $now->day < $s['day']) {
            return null;
        }

        $month = $now->format('Y-m');
        $session = $now->format('Y');
        $out = ['at' => $now->format('d M Y, h:i A'), 'month' => $now->format('F Y'), 'dues' => 0, 'students' => 0, 'amount' => '0.00', 'error' => null];

        $by = User::find($s['by']);
        $heads = DB::table('fee_heads')->where('frequency', 'monthly')->where('is_active', true)->pluck('id')->all();
        $classes = DB::table('classes')->where('academic_year', $session)->where('status', 'active')
            ->when($s['classes'], fn ($q) => $q->whereIn('class_name', $s['classes']))->pluck('id')->all();

        if (! $by || ! $by->canDo('fees.manage_structures')) {
            $out['error'] = 'The person who switched this on may no longer manage fees. Save the settings again.';
        } elseif (! $heads || ! $classes) {
            $out['error'] = ! $heads ? 'There is no active monthly fee head.' : "There is no active class of {$session} among the chosen ones.";
        } else {
            try {
                // never due before the day it is raised
                $due = $month . '-' . str_pad((string) max($s['due_day'], $now->day), 2, '0', STR_PAD_LEFT);
                $r = $this->generator->run($session, $classes, $heads, $this->generator->period($session, ['frequency' => 'monthly', 'month' => $month]), $due, $by);
                $out = array_replace($out, ['dues' => $r['dues'], 'students' => $r['students'], 'amount' => $r['amount']]);
            } catch (ValidationException $e) {
                $out['error'] = collect($e->errors())->flatten()->first();
            }
        }

        Settings::put('fee_auto_last', $out);

        return $out;
    }
}
