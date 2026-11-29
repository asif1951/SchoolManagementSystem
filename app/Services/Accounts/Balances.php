<?php

namespace App\Services\Accounts;

use App\Models\Accounts\Account;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use Illuminate\Support\Facades\DB;

/**
 * Balances, always worked out from the journal lines of one fiscal year: opening balance (the year's opening entries,
 * plus anything before the asked start date), debits and credits, and the balance signed by the account's type. Nothing
 * is stored as a running balance.
 */
class Balances
{
    /**
     * @param  array<int,int>|null  $accountIds  every account with a movement when not given
     * @param  array{from?:string, to?:string, student_id?:int, employee_id?:int}  $f
     * @return array<int,array{opening:string, debit:string, credit:string, balance:string}>  account id => figures;
     *         opening and balance are positive on the account's normal side
     */
    public function of(FiscalYear $year, ?array $accountIds = null, array $f = []): array
    {
        $from = $f['from'] ?? null;
        // the reversal of an opening entry belongs to the opening balance too, or a corrected opening would count twice
        $opening = 'e.voucher_type = \'opening\' OR COALESCE(x.voucher_type, \'\') = \'opening\'';
        $before = $from ? "({$opening} OR e.date < ?)" : "({$opening})";
        $bind = $from ? [$from, $from, $from] : [];          // the condition appears three times below
        // sums in whole paisa: no rounding can creep in
        $paisa = fn (string $column) => "CAST(l.{$column} * 100 AS SIGNED)";

        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->leftJoin('journal_entries as x', 'x.id', '=', 'e.reversed_entry_id')
            ->where('e.fiscal_year_id', $year->id)->whereIn('e.status', JournalEntry::COUNTED)
            ->when($accountIds !== null, fn ($q) => $q->whereIn('l.account_id', $accountIds))
            ->when($f['to'] ?? null, fn ($q, $to) => $q->where(fn ($w) => $w->where('e.date', '<=', $to)->orWhere('e.voucher_type', 'opening')))
            ->when($f['student_id'] ?? null, fn ($q, $id) => $q->where('l.student_id', $id))
            ->when($f['employee_id'] ?? null, fn ($q, $id) => $q->where('l.employee_id', $id))
            ->groupBy('l.account_id')
            ->selectRaw("l.account_id,
                SUM(CASE WHEN {$before} THEN {$paisa('debit')} - {$paisa('credit')} ELSE 0 END) AS opening,
                SUM(CASE WHEN {$before} THEN 0 ELSE {$paisa('debit')} END) AS debit,
                SUM(CASE WHEN {$before} THEN 0 ELSE {$paisa('credit')} END) AS credit", $bind)
            ->get()->keyBy('account_id');

        $types = Account::query()->whereIn('id', $accountIds ?? $rows->keys())->pluck('type', 'id');
        $out = [];

        foreach ($types as $id => $type) {
            $r = $rows[$id] ?? null;
            $sign = Account::TYPES[$type] ? 1 : -1;
            $opening = (int) ($r->opening ?? 0);
            $debit = (int) ($r->debit ?? 0);
            $credit = (int) ($r->credit ?? 0);

            $out[$id] = ['opening' => self::taka($sign * $opening), 'debit' => self::taka($debit), 'credit' => self::taka($credit), 'balance' => self::taka($sign * ($opening + $debit - $credit))];
        }

        return $out;
    }

    public static function taka(int $paisa): string
    {
        return ($paisa < 0 ? '-' : '') . sprintf('%d.%02d', intdiv(abs($paisa), 100), abs($paisa) % 100);
    }
}
