<?php

namespace App\Services\Library;

use Illuminate\Support\Facades\DB;

/** The totals of the business library, worked out from the records themselves (never stored twice). */
final class Figures
{
    /** Profit and loss for a period (both dates optional: all time). */
    public static function profit(string $from = '', string $to = ''): array
    {
        $between = fn ($q, string $col) => $q->when($from !== '', fn ($w) => $w->where($col, '>=', $from))->when($to !== '', fn ($w) => $w->where($col, '<=', $to));

        $sales = (float) $between(DB::table('lib_trades')->where('kind', 'sale'), 'trade_date')->sum('total');
        $salesReturned = (float) $between(DB::table('lib_returns')->where('kind', 'sale'), 'return_date')->sum('total');
        $purchases = (float) $between(DB::table('lib_trades')->where('kind', 'purchase'), 'trade_date')->sum('total');
        $purchaseReturned = (float) $between(DB::table('lib_returns')->where('kind', 'purchase'), 'return_date')->sum('total');

        $cogs = (float) $between(DB::table('lib_trade_items as i')->join('lib_trades as t', 't.id', '=', 'i.trade_id')->where('t.kind', 'sale'), 't.trade_date')->sum(DB::raw('i.cost * i.qty'));
        $cogsBack = (float) $between(DB::table('lib_return_items as ri')->join('lib_returns as r', 'r.id', '=', 'ri.return_id')->join('lib_trade_items as i', 'i.id', '=', 'ri.item_id')->where('r.kind', 'sale'), 'r.return_date')->sum(DB::raw('i.cost * ri.qty'));

        $income = (float) $between(DB::table('lib_payments')->where('kind', 'income'), 'paid_on')->sum('amount');
        $expense = (float) $between(DB::table('lib_payments')->where('kind', 'expense'), 'paid_on')->sum('amount');
        $received = (float) $between(DB::table('lib_payments')->where('kind', 'sale'), 'paid_on')->sum('amount');

        $netSales = $sales - $salesReturned;
        $costOfSold = $cogs - $cogsBack;

        return array_map(fn ($v) => round($v, 2), [
            'sales' => $sales, 'sales_returned' => $salesReturned, 'net_sales' => $netSales, 'cost_of_sold' => $costOfSold, 'gross' => $netSales - $costOfSold,
            'other_income' => $income, 'expense' => $expense, 'net' => $netSales - $costOfSold + $income - $expense,
            'purchases' => $purchases, 'purchase_returned' => $purchaseReturned, 'received' => $received, 'income_total' => $received + $income,
        ]);
    }

    public static function receivable(): float
    {
        return round((float) DB::table('lib_trades')->where('kind', 'sale')->selectRaw('coalesce(sum(total - returned - paid), 0) as d')->value('d'), 2);
    }

    public static function payable(): float
    {
        return round((float) DB::table('lib_trades')->where('kind', 'purchase')->selectRaw('coalesce(sum(total - returned - paid), 0) as d')->value('d'), 2);
    }

    /** value of the books on the business shelf at what they cost */
    public static function stockValue(): float
    {
        return round((float) DB::table('lib_stocks as s')->join('lib_books as b', 'b.id', '=', 's.book_id')->where('s.scope', 'business')->sum(DB::raw('s.qty * b.purchase_price')), 2);
    }

    /** the last six months, oldest first: [{month, sales, purchases}] */
    public static function months(int $count = 6): array
    {
        $start = now()->startOfMonth()->subMonths($count - 1);
        $rows = DB::table('lib_trades')->where('trade_date', '>=', $start->toDateString())
            ->selectRaw("kind, substr(trade_date, 1, 7) as m, sum(total) as t")->groupBy('kind', 'm')->get()->groupBy('m');

        return collect(range(0, $count - 1))->map(function ($i) use ($start, $rows) {
            $m = $start->copy()->addMonths($i);
            $r = $rows->get($m->format('Y-m'), collect());

            return ['month' => $m->format('M y'), 'sales' => round((float) $r->firstWhere('kind', 'sale')?->t, 2), 'purchases' => round((float) $r->firstWhere('kind', 'purchase')?->t, 2)];
        })->all();
    }
}
