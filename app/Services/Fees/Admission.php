<?php

namespace App\Services\Fees;

use Illuminate\Support\Facades\DB;

/**
 * The admission fee is the Accounts fee head with the key `admission`, charged once for each enrolment (session). What
 * was collected by the earlier Student Module receipts still counts as paid, and is never charged again.
 */
class Admission
{
    public const KEY = 'admission';

    public const PERIOD = 'adm';

    public static function head(): ?object
    {
        return DB::table('fee_heads')->where('system_key', self::KEY)->first();
    }

    public static function headId(): int
    {
        return (int) (self::head()?->id ?? 0);
    }

    /**
     * SQL giving a student's admission amount (own amount first, then the narrowest class amount), NULL when none is
     * set. For queries that have the `students` and `classes` tables joined.
     */
    public static function amountSql(): string
    {
        $head = self::headId();

        return "COALESCE((SELECT o.amount FROM fee_overrides o WHERE o.student_id = students.id AND o.fee_head_id = {$head}),
            (SELECT a.amount FROM fee_amounts a WHERE a.fee_head_id = {$head} AND a.academic_year = classes.academic_year AND a.class_name = classes.class_name
                AND a.section IN ('', COALESCE(classes.section, '')) AND a.study_group_id IN (0, COALESCE(students.study_group_id, 0)) AND a.shift_id IN (0, COALESCE(classes.shift_id, 0))
                ORDER BY (a.section <> '') * 4 + (a.study_group_id > 0) * 2 + (a.shift_id > 0) DESC LIMIT 1))";
    }

    /** the admission amount set for a student, in paisa */
    public static function amountOf(int $studentId): int
    {
        $row = DB::table('students')->join('classes', 'classes.id', '=', 'students.class_id')->where('students.id', $studentId)->selectRaw(self::amountSql() . ' AS amount')->first();

        return Money::paisa($row?->amount ?? 0);
    }

    /** paid by the earlier Student Module receipts (voided ones do not count), per student, in paisa */
    public static function earlierPaid(array $studentIds): array
    {
        return DB::table('admission_payments')->whereIn('student_id', $studentIds)->whereNull('voided_at')->groupBy('student_id')
            ->selectRaw('student_id, SUM(amount) AS paid')->pluck('paid', 'student_id')->map(fn ($v) => Money::paisa($v))->all();
    }

    /** the admission due of an enrolment, if one stands */
    public static function due(int $studentId): ?object
    {
        return DB::table('fee_dues')->where('student_id', $studentId)->where('fee_head_id', self::headId())->whereNull('cancelled_at')->first();
    }
}
