<?php

namespace App\Services\Fees;

use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A student's fee position, over all their years in the school: open dues, advance money and the statement. */
class Accounts
{
    public function __construct(private Rules $rules)
    {
    }

    public static function profile(Student $student): int
    {
        return (int) ($student->profile_id ?: $student->id);
    }

    /** @return Collection<int,object> open dues, oldest first, each with its head and the late fee of the day */
    public function open(int $profile, string $on, bool $lock = false): Collection
    {
        return $this->openFor([$profile], $on, $lock);
    }

    /** the same for many students at once, in one query */
    public function openFor(array $profiles, string $on, bool $lock = false): Collection
    {
        return DB::table('fee_dues as d')->join('fee_heads as h', 'h.id', '=', 'd.fee_head_id')->leftJoin('classes as c', 'c.id', '=', 'd.class_id')
            ->whereIn('d.profile_id', $profiles)->where('d.balance', '>', 0)
            ->orderBy('d.period_start')->orderBy('d.due_date')->orderBy('h.sort_order')->orderBy('d.id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get(['d.*', 'h.name_en as head', 'h.name_bn as head_bn', 'h.sort_order', 'h.frequency', 'c.class_name'])
            ->map(function ($d) use ($on) {
                $d->open = Money::paisa($d->amount) - Money::paisa($d->waiver) - Money::paisa($d->paid) - Money::paisa($d->discount);
                $d->late = $this->rules->lateFee($d, $on);

                return $d;
            });
    }

    public function advance(int $profile, bool $lock = false): int
    {
        return Money::paisa(DB::table('fee_advances')->where('profile_id', $profile)->when($lock, fn ($q) => $q->lockForUpdate())->sum('amount'));
    }

    private function day(string $stored): string
    {
        return \Illuminate\Support\Carbon::parse($stored, config('app.timezone'))->timezone('Asia/Dhaka')->toDateString();
    }

    /**
     * Everything that happened to a student's fees, oldest first. `charge` raises what they owe, `credit` lowers it;
     * the balance is what is owed less advance money held (negative: the school holds their money).
     *
     * @return array{rows:array<int,array<string,mixed>>, charge:string, credit:string, balance:string}
     */
    public function statement(int $profile): array
    {
        $rows = [];
        $add = function (string $date, string $at, string $text, string $ref, int $charge, int $credit, bool $void = false) use (&$rows) {
            $rows[] = compact('date', 'at', 'text', 'ref', 'charge', 'credit', 'void');
        };

        $reasons = DB::table('fee_cancellations as c')->join('fee_dues as d', 'd.fee_cancellation_id', '=', 'c.id')->where('d.profile_id', $profile)->pluck('c.reason', 'c.id');

        foreach (DB::table('fee_dues as d')->join('fee_heads as h', 'h.id', '=', 'd.fee_head_id')->leftJoin('journal_entries as e', 'e.id', '=', 'd.journal_entry_id')
            ->where('d.profile_id', $profile)->get(['d.*', 'h.name_en', 'e.voucher_no', 'e.date as posted_on']) as $d) {
            // dates are the school's (Dhaka), not the server clock's
            $date = $d->posted_on ?? $this->day($d->created_at);
            // a cancelled due stays in the statement, struck through, and counts for nothing
            $void = $d->cancelled_at !== null;
            $mark = $void ? ' (cancelled: ' . ($reasons[$d->fee_cancellation_id] ?? '') . ')' : '';
            $add($date, $d->created_at, "{$d->name_en}, {$d->period_label} (due {$d->due_date}){$mark}", (string) $d->voucher_no, Money::paisa($d->amount), 0, $void);
            Money::paisa($d->waiver) > 0 && $add($date, $d->created_at, "Waiver on {$d->name_en}, {$d->period_label}", (string) $d->voucher_no, 0, Money::paisa($d->waiver), $void);
        }

        foreach (DB::table('fee_receipts')->where('profile_id', $profile)->get() as $r) {
            $void = $r->status === 'cancelled';
            $mark = $void ? ' (cancelled)' : '';
            $late = Money::paisa($r->late_paid);
            $late > 0 && $add($r->date, $r->created_at, "Late fee{$mark}", $r->receipt_no, $late, 0, $void);
            $add($r->date, $r->created_at, "Payment received{$mark}", $r->receipt_no, 0, Money::paisa($r->total), $void);
            Money::paisa($r->discount) > 0 && $add($r->date, $r->created_at, "Discount{$mark}", $r->receipt_no, 0, Money::paisa($r->discount), $void);
        }

        foreach (DB::table('fee_requests as q')->leftJoin('fee_receipts as r', 'r.id', '=', 'q.fee_receipt_id')->where('q.profile_id', $profile)
            ->where('q.type', 'refund')->where('q.status', 'approved')->get(['q.*', 'r.receipt_no']) as $q) {
            $paisa = Money::paisa($q->amount);
            // advance given back raises the balance; a refunded fee is charged and returned, leaving it unchanged
            $add($this->day($q->decided_at), $q->decided_at, ($q->fee_receipt_item_id ? "Fee refunded {$q->amount}: " : 'Advance refunded: ') . $q->reason, (string) $q->receipt_no, $q->fee_receipt_item_id ? 0 : $paisa, 0);
        }

        usort($rows, fn ($a, $b) => [$a['date'], $a['at']] <=> [$b['date'], $b['at']]);
        $balance = 0;
        $charge = 0;
        $credit = 0;

        $rows = array_map(function ($r) use (&$balance, &$charge, &$credit) {
            if (! $r['void']) {
                $balance += $r['charge'] - $r['credit'];
                $charge += $r['charge'];
                $credit += $r['credit'];
            }

            return ['date' => $r['date'], 'text' => $r['text'], 'ref' => $r['ref'], 'void' => $r['void'],
                'charge' => $r['charge'] ? Money::taka($r['charge']) : '', 'credit' => $r['credit'] ? Money::taka($r['credit']) : '', 'balance' => Money::taka($balance)];
        }, $rows);

        return ['rows' => $rows, 'charge' => Money::taka($charge), 'credit' => Money::taka($credit), 'balance' => Money::taka($balance)];
    }
}
