<?php

namespace App\Http\Controllers;

use App\Models\Achievement;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Website Management → Achievements. */
class AchievementController extends Controller
{
    private const MAX_PHOTOS = 12;

    public function index(Request $request)
    {
        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'status' => in_array($request->input('status'), ['published', 'draft'], true) ? $request->input('status') : '',
            'year' => preg_match('/^\d{4}$/', (string) $request->input('year')) ? (string) $request->input('year') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';
        $query = Achievement::query()
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like)))
            ->when($f['status'] !== '', fn ($q) => $q->where('published', $f['status'] === 'published'))
            ->when($f['year'] !== '', fn ($q) => $q->whereBetween('date', ["{$f['year']}-01-01", "{$f['year']}-12-31"]))
            ->orderByDesc('date')->orderByDesc('id');

        return Inertia::render('WebsiteManagement/Achievements', [
            'filters' => $f,
            'rows' => Lists::page($query, 12)->through(fn (Achievement $a) => [
                'id' => $a->id, 'title' => $a->title, 'date' => $a->date->toDateString(), 'body' => $a->body, 'photos' => $a->photos ?? [], 'published' => $a->published,
            ]),
            'years' => Achievement::query()->selectRaw('DISTINCT YEAR(date) y')->orderByDesc('y')->pluck('y'),
            'maxPhotos' => self::MAX_PHOTOS,
        ]);
    }

    private function details(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
            'body' => ['nullable', 'string', 'max:20000'],
            'published' => ['required', 'boolean'],
            'keep' => ['nullable', 'array', 'max:' . self::MAX_PHOTOS],
            'keep.*' => ['string'],
            'photos' => ['nullable', 'array', 'max:' . self::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
        ], ['title.required' => 'Write a title.', 'photos.*.max' => 'A photo may be at most 25 MB.', 'photos.*.image' => 'Only pictures can be added.']);
    }

    private function save(Request $request, Achievement $achievement): void
    {
        $d = $this->details($request);
        $had = $achievement->photos ?? [];
        // only pictures that are already this achievement's can be kept
        $keep = array_values(array_intersect($d['keep'] ?? [], $had));
        $new = $request->file('photos', []);

        if (count($keep) + count($new) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => 'At most ' . self::MAX_PHOTOS . ' photos for one achievement.']);
        }

        $photos = array_merge($keep, array_map(fn ($file) => Picture::store($file, 'website/achievements'), array_values($new)));
        $achievement->fill(['title' => $d['title'], 'date' => $d['date'], 'body' => $d['body'] ?? null, 'published' => $d['published'], 'photos' => $photos])->save();
        Picture::delete(array_diff($had, $photos));
    }

    public function store(Request $request)
    {
        $this->save($request, new Achievement(['created_by' => $request->user()->id]));

        return back()->with('success', 'The achievement was added.');
    }

    public function update(Request $request, Achievement $achievement)
    {
        $this->save($request, $achievement);

        return back()->with('success', 'The achievement was saved.');
    }

    public function destroy(Achievement $achievement)
    {
        $achievement->delete();
        Picture::delete($achievement->photos);

        return back()->with('success', 'The achievement was deleted.');
    }
}
