<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Payroll\Payment;
use App\Models\Payroll\Sheet;
use App\Services\Fees\Money;
use App\Services\Fees\Words;
use App\Services\Payroll\Sheets;
use App\Services\TabulationBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Salary sheets: generation, approval, payment, payslips and the bank advice. */
class SheetController extends Controller
{
    public function __construct(private Sheets $sheets)
    {
    }

    public function index(Request $request)
    {
        $this->need($request, 'payroll.view', 'payroll.manage', 'payroll.approve');
        $totals = DB::table('salary_items')->groupBy('salary_sheet_id')->selectRaw('salary_sheet_id, COUNT(*) AS people, SUM(net) AS net, SUM(paid) AS paid');

        return Inertia::render('Payroll/Sheets', [
            'sheets' => DB::table('salary_sheets as s')->leftJoinSub($totals, 't', 't.salary_sheet_id', '=', 's.id')->join('users as u', 'u.id', '=', 's.created_by')
                ->orderByDesc('s.month')->orderByDesc('s.id')->select(['s.id', 's.month', 's.title', 's.status', 's.remarks', 'u.name as made_by', 't.people', 't.net', 't.paid'])->paginate(24),
            'month' => now('Asia/Dhaka')->format('Y-m'), 'structures' => DB::table('salary_structures')->where('is_active', true)->count(), 'can' => $this->can($request),
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->need($request, 'payroll.manage');
        $d = $request->validate(['month' => ['required', 'date_format:Y-m', 'after:1999-12']]);
        $sheet = $this->sheets->generate($d['month'], $user);

        return redirect()->route('pay.sheet', $sheet->id)->with('success', "{$sheet->title} made as a draft.");
    }

    private function items(Sheet $sheet)
    {
        return DB::table('salary_items as i')->join('employees as e', 'e.id', '=', 'i.employee_id')->leftJoin('hr_options as o', 'o.id', '=', 'e.designation_id')
            ->where('i.salary_sheet_id', $sheet->id)->orderBy('e.kind', 'desc')->orderBy('e.name_en')
            ->get(['i.*', 'e.name_en as name', 'e.name_bn', 'e.uid', 'e.mpo_index', 'o.name as designation', 'e.bank_name', 'e.bank_branch', 'e.bank_account_name', 'e.bank_account_no'])
            ->each(function ($i) {
                $i->detail = json_decode($i->detail, true);
                $i->due = Money::taka(Money::paisa($i->net) - Money::paisa($i->paid));
            });
    }

    public function show(Request $request, Sheet $sheet)
    {
        $user = $this->need($request, 'payroll.view', 'payroll.manage', 'payroll.approve');
        $items = $this->items($sheet);
        $sum = fn (string $k) => Money::taka($items->sum(fn ($i) => Money::paisa($i->{$k})));

        return Inertia::render('Payroll/Sheet', [
            'sheet' => $sheet->only(['id', 'month', 'title', 'status', 'remarks']) + ['mine' => $sheet->submitted_by === $user->id,
                'voucher' => DB::table('journal_entries')->where('id', $sheet->journal_entry_id)->value('voucher_no'),
                'decided_by' => DB::table('users')->where('id', $sheet->decided_by)->value('name')],
            'items' => $items, 'totals' => collect(['basic', 'allowances', 'leave_deduction', 'deductions', 'advance_deduction', 'net', 'paid', 'due', 'mpo_amount'])->mapWithKeys(fn ($k) => [$k => $sum($k)]),
            'payments' => DB::table('salary_payments as p')->join('payment_methods as m', 'm.id', '=', 'p.payment_method_id')->join('users as u', 'u.id', '=', 'p.paid_by')
                ->leftJoin('journal_entries as e', 'e.id', '=', 'p.journal_entry_id')->where('p.salary_sheet_id', $sheet->id)->orderByDesc('p.id')
                ->get(['p.id', 'p.date', 'p.total', 'p.reference', 'p.reversed_at', 'p.reverse_reason', 'm.name as method', 'u.name as by', 'e.voucher_no']),
            'methods' => $this->methods(), 'token' => (string) Str::uuid(), 'admin' => $user->role === 'admin', 'can' => $this->can($request),
        ]);
    }

    public function recalculate(Request $request, Sheet $sheet)
    {
        $this->sheets->recalculate($sheet, $this->need($request, 'payroll.manage'));

        return back()->with('success', 'The sheet was worked out again.');
    }

    public function remove(Request $request, Sheet $sheet, int $item)
    {
        $this->sheets->remove($sheet, $item, $this->need($request, 'payroll.manage'));

        return back()->with('success', 'Removed from this sheet.');
    }

    public function cancel(Request $request, Sheet $sheet)
    {
        $this->sheets->cancel($sheet, $this->need($request, 'payroll.manage'));

        return back()->with('success', 'The sheet was cancelled.');
    }

    public function submit(Request $request, Sheet $sheet)
    {
        $this->sheets->submit($sheet, $this->need($request, 'payroll.manage'));

        return back()->with('success', 'Sent for approval.');
    }

    public function decide(Request $request, Sheet $sheet)
    {
        $d = $request->validate(['approve' => ['required', 'boolean'], 'remarks' => ['nullable', 'string', 'max:255']]);
        $this->sheets->decide($sheet, (bool) $d['approve'], $d['remarks'] ?? null, $request->user());

        return back()->with('success', $d['approve'] ? 'Approved and posted to the ledger.' : 'Rejected.');
    }

    public function reverse(Request $request, Sheet $sheet)
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->sheets->reverse($sheet, $d['reason'], $request->user());

        return back()->with('success', 'The sheet was reversed.');
    }

    public function pay(Request $request, Sheet $sheet)
    {
        $user = $this->need($request, 'payroll.manage');
        $d = $request->validate(['method' => ['required', 'integer'], 'reference' => ['nullable', 'string', 'max:80'], 'token' => ['required', 'uuid'],
            'amounts' => ['required', 'array', 'max:1000'], 'amounts.*' => ['nullable', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2']]);
        $payment = $this->sheets->pay($sheet, (int) $d['method'], $d['amounts'], $d['reference'] ?? null, $d['token'], $user);

        return back()->with('success', "Salary of ৳ {$payment->total} paid.");
    }

    public function reversePayment(Request $request, Payment $payment)
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->sheets->reversePayment($payment, $d['reason'], $request->user());

        return back()->with('success', 'The payment was reversed.');
    }

    // ---- print ----------------------------------------------------------------------------------------------------

    private function paper(Request $request, TabulationBuilder $school, string $view, array $data, string $default = 'portrait')
    {
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view($view, $data + ['school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'], 'asked' => $asked,
            'orientation' => $asked === 'auto' ? $default : $asked, 'keep' => $request->except('orientation')]);
    }

    public function payslips(Request $request, Sheet $sheet, TabulationBuilder $school)
    {
        $this->need($request, 'payroll.view', 'payroll.manage', 'payroll.approve');
        $items = $this->items($sheet);
        $one = (int) $request->input('item');
        $items = $one ? $items->where('id', $one)->values() : $items;
        abort_if($items->isEmpty(), 404);

        return $this->paper($request, $school, 'print.payslips', ['sheet' => $sheet, 'items' => $items, 'month' => CarbonImmutable::parse("{$sheet->month}-01")->format('F Y'),
            'words' => $items->mapWithKeys(fn ($i) => [$i->id => Words::en(Money::paisa($i->net))])]);
    }

    /** the instruction to the bank: what to credit to whose account, for an approved sheet */
    public function advice(Request $request, Sheet $sheet, TabulationBuilder $school)
    {
        $this->need($request, 'payroll.manage', 'payroll.approve');
        abort_unless($sheet->status === 'approved', 404);
        // a payment already made by bank is advised as it was; otherwise what is still owed
        $paymentId = (int) $request->input('payment');

        if ($paymentId) {
            $paid = DB::table('salary_payment_items as x')->join('salary_payments as p', 'p.id', '=', 'x.salary_payment_id')->where('p.id', $paymentId)->where('p.salary_sheet_id', $sheet->id)
                ->whereNull('p.reversed_at')->pluck('x.amount', 'x.salary_item_id');
            $rows = $this->items($sheet)->filter(fn ($i) => isset($paid[$i->id]))->each(fn ($i) => $i->send = $paid[$i->id]);
        } else {
            $rows = $this->items($sheet)->filter(fn ($i) => Money::paisa($i->due) > 0)->each(fn ($i) => $i->send = $i->due);
        }

        [$bank, $without] = $rows->partition(fn ($i) => filled($i->bank_account_no));
        $total = $bank->sum(fn ($i) => Money::paisa($i->send));

        return $this->paper($request, $school, 'print.bank-advice', ['sheet' => $sheet, 'rows' => $bank->values(), 'without' => $without->pluck('name'), 'total' => Money::taka($total),
            'words' => Words::en($total), 'month' => CarbonImmutable::parse("{$sheet->month}-01")->format('F Y')]);
    }
}
