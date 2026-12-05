<?php

namespace App\Http\Controllers\IdCards;

use App\Http\Controllers\Controller;
use App\Models\IdCards\Card;
use App\Models\IdCards\CardBatch;
use App\Models\IdCards\CardDesign;
use App\Services\IdCards\CardIssuer;
use App\Services\IdCards\CardLayout;
use App\Services\IdCards\CardPeople;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Issuing ID cards, printing them and their history. */
class CardController extends Controller
{
    public function __construct(private CardPeople $people)
    {
    }

    public function home(Request $request)
    {
        $u = $request->user();

        if ($u->canDo('idcards.issue')) {
            return redirect()->route('idcards.create', 'student');
        }

        return redirect()->route($u->canDo('idcards.design') && ! $u->canDo('idcards.view') ? 'idcards.designs.index' : 'idcards.history');
    }

    public function create(Request $request, string $type)
    {
        $this->allow($request, 'idcards.issue');

        return Inertia::render('IdCards/Issue', [
            'type'    => $type,
            'classes' => $type === 'student' ? $this->people->classes() : [],
            'designs' => CardDesign::where('type', $type)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'layout', 'is_default']),
            'school'  => $this->people->school(),
            'limit'   => CardPeople::LIMIT,
            'can'     => ['design' => $request->user()->canDo('idcards.design')],
        ]);
    }

    /** the people who can be given a card; the designer uses it too, to preview with a real person */
    public function people(Request $request)
    {
        $this->allow($request, 'idcards.issue');

        $d = $request->validate([
            'type'     => ['required', Rule::in(array_keys(CardDesign::TYPES))],
            'class_id' => ['nullable', 'integer'],
            'q'        => ['nullable', 'string', 'max:100'],
        ]);

        $rows = $this->people->search($d['type'], isset($d['class_id']) ? (int) $d['class_id'] : null, trim((string) ($d['q'] ?? '')));

        // the card each one holds now, so nobody is given a second one by accident
        $held = Card::where('type', $d['type'])->whereIn('person_id', $rows->pluck('person_id'))->whereNull('voided_at')->orderBy('id')->pluck('serial', 'person_id');

        return response()->json($rows->map(fn ($r) => $r + ['card' => $held->get($r['person_id'])])->values());
    }

    public function issue(Request $request, CardIssuer $issuer, CardLayout $layouts)
    {
        $this->allow($request, 'idcards.issue');

        $d = $request->validate([
            'type'        => ['required', Rule::in(array_keys(CardDesign::TYPES))],
            'ids'         => ['required', 'array', 'min:1', 'max:' . CardPeople::LIMIT],
            'ids.*'       => ['integer'],
            'design_id'   => ['nullable', 'integer'],
            'layout'      => ['required_without:design_id', 'nullable', 'array'],
            'design_name' => ['nullable', 'string', 'max:100'],
            'issue_date'  => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:' . ($request->input('issue_date') ?: 'today')],
        ]);

        // a saved design is read from the database; a ready-made one comes with the request and is checked like any other
        $design = ! empty($d['design_id']) ? CardDesign::where('type', $d['type'])->findOrFail($d['design_id']) : null;
        $layout = $layouts->clean($design ? $design->layout : $d['layout']);

        $batch = $issuer->issue($d['type'], $d['ids'], $layout, $design?->name ?? ($d['design_name'] ?? 'Ready-made design'), $design?->id,
            $d['issue_date'] ?? null, $d['valid_until'] ?? null, $request->user());

        return redirect()->route('idcards.print', $batch->id)->with('success', $batch->cards()->count() . ' ID card(s) issued.');
    }

    public function history(Request $request)
    {
        $this->allowSeeing($request);

        $type = array_key_exists((string) $request->input('type'), CardDesign::TYPES) ? $request->input('type') : '';
        $status = in_array($request->input('status'), ['valid', 'expired', 'void'], true) ? $request->input('status') : '';
        $term = trim((string) $request->input('q'));
        $today = now()->toDateString();

        // the list needs neither the printed details nor the designs, which are the heavy columns
        $cards = Card::query()->select(['id', 'batch_id', 'serial', 'type', 'person_name', 'person_code', 'person_detail', 'print_count', 'voided_at', 'void_reason'])
            ->with(['batch:id,design_name,issue_date,valid_until,issued_by', 'batch.issuer:id,name'])
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($status === 'void', fn ($q) => $q->whereNotNull('voided_at'))
            ->when($status === 'valid', fn ($q) => $q->whereNull('voided_at')->whereHas('batch', fn ($b) => $b->where(fn ($w) => $w->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))))
            ->when($status === 'expired', fn ($q) => $q->whereNull('voided_at')->whereHas('batch', fn ($b) => $b->whereDate('valid_until', '<', $today)))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('serial', 'like', $term . '%')->orWhere('person_code', 'like', $term . '%')->orWhere('person_name', 'like', '%' . $term . '%')))
            ->orderByDesc('id')->paginate(25)->withQueryString()
            ->through(fn (Card $c) => [
                'id' => $c->id, 'batch_id' => $c->batch_id, 'serial' => $c->serial, 'type' => $c->type, 'name' => $c->person_name, 'code' => $c->person_code, 'detail' => $c->person_detail,
                'design' => $c->batch->design_name, 'issued' => $c->batch->issue_date->format('d M Y'), 'valid_until' => $c->batch->valid_until?->format('d M Y'),
                'by' => $c->batch->issuer?->name, 'prints' => $c->print_count,
                'status' => $c->voided_at ? 'void' : ($c->batch->valid_until && $c->batch->valid_until->toDateString() < $today ? 'expired' : 'valid'),
                'void_reason' => $c->void_reason,
            ]);

        return Inertia::render('IdCards/History', [
            'cards'   => $cards,
            'filters' => ['type' => $type, 'status' => $status, 'q' => $term],
            'can'     => ['issue' => $request->user()->canDo('idcards.issue')],
        ]);
    }

    /** a whole batch, or one card of it (?card=) */
    public function print(Request $request, CardBatch $batch)
    {
        $this->allowSeeing($request);

        $one = $request->integer('card') ?: null;
        $cards = $batch->cards()->when($one, fn ($q) => $q->whereKey($one))->get();
        abort_if($cards->isEmpty(), 404);

        return Inertia::render('IdCards/Print', [
            'batch' => ['id' => $batch->id, 'type' => $batch->type, 'design_name' => $batch->design_name, 'layout' => $batch->layout],
            'cards' => $cards->map(fn (Card $c) => ['id' => $c->id, 'serial' => $c->serial, 'name' => $c->person_name, 'data' => $this->details($c), 'void' => $c->voided_at !== null])->values(),
        ]);
    }

    public function printed(Request $request, CardBatch $batch)
    {
        $this->allowSeeing($request);

        $d = $request->validate(['ids' => ['required', 'array', 'max:' . CardPeople::LIMIT], 'ids.*' => ['integer']]);

        $batch->cards()->whereIn('id', $d['ids'])->whereNull('voided_at')->reorder()->increment('print_count', 1, ['last_printed_at' => now()]);

        return response()->noContent();
    }

    public function void(Request $request, \App\Models\IdCards\Card $card, CardIssuer $issuer)
    {
        $this->allow($request, 'idcards.issue');

        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $issuer->void($card, $request->user(), $d['reason']);

        return back()->with('success', "{$card->serial} was cancelled.");
    }

    /**
     * What a card prints: the person's details as issued, with the school's present name and logo. A replaced photo
     * deletes the old file, so a reprint then takes the person's present one.
     */
    private function details(Card $card): array
    {
        $data = $card->data;
        $photo = $data['photo'] ?? '';

        $stale = $photo !== '' && ! Storage::disk('public')->exists($photo);
        // a blood group or guardian number entered after the card was issued is printed on the reprint
        $empty = array_filter($card->type === 'student' ? ['blood_group', 'guardian_mobile'] : ['blood_group'], fn ($k) => ($data[$k] ?? '') === '');

        if ($stale || $empty) {
            $now = $this->people->find($card->type, [$card->person_id])->first()['data'] ?? [];

            foreach ($empty as $key) {
                $data[$key] = $now[$key] ?? '';
            }

            if ($stale) {
                $data['photo'] = $now['photo'] ?? '';
            }
        }

        return $data + $this->people->school();
    }

    private function allow(Request $request, string $ability): void
    {
        abort_unless($request->user()->canDo($ability), 403);
    }

    private function allowSeeing(Request $request): void
    {
        abort_unless($request->user()->canDo('idcards.view') || $request->user()->canDo('idcards.issue'), 403);
    }
}
