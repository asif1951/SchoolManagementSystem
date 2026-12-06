<?php

namespace App\Http\Controllers\Library;

use App\Models\Library\Payment;
use App\Models\Library\Term;
use App\Services\Library\Inventory;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Income, expenses and the cash book of the business library. */
class MoneyController extends LibraryController
{
    public const KINDS = ['sale' => 'Sale receipt', 'purchase' => 'Supplier payment', 'refund_in' => 'Refund received', 'refund_out' => 'Refund given', 'income' => 'Income', 'expense' => 'Expense'];

    public function index(Request $request)
    {
        $this->allow($request, 'business');
        $tab = in_array($request->input('tab'), ['income', 'expense', 'all'], true) ? (string) $request->input('tab') : 'all';
        $search = trim((string) $request->input('search'));
        [$from, $to] = $this->from($request);
        $f = ['tab' => $tab, 'search' => $search, 'from' => $from, 'to' => $to, 'term_id' => (int) $request->input('term_id') ?: '', 'method_id' => (int) $request->input('method_id') ?: ''];

        $base = Payment::query()
            ->when(in_array($tab, ['income', 'expense'], true), fn ($q) => $q->where('kind', $tab))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('no', 'like', "{$search}%")->orWhere('note', 'like', "%{$search}%")->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$search}%"))))
            ->when($f['term_id'], fn ($q, $v) => $q->where('term_id', $v))->when($f['method_id'], fn ($q, $v) => $q->where('method_id', $v))
            ->when($from !== '', fn ($q) => $q->where('paid_on', '>=', $from))->when($to !== '', fn ($q) => $q->where('paid_on', '<=', $to));

        $totals = (clone $base)->selectRaw("coalesce(sum(case when direction = 'in' then amount end), 0) as money_in, coalesce(sum(case when direction = 'out' then amount end), 0) as money_out")->first();
        $balances = Payment::query()->selectRaw("method_id, sum(case when direction = 'in' then amount else -amount end) as balance")->groupBy('method_id')->pluck('balance', 'method_id');
        $methods = Term::where('kind', 'method')->orderBy('name')->get(['id', 'name', 'is_active']);

        return Inertia::render('Library/Money', [
            'tab' => $tab, 'filters' => $f, 'kinds' => self::KINDS,
            'totals' => ['in' => round((float) $totals->money_in, 2), 'out' => round((float) $totals->money_out, 2)],
            'balances' => $methods->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'balance' => round((float) ($balances[$m->id] ?? 0), 2), 'active' => $m->is_active])->filter(fn ($m) => $m['balance'] != 0 || $m['active'])->values(),
            'methods' => $methods->where('is_active', true)->values()->map(fn ($m) => ['id' => $m->id, 'name' => $m->name]),
            'heads' => Term::whereIn('kind', ['income', 'expense'])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'kind']),
            'rows' => Lists::page($base->with(['party:id,name', 'method:id,name', 'term:id,name', 'trade:id,no'])->orderByDesc('paid_on')->orderByDesc('id'), 15)->through(fn (Payment $p) => [
                'id' => $p->id, 'no' => $p->no, 'date' => $p->paid_on->format('Y-m-d'), 'kind' => $p->kind, 'direction' => $p->direction, 'amount' => $p->amount, 'method' => $p->method?->name, 'head' => $p->term?->name,
                'party' => $p->party?->name, 'invoice' => $p->trade?->no, 'invoice_id' => $p->trade_id, 'note' => $p->note,
            ]),
            'can' => $this->can($request, 'business'),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow($request, 'business', 'manage');
        $kind = $request->input('kind');
        $d = $request->validate([
            'kind' => ['required', 'in:income,expense'],
            'term_id' => ['required', Rule::exists('lib_terms', 'id')->where('kind', $kind)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method_id' => ['required', Rule::exists('lib_terms', 'id')->where('kind', 'method')], 'note' => ['nullable', 'string', 'max:250'],
        ]);

        DB::transaction(function () use ($d) {
            $p = Payment::create($d + ['direction' => $d['kind'] === 'income' ? 'in' : 'out', 'user_id' => auth()->id()]);
            Inventory::number($p, $d['kind'] === 'income' ? 'INC' : 'EXP');
        });

        return back()->with('success', ($d['kind'] === 'income' ? 'Income' : 'Expense') . ' recorded.');
    }

    public function destroy(Request $request, Payment $payment)
    {
        $this->allow($request, 'business', 'manage');
        if (! in_array($payment->kind, ['income', 'expense'], true)) {
            return back()->with('error', 'Only income and expense entries can be deleted here. A payment on an invoice stays with its invoice.');
        }
        $payment->delete();

        return back()->with('success', 'Entry deleted.');
    }
}
