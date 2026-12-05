<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Controllers\Controller;
use App\Models\Certificates\Delivery;
use App\Models\Certificates\Issue;
use App\Models\Certificates\Type;
use App\Services\Certificates\Issuer;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The certificate report and the delivery desk. */
class RecordController extends Controller
{
    private const EXPORT_LIMIT = 20000;

    public function home(Request $request)
    {
        $u = $request->user();

        return redirect()->route(match (true) {
            $u->canDo('certificates.issue') => 'certs.issue.create',
            $u->canDo('certificates.view') => 'certs.report',
            default => 'certs.types.index',
        });
    }

    public function report(Request $request)
    {
        abort_unless($request->user()->canDo('certificates.view') || $request->user()->canDo('certificates.issue'), 403);

        return $this->listing($request, 'report');
    }

    public function delivery(Request $request)
    {
        abort_unless($request->user()->canDo('certificates.issue'), 403);

        return $this->listing($request, 'delivery');
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->canDo('certificates.view') || $request->user()->canDo('certificates.issue'), 403);

        $query = $this->filtered($this->filters($request, 'report'))->with(['type:id,name'])->limit(self::EXPORT_LIMIT);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Number', 'Type', 'Name', 'ID', 'Detail', 'Issue date', 'Delivery', 'Method', 'Received by', 'Delivered at', 'Prints', 'Status', 'Cancel reason'], ',', '"', '');

            foreach ($query->cursor() as $i) {
                fputcsv($out, array_map($this->safe(...), [
                    $i->number, $i->type?->name, $i->person_name, $i->person_code, $i->person_detail, $i->issue_date->format('Y-m-d'),
                    Issue::DELIVERY[$i->delivery_status] ?? $i->delivery_status, Issue::METHODS[$i->delivery_method] ?? '', $i->delivered_to,
                    $i->delivered_at?->format('Y-m-d H:i'), $i->print_count, $i->voided_at ? 'Cancelled' : 'Valid', $i->void_reason,
                ]), ',', '"', '');
            }

            fclose($out);
        }, 'certificates-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** one or many certificates moved to a new delivery state */
    public function deliver(Request $request)
    {
        abort_unless($request->user()->canDo('certificates.issue'), 403);

        $d = $request->validate([
            'ids'       => ['required', 'array', 'min:1', 'max:200'],
            'ids.*'     => ['integer'],
            'status'    => ['required', Rule::in(array_keys(Issue::DELIVERY))],
            'method'    => ['nullable', 'required_if:status,delivered', Rule::in(array_keys(Issue::METHODS))],
            'recipient' => ['nullable', 'string', 'max:150'],
            'note'      => ['nullable', 'string', 'max:255'],
        ], ['method.required_if' => 'Choose how it was delivered.']);

        $count = DB::transaction(function () use ($d, $request) {
            $ids = Issue::whereIn('id', $d['ids'])->whereNull('voided_at')->lockForUpdate()->pluck('id');
            $done = $d['status'] === 'delivered';

            Issue::whereIn('id', $ids)->update([
                'delivery_status' => $d['status'], 'delivery_method' => $done ? $d['method'] : null,
                'delivered_to' => $done ? ($d['recipient'] ?? null) : null, 'delivered_at' => $done ? now() : null,
            ]);

            Delivery::insert($ids->map(fn ($id) => [
                'issue_id' => $id, 'status' => $d['status'], 'method' => $done ? $d['method'] : null, 'recipient' => $d['recipient'] ?? null,
                'note' => $d['note'] ?? null, 'user_id' => $request->user()->id, 'created_at' => now(),
            ])->all());

            return $ids->count();
        });

        return back()->with($count ? 'success' : 'error', $count ? "{$count} certificate(s) marked " . strtolower(Issue::DELIVERY[$d['status']]) . '.' : 'A cancelled certificate cannot be delivered.');
    }

    public function history(Request $request, Issue $issue)
    {
        abort_unless($request->user()->canDo('certificates.view') || $request->user()->canDo('certificates.issue'), 403);

        return response()->json($issue->deliveries()->with('user:id,name')->limit(50)->get()->map(fn (Delivery $d) => [
            'status' => Issue::DELIVERY[$d->status] ?? $d->status, 'method' => Issue::METHODS[$d->method] ?? '', 'recipient' => $d->recipient,
            'note' => $d->note, 'by' => $d->user?->name, 'at' => $d->created_at?->format('d M Y, h:i A'),
        ]));
    }

    /** the online copy switched on or off */
    public function link(Request $request, Issue $issue)
    {
        abort_unless($request->user()->canDo('certificates.issue'), 403);

        $issue->update(['link_enabled' => ! $issue->link_enabled]);

        return back()->with('success', "Online copy of {$issue->number} switched " . ($issue->link_enabled ? 'on.' : 'off.'));
    }

    public function void(Request $request, Issue $issue, Issuer $issuer)
    {
        abort_unless($request->user()->canDo('certificates.issue'), 403);

        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $issuer->void($issue, $request->user(), $d['reason']);

        return back()->with('success', "{$issue->number} was cancelled.");
    }

    private function listing(Request $request, string $mode)
    {
        $f = $this->filters($request, $mode);

        // the figures above the list follow every filter but the delivery one
        $by = $this->filtered(['delivery' => ''] + $f)->reorder()->toBase()
            ->selectRaw('delivery_status, voided_at IS NOT NULL AS void, COUNT(*) AS n')->groupBy('delivery_status', 'void')->get();
        $valid = $by->where('void', 0)->pluck('n', 'delivery_status');

        $query = $this->filtered($f)->select(['id', 'batch_id', 'type_id', 'number', 'person_name', 'person_code', 'person_detail', 'issue_date', 'token', 'link_enabled',
            'delivery_status', 'delivery_method', 'delivered_to', 'delivered_at', 'print_count', 'voided_at', 'void_reason'])
            ->with(['type:id,name', 'batch:id,issued_by', 'batch.issuer:id,name']);

        return Inertia::render('Certificates/Records', [
            'mode'    => $mode,
            'records' => Lists::page($query, 20)->through(fn (Issue $i) => [
                'id' => $i->id, 'batch_id' => $i->batch_id, 'number' => $i->number, 'type' => $i->type?->name, 'name' => $i->person_name, 'code' => $i->person_code,
                'detail' => $i->person_detail, 'issued' => $i->issue_date->format('d M Y'), 'by' => $i->batch?->issuer?->name,
                'delivery' => $i->delivery_status, 'method' => Issue::METHODS[$i->delivery_method] ?? '', 'to' => $i->delivered_to, 'delivered' => $i->delivered_at?->format('d M Y'),
                'prints' => $i->print_count, 'void' => $i->voided_at !== null, 'void_reason' => $i->void_reason,
                'link' => $i->link_enabled, 'url' => route('certificate.verify', $i->token),
            ]),
            'stats'   => [
                'total' => (int) $by->sum('n'), 'pending' => (int) ($valid['pending'] ?? 0), 'ready' => (int) ($valid['ready'] ?? 0),
                'delivered' => (int) ($valid['delivered'] ?? 0), 'void' => (int) $by->where('void', 1)->sum('n'),
            ],
            'filters' => $f,
            'types'   => Type::orderBy('name')->get(['id', 'name']),
            'words'   => ['delivery' => Issue::DELIVERY, 'methods' => Issue::METHODS],
            'can'     => ['issue' => $request->user()->canDo('certificates.issue')],
        ]);
    }

    private function filters(Request $request, string $mode): array
    {
        $date = fn (string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input($k)) ? (string) $request->input($k) : '';
        $delivery = (string) $request->input('delivery', $mode === 'delivery' ? 'open' : '');

        return [
            'search'   => trim((string) $request->input('search')),
            'type'     => $request->integer('type') ?: '',
            'delivery' => in_array($delivery, [...array_keys(Issue::DELIVERY), 'open', 'all'], true) ? $delivery : '',
            'status'   => in_array($request->input('status'), ['valid', 'void'], true) ? (string) $request->input('status') : '',
            'from'     => $date('from'),
            'to'       => $date('to'),
        ];
    }

    private function filtered(array $f)
    {
        $term = $f['search'];

        return Issue::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', $term . '%')->orWhere('person_code', 'like', $term . '%')->orWhere('person_name', 'like', '%' . $term . '%')))
            ->when($f['type'], fn ($q, $v) => $q->where('type_id', $v))
            ->when($f['delivery'] === 'open', fn ($q) => $q->whereIn('delivery_status', ['pending', 'ready'])->whereNull('voided_at'))
            ->when(array_key_exists($f['delivery'], Issue::DELIVERY), fn ($q) => $q->where('delivery_status', $f['delivery']))
            ->when($f['status'] === 'valid', fn ($q) => $q->whereNull('voided_at'))
            ->when($f['status'] === 'void', fn ($q) => $q->whereNotNull('voided_at'))
            ->when($f['from'], fn ($q, $v) => $q->where('issue_date', '>=', $v))
            ->when($f['to'], fn ($q, $v) => $q->where('issue_date', '<=', $v))
            ->orderByDesc('id');
    }

    /** a spreadsheet must never take a typed name for a formula */
    private function safe(mixed $v): string
    {
        $v = (string) $v;

        return $v !== '' && str_contains("=+-@\t\r", $v[0]) ? "'" . $v : $v;
    }
}
