<?php

namespace App\Http\Controllers\Library;

use App\Models\Library\Book;
use App\Models\Library\Movement;
use App\Models\Library\Receive;
use App\Models\Library\Term;
use App\Services\Library\Inventory;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** What is on the shelf of each library, every change to it, and (school) books received. */
class StockController extends LibraryController
{
    public const KINDS = [
        'receive' => 'Received', 'distribute' => 'Given to student', 'return' => 'Taken back', 'damaged' => 'Damaged', 'lost' => 'Lost',
        'purchase' => 'Purchase', 'purchase_return' => 'Purchase return', 'sale' => 'Sale', 'sale_return' => 'Sale return',
        'transfer_in' => 'Transfer in', 'transfer_out' => 'Transfer out', 'adjust' => 'Adjustment',
    ];

    public function index(Request $request, string $scope)
    {
        $scope = $this->scoped($scope);
        $this->allow($request, $scope);

        $tab = in_array($request->input('tab'), ['stock', 'ledger', 'receives'], true) && ! ($request->input('tab') === 'receives' && $scope !== 'school') ? $request->input('tab') : 'stock';
        [$from, $to] = $this->from($request);
        $search = trim((string) $request->input('search'));
        $f = ['tab' => $tab, 'search' => $search, 'from' => $from, 'to' => $to, 'level' => in_array($request->input('level'), ['low', 'out', 'in'], true) ? (string) $request->input('level') : '', 'kind' => array_key_exists((string) $request->input('kind'), self::KINDS) ? (string) $request->input('kind') : '', 'source' => array_key_exists((string) $request->input('source'), Receive::SOURCES) ? (string) $request->input('source') : ''];
        $qty = '(select coalesce(qty, 0) from lib_stocks s where s.book_id = lib_books.id and s.scope = ?)';

        $data = match ($tab) {
            'ledger' => Lists::page(Movement::query()->with('book:id,title,code')->where('scope', $scope)
                ->when($search !== '', fn ($q) => $q->whereHas('book', fn ($b) => $b->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "{$search}%"))->orWhere('ref', 'like', "{$search}%"))
                ->when($f['kind'] !== '', fn ($q) => $q->where('kind', $f['kind']))
                ->when($from !== '', fn ($q) => $q->where('created_at', '>=', $from . ' 00:00:00'))
                ->when($to !== '', fn ($q) => $q->where('created_at', '<=', $to . ' 23:59:59'))
                ->orderByDesc('id'), 20)->through(fn (Movement $m) => ['id' => $m->id, 'at' => $m->created_at->format('Y-m-d H:i'), 'book' => $m->book?->title, 'code' => $m->book?->code, 'kind' => $m->kind, 'change' => $m->change, 'balance' => $m->balance, 'ref' => $m->ref, 'note' => $m->note]),
            'receives' => Lists::page(Receive::query()->with('book:id,title,code')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereHas('book', fn ($b) => $b->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "{$search}%"))->orWhere('from_name', 'like', "%{$search}%")->orWhere('no', 'like', "{$search}%")))
                ->when($f['source'] !== '', fn ($q) => $q->where('source', $f['source']))
                ->when($from !== '', fn ($q) => $q->where('received_on', '>=', $from))
                ->when($to !== '', fn ($q) => $q->where('received_on', '<=', $to))
                ->orderByDesc('received_on')->orderByDesc('id'), 15)->through(fn (Receive $r) => ['id' => $r->id, 'no' => $r->no, 'date' => $r->received_on->format('Y-m-d'), 'book' => $r->book?->title, 'code' => $r->book?->code, 'qty' => $r->qty, 'source' => $r->source, 'from_name' => $r->from_name, 'note' => $r->note]),
            default => Lists::page(Book::query()->withStock($scope)->where($scope === 'school' ? 'in_school' : 'in_business', true)
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "{$search}%")->orWhere('isbn', 'like', "{$search}%")))
                ->when($f['level'] === 'low', fn ($q) => $q->whereRaw($qty . ' <= lib_books.low_stock', [$scope]))
                ->when($f['level'] === 'out', fn ($q) => $q->whereRaw($qty . ' = 0', [$scope]))
                ->when($f['level'] === 'in', fn ($q) => $q->whereRaw($qty . ' > 0', [$scope]))
                ->orderBy('title'), 15)->through(fn (Book $b) => ['id' => $b->id, 'code' => $b->code, 'title' => $b->title, 'class_name' => $b->class_name, 'low_stock' => $b->low_stock, 'stock' => (int) $b->stock, 'price' => $b->purchase_price, 'is_active' => $b->is_active]),
        };

        return Inertia::render('Library/Stock', [
            'scope' => $scope, 'tab' => $tab, 'rows' => $data, 'filters' => $f, 'kinds' => self::KINDS, 'sources' => Receive::SOURCES,
            'can' => $this->can($request, $scope),
        ]);
    }

    /** damaged / lost / a count that was wrong */
    public function adjust(Request $request, string $scope)
    {
        $scope = $this->scoped($scope);
        $this->allow($request, $scope, 'manage');
        $d = $request->validate(['book_id' => ['required', 'exists:lib_books,id'], 'mode' => ['required', 'in:damaged,lost,add,remove'], 'qty' => ['required', 'integer', 'min:1', 'max:1000000'], 'note' => ['nullable', 'string', 'max:200']]);

        return $this->attempt(function () use ($scope, $d) {
            DB::transaction(function () use ($scope, $d) {
                $kind = in_array($d['mode'], ['damaged', 'lost'], true) ? $d['mode'] : 'adjust';
                Inventory::move((int) $d['book_id'], $scope, $kind, $d['mode'] === 'add' ? $d['qty'] : -$d['qty'], null, $d['note'] ?? null);
            });
        }, 'Stock updated.');
    }

    public function receive(Request $request, string $scope)
    {
        abort_unless($scope === 'school', 404);
        $this->allow($request, 'school', 'manage');
        $d = $request->validate([
            'book_id' => ['required', 'exists:lib_books,id'], 'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'source' => ['required', 'in:' . implode(',', array_keys(Receive::SOURCES))], 'from_name' => ['nullable', 'string', 'max:150'],
            'received_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:200'],
        ]);

        return $this->attempt(function () use ($d) {
            DB::transaction(function () use ($d) {
                $r = Receive::create($d + ['user_id' => auth()->id()]);
                Inventory::number($r, 'RCV');
                Book::whereKey($d['book_id'])->update(['in_school' => true]);
                Inventory::move((int) $d['book_id'], 'school', 'receive', (int) $d['qty'], $r->no);
            });
        }, 'Books received and added to the stock.');
    }
}
