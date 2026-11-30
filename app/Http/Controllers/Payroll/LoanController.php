<?php

namespace App\Http\Controllers\Payroll;

use App\Models\AuditLog;
use App\Models\Hr\Employee;
use App\Models\Payroll\Loan;
use App\Models\Payroll\LoanReceipt;
use App\Services\Accounts\Approval;
use App\Services\Accounts\Settings;
use App\Services\Fees\Money;
use App\Services\Fees\Words;
use App\Services\Hr\Leaves;
use App\Services\Payroll\Loans;
use App\Services\TabulationBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Advances and loans to teachers and staff: requests and approval, repayments, and the final settlement. */
class LoanController extends Controller
{
    public function __construct(private Loans $loans, private Approval $approval)
    {
    }

    /** those who see payroll, and the President who must approve */
    private function watcher(Request $request)
    {
        return $this->need($request, 'payroll.view', 'payroll.manage', 'payroll.approve', Approval::PRESIDENT);
    }

    public function index(Request $request, Leaves $committee)
    {
        $user = $this->watcher($request);
        $repaid = DB::table('staff_loan_repayments')->groupBy('staff_loan_id')->selectRaw('staff_loan_id, SUM(amount) AS repaid');
        $open = $request->input('show') !== 'all';
        $base = fn () => DB::table('staff_loans as l')->join('employees as e', 'e.id', '=', 'l.employee_id')->leftJoinSub($repaid, 'r', 'r.staff_loan_id', '=', 'l.id');

        $page = $base()->join('payment_methods as m', 'm.id', '=', 'l.payment_method_id')
            ->when($open, fn ($q) => $q->where(fn ($w) => $w->where('l.status', 'pending')->orWhere(fn ($a) => $a->where('l.status', 'approved')->whereRaw('l.amount > COALESCE(r.repaid, 0)'))))
            ->orderByRaw("l.status = 'pending' DESC")->orderByDesc('l.id')
            ->select(['l.id', 'l.type', 'l.amount', 'l.installment', 'l.starts_month', 'l.date', 'l.approved_on', 'l.reason', 'l.status', 'l.cancel_reason', 'l.needs_president', 'l.created_by',
                'e.id as employee_id', 'e.name_en as name', 'e.uid', 'e.status as employee_status', 'm.name as method',
                DB::raw('COALESCE(r.repaid, 0) as repaid'), DB::raw("IF(l.status = 'approved', l.amount - COALESCE(r.repaid, 0), 0) as balance")])->paginate(40)->withQueryString();

        $page->getCollection()->transform(function ($l) use ($user) {
            if ($l->status === 'pending') {
                $steps = $this->approval->steps((new Loan())->forceFill(['id' => $l->id]));
                $l->next = $this->approval->next($steps);
                $l->mine_to_decide = $this->approval->may($user, $steps, (int) $l->created_by, 'payroll.approve');
                $l->approved_by = $steps->pluck('approver')->implode(', ');
            }

            return $l;
        });

        return Inertia::render('Payroll/Loans', [
            'loans' => $page,
            'outstanding' => (string) ($base()->where('l.status', 'approved')->selectRaw('COALESCE(SUM(l.amount - COALESCE(r.repaid, 0)), 0) AS a')->value('a')),
            'show' => $open ? 'open' : 'all',
            'people' => $user->canDo('payroll.manage') ? DB::table('employees')->where('status', 'active')->orderBy('name_en')->get(['id', 'name_en as name', 'uid']) : [],
            'methods' => $this->methods(), 'month' => now('Asia/Dhaka')->format('Y-m'), 'token' => (string) Str::uuid(),
            'rule' => ['threshold' => Approval::threshold(Loans::DOCUMENT), 'president' => $committee->president()?->name],
            'can' => $this->can($request) + ['rules' => $user->canDo('accounts.approval_rules')],
        ]);
    }

    /** the repayments of one, and what is still to be taken from salary */
    public function show(Request $request, Loan $loan)
    {
        $this->watcher($request);

        return response()->json([
            'schedule' => Loans::schedule($loan),
            'steps' => $this->approval->steps($loan)->map(fn ($s) => ['step' => $s->step, 'decision' => $s->decision, 'approver' => $s->approver, 'remarks' => $s->remarks, 'at' => substr($s->created_at, 0, 10)]),
            'salary' => DB::table('staff_loan_repayments as r')->join('salary_items as i', 'i.id', '=', 'r.salary_item_id')->join('salary_sheets as s', 's.id', '=', 'i.salary_sheet_id')
                ->where('r.staff_loan_id', $loan->id)->orderBy('r.id')->get(['r.date', 'r.amount', 's.title']),
            'receipts' => DB::table('staff_loan_receipts as r')->join('payment_methods as m', 'm.id', '=', 'r.payment_method_id')->where('r.staff_loan_id', $loan->id)->orderBy('r.id')
                ->get(['r.id', 'r.receipt_no', 'r.date', 'r.amount', 'r.balance_after', 'r.reversed_at', 'r.reverse_reason', 'm.name as method']),
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->need($request, 'payroll.manage');
        $money = ['required', 'numeric', 'gt:0', 'max:10000000', 'decimal:0,2'];
        $d = $request->validate(['employee_id' => ['required', 'integer', 'exists:employees,id'], 'type' => ['required', 'in:advance,loan'], 'amount' => $money, 'installment' => $money,
            'starts_month' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'max:255'], 'method' => ['required', 'integer'], 'reference' => ['nullable', 'string', 'max:80'],
            'token' => ['required', 'uuid']]);
        $loan = $this->loans->request($d, $user);

        return back()->with('success', ucfirst($loan->type) . " of ৳ {$loan->amount} is waiting for approval" . ($loan->needs_president ? ' by the head and then the President.' : '.') . ' Pay it after it is approved.');
    }

    public function decide(Request $request, Loan $loan)
    {
        $d = $request->validate(['approve' => ['required', 'boolean'], 'remarks' => ['nullable', 'string', 'max:255']]);
        $result = $this->loans->decide($loan, (bool) $d['approve'], $d['remarks'] ?? null, $request->user());

        return back()->with('success', ['approved' => 'Approved and posted to the ledger. The money can be paid.', 'pending' => 'Approved. It now waits for the President.', 'rejected' => 'Rejected.'][$result]);
    }

    public function update(Request $request, Loan $loan)
    {
        $user = $this->need($request, 'payroll.manage');
        $d = $request->validate(['installment' => ['required', 'numeric', 'gt:0', 'decimal:0,2'], 'starts_month' => ['required', 'date_format:Y-m']]);
        $this->loans->reschedule($loan, $d['installment'], $d['starts_month'], $user);

        return back()->with('success', 'The repayment plan was changed.');
    }

    public function repay(Request $request, Loan $loan)
    {
        $user = $this->need($request, 'payroll.manage');
        $d = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:10000000', 'decimal:0,2'], 'method' => ['required', 'integer'], 'reference' => ['nullable', 'string', 'max:80'], 'token' => ['required', 'uuid']]);
        $receipt = $this->loans->repay($loan, $d['amount'], (int) $d['method'], $d['reference'] ?? null, $d['token'], $user);

        return back()->with('success', "Repayment of ৳ {$receipt->amount} saved. Receipt {$receipt->receipt_no}.")->with('receipt', $receipt->id);
    }

    public function reverseRepayment(Request $request, LoanReceipt $receipt)
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->loans->reverseRepayment($receipt, $d['reason'], $request->user());

        return back()->with('success', 'The repayment was reversed.');
    }

    public function cancel(Request $request, Loan $loan)
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->loans->cancel($loan, $d['reason'], $request->user());

        return back()->with('success', 'Cancelled.');
    }

    /** the amount above which the President must approve too */
    public function rule(Request $request)
    {
        $user = $this->need($request, 'accounts.approval_rules');
        $d = $request->validate(['threshold' => ['nullable', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2']]);
        $all = Settings::get('approval_thresholds') ?? [];
        $old = $all[Loans::DOCUMENT] ?? null;
        $all[Loans::DOCUMENT] = isset($d['threshold']) ? Money::taka(Money::paisa($d['threshold'])) : null;

        DB::transaction(function () use ($all, $old, $user, $request) {
            Settings::put('approval_thresholds', $all);
            AuditLog::create(['user_id' => $user->id, 'event' => 'acc.approval_rule', 'auditable_type' => 'account_settings', 'auditable_id' => 0, 'label' => 'President approval for advances and loans',
                'changes' => ['old' => $old, 'new' => $all[Loans::DOCUMENT]], 'ip' => $request->ip(), 'created_at' => now()]);
        });

        return back()->with('success', 'Saved. It applies to requests made from now on.');
    }

    // ---- final settlement -----------------------------------------------------------------------------------------

    public function settlement(Request $request)
    {
        $this->need($request, 'payroll.view', 'payroll.manage');
        $employee = $request->filled('employee') ? Employee::find((int) $request->input('employee')) : null;
        $open = DB::table('staff_loans as l')->leftJoinSub(DB::table('staff_loan_repayments')->groupBy('staff_loan_id')->selectRaw('staff_loan_id, SUM(amount) AS repaid'), 'r', 'r.staff_loan_id', '=', 'l.id')
            ->where('l.status', 'approved')->groupBy('l.employee_id')->selectRaw('l.employee_id, SUM(l.amount - COALESCE(r.repaid, 0)) AS a')->pluck('a', 'employee_id');
        $unpaid = DB::table('salary_items as i')->join('salary_sheets as s', 's.id', '=', 'i.salary_sheet_id')->where('s.status', 'approved')->groupBy('i.employee_id')
            ->selectRaw('i.employee_id, SUM(i.net - i.paid) AS a')->pluck('a', 'employee_id');

        return Inertia::render('Payroll/Settlement', [
            // those who have left, the ones with something outstanding first
            'left' => DB::table('employees')->where('status', '!=', 'active')->orderByDesc('left_on')->get(['id', 'name_en as name', 'uid', 'status', 'left_on'])
                ->map(fn ($e) => (array) $e + ['loan' => Money::taka(Money::paisa($open[$e->id] ?? 0)), 'salary' => Money::taka(Money::paisa($unpaid[$e->id] ?? 0))])
                ->sortByDesc(fn ($e) => (float) $e['loan'] + (float) $e['salary'] > 0)->values(),
            'person' => $employee ? ['id' => $employee->id, 'name' => $employee->name_en, 'uid' => $employee->uid, 'status' => $employee->status, 'left_on' => $employee->left_on?->toDateString()] + Loans::settlement($employee) : null,
            'can' => $this->can($request),
        ]);
    }

    // ---- print ----------------------------------------------------------------------------------------------------

    private function paper(Request $request, TabulationBuilder $school, string $view, array $data)
    {
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view($view, $data + ['school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'], 'asked' => $asked,
            'orientation' => $asked === 'auto' ? 'portrait' : $asked, 'keep' => $request->except('orientation')]);
    }

    public function printReceipt(Request $request, LoanReceipt $receipt, TabulationBuilder $school)
    {
        $this->need($request, 'payroll.view', 'payroll.manage');
        $loan = Loan::findOrFail($receipt->staff_loan_id);

        return $this->paper($request, $school, 'print.loan-receipt', ['r' => $receipt, 'loan' => $loan, 'e' => Employee::with('designation')->findOrFail($loan->employee_id),
            'method' => DB::table('payment_methods')->where('id', $receipt->payment_method_id)->value('name'), 'by' => DB::table('users')->where('id', $receipt->received_by)->value('name'),
            'words' => Words::en(Money::paisa($receipt->amount))]);
    }

    public function printSettlement(Request $request, Employee $employee, TabulationBuilder $school)
    {
        $this->need($request, 'payroll.view', 'payroll.manage');
        $s = Loans::settlement($employee);

        return $this->paper($request, $school, 'print.settlement', ['e' => $employee->load('designation'), 's' => $s, 'words' => Words::en(abs(Money::paisa($s['net'])))]);
    }
}
