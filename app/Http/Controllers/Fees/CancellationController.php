<?php

namespace App\Http\Controllers\Fees;

use App\Models\Fees\Cancellation;
use App\Models\Fees\Head;
use App\Models\Student;
use App\Services\Fees\Accounts;
use App\Services\Fees\DueCancellations;
use App\Services\Fees\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Due Cancellation: wrongly raised dues, one student's or a whole batch, through approval. */
class CancellationController extends Controller
{
    public function __construct(private DueCancellations $cancellations)
    {
    }

    public function index(Request $request, Accounts $accounts)
    {
        $user = $this->need($request, 'fees.reverse', 'fees.approve');
        $f = $request->validate(['session' => ['nullable', 'string', 'max:10'], 'class_id' => ['nullable', 'integer'], 'period' => ['nullable', 'string', 'max:40'], 'head' => ['nullable', 'integer'],
            'student' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:60']]);
        $classes = collect($this->classes());
        $session = ($f['session'] ?? null) ?: ($classes->first()['session'] ?? (string) now()->year);
        $classId = (int) ($f['class_id'] ?? 0);
        $period = (string) ($f['period'] ?? '');
        $student = ! empty($f['student']) ? Student::with('schoolClass')->find($f['student']) : null;

        return Inertia::render('Fees/Cancellations', [
            'classes' => $classes, 'session' => $session,
            'batch' => ['class_id' => $classId ?: '', 'period' => $period, 'head' => (int) ($f['head'] ?? 0) ?: '',
                'periods' => $classId ? DB::table('fee_dues')->where('class_id', $classId)->where('academic_year', $session)->whereNull('cancelled_at')->groupBy('period_key', 'period_label')
                    ->orderByRaw('MAX(id) DESC')->selectRaw('period_key AS `key`, period_label AS label')->get() : [],
                'check' => $classId && $period !== '' ? $this->cancellations->check($this->cancellations->batch($session, $classId, $period, (int) ($f['head'] ?? 0))) : null],
            'heads' => Head::orderBy('sort_order')->get(['id', 'name_en']),
            'q' => (string) ($f['q'] ?? ''), 'found' => $student ? [] : $this->search((string) ($f['q'] ?? '')),
            'student' => $student ? $this->brief($student) + ['dues' => $accounts->open(Accounts::profile($student), now('Asia/Dhaka')->toDateString())
                ->map(fn ($d) => ['id' => $d->id, 'head' => $d->head, 'period' => $d->period_label, 'amount' => $d->amount, 'open' => $this->taka($d->open),
                    // money already taken on it: its receipt is cancelled first
                    'received' => Money::paisa($d->amount) - Money::paisa($d->waiver) !== $d->open && DB::table('fee_receipt_items as i')->join('fee_receipts as r', 'r.id', '=', 'i.fee_receipt_id')
                        ->where('r.status', 'posted')->where('i.fee_due_id', $d->id)->exists()])->values()] : null,
            'requests' => DB::table('fee_cancellations as c')->join('users as u', 'u.id', '=', 'c.requested_by')->leftJoin('users as a', 'a.id', '=', 'c.decided_by')
                ->orderByRaw("c.status = 'pending' DESC")->orderByDesc('c.id')->select(['c.id', 'c.title', 'c.reason', 'c.dues', 'c.amount', 'c.status', 'c.remarks', 'c.requested_by',
                    'u.name as asked_by', 'a.name as decided_by', DB::raw('DATE(DATE_ADD(c.created_at, INTERVAL 6 HOUR)) as asked_on')])->paginate(20)->withQueryString(),
            'me' => $user->id, 'admin' => $user->role === 'admin', 'can' => $this->can($request),
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->need($request, 'fees.reverse');
        $d = $request->validate(['kind' => ['required', 'in:student,batch'], 'reason' => ['required', 'string', 'max:255'],
            'dues' => ['required_if:kind,student', 'array', 'max:300'], 'dues.*' => ['integer'], 'student_id' => ['required_if:kind,student', 'nullable', 'integer', 'exists:students,id'],
            'session' => ['required_if:kind,batch', 'nullable', 'string', 'max:10'], 'class_id' => ['required_if:kind,batch', 'nullable', 'integer', 'exists:classes,id'],
            'period' => ['required_if:kind,batch', 'nullable', 'string', 'max:40'], 'head' => ['nullable', 'integer']]);

        if ($d['kind'] === 'batch') {
            $dues = $this->cancellations->batch($d['session'], (int) $d['class_id'], $d['period'], (int) ($d['head'] ?? 0));
            $dues->isNotEmpty() || Money::fail('dues', 'This batch has no dues.');
            $class = collect($this->classes())->firstWhere('id', (int) $d['class_id']);
            $head = ! empty($d['head']) ? Head::find($d['head'])?->name_en : 'all fee heads';
            $title = "{$class['label']} ({$d['session']}), {$dues->first()->period_label}, {$head}";
            $ids = $dues->pluck('id')->all();
        } else {
            $student = Student::findOrFail($d['student_id']);
            // only this student's own dues
            $ids = DB::table('fee_dues')->where('profile_id', Accounts::profile($student))->whereIn('id', $d['dues'])->pluck('id')->all();
            $title = "{$student->student_name} ({$student->student_id}), " . count($ids) . ' due(s)';
        }

        $c = $this->cancellations->request($ids, $title, $d['reason'], $user);

        return redirect()->route('fee.cancellations')->with('success', "Cancellation of {$c->dues} due(s) is waiting for approval.");
    }

    /** the dues of one request, shown under it */
    public function items(Request $request, Cancellation $cancellation)
    {
        $this->need($request, 'fees.reverse', 'fees.approve');

        return response()->json(DB::table('fee_cancellation_items as i')->join('fee_dues as d', 'd.id', '=', 'i.fee_due_id')->join('students as s', 's.id', '=', 'd.student_id')
            ->join('fee_heads as h', 'h.id', '=', 'd.fee_head_id')->leftJoin('journal_entries as e', 'e.id', '=', 'i.journal_entry_id')->where('i.fee_cancellation_id', $cancellation->id)
            ->orderBy('s.student_name')->limit(500)->get(['i.id', 's.student_name as name', 's.student_id as code', 'h.name_en as head', 'd.period_label as period', 'd.amount', 'd.waiver', 'i.cancelled', 'e.voucher_no']));
    }

    public function decide(Request $request, Cancellation $cancellation)
    {
        $d = $request->validate(['approve' => ['required', 'boolean'], 'remarks' => ['nullable', 'string', 'max:255']]);
        $r = $this->cancellations->decide($cancellation, (bool) $d['approve'], $d['remarks'] ?? null, $request->user());

        return back()->with('success', ! $d['approve'] ? 'Rejected.' : "{$r['cancelled']} due(s) cancelled and posted." . ($r['skipped'] ? " {$r['skipped']} left out: money had been received." : ''));
    }
}
