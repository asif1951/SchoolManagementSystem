<?php

namespace App\Services\Fees;

use App\Models\AuditLog;
use App\Models\Fees\Cancellation;
use App\Models\User;
use App\Services\Accounts\Posting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cancelling dues that should never have been raised. (A waiver reduces a valid due; a write-off, which gives up on a
 * valid one, is something else and not part of this.) It needs a reason and approval. The ledger entry takes the fee out
 * of income and the receivable; the due stays on record, marked cancelled, and can be raised again correctly.
 * A due on which money or a discount was received cannot be cancelled until that receipt is cancelled.
 */
class DueCancellations
{
    private const PER_ENTRY = 350;

    public function __construct(private Posting $posting)
    {
    }

    /** ids of the given dues that have anything recorded on a valid receipt */
    private function received(array $dueIds): array
    {
        return DB::table('fee_receipt_items as i')->join('fee_receipts as r', 'r.id', '=', 'i.fee_receipt_id')->where('r.status', 'posted')->whereIn('i.fee_due_id', $dueIds)
            ->whereRaw('i.paid + i.discount + i.late_paid + i.late_waived > 0')->pluck('i.fee_due_id')->unique()->all();
    }

    private function waiting(array $dueIds): array
    {
        return DB::table('fee_cancellation_items as i')->join('fee_cancellations as c', 'c.id', '=', 'i.fee_cancellation_id')->where('c.status', 'pending')
            ->whereIn('i.fee_due_id', $dueIds)->pluck('i.fee_due_id')->all();
    }

    /** the standing dues of a batch: one class, one period, optionally one head */
    public function batch(string $session, int $classId, string $periodKey, int $headId = 0): Collection
    {
        return DB::table('fee_dues')->where('academic_year', $session)->where('class_id', $classId)->where('period_key', $periodKey)->whereNull('cancelled_at')
            ->when($headId, fn ($q) => $q->where('fee_head_id', $headId))->orderBy('id')->get();
    }

    /** @return array{dues:int, amount:string, received:int, waiting:int}  what a request for these dues would take */
    public function check(Collection $dues): array
    {
        $ids = $dues->pluck('id')->all();
        $received = array_flip($this->received($ids));
        $waiting = array_flip($this->waiting($ids));
        $free = $dues->reject(fn ($d) => isset($received[$d->id]) || isset($waiting[$d->id]));

        return ['dues' => $free->count(), 'amount' => Money::taka($free->sum(fn ($d) => Money::paisa($d->amount) - Money::paisa($d->waiver))), 'received' => count($received), 'waiting' => count($waiting)];
    }

    /** @param array<int,int> $dueIds  those with money received are left out; at least one must remain */
    public function request(array $dueIds, string $title, string $reason, User $by): Cancellation
    {
        $by->canDo('fees.reverse') || abort(403);
        trim($reason) !== '' || Money::fail('reason', 'Give the reason.');

        return DB::transaction(function () use ($dueIds, $title, $reason, $by) {
            $dues = DB::table('fee_dues')->whereIn('id', $dueIds)->whereNull('cancelled_at')->lockForUpdate()->get();
            $ids = $dues->pluck('id')->all();
            $skip = array_flip(array_merge($this->received($ids), $this->waiting($ids)));
            $free = $dues->reject(fn ($d) => isset($skip[$d->id]));
            $free->isNotEmpty() || Money::fail('dues', 'None of these can be cancelled: money has been received on them, or a request is already waiting.');

            $c = Cancellation::create(['title' => mb_substr($title, 0, 190), 'reason' => trim($reason), 'dues' => $free->count(), 'status' => 'pending', 'requested_by' => $by->id,
                'amount' => Money::taka($free->sum(fn ($d) => Money::paisa($d->amount) - Money::paisa($d->waiver)))]);

            foreach ($free->chunk(500) as $chunk) {
                DB::table('fee_cancellation_items')->insert($chunk->map(fn ($d) => ['fee_cancellation_id' => $c->id, 'fee_due_id' => $d->id])->values()->all());
            }

            AuditLog::record($c, 'fee.dues_asked', ['title' => $c->title, 'reason' => $c->reason, 'dues' => $c->dues, 'amount' => $c->amount], $by->id);

            return $c;
        });
    }

    /** @return array{cancelled:int, skipped:int} */
    public function decide(Cancellation $request, bool $approve, ?string $remarks, User $by): array
    {
        return DB::transaction(function () use ($request, $approve, $remarks, $by) {
            $c = Cancellation::lockForUpdate()->findOrFail($request->id);
            $c->status === 'pending' || Money::fail('approval', 'This request has already been decided.');
            $by->canDo('fees.approve') || abort(403);
            $by->id !== $c->requested_by || $by->role === User::ROLE_ADMIN || Money::fail('approval', 'Someone else must approve your own request.');

            if (! $approve) {
                trim((string) $remarks) !== '' || Money::fail('remarks', 'Say why it is rejected.');
                $c->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'remarks' => $remarks]);
                AuditLog::record($c, 'fee.dues_rejected', ['remarks' => $remarks], $by->id);

                return ['cancelled' => 0, 'skipped' => 0];
            }

            $ids = DB::table('fee_cancellation_items')->where('fee_cancellation_id', $c->id)->pluck('fee_due_id')->all();
            $dues = DB::table('fee_dues as d')->join('fee_heads as h', 'h.id', '=', 'd.fee_head_id')->whereIn('d.id', $ids)->whereNull('d.cancelled_at')
                ->orderBy('d.id')->lockForUpdate()->get(['d.*', 'h.account_id', 'h.name_en']);
            $paid = array_flip($this->received($ids));                                   // received since the request
            $free = $dues->reject(fn ($d) => isset($paid[$d->id]))->values();
            $free->isNotEmpty() || Money::fail('approval', 'Money has been received on every one of these since it was asked. Reject it.');

            foreach ($free->chunk(self::PER_ENTRY) as $chunk) {
                $this->post($c, $chunk, $by);
            }

            $total = $free->sum(fn ($d) => Money::paisa($d->amount) - Money::paisa($d->waiver));
            $c->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'remarks' => $remarks, 'dues' => $free->count(), 'amount' => Money::taka($total)]);
            AuditLog::record($c, 'fee.dues_cancelled', ['reason' => $c->reason, 'amount' => $c->amount, 'skipped' => count($ids) - $free->count(),
                'dues' => $free->count() > 200 ? ['count' => $free->count()] : $free->map(fn ($d) => ['id' => $d->id, 'student_id' => $d->student_id, 'head' => $d->name_en, 'period' => $d->period_label, 'amount' => $d->amount, 'waiver' => $d->waiver])->all()], $by->id);

            return ['cancelled' => $free->count(), 'skipped' => count($ids) - $free->count()];
        }, 3);
    }

    /** the opposite of what raising did: income back out, waiver back out, receivable and any advance used returned */
    private function post(Cancellation $c, Collection $dues, User $by): void
    {
        $today = now('Asia/Dhaka')->toDateString();
        $lines = [];

        foreach ($dues as $d) {
            [$gross, $waiver, $advance] = [Money::paisa($d->amount), Money::paisa($d->waiver), Money::paisa($d->paid)];
            $line = fn ($account, string $side, int $paisa) => ['account' => $account, $side => Money::taka($paisa), 'student_id' => $d->student_id, 'narration' => "Cancelled: {$d->name_en}, {$d->period_label}"];

            $gross > 0 && $lines[] = $line((int) $d->account_id, 'debit', $gross);
            $waiver > 0 && $lines[] = $line('waiver_expense', 'credit', $waiver);
            $gross - $waiver - $advance > 0 && $lines[] = $line('student_receivable', 'credit', $gross - $waiver - $advance);
            $advance > 0 && $lines[] = $line('student_advance', 'credit', $advance);
        }

        $entry = $this->posting->record(['type' => 'fee', 'date' => $today, 'narration' => "Due cancellation: {$c->title}. {$c->reason}", 'source' => $c, 'lines' => $lines], $by);

        foreach ($dues as $d) {
            // the period key is freed, so the due can be raised again correctly
            DB::table('fee_dues')->where('id', $d->id)->update(['cancelled_at' => now(), 'fee_cancellation_id' => $c->id, 'paid' => 0, 'late_frozen' => 0,
                'period_key' => mb_substr($d->period_key, 0, 28) . "#{$d->id}", 'updated_at' => now()]);

            Money::paisa($d->paid) > 0 && DB::table('fee_advances')->insert(['profile_id' => $d->profile_id, 'student_id' => $d->student_id, 'amount' => $d->paid, 'kind' => 'cancelled',
                'fee_due_id' => $d->id, 'date' => $today, 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('fee_cancellation_items')->where('fee_cancellation_id', $c->id)->whereIn('fee_due_id', $dues->pluck('id'))->update(['cancelled' => true, 'journal_entry_id' => $entry->id]);
    }
}
