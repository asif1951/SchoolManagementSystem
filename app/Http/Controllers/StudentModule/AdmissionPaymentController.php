<?php

namespace App\Http\Controllers\StudentModule;

use App\Http\Controllers\Controller;
use App\Jobs\RunExport;
use App\Models\BackgroundTask;
use App\Models\AdmissionPayment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\AdmissionPayments;
use App\Services\Fees\Admission;
use App\Services\TabulationBuilder;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Admission Payment Summary: what admission costs, what has been collected, who still owes — by session, class,
 * date and method — with receipts and Excel / CSV export. Needs `students.admission_payments`.
 */
class AdmissionPaymentController extends Controller
{
    public function __construct(private AdmissionPayments $payments)
    {
    }

    public function index(Request $request)
    {
        $years = SchoolClass::query()->distinct()->orderByDesc('academic_year')->pluck('academic_year')->map(fn ($y) => (string) $y)->all() ?: [(string) now()->year];
        $session = (string) $request->input('session', $years[0]);
        $class = $request->input('class_name') ?: null;
        $method = mb_substr((string) $request->input('method'), 0, 60) ?: null;
        [$from, $to] = [$this->date($request->input('from')), $this->date($request->input('to'))];

        $classNames = SchoolClass::where('academic_year', $session)->distinct()->pluck('class_name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        $summary = $this->payments->summary($session, $class, $from, $to, $method);
        $set = $this->payments->fees($session);

        return Inertia::render('StudentModule/AdmissionPayments', [
            'years'      => $years,
            'classNames' => $classNames,
            'filters'    => ['session' => $session, 'class_name' => $class ?? '', 'method' => $method ?? '', 'from' => $from ?? '', 'to' => $to ?? ''],
            'summary'    => $summary,
            'fees'       => $classNames->map(fn ($n) => ['class_name' => $n, 'amount' => $set[$n] ?? 0])->all(),
            // the payment methods of Accounts; the filter also knows the names on earlier receipts
            'methods'    => $this->methods(),
            'methodNames' => collect(AdmissionPayment::METHODS)->values()->merge(array_column($this->methods(), 'name'))->merge(array_keys($summary['by_method']))->unique()->values(),
            'recent'     => $this->recent($session),
            'can'        => ['collect' => $request->user()->canDo('fees.collect')],
            'token'      => (string) Str::uuid(),
            'flash'      => session()->only(['success', 'error']),
        ]);
    }

    public function saveFees(Request $request)
    {
        $d = $request->validate([
            'session' => ['required', 'digits:4'],
            'fees'    => ['required', 'array', 'max:100'],
            'fees.*'  => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);

        $this->payments->setFees($d['session'], $d['fees'], $request->user());

        return back()->with('success', 'Admission fees saved.');
    }

    public function store(Request $request)
    {
        // taking money needs the collection permission as well as this screen
        abort_unless($request->user()->canDo('fees.collect'), 403);

        $d = $request->validate([
            'enrollment_id' => ['required', 'integer', 'exists:students,id'],
            'amount'        => ['required', 'numeric', 'gt:0', 'max:10000000', 'decimal:0,2'],
            'method'        => ['required', 'integer'],
            'reference'     => ['nullable', 'string', 'max:80'],
            'note'          => ['nullable', 'string', 'max:255'],
            'token'         => ['nullable', 'uuid'],
        ]);

        $receipt = $this->payments->record(Student::findOrFail($d['enrollment_id']), (float) $d['amount'], (int) $d['method'], $d['reference'] ?? null, $d['note'] ?? null, $request->user(), $d['token'] ?? null);

        return redirect()->route('fee.receipt', $receipt->id)->with('success', "Receipt {$receipt->receipt_no} saved.");
    }

    private function methods(): array
    {
        return DB::table('payment_methods as m')->join('cash_accounts as c', 'c.id', '=', 'm.cash_account_id')->where('m.is_active', true)->where('c.is_active', true)
            ->orderBy('m.sort_order')->get(['m.id', 'm.name', 'm.reference'])->map(fn ($m) => (array) $m)->all();
    }

    /** the latest admission receipts: fee receipts, and the ones made here before */
    private function recent(string $session): array
    {
        $new = DB::table('fee_receipts as r')->join('fee_receipt_items as i', 'i.fee_receipt_id', '=', 'r.id')->join('fee_dues as d', 'd.id', '=', 'i.fee_due_id')
            ->join('students as s', 's.id', '=', 'r.student_id')->where('d.fee_head_id', Admission::headId())->where('d.academic_year', $session)->orderByDesc('r.id')->limit(15)
            ->get(['r.id', 'r.receipt_no', 'r.status', 'r.created_at', 'i.paid', 's.student_name'])
            ->map(fn ($r) => ['key' => "f{$r->id}", 'id' => $r->id, 'legacy' => false, 'receipt' => $r->receipt_no, 'student' => $r->student_name, 'amount' => (float) $r->paid,
                'at' => $r->created_at, 'void' => $r->status === 'cancelled']);
        $old = AdmissionPayment::with('enrollment:id,student_name')->where('academic_year', $session)->latest('id')->limit(15)->get()
            ->map(fn ($p) => ['key' => "a{$p->id}", 'id' => $p->id, 'legacy' => true, 'receipt' => $p->receipt_no, 'student' => $p->enrollment?->student_name, 'amount' => (float) $p->amount,
                'at' => (string) $p->created_at, 'void' => $p->voided_at !== null]);

        return $new->concat($old)->sortByDesc('at')->take(15)->values()->all();
    }

    public function void(Request $request, AdmissionPayment $payment)
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $this->payments->void($payment, $request->user(), $d['reason']);

        return back()->with('success', "Receipt {$payment->receipt_no} was voided.");
    }

    public function receipt(AdmissionPayment $payment, TabulationBuilder $school)
    {
        $payment->load('enrollment.schoolClass', 'collector:id,name');

        return view('print.receipt', [
            'p' => $payment, 'school' => $school->school(), 'frameColor' => $school->school()['color'], 'orientation' => 'portrait', 'asked' => 'portrait',
            'examTypes' => [], 'examValue' => '', 'methods' => AdmissionPayment::METHODS,
        ]);
    }

    /** the students with dues as Excel (.xlsx) or CSV; cells are formula-safe, large lists are made in the background */
    public function export(Request $request)
    {
        $session = (string) $request->input('session');
        abort_unless(preg_match('/^\d{4}$/', $session) === 1, 422);

        $user = $request->user();
        $format = $request->input('format') === 'csv' ? 'csv' : 'xlsx';
        $payload = ['kind' => 'dues', 'session' => $session, 'class_name' => $request->input('class_name') ?: null, 'to' => $this->date($request->input('to')), 'format' => $format,
                    'name' => 'admission-dues-' . $session . '.' . $format, 'sheet' => 'Dues'];

        $count = $this->payments->summary($session, $payload['class_name'], null, $payload['to'])['with_dues_count'];

        if ($count > StudentReportController::INLINE_ROWS) {
            $task = BackgroundTask::queue('export', $user, $payload, $count);
            RunExport::dispatch($task->id);

            return redirect()->route('sm.exports.show', $task->id);
        }

        $path = tempnam(sys_get_temp_dir(), 'ex');
        RunExport::write(RunExport::rows($payload, $user), $format, $path, 'Dues');

        return response()->download($path, $payload['name'], [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** a student to take a payment from: searches the session's students by code or name */
    public function find(Request $request)
    {
        $q = trim((string) $request->input('q'));

        if (strlen($q) < 2) {
            return response()->json([]);
        }

        return response()->json(
            Student::query()->join('classes', 'classes.id', '=', 'students.class_id')
                ->where('students.academic_year', (int) $request->input('session', now()->year))->where('students.status', 'active')
                ->where(fn ($w) => $w->where('students.student_id', $q)->orWhere('students.student_name', 'like', $q . '%'))
                ->orderBy('students.student_name')->limit(10)
                ->get(['students.id', 'students.student_name as name', 'students.student_id as code', 'classes.class_name as cls_name', 'classes.section as cls_section'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'code' => $s->code, 'class' => trim($s->cls_name . ' ' . $s->cls_section)])
        );
    }

    private function date(?string $value): ?string
    {
        return \App\Support\Normalize::parseDate($value);
    }
}
