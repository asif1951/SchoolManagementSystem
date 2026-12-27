<?php

namespace App\Http\Controllers;

use App\Models\FacilityItem;
use App\Services\Translator;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The pages of the website's Facilities menu, and their screen under Website Management. */
class FacilityController extends Controller
{
    private const MAX_PHOTOS = 12;

    private function search(Request $request): string
    {
        return trim(mb_substr((string) $request->input('search', ''), 0, 100));
    }

    private function matching($query, string $search, array $also = [])
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';

        return $query->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like)->orWhereIn('title', $also)))
            ->orderByDesc('id');
    }

    /** a public page */
    public function show(Request $request, string $kind)
    {
        $search = $this->search($request);
        $page = Lists::page($this->matching(FacilityItem::where('kind', $kind)->where('published', true), $search, Translator::sourcesLike($search)), 6);
        $page->through(fn (FacilityItem $item) => ['id' => $item->id, 'title' => $item->title, 'body' => $item->body, 'photos' => $item->photos ?? []]);

        return Inertia::render('PublicFacility', ['kind' => $kind, 'heading' => FacilityItem::KINDS[$kind], 'filters' => ['search' => $search], 'rows' => $page]);
    }

    public function index(Request $request, string $kind)
    {
        $f = [
            'search' => $this->search($request),
            'status' => in_array($request->input('status'), ['live', 'draft'], true) ? $request->input('status') : '',
        ];

        return Inertia::render('WebsiteManagement/Facilities', [
            'kind' => $kind,
            'kinds' => FacilityItem::KINDS,
            'filters' => $f,
            'rows' => Lists::page($this->matching(FacilityItem::where('kind', $kind)
                ->when($f['status'] !== '', fn ($q) => $q->where('published', $f['status'] === 'live')), $f['search']), 12)
                // an entry without pictures has none stored: the screen counts them, so it is given an empty list
                ->through(fn (FacilityItem $item) => array_merge($item->toArray(), ['photos' => $item->photos ?? []])),
            'maxPhotos' => self::MAX_PHOTOS,
        ]);
    }

    private function save(Request $request, FacilityItem $item): void
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
            'published' => ['required', 'boolean'],
            'keep' => ['nullable', 'array', 'max:' . self::MAX_PHOTOS],
            'keep.*' => ['string'],
            'photos' => ['nullable', 'array', 'max:' . self::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
        ], ['title.required' => 'Write a title.', 'photos.*.max' => 'A photo may be at most 25 MB.', 'photos.*.image' => 'Only pictures can be added.']);

        $had = $item->photos ?? [];
        // only pictures that are already this entry's can be kept
        $keep = array_values(array_intersect($d['keep'] ?? [], $had));
        $new = $request->file('photos', []);

        if (count($keep) + count($new) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => 'At most ' . self::MAX_PHOTOS . ' photos for one entry.']);
        }

        $photos = array_merge($keep, array_map(fn ($file) => Picture::store($file, 'website/facilities'), array_values($new)));
        $item->fill(['title' => $d['title'], 'body' => $d['body'] ?? null, 'published' => $d['published'], 'photos' => $photos])->save();
        Picture::delete(array_diff($had, $photos));
    }

    public function store(Request $request, string $kind)
    {
        $this->save($request, new FacilityItem(['kind' => $kind]));

        return back()->with('success', 'The entry was added.');
    }

    public function update(Request $request, string $kind, int $item)
    {
        $this->save($request, FacilityItem::where('kind', $kind)->findOrFail($item));

        return back()->with('success', 'The entry was saved.');
    }

    public function destroy(string $kind, int $item)
    {
        $item = FacilityItem::where('kind', $kind)->findOrFail($item);
        $item->delete();
        Picture::delete($item->photos);

        return back()->with('success', 'The entry was deleted.');
    }
}
