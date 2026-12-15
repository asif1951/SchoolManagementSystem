<?php

namespace App\Http\Controllers;

use App\Models\CampusPlace;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The campus tour: the public page, and Website Management → Campus Tour. */
class CampusTourController extends Controller
{
    private const MAX_PHOTOS = 12;

    /** the filters of both lists, and the query they give */
    private function filtered(Request $request): array
    {
        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'category' => in_array($request->input('category'), CampusPlace::CATEGORIES, true) ? $request->input('category') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';
        $also = \App\Services\Translator::sourcesLike($f['search']);
        $query = CampusPlace::query()
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like)->orWhereIn('title', $also)))
            ->when($f['category'] !== '', fn ($q) => $q->where('category', $f['category']))
            ->orderBy('position')->orderBy('id');

        return [$f, $query];
    }

    private function row(CampusPlace $p): array
    {
        return ['id' => $p->id, 'title' => $p->title, 'category' => $p->category, 'body' => $p->body, 'photos' => $p->photos ?? [], 'video' => $p->video];
    }

    public function show(Request $request)
    {
        [$f, $query] = $this->filtered($request);

        return Inertia::render('PublicCampusTour', [
            'filters' => $f,
            'rows' => Lists::page($query->where('published', true), 12)->through(fn (CampusPlace $p) => $this->row($p)),
            // only the kinds of place that have something to show
            'categories' => (object) CampusPlace::query()->where('published', true)->selectRaw('category, COUNT(*) total')->groupBy('category')->pluck('total', 'category')->all(),
        ]);
    }

    public function index(Request $request)
    {
        [$f, $query] = $this->filtered($request);
        $f['status'] = in_array($request->input('status'), ['published', 'draft'], true) ? $request->input('status') : '';
        $query->when($f['status'] !== '', fn ($q) => $q->where('published', $f['status'] === 'published'));

        return Inertia::render('WebsiteManagement/CampusTour', [
            'filters' => $f,
            'rows' => Lists::page($query, 12)->through(fn (CampusPlace $p) => $this->row($p) + ['position' => $p->position, 'published' => $p->published]),
            'categories' => CampusPlace::CATEGORIES,
            'maxPhotos' => self::MAX_PHOTOS,
            'nextPosition' => min(65535, (int) CampusPlace::max('position') + 1),
        ]);
    }

    private function save(Request $request, CampusPlace $place): void
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(CampusPlace::CATEGORIES)],
            'body' => ['nullable', 'string', 'max:5000'],
            'video' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'published' => ['required', 'boolean'],
            'keep' => ['nullable', 'array', 'max:' . self::MAX_PHOTOS],
            'keep.*' => ['string'],
            'photos' => ['nullable', 'array', 'max:' . self::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
        ], ['title.required' => 'Write the name of the place.', 'photos.*.max' => 'A photo may be at most 25 MB.', 'photos.*.image' => 'Only pictures can be added.']);

        $video = filled($d['video'] ?? null) ? CampusPlace::videoId($d['video']) : null;
        if (filled($d['video'] ?? null) && ! $video) {
            throw ValidationException::withMessages(['video' => 'Paste the address of a YouTube video.']);
        }

        $had = $place->photos ?? [];
        // only pictures that are already this place's can be kept
        $keep = array_values(array_intersect($d['keep'] ?? [], $had));
        $new = array_values($request->file('photos', []));
        if (count($keep) + count($new) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => 'At most ' . self::MAX_PHOTOS . ' photos for one place.']);
        }

        $photos = array_merge($keep, array_map(fn ($file) => Picture::store($file, 'website/campus'), $new));
        $place->fill([
            'title' => $d['title'], 'category' => $d['category'], 'body' => $d['body'] ?? null, 'video' => $video,
            'position' => $d['position'] ?? 0, 'published' => $d['published'], 'photos' => $photos,
        ])->save();
        Picture::delete(array_diff($had, $photos));
    }

    public function store(Request $request)
    {
        $this->save($request, new CampusPlace(['created_by' => $request->user()->id]));

        return back()->with('success', 'The place was added.');
    }

    public function update(Request $request, CampusPlace $place)
    {
        $this->save($request, $place);

        return back()->with('success', 'The place was saved.');
    }

    public function destroy(CampusPlace $place)
    {
        $place->delete();
        Picture::delete($place->photos);

        return back()->with('success', 'The place was deleted.');
    }
}
