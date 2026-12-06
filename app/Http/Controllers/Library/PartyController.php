<?php

namespace App\Http\Controllers\Library;

use App\Models\Library\Party;
use App\Models\Library\Trade;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Suppliers and customers of the business library. */
class PartyController extends LibraryController
{
    public const TYPES = ['student' => 'Student', 'teacher' => 'Teacher', 'guardian' => 'Guardian', 'other' => 'Other'];

    public function index(Request $request, string $kind)
    {
        $this->allow($request, 'business');
        $search = trim((string) $request->input('search'));
        $f = ['search' => $search, 'status' => in_array($request->input('status'), ['active', 'inactive'], true) ? (string) $request->input('status') : '', 'party_type' => array_key_exists((string) $request->input('party_type'), self::TYPES) ? (string) $request->input('party_type') : ''];
        $tradeKind = $kind === 'supplier' ? 'purchase' : 'sale';
        $sum = fn ($expr) => "(select coalesce(sum($expr), 0) from lib_trades t where t.party_id = lib_parties.id and t.kind = '$tradeKind')";

        $query = Party::query()->where('kind', $kind)->select('lib_parties.*')
            ->selectRaw($sum('t.total - t.returned') . ' as business')->selectRaw($sum('t.total - t.returned - t.paid') . ' as due')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "{$search}%")))
            ->when($f['status'] !== '', fn ($q) => $q->where('is_active', $f['status'] === 'active'))
            ->when($f['party_type'] !== '', fn ($q) => $q->where('party_type', $f['party_type']))
            ->orderBy('name');

        return Inertia::render('Library/Parties', [
            'kind' => $kind, 'types' => self::TYPES, 'filters' => $f, 'can' => $this->can($request, 'business'),
            'parties' => Lists::page($query, 15)->through(fn ($p) => $p->only(['id', 'name', 'party_type', 'phone', 'email', 'address', 'is_active']) + ['business' => round((float) $p->business, 2), 'due' => round((float) $p->due, 2)]),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow($request, 'business', 'manage');
        $d = $this->data($request) + $request->validate(['kind' => ['required', 'in:supplier,customer']]);
        Party::create($d);

        return back()->with('success', "\"{$d['name']}\" added.");
    }

    public function update(Request $request, Party $party)
    {
        $this->allow($request, 'business', 'manage');
        $party->update($this->data($request));

        return back()->with('success', "\"{$party->name}\" saved.");
    }

    public function destroy(Request $request, Party $party)
    {
        $this->allow($request, 'business', 'manage');
        if (Trade::where('party_id', $party->id)->exists()) {
            return back()->with('error', "\"{$party->name}\" has invoices, so it cannot be deleted. Switch it off instead.");
        }
        $party->delete();

        return back()->with('success', "\"{$party->name}\" deleted.");
    }

    public function search(Request $request)
    {
        $d = $request->validate(['kind' => ['required', 'in:supplier,customer'], 'q' => ['nullable', 'string', 'max:80']]);
        $this->allow($request, 'business');
        $q = trim((string) ($d['q'] ?? ''));

        return Party::where('kind', $d['kind'])->where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "{$q}%")))
            ->orderBy('name')->limit(15)->get()->map(fn ($p) => ['id' => $p->id, 'label' => $p->name, 'sub' => $p->phone]);
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'], 'party_type' => ['nullable', 'in:' . implode(',', array_keys(self::TYPES))],
            'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:120'], 'address' => ['nullable', 'string', 'max:250'], 'is_active' => ['required', 'boolean'],
        ]);
    }
}
