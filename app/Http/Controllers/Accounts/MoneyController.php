<?php

namespace App\Http\Controllers\Accounts;

use App\Models\Accounts\Account;
use App\Models\Accounts\CashAccount;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use App\Services\Accounts\Balances;
use App\Services\Accounts\Posting;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Income & Expense: the money that came into and went out of cash, bank and wallets, whatever recorded it (fees,
 * salaries, or the entries made here). A cancelled entry and its reversal count for nothing.
 */
class MoneyController extends Controller
{
    /** the voucher types entered on this page; everything else is corrected on its own screen */
    private const MANUAL = ['income', 'expense'];

    /** heads that only their own module may post to */
    private const RESERVED = ['salary_expense', 'waiver_expense', 'discount_expense', 'late_fee_income'];

    private const SOURCES = ['fee' => 'Student fee', 'salary' => 'Salary and advances', 'income' => 'Other income', 'expense' => 'Other expense', 'journal' => 'Journal', 'asset' => 'Asset'];

    public function index(Request $request, Balances $balances)
    {
        $can = $this->viewer($request);
        $f = $this->filters($request);
        $cash = CashAccount::orderByRaw("FIELD(type, 'cash', 'bank', 'wallet')")->orderBy('name')->get(['id', 'name', 'account_id', 'is_active']);
        $ids = $cash->pluck('account_id')->all();

        $page = Lists::page($this->lines($f, $ids)
            ->select('l.id', 'e.id as entry_id', 'e.voucher_no', 'e.voucher_type', 'e.date', 'e.narration', 'e.status', 'l.account_id', 'l.debit', 'l.credit')
            ->orderByDesc('e.date')->orderByDesc('l.id'), 20);

        // the heads of the entries on this page, in one query
        $heads = DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('l.journal_entry_id', collect($page->items())->pluck('entry_id'))->whereNotIn('l.account_id', $ids)
            ->orderBy('l.id')->get(['l.journal_entry_id', 'a.id', 'a.name_en'])->groupBy('journal_entry_id');
        $names = $cash->pluck('name', 'account_id');

        $page->through(function ($r) use ($heads, $names) {
            $own = $heads->get($r->entry_id, collect());
            $manual = in_array($r->voucher_type, self::MANUAL, true);
            $in = $r->debit > 0;

            return ['id' => $r->id, 'entry_id' => $r->entry_id, 'voucher_no' => $r->voucher_no, 'date' => substr($r->date, 0, 10), 'narration' => $r->narration,
                'direction' => $in ? 'in' : 'out', 'amount' => $in ? $r->debit : $r->credit, 'cancelled' => $r->status === 'reversed', 'manual' => $manual,
                'head' => $manual ? $own->pluck('name_en')->unique()->join(', ') : (self::SOURCES[$r->voucher_type] ?? ucfirst($r->voucher_type)),
                'head_id' => $manual ? $own->first()?->id : null, 'cash_account_id' => $r->account_id, 'cash' => $names[$r->account_id] ?? ''];
        });

        // totals follow the same filters as the list; cancelled entries are left out
        $counted = fn () => $this->lines(['status' => 'active'] + $f, $ids);
        $sums = $counted()->groupBy('e.voucher_type')->selectRaw('e.voucher_type as type, SUM(l.debit) as money_in, SUM(l.credit) as money_out')->get();
        $manualHeads = $counted()->whereIn('e.voucher_type', self::MANUAL)
            ->join('journal_lines as o', fn ($j) => $j->on('o.journal_entry_id', '=', 'e.id')->whereNotIn('o.account_id', $ids))
            ->join('accounts as a', 'a.id', '=', 'o.account_id')->groupBy('a.id', 'a.name_en', 'e.voucher_type')
            ->selectRaw('a.name_en as name, e.voucher_type as type, SUM(l.debit + l.credit) as total')->get();

        $breakdown = fn (string $column, string $manual) => $sums->whereNotIn('type', self::MANUAL)->filter(fn ($s) => $s->$column > 0)
            ->map(fn ($s) => ['name' => self::SOURCES[$s->type] ?? ucfirst($s->type), 'total' => $s->$column])
            ->concat($manualHeads->where('type', $manual)->map(fn ($h) => ['name' => $h->name, 'total' => $h->total]))
            ->sortByDesc(fn ($r) => (float) $r['total'])->values();

        $in = (int) $sums->sum(fn ($s) => (int) round($s->money_in * 100));
        $out = (int) $sums->sum(fn ($s) => (int) round($s->money_out * 100));

        $year = FiscalYear::where('is_active', true)->first();
        $now = $year ? $balances->of($year, $ids) : [];

        return Inertia::render('Accounts/Money', [
            'rows' => $page,
            'filters' => $f,
            'totals' => ['in' => Balances::taka($in), 'out' => Balances::taka($out), 'net' => Balances::taka($in - $out)],
            'breakdown' => ['in' => $breakdown('money_in', 'income'), 'out' => $breakdown('money_out', 'expense')],
            'cash' => $cash->map(fn ($c) => ['id' => $c->id, 'account_id' => $c->account_id, 'name' => $c->name, 'is_active' => $c->is_active, 'balance' => $now[$c->account_id]['balance'] ?? null]),
            'heads' => Account::whereIn('type', self::MANUAL)->where('is_group', false)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', self::RESERVED))
                ->orderBy('code')->get(['id', 'type', 'name_en', 'name_bn']),
            'sources' => self::SOURCES,
            'hasYear' => FiscalYear::whereNull('closed_at')->exists(),
            'today' => now('Asia/Dhaka')->toDateString(),
            'can' => $can,
        ]);
    }

    private function filters(Request $request): array
    {
        $text = fn (string $k) => is_string($v = $request->query($k)) ? trim($v) : '';
        $today = now('Asia/Dhaka');
        // without a choice the page shows this month; a cleared date arrives as "all"
        $date = function (string $k, string $default) use ($text) {
            $v = $text($k);

            return $v === 'all' ? 'all' : (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $default);
        };
        $one = fn (string $k, array $allowed, string $default = '') => in_array($text($k), $allowed, true) ? $text($k) : $default;

        return [
            'from' => $date('from', $today->copy()->startOfMonth()->toDateString()),
            'to' => $date('to', $today->toDateString()),
            'direction' => $one('direction', ['in', 'out']),
            'source' => $one('source', array_keys(self::SOURCES)),
            'head' => ctype_digit($text('head')) ? $text('head') : '',
            'cash' => ctype_digit($text('cash')) ? $text('cash') : '',
            'status' => $one('status', ['active', 'cancelled', 'all'], 'active'),
            'search' => mb_substr($text('search'), 0, 100),
        ];
    }

    /** the lines on cash, bank and wallet accounts; contra moves money between them, so it is neither income nor expense */
    private function lines(array $f, array $cashIds)
    {
        return DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->whereIn('l.account_id', $cashIds)
            ->whereNotIn('e.voucher_type', ['opening', 'contra', 'reversal'])
            ->whereIn('e.status', match ($f['status']) { 'cancelled' => ['reversed'], 'all' => JournalEntry::COUNTED, default => ['posted'] })
            ->when($f['from'] !== 'all', fn ($q) => $q->where('e.date', '>=', $f['from']))
            ->when($f['to'] !== 'all', fn ($q) => $q->where('e.date', '<=', $f['to']))
            ->when($f['direction'], fn ($q, $v) => $q->where($v === 'in' ? 'l.debit' : 'l.credit', '>', 0))
            ->when($f['source'], fn ($q, $v) => $q->where('e.voucher_type', $v))
            ->when($f['cash'], fn ($q, $v) => $q->where('l.account_id', $v))
            ->when($f['head'], fn ($q, $v) => $q->whereExists(fn ($s) => $s->from('journal_lines as h')->whereColumn('h.journal_entry_id', 'e.id')->where('h.account_id', $v)))
            ->when($f['search'] !== '', function ($q) use ($f) {
                $like = '%' . addcslashes($f['search'], '%_\\') . '%';
                $q->where(fn ($w) => $w->where('e.voucher_no', 'like', $like)->orWhere('e.narration', 'like', $like));
            });
    }

    /** the checked form, as a ledger entry */
    private function entry(Request $request): array
    {
        $this->tidy($request, 'narration');
        $d = $request->validate([
            'type' => ['required', Rule::in(self::MANUAL)],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:' . now('Asia/Dhaka')->toDateString()],
            'head_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('type', (string) $request->input('type'))->where('is_group', false)->where('is_active', true)],
            'cash_id' => ['required', 'integer', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'amount' => ['required', 'regex:/^\d{1,11}(\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'narration' => ['required', 'string', 'max:500'],
            'token' => ['nullable', 'uuid'],
        ], ['date.before_or_equal' => 'The date cannot be in the future.', 'amount.regex' => 'Write the amount in numbers, with at most two decimals.'],
            ['head_id' => 'head', 'cash_id' => 'account', 'narration' => 'details']);

        if (in_array(Account::whereKey($d['head_id'])->value('system_key'), self::RESERVED, true)) {
            throw ValidationException::withMessages(['head_id' => 'This head is filled by its own module.']);
        }

        $money = (int) CashAccount::whereKey($d['cash_id'])->value('account_id');
        $income = $d['type'] === 'income';

        return ['type' => $d['type'], 'date' => $d['date'], 'narration' => $d['narration'], 'key' => isset($d['token']) ? "money:{$d['token']}" : null, 'lines' => [
            ['account' => $income ? $money : (int) $d['head_id'], 'debit' => $d['amount']],
            ['account' => $income ? (int) $d['head_id'] : $money, 'credit' => $d['amount']],
        ]];
    }

    /** only what was entered here, in a year still open, may be changed here */
    private function own(JournalEntry $entry): JournalEntry
    {
        abort_unless(in_array($entry->voucher_type, self::MANUAL, true) && $entry->source_type === null, 404);

        if ($entry->fiscalYear->isClosed()) {
            throw ValidationException::withMessages(['ledger' => 'The fiscal year of this entry is closed.']);
        }

        return $entry;
    }

    public function store(Request $request, Posting $posting)
    {
        $user = $this->need($request, 'accounts.setup');
        $entry = $posting->record($this->entry($request), $user);

        return back()->with('success', ($entry->voucher_type === 'income' ? 'Income' : 'Expense') . " saved. Voucher {$entry->voucher_no}.");
    }

    /** a posted entry is never edited: it is reversed and the corrected one recorded, together */
    public function update(Request $request, JournalEntry $entry, Posting $posting)
    {
        $user = $this->need($request, 'accounts.setup');
        $this->own($entry);
        $data = $this->entry($request);

        $new = DB::transaction(function () use ($posting, $entry, $data, $user) {
            $posting->reverse($entry, $user, 'Corrected');

            return $posting->record($data, $user);
        });

        return back()->with('success', "Entry corrected. New voucher {$new->voucher_no}.");
    }

    public function destroy(Request $request, JournalEntry $entry, Posting $posting)
    {
        $user = $this->need($request, 'accounts.setup');
        $d = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $posting->reverse($this->own($entry), $user, $d['reason']);

        return back()->with('success', "Voucher {$entry->voucher_no} cancelled.");
    }
}
