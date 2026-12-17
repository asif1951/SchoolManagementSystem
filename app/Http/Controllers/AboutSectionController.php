<?php

namespace App\Http\Controllers;

use App\Models\AboutSection;
use App\Services\Translator;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Website Management → About Us Sections. */
class AboutSectionController extends Controller
{
    public function index(Request $request)
    {
        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'status' => in_array($request->input('status'), ['published', 'draft'], true) ? $request->input('status') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';
        $also = Translator::sourcesLike($f['search']);

        $query = AboutSection::query()
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like)->orWhereIn('title', $also)))
            ->when($f['status'] !== '', fn ($q) => $q->where('published', $f['status'] === 'published'))
            ->orderBy('position')->orderBy('id');

        return Inertia::render('WebsiteManagement/AboutUs/ExtraSections', [
            'filters' => $f,
            'rows' => Lists::page($query, 12)->through(fn (AboutSection $s) => $s->only(['id', 'title', 'body', 'photo', 'position', 'published'])),
            'nextPosition' => min(65535, (int) AboutSection::max('position') + 1),
        ]);
    }

    private function save(Request $request, AboutSection $section): void
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:10000'],
            'position' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'published' => ['required', 'boolean'],
            'remove_photo' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
        ], ['title.required' => 'Write the title of the section.', 'photo.max' => 'A photo may be at most 25 MB.', 'photo.image' => 'Only a picture can be added.']);

        $had = $section->photo;
        $photo = $request->hasFile('photo')
            ? Picture::store($request->file('photo'), 'website/about')
            : (($d['remove_photo'] ?? false) ? null : $had);

        $section->fill([
            'title' => $d['title'], 'body' => $d['body'] ?? null, 'photo' => $photo,
            'position' => $d['position'] ?? 0, 'published' => $d['published'],
        ])->save();

        if ($had && $had !== $photo) {
            Picture::delete($had);
        }
    }

    public function store(Request $request)
    {
        $this->save($request, new AboutSection(['created_by' => $request->user()->id]));

        return back()->with('success', 'The section was added.');
    }

    public function update(Request $request, AboutSection $section)
    {
        $this->save($request, $section);

        return back()->with('success', 'The section was saved.');
    }

    public function destroy(AboutSection $section)
    {
        $section->delete();
        Picture::delete($section->photo);

        return back()->with('success', 'The section was deleted.');
    }
}
