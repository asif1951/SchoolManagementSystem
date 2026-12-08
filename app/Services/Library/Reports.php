<?php

namespace App\Services\Library;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Every report of the two libraries. build() gives: title, columns [{key,label,type}], a query (or ready rows)
 * and a summary. Types: text · int · money · date.
 */
final class Reports
{
    public const LIST = [
        'school' => [
            'stock' => 'Book Stock Report', 'class' => 'Class-wise Distribution', 'student' => 'Student-wise Distribution',
            'returns' => 'Book Return Report', 'damaged' => 'Damaged & Lost Books', 'history' => 'Distribution & Stock History',
        ],
        'business' => [
            'purchases' => 'Purchase Report', 'sales' => 'Sales Report', 'stock' => 'Stock Report', 'income' => 'Income Report', 'expense' => 'Expense Report',
            'collection' => 'Due Collection Report', 'profit' => 'Profit & Loss Report', 'suppliers' => 'Supplier Report', 'customers' => 'Customer Report',
        ],
    ];

    private const C = ['text' => 'text', 'int' => 'int', 'money' => 'money', 'date' => 'date'];

    private static function col(string $key, string $label, string $type = 'text'): array
    {
        return compact('key', 'label', 'type');
    }

    public static function build(string $scope, string $key, array $f): ?array
    {
        if (! isset(self::LIST[$scope][$key])) {
            return null;
        }
        $r = $scope . '_' . $key;
        $out = self::$r($f);
        $out['title'] = self::LIST[$scope][$key];

        return $out;
    }

    private static function range(Builder $q, string|\Illuminate\Contracts\Database\Query\Expression $col, array $f): Builder
    {
        return $q->when($f['from'] !== '', fn ($w) => $w->where($col, '>=', $f['from']))->when($f['to'] !== '', fn ($w) => $w->where($col, '<=', $f['to']));
    }

    private static function like(Builder $q, array $cols, array $f): Builder
    {
        return $q->when($f['search'] !== '', fn ($w) => $w->where(function ($x) use ($cols, $f) {
            foreach ($cols as $c) {
                $x->orWhere($c, 'like', "%{$f['search']}%");
            }
        }));
    }

    private static function totals(Builder $q, array $sums): array
    {
        $sel = collect($sums)->map(fn ($expr, $k) => "coalesce(sum($expr), 0) as $k")->implode(', ');
        $row = (array) (clone $q)->reorder()->selectRaw($sel)->first();

        return $row;
    }

    /* ---------- school ---------- */

    private static function school_stock(array $f): array
    {
        $sub = fn ($status) => "(select coalesce(sum(d.qty), 0) from lib_distributions d where d.book_id = b.id and d.status = '$status')";
        $q = DB::table('lib_books as b')->where('b.in_school', true)->leftJoin('lib_stocks as s', fn ($j) => $j->on('s.book_id', '=', 'b.id')->where('s.scope', 'school'))
            ->leftJoin('lib_terms as c', 'c.id', '=', 'b.category_id')
            ->select('b.code', 'b.title', 'b.class_name', 'c.name as category')
            ->selectRaw('(select coalesce(sum(r.qty), 0) from lib_receives r where r.book_id = b.id) as received')
            ->selectRaw('(select coalesce(sum(d.qty), 0) from lib_distributions d where d.book_id = b.id) as given')
            ->selectRaw($sub('returned') . ' as returned')->selectRaw($sub('damaged') . ' as damaged')->selectRaw($sub('lost') . ' as lost')
            ->selectRaw('coalesce(s.qty, 0) as stock')->orderBy('b.title');
        $q = self::like($q, ['b.title', 'b.code', 'b.isbn'], $f);

        return ['columns' => [self::col('code', 'Code'), self::col('title', 'Book'), self::col('class_name', 'Class'), self::col('category', 'Category'), self::col('received', 'Received', 'int'), self::col('given', 'Given', 'int'), self::col('returned', 'Returned', 'int'), self::col('damaged', 'Damaged', 'int'), self::col('lost', 'Lost', 'int'), self::col('stock', 'In stock', 'int')],
            'query' => $q, 'summary' => self::summary(DB::table('lib_stocks')->where('scope', 'school'), ['Copies in stock' => 'qty'], 'int')];
    }

    private static function school_class(array $f): array
    {
        $q = DB::table('lib_distributions as d')->join('classes as c', 'c.id', '=', 'd.class_id')
            ->selectRaw("c.class_name as class_name, d.session as session, count(distinct d.student_id) as students, sum(d.qty) as books, sum(case when d.status = 'issued' then d.qty else 0 end) as held, sum(case when d.status = 'returned' then d.qty else 0 end) as returned, sum(case when d.status in ('damaged','lost') then d.qty else 0 end) as gone")
            ->groupBy('c.class_name', 'd.session')->orderByDesc('d.session')->orderByClass('c.class_name');
        $q = self::like(self::range($q, 'd.given_on', $f), ['c.class_name'], $f);

        return ['columns' => [self::col('class_name', 'Class'), self::col('session', 'Session'), self::col('students', 'Students', 'int'), self::col('books', 'Books given', 'int'), self::col('held', 'With students', 'int'), self::col('returned', 'Returned', 'int'), self::col('gone', 'Damaged / lost', 'int')], 'query' => $q, 'summary' => []];
    }

    private static function school_student(array $f): array
    {
        $q = DB::table('lib_distributions as d')->join('students as s', 's.id', '=', 'd.student_id')->join('lib_books as b', 'b.id', '=', 'd.book_id')->leftJoin('classes as c', 'c.id', '=', 'd.class_id')
            ->select('s.student_name', 's.student_id as sid', 'c.class_name', 'c.section', 'b.title', 'd.qty', 'd.given_on', 'd.status', 'd.no')->orderByDesc('d.given_on')->orderByDesc('d.id');
        $q = self::like(self::range($q, 'd.given_on', $f), ['s.student_name', 's.student_id', 'b.title', 'd.no'], $f);

        return ['columns' => [self::col('no', 'No'), self::col('given_on', 'Date', 'date'), self::col('student_name', 'Student'), self::col('sid', 'ID'), self::col('class_name', 'Class'), self::col('section', 'Section'), self::col('title', 'Book'), self::col('qty', 'Qty', 'int'), self::col('status', 'Status')],
            'query' => $q, 'summary' => []];
    }

    private static function school_returns(array $f): array
    {
        $q = DB::table('lib_distributions as d')->join('students as s', 's.id', '=', 'd.student_id')->join('lib_books as b', 'b.id', '=', 'd.book_id')->where('d.status', 'returned')
            ->select('d.no', 'd.closed_on', 's.student_name', 's.student_id as sid', 'b.title', 'd.qty', 'd.given_on')->orderByDesc('d.closed_on')->orderByDesc('d.id');
        $q = self::like(self::range($q, 'd.closed_on', $f), ['s.student_name', 's.student_id', 'b.title', 'd.no'], $f);

        return ['columns' => [self::col('no', 'No'), self::col('closed_on', 'Returned on', 'date'), self::col('student_name', 'Student'), self::col('sid', 'ID'), self::col('title', 'Book'), self::col('qty', 'Qty', 'int'), self::col('given_on', 'Given on', 'date')],
            'query' => $q, 'summary' => self::summary(self::range(DB::table('lib_distributions')->where('status', 'returned'), 'closed_on', $f), ['Books returned' => 'qty'], 'int')];
    }

    private static function school_damaged(array $f): array
    {
        $a = DB::table('lib_distributions as d')->join('students as s', 's.id', '=', 'd.student_id')->join('lib_books as b', 'b.id', '=', 'd.book_id')->whereIn('d.status', ['damaged', 'lost'])
            ->selectRaw('d.closed_on as at, b.title as title, d.status as kind, d.qty as qty, s.student_name as person, d.note as note');
        $a = self::range($a, 'd.closed_on', $f);
        $b = DB::table('lib_movements as m')->join('lib_books as bk', 'bk.id', '=', 'm.book_id')->where('m.scope', 'school')->whereIn('m.kind', ['damaged', 'lost'])->where('m.change', '<', 0)
            ->selectRaw("substr(m.created_at, 1, 10) as at, bk.title as title, m.kind as kind, -m.change as qty, 'From stock' as person, m.note as note");
        $b = self::range($b, DB::raw('substr(m.created_at, 1, 10)'), $f);
        $q = DB::query()->fromSub($a->unionAll($b), 'u')->orderByDesc('at');
        $q = self::like($q, ['title', 'person'], $f);

        return ['columns' => [self::col('at', 'Date', 'date'), self::col('title', 'Book'), self::col('kind', 'Kind'), self::col('qty', 'Qty', 'int'), self::col('person', 'Student / source'), self::col('note', 'Note')], 'query' => $q, 'summary' => []];
    }

    private static function school_history(array $f): array
    {
        $q = DB::table('lib_movements as m')->join('lib_books as b', 'b.id', '=', 'm.book_id')->where('m.scope', 'school')
            ->select('m.created_at', 'b.title', 'm.kind', 'm.change', 'm.balance', 'm.ref', 'm.note')->orderByDesc('m.id');
        $q = self::like(self::range($q, DB::raw('substr(m.created_at, 1, 10)'), $f), ['b.title', 'm.ref'], $f);

        return ['columns' => [self::col('created_at', 'When'), self::col('title', 'Book'), self::col('kind', 'What'), self::col('change', 'Change', 'int'), self::col('balance', 'Balance', 'int'), self::col('ref', 'Ref'), self::col('note', 'Note')], 'query' => $q, 'summary' => []];
    }

    /* ---------- business ---------- */

    private static function trades(string $kind, array $f): array
    {
        $q = DB::table('lib_trades as t')->leftJoin('lib_parties as p', 'p.id', '=', 't.party_id')->where('t.kind', $kind)
            ->selectRaw('t.no, t.trade_date, coalesce(p.name, ?) as party, t.total, t.discount, t.returned, t.paid, (t.total - t.returned - t.paid) as due', [$kind === 'sale' ? 'Walk-in' : '-'])->orderByDesc('t.trade_date')->orderByDesc('t.id');
        $q = self::like(self::range($q, 't.trade_date', $f), ['t.no', 'p.name'], $f);
        $name = $kind === 'sale' ? 'Customer' : 'Supplier';

        return ['columns' => [self::col('no', 'Invoice'), self::col('trade_date', 'Date', 'date'), self::col('party', $name), self::col('total', 'Total', 'money'), self::col('discount', 'Discount', 'money'), self::col('returned', 'Returned', 'money'), self::col('paid', 'Paid', 'money'), self::col('due', 'Due', 'money')],
            'query' => $q, 'summary' => self::summary(self::range(self::like(DB::table('lib_trades as t')->leftJoin('lib_parties as p', 'p.id', '=', 't.party_id')->where('t.kind', $kind), ['t.no', 'p.name'], $f), 't.trade_date', $f), ['Total' => 't.total', 'Returned' => 't.returned', 'Paid' => 't.paid', 'Due' => '(t.total - t.returned - t.paid)'], 'money')];
    }

    private static function business_purchases(array $f): array
    {
        return self::trades('purchase', $f);
    }

    private static function business_sales(array $f): array
    {
        return self::trades('sale', $f);
    }

    private static function business_stock(array $f): array
    {
        $q = DB::table('lib_books as b')->where('b.in_business', true)->leftJoin('lib_stocks as s', fn ($j) => $j->on('s.book_id', '=', 'b.id')->where('s.scope', 'business'))
            ->selectRaw('b.code, b.title, b.purchase_price, b.sale_price, coalesce(s.qty, 0) as stock, coalesce(s.qty, 0) * b.purchase_price as cost_value, coalesce(s.qty, 0) * b.sale_price as sale_value, (coalesce(s.qty, 0) <= b.low_stock) as low')->orderBy('b.title');
        $q = self::like($q, ['b.title', 'b.code', 'b.isbn'], $f);

        return ['columns' => [self::col('code', 'Code'), self::col('title', 'Book'), self::col('purchase_price', 'Cost', 'money'), self::col('sale_price', 'Price', 'money'), self::col('stock', 'In stock', 'int'), self::col('cost_value', 'Value at cost', 'money'), self::col('sale_value', 'Value at price', 'money')],
            'query' => $q, 'summary' => ['Value of the stock at cost' => ['money', Figures::stockValue()]]];
    }

    private static function payments(string $kind, array $f, string $partyLabel): array
    {
        $kinds = $kind === 'income' ? ['sale', 'income'] : ['expense'];
        $q = DB::table('lib_payments as p')->leftJoin('lib_terms as h', 'h.id', '=', 'p.term_id')->leftJoin('lib_terms as m', 'm.id', '=', 'p.method_id')->leftJoin('lib_parties as c', 'c.id', '=', 'p.party_id')->whereIn('p.kind', $kinds)
            ->select('p.no', 'p.paid_on', 'p.kind', 'h.name as head', 'c.name as party', 'm.name as method', 'p.amount', 'p.note')->orderByDesc('p.paid_on')->orderByDesc('p.id');
        $q = self::like(self::range($q, 'p.paid_on', $f), ['p.no', 'p.note', 'h.name', 'c.name'], $f);

        return ['columns' => [self::col('no', 'No'), self::col('paid_on', 'Date', 'date'), self::col('kind', 'Kind'), self::col('head', 'Head'), self::col('party', $partyLabel), self::col('method', 'Method'), self::col('amount', 'Amount', 'money'), self::col('note', 'Note')],
            'query' => $q, 'summary' => self::summary(self::range(self::like(DB::table('lib_payments as p')->leftJoin('lib_terms as h', 'h.id', '=', 'p.term_id')->leftJoin('lib_parties as c', 'c.id', '=', 'p.party_id')->whereIn('p.kind', $kinds), ['p.no', 'p.note', 'h.name', 'c.name'], $f), 'p.paid_on', $f), ['Total' => 'p.amount'], 'money')];
    }

    private static function business_income(array $f): array
    {
        return self::payments('income', $f, 'Customer');
    }

    private static function business_expense(array $f): array
    {
        return self::payments('expense', $f, 'Paid to');
    }

    /** money that came in (or went out) after the invoice's first payment: the dues that were collected or settled */
    private static function business_collection(array $f): array
    {
        $q = DB::table('lib_payments as p')->join('lib_trades as t', 't.id', '=', 'p.trade_id')->leftJoin('lib_parties as c', 'c.id', '=', 'p.party_id')->leftJoin('lib_terms as m', 'm.id', '=', 'p.method_id')
            ->whereIn('p.kind', ['sale', 'purchase'])->whereRaw('p.id <> (select min(p2.id) from lib_payments p2 where p2.trade_id = t.id)')
            ->select('p.no', 'p.paid_on', 't.no as invoice', 'p.kind', 'c.name as party', 'm.name as method', 'p.amount')->orderByDesc('p.paid_on')->orderByDesc('p.id');
        $q = self::like(self::range($q, 'p.paid_on', $f), ['p.no', 't.no', 'c.name'], $f);

        return ['columns' => [self::col('no', 'No'), self::col('paid_on', 'Date', 'date'), self::col('invoice', 'Invoice'), self::col('kind', 'Kind'), self::col('party', 'Party'), self::col('method', 'Method'), self::col('amount', 'Amount', 'money')], 'query' => $q, 'summary' => []];
    }

    private static function business_profit(array $f): array
    {
        $p = Figures::profit($f['from'], $f['to']);
        $rows = [
            ['item' => 'Sales', 'amount' => $p['sales']], ['item' => 'Less: sales returns', 'amount' => -$p['sales_returned']], ['item' => 'Net sales', 'amount' => $p['net_sales'], 'bold' => true],
            ['item' => 'Less: cost of the books sold', 'amount' => -$p['cost_of_sold']], ['item' => 'Gross profit', 'amount' => $p['gross'], 'bold' => true],
            ['item' => 'Add: other income', 'amount' => $p['other_income']], ['item' => 'Less: expenses', 'amount' => -$p['expense']], ['item' => 'Net profit / (loss)', 'amount' => $p['net'], 'bold' => true],
            ['item' => 'For information: purchases made (kept as stock)', 'amount' => $p['purchases'] - $p['purchase_returned']],
        ];

        return ['columns' => [self::col('item', 'Item'), self::col('amount', 'Amount', 'money')], 'rows' => $rows, 'summary' => ['Net profit / (loss)' => ['money', $p['net']]]];
    }

    private static function parties(string $kind, array $f): array
    {
        $tk = $kind === 'supplier' ? 'purchase' : 'sale';
        $s = fn ($expr) => "(select coalesce(sum($expr), 0) from lib_trades t where t.party_id = p.id and t.kind = '$tk')";
        $q = DB::table('lib_parties as p')->where('p.kind', $kind)->select('p.name', 'p.phone', 'p.party_type')
            ->selectRaw($s('1') . ' as invoices')->selectRaw($s('t.total - t.returned') . ' as business')->selectRaw($s('t.paid') . ' as paid')->selectRaw($s('t.total - t.returned - t.paid') . ' as due')->orderBy('p.name');
        $q = self::like($q, ['p.name', 'p.phone'], $f);

        return ['columns' => [self::col('name', 'Name'), self::col('phone', 'Phone'), self::col('party_type', 'Type'), self::col('invoices', 'Invoices', 'int'), self::col('business', 'Business', 'money'), self::col('paid', 'Paid', 'money'), self::col('due', 'Due', 'money')],
            'query' => $q, 'summary' => [$kind === 'supplier' ? 'We owe suppliers' : 'Customers owe us' => ['money', $kind === 'supplier' ? Figures::payable() : Figures::receivable()]]];
    }

    private static function business_suppliers(array $f): array
    {
        return self::parties('supplier', $f);
    }

    private static function business_customers(array $f): array
    {
        return self::parties('customer', $f);
    }

    /** $sums: label => column (summed from $q) */
    private static function summary(Builder $q, array $sums, string $type): array
    {
        $sel = collect(array_values($sums))->map(fn ($e, $i) => "coalesce(sum($e), 0) as s$i")->implode(', ');
        $row = (array) $q->selectRaw($sel)->first();
        $out = [];
        $i = 0;
        foreach ($sums as $label => $e) {
            $out[$label] = [$type, $row['s' . $i++]];
        }

        return $out;
    }
}
