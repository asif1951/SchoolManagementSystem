<?php

namespace App\Http\Controllers\Accounts;

use App\Models\Accounts\Account;
use App\Models\Accounts\CashAccount;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\PaymentMethod;
use App\Services\Accounts\Audit;
use App\Services\Accounts\Balances;
use App\Services\Accounts\Chart;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Cash & Bank Accounts, and Payment Methods. */
class CashController extends Controller
{
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function index(Request $request, Balances $balances)
    {
        $can = $this->viewer($request);
        $all = CashAccount::with('account:id,code,name_en')->orderByRaw("FIELD(type, 'cash', 'bank', 'wallet')")->orderBy('name')->get();
        $year = FiscalYear::where('is_active', true)->first();
        $now = $year ? $balances->of($year, $all->pluck('account_id')->all()) : [];
        $used = DB::table('journal_lines')->whereIn('account_id', $all->pluck('account_id'))->distinct()->pluck('account_id')->flip();

        return Inertia::render('Accounts/Cash', [
            'rows' => $all->map(fn (CashAccount $c) => $c->only(['id', 'type', 'name', 'account_id', 'bank_name', 'branch', 'account_name', 'account_number', 'routing_number', 'wallet_provider', 'is_active'])
                + ['ledger' => "{$c->account->code} {$c->account->name_en}", 'balance' => $now[$c->account_id]['balance'] ?? null, 'used' => isset($used[$c->account_id])]),
            'year' => $year?->name,
            // asset accounts that can still be linked
            'free' => Account::where('type', 'asset')->where('is_group', false)->where('is_active', true)->whereNotIn('id', $all->pluck('account_id'))->orderBy('code')->get(['id', 'code', 'name_en']),
            'types' => CashAccount::TYPES, 'wallets' => CashAccount::WALLETS, 'can' => $can,
        ]);
    }

    private function save(Request $request, CashAccount $cash, Chart $chart)
    {
        $user = $this->need($request, 'accounts.setup');
        $this->tidy($request, 'name', 'bank_name', 'branch', 'account_name', 'account_number', 'routing_number');
        $d = $request->validate([
            'type' => ['required', Rule::in(array_keys(CashAccount::TYPES))],
            'name' => ['required', 'string', 'max:100', Rule::unique('cash_accounts', 'name')->ignore((int) $cash->id)],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('type', 'asset')->where('is_group', false), Rule::unique('cash_accounts', 'account_id')->ignore((int) $cash->id)],
            'bank_name' => ['exclude_unless:type,bank', 'required', 'string', 'max:100'], 'branch' => ['exclude_unless:type,bank', 'required', 'string', 'max:100'],
            'account_name' => ['exclude_unless:type,bank', 'required', 'string', 'max:150'],
            'account_number' => ['exclude_if:type,cash', 'required', 'string', 'max:40', 'regex:/^[0-9A-Za-z \-.]+$/'],
            'routing_number' => ['exclude_unless:type,bank', 'nullable', 'regex:/^\d{9}$/'],
            'wallet_provider' => ['exclude_unless:type,wallet', 'required', Rule::in(CashAccount::WALLETS)],
            'is_active' => ['required', 'boolean'],
        ], ['routing_number.regex' => 'A routing number has 9 digits.']);

        DB::transaction(function () use ($cash, $d, $chart, $user) {
            $before = $cash->exists ? $cash->getAttributes() : null;
            $used = $cash->exists && DB::table('journal_lines')->where('account_id', $cash->account_id)->exists();

            if ($cash->exists) {
                $d['type'] === $cash->type || $this->fail('type', 'The type of an account cannot change.');
                empty($d['account_id']) || (int) $d['account_id'] === $cash->account_id || ! $used || $this->fail('account_id', 'The ledger account cannot change once it has entries.');
                $d['account_id'] = $d['account_id'] ?? $cash->account_id;
                ! $d['is_active'] && PaymentMethod::where('cash_account_id', $cash->id)->where('is_active', true)->exists() && $this->fail('is_active', 'A payment method uses this account. Switch that off first.');
            }

            // with no ledger account chosen one is made under the right heading
            $d['account_id'] = $d['account_id'] ?? $chart->under(['cash' => 'cash_group', 'bank' => 'bank_group', 'wallet' => 'wallet_group'][$d['type']], $d['name'], $user)->id;

            // the fields of other types are cleared
            $cash->fill($d + array_fill_keys(['bank_name', 'branch', 'account_name', 'account_number', 'routing_number', 'wallet_provider'], null))->save();
            Audit::saved($cash, 'acc.cash_saved', $before, $user);
        });

        return back()->with('success', "{$d['name']} saved.");
    }

    public function store(Request $request, Chart $chart)
    {
        return $this->save($request, new CashAccount(), $chart);
    }

    public function update(Request $request, CashAccount $cash, Chart $chart)
    {
        return $this->save($request, $cash, $chart);
    }

    public function destroy(Request $request, CashAccount $cash)
    {
        $user = $this->need($request, 'accounts.setup');

        if (DB::table('journal_lines')->where('account_id', $cash->account_id)->exists() || PaymentMethod::where('cash_account_id', $cash->id)->exists()) {
            $this->fail('cash', 'This account is in use. Switch it off instead.');
        }

        DB::transaction(function () use ($cash, $user) {
            Audit::deleted($cash, 'acc.cash_deleted', $user);
            $cash->delete();                                         // its ledger account stays in the chart
        });

        return back()->with('success', 'The account was removed. Its ledger account stays in the chart.');
    }

    // ---- payment methods -------------------------------------------------------------------------------------------

    public function methods(Request $request)
    {
        $can = $this->viewer($request);

        return Inertia::render('Accounts/Methods', [
            'methods' => PaymentMethod::orderBy('sort_order')->orderBy('id')->get(),
            'accounts' => CashAccount::orderBy('name')->get(['id', 'name', 'type', 'is_active']),
            'kinds' => collect(PaymentMethod::KINDS)->map(fn ($k) => ['label' => $k[0], 'type' => $k[1]]), 'references' => PaymentMethod::REFERENCES, 'can' => $can,
        ]);
    }

    private function saveMethod(Request $request, PaymentMethod $method)
    {
        $user = $this->need($request, 'accounts.setup');
        $this->tidy($request, 'name', 'name_bn');
        $d = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('payment_methods', 'name')->ignore((int) $method->id)], 'name_bn' => ['nullable', 'string', 'max:60'],
            'kind' => ['required', Rule::in(array_keys(PaymentMethod::KINDS))], 'cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'reference' => ['required', Rule::in(array_keys(PaymentMethod::REFERENCES))], 'is_active' => ['required', 'boolean'], 'sort_order' => ['nullable', 'integer', 'between:0,65000'],
        ]);
        $account = ! empty($d['cash_account_id']) ? CashAccount::find($d['cash_account_id']) : null;
        $wanted = PaymentMethod::KINDS[$d['kind']][1];
        ! $account || $account->type === $wanted || $this->fail('cash_account_id', 'This kind of payment goes to a ' . strtolower(CashAccount::TYPES[$wanted]) . '.');
        ! $d['is_active'] || ($account && $account->is_active) || $this->fail('cash_account_id', 'An active method needs an active account to receive the money.');
        $d['cash_account_id'] = $account?->id;
        $d['sort_order'] = $d['sort_order'] ?? ((int) PaymentMethod::max('sort_order') + 1);

        DB::transaction(function () use ($method, $d, $user) {
            $before = $method->exists ? $method->getAttributes() : null;
            $method->fill($d)->save();
            Audit::saved($method, 'acc.method_saved', $before, $user);
        });

        return back()->with('success', "{$method->name} saved.");
    }

    public function storeMethod(Request $request)
    {
        return $this->saveMethod($request, new PaymentMethod());
    }

    public function updateMethod(Request $request, PaymentMethod $method)
    {
        return $this->saveMethod($request, $method);
    }

    public function destroyMethod(Request $request, PaymentMethod $method)
    {
        $user = $this->need($request, 'accounts.setup');

        try {
            DB::transaction(function () use ($method, $user) {
                Audit::deleted($method, 'acc.method_deleted', $user);
                $method->delete();                                   // the database refuses once payments use it
            });
        } catch (QueryException) {
            $this->fail('method', 'This method has been used. Switch it off instead.');
        }

        return back()->with('success', 'The payment method was deleted.');
    }
}
