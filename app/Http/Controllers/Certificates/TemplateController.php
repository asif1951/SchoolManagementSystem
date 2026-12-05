<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Controllers\Controller;
use App\Models\Certificates\Template;
use App\Models\Certificates\Type;
use App\Services\Certificates\CertificateLayout;
use App\Services\IdCards\CardPeople;
use App\Support\DesignPicture;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** The saved certificate designs and the designer. */
class TemplateController extends Controller
{
    public function __construct(private CardPeople $people, private CertificateLayout $layouts)
    {
    }

    public function index(Request $request)
    {
        $this->allow($request);

        $search = trim((string) $request->input('search'));
        $type = $request->integer('type') ?: '';

        $query = Template::query()->with('type:id,name')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($type, fn ($q) => $q->where('type_id', $type))
            ->orderByDesc('is_default')->orderBy('name')->orderBy('id');

        return Inertia::render('Certificates/Templates', [
            'templates' => Lists::page($query, 6)->through(fn (Template $t) => [
                'id' => $t->id, 'name' => $t->name, 'type' => $t->type?->name ?? 'Every type', 'type_id' => $t->type_id, 'layout' => $t->layout,
                'is_default' => $t->is_default, 'updated' => $t->updated_at->format('d M Y'),
            ]),
            'filters' => ['search' => $search, 'type' => $type],
            'types'   => Type::orderBy('name')->get(['id', 'name', 'audience', 'title', 'body']),
            'school'  => $this->people->school(),
        ]);
    }

    public function create(Request $request)
    {
        $this->allow($request);

        $type = Type::findOrFail($request->integer('type'));

        return $this->editor($request, null, $type, (string) $request->input('preset', ''), (string) $request->input('orientation', ''));
    }

    public function edit(Request $request, Template $template)
    {
        $this->allow($request);

        // a design for every type is shown with the first type's wording
        return $this->editor($request, $template, $template->type ?? Type::orderBy('id')->firstOrFail(), '', '');
    }

    public function store(Request $request)
    {
        $this->allow($request);

        $d = $this->data($request);
        $template = Template::create($d + [
            'created_by' => $request->user()->id,
            'is_default' => ! Template::where('type_id', $d['type_id'])->exists(),
        ]);

        return redirect()->route('certs.templates.edit', $template->id)->with('success', 'Template saved.');
    }

    public function update(Request $request, Template $template)
    {
        $this->allow($request);

        $d = $this->data($request);
        unset($d['type_id']);
        $template->update($d);

        return back()->with('success', 'Template saved.');
    }

    public function copy(Request $request, Template $template)
    {
        $this->allow($request);

        Template::create(['name' => mb_substr($template->name . ' (copy)', 0, 100), 'type_id' => $template->type_id, 'layout' => $template->layout, 'created_by' => $request->user()->id]);

        return back()->with('success', 'Template copied.');
    }

    public function makeDefault(Request $request, Template $template)
    {
        $this->allow($request);

        DB::transaction(function () use ($template) {
            Template::where('type_id', $template->type_id)->update(['is_default' => false]);
            Template::whereKey($template->id)->update(['is_default' => true]);
        });

        return back()->with('success', "\"{$template->name}\" is now the default template.");
    }

    public function destroy(Request $request, Template $template)
    {
        $this->allow($request);

        $template->delete();                     // issued certificates keep their own copy

        return back()->with('success', 'Template deleted.');
    }

    public function upload(Request $request)
    {
        $this->allow($request);

        return response()->json(['path' => DesignPicture::store($request)]);
    }

    private function editor(Request $request, ?Template $template, Type $type, string $preset, string $orientation)
    {
        return Inertia::render('Certificates/TemplateEditor', [
            'design'      => $template ? ['id' => $template->id, 'name' => $template->name, 'layout' => $template->layout] : null,
            'type'        => $type->only(['id', 'name', 'audience', 'title', 'body']),
            'preset'      => $preset,
            'orientation' => $orientation === 'portrait' ? 'portrait' : 'landscape',
            'school'      => $this->people->school(),
            'can'         => ['people' => $request->user()->canDo('certificates.issue') && $type->audience !== 'other'],
        ]);
    }

    private function data(Request $request): array
    {
        $d = $request->validate([
            'name'    => ['required', 'string', 'max:100'],
            'type_id' => ['nullable', 'integer', 'exists:cert_types,id'],
            'layout'  => ['required', 'array'],
        ]);

        $d['type_id'] = $d['type_id'] ?? null;
        $d['layout'] = $this->layouts->clean($d['layout']);

        return $d;
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->canDo('certificates.setup'), 403);
    }
}
