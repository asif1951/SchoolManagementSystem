<?php

namespace App\Http\Controllers\Fees;

use App\Models\Accounts\FiscalYear;
use App\Models\AuditLog;
use App\Models\Fees\OnlinePayment;
use App\Services\Fees\Online\Payments;
use App\Services\Fees\Online\Setup;
use App\Services\Fees\Online\SslCommerz;
use App\Support\Lists;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Online Payments: what was paid on the website, the few that need a person, and the gateway's settings. */
class OnlineController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->need($request, 'fees.view', 'fees.reports', 'fees.manage_structures');
        $f = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'search' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:' . implode(',', array_keys(OnlinePayment::STATUSES))]]);
        $f = array_map('strval', array_replace(['search' => '', 'status' => '', 'from' => '', 'to' => ''], $f));
        $day = fn (string $d) => CarbonImmutable::parse($d, 'Asia/Dhaka')->utc();
        $like = addcslashes(trim($f['search']), '%_\\') . '%';

        $base = OnlinePayment::query()
            ->when($f['from'] !== '', fn ($q) => $q->where('online_payments.created_at', '>=', $day($f['from'])))
            ->when($f['to'] !== '', fn ($q) => $q->where('online_payments.created_at', '<', $day($f['to'])->addDay()))
            ->when(trim($f['search']) !== '', fn ($q) => $q->where(fn ($w) => $w->where('tran_id', 'like', $like)->orWhere('bank_tran_id', 'like', $like)
                ->orWhereIn('student_id', DB::table('students')->select('id')->where('student_id', 'like', $like)->orWhere('student_name', 'like', "%{$like}"))));

        $sum = (clone $base)->where('status', 'paid')->where('sandbox', false)->selectRaw('COUNT(*) AS n, COALESCE(SUM(received), 0) AS amount, COALESCE(SUM(charge), 0) AS charge')->toBase()->first();

        return Inertia::render('Fees/Online', [
            'filters' => $f, 'statuses' => OnlinePayment::STATUSES,
            'rows' => Lists::page($base->with(['student' => fn ($q) => $q->withTrashed()->select('id', 'student_id', 'student_name', 'class_id')->with('schoolClass:id,class_name,section'), 'receipt:id,receipt_no'])
                ->when($f['status'] !== '', fn ($q) => $q->where('status', $f['status']))->orderByDesc('id'), 25)
                ->through(fn ($p) => ['id' => $p->id, 'tran_id' => $p->tran_id, 'bank_tran_id' => $p->bank_tran_id, 'card' => $p->card_type, 'amount' => $p->received ?? $p->amount, 'charge' => $p->charge,
                    'status' => $p->status, 'problem' => $p->problem, 'note' => $p->note, 'test' => $p->sandbox, 'at' => $p->created_at->timezone('Asia/Dhaka')->format('d M Y, h:i A'),
                    'student' => $p->student?->student_name, 'code' => $p->student?->student_id, 'class' => trim(($p->student?->schoolClass?->class_name ?? '') . ' ' . ($p->student?->schoolClass?->section ?? '')),
                    'receipt' => $p->receipt?->only(['id', 'receipt_no'])]),
            'sum' => $sum, 'attention' => OnlinePayment::where('status', 'attention')->count(),
            'setup' => $user->canDo('fees.manage_structures') ? Setup::safe() + ['page' => route('pay-fees'),
                'year' => FiscalYear::where('starts_on', '<=', $today = now('Asia/Dhaka')->toDateString())->where('ends_on', '>=', $today)->whereNull('closed_at')->exists()] : null,
            'can' => ['resolve' => $user->canDo('fees.reverse') || $user->canDo('fees.approve')],
        ]);
    }

    public function save(Request $request, SslCommerz $gateway)
    {
        $user = $this->need($request, 'fees.manage_structures');
        $has = Setup::safe();
        $d = $request->validate(['mode' => ['required', 'in:off,test,live'], 'test_id' => ['nullable', 'required_if:mode,test', 'string', 'max:100'], 'live_id' => ['nullable', 'required_if:mode,live', 'string', 'max:100'],
            'test_password' => ['nullable', $has['has_test_password'] ? 'string' : 'required_if:mode,test', 'string', 'max:200'],
            'live_password' => ['nullable', $has['has_live_password'] ? 'string' : 'required_if:mode,live', 'string', 'max:200']],
            ['*.required_if' => 'Fill this in to switch it on.']);

        $said = DB::transaction(function () use ($d, $user, $gateway) {
            Setup::save($d, $user);
            $said = $d['mode'] === 'off' ? 'ok' : $gateway->ping($d['mode'] === 'test');
            // wrong details are not kept: the page would be open and nobody could pay
            $said !== 'refused' || \App\Services\Fees\Money::fail("{$d['mode']}_password", 'SSLCommerz does not accept this Store ID and password.');
            AuditLog::record($user, 'fee.online_setup', ['mode' => $d['mode'], 'test_id' => $d['test_id'] ?? '', 'live_id' => $d['live_id'] ?? ''], $user->id);

            return $said;
        });

        return $said === 'silent'
            ? back()->with('warning', 'Saved, but SSLCommerz did not answer, so the Store ID and password could not be checked. Save again in a while.')
            : back()->with('success', ['off' => 'Online payment is off.', 'test' => 'Saved. SSLCommerz accepted the test store.', 'live' => 'Online payment is live.'][$d['mode']]);
    }

    public function resolve(Request $request, OnlinePayment $payment, Payments $payments)
    {
        $user = $this->need($request, 'fees.reverse', 'fees.approve');
        $d = $request->validate(['how' => ['required', 'in:retry,place,refund'], 'note' => ['nullable', 'required_if:how,refund', 'string', 'max:255']], ['note.required_if' => 'Write how it was given back.']);
        $payments->resolve($payment, $d['how'], $d['note'] ?? null, $user);

        return back()->with('success', $d['how'] === 'refund' ? 'Marked as refunded.' : 'The receipt was made.');
    }
}
