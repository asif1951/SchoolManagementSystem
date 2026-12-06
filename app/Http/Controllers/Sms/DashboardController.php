<?php

namespace App\Http\Controllers\Sms;

use App\Models\Sms\Gateway;
use App\Models\Sms\Message;
use App\Models\Sms\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends SmsController
{
    public function index(Request $request)
    {
        $this->allow($request, 'sms.view', 'sms.send', 'sms.setup');

        $by = Message::query()->selectRaw('status, count(*) as n, coalesce(sum(segments),0) as seg, coalesce(sum(cost),0) as cost')->groupBy('status')->get()->keyBy('status');
        $n = fn ($s) => (int) ($by[$s]->n ?? 0);

        $start = now('Asia/Dhaka')->startOfMonth()->subMonths(5)->utc();
        $months = Message::query()->where('created_at', '>=', $start)->selectRaw("substr(created_at, 1, 7) as m, count(*) as n, sum(status = 'delivered') as delivered, sum(status = 'failed') as failed")->groupBy('m')->get()->keyBy('m');
        $chart = collect(range(0, 5))->map(function ($i) use ($start, $months) {
            $d = $start->copy()->timezone('Asia/Dhaka')->addMonths($i);
            $r = $months[$d->format('Y-m')] ?? null;

            return ['month' => $d->format('M y'), 'total' => (int) ($r->n ?? 0), 'delivered' => (int) ($r->delivered ?? 0), 'failed' => (int) ($r->failed ?? 0)];
        })->all();

        $perf = Message::query()->selectRaw("gateway_id, count(*) as total, sum(status = 'delivered') as delivered, sum(status = 'sent') as accepted, sum(status = 'failed') as failed")->groupBy('gateway_id')->get();
        $names = Gateway::whereIn('id', $perf->pluck('gateway_id'))->pluck('name', 'id');
        $default = Gateway::where('is_default', true)->first(['id', 'name', 'balance', 'balance_checked_at']);

        return Inertia::render('Sms/Dashboard', [
            'cards' => ['total' => (int) $by->sum('n'), 'sent' => $n('sent') + $n('delivered'), 'delivered' => $n('delivered'), 'accepted' => $n('sent'), 'failed' => $n('failed'), 'pending' => $n('pending') + $n('sending'), 'scheduled' => $n('scheduled'),
                'segments' => (int) $by->sum('seg'), 'cost' => round((float) $by->sum('cost'), 4)],
            'balance' => $default ? ['gateway' => $default->name, 'value' => $default->balance, 'at' => self::local($default->balance_checked_at)] : null,
            'chart' => $chart,
            'gateways' => $perf->map(fn ($r) => ['name' => $names[$r->gateway_id] ?? 'Deleted gateway', 'total' => (int) $r->total, 'delivered' => (int) $r->delivered, 'accepted' => (int) $r->accepted, 'failed' => (int) $r->failed])->values(),
            'recent' => Message::with(['gateway:id,name', 'category:id,name'])->orderByDesc('id')->limit(8)->get()->map(fn ($m) => ['id' => $m->id, 'recipient' => $m->recipient_name, 'phone' => $m->phone, 'category' => $m->category?->name, 'status' => $m->status, 'at' => self::local($m->sent_at ?? $m->created_at)]),
            'rules' => Rule::orderBy('id')->get(['id', 'name', 'is_active']),
            'hasGateway' => Gateway::where('is_active', true)->exists(),
            'can' => $this->can($request),
        ]);
    }
}
