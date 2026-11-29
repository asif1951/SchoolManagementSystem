<?php

namespace App\Http\Controllers\Fees;

use App\Models\Fees\Head;
use App\Models\Fees\Receipt;
use App\Models\Fees\Request as FeeRequest;
use App\Models\Fees\Waiver;
use App\Services\Accounts\Audit;
use App\Services\Fees\Approvals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Waivers, and receipt cancellations and refunds. */
class ApprovalController extends Controller
{
    public function __construct(private Approvals $approvals)
    {
    }

    public function waivers(Request $request)
    {
        $user = $this->need($request, 'fees.discount', 'fees.approve', 'fees.manage_structures');
        $status = in_array($request->input('status'), ['pending', 'approved', 'rejected', 'ended'], true) ? $request->input('status') : '';

        return Inertia::render('Fees/Waivers', [
            'waivers' => DB::table('fee_waivers as w')->join('students as s', 's.id', '=', 'w.student_id')->join('fee_heads as h', 'h.id', '=', 'w.fee_head_id')
                ->join('waiver_types as t', 't.id', '=', 'w.waiver_type_id')->join('users as u', 'u.id', '=', 'w.requested_by')->leftJoin('users as a', 'a.id', '=', 'w.decided_by')
                ->when($status, fn ($q) => $q->where('w.status', $status))->orderByRaw("w.status = 'pending' DESC")->orderByDesc('w.id')
                ->select(['w.id', 'w.mode', 'w.value', 'w.starts_on', 'w.ends_on', 'w.reason', 'w.status', 'w.remarks', 'w.requested_by', 's.student_name as name', 's.student_id as code',
                    'h.name_en as head', 't.name as type', 'u.name as asked_by', 'a.name as decided_by'])->paginate(40)->withQueryString(),
            'status' => $status, 'q' => (string) $request->input('q', ''), 'found' => $this->search((string) $request->input('q', '')),
            'heads' => Head::where('is_active', true)->orderBy('sort_order')->get(['id', 'name_en']), 'types' => DB::table('waiver_types')->orderBy('id')->get(['id', 'name', 'is_active']),
            'me' => $user->id, 'admin' => $user->role === 'admin', 'can' => $this->can($request),
        ]);
    }

    public function storeWaiver(Request $request)
    {
        $user = $this->need($request, 'fees.discount');
        $d = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->whereNull('deleted_at')], 'fee_head_id' => ['required', 'integer', 'exists:fee_heads,id'],
            'waiver_type_id' => ['required', 'integer', Rule::exists('waiver_types', 'id')->where('is_active', true)], 'mode' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'gt:0', 'max:10000000', 'decimal:0,2'], 'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->approvals->requestWaiver($d, $user);

        return back()->with('success', 'The waiver is waiting for approval.');
    }

    public function saveType(Request $request)
    {
        $user = $this->need($request, 'fees.manage_structures');
        $this->tidy($request, 'name');
        $id = (int) $request->input('id');
        $d = $request->validate(['id' => ['nullable', 'integer', 'exists:waiver_types,id'], 'name' => ['required', 'string', 'max:80', Rule::unique('waiver_types', 'name')->ignore($id)], 'is_active' => ['required', 'boolean']]);
        $old = $id ? DB::table('waiver_types')->find($id) : null;
        DB::table('waiver_types')->updateOrInsert(['id' => $id ?: null], ['name' => $d['name'], 'is_active' => $d['is_active'], 'updated_at' => now()] + ($id ? [] : ['created_at' => now()]));
        \App\Models\AuditLog::create(['user_id' => $user->id, 'event' => 'fee.waiver_type', 'auditable_type' => 'waiver_types', 'auditable_id' => $id, 'label' => $d['name'],
            'changes' => ['old' => $old ? (array) $old : null, 'new' => $d], 'ip' => $request->ip(), 'created_at' => now()]);

        return back()->with('success', 'Waiver type saved.');
    }

    public function decideWaiver(Request $request, Waiver $waiver)
    {
        $d = $request->validate(['approve' => ['required', 'boolean'], 'remarks' => ['nullable', 'string', 'max:255']]);
        $this->approvals->decideWaiver($waiver, (bool) $d['approve'], $d['remarks'] ?? null, $request->user());

        return back()->with('success', $d['approve'] ? 'Approved. It applies to dues raised from now on.' : 'Rejected.');
    }

    public function endWaiver(Request $request, Waiver $waiver)
    {
        $this->approvals->endWaiver($waiver, $this->need($request, 'fees.approve'));

        return back()->with('success', 'The waiver has ended.');
    }

    // ---- cancellations and refunds --------------------------------------------------------------------------------

    public function requests(Request $request)
    {
        $user = $this->need($request, 'fees.reverse', 'fees.approve');

        return Inertia::render('Fees/Requests', [
            'requests' => DB::table('fee_requests as q')->join('students as s', 's.id', '=', 'q.student_id')->leftJoin('fee_receipts as r', 'r.id', '=', 'q.fee_receipt_id')
                ->join('users as u', 'u.id', '=', 'q.requested_by')->leftJoin('users as a', 'a.id', '=', 'q.decided_by')->leftJoin('payment_methods as m', 'm.id', '=', 'q.payment_method_id')
                ->orderByRaw("q.status = 'pending' DESC")->orderByDesc('q.id')
                ->select(['q.id', 'q.type', 'q.amount', 'q.reason', 'q.status', 'q.remarks', 'q.reference', 'q.requested_by', 'q.fee_receipt_id', 'q.fee_receipt_item_id', 'r.receipt_no', 'm.name as method',
                    's.student_name as name', 's.student_id as code', 'u.name as asked_by', 'a.name as decided_by', DB::raw('DATE(DATE_ADD(q.created_at, INTERVAL 6 HOUR)) as asked_on')])->paginate(40),
            'q' => (string) $request->input('q', ''), 'found' => collect($this->search((string) $request->input('q', '')))->map(fn ($s) => $s + [
                'advance' => $this->taka((int) round(100 * DB::table('fee_advances')->where('profile_id', DB::table('students')->where('id', $s['id'])->selectRaw('COALESCE(profile_id, id)'))->sum('amount')))]),
            'methods' => DB::table('payment_methods')->where('is_active', true)->whereNotNull('cash_account_id')->orderBy('sort_order')->get(['id', 'name', 'reference']),
            'me' => $user->id, 'admin' => $user->role === 'admin', 'can' => $this->can($request),
        ]);
    }

    public function cancel(Request $request, Receipt $receipt)
    {
        $user = $this->need($request, 'fees.reverse');
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->approvals->requestCancel($receipt, $d['reason'], $user);

        return back()->with('success', 'The cancellation is waiting for approval.');
    }

    public function refund(Request $request)
    {
        $user = $this->need($request, 'fees.reverse');
        $d = $request->validate(['student_id' => ['required', 'integer', 'exists:students,id'], 'item_id' => ['nullable', 'integer'], 'amount' => ['required', 'numeric', 'gt:0', 'max:100000000', 'decimal:0,2'],
            'method' => ['required', 'integer'], 'reference' => ['nullable', 'string', 'max:80'], 'reason' => ['required', 'string', 'max:255']]);
        $this->approvals->requestRefund($d, $user);

        return back()->with('success', 'The refund is waiting for approval. Pay the money after it is approved.');
    }

    public function decide(Request $request, FeeRequest $feeRequest)
    {
        $d = $request->validate(['approve' => ['required', 'boolean'], 'remarks' => ['nullable', 'string', 'max:255']]);
        $this->approvals->decide($feeRequest, (bool) $d['approve'], $d['remarks'] ?? null, $request->user());

        return back()->with('success', $d['approve'] ? 'Approved and posted to the ledger.' : 'Rejected.');
    }
}
