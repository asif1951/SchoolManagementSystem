<?php

namespace App\Services\Accounts;

use App\Models\Accounts\Account;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Fiscal years: making them, the one that is active, opening balances and closing a year into the next. */
class Years
{
    public function __construct(private Posting $posting)
    {
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function hasEntries(FiscalYear $y): bool
    {
        return JournalEntry::where('fiscal_year_id', $y->id)->exists();
    }

    /** @param array{name:string, starts_on:string, ends_on:string} $d */
    public function save(FiscalYear $year, array $d, User $by): FiscalYear
    {
        return DB::transaction(function () use ($year, $d, $by) {
            FiscalYear::query()->lockForUpdate()->get(['id']);
            $year = $year->exists ? FiscalYear::findOrFail($year->id) : $year;
            $before = $year->exists ? $year->getAttributes() : null;

            if ($year->exists) {
                ! $year->isClosed() || $this->fail('name', 'A closed year cannot be changed.');
                $moved = $year->starts_on->toDateString() !== $d['starts_on'] || $year->ends_on->toDateString() !== $d['ends_on'];
                ! $moved || ! $this->hasEntries($year) || $this->fail('starts_on', 'This year has entries, so its dates cannot change.');
            }

            $months = Carbon::parse($d['starts_on'])->diffInMonths($d['ends_on']);
            $months <= 24 || $this->fail('ends_on', 'A fiscal year cannot be longer than two years.');
            $other = FiscalYear::where('id', '!=', (int) $year->id)->where('starts_on', '<=', $d['ends_on'])->where('ends_on', '>=', $d['starts_on'])->first();
            ! $other || $this->fail('starts_on', "These dates overlap the fiscal year {$other->name}.");
            $closed = FiscalYear::whereNotNull('closed_at')->max('ends_on');
            ! $closed || $d['starts_on'] > substr((string) $closed, 0, 10) || $this->fail('starts_on', 'A year cannot be added before a closed year.');

            $year->fill($d)->save();
            FiscalYear::where('is_active', true)->exists() || $year->forceFill(['is_active' => true])->save();
            Audit::saved($year, 'acc.year_saved', $before, $by);

            return $year;
        });
    }

    public function activate(FiscalYear $year, User $by): void
    {
        DB::transaction(function () use ($year, $by) {
            FiscalYear::query()->lockForUpdate()->get(['id']);
            $year = FiscalYear::findOrFail($year->id);
            ! $year->isClosed() || $this->fail('year', 'A closed year cannot be the active one.');
            FiscalYear::where('id', '!=', $year->id)->update(['is_active' => false]);
            $year->forceFill(['is_active' => true])->save();
            AuditLog::record($year, 'acc.year_active', ['name' => $year->name], $by->id);
        });
    }

    public function delete(FiscalYear $year, User $by): void
    {
        ! $year->isClosed() && ! $this->hasEntries($year) || $this->fail('year', 'A year with entries is kept.');

        DB::transaction(function () use ($year, $by) {
            Audit::deleted($year, 'acc.year_deleted', $by);
            DB::table('voucher_sequences')->where('fiscal_year_id', $year->id)->delete();
            $year->delete();
        });
    }

    // ---- opening balances ------------------------------------------------------------------------------------------

    private function standing(string $key): ?JournalEntry
    {
        return JournalEntry::with('lines')->where('posting_key', $key)->where('status', 'posted')->first();
    }

    /**
     * The opening balances of a year.
     *
     * @return array{source:string, voucher:?string, lines:array<int,array{debit:string, credit:string}>}  source: carried | entered | none
     */
    public function opening(FiscalYear $year): array
    {
        $carried = $this->standing("year-open:{$year->id}");
        $entry = $carried ?? $this->standing("opening:{$year->id}");
        $sums = [];

        foreach ($entry?->lines ?? [] as $l) {
            $sums[$l->account_id] = ($sums[$l->account_id] ?? 0) + (int) round($l->debit * 100) - (int) round($l->credit * 100);
        }

        return ['source' => $carried ? 'carried' : ($entry ? 'entered' : 'none'), 'voucher' => $entry?->voucher_no,
            'lines' => array_map(fn ($n) => ['debit' => $n > 0 ? Balances::taka($n) : '', 'credit' => $n < 0 ? Balances::taka(-$n) : ''], $sums)];
    }

    /**
     * Enter (or correct) the opening balances of a year. A correction reverses the earlier opening entry and posts a new
     * one; all zero simply cancels it.
     *
     * @param  array<int,array{account:int, debit:mixed, credit:mixed}>  $rows
     */
    public function saveOpening(FiscalYear $year, array $rows, User $by): ?JournalEntry
    {
        $rows = array_values(array_filter($rows, fn ($r) => (float) ($r['debit'] ?? 0) != 0.0 || (float) ($r['credit'] ?? 0) != 0.0));
        count(array_unique(array_column($rows, 'account'))) === count($rows) || $this->fail('ledger', 'An account is listed twice.');

        return DB::transaction(function () use ($year, $rows, $by) {
            $year = FiscalYear::lockForUpdate()->findOrFail($year->id);
            ! $year->isClosed() || $this->fail('ledger', "The fiscal year {$year->name} is closed.");
            ! $this->standing("year-open:{$year->id}") || $this->fail('ledger', 'These opening balances were carried forward by closing the year before, so they cannot be typed over.');
            $start = $year->starts_on->toDateString();

            if ($old = $this->standing("opening:{$year->id}")) {
                $this->posting->reverse($old, $by, 'Opening balances corrected', $start);
            }

            $entry = $rows ? $this->posting->record(['type' => 'opening', 'date' => $start, 'narration' => "Opening balances {$year->name}", 'source' => $year, 'key' => "opening:{$year->id}", 'lines' => $rows], $by) : null;
            AuditLog::record($year, 'acc.opening_saved', ['voucher' => $entry?->voucher_no], $by->id);

            return $entry;
        });
    }

    // ---- closing ---------------------------------------------------------------------------------------------------

    /** what still stands in the way of closing a year, in words; empty when it can be closed */
    public function blockers(FiscalYear $year): array
    {
        $out = [];
        $year->isClosed() && $out[] = 'The year is already closed.';
        FiscalYear::whereNull('closed_at')->where('ends_on', '<', $year->starts_on->toDateString())->exists() && $out[] = 'Close the earlier years first.';
        $next = $this->next($year);
        $next || $out[] = 'Add the next fiscal year, starting ' . $year->ends_on->copy()->addDay()->format('d M Y') . '.';
        $next && $this->standing("opening:{$next->id}") && $out[] = "Opening balances were typed in for {$next->name}. Clear them first (save them as empty).";
        $waiting = JournalEntry::where('fiscal_year_id', $year->id)->whereIn('status', ['draft', 'pending', 'approved'])->count();
        $waiting && $out[] = "{$waiting} entr" . ($waiting === 1 ? 'y is' : 'ies are') . ' not posted yet.';
        $year->ends_on->toDateString() >= now('Asia/Dhaka')->toDateString() && $out[] = 'The year has not ended yet.';

        return $out;
    }

    public function next(FiscalYear $year): ?FiscalYear
    {
        return FiscalYear::where('starts_on', $year->ends_on->copy()->addDay()->toDateString())->first();
    }

    /**
     * Close a year: the balances of assets, liabilities and funds open the next year (student by student and person by
     * person), the year's surplus or deficit joins the brought-forward fund, and the closed year is locked.
     */
    public function close(FiscalYear $year, User $by): ?JournalEntry
    {
        return DB::transaction(function () use ($year, $by) {
            $year = FiscalYear::lockForUpdate()->findOrFail($year->id);
            ($why = $this->blockers($year)) === [] || $this->fail('year', implode(' ', $why));
            $next = $this->next($year);

            $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->where('e.fiscal_year_id', $year->id)->whereIn('e.status', JournalEntry::COUNTED)
                ->groupBy('l.account_id', 'l.student_id', 'l.employee_id', 'a.type')
                ->selectRaw('l.account_id, l.student_id, l.employee_id, a.type, SUM(CAST(l.debit * 100 AS SIGNED) - CAST(l.credit * 100 AS SIGNED)) AS net')->get();

            $retained = Account::where('system_key', 'retained_surplus')->value('id') ?? $this->fail('year', 'The brought-forward fund account is missing.');
            $surplus = 0;                                           // net debit of income and expense accounts
            $lines = [];

            foreach ($rows as $r) {
                if (in_array($r->type, ['income', 'expense'], true)) {
                    $surplus += (int) $r->net;
                } elseif ((int) $r->net !== 0) {
                    $key = "{$r->account_id}-{$r->student_id}-{$r->employee_id}";
                    $lines[$key] = ['account' => (int) $r->account_id, 'net' => (int) $r->net, 'student_id' => $r->student_id, 'employee_id' => $r->employee_id];
                }
            }

            if ($surplus !== 0) {
                $lines["{$retained}--"] = ['account' => (int) $retained, 'net' => ($lines["{$retained}--"]['net'] ?? 0) + $surplus, 'student_id' => null, 'employee_id' => null];
            }

            $lines = array_values(array_map(fn ($l) => ['account' => $l['account'], 'debit' => $l['net'] > 0 ? Balances::taka($l['net']) : null,
                'credit' => $l['net'] < 0 ? Balances::taka(-$l['net']) : null, 'student_id' => $l['student_id'], 'employee_id' => $l['employee_id']],
                array_filter($lines, fn ($l) => $l['net'] !== 0)));

            $entry = $lines ? $this->posting->record(['type' => 'opening', 'date' => $next->starts_on->toDateString(), 'narration' => "Balances brought forward from {$year->name}",
                'source' => $year, 'key' => "year-open:{$next->id}", 'lines' => $lines], $by) : null;

            $year->forceFill(['closed_at' => now(), 'closed_by' => $by->id, 'is_active' => false])->save();
            FiscalYear::where('id', '!=', $next->id)->update(['is_active' => false]);
            $next->forceFill(['is_active' => true])->save();
            // surplus is positive when income exceeded spending
            AuditLog::record($year, 'acc.year_closed', ['next' => $next->name, 'voucher' => $entry?->voucher_no, 'surplus' => Balances::taka(-$surplus)], $by->id);

            return $entry;
        });
    }
}
