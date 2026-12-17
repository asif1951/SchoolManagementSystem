<?php

namespace App\Http\Controllers;

use App\Models\FounderDonor;
use App\Services\Translator;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Founders and donors: the public page, and Website Management → Founder & Donor List. */
class FounderDonorController extends Controller
{
    private const FIELDS = ['id', 'name', 'category', 'designation', 'contribution', 'since', 'body', 'photo'];

    /** @return class-string<FounderDonor> */
    protected function model(): string
    {
        return FounderDonor::class;
    }

    /** what differs between the lists of people that use these screens */
    protected function page(): array
    {
        return [
            'title' => 'Founder & Donor List', 'route' => 'founders', 'url' => '/founders-and-donors', 'folder' => 'website/founders',
            'kindLabel' => 'Kind', 'sinceLabel' => 'Year (optional)', 'sincePlaceholder' => '2009',
            'designationPlaceholder' => 'Businessman, Former chairman…', 'contribution' => true,
        ];
    }

    /** the filters of both lists, and the query they give */
    private function filtered(Request $request): array
    {
        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'category' => in_array($request->input('category'), $this->model()::CATEGORIES, true) ? $request->input('category') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';
        $also = Translator::sourcesLike($f['search']);
        $query = $this->model()::query()
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('designation', 'like', $like)->orWhere('contribution', 'like', $like)->orWhereIn('name', $also)))
            ->when($f['category'] !== '', fn ($q) => $q->where('category', $f['category']))
            ->orderBy('position')->orderBy('id');

        return [$f, $query];
    }

    public function show(Request $request)
    {
        [$f, $query] = $this->filtered($request);

        return Inertia::render('PublicFounders', [
            'list' => $this->page(),
            'filters' => $f,
            'rows' => Lists::page($query->where('published', true)->select(self::FIELDS), 12),
            // only the kinds that have somebody to show
            'categories' => (object) $this->model()::query()->where('published', true)->selectRaw('category, COUNT(*) total')->groupBy('category')->pluck('total', 'category')->all(),
        ]);
    }

    public function index(Request $request)
    {
        [$f, $query] = $this->filtered($request);
        $f['status'] = in_array($request->input('status'), ['published', 'draft'], true) ? $request->input('status') : '';
        $query->when($f['status'] !== '', fn ($q) => $q->where('published', $f['status'] === 'published'));

        return Inertia::render('WebsiteManagement/FounderDonors', [
            'list' => $this->page(),
            'filters' => $f,
            'rows' => Lists::page($query->select([...self::FIELDS, 'position', 'published']), 12),
            'categories' => $this->model()::CATEGORIES,
            'nextPosition' => min(65535, (int) $this->model()::max('position') + 1),
        ]);
    }

    private function save(Request $request, FounderDonor $person): void
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in($this->model()::CATEGORIES)],
            'designation' => ['nullable', 'string', 'max:255'],
            'contribution' => ['nullable', 'string', 'max:255'],
            'since' => ['nullable', 'string', 'max:50'],
            'body' => ['nullable', 'string', 'max:5000'],
            'position' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'published' => ['required', 'boolean'],
            'remove_photo' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
        ], ['name.required' => 'Write the name.', 'photo.max' => 'A photo may be at most 25 MB.', 'photo.image' => 'Only a picture can be added.']);

        $had = $person->photo;
        // a portrait in a card: nothing larger than this is ever shown
        $photo = $request->hasFile('photo')
            ? Picture::store($request->file('photo'), $this->page()['folder'], 900)
            : (($d['remove_photo'] ?? false) ? null : $had);

        $person->fill([
            'name' => $d['name'], 'category' => $d['category'], 'designation' => $d['designation'] ?? null,
            'contribution' => $d['contribution'] ?? null, 'since' => $d['since'] ?? null, 'body' => $d['body'] ?? null,
            'photo' => $photo, 'position' => $d['position'] ?? 0, 'published' => $d['published'],
        ])->save();

        if ($had && $had !== $photo) {
            Picture::delete($had);
        }
    }

    public function store(Request $request)
    {
        $class = $this->model();
        $this->save($request, new $class(['created_by' => $request->user()->id]));

        return back()->with('success', 'The person was added.');
    }

    public function update(Request $request, int $person)
    {
        $this->save($request, $this->model()::findOrFail($person));

        return back()->with('success', 'The person was saved.');
    }

    public function destroy(int $person)
    {
        $person = $this->model()::findOrFail($person);
        $person->delete();
        Picture::delete($person->photo);

        return back()->with('success', 'The person was deleted.');
    }
}
