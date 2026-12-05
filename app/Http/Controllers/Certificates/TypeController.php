<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Controllers\Controller;
use App\Models\Certificates\Type;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The kinds of certificate the school gives. */
class TypeController extends Controller
{
    public function index(Request $request)
    {
        $this->allow($request);

        $search = trim((string) $request->input('search'));
        $audience = array_key_exists((string) $request->input('audience'), Type::AUDIENCES) ? (string) $request->input('audience') : '';
        $status = in_array($request->input('status'), ['active', 'inactive'], true) ? (string) $request->input('status') : '';

        $query = Type::query()->withCount(['issues', 'templates'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "{$search}%")))
            ->when($audience !== '', fn ($q) => $q->where('audience', $audience))
            ->when($status !== '', fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderBy('name');

        return Inertia::render('Certificates/Types', [
            'types'     => Lists::page($query, 12)->through(fn (Type $t) => $t->only(['id', 'name', 'code', 'audience', 'title', 'body', 'is_active', 'issues_count', 'templates_count'])),
            'filters'   => ['search' => $search, 'audience' => $audience, 'status' => $status],
            'audiences' => Type::AUDIENCES,
        ]);
    }

    public function store(Request $request)
    {
        $this->allow($request);

        $type = Type::create($this->data($request, null));

        return back()->with('success', "\"{$type->name}\" added.");
    }

    public function update(Request $request, Type $type)
    {
        $this->allow($request);

        $d = $this->data($request, $type);

        // numbers already given carry the code, and the records say for whom the type was
        if ($type->issues()->exists() && ($d['code'] !== $type->code || $d['audience'] !== $type->audience)) {
            return back()->withErrors(['code' => 'Certificates of this type were already issued, so its code and "given to" cannot change.']);
        }

        $type->update($d);

        return back()->with('success', "\"{$type->name}\" saved.");
    }

    public function destroy(Request $request, Type $type)
    {
        $this->allow($request);

        if ($type->issues()->exists()) {
            return back()->with('error', "\"{$type->name}\" has issued certificates, so it cannot be deleted. Switch it off instead.");
        }

        $type->delete();

        return back()->with('success', "\"{$type->name}\" deleted.");
    }

    private function data(Request $request, ?Type $type): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $d = $request->validate([
            'name'      => ['required', 'string', 'max:100', Rule::unique('cert_types', 'name')->ignore($type?->id)],
            'code'      => ['required', 'regex:/^[A-Z]{2,6}$/', Rule::unique('cert_types', 'code')->ignore($type?->id)],
            'audience'  => ['required', Rule::in(array_keys(Type::AUDIENCES))],
            'title'     => ['required', 'string', 'max:150'],
            'body'      => ['required', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ], ['code.regex' => 'The code is 2 to 6 English letters, for example TST.']);

        return $d;
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->canDo('certificates.setup'), 403);
    }
}
