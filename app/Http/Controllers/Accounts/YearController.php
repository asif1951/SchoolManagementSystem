<?php

namespace App\Http\Controllers\Accounts;

use App\Models\Accounts\Account;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use App\Models\AuditLog;
use App\Services\Accounts\Settings;
use App\Services\Accounts\VoucherNumbers;
use App\Services\Accounts\Years;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Fiscal years (with voucher numbering) and opening balances. */
class YearController extends Controller
{
    public function __construct(private Years $years)
    {
    }

    public function index(Request $request, VoucherNumbers $numbers)
    {
        $can = $this->viewer($request);
        $all = FiscalYear::query()->orderByDesc('starts_on')->get();
        $counts = JournalEntry::query()->toBase()->groupBy('fiscal_year_id')->selectRaw('fiscal_year_id, COUNT(*) n')->pluck('n', 'fiscal_year_id');
        $example = $all->first() ?? new FiscalYear(['starts_on' => now()->startOfYear()]);
        // suggest the year after the latest one; the first suggestion is the usual July to June
        $start = $all->first() ? $all->first()->ends_on->copy()->addDay() : now('Asia/Dhaka')->startOfMonth()->month(7)->subYears((int) (now('Asia/Dhaka')->month < 7));

        return Inertia::render('Accounts/Years', [
            'years' => $all->map(fn (FiscalYear $y) => ['id' => $y->id, 'name' => $y->name, 'starts_on' => $y->starts_on->toDateString(), 'ends_on' => $y->ends_on->toDateString(),
                'active' => $y->is_active, 'closed_at' => $y->closed_at?->timezone('Asia/Dhaka')->toDateString(), 'entries' => (int) ($counts[$y->id] ?? 0),
                'blockers' => $y->isClosed() ? [] : $this->years->blockers($y)]),
            'suggest' => ['starts_on' => $start->toDateString(), 'ends_on' => $start->copy()->addYear()->subDay()->toDateString(), 'name' => $start->format('Y') . '-' . $start->copy()->addYear()->format('y')],
            'numbering' => ['format' => Settings::get('voucher_format'), 'prefixes' => array_replace(JournalEntry::TYPES, Settings::get('voucher_prefixes')),
                'example' => $numbers->format($example, 'expense', 1)],
            'can' => $can,
        ]);
    }

    private function save(Request $request, FiscalYear $year)
    {
        $user = $this->need($request, 'accounts.setup');
        $this->tidy($request, 'name');
        $d = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('fiscal_years', 'name')->ignore((int) $year->id)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on', 'before:2100-01-01'],
        ]);
        $this->years->save($year, $d, $user);

        return back()->with('success', "Fiscal year {$d['name']} saved.");
    }

    public function store(Request $request)
    {
        return $this->save($request, new FiscalYear());
    }

    public function update(Request $request, FiscalYear $year)
    {
        return $this->save($request, $year);
    }

    public function activate(Request $request, FiscalYear $year)
    {
        $this->years->activate($year, $this->need($request, 'accounts.setup'));

        return back()->with('success', "{$year->name} is now the active year.");
    }

    public function close(Request $request, FiscalYear $year)
    {
        $user = $this->need($request, 'accounts.year_close');
        $entry = $this->years->close($year, $user);

        return back()->with('success', "{$year->name} is closed." . ($entry ? " Balances were carried forward in {$entry->voucher_no}." : ' There was nothing to carry forward.'));
    }

    public function destroy(Request $request, FiscalYear $year)
    {
        $this->years->delete($year, $this->need($request, 'accounts.setup'));

        return back()->with('success', 'The fiscal year was deleted.');
    }

    public function numbering(Request $request)
    {
        $user = $this->need($request, 'accounts.setup');
        $d = $request->validate([
            'format' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9{}:\-\/_.]+$/', 'regex:/\{SEQ(:\d)?\}/', 'regex:/\{PREFIX\}/'],
            'prefixes' => ['required', 'array'], 'prefixes.*' => ['required', 'string', 'max:8', 'regex:/^[A-Za-z0-9]+$/'],
        ], ['format.regex' => 'The format needs {PREFIX} and {SEQ} (or {SEQ:4}), with letters, digits and - / _ . only.']);
        $prefixes = array_intersect_key($d['prefixes'], JournalEntry::TYPES);
        count(array_unique(array_map('strtoupper', $prefixes))) === count($prefixes) || back()->withErrors(['prefixes' => 'Two voucher types have the same prefix.'])->throwResponse();
        $old = ['format' => Settings::get('voucher_format'), 'prefixes' => Settings::get('voucher_prefixes')];

        DB::transaction(function () use ($d, $prefixes, $old, $user) {
            Settings::put('voucher_format', $d['format']);
            Settings::put('voucher_prefixes', $prefixes);
            AuditLog::create(['user_id' => $user->id, 'event' => 'acc.settings', 'auditable_type' => 'account_settings', 'auditable_id' => 1, 'label' => 'Voucher numbering',
                'changes' => ['old' => $old, 'new' => ['format' => $d['format'], 'prefixes' => $prefixes]], 'ip' => request()->ip(), 'created_at' => now()]);
        });

        return back()->with('success', 'Voucher numbering saved. It applies to vouchers posted from now on.');
    }

    // ---- opening balances ------------------------------------------------------------------------------------------

    public function opening(Request $request)
    {
        $can = $this->viewer($request);
        $years = FiscalYear::query()->orderByDesc('starts_on')->get();
        $year = $years->firstWhere('id', (int) $request->input('year')) ?? $years->firstWhere('is_active', true) ?? $years->first();
        $opening = $year ? $this->years->opening($year) : ['source' => 'none', 'voucher' => null, 'lines' => []];
        $with = array_keys($opening['lines']);

        return Inertia::render('Accounts/Opening', [
            'years' => $years->map(fn ($y) => ['id' => $y->id, 'name' => $y->name]), 'yearId' => $year?->id, 'closed' => (bool) $year?->isClosed(), 'opening' => $opening,
            'accounts' => Account::query()->where('is_group', false)->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $with))->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn', 'type']),
            'can' => $can,
        ]);
    }

    public function saveOpening(Request $request)
    {
        $user = $this->need($request, 'accounts.setup');
        $d = $request->validate(['year' => ['required', 'integer', 'exists:fiscal_years,id'], 'rows' => ['present', 'array', 'max:1000'], 'rows.*.account' => ['required', 'integer'],
            'rows.*.debit' => ['nullable', 'numeric', 'min:0'], 'rows.*.credit' => ['nullable', 'numeric', 'min:0']]);
        // the text as typed goes to the posting service, which checks the decimals exactly
        $rows = array_map(fn ($r) => ['account' => (int) $r['account'], 'debit' => $r['debit'] ?? null, 'credit' => $r['credit'] ?? null], $d['rows']);
        $entry = $this->years->saveOpening(FiscalYear::findOrFail($d['year']), $rows, $user);

        return back()->with('success', $entry ? "Opening balances posted as {$entry->voucher_no}." : 'The opening balances were cleared.');
    }
}
