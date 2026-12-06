<?php

namespace App\Http\Controllers\Sms;

use App\Models\Sms\Category;
use App\Models\Sms\Gateway;
use App\Models\Sms\Log;
use App\Models\Sms\Message;
use App\Services\Sms\Sender;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** SMS Report: the totals, the breakdowns, and every message with what its gateway really said. */
class ReportController extends SmsController
{
    private const EXPORT_LIMIT = 50000;

    public function index(Request $request)
    {
        $this->allow($request, 'sms.view');
        $f = $this->filters($request);
        $tab = in_array($request->input('tab'), ['summary', 'history'], true) ? $request->input('tab') : 'history';
        $f['tab'] = $tab;

        $out = ['tab' => $tab, 'filters' => $f, 'statuses' => Message::STATUSES, 'can' => $this->can($request),
            'gateways' => Gateway::orderBy('name')->get(['id', 'name']), 'categories' => Category::orderBy('name')->get(['id', 'name'])];

        if ($tab === 'summary') {
            return Inertia::render('Sms/Report', $out + ['summary' => $this->summary($f), 'page' => null]);
        }

        $page = Lists::page($this->query($f)->with(['gateway:id,name', 'category:id,name'])->orderByDesc('id'), 15)->through(fn (Message $m) => $this->row($m));

        return Inertia::render('Sms/Report', $out + ['page' => $page, 'summary' => null, 'totals' => $this->totals($f)]);
    }

    /** every detail of one message, with what the gateway answered (keys already removed) */
    public function show(Request $request, Message $message)
    {
        $this->allow($request, 'sms.view');
        $message->load(['gateway:id,name', 'category:id,name', 'template:id,name', 'user:id,name']);

        return response()->json($this->row($message) + [
            'template' => $message->template?->name, 'by' => $message->user?->name, 'attempts' => $message->attempts, 'recipient_type' => $message->recipient_type, 'source' => $message->source,
            'created_at' => self::local($message->created_at), 'next_attempt_at' => self::local($message->next_attempt_at),
            'logs' => Log::where('message_id', $message->id)->orderBy('id')->limit(30)->get()->map(fn ($l) => ['kind' => $l->kind, 'http' => $l->http_status, 'summary' => $l->summary, 'at' => self::local($l->created_at)]),
        ]);
    }

    public function retry(Request $request, Message $message)
    {
        $this->allow($request, 'sms.send');
        if ($message->status !== 'failed') {
            return back()->with('error', 'Only a failed message can be tried again.');
        }
        $message->update(['status' => 'pending', 'error' => null, 'attempts' => 0, 'next_attempt_at' => null, 'queued_at' => now()]);
        Sender::queue([$message->id]);
        $this->audit($request, 'sms.retry', 'sms_message', $message->id, $message->phone);

        return back()->with('success', 'The message is being sent again.');
    }

    public function cancel(Request $request, Message $message)
    {
        $this->allow($request, 'sms.send');
        $n = Message::whereKey($message->id)->whereIn('status', ['scheduled', 'pending'])->update(['status' => 'failed', 'error' => 'Cancelled by ' . $request->user()->name . '.']);
        $this->audit($request, 'sms.cancel', 'sms_message', $message->id, $message->phone);

        return $n ? back()->with('success', 'The message is cancelled.') : back()->with('error', 'This message is already on its way and cannot be cancelled.');
    }

    public function export(Request $request)
    {
        $this->allow($request, 'sms.view');
        $q = $this->query($this->filters($request))->with(['gateway:id,name', 'category:id,name'])->orderByDesc('id')->limit(self::EXPORT_LIMIT);

        return response()->streamDownload(function () use ($q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['SMS ID', 'Recipient', 'Mobile', 'Message', 'Category', 'Gateway', 'Segments', 'Cost', 'Status', 'Created', 'Sent', 'Delivered', 'Provider message ID', 'Error'], ',', '"', '');
            $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) ? "'" . $v : $v;
            foreach ($q->cursor() as $m) {
                fputcsv($out, array_map($safe, [$m->id, $m->recipient_name, $m->phone, $m->body, $m->category?->name, $m->gateway?->name, $m->segments, $m->cost, Message::STATUSES[$m->status] ?? $m->status, self::local($m->created_at), self::local($m->sent_at), self::local($m->delivered_at), $m->provider_message_id, $m->error]), ',', '"', '');
            }
            fclose($out);
        }, 'sms-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        [$from, $to] = $this->dates($request);

        return [
            'search' => trim((string) $request->input('search')), 'from' => $from, 'to' => $to,
            'status' => array_key_exists((string) $request->input('status'), Message::STATUSES) ? (string) $request->input('status') : '',
            'category' => (int) $request->input('category') ?: '', 'gateway' => (int) $request->input('gateway') ?: '',
        ];
    }

    private function query(array $f)
    {
        $s = $f['search'];

        return Message::query()
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('phone', 'like', "%{$s}%")->orWhere('recipient_name', 'like', "%{$s}%")->orWhere('provider_message_id', $s)->orWhere('body', 'like', "%{$s}%")))
            ->when($f['status'] !== '', fn ($q) => $q->where('status', $f['status']))
            ->when($f['category'], fn ($q, $v) => $q->where('category_id', $v))->when($f['gateway'], fn ($q, $v) => $q->where('gateway_id', $v))
            ->when($f['from'] !== '', fn ($q) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($f['from'], 'Asia/Dhaka')->utc()))
            ->when($f['to'] !== '', fn ($q) => $q->where('created_at', '<', \Illuminate\Support\Carbon::parse($f['to'], 'Asia/Dhaka')->addDay()->utc()));
    }

    private function row(Message $m): array
    {
        return ['id' => $m->id, 'recipient' => $m->recipient_name, 'phone' => $m->phone, 'body' => $m->body, 'category' => $m->category?->name, 'gateway' => $m->gateway?->name, 'segments' => $m->segments,
            'cost' => $m->cost, 'status' => $m->status, 'sent_at' => self::local($m->sent_at), 'delivered_at' => self::local($m->delivered_at), 'scheduled_at' => self::local($m->scheduled_at),
            'provider_id' => $m->provider_message_id, 'error' => $m->error, 'created_at' => self::local($m->created_at)];
    }

    /** the big numbers for the filtered messages, from one grouped query */
    private function totals(array $f): array
    {
        $by = $this->query($f)->selectRaw('status, count(*) as n, coalesce(sum(segments), 0) as seg, coalesce(sum(cost), 0) as cost')->groupBy('status')->get()->keyBy('status');
        $n = fn ($s) => (int) ($by[$s]->n ?? 0);

        return ['total' => (int) $by->sum('n'), 'sent' => $n('sent') + $n('delivered'), 'delivered' => $n('delivered'), 'accepted' => $n('sent'), 'failed' => $n('failed'), 'pending' => $n('pending') + $n('sending'), 'scheduled' => $n('scheduled'),
            'segments' => (int) $by->sum('seg'), 'cost' => round((float) $by->sum('cost'), 4)];
    }

    private function summary(array $f): array
    {
        $base = fn () => $this->query($f)->reorder();
        $cols = "count(*) as total, sum(status in ('sent','delivered')) as sent, sum(status = 'delivered') as delivered, sum(status = 'failed') as failed, coalesce(sum(segments),0) as segments, coalesce(sum(cost),0) as cost";
        $name = fn ($table, $ids) => DB::table($table)->whereIn('id', $ids)->pluck('name', 'id');

        $gw = $base()->selectRaw("gateway_id as k, $cols")->groupBy('gateway_id')->orderByDesc('total')->limit(30)->get();
        $cat = $base()->selectRaw("category_id as k, $cols")->groupBy('category_id')->orderByDesc('total')->limit(30)->get();
        $tpl = $base()->selectRaw("template_id as k, $cols")->groupBy('template_id')->orderByDesc('total')->limit(30)->get();
        $day = $base()->selectRaw("date(created_at) as k, $cols")->groupBy('k')->orderByDesc('k')->limit(31)->get();
        $who = $base()->selectRaw("phone as k, max(recipient_name) as name, $cols")->groupBy('phone')->orderByDesc('total')->limit(20)->get();

        $label = fn ($rows, $names, $none) => $rows->map(fn ($r) => (array) $r + ['label' => $names[$r->k] ?? $none])->all();

        return [
            'gateway' => $label($gw, $name('sms_gateways', $gw->pluck('k')), 'Deleted gateway'),
            'category' => $label($cat, $name('sms_categories', $cat->pluck('k')), 'No category'),
            'template' => $label($tpl, $name('sms_templates', $tpl->pluck('k')), 'Typed message'),
            'date' => $day->map(fn ($r) => (array) $r + ['label' => $r->k])->all(),
            'recipient' => $who->map(fn ($r) => (array) $r + ['label' => trim(($r->name ?: '') . ' ' . $r->k)])->all(),
            'totals' => $this->totals($f),
        ];
    }
}
