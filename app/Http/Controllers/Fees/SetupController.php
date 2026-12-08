<?php

namespace App\Http\Controllers\Fees;

use App\Models\Accounts\Account;
use App\Models\AuditLog;
use App\Models\Fees\Head;
use App\Models\Student;
use App\Services\Accounts\Audit;
use App\Services\Accounts\Settings;
use App\Services\Fees\Admission;
use App\Services\Fees\Money;
use App\Services\Fees\Receipts;
use App\Services\Fees\Rules;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Fee Heads, Fee Setup (class amounts and student amounts), Fee Rules and Receipt Settings. */
class SetupController extends Controller
{
    private const AMOUNT = ['numeric', 'min:0', 'max:10000000', 'decimal:0,2'];

    private const RESERVED = ['student_advance', 'salary_payable', 'deductions_payable', 'payables'];

    private function setup(Request $request)
    {
        return $this->need($request, 'fees.manage_structures');
    }

    /** a line in the audit trail for things that are not a single model */
    private function note(Request $request, string $table, string $label, array $changes, string $event = 'fee.settings'): void
    {
        AuditLog::create(['user_id' => $request->user()->id, 'event' => $event, 'auditable_type' => $table, 'auditable_id' => 0, 'label' => mb_substr($label, 0, 190),
            'changes' => $changes, 'ip' => $request->ip(), 'created_at' => now()]);
    }

    // ---- fee heads ------------------------------------------------------------------------------------------------

    public function heads(Request $request)
    {
        $this->setup($request);
        $used = DB::table('fee_dues')->distinct()->pluck('fee_head_id')->flip();

        return Inertia::render('Fees/Heads', [
            'heads' => Head::with('account:id,code,name_en')->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Head $h) => $h->only(['id', 'name_en', 'name_bn', 'account_id', 'frequency', 'refundable', 'is_active', 'sort_order', 'system_key'])
                    + ['account' => "{$h->account->code} {$h->account->name_en}", 'used' => isset($used[$h->id])]),
            // income accounts, and liability accounts for refundable deposits; not those other postings rely on
            'accounts' => Account::whereIn('type', ['income', 'liability'])->where('is_group', false)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', self::RESERVED))->orderBy('code')->get(['id', 'code', 'name_en', 'type']),
            'frequencies' => Head::FREQUENCIES,
        ]);
    }

    private function saveHead(Request $request, Head $head)
    {
        $user = $this->setup($request);
        $this->tidy($request, 'name_en', 'name_bn');
        $d = $request->validate([
            'name_en' => ['required', 'string', 'max:100', Rule::unique('fee_heads', 'name_en')->ignore((int) $head->id)], 'name_bn' => ['nullable', 'string', 'max:100'],
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('is_group', false)->whereIn('type', ['income', 'liability'])],
            'frequency' => ['required', Rule::in(array_keys(Head::FREQUENCIES))], 'refundable' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'between:0,65000'],
        ]);
        $account = Account::find($d['account_id']);
        $account->type !== 'liability' || $d['refundable'] || Money::fail('account_id', 'Only a refundable fee may be kept as a liability.');
        ! in_array($account->system_key, self::RESERVED, true) || Money::fail('account_id', 'That account is used for something else.');
        $used = $head->exists && DB::table('fee_dues')->where('fee_head_id', $head->id)->exists();
        ! $used || ((int) $d['account_id'] === $head->account_id && $d['frequency'] === $head->frequency)
            || Money::fail('account_id', 'Fees have been raised under this head, so its account and frequency stay. Make a new head instead.');
        $head->system_key !== Admission::KEY || ($d['frequency'] === 'one_time' && $d['is_active'] && ! $d['refundable'])
            || Money::fail('frequency', 'Admission collection uses this head: it stays active, one time and not refundable.');
        $d['sort_order'] = $d['sort_order'] ?? ((int) Head::max('sort_order') + 1);

        DB::transaction(function () use ($head, $d, $user) {
            $before = $head->exists ? $head->getAttributes() : null;
            $head->fill($d)->save();
            Audit::saved($head, 'fee.head_saved', $before, $user);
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
        $user = $this->setup($request);
        $head->system_key === null || Money::fail('head', 'Admission collection uses this head, so it cannot be deleted.');

        try {
            DB::transaction(function () use ($head, $user) {
                Audit::deleted($head, 'fee.head_deleted', $user);
                $head->delete();                                     // refused by the database while anything uses it
            });
        } catch (QueryException) {
            Money::fail('head', 'This head is in use. Switch it off instead.');
        }

        return back()->with('success', 'The fee head was deleted.');
    }

    // ---- amounts --------------------------------------------------------------------------------------------------

    public function amounts(Request $request)
    {
        $this->setup($request);
        $classes = collect($this->classes());
        $session = (string) ($request->input('session') ?: ($classes->first()['session'] ?? now()->year));
        $names = $classes->where('session', $session)->pluck('name')->unique()->values();
        $name = $names->contains($request->input('class')) ? $request->input('class') : $names->first();
        $scope = ['section' => (string) $request->input('section', ''), 'study_group_id' => (int) $request->input('group', 0), 'shift_id' => (int) $request->input('shift', 0)];
        $rows = DB::table('fee_amounts')->where('academic_year', $session)->where('class_name', (string) $name)->get();
        $heads = Head::where('is_active', true)->orderBy('sort_order')->get(['id', 'name_en', 'name_bn', 'frequency']);
        $groups = DB::table('study_groups')->orderBy('sort_order')->get(['id', 'name']);
        $shifts = DB::table('shifts')->orderBy('sort_order')->get(['id', 'name']);
        $same = fn ($r) => $r->section === $scope['section'] && (int) $r->study_group_id === $scope['study_group_id'] && (int) $r->shift_id === $scope['shift_id'];

        return Inertia::render('Fees/Setup', [
            'sessions' => $classes->pluck('session')->unique()->values(), 'session' => $session, 'classNames' => $names, 'className' => $name, 'scope' => $scope,
            'sections' => $classes->where('session', $session)->where('name', $name)->pluck('section')->filter()->unique()->values(), 'groups' => $groups, 'shifts' => $shifts,
            'heads' => $heads, 'amounts' => (object) $rows->filter($same)->mapWithKeys(fn ($r) => [$r->fee_head_id => $r->amount])->all(),
            // every amount set for this class, so the narrower ones are not forgotten
            'all' => $rows->map(fn ($r) => ['head' => $heads->firstWhere('id', $r->fee_head_id)?->name_en ?? '(switched off)', 'section' => $r->section,
                'group' => $groups->firstWhere('id', $r->study_group_id)?->name, 'shift' => $shifts->firstWhere('id', $r->shift_id)?->name, 'amount' => $r->amount,
                'scope' => ['section' => $r->section, 'group' => (int) $r->study_group_id, 'shift' => (int) $r->shift_id]])->sortBy(['head', 'section'])->values(),
            'q' => (string) $request->input('q', ''), 'found' => $this->search((string) $request->input('q', '')),
            'overrides' => DB::table('fee_overrides as o')->join('students as s', 's.id', '=', 'o.student_id')->join('fee_heads as h', 'h.id', '=', 'o.fee_head_id')
                ->leftJoin('classes as c', 'c.id', '=', 's.class_id')->where('s.academic_year', $session)->orderByClass('c.class_name')->orderByRaw('CAST(s.roll_number AS UNSIGNED)')->limit(500)
                ->get(['o.id', 'o.amount', 'o.note', 's.student_name as name', 's.student_id as code', 'c.class_name', 'c.section', 'h.name_en as head']),
        ]);
    }

    public function saveAmounts(Request $request)
    {
        $user = $this->setup($request);
        $d = $request->validate(['session' => ['required', 'string', 'max:10'], 'class_name' => ['required', 'string', 'max:50', 'exists:classes,class_name'],
            'section' => ['nullable', 'string', 'max:50'], 'study_group_id' => ['nullable', 'integer'], 'shift_id' => ['nullable', 'integer'],
            'amounts' => ['required', 'array'], 'amounts.*' => ['nullable', ...self::AMOUNT]]);
        $key = ['academic_year' => $d['session'], 'class_name' => $d['class_name'], 'section' => (string) ($d['section'] ?? ''), 'study_group_id' => (int) ($d['study_group_id'] ?? 0), 'shift_id' => (int) ($d['shift_id'] ?? 0)];
        $heads = Head::whereIn('id', array_keys($d['amounts']))->pluck('name_en', 'id');

        DB::transaction(function () use ($request, $d, $key, $heads) {
            $old = DB::table('fee_amounts')->where($key)->lockForUpdate()->pluck('amount', 'fee_head_id');
            $changes = [];

            foreach ($d['amounts'] as $head => $amount) {
                if (! isset($heads[$head])) {
                    continue;
                }

                $new = $amount === null || $amount === '' ? null : number_format((float) $amount, 2, '.', '');

                if (($old[$head] ?? null) === $new) {
                    continue;
                }

                $changes[$heads[$head]] = ['old' => $old[$head] ?? null, 'new' => $new];
                $row = $key + ['fee_head_id' => $head];
                $new === null ? DB::table('fee_amounts')->where($row)->delete()
                    : DB::table('fee_amounts')->updateOrInsert($row, ['amount' => $new, 'updated_at' => now()]);
            }

            $changes && $this->note($request, 'fee_amounts', trim("Fees of {$key['class_name']} {$key['section']}, {$key['academic_year']}"), $key + ['amounts' => $changes], 'fee.amounts_saved');
        });

        return back()->with('success', 'Amounts saved. They apply to dues raised from now on.');
    }

    public function saveOverride(Request $request)
    {
        $this->setup($request);
        $d = $request->validate(['student_id' => ['required', 'integer', Rule::exists('students', 'id')->whereNull('deleted_at')], 'fee_head_id' => ['required', 'integer', 'exists:fee_heads,id'],
            'amount' => ['required', ...self::AMOUNT], 'note' => ['nullable', 'string', 'max:150']]);
        $key = ['student_id' => $d['student_id'], 'fee_head_id' => $d['fee_head_id']];

        DB::transaction(function () use ($request, $d, $key) {
            $old = DB::table('fee_overrides')->where($key)->value('amount');
            DB::table('fee_overrides')->updateOrInsert($key, ['amount' => $d['amount'], 'note' => $d['note'] ?? null, 'updated_at' => now()]);
            $this->note($request, 'fee_overrides', 'Own fee of ' . Student::find($d['student_id'])->student_name, $key + ['old' => $old, 'new' => $d['amount'], 'note' => $d['note'] ?? null], 'fee.override_saved');
        });

        return back()->with('success', "The student's own amount was saved.");
    }

    public function destroyOverride(Request $request, int $override)
    {
        $this->setup($request);
        $row = DB::table('fee_overrides')->find($override) ?? abort(404);

        DB::transaction(function () use ($request, $row) {
            DB::table('fee_overrides')->where('id', $row->id)->delete();
            $this->note($request, 'fee_overrides', "Own fee removed (student {$row->student_id})", (array) $row, 'fee.override_removed');
        });

        return back()->with('success', 'Removed. The class amount applies again.');
    }

    // ---- rules ----------------------------------------------------------------------------------------------------

    public function rules(Request $request, Rules $rules)
    {
        $this->setup($request);
        $heads = Head::orderBy('sort_order')->get(['id', 'name_en']);

        return Inertia::render('Fees/Rules', [
            'rules' => $rules->global(), 'defaults' => Rules::DEFAULTS, 'headGroups' => Rules::HEAD_GROUPS, 'heads' => $heads,
            'classNames' => \App\Models\SchoolClass::sortNames(DB::table('classes')->distinct()->pluck('class_name')),
            'roles' => DB::table('roles')->where('slug', '!=', 'admin')->orderBy('name')->get(['slug', 'name', 'abilities'])
                ->filter(fn ($r) => array_intersect(['*', 'fees.discount'], json_decode($r->abilities, true) ?: []))->map(fn ($r) => ['slug' => $r->slug, 'name' => $r->name])->values(),
            'overrides' => DB::table('fee_rule_overrides')->orderByClass()->orderBy('fee_head_id')->get()
                ->map(fn ($o) => ['id' => $o->id, 'class_name' => $o->class_name, 'fee_head_id' => (int) $o->fee_head_id, 'head' => $heads->firstWhere('id', $o->fee_head_id)?->name_en,
                    'rules' => json_decode($o->rules, true)]),
        ]);
    }

    /** @return array<string,array<int,mixed>> validation rules of the groups present */
    private function groupRules(string $at, array $groups): array
    {
        $all = [
            'late' => ['enabled' => ['required', 'boolean'], 'type' => ['required', Rule::in(['fixed_once', 'per_day', 'per_month', 'percent'])], 'value' => ['required', ...self::AMOUNT],
                'grace_days' => ['required', 'integer', 'between:0,365'], 'max' => ['required', ...self::AMOUNT], 'heads' => ['present', 'array'], 'heads.*' => ['integer'], 'can_waive' => ['required', 'boolean']],
            'partial' => ['allow' => ['required', 'boolean'], 'min_type' => ['required', Rule::in(['none', 'fixed', 'percent'])], 'min_value' => ['required', ...self::AMOUNT],
                'order' => ['required', Rule::in(['oldest', 'priority', 'manual'])], 'late_first' => ['required', 'boolean']],
            'advance' => ['allow' => ['required', 'boolean'], 'max_months' => ['required', 'integer', 'between:1,36']],
            'discount' => ['allow' => ['required', 'boolean'], 'max_type' => ['required', Rule::in(['percent', 'amount'])], 'max_value' => ['required', ...self::AMOUNT],
                'roles' => ['present', 'array'], 'roles.*' => ['string', 'exists:roles,slug'], 'reason_required' => ['required', 'boolean']],
            'general' => ['rounding' => ['required', Rule::in([0, 1, 5, 10])], 'later_month' => ['required', Rule::in(['allow', 'warn', 'block'])]],
        ];
        $out = [];

        foreach (array_intersect($groups, array_keys($all)) as $group) {
            $out["{$at}.{$group}"] = ['required', 'array'];

            foreach ($all[$group] as $field => $rule) {
                $out["{$at}.{$group}.{$field}"] = $rule;
            }
        }

        return $out;
    }

    private function percentages(array $rules): void
    {
        ($rules['late']['type'] ?? '') !== 'percent' || $rules['late']['value'] <= 100 || Money::fail('rules', 'A late fee percentage cannot pass 100.');
        ($rules['partial']['min_type'] ?? '') !== 'percent' || $rules['partial']['min_value'] <= 100 || Money::fail('rules', 'The minimum percentage cannot pass 100.');
        ($rules['discount']['max_type'] ?? '') !== 'percent' || $rules['discount']['max_value'] <= 100 || Money::fail('rules', 'The discount percentage cannot pass 100.');
    }

    public function saveRules(Request $request, Rules $rules)
    {
        $this->setup($request);
        $d = $request->validate($this->groupRules('rules', array_keys(Rules::DEFAULTS)))['rules'];
        $this->percentages($d);
        $old = $rules->global();

        DB::transaction(function () use ($request, $d, $old) {
            Settings::put('fee_rules', $d);
            $this->note($request, 'fee_rules', 'School-wide fee rules', ['old' => $old, 'new' => $d]);
        });
        $rules->forget();

        return back()->with('success', 'Fee rules saved.');
    }

    public function saveRuleOverride(Request $request)
    {
        $this->setup($request);
        $base = $request->validate(['class_name' => ['nullable', 'string', 'max:50', 'exists:classes,class_name'], 'fee_head_id' => ['nullable', 'integer', 'exists:fee_heads,id'],
            'groups' => ['required', 'array', 'min:1'], 'groups.*' => [Rule::in(array_keys(Rules::DEFAULTS))]]);
        $class = (string) ($base['class_name'] ?? '');
        $head = (int) ($base['fee_head_id'] ?? 0);
        $class !== '' || $head > 0 || Money::fail('class_name', 'Choose a class, a fee head or both.');
        ! $head || ! array_diff($base['groups'], Rules::HEAD_GROUPS) || Money::fail('groups', 'Advance, rounding and month order concern a whole payment; set them for a class or the school.');
        $d = $request->validate($this->groupRules('rules', $base['groups']))['rules'];
        $this->percentages($d);
        $key = ['class_name' => $class, 'fee_head_id' => $head];

        DB::transaction(function () use ($request, $d, $key) {
            $old = DB::table('fee_rule_overrides')->where($key)->value('rules');
            DB::table('fee_rule_overrides')->updateOrInsert($key, ['rules' => json_encode($d), 'updated_at' => now()]);
            $this->note($request, 'fee_rule_overrides', 'Fee rules for ' . ($key['class_name'] ?: 'all classes') . ($key['fee_head_id'] ? " / head {$key['fee_head_id']}" : ''),
                ['old' => $old ? json_decode($old, true) : null, 'new' => $d]);
        });

        return back()->with('success', 'The special rules were saved.');
    }

    public function destroyRuleOverride(Request $request, int $override)
    {
        $this->setup($request);
        $row = DB::table('fee_rule_overrides')->find($override) ?? abort(404);

        DB::transaction(function () use ($request, $row) {
            DB::table('fee_rule_overrides')->where('id', $row->id)->delete();
            $this->note($request, 'fee_rule_overrides', 'Special fee rules removed', (array) $row);
        });

        return back()->with('success', 'Removed. The general rules apply again.');
    }

    // ---- receipt settings -----------------------------------------------------------------------------------------

    public function receipt(Request $request, Receipts $receipts)
    {
        $this->setup($request);

        return Inertia::render('Fees/ReceiptSettings', [
            'settings' => collect(Receipts::settings())->except('images'), 'frame' => $receipts->frame(), 'sample' => $receipts->sample(),
            'options' => ['borders' => Receipts::BORDERS, 'papers' => Receipts::PAPERS, 'copies' => Receipts::COPIES, 'header' => Receipts::HEADER, 'fields' => Receipts::FIELDS, 'signatures' => Receipts::SIGNATURES],
        ]);
    }

    public function saveReceipt(Request $request)
    {
        $this->setup($request);
        $flags = fn (string $group, array $keys) => collect($keys)->mapWithKeys(fn ($k) => ["{$group}.{$k}" => ['required', 'boolean']])->all();
        $d = $request->validate([
            'paper' => ['required', Rule::in(array_keys(Receipts::PAPERS))], 'copies' => ['required', 'array', 'min:1'], 'copies.*' => [Rule::in(array_keys(Receipts::COPIES))],
            'separate' => ['required', 'boolean'], 'language' => ['required', Rule::in(['en', 'bn', 'both'])], 'words' => ['required', Rule::in(['none', 'en', 'bn', 'both'])],
            'eiin' => ['nullable', 'string', 'max:20'], 'header_text' => ['nullable', 'string', 'max:200'], 'footer' => ['nullable', 'string', 'max:500'], 'qr' => ['required', 'boolean'],
            'font' => ['required', 'integer', 'between:8,18'], 'border' => ['required', Rule::in(array_keys(Receipts::BORDERS))], 'custom_w' => ['required', 'integer', 'between:50,420'], 'custom_h' => ['required', 'integer', 'between:50,600'],
            'col_amount' => ['required', 'integer', 'between:10,40'], 'col_period' => ['required', 'integer', 'between:10,40'],
            'titles' => ['required', 'array'], 'titles.student' => ['required', 'string', 'max:30'], 'titles.office' => ['required', 'string', 'max:30'], 'titles.bank' => ['required', 'string', 'max:30'],
            'prefix' => ['required', 'string', 'max:8', 'regex:/^[A-Za-z0-9]+$/'],
            'format' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9{}:\\-\\/_.]+$/', 'regex:/\\{SEQ(:\\d)?\\}/', 'regex:/\\{PREFIX\\}/'],
        ] + $flags('header', array_keys(Receipts::HEADER)) + $flags('fields', array_keys(Receipts::FIELDS)) + $flags('signatures', array_keys(Receipts::SIGNATURES)),
            ['format.regex' => 'The format needs {PREFIX} and {SEQ} (or {SEQ:6}), with letters, digits and - / _ . only.']);
        // a receipt number must never repeat, so a new format that could repeat an old number is refused
        $stored = Receipts::settings();
        $d['images'] = $stored['images'];
        $d = array_replace($d, array_map('strval', array_intersect_key($d, array_flip(['eiin', 'header_text', 'footer']))));
        (str_contains($d['format'], '{YEAR}') || ! DB::table('fee_receipts')->exists() || $d['format'] === $stored['format'])
            || Money::fail('format', 'Keep {YEAR} in the format: numbering starts again each fiscal year.');

        DB::transaction(function () use ($request, $d, $stored) {
            Settings::put('receipt', $d);
            $this->note($request, 'receipt_settings', 'Receipt settings', ['old' => $stored, 'new' => $d]);
        });

        return back()->with('success', 'Receipt settings saved.');
    }

    public function signature(Request $request)
    {
        $this->setup($request);
        $d = $request->validate(['who' => ['required', Rule::in(array_keys(Receipts::SIGNATURES))], 'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:512', 'dimensions:max_width=1600,max_height=800']]);
        $settings = Receipts::settings();
        $old = $settings['images'][$d['who']] ?? null;
        $settings['images'][$d['who']] = $request->hasFile('image') ? $request->file('image')->store('accounts/signatures', 'local') : null;

        Settings::put('receipt', $settings);
        $old && Storage::disk('local')->delete($old);
        $this->note($request, 'receipt_settings', 'Signature picture', ['who' => $d['who'], 'removed' => ! $request->hasFile('image')]);

        return back()->with('success', 'Signature picture saved.');
    }
}
