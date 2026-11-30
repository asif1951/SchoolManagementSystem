<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Payroll\Loan;
use App\Services\Fees\Money;
use App\Services\Payroll\Loans;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Advances and loans to teachers and staff. */
class LoanController extends Controller
{
    public function __construct(private Loans $loans)
    {
    }

    public function index(Request $request)
    {
        $this->need($request, 'payroll.view', 'payroll.manage');
        $repaid = DB::table('staff_loan_repayments')->groupBy('staff_loan_id')->selectRaw('staff_loan_id, SUM(amount) AS repaid');
        $open = $request->input('show') !== 'all';
        $base = fn () => DB::table('staff_loans as l')->join('employees as e', 'e.id', '=', 'l.employee_id')->leftJoinSub($repaid, 'r', 'r.staff_loan_id', '=', 'l.id');

        return Inertia::render('Payroll/Loans', [
            'loans' => $base()->join('payment_methods as m', 'm.id', '=', 'l.payment_method_id')
                ->when($open, fn ($q) => $q->where('l.status', 'active')->whereRaw('l.amount > COALESCE(r.repaid, 0)'))->orderByDesc('l.id')
                ->select(['l.id', 'l.type', 'l.amount', 'l.installment', 'l.starts_month', 'l.date', 'l.reason', 'l.status', 'l.cancel_reason', 'e.name_en as name', 'e.uid', 'e.status as employee_status', 'm.name as method',
                    DB::raw('COALESCE(r.repaid, 0) as repaid'), DB::raw("IF(l.status = 'active', l.amount - COALESCE(r.repaid, 0), 0) as balance")])->paginate(40)->withQueryString(),
            'outstanding' => (string) ($base()->where('l.status', 'active')->selectRaw('COALESCE(SUM(l.amount - COALESCE(r.repaid, 0)), 0) AS a')->value('a')),
            'show' => $open ? 'open' : 'all',
            'people' => DB::table('employees')->where('status', 'active')->orderBy('name_en')->get(['id', 'name_en as name', 'uid']),
            'methods' => $this->methods(), 'month' => now('Asia/Dhaka')->format('Y-m'), 'token' => (string) Str::uuid(), 'can' => $this->can($request),
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->need($request, 'payroll.manage');
        $money = ['required', 'numeric', 'gt:0', 'max:10000000', 'decimal:0,2'];
        $d = $request->validate(['employee_id' => ['required', 'integer', 'exists:employees,id'], 'type' => ['required', 'in:advance,loan'], 'amount' => $money, 'installment' => $money,
            'starts_month' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'max:255'], 'method' => ['required', 'integer'], 'reference' => ['nullable', 'string', 'max:80'],
            'token' => ['required', 'uuid']]);
        $loan = $this->loans->give($d, $user);

        return back()->with('success', ucfirst($loan->type) . " of ৳ {$loan->amount} recorded and posted.");
    }

    public function update(Request $request, Loan $loan)
    {
        $user = $this->need($request, 'payroll.manage');
        $d = $request->validate(['installment' => ['required', 'numeric', 'gt:0', 'decimal:0,2'], 'starts_month' => ['required', 'date_format:Y-m']]);
        $this->loans->reschedule($loan, $d['installment'], $d['starts_month'], $user);

        return back()->with('success', 'The repayment plan was changed.');
    }

    public function cancel(Request $request, Loan $loan)
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->loans->cancel($loan, $d['reason'], $request->user());

        return back()->with('success', 'Cancelled and reversed in the ledger.');
    }
}
