<?php

namespace App\Http\Controllers\Fees;

use App\Models\AuditLog;
use App\Models\Fees\Receipt;
use App\Services\Fees\Money;
use App\Services\Fees\Receipts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReceiptController extends Controller
{
    public function index(Request $request)
    {
        $this->need($request, 'fees.view', 'fees.collect');
        $f = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'q' => ['nullable', 'string', 'max:60'], 'status' => ['nullable', 'in:posted,cancelled']]);
        $today = now('Asia/Dhaka')->toDateString();
        $f += ['from' => $today, 'to' => $today, 'q' => '', 'status' => ''];
        $like = '%' . addcslashes((string) $f['q'], '%_\\') . '%';
        $base = DB::table('fee_receipts as r')->join('students as s', 's.id', '=', 'r.student_id')->join('users as u', 'u.id', '=', 'r.collected_by')
            // a receipt number or student search looks through every date
            ->when($f['q'], fn ($q) => $q->where(fn ($w) => $w->where('r.receipt_no', 'like', $like)->orWhere('s.student_id', 'like', $like)->orWhere('s.student_name', 'like', $like)),
                fn ($q) => $q->whereBetween('r.date', [$f['from'], $f['to']]))
            ->when($f['status'], fn ($q, $s) => $q->where('r.status', $s));

        return Inertia::render('Fees/ReceiptList', [
            'filters' => $f,
            'receipts' => (clone $base)->orderByDesc('r.id')->select(['r.id', 'r.receipt_no', 'r.date', 'r.total', 'r.status', 'r.reprints', 's.student_name as name', 's.student_id as code', 'u.name as collector',
                DB::raw("EXISTS(SELECT 1 FROM fee_requests q WHERE q.fee_receipt_id = r.id AND q.status = 'pending') AS waiting")])->paginate(50)->withQueryString(),
            'total' => (clone $base)->where('r.status', 'posted')->sum('r.total'), 'can' => $this->can($request),
        ]);
    }

    public function show(Request $request, Receipt $receipt, Receipts $receipts)
    {
        $this->need($request, 'fees.view', 'fees.collect');

        $refundable = DB::table('fee_receipt_items as i')->join('fee_dues as d', 'd.id', '=', 'i.fee_due_id')->join('fee_heads as h', 'h.id', '=', 'd.fee_head_id')
            ->where('i.fee_receipt_id', $receipt->id)->where('h.refundable', true)->where('i.paid', '>', 0)->get(['i.id', 'i.label', 'i.period_label', 'i.paid'])
            ->map(function ($i) {
                $taken = DB::table('fee_requests')->where('fee_receipt_item_id', $i->id)->whereIn('status', ['pending', 'approved'])->sum('amount');
                $i->left = $this->taka(Money::paisa($i->paid) - Money::paisa($taken));

                return $i;
            })->filter(fn ($i) => $i->left > 0)->values();

        return Inertia::render('Fees/Receipt', [
            'receipt' => ['id' => $receipt->id, 'student_id' => $receipt->student_id, 'status' => $receipt->status, 'printed' => $receipt->printed_at !== null],
            'data' => $receipts->data($receipt), 'frame' => $receipts->frame(),
            'requests' => DB::table('fee_requests')->where('fee_receipt_id', $receipt->id)->orderByDesc('id')->get(['id', 'type', 'amount', 'status', 'reason', 'remarks']),
            'refundable' => $refundable,
            'methods' => DB::table('payment_methods')->where('is_active', true)->whereNotNull('cash_account_id')->orderBy('sort_order')->get(['id', 'name', 'reference']),
            'can' => $this->can($request),
        ]);
    }

    /** called by the print button: the first print is the original, every later one is a logged duplicate */
    public function printed(Request $request, Receipt $receipt)
    {
        $this->need($request, 'fees.view', 'fees.collect');

        $duplicate = DB::transaction(function () use ($receipt, $request) {
            $r = Receipt::lockForUpdate()->findOrFail($receipt->id);

            if ($r->printed_at === null) {
                $r->update(['printed_at' => now()]);

                return false;
            }

            $r->increment('reprints');
            AuditLog::record($r, 'fee.reprint', ['receipt_no' => $r->receipt_no, 'copy' => $r->reprints], $request->user()->id);

            return true;
        });

        return response()->json(['duplicate' => $duplicate]);
    }

    /** public: what the QR code on a receipt opens */
    public function verify(string $code)
    {
        $r = Receipt::with('student:id,student_name')->where('verify_code', $code)->first();

        return Inertia::render('Fees/Verify', ['receipt' => $r ? ['number' => $r->receipt_no, 'student' => $r->student?->student_name ?? ($r->snapshot['name'] ?? ''), 'amount' => $r->total,
            'date' => $r->date, 'cancelled' => $r->status === 'cancelled'] : null, 'school' => app(\App\Services\TabulationBuilder::class)->school()['name']]);
    }
}
