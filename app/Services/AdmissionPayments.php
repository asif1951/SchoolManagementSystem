<?php

namespace App\Services;

use App\Models\AdmissionPayment;
use App\Models\AuditLog;
use App\Models\Fees\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\Fees\Admission;
use App\Services\Fees\Collection;
use App\Services\Fees\Generator;
use App\Services\Fees\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admission fees in the Student Module. The money is taken by the Accounts fee collection under the "Admission Fee"
 * head, with its money receipt and ledger entry; a wrong receipt is cancelled there. Receipts made here before that
 * (admission_payments) still count as paid and can still be voided. This class also gives the summary: expected,
 * collected and due, by session, class, date and method.
 */
class AdmissionPayments
{
    public function __construct(private Generator $generator, private Collection $collection)
    {
    }

    /** raise the admission due if it is not yet raised, and collect (part of) it @throws ValidationException */
    public function record(Student $enrollment, float $amount, int $method, ?string $reference, ?string $note, User $by, ?string $token = null): Receipt
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'The amount must be more than zero.']);
        }

        if ($enrollment->status === 'transferred') {
            throw ValidationException::withMessages(['student' => 'This student has been transferred out.']);
        }

        try {
            // one transaction: a refused payment leaves no due behind either
            return DB::transaction(function () use ($enrollment, $amount, $method, $reference, $note, $by, $token) {
                $student = Student::query()->lockForUpdate()->findOrFail($enrollment->id);
                Admission::due($student->id) || $this->generator->admission($student, $by);

                $due = Admission::due($student->id) ?? Money::fail('amount', Admission::amountOf($student->id) > 0
                    ? 'The admission fee of this student is already paid.' : 'No admission fee is set for this class. Set it first.');
                $left = Money::paisa($due->balance);
                $left > 0 || Money::fail('amount', 'The admission fee of this student is already paid.');
                Money::paisa($amount) <= $left || Money::fail('amount', 'This is more than is due (' . number_format($left / 100, 2) . ').');

                return $this->collection->collect($student, ['dues' => [$due->id], 'amount' => Money::taka(Money::paisa($amount))],
                    [['method' => $method, 'amount' => Money::taka(Money::paisa($amount)), 'reference' => $reference]], $token ?? (string) Str::uuid(), $by, confirmed: true, note: $note);
            }, 3);
        } catch (ValidationException $e) {
            // the collection's own messages, under the fields of this form
            $errors = $e->errors();
            $errors = array_filter(['amount' => $errors['amount'] ?? $errors['collect'] ?? $errors['ledger'] ?? null, 'method' => $errors['payments'] ?? $errors['method'] ?? null, 'student' => $errors['student'] ?? null]) ?: $errors;

            throw ValidationException::withMessages($errors);
        }
    }

    /** A receipt made here before Accounts took over: a wrong one is voided, keeps its number and stops counting. */
    public function void(AdmissionPayment $payment, User $by, string $reason): AdmissionPayment
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give the reason for voiding this receipt.']);
        }

        if ($payment->voided_at) {
            throw ValidationException::withMessages(['reason' => 'This receipt is already void.']);
        }

        $payment->update(['voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => $reason]);
        AuditLog::record($payment, 'voided', ['receipt' => $payment->receipt_no, 'reason' => $reason], $by->id);

        return $payment;
    }

    /** Set what admission costs for each class of a session ("" or 0 removes it): the class amounts of the fee head. */
    public function setFees(string $session, array $amounts, ?User $by = null): void
    {
        $head = Admission::headId() ?: Money::fail('fees', 'The Admission Fee head is missing in Accounts.');

        DB::transaction(function () use ($session, $amounts, $head, $by) {
            $changes = [];

            foreach ($amounts as $className => $amount) {
                $row = ['academic_year' => $session, 'fee_head_id' => $head, 'class_name' => (string) $className, 'section' => '', 'study_group_id' => 0, 'shift_id' => 0];
                $old = DB::table('fee_amounts')->where($row)->value('amount');
                $new = (float) $amount > 0 ? number_format((float) $amount, 2, '.', '') : null;

                if ($old === $new) {
                    continue;
                }

                $changes[$className] = ['old' => $old, 'new' => $new];
                $new === null ? DB::table('fee_amounts')->where($row)->delete() : DB::table('fee_amounts')->updateOrInsert($row, ['amount' => $new, 'updated_at' => now()]);
            }

            $changes && AuditLog::create(['user_id' => $by?->id, 'event' => 'fee.amounts_saved', 'auditable_type' => 'fee_amounts', 'auditable_id' => 0, 'label' => "Admission fees {$session}",
                'changes' => $changes, 'ip' => request()?->ip(), 'created_at' => now()]);
        });
    }

    /** @return array<string,float> the class amounts of a session, as set */
    public function fees(string $session): array
    {
        return DB::table('fee_amounts')->where('fee_head_id', Admission::headId())->where('academic_year', $session)->where('section', '')->where('study_group_id', 0)->where('shift_id', 0)
            ->pluck('amount', 'class_name')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * Expected, collected and due for a session.
     *
     *   expected   the admission fee of every student (everyone live in the session, except those transferred out): the
     *              raised due after waiver and discount, or the amount set while none is raised
     *   collected  money dated within [from, to] (all of it when no dates are given), optionally of one method
     *   due        expected less everything received up to the end date (or today)
     *
     * @return array{expected:float, collected:float, due:float, by_method:array, by_class:array, with_dues:array}
     */
    public function summary(string $session, ?string $className = null, ?string $from = null, ?string $to = null, ?string $method = null): array
    {
        $until = $to ? Carbon::parse($to)->toDateString() : now('Asia/Dhaka')->toDateString();

        // one pass in the database: fee and paid-so-far per student, then totals by class — never a PHP loop over students
        $base = $this->duesBase($session, $className, $until);
        [$fee, $paid] = [$this->feeSql(), $this->paidSql()];

        $perClass = (clone $base)->selectRaw("classes.class_name as cls, COUNT(*) as n, SUM({$fee}) as expected,
                SUM(GREATEST({$fee} - {$paid}, 0)) as due, SUM({$fee} - {$paid} > 0.004) as owing")
            ->groupBy('classes.class_name')->get();

        $withDues = (clone $base)->whereRaw("{$fee} - {$paid} > 0.004")
            ->select('students.id', 'students.roll_number', 'students.student_name', 'students.student_id as code', 'student_profiles.guardian_mobile', 'classes.class_name as cls_name',
                'classes.section as cls_section', DB::raw("{$fee} as fee"), DB::raw("{$paid} as paid"))
            ->orderByRaw("{$fee} - {$paid} DESC")->orderBy('students.id')->limit(self::SCREEN_ROWS)->get()
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->student_name, 'code' => $s->code, 'class' => trim($s->cls_name . ' ' . $s->cls_section), 'roll' => $s->roll_number,
                              'mobile' => $s->guardian_mobile, 'fee' => (float) $s->fee, 'paid' => (float) $s->paid, 'due' => round(max(0, (float) $s->fee - (float) $s->paid), 2)])->all();

        $money = $this->collected($session, $className, $from, $to);
        $byMethod = DB::query()->fromSub($money, 'm')->when($method, fn ($q) => $q->where('m.method', $method))->selectRaw('m.method, COUNT(*) as n, SUM(m.amount) as total')->groupBy('m.method')->get()
            ->mapWithKeys(fn ($r) => [$r->method => ['count' => (int) $r->n, 'total' => (float) $r->total]])->all();
        $collectedByClass = DB::query()->fromSub($money, 'm')->when($method, fn ($q) => $q->where('m.method', $method))->selectRaw('m.cls, SUM(m.amount) as total')->groupBy('m.cls')->pluck('total', 'cls');

        $byClass = $perClass->map(fn ($c) => ['class' => $c->cls, 'students' => (int) $c->n, 'expected' => round((float) $c->expected, 2),
                                             'collected' => round((float) ($collectedByClass[$c->cls] ?? 0), 2), 'due' => round((float) $c->due, 2)])
            ->sort(fn ($a, $b) => \App\Models\SchoolClass::compareNames($a['class'], $b['class']))->values()->all();

        return [
            'expected' => round((float) $perClass->sum('expected'), 2), 'collected' => round(array_sum(array_column($byMethod, 'total')), 2), 'due' => round((float) $perClass->sum('due'), 2),
            'by_method' => $byMethod, 'by_class' => $byClass,
            'with_dues' => $withDues, 'with_dues_count' => (int) $perClass->sum('owing'), 'with_dues_shown' => count($withDues),
        ];
    }

    /** the most students with dues shown on the screen (the full list is the export) */
    public const SCREEN_ROWS = 200;

    /**
     * The students of a session with what they owe, every one, in a stable order, a page at a time: the source of
     * the dues export. Memory stays flat however many students there are.
     *
     * @return \Generator<int,array<int,mixed>>
     */
    public function duesRows(string $session, ?string $className = null, ?string $to = null, int $page = 5000): \Generator
    {
        $until = $to ? Carbon::parse($to)->toDateString() : now('Asia/Dhaka')->toDateString();
        [$fee, $paid] = [$this->feeSql(), $this->paidSql()];
        $last = 0;

        yield ['Student code', 'Name', 'Class', 'Roll', 'Guardian mobile', 'Fee', 'Paid', 'Due'];

        do {
            $rows = $this->duesBase($session, $className, $until)->where('students.id', '>', $last)
                ->whereRaw("{$fee} - {$paid} > 0.004")
                ->select('students.id', 'students.roll_number', 'students.student_name', 'students.student_id as code', 'student_profiles.guardian_mobile', 'classes.class_name as cls_name',
                    'classes.section as cls_section', DB::raw("{$fee} as fee"), DB::raw("{$paid} as paid"))
                ->orderBy('students.id')->limit($page)->get();

            foreach ($rows as $s) {
                yield [$s->code, $s->student_name, trim($s->cls_name . ' ' . $s->cls_section), $s->roll_number, $s->guardian_mobile, (float) $s->fee, (float) $s->paid, round(max(0, (float) $s->fee - (float) $s->paid), 2)];
            }

            $last = $rows->last()->id ?? $last;
        } while ($rows->count() === $page);
    }

    /** what the student is expected to pay: the raised due (plus what was paid before it), else the amount set */
    private function feeSql(): string
    {
        return 'COALESCE(d.amount - d.waiver - d.discount + COALESCE(old.total, 0), ' . Admission::amountSql() . ', 0)';
    }

    /** received up to the date: earlier receipts, fee receipts, and advance money used when the due was raised */
    private function paidSql(): string
    {
        return '(COALESCE(old.paid, 0) + COALESCE(new.paid, 0) + COALESCE(d.paid - COALESCE(new.total, 0), 0))';
    }

    /** students of the session (not transferred out) with their admission due and what has come in */
    private function duesBase(string $session, ?string $className, string $until)
    {
        $head = Admission::headId();
        $end = Carbon::parse($until, 'Asia/Dhaka')->endOfDay()->timezone(config('app.timezone'));
        $old = DB::table('admission_payments')->whereNull('voided_at')->where('academic_year', $session)
            ->selectRaw('student_id, SUM(amount) as total, SUM(CASE WHEN paid_at <= ? THEN amount ELSE 0 END) as paid', [$end])->groupBy('student_id');
        $new = DB::table('fee_receipt_items as i')->join('fee_receipts as r', 'r.id', '=', 'i.fee_receipt_id')->join('fee_dues as x', 'x.id', '=', 'i.fee_due_id')
            ->where('r.status', 'posted')->where('x.fee_head_id', $head)->where('x.academic_year', $session)
            ->selectRaw('x.id as due_id, SUM(i.paid) as total, SUM(CASE WHEN r.date <= ? THEN i.paid ELSE 0 END) as paid', [$until])->groupBy('x.id');

        return Student::query()
            ->join('classes', 'classes.id', '=', 'students.class_id')
            ->join('student_profiles', 'student_profiles.id', '=', 'students.profile_id')
            ->leftJoin('fee_dues as d', fn ($j) => $j->on('d.student_id', '=', 'students.id')->where('d.fee_head_id', $head)->whereNull('d.cancelled_at'))
            ->leftJoinSub($old, 'old', 'old.student_id', '=', 'students.id')
            ->leftJoinSub($new, 'new', 'new.due_id', '=', 'd.id')
            ->where('students.academic_year', (int) $session)
            ->where('students.status', '!=', 'transferred')
            ->when($className, fn ($q) => $q->where('classes.class_name', $className));
    }

    /**
     * Admission money that came in, one row per receipt, from both receipt systems. A fee receipt paid by more than one
     * method is listed as a split payment.
     */
    private function collected(string $session, ?string $className, ?string $from, ?string $to)
    {
        $students = fn ($q) => $q->join('students', 'students.id', '=', 'p.student_id')->join('classes', 'classes.id', '=', 'students.class_id')
            ->where('students.academic_year', (int) $session)->whereNull('students.deleted_at')->where('students.status', '!=', 'transferred')
            ->when($className, fn ($w) => $w->where('classes.class_name', $className));
        $day = 'DATE(DATE_ADD(p.paid_at, INTERVAL 6 HOUR))';                   // stored in UTC; the school's day is Dhaka's

        $old = $students(DB::table('admission_payments as p'))->whereNull('p.voided_at')->where('p.academic_year', $session)
            ->when($from, fn ($q) => $q->whereRaw("{$day} >= ?", [$from]))->when($to, fn ($q) => $q->whereRaw("{$day} <= ?", [$to]))
            ->selectRaw("CASE p.method WHEN 'bkash' THEN 'bKash' WHEN 'nagad' THEN 'Nagad' WHEN 'bank' THEN 'Bank' ELSE 'Cash' END as method, p.amount as amount, classes.class_name as cls");

        $method = "(SELECT CASE WHEN COUNT(DISTINCT pm.id) = 1 THEN MIN(pm.name) ELSE 'Split payment' END FROM fee_receipt_payments rp JOIN payment_methods pm ON pm.id = rp.payment_method_id WHERE rp.fee_receipt_id = p.id)";
        $new = $students(DB::table('fee_receipts as p'))->join('fee_receipt_items as i', 'i.fee_receipt_id', '=', 'p.id')->join('fee_dues as x', 'x.id', '=', 'i.fee_due_id')
            ->where('p.status', 'posted')->where('x.fee_head_id', Admission::headId())->where('x.academic_year', $session)->where('i.paid', '>', 0)
            ->when($from, fn ($q) => $q->where('p.date', '>=', $from))->when($to, fn ($q) => $q->where('p.date', '<=', $to))
            ->selectRaw("COALESCE({$method}, 'Cash') as method, i.paid as amount, classes.class_name as cls");

        return $old->unionAll($new);
    }
}
