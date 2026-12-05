<?php

namespace App\Http\Controllers\IdCards;

use App\Http\Controllers\Controller;
use App\Models\IdCards\CardDesign;
use App\Services\IdCards\CardLayout;
use App\Services\IdCards\CardPeople;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\Lists;
use Inertia\Inertia;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/** The saved card designs and the designer. Everything here needs idcards.design. */
class DesignController extends Controller
{
    private const MAX_PIXELS = 36_000_000;

    public function __construct(private CardPeople $people, private CardLayout $layouts)
    {
    }

    public function index(Request $request)
    {
        $this->allow($request);

        $type = array_key_exists((string) $request->input('type'), CardDesign::TYPES) ? (string) $request->input('type') : 'student';
        $search = trim((string) $request->input('search'));
        $query = CardDesign::where('type', $type)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderByDesc('is_default')->orderBy('name')->orderBy('id');

        return Inertia::render('IdCards/Designs', [
            'designs' => Lists::page($query, 8)->through(fn (CardDesign $d) => ['id' => $d->id, 'name' => $d->name, 'type' => $d->type, 'layout' => $d->layout, 'is_default' => $d->is_default, 'updated' => $d->updated_at->format('d M Y')]),
            'filters' => ['type' => $type, 'search' => $search],
            'school'  => $this->people->school(),
        ]);
    }

    public function create(Request $request)
    {
        $this->allow($request);

        $type = array_key_exists((string) $request->input('type'), CardDesign::TYPES) ? $request->input('type') : 'student';

        return $this->editor($request, null, $type, (string) $request->input('preset', ''), (string) $request->input('orientation', ''));
    }

    public function edit(Request $request, CardDesign $design)
    {
        $this->allow($request);

        return $this->editor($request, $design, $design->type, '', '');
    }

    public function store(Request $request)
    {
        $this->allow($request);

        $d = $this->data($request);
        $design = CardDesign::create($d + [
            'created_by' => $request->user()->id,
            'is_default' => ! CardDesign::where('type', $d['type'])->exists(),
        ]);

        return redirect()->route('idcards.designs.edit', $design->id)->with('success', 'Design saved.');
    }

    public function update(Request $request, CardDesign $design)
    {
        $this->allow($request);

        $d = $this->data($request);
        unset($d['type']);                       // a design stays with the people it was made for
        $design->update($d);

        return back()->with('success', 'Design saved.');
    }

    public function copy(Request $request, CardDesign $design)
    {
        $this->allow($request);

        CardDesign::create(['name' => mb_substr($design->name . ' (copy)', 0, 100), 'type' => $design->type, 'layout' => $design->layout, 'created_by' => $request->user()->id]);

        return back()->with('success', 'Design copied.');
    }

    public function makeDefault(Request $request, CardDesign $design)
    {
        $this->allow($request);

        DB::transaction(function () use ($design) {
            CardDesign::where('type', $design->type)->update(['is_default' => false]);
            CardDesign::whereKey($design->id)->update(['is_default' => true]);
        });

        return back()->with('success', "\"{$design->name}\" is now the default design.");
    }

    public function destroy(Request $request, CardDesign $design)
    {
        $this->allow($request);

        $design->delete();                       // issued cards keep their own copy

        return back()->with('success', 'Design deleted.');
    }

    /** a logo, signature or background picture. It is re-drawn as PNG, so only real pictures are kept. */
    public function upload(Request $request)
    {
        $this->allow($request);

        $request->validate(['image' => ['required', 'file', 'max:4096', 'mimetypes:image/jpeg,image/png,image/webp']]);

        $path = $request->file('image')->getRealPath();
        $size = @getimagesize($path);

        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['image' => 'This picture cannot be used; please choose a smaller one.']);
        }

        try {
            $png = (new ImageManager(new Driver()))->read($path)->scaleDown(1400, 1400)->toPng()->toString();
        } catch (Throwable) {
            throw ValidationException::withMessages(['image' => 'This picture could not be read.']);
        }

        $stored = 'idcards/' . Str::random(40) . '.png';
        Storage::disk('public')->put($stored, $png);

        return response()->json(['path' => $stored]);
    }

    private function editor(Request $request, ?CardDesign $design, string $type, string $preset, string $orientation)
    {
        return Inertia::render('IdCards/Editor', [
            'design'      => $design ? ['id' => $design->id, 'name' => $design->name, 'type' => $design->type, 'layout' => $design->layout] : null,
            'type'        => $type,
            'preset'      => $preset,
            'orientation' => $orientation === 'landscape' ? 'landscape' : 'portrait',
            'school'      => $this->people->school(),
            'can'         => ['people' => $request->user()->canDo('idcards.issue')],
        ]);
    }

    private function data(Request $request): array
    {
        $d = $request->validate([
            'name'   => ['required', 'string', 'max:100'],
            'type'   => ['required', Rule::in(array_keys(CardDesign::TYPES))],
            'layout' => ['required', 'array'],
        ]);

        $d['layout'] = $this->layouts->clean($d['layout']);

        return $d;
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->canDo('idcards.design'), 403);
    }
}
