<?php

namespace App\Services\Fees;

use App\Models\AuditLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\Posting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Raising dues for a period, class by class: students already charged for a head and period are skipped, approved
 * waivers and advance money are applied, and the ledger records receivable (and waiver) against fee income.
 */
class Generator
{
    private const PER_ENTRY = 350;

    public function __construct(private Amounts $amounts, private Rules $rules, private Posting $posting)
    {
    }

    /**
     * @param  array{frequency:string, month?:string, exam_id?:int, label?:string}  $d
     * @return array{key:string, label:string, start:string}
     */
    public function period(string $session, array $d): array
    {
        return match ($d['frequency']) {
            'monthly' => ['key' => "m:{$d['month']}", 'label' => CarbonImmutable::parse("{$d['month']}-01")->format('F Y'), 'start' => "{$d['month']}-01"],
            'yearly' => ['key' => 'y', 'label' => "Session {$session}", 'start' => ''],
            'one_time' => ['key' => 'o', 'label' => 'One time', 'start' => ''],
            'per_exam' => ['key' => "x:{$d['exam_id']}", 'label' => (string) DB::table('exams')->where('id', $d['exam_id'])->where('academic_year', $session)->value('name'), 'start' => ''],
            default => ['key' => 'c:' . substr(md5(mb_strtolower(trim($d['label']))), 0, 20), 'label' => trim($d['label']), 'start' => ''],
        };
    }

    /**
     * What generating would charge (nothing is written), or, with $by, the generation itself.
     *
     * @param  array<int,int>  $classIds
     * @param  array<int,int>  $headIds
     * @return array{classes:array<int,array<string,mixed>>, students:int, dues:int, amount:string, waiver:string, advance:string}
     */
    public function run(string $session, array $classIds, array $headIds, array $period, string $dueDate, ?User $by = null, ?array $studentIds = null): array
    {
        $period['label'] !== '' || Money::fail('period', 'Choose the period.');
        $heads = DB::table('fee_heads')->whereIn('id', $headIds)->where('is_active', true)->orderBy('sort_order')->get();
        $heads->isNotEmpty() || Money::fail('heads', 'Choose at least one fee head.');
        $classes = SchoolClass::query()->where('academic_year', $session)->whereIn('id', $classIds)->orderBy('class_name')->orderBy('section')->get();
        $classes->isNotEmpty() || Money::fail('classes', 'Choose at least one class.');

        $out = [];
        $total = ['students' => 0, 'dues' => 0, 'amount' => 0, 'waiver' => 0, 'advance' => 0];

        foreach ($classes as $class) {
            // one transaction per class: a failure leaves finished classes done and this one untouched
            $r = DB::transaction(fn () => $this->forClass($class, $heads, $period, $dueDate, $by, $studentIds), 3);
            $out[] = ['class' => trim($class->class_name . ' ' . $class->section)] + $r;

            foreach ($total as $k => $v) {
                $total[$k] = $v + $r[$k];
            }
        }

        $money = fn (array $r) => array_replace($r, array_map(fn ($v) => Money::taka($v), array_intersect_key($r, array_flip(['amount', 'waiver', 'advance']))));

        return ['classes' => array_map($money, $out)] + $money($total);
    }

    /** raise one enrolment's admission fee, due today; nothing happens when none is set or it is already charged */
    public function admission(Student $student, User $by): void
    {
        $class = $student->schoolClass ?? Money::fail('student', 'The student has no class.');
        $today = now('Asia/Dhaka')->toDateString();

        $this->run((string) $class->academic_year, [$class->id], [Admission::headId()], ['key' => Admission::PERIOD, 'label' => "Admission {$class->academic_year}", 'start' => ''],
            $today, $by, [$student->id]);
    }

    private function forClass(SchoolClass $class, $heads, array $period, string $dueDate, ?User $by, ?array $only): array
    {
        // two people generating the same class wait for each other
        $by && SchoolClass::whereKey($class->id)->lockForUpdate()->first();

        // asked for particular students (an admission at the counter), their status does not matter
        $students = Student::query()->where('class_id', $class->id)->when($only !== null, fn ($q) => $q->whereIn('id', $only), fn ($q) => $q->where('status', 'active'))
            ->get(['id', 'profile_id', 'study_group_id']);
        $result = ['students' => 0, 'dues' => 0, 'amount' => 0, 'waiver' => 0, 'advance' => 0, 'skipped' => 0];

        if ($students->isEmpty()) {
            return $result;
        }

        $start = $period['start'] ?: $dueDate;
        $profiles = $students->map(fn ($s) => $s->profile_id ?: $s->id);
        // a one-time fee is charged once in a person's whole stay, whatever the class
        $existing = DB::table('fee_dues')->where('period_key', $period['key'])->whereIn('fee_head_id', $heads->pluck('id'))
            ->when($period['key'] === 'o', fn ($q) => $q->whereIn('profile_id', $profiles), fn ($q) => $q->whereIn('student_id', $students->pluck('id')))
            ->get(['student_id', 'profile_id', 'fee_head_id'])
            ->keyBy(fn ($d) => ($period['key'] === 'o' ? $d->profile_id : $d->student_id) . '-' . $d->fee_head_id);
        // the admission fee is charged once for each enrolment, whatever period was asked for
        $admission = $heads->firstWhere('system_key', Admission::KEY);
        $admitted = $admission ? DB::table('fee_dues')->where('fee_head_id', $admission->id)->whereNull('cancelled_at')->whereIn('student_id', $students->pluck('id'))->pluck('student_id')->flip() : collect();
        $earlier = $admission ? Admission::earlierPaid($students->pluck('id')->all()) : [];
        $amounts = $this->amounts->ofClass($class);
        $own = DB::table('fee_overrides')->whereIn('student_id', $students->pluck('id'))->get()->keyBy(fn ($o) => "{$o->student_id}-{$o->fee_head_id}");
        $waivers = DB::table('fee_waivers')->whereIn('profile_id', $profiles)->whereIn('status', ['approved', 'ended'])
            ->where('starts_on', '<=', $start)->where('ends_on', '>=', $start)->get()->groupBy(fn ($w) => "{$w->profile_id}-{$w->fee_head_id}");

        $rows = [];

        foreach ($students as $s) {
            $profile = $s->profile_id ?: $s->id;
            $charged = false;

            foreach ($heads as $h) {
                $isAdmission = $h->system_key === Admission::KEY;

                if ($isAdmission ? isset($admitted[$s->id]) : isset($existing[($period['key'] === 'o' ? $profile : $s->id) . '-' . $h->id])) {
                    $result['skipped']++;

                    continue;
                }

                $mine = $own->get("{$s->id}-{$h->id}");
                $gross = $mine ? Money::paisa($mine->amount) : $this->amounts->match($amounts, $h->id, $s->study_group_id);

                // what an earlier Student Module receipt already took is not charged again
                if ($isAdmission && ($earlier[$s->id] ?? 0) > 0) {
                    $left = max(0, (int) $gross - $earlier[$s->id]);
                    $left === 0 && $result['skipped']++;
                    $gross = $left;
                }

                if (! $gross) {
                    continue;
                }

                $waiver = 0;

                foreach ($waivers->get("{$profile}-{$h->id}", []) as $w) {
                    $waiver += $w->mode === 'percent' ? (int) round($gross * (float) $w->value / 100) : Money::paisa($w->value);
                }

                $waiver = min($waiver, $gross);
                // the net charge is rounded as the rules say; the fee income follows it
                $net = Money::round($gross - $waiver, (int) $this->rules->for($class->class_name)['general']['rounding']);
                $rows[] = ['student_id' => $s->id, 'profile_id' => $profile, 'head' => $h, 'amount' => $net + $waiver, 'waiver' => $waiver, 'net' => $net, 'used' => 0,
                    'period' => $isAdmission ? ['key' => Admission::PERIOD, 'label' => "Admission {$class->academic_year}"] : $period];
                $charged = true;
                $result['dues']++;
                $result['amount'] += $net + $waiver;
                $result['waiver'] += $waiver;
            }

            $charged && $result['students']++;
        }

        if (! $rows) {
            return $result;
        }

        // advance money held for a person pays their new dues first
        $advances = DB::table('fee_advances')->whereIn('profile_id', array_unique(array_column($rows, 'profile_id')))->groupBy('profile_id')
            ->when($by, fn ($q) => $q->lockForUpdate())->selectRaw('profile_id, SUM(amount) AS balance')->pluck('balance', 'profile_id')->map(fn ($v) => Money::paisa($v))->all();

        foreach ($rows as &$row) {
            $use = min($row['net'], max(0, $advances[$row['profile_id']] ?? 0));

            if ($use > 0) {
                $row['used'] = $use;
                $advances[$row['profile_id']] -= $use;
                $result['advance'] += $use;
            }
        }
        unset($row);

        if ($by) {
            foreach (array_chunk($rows, self::PER_ENTRY) as $chunk) {
                $this->write($class, $chunk, $period, $start, $dueDate, $by);
            }

            AuditLog::record($class, 'fee.generated', ['period' => $period['label'], 'dues' => $result['dues'], 'amount' => Money::taka($result['amount']), 'waiver' => Money::taka($result['waiver'])], $by->id);
        }

        return $result;
    }

    private function write(SchoolClass $class, array $rows, array $period, string $start, string $dueDate, User $by): void
    {
        $today = now('Asia/Dhaka')->toDateString();
        $lines = [];

        foreach ($rows as $r) {
            $name = "{$r['head']->name_en}, {$r['period']['label']}";
            $line = fn ($account, string $side, int $paisa) => ['account' => $account, $side => Money::taka($paisa), 'student_id' => $r['student_id'], 'narration' => $name];

            $r['net'] > 0 && $lines[] = $line('student_receivable', 'debit', $r['net']);
            $r['waiver'] > 0 && $lines[] = $line('waiver_expense', 'debit', $r['waiver']);
            $lines[] = $line($r['head']->account_id, 'credit', $r['amount']);

            if ($r['used'] > 0) {
                $lines[] = $line('student_advance', 'debit', $r['used']);
                $lines[] = $line('student_receivable', 'credit', $r['used']);
            }
        }

        $entry = $this->posting->record(['type' => 'fee', 'date' => $today, 'narration' => "Fees raised: {$class->class_name} {$class->section}, {$period['label']}",
            'source' => $class, 'lines' => $lines], $by);

        foreach ($rows as $r) {
            $id = DB::table('fee_dues')->insertGetId(['student_id' => $r['student_id'], 'profile_id' => $r['profile_id'], 'fee_head_id' => $r['head']->id, 'class_id' => $class->id,
                'academic_year' => (string) $class->academic_year, 'period_key' => $r['period']['key'], 'period_label' => $r['period']['label'], 'period_start' => $start, 'due_date' => $dueDate,
                'amount' => Money::taka($r['amount']), 'waiver' => Money::taka($r['waiver']), 'paid' => Money::taka($r['used']), 'journal_entry_id' => $entry->id,
                'created_at' => now(), 'updated_at' => now()]);

            $r['used'] > 0 && DB::table('fee_advances')->insert(['profile_id' => $r['profile_id'], 'student_id' => $r['student_id'], 'amount' => Money::taka(-$r['used']), 'kind' => 'used',
                'fee_due_id' => $id, 'date' => $today, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
