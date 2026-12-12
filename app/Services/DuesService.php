<?php

namespace App\Services;

use App\Models\Student;
use App\Services\Fees\Accounts;
use App\Services\Fees\Admission;
use App\Services\Fees\Money;

/**
 * What a student still owes, itemised so that staff can see why a transfer is held.
 *
 *   Admission   the admission fee set for the enrolment, while it has not been raised as a due
 *   Fees        every fee raised for the student, in any year, that is not yet paid (late fees already left owing
 *               included; a late fee not yet charged is worked out only when money is collected)
 */
class DuesService
{
    /** @return array{total: float, items: array<int,array{label:string, expected:float, paid:float, due:float}>} */
    public function for(Student $enrollment): array
    {
        $items = array_values(array_filter([$this->admission($enrollment), $this->fees($enrollment)], fn ($i) => $i['expected'] > 0 || $i['due'] > 0));

        return ['total' => round(array_sum(array_column($items, 'due')), 2), 'items' => $items];
    }

    /**
     * What the student owes in the fee module: every due raised for them and not yet paid, the same figure Fee Collection and
     * the Student Due List show. An admission fee that has been set but not raised as a due is not counted here.
     */
    public function raised(Student $enrollment): float
    {
        return round($this->fees($enrollment)['due'], 2);
    }

    public function admissionExpected(Student $enrollment): float
    {
        return Admission::amountOf($enrollment->id) / 100;
    }

    /** the admission fee of the enrolment while no due has been raised for it; once raised it is among the school fees */
    private function admission(Student $e): array
    {
        if (Admission::due($e->id)) {
            return ['label' => 'Admission fee', 'expected' => 0.0, 'paid' => 0.0, 'due' => 0.0];
        }

        $expected = $this->admissionExpected($e);
        $paid = (Admission::earlierPaid([$e->id])[$e->id] ?? 0) / 100;

        return ['label' => 'Admission fee', 'expected' => $expected, 'paid' => $paid, 'due' => round(max(0, $expected - $paid), 2)];
    }

    private function fees(Student $e): array
    {
        $r = \Illuminate\Support\Facades\DB::table('fee_dues')->where('profile_id', Accounts::profile($e))->whereNull('cancelled_at')
            ->selectRaw('COALESCE(SUM(amount - waiver - discount + late_frozen), 0) AS expected, COALESCE(SUM(balance), 0) AS due')->first();

        return ['label' => 'School fees', 'expected' => (float) $r->expected, 'paid' => round($r->expected - $r->due, 2), 'due' => (float) $r->due];
    }
}
