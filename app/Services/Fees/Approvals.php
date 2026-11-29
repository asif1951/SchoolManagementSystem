<?php

namespace App\Services\Fees;

use App\Models\AuditLog;
use App\Models\Fees\Receipt;
use App\Models\Fees\Request as FeeRequest;
use App\Models\Fees\Waiver;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\Posting;
use Illuminate\Support\Facades\DB;

/**
 * What needs a second person: waivers, receipt cancellations and refunds. The one who asked does not decide (an
 * administrator may). Section 6 of the Accounts module will bring configurable approval rules.
 */
class Approvals
{
    public function __construct(private Posting $posting, private Accounts $accounts)
    {
    }

    private function decider(User $by, int $requester): void
    {
        $by->canDo('fees.approve') || abort(403);
        $by->id !== $requester || $by->role === User::ROLE_ADMIN || Money::fail('approval', 'Someone else must approve your own request.');
    }

    // ---- waivers --------------------------------------------------------------------------------------------------

    public function requestWaiver(array $d, User $by): Waiver
    {
        $student = Student::findOrFail($d['student_id']);
        $d['mode'] !== 'percent' || $d['value'] <= 100 || Money::fail('value', 'A percentage cannot pass 100.');

        return DB::transaction(function () use ($d, $student, $by) {
            Student::whereKey($student->id)->lockForUpdate()->first();
            $profile = Accounts::profile($student);
            $clash = Waiver::where('profile_id', $profile)->where('fee_head_id', $d['fee_head_id'])->where('waiver_type_id', $d['waiver_type_id'])->whereIn('status', ['pending', 'approved'])
                ->where('starts_on', '<=', $d['ends_on'])->where('ends_on', '>=', $d['starts_on'])->exists();
            ! $clash || Money::fail('starts_on', 'This student already has such a waiver for these dates.');

            $w = Waiver::create($d + ['profile_id' => $profile, 'requested_by' => $by->id, 'status' => 'pending']);
            AuditLog::record($w, 'fee.waiver_asked', $d, $by->id);

            return $w;
        });
    }

    public function decideWaiver(Waiver $waiver, bool $approve, ?string $remarks, User $by): void
    {
        DB::transaction(function () use ($waiver, $approve, $remarks, $by) {
            $w = Waiver::lockForUpdate()->findOrFail($waiver->id);
            $w->status === 'pending' || Money::fail('approval', 'This waiver has already been decided.');
            $this->decider($by, $w->requested_by);
            $approve || trim((string) $remarks) !== '' || Money::fail('remarks', 'Say why it is rejected.');

            $w->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'remarks' => $remarks]);
            AuditLog::record($w, $approve ? 'fee.waiver_approved' : 'fee.waiver_rejected', ['remarks' => $remarks], $by->id);
        });
    }

    /** stop an approved waiver from today; what was already waived stays */
    public function endWaiver(Waiver $waiver, User $by): void
    {
        DB::transaction(function () use ($waiver, $by) {
            $w = Waiver::lockForUpdate()->findOrFail($waiver->id);
            $w->status === 'approved' || Money::fail('approval', 'Only an approved waiver can be ended.');
            $old = $w->ends_on;
            $yesterday = now('Asia/Dhaka')->subDay()->toDateString();
            $w->update(['status' => 'ended', 'ends_on' => min($old, $yesterday)]);
            AuditLog::record($w, 'fee.waiver_ended', ['old' => ['ends_on' => $old], 'new' => ['ends_on' => $w->ends_on]], $by->id);
        });
    }

    // ---- cancellations and refunds --------------------------------------------------------------------------------

    public function requestCancel(Receipt $receipt, string $reason, User $by): FeeRequest
    {
        return DB::transaction(function () use ($receipt, $reason, $by) {
            $r = Receipt::lockForUpdate()->findOrFail($receipt->id);
            $r->status === 'posted' || Money::fail('reason', 'This receipt is already cancelled.');
            ! FeeRequest::where('fee_receipt_id', $r->id)->where('status', 'pending')->exists() || Money::fail('reason', 'A request for this receipt is already waiting.');
            $this->cancellable($r);

            $q = FeeRequest::create(['type' => 'cancel', 'profile_id' => $r->profile_id, 'student_id' => $r->student_id, 'fee_receipt_id' => $r->id, 'amount' => $r->total,
                'reason' => $reason, 'requested_by' => $by->id, 'status' => 'pending']);
            AuditLog::record($r, 'fee.cancel_asked', ['reason' => $reason], $by->id);

            return $q;
        });
    }

    private function cancellable(Receipt $r): void
    {
        $dues = DB::table('fee_receipt_items')->where('fee_receipt_id', $r->id)->whereNotNull('fee_due_id')->pluck('fee_due_id');
        $later = DB::table('fee_receipts as x')->join('fee_receipt_items as i', 'i.fee_receipt_id', '=', 'x.id')->where('x.status', 'posted')->where('x.id', '>', $r->id)
            ->whereIn('i.fee_due_id', $dues)->value('x.receipt_no');
        ! $later || Money::fail('reason', "Receipt {$later} paid the same dues later. Cancel it first.");
        ! FeeRequest::where('fee_receipt_id', $r->id)->where('type', 'refund')->where('status', 'approved')->exists() || Money::fail('reason', 'Money of this receipt has been refunded.');
        Money::paisa($r->advance_in) === 0 || $this->accounts->advance($r->profile_id) >= Money::paisa($r->advance_in)
            || Money::fail('reason', 'The advance of this receipt has already been used or refunded.');
    }

    /** @param array{type:string, student_id:int, item_id:?int, amount:mixed, method:int, reference:?string, reason:string} $d */
    public function requestRefund(array $d, User $by): FeeRequest
    {
        return DB::transaction(function () use ($d, $by) {
            $student = Student::query()->lockForUpdate()->findOrFail($d['student_id']);
            $profile = Accounts::profile($student);
            $method = $this->method((int) $d['method']);
            $method->reference === 'none' || trim((string) ($d['reference'] ?? '')) !== '' || Money::fail('reference', 'This method needs a reference number.');
            $paisa = Money::paisa($d['amount']);
            $paisa > 0 || Money::fail('amount', 'Enter the amount.');
            [$max, $receiptId] = $this->refundable($profile, $d['item_id'] ?? null);
            $paisa <= $max || Money::fail('amount', 'At most ' . Money::taka(max(0, $max)) . ' can be refunded.');

            $q = FeeRequest::create(['type' => 'refund', 'profile_id' => $profile, 'student_id' => $student->id, 'fee_receipt_id' => $receiptId, 'fee_receipt_item_id' => $d['item_id'] ?? null,
                'amount' => Money::taka($paisa), 'payment_method_id' => $method->id, 'reference' => $d['reference'] ?? null, 'reason' => $d['reason'], 'requested_by' => $by->id, 'status' => 'pending']);
            AuditLog::record($q, 'fee.refund_asked', ['amount' => $q->amount, 'reason' => $q->reason], $by->id);

            return $q;
        });
    }

    private function method(int $id): object
    {
        return DB::table('payment_methods as m')->join('cash_accounts as c', 'c.id', '=', 'm.cash_account_id')->where('m.id', $id)->where('m.is_active', true)
            ->where('c.is_active', true)->first(['m.id', 'm.reference', 'c.account_id']) ?? Money::fail('method', 'Choose an active payment method.');
    }

    /**
     * What can still be given back: a refundable fee paid on a receipt, or advance money held. Requests already
     * waiting count against it.
     *
     * @return array{0:int, 1:?int}  paisa and the receipt
     */
    private function refundable(int $profile, ?int $itemId, int $except = 0): array
    {
        $taken = fn (array $statuses) => Money::paisa(FeeRequest::where('type', 'refund')->where('profile_id', $profile)->where('fee_receipt_item_id', $itemId)
            ->whereIn('status', $statuses)->where('id', '!=', $except)->sum('amount'));

        if (! $itemId) {
            // approved refunds are already out of the advance balance
            return [$this->accounts->advance($profile) - $taken(['pending']), null];
        }

        $item = DB::table('fee_receipt_items as i')->join('fee_receipts as r', 'r.id', '=', 'i.fee_receipt_id')->join('fee_dues as d', 'd.id', '=', 'i.fee_due_id')
            ->join('fee_heads as h', 'h.id', '=', 'd.fee_head_id')->where('i.id', $itemId)->where('r.profile_id', $profile)->where('r.status', 'posted')->where('h.refundable', true)
            ->first(['i.paid', 'r.id']) ?? Money::fail('amount', 'Only a refundable fee of a valid receipt can be refunded.');

        return [Money::paisa($item->paid) - $taken(['pending', 'approved']), (int) $item->id];
    }

    public function decide(FeeRequest $request, bool $approve, ?string $remarks, User $by): void
    {
        DB::transaction(function () use ($request, $approve, $remarks, $by) {
            Student::query()->whereKey($request->student_id)->lockForUpdate()->first();
            $q = FeeRequest::lockForUpdate()->findOrFail($request->id);
            $q->status === 'pending' || Money::fail('approval', 'This request has already been decided.');
            $this->decider($by, $q->requested_by);
            $approve || trim((string) $remarks) !== '' || Money::fail('remarks', 'Say why it is rejected.');
            $entry = null;

            if ($approve) {
                $entry = $q->type === 'cancel' ? $this->cancel($q, $by) : $this->refund($q, $by);
            }

            $q->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'remarks' => $remarks, 'journal_entry_id' => $entry]);
            AuditLog::record($q, $approve ? "fee.{$q->type}_approved" : "fee.{$q->type}_rejected", ['amount' => $q->amount, 'reason' => $q->reason, 'remarks' => $remarks], $by->id);
        });
    }

    private function cancel(FeeRequest $q, User $by): ?int
    {
        $r = Receipt::lockForUpdate()->findOrFail($q->fee_receipt_id);
        $r->status === 'posted' || Money::fail('approval', 'This receipt is already cancelled.');
        $this->cancellable($r);

        foreach (DB::table('fee_receipt_items')->where('fee_receipt_id', $r->id)->whereNotNull('fee_due_id')->get() as $i) {
            $d = DB::table('fee_dues')->where('id', $i->fee_due_id)->lockForUpdate()->first();
            $less = fn (string $a, string $b) => Money::taka(max(0, Money::paisa($d->{$a}) - Money::paisa($i->{$b})));
            DB::table('fee_dues')->where('id', $d->id)->update(['paid' => $less('paid', 'paid'), 'discount' => $less('discount', 'discount'), 'late_paid' => $less('late_paid', 'late_paid'),
                'late_waived' => $less('late_waived', 'late_waived'), 'late_frozen' => $i->frozen_before, 'updated_at' => now()]);
        }

        if (Money::paisa($r->advance_in) > 0) {
            DB::table('fee_advances')->insert(['profile_id' => $r->profile_id, 'student_id' => $r->student_id, 'amount' => '-' . $r->advance_in, 'kind' => 'cancelled',
                'fee_receipt_id' => $r->id, 'date' => now('Asia/Dhaka')->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        }

        $reversal = $r->journalEntry ? $this->posting->reverse($r->journalEntry, $by, "Receipt {$r->receipt_no} cancelled: {$q->reason}") : null;
        $r->update(['status' => 'cancelled']);

        return $reversal?->id;
    }

    private function refund(FeeRequest $q, User $by): int
    {
        [$max] = $this->refundable($q->profile_id, $q->fee_receipt_item_id, $q->id);
        Money::paisa($q->amount) <= $max || Money::fail('approval', 'This much can no longer be refunded.');
        $method = $this->method((int) $q->payment_method_id);
        $account = $q->fee_receipt_item_id
            ? DB::table('fee_receipt_items as i')->join('fee_dues as d', 'd.id', '=', 'i.fee_due_id')->join('fee_heads as h', 'h.id', '=', 'd.fee_head_id')->where('i.id', $q->fee_receipt_item_id)->value('h.account_id')
            : 'student_advance';
        $on = now('Asia/Dhaka')->toDateString();

        $entry = $this->posting->record(['type' => 'fee', 'date' => $on, 'narration' => "Refund to student: {$q->reason}", 'source' => $q, 'key' => "refund:{$q->id}", 'lines' => [
            ['account' => $account, 'debit' => $q->amount, 'student_id' => $q->student_id],
            ['account' => (int) $method->account_id, 'credit' => $q->amount, 'narration' => $q->reference],
        ]], $by);

        if (! $q->fee_receipt_item_id) {
            DB::table('fee_advances')->insert(['profile_id' => $q->profile_id, 'student_id' => $q->student_id, 'amount' => '-' . $q->amount, 'kind' => 'refunded', 'date' => $on, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $entry->id;
    }
}
