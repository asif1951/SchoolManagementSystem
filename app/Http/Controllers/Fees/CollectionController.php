<?php

namespace App\Http\Controllers\Fees;

use App\Models\Student;
use App\Services\Fees\Accounts;
use App\Services\Fees\Collection;
use App\Services\Fees\PaySlips;
use App\Services\Fees\Receipts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Fee Collection: one screen to find a student, see what is due and take the money. */
class CollectionController extends Controller
{
    public function index(Request $request, Accounts $accounts)
    {
        $this->need($request, 'fees.view', 'fees.collect');
        $classId = (int) $request->input('class_id') ?: null;
        $student = $request->filled('student') ? Student::with('schoolClass')->find((int) $request->input('student')) : null;

        return Inertia::render('Fees/Collect', [
            'filters' => ['q' => (string) $request->input('q', ''), 'class_id' => $classId],
            'found' => $student ? [] : $this->search((string) $request->input('q', ''), $classId),
            // closures: picking a student asks only for what changes
            'classes' => fn () => collect($this->classes())->map(fn ($c) => ['id' => $c['id'], 'label' => "{$c['label']} ({$c['session']})"]),
            'copies' => fn () => ['all' => Receipts::COPIES, 'usual' => Receipts::settings()['copies']],
            'student' => $student ? $this->panel($student, $accounts) : null,
            'methods' => fn () => DB::table('payment_methods as m')->join('cash_accounts as c', 'c.id', '=', 'm.cash_account_id')->where('m.is_active', true)->where('c.is_active', true)->where('m.id', '<>', \App\Services\Fees\Online\Setup::methodId())
                ->orderBy('m.sort_order')->get(['m.id', 'm.name', 'm.kind', 'm.reference']),
            // a new form gets a new token, so one payment cannot be saved twice
            'token' => (string) \Illuminate\Support\Str::uuid(), 'can' => $this->can($request),
            'today' => fn () => DB::table('fee_receipts')->where('date', now('Asia/Dhaka')->toDateString())->where('collected_by', $request->user()->id)->where('status', 'posted')
                ->selectRaw('COUNT(*) AS receipts, COALESCE(SUM(total), 0) AS total')->first(),
        ]);
    }

    private function panel(Student $s, Accounts $accounts): array
    {
        $on = now('Asia/Dhaka')->toDateString();
        $profile = Accounts::profile($s);
        $open = $accounts->open($profile, $on);
        $summary = app(PaySlips::class)->summary($profile, $open);

        return $this->brief($s) + [
            'month' => ['label' => $summary['label']] + array_map(fn (int $p) => $this->taka($p), array_diff_key($summary, ['label' => 1])),
            'guardian' => $s->guardian_name ?: $s->father_name, 'phone' => $s->guardian_phone ?: $s->father_phone,
            'dues' => $open->map(fn ($d) => ['id' => $d->id, 'head' => $d->head, 'period' => $d->period_label, 'session' => $d->academic_year, 'due_date' => $d->due_date,
                'overdue' => $d->due_date < $on, 'amount' => $d->amount, 'waiver' => $d->waiver, 'settled' => $this->taka((int) round(($d->paid + $d->discount) * 100)),
                'open' => $this->taka($d->open), 'late' => $this->taka($d->late)])->values(),
            'advance' => $this->taka($accounts->advance($profile)),
            'cancelled' => DB::table('fee_dues as d')->join('fee_heads as h', 'h.id', '=', 'd.fee_head_id')->join('fee_cancellations as c', 'c.id', '=', 'd.fee_cancellation_id')
                ->where('d.profile_id', $profile)->orderByDesc('d.id')->limit(10)->get(['d.id', 'h.name_en as head', 'd.period_label as period', 'd.amount', 'c.reason']),
            'waivers' => DB::table('fee_waivers as w')->join('fee_heads as h', 'h.id', '=', 'w.fee_head_id')->join('waiver_types as t', 't.id', '=', 'w.waiver_type_id')
                ->where('w.profile_id', $profile)->where('w.status', 'approved')->where('w.ends_on', '>=', $on)->get(['h.name_en as head', 't.name as type', 'w.mode', 'w.value', 'w.starts_on', 'w.ends_on']),
            'receipts' => DB::table('fee_receipts')->where('profile_id', $profile)->orderByDesc('id')->limit(5)->get(['id', 'receipt_no', 'date', 'total', 'status']),
        ];
    }

    private function choice(Request $request): array
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'];

        return $request->validate([
            'dues' => ['present', 'array', 'max:300'], 'dues.*' => ['integer'], 'amount' => $money, 'amounts' => ['nullable', 'array', 'max:300'], 'amounts.*' => $money,
            'discount' => $money, 'discount_reason' => ['nullable', 'string', 'max:255'], 'waive' => ['nullable', 'array', 'max:300'], 'waive.*' => ['integer'],
            'waive_reason' => ['nullable', 'string', 'max:255'], 'advance' => $money,
        ]);
    }

    public function quote(Request $request, Student $student, Collection $collection)
    {
        $user = $this->need($request, 'fees.collect');
        $q = $collection->quote($student->loadMissing('schoolClass'), $this->choice($request), $user);
        $money = fn (array $a) => array_map(fn ($v) => is_int($v) ? $this->taka($v) : $v, $a);

        return response()->json([
            'rows' => (object) collect($q['rows'])->mapWithKeys(fn ($r) => [$r['id'] => $money(array_intersect_key($r, array_flip(['open', 'late', 'waived', 'discount', 'pay', 'late_pay', 'after'])))])->all(),
            'totals' => $money($q['totals']), 'limits' => $money($q['limits']), 'errors' => $q['errors'], 'warnings' => $q['warnings'], 'order' => $q['order'],
        ]);
    }

    public function store(Request $request, Student $student, Collection $collection)
    {
        $user = $this->need($request, 'fees.collect');
        $choice = $this->choice($request);
        $d = $request->validate(['token' => ['required', 'uuid'], 'confirmed' => ['nullable', 'boolean'], 'note' => ['nullable', 'string', 'max:255'],
            'payments' => ['present', 'array', 'max:10'], 'payments.*.method' => ['required', 'integer'], 'payments.*.amount' => ['nullable', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'],
            'payments.*.reference' => ['nullable', 'string', 'max:80']]);
        $receipt = $collection->collect($student, $choice, $d['payments'], $d['token'], $user, (bool) ($d['confirmed'] ?? false), $d['note'] ?? null);

        return redirect()->route('fee.receipt', $receipt->id)->with('success', "Receipt {$receipt->receipt_no} saved.");
    }
}
