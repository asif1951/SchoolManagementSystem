<?php

namespace App\Http\Controllers\Library;

use App\Models\Library\Book;
use App\Models\Library\Distribution;
use App\Models\Library\Payment;
use App\Models\Library\Stock;
use App\Models\Library\Transfer;
use App\Services\Library\Figures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** The two library dashboards. */
class DashboardController extends LibraryController
{
    public function show(Request $request, string $scope)
    {
        $scope = $this->scoped($scope);
        $this->allow($request, $scope);

        $flag = $scope === 'school' ? 'in_school' : 'in_business';
        $qty = '(select coalesce(qty, 0) from lib_stocks s where s.book_id = lib_books.id and s.scope = ?)';
        $low = Book::query()->withStock($scope)->where($flag, true)->where('is_active', true)->whereRaw($qty . ' <= lib_books.low_stock', [$scope])->orderByRaw($qty, [$scope])->limit(8)->get()
            ->map(fn (Book $b) => ['id' => $b->id, 'title' => $b->title, 'code' => $b->code, 'stock' => (int) $b->stock, 'low' => $b->low_stock]);

        $common = [
            'scope' => $scope, 'low' => $low, 'can' => $this->can($request, $scope),
            'pending' => $request->user()->canDo('library.approve') ? Transfer::where('status', 'pending')->count() : 0,
            'titles' => Book::where($flag, true)->count(),
            'copies' => (int) Stock::where('scope', $scope)->sum('qty'),
        ];

        return Inertia::render('Library/Dashboard', $common + ($scope === 'school' ? $this->school() : $this->business()));
    }

    private function school(): array
    {
        $by = Distribution::query()->selectRaw('status, coalesce(sum(qty), 0) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'cards' => ['distributed' => (int) $by->sum(), 'with_students' => (int) ($by['issued'] ?? 0), 'returned' => (int) ($by['returned'] ?? 0), 'damaged' => (int) ($by['damaged'] ?? 0), 'lost' => (int) ($by['lost'] ?? 0)],
            'chart' => Distribution::query()->join('classes', 'classes.id', '=', 'lib_distributions.class_id')->selectRaw('classes.class_name as label, sum(lib_distributions.qty) as n')->groupBy('classes.class_name')->orderByDesc('n')->limit(8)->get()->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->n]),
            'recent' => Distribution::with(['book:id,title', 'student:id,student_name'])->orderByDesc('id')->limit(8)->get()->map(fn ($d) => ['id' => $d->id, 'no' => $d->no, 'student' => $d->student?->student_name, 'book' => $d->book?->title, 'status' => $d->status, 'date' => $d->given_on->format('Y-m-d')]),
        ];
    }

    private function business(): array
    {
        $p = Figures::profit();

        return [
            'cards' => ['stock_value' => Figures::stockValue(), 'purchases' => $p['purchases'] - $p['purchase_returned'], 'sales' => $p['net_sales'], 'income' => $p['income_total'], 'expense' => $p['expense'], 'due' => Figures::receivable(), 'payable' => Figures::payable(), 'net' => $p['net']],
            'chart' => Figures::months(),
            'recent' => Payment::with(['party:id,name', 'method:id,name'])->orderByDesc('id')->limit(8)->get()->map(fn ($x) => ['id' => $x->id, 'no' => $x->no, 'kind' => $x->kind, 'direction' => $x->direction, 'amount' => $x->amount, 'party' => $x->party?->name, 'date' => $x->paid_on->format('Y-m-d')]),
        ];
    }
}
