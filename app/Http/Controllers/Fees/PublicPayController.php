<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller as Base;
use App\Models\Fees\OnlinePayment;
use App\Models\Student;
use App\Services\Fees\Online\Payments;
use App\Services\Fees\Online\Setup;
use App\Services\Fees\Receipts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

/**
 * Pay Fees Online, on the website. A student is found as on the result page, by ID and date of birth together; wrong
 * details always give the same answer. The payment's own page is reached only by its long random address.
 */
class PublicPayController extends Base
{
    public function __construct(private Payments $payments)
    {
    }

    public function index(Request $request)
    {
        return Inertia::render('PublicPayFees', ['mode' => Setup::modeFor($request->user())]);
    }

    private function open(Request $request): string
    {
        $mode = Setup::modeFor($request->user());
        abort_if($mode === 'off', 403, 'Online payment is not open.');

        return $mode;
    }

    private function find(Request $request): ?Student
    {
        $d = $request->validate(['student_id' => ['required', 'string', 'max:30'], 'date_of_birth' => ['required', 'date_format:Y-m-d']]);

        return Payments::student($d['student_id'], $d['date_of_birth']);
    }

    public function dues(Request $request)
    {
        $this->open($request);
        $student = $this->find($request);

        return $student
            ? response()->json($this->payments->position($student))->header('Cache-Control', 'no-store')
            : response()->json(['message' => 'No student matches these details. Check the student ID and date of birth.'], 404);
    }

    public function pay(Request $request)
    {
        $mode = $this->open($request);
        $student = $this->find($request) ?? abort(404);
        $d = $request->validate(['dues' => ['required', 'array', 'min:1', 'max:300'], 'dues.*' => ['integer'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2']]);

        return response()->json(['url' => $this->payments->begin($student, $d['dues'], $d['amount'] ?? null, $mode === 'test')]);
    }

    /**
     * Where the gateway sends the visitor back, and its own notice (ipn). It posts from another site, so this answers
     * without a session: starting one here would replace the visitor's own. Nothing it says is believed, only checked.
     */
    public function returned(Request $request, string $token, string $result)
    {
        $p = OnlinePayment::where('token', $token)->firstOrFail();
        $said = strtoupper((string) $request->input('status'));

        match (true) {
            $result === 'success', in_array($said, ['VALID', 'VALIDATED'], true) => $this->payments->returned($p),
            $result === 'cancel', $said === 'CANCELLED' => $this->payments->gaveUp($p, 'cancelled'),
            default => $this->payments->gaveUp($p, 'failed'),
        };

        return $result === 'ipn' ? response('OK') : redirect()->route('pay-fees.status', $token, 303);
    }

    public function status(Receipts $receipts, string $token)
    {
        $p = OnlinePayment::with('receipt')->where('token', $token)->firstOrFail();

        // under `values`: a child's name is never sent out to be translated (see TranslatePublicPage)
        return Inertia::render('PublicPayStatus', ['values' => $this->state($p) + [
            'token' => $token, 'reference' => $p->tran_id, 'amount' => (float) $p->amount, 'test' => $p->sandbox, 'date' => $p->created_at->timezone('Asia/Dhaka')->toDateString(),
            'receipt' => $p->receipt ? ['data' => $receipts->data($p->receipt), 'frame' => $receipts->frame()] : null,
        ]]);
    }

    private function state(OnlinePayment $p): array
    {
        return ['status' => $p->status];
    }

    /** asked again and again by the page that waits for a receipt */
    public function check(string $token)
    {
        $p = OnlinePayment::where('token', $token)->firstOrFail();

        // on a quiet day the receipt is made here at once; when many pay together only one page at a time does so, the
        // others just read their row and the queue makes the receipts
        if ($p->status === 'checking' && $p->next_check_at?->lte(now())) {
            $turn = Cache::lock('fees-online-now', 60);

            if ($turn->get()) {
                try {
                    $this->payments->settle(collect([$p]));
                    $p->refresh();
                } finally {
                    $turn->release();
                }
            }
        }

        return response()->json($this->state($p))->header('Cache-Control', 'no-store');
    }
}
