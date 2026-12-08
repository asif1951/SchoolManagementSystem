<?php

namespace App\Services\Fees;

use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The pay slip a student takes to the school counter or the bank: what is owed today, printed before any money is
 * taken. Nothing is written; the receipt is made only when the money is collected.
 */
class PaySlips
{
    /** earlier dues beyond this many lines are added into one, so a copy fits its third of the page */
    private const LINES = 9;

    public function __construct(private Accounts $accounts)
    {
    }

    /**
     * The student's position in the running month, in paisa.
     *
     * @return array{label:string, charged:int, due:int, previous:int, later:int, late:int, paid:int, total:int}
     */
    public function summary(int $profile, ?Collection $open = null): array
    {
        $now = now('Asia/Dhaka');
        [$from, $to] = [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()];
        $open ??= $this->accounts->open($profile, $now->toDateString());
        $month = $open->filter(fn ($d) => $d->period_start >= $from && $d->period_start <= $to);

        return [
            'label' => $now->format('F Y'),
            'charged' => Money::paisa(DB::table('fee_dues')->where('profile_id', $profile)->whereNull('cancelled_at')->whereBetween('period_start', [$from, $to])->sum(DB::raw('amount - waiver'))),
            'due' => $month->sum('open'),
            'previous' => $open->where('period_start', '<', $from)->sum('open'),
            'later' => $open->where('period_start', '>', $to)->sum('open'),
            'late' => $open->sum('late'),
            'paid' => Money::paisa(DB::table('fee_receipts')->where('profile_id', $profile)->where('status', 'posted')->whereBetween('date', [$from, $to])->sum('total')),
            'total' => $open->sum('open') + $open->sum('late'),
        ];
    }

    /**
     * One student's slip; null when there is nothing to pay.
     *
     * @param  array<int,int>|null  $only  the chosen dues; null = every open due
     * @param  bool  $byHead  one line for each fee head; otherwise one for each month or period
     * @param  Collection<int,object>|null  $open  the student's open dues, when already read
     * @return array<string,mixed>|null
     */
    public function of(Student $student, ?array $only = null, bool $byHead = true, ?Collection $open = null): ?array
    {
        $on = now('Asia/Dhaka')->toDateString();
        $open ??= $this->accounts->open(Accounts::profile($student), $on);
        $only === null || $open = $open->whereIn('id', $only)->values();

        if ($open->isEmpty()) {
            return null;
        }

        if ($byHead) {
            $lines = collect(self::byHead($open));
        } else {
            $line = fn ($d) => ['label' => $d->head, 'period' => $d->period_label, 'amount' => $d->open];
            $fold = $open->count() > self::LINES ? $open->count() - self::LINES + 1 : 0;
            $lines = $open->slice($fold)->map($line)->values();
            $fold && $lines->prepend(['label' => 'Earlier dues', 'period' => "{$fold} items", 'amount' => $open->take($fold)->sum('open')]);
        }
        $late = $open->sum('late');
        $total = $open->sum('open') + $late;
        // the nearest date still ahead; when everything is overdue it is payable now
        $ahead = $open->pluck('due_date')->filter(fn ($d) => $d >= $on)->min();
        $class = $student->schoolClass;

        return [
            'number' => 'PS-' . $student->student_id . '-' . str_replace('-', '', $on),
            'name' => $student->student_name, 'code' => $student->student_id, 'roll' => $student->roll_number,
            'class' => (string) $class?->class_name, 'section' => (string) $class?->section, 'session' => (string) $student->academic_year,
            'guardian' => $student->guardian_name ?: $student->father_name,
            'periods' => $open->pluck('period_label')->filter()->unique()->values()->all(),
            'lines' => $lines->all(), 'late' => $late,'total' => $total, 'words' => Words::en($total),
            'due_date' => $ahead, 'overdue' => $open->contains(fn ($d) => $d->due_date < $on),
        ];
    }

    /**
     * What is owed under each fee head, without late fees; amounts in paisa.
     *
     * @return array<int,array{label:string, label_bn:?string, period:string, amount:int}>
     */
    public static function byHead(Collection $open): array
    {
        return $open->filter(fn ($d) => $d->open > 0)->groupBy('fee_head_id')->sortBy(fn ($g) => $g->first()->sort_order)->map(function ($g) {
            $periods = $g->pluck('period_label')->unique()->values();

            return ['label' => $g->first()->head, 'label_bn' => $g->first()->head_bn,
                'period' => $periods->count() > 3 ? "{$periods->first()} – {$periods->last()} ({$periods->count()})" : $periods->implode(', '),
                'amount' => $g->sum('open')];
        })->values()->all();
    }

    /** @return Collection<int,object> the active bank accounts money can be deposited into */
    public function banks(): Collection
    {
        return DB::table('cash_accounts')->where('type', 'bank')->where('is_active', true)->orderBy('id')
            ->get(['id', 'name', 'bank_name', 'branch', 'account_name', 'account_number', 'routing_number']);
    }
}
