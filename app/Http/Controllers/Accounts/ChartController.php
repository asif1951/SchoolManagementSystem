<?php

namespace App\Http\Controllers\Accounts;

use App\Models\Accounts\Account;
use App\Services\Accounts\Chart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ChartController extends Controller
{
    public function index(Request $request)
    {
        $can = $this->viewer($request);
        $used = DB::table('journal_lines')->distinct()->pluck('account_id')->flip();

        return Inertia::render('Accounts/Chart', [
            'accounts' => Account::query()->orderBy('code')->get()->map(fn (Account $a) => $a->only(['id', 'parent_id', 'code', 'name_en', 'name_bn', 'type', 'is_group', 'is_active'])
                + ['system' => $a->system_key !== null, 'used' => isset($used[$a->id])]),
            'can' => $can,
        ]);
    }

    private function save(Request $request, Account $account, Chart $chart)
    {
        $user = $this->need($request, 'accounts.setup');
        $this->tidy($request, 'code', 'name_en', 'name_bn');
        $d = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/', Rule::unique('accounts', 'code')->ignore((int) $account->id)],
            'name_en' => ['required', 'string', 'max:150'], 'name_bn' => ['nullable', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Account::TYPES))], 'parent_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'is_group' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
        ]);
        $d += ['name_bn' => null, 'parent_id' => null];
        $saved = $chart->save($account, $d, $user);

        return back()->with('success', "{$saved->code} {$saved->name_en} saved.");
    }

    public function store(Request $request, Chart $chart)
    {
        return $this->save($request, new Account(), $chart);
    }

    public function update(Request $request, Account $account, Chart $chart)
    {
        return $this->save($request, $account, $chart);
    }

    public function destroy(Request $request, Account $account, Chart $chart)
    {
        $chart->delete($account, $this->need($request, 'accounts.setup'));

        return back()->with('success', 'The account was deleted.');
    }
}
