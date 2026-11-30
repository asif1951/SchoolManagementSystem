<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Accounts\Account;
use App\Models\AuditLog;
use App\Models\Hr\Employee;
use App\Models\Payroll\Head;
use App\Services\Accounts\Audit;
use App\Services\Accounts\Settings;
use App\Services\Fees\Money;
use App\Services\Payroll\Calculator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Salary heads, the leave deduction rule, and each person's salary structure. */
class SetupController extends Controller
{
    private const AMOUNT = ['numeric', 'min:0', 'max:10000000', 'decimal:0,2'];

    private const RESERVED = ['salary_payable', 'student_advance', 'payables'];

    public function heads(Request $request)
    {
        $this->need($request, 'payroll.view', 'payroll.manage');
        $used = DB::table('salary_structure_lines')->distinct()->pluck('salary_head_id')->flip();

        return Inertia::render('Payroll/Heads', [
            'heads' => Head::with('account:id,code,name_en')->orderBy('type')->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Head $h) => $h->only(['id', 'name_en', 'name_bn', 'type', 'account_id', 'is_active', 'sort_order']) + ['account' => "{$h->account->code} {$h->account->name_en}", 'used' => isset($used[$h->id])]),
            'accounts' => Account::whereIn('type', ['expense', 'liability', 'income'])->where('is_group', false)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', self::RESERVED))->orderBy('code')->get(['id', 'code', 'name_en', 'type']),
            'settings' => Calculator::settings(), 'can' => $this->can($request),
        ]);
    }

    private function saveHead(Request $request, Head $head)
    {
        $user = $this->need($request, 'payroll.manage');
        $this->tidy($request, 'name_en', 'name_bn');
        $d = $request->validate([
            'name_en' => ['required', 'string', 'max:100', Rule::unique('salary_heads', 'name_en')->ignore((int) $head->id)], 'name_bn' => ['nullable', 'string', 'max:100'],
            'type' => ['required', 'in:allowance,deduction'], 'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('is_group', false)],
            'is_active' => ['required', 'boolean'], 'sort_order' => ['nullable', 'integer', 'between:0,65000'],
        ]);
        $account = Account::find($d['account_id']);
        // an allowance is spending; a deduction is money held back (owed to someone) or kept as income
        in_array($account->type, $d['type'] === 'allowance' ? ['expense'] : ['liability', 'income'], true) && ! in_array($account->system_key, self::RESERVED, true)
            || Money::fail('account_id', $d['type'] === 'allowance' ? 'An allowance goes to an expense account.' : 'A deduction goes to a liability or income account.');
        ! $head->exists || $d['type'] === $head->type || ! DB::table('salary_structure_lines')->where('salary_head_id', $head->id)->exists() || Money::fail('type', 'This head is in use, so its type stays.');
        $d['sort_order'] = $d['sort_order'] ?? ((int) Head::max('sort_order') + 1);

        DB::transaction(function () use ($head, $d, $user) {
            $before = $head->exists ? $head->getAttributes() : null;
            $head->fill($d)->save();
            Audit::saved($head, 'pay.head_saved', $before, $user);
        });

        return back()->with('success', "{$head->name_en} saved.");
    }

    public function storeHead(Request $request)
    {
        return $this->saveHead($request, new Head());
    }

    public function updateHead(Request $request, Head $head)
    {
        return $this->saveHead($request, $head);
    }

    public function destroyHead(Request $request, Head $head)
    {
        $user = $this->need($request, 'payroll.manage');

        try {
            DB::transaction(function () use ($head, $user) {
                Audit::deleted($head, 'pay.head_deleted', $user);
                $head->delete();
            });
        } catch (QueryException) {
            Money::fail('head', 'This head is in use. Switch it off instead.');
        }

        return back()->with('success', 'The head was deleted.');
    }

    public function saveSettings(Request $request)
    {
        $user = $this->need($request, 'payroll.manage');
        $d = $request->validate(['leave_base' => ['required', 'in:basic,gross'], 'leave_divisor' => ['required', 'in:30,month']]);
        $old = Calculator::settings();

        DB::transaction(function () use ($request, $d, $old, $user) {
            Settings::put('payroll', $d);
            AuditLog::create(['user_id' => $user->id, 'event' => 'pay.settings', 'auditable_type' => 'account_settings', 'auditable_id' => 0, 'label' => 'Unpaid leave deduction',
                'changes' => ['old' => $old, 'new' => $d], 'ip' => $request->ip(), 'created_at' => now()]);
        });

        return back()->with('success', 'Saved. It applies when sheets are made or recalculated.');
    }

    // ---- salary structures ----------------------------------------------------------------------------------------

    public function structures(Request $request)
    {
        $this->need($request, 'payroll.view', 'payroll.manage');
        $lines = DB::table('salary_structure_lines as l')->join('salary_structures as s', 's.id', '=', 'l.salary_structure_id')->join('salary_heads as h', 'h.id', '=', 'l.salary_head_id')
            ->get(['s.employee_id', 'l.salary_head_id', 'l.amount', 'h.type', 'h.is_active'])->groupBy('employee_id');

        return Inertia::render('Payroll/Structures', [
            'people' => DB::table('employees as e')->leftJoin('salary_structures as s', 's.employee_id', '=', 'e.id')->leftJoin('hr_options as o', 'o.id', '=', 'e.designation_id')
                ->where(fn ($q) => $q->where('e.status', 'active')->orWhereNotNull('s.id'))->orderBy('e.kind', 'desc')->orderBy('e.name_en')
                ->get(['e.id', 'e.name_en as name', 'e.uid', 'e.kind', 'e.status', 'e.mpo_index', 'e.basic_salary', 'e.mpo_amount as hr_mpo', 'e.school_allowance', 'o.name as designation', 's.basic', 's.mpo_amount', 's.is_active', 's.id as structure_id'])
                ->map(function ($p) use ($lines) {
                    $mine = $lines->get($p->id, collect());
                    $sum = fn (string $type) => $mine->where('type', $type)->where('is_active', 1)->sum(fn ($l) => Money::paisa($l->amount));

                    return (array) $p + ['lines' => (object) $mine->pluck('amount', 'salary_head_id')->all(), 'allowances' => Money::taka($sum('allowance')), 'deductions' => Money::taka($sum('deduction')),
                        'net' => $p->structure_id ? Money::taka(Money::paisa($p->basic) + $sum('allowance') - $sum('deduction')) : null];
                }),
            'heads' => Head::where('is_active', true)->orderBy('sort_order')->get(['id', 'name_en', 'type']), 'can' => $this->can($request),
        ]);
    }

    public function saveStructure(Request $request, Employee $employee)
    {
        $user = $this->need($request, 'payroll.manage');
        $d = $request->validate(['basic' => ['required', ...self::AMOUNT], 'mpo_amount' => ['nullable', ...self::AMOUNT], 'is_active' => ['required', 'boolean'],
            'lines' => ['present', 'array'], 'lines.*' => ['nullable', ...self::AMOUNT]]);
        $heads = Head::whereIn('id', array_keys($d['lines']))->get()->keyBy('id');
        $lines = array_filter($d['lines'], fn ($v, $k) => isset($heads[$k]) && (float) $v > 0, ARRAY_FILTER_USE_BOTH);
        $sum = fn (string $type) => array_sum(array_map(fn ($k) => $heads[$k]->type === $type ? Money::paisa($lines[$k]) : 0, array_keys($lines)));
        Money::paisa($d['basic']) + $sum('allowance') >= $sum('deduction') || Money::fail('lines', 'The deductions are more than the salary.');

        DB::transaction(function () use ($employee, $d, $lines, $heads, $user) {
            Employee::whereKey($employee->id)->lockForUpdate()->first();
            $old = DB::table('salary_structures')->where('employee_id', $employee->id)->first();
            $oldLines = $old ? DB::table('salary_structure_lines as l')->join('salary_heads as h', 'h.id', '=', 'l.salary_head_id')->where('salary_structure_id', $old->id)->pluck('l.amount', 'h.name_en')->all() : [];
            $values = ['basic' => $d['basic'], 'mpo_amount' => $d['mpo_amount'] ?? 0, 'is_active' => $d['is_active'], 'updated_at' => now()];
            DB::table('salary_structures')->updateOrInsert(['employee_id' => $employee->id], $values + ($old ? [] : ['created_at' => now()]));
            $id = DB::table('salary_structures')->where('employee_id', $employee->id)->value('id');
            // switched-off heads keep what was set for them
            DB::table('salary_structure_lines')->where('salary_structure_id', $id)->whereIn('salary_head_id', Head::where('is_active', true)->pluck('id'))->delete();

            foreach ($lines as $head => $amount) {
                DB::table('salary_structure_lines')->updateOrInsert(['salary_structure_id' => $id, 'salary_head_id' => $head], ['amount' => $amount]);
            }

            AuditLog::record($employee, 'pay.structure_saved', ['old' => $old ? ['basic' => $old->basic, 'mpo' => $old->mpo_amount, 'active' => (bool) $old->is_active, 'lines' => $oldLines] : null,
                'new' => ['basic' => $d['basic'], 'mpo' => $d['mpo_amount'] ?? 0, 'active' => (bool) $d['is_active'], 'lines' => collect($lines)->mapWithKeys(fn ($v, $k) => [$heads[$k]->name_en => $v])->all()]], $user->id);
        });

        return back()->with('success', "Salary of {$employee->name_en} saved.");
    }
}
