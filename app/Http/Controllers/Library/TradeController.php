<?php

namespace App\Http\Controllers\Library;

use App\Models\Library\LibReturn;
use App\Models\Library\Payment;
use App\Models\Library\Term;
use App\Models\Library\Trade;
use App\Services\Library\LibraryException;
use App\Services\Library\Trader;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Purchases and sales (with their returns) and the dues left on them. */
class TradeController extends LibraryController
{
    public function __construct(private Trader $trader)
    {
    }

    public function index(Request $request, string $kind)
    {
        $this->allow($request, 'business');
        $tab = $request->input('tab') === 'returns' ? 'returns' : 'invoices';
        $search = trim((string) $request->input('search'));
        [$from, $to] = $this->from($request);
        $f = ['tab' => $tab, 'search' => $search, 'from' => $from, 'to' => $to, 'status' => in_array($request->input('status'), ['due', 'paid'], true) ? (string) $request->input('status') : ''];

        if ($tab === 'returns') {
            $rows = Lists::page(LibReturn::query()->where('kind', $kind)->with('trade.party:id,name')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('no', 'like', "{$search}%")->orWhereHas('trade', fn ($t) => $t->where('no', 'like', "{$search}%")->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$search}%")))))
                ->when($from !== '', fn ($q) => $q->where('return_date', '>=', $from))->when($to !== '', fn ($q) => $q->where('return_date', '<=', $to))
                ->orderByDesc('return_date')->orderByDesc('id'), 15)
                ->through(fn (LibReturn $r) => ['id' => $r->id, 'no' => $r->no, 'trade_id' => $r->trade_id, 'trade_no' => $r->trade?->no, 'party' => $r->trade?->party?->name, 'date' => $r->return_date->format('Y-m-d'), 'total' => (float) $r->total, 'refunded' => (float) $r->refunded, 'note' => $r->note]);
        } else {
            $rows = Lists::page($this->invoices($kind, $search, $from, $to, $f['status'])->with('party:id,name')->orderByDesc('trade_date')->orderByDesc('id'), 15)
                ->through(fn (Trade $t) => ['id' => $t->id, 'no' => $t->no, 'party' => $t->party?->name, 'date' => $t->trade_date->format('Y-m-d'), 'total' => $t->total, 'returned' => $t->returned, 'paid' => $t->paid, 'due' => $t->due]);
        }

        return Inertia::render('Library/Trades', ['kind' => $kind, 'tab' => $tab, 'rows' => $rows, 'filters' => $f, 'can' => $this->can($request, 'business')]);
    }

    public function create(Request $request, string $kind)
    {
        $this->allow($request, 'business', 'manage');

        return Inertia::render('Library/TradeForm', ['kind' => $kind, 'methods' => $this->methods()]);
    }

    public function store(Request $request, string $kind)
    {
        $this->allow($request, 'business', 'manage');
        $d = $request->validate([
            'party_id' => ['nullable', 'exists:lib_parties,id'], 'trade_date' => ['required', 'date', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.book_id' => ['required', 'exists:lib_books,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000'], 'items.*.price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'discount' => ['nullable', 'numeric', 'min:0'], 'paid' => ['nullable', 'numeric', 'min:0'], 'method_id' => ['nullable', 'exists:lib_terms,id'], 'note' => ['nullable', 'string', 'max:250'],
        ], ['items.required' => 'Add at least one book.']);

        try {
            $trade = $this->trader->create($d + ['kind' => $kind]);
        } catch (LibraryException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('lib.trades.show', $trade->id)->with('success', ($kind === 'sale' ? 'Sale ' : 'Purchase ') . "{$trade->no} saved.");
    }

    public function show(Request $request, Trade $trade)
    {
        $this->allow($request, 'business');
        $trade->load(['party:id,name,phone,address', 'items.book:id,title,code']);

        return Inertia::render('Library/Invoice', [
            'trade' => $trade->only(['id', 'no', 'kind', 'trade_date', 'subtotal', 'discount', 'total', 'paid', 'returned', 'note']) + ['due' => $trade->due, 'party' => $trade->party],
            'items' => $trade->items->map(fn ($i) => ['id' => $i->id, 'book' => $i->book?->title, 'code' => $i->book?->code, 'qty' => $i->qty, 'returned_qty' => $i->returned_qty, 'price' => (float) $i->price, 'amount' => (float) $i->amount]),
            'payments' => Payment::where('trade_id', $trade->id)->with('method:id,name')->orderBy('id')->get()->map(fn ($p) => ['id' => $p->id, 'no' => $p->no, 'date' => $p->paid_on->format('Y-m-d'), 'kind' => $p->kind, 'amount' => $p->amount, 'method' => $p->method?->name, 'note' => $p->note]),
            'returns' => LibReturn::where('trade_id', $trade->id)->orderBy('id')->get(['id', 'no', 'return_date', 'total', 'refunded']),
            'methods' => $this->methods(), 'can' => $this->can($request, 'business'),
            'school' => config('app.name'),
        ]);
    }

    public function pay(Request $request, Trade $trade)
    {
        $this->allow($request, 'business', 'manage');
        $d = $request->validate(['amount' => ['required', 'numeric', 'min:0.01'], 'method_id' => ['required', 'exists:lib_terms,id'], 'paid_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:250']]);

        return $this->attempt(fn () => $this->trader->pay($trade, (float) $d['amount'], (int) $d['method_id'], $d['paid_on'], $d['note'] ?? null), $trade->kind === 'sale' ? 'Payment collected.' : 'Payment made.');
    }

    public function giveBack(Request $request, Trade $trade)
    {
        $this->allow($request, 'business', 'manage');
        $d = $request->validate(['items' => ['required', 'array'], 'items.*' => ['nullable', 'integer', 'min:0', 'max:100000'], 'return_date' => ['required', 'date', 'before_or_equal:today'], 'refund' => ['nullable', 'numeric', 'min:0'], 'method_id' => ['nullable', 'exists:lib_terms,id'], 'note' => ['nullable', 'string', 'max:250']]);

        return $this->attempt(fn () => $this->trader->giveBack($trade, $d['items'], $d['return_date'], (float) ($d['refund'] ?? 0), $d['method_id'] ?? null, $d['note'] ?? null), 'Return saved; the stock is updated.');
    }

    /** Due & Payment Collection: invoices with something left to pay */
    public function dues(Request $request)
    {
        $this->allow($request, 'business');
        $side = $request->input('side') === 'payable' ? 'payable' : 'receivable';
        $search = trim((string) $request->input('search'));
        [$from, $to] = $this->from($request);
        $f = ['side' => $side, 'search' => $search, 'from' => $from, 'to' => $to];

        $q = $this->invoices($side === 'payable' ? 'purchase' : 'sale', $search, $from, $to, 'due')->with('party:id,name,phone')->orderBy('trade_date')->orderBy('id');
        $totalDue = $this->invoices($side === 'payable' ? 'purchase' : 'sale', $search, $from, $to, 'due')->selectRaw('coalesce(sum(total - returned - paid), 0) as d')->value('d');

        return Inertia::render('Library/Dues', [
            'side' => $side, 'filters' => $f, 'totalDue' => round((float) $totalDue, 2), 'methods' => $this->methods(), 'can' => $this->can($request, 'business'),
            'rows' => Lists::page($q, 15)->through(fn (Trade $t) => ['id' => $t->id, 'no' => $t->no, 'party' => $t->party?->name, 'phone' => $t->party?->phone, 'date' => $t->trade_date->format('Y-m-d'), 'total' => $t->total, 'returned' => $t->returned, 'paid' => $t->paid, 'due' => $t->due]),
        ]);
    }

    private function invoices(string $kind, string $search, string $from, string $to, string $status)
    {
        return Trade::query()->where('kind', $kind)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('no', 'like', "{$search}%")->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "{$search}%"))))
            ->when($from !== '', fn ($q) => $q->where('trade_date', '>=', $from))->when($to !== '', fn ($q) => $q->where('trade_date', '<=', $to))
            ->when($status === 'due', fn ($q) => $q->whereRaw('total - returned - paid > 0.004'))
            ->when($status === 'paid', fn ($q) => $q->whereRaw('total - returned - paid <= 0.004'));
    }

    private function methods()
    {
        return Term::where(['kind' => 'method', 'is_active' => true])->orderBy('name')->get(['id', 'name']);
    }
}
