<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Controllers\Controller;
use App\Models\Certificates\Batch;
use App\Models\Certificates\Issue;
use App\Models\Certificates\Template;
use App\Models\Certificates\Type;
use App\Services\Certificates\CertificateLayout;
use App\Services\Certificates\Issuer;
use App\Services\Certificates\Recipients;
use App\Services\IdCards\CardPeople;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Issuing certificates and printing them. */
class IssueController extends Controller
{
    public function __construct(private Recipients $recipients, private CardPeople $people)
    {
    }

    public function create(Request $request)
    {
        $this->allow($request, 'certificates.issue');

        $types = Type::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'audience', 'title', 'body']);
        $type = $types->firstWhere('id', $request->integer('type')) ?? $types->first();

        return Inertia::render('Certificates/Issue', [
            'types'     => $types,
            'typeId'    => $type?->id,
            'templates' => $type ? Template::where(fn ($q) => $q->where('type_id', $type->id)->orWhereNull('type_id'))->orderByDesc('is_default')->orderBy('name')->limit(12)->get(['id', 'name', 'layout', 'is_default']) : [],
            'classes'   => $type?->audience === 'student' ? $this->people->classes() : [],
            'school'    => $this->people->school(),
            'limit'     => CardPeople::LIMIT,
            'can'       => ['setup' => $request->user()->canDo('certificates.setup')],
        ]);
    }

    /** the people who can be given a certificate of a type; the designer uses it too */
    public function people(Request $request)
    {
        abort_unless($request->user()->canDo('certificates.issue'), 403);

        $d = $request->validate(['type' => ['required', 'integer'], 'class_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100']]);
        $type = Type::findOrFail($d['type']);

        if ($type->audience === 'other') {
            return response()->json([]);
        }

        $rows = $this->recipients->search($type->audience, isset($d['class_id']) ? (int) $d['class_id'] : null, trim((string) ($d['q'] ?? '')));
        // who already holds one of this kind, so nobody gets a second by accident
        $held = Issue::where('type_id', $type->id)->whereIn('person_id', $rows->pluck('person_id'))->whereNull('voided_at')->orderBy('id')->pluck('number', 'person_id');

        return response()->json($rows->map(fn ($r) => $r + ['held' => $held->get($r['person_id'])])->values());
    }

    public function store(Request $request, Issuer $issuer, CertificateLayout $layouts)
    {
        $this->allow($request, 'certificates.issue');

        $d = $request->validate([
            'type_id'       => ['required', 'integer'],
            'ids'           => ['nullable', 'array', 'max:' . CardPeople::LIMIT],
            'ids.*'         => ['integer'],
            'names'         => ['nullable', 'string', 'max:20000'],
            'template_id'   => ['nullable', 'integer'],
            'layout'        => ['required_without:template_id', 'nullable', 'array'],
            'template_name' => ['nullable', 'string', 'max:100'],
            'title'         => ['required', 'string', 'max:150'],
            'body'          => ['required', 'string', 'max:2000'],
            'note'          => ['nullable', 'string', 'max:255'],
            'issue_date'    => ['nullable', 'date'],
        ]);

        $type = Type::where('is_active', true)->findOrFail($d['type_id']);
        $people = $type->audience === 'other' ? $this->recipients->typed((string) ($d['names'] ?? '')) : $this->recipients->find($type->audience, $d['ids'] ?? []);

        if ($people->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'Choose at least one person.']);
        }

        if ($people->count() > CardPeople::LIMIT) {
            throw ValidationException::withMessages(['ids' => 'At most ' . CardPeople::LIMIT . ' certificates can be issued at once.']);
        }

        $template = ! empty($d['template_id']) ? Template::where(fn ($q) => $q->where('type_id', $type->id)->orWhereNull('type_id'))->findOrFail($d['template_id']) : null;
        $layout = $layouts->clean($template ? $template->layout : $d['layout']);

        $batch = $issuer->issue($type, $people, $layout, $template?->name ?? ($d['template_name'] ?? 'Ready-made template'), $d['title'], $d['body'],
            (string) ($d['note'] ?? ''), $d['issue_date'] ?? null, $request->user());

        return redirect()->route('certs.print', $batch->id)->with('success', $people->count() . ' certificate(s) issued.');
    }

    /** a whole batch, or one certificate of it (?issue=) */
    public function print(Request $request, Batch $batch, Issuer $issuer)
    {
        $this->allowSeeing($request);

        $one = $request->integer('issue') ?: null;
        $issues = $batch->issues()->when($one, fn ($q) => $q->whereKey($one))->get();
        abort_if($issues->isEmpty(), 404);
        $school = $this->people->school();

        return Inertia::render('Certificates/Print', [
            'batch'  => ['id' => $batch->id, 'type' => $batch->type->name, 'template_name' => $batch->template_name, 'layout' => $batch->layout],
            'issues' => $issues->map(fn (Issue $i) => ['id' => $i->id, 'number' => $i->number, 'name' => $i->person_name, 'data' => $issuer->printable($i, $school), 'void' => $i->voided_at !== null])->values(),
        ]);
    }

    public function printed(Request $request, Batch $batch)
    {
        $this->allowSeeing($request);

        $d = $request->validate(['ids' => ['required', 'array', 'max:' . CardPeople::LIMIT], 'ids.*' => ['integer']]);
        $rows = fn () => $batch->issues()->whereIn('id', $d['ids'])->whereNull('voided_at')->reorder();

        $rows()->increment('print_count', 1, ['last_printed_at' => now()]);
        $rows()->where('delivery_status', 'pending')->update(['delivery_status' => 'ready']);

        return response()->noContent();
    }

    private function allow(Request $request, string $ability): void
    {
        abort_unless($request->user()->canDo($ability), 403);
    }

    private function allowSeeing(Request $request): void
    {
        abort_unless($request->user()->canDo('certificates.view') || $request->user()->canDo('certificates.issue'), 403);
    }
}
