<?php

namespace App\Services\Fees;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What a student is charged for a head: their own amount when set, otherwise the narrowest class amount. */
class Amounts
{
    /** @return Collection<int,object> the amounts of a class (by name) in a session */
    public function ofClass(object $class): Collection
    {
        return DB::table('fee_amounts')->where('academic_year', (string) $class->academic_year)->where('class_name', $class->class_name)->get()
            ->filter(fn ($a) => ($a->section === '' || $a->section === (string) $class->section) && (! $a->shift_id || (int) $a->shift_id === (int) $class->shift_id));
    }

    /** the class amount of one head for a student's group, in paisa; null when the head is not set for them */
    public function match(Collection $amounts, int $head, ?int $group): ?int
    {
        $best = $amounts->filter(fn ($a) => (int) $a->fee_head_id === $head && (! $a->study_group_id || (int) $a->study_group_id === (int) $group))
            // section counts most, then group, then shift
            ->sortByDesc(fn ($a) => ($a->section !== '' ? 4 : 0) + ($a->study_group_id ? 2 : 0) + ($a->shift_id ? 1 : 0))->first();

        return $best ? Money::paisa($best->amount) : null;
    }

    /** the monthly charge of a student, used to limit advance payments */
    public function monthly(object $student, object $class): int
    {
        $heads = DB::table('fee_heads')->where('frequency', 'monthly')->where('is_active', true)->pluck('id');
        $amounts = $this->ofClass($class);
        $own = DB::table('fee_overrides')->where('student_id', $student->id)->pluck('amount', 'fee_head_id');

        return $heads->sum(fn ($h) => isset($own[$h]) ? Money::paisa($own[$h]) : (int) $this->match($amounts, (int) $h, $student->study_group_id));
    }
}
