<?php

namespace App\Http\Controllers;

use App\Models\Gallery;
use App\Models\GalleryAlbum;
use App\Services\Translator;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The photo gallery of the public website: the albums, and the photos of one album. */
class PublicGalleryController extends Controller
{
    public function index(Request $request)
    {
        $search = trim(mb_substr((string) $request->input('search', ''), 0, 100));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $also = Translator::sourcesLike($search);

        $query = GalleryAlbum::query()->whereHas('photos')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhereIn('name', $also)))
            ->withCount('photos')
            ->addSelect(['cover' => Gallery::select('image')->whereColumn('album_id', 'gallery_albums.id')->latest('id')->limit(1)])
            ->orderByDesc('id');

        $loose = Gallery::query()->whereNull('album_id');

        return Inertia::render('PublicGallery', [
            'filters' => ['search' => $search],
            'rows' => Lists::page($query, 12)->through(fn (GalleryAlbum $a) => [
                'id' => $a->id, 'title' => $a->name, 'image' => $a->cover, 'count' => $a->photos_count,
            ]),
            'other' => $search === '' && ($count = $loose->count()) ? ['count' => $count, 'image' => $loose->latest('id')->value('image')] : null,
        ]);
    }

    /** album 0 is the photos that are in no album */
    public function show(int $album)
    {
        $found = $album ? GalleryAlbum::findOrFail($album) : null;
        $query = Gallery::query()->select(['id', 'title', 'image'])
            ->when($found, fn ($q) => $q->where('album_id', $album), fn ($q) => $q->whereNull('album_id'))
            ->orderByDesc('id');

        return Inertia::render('PublicGalleryAlbum', [
            'album' => ['id' => $album, 'title' => $found?->name],
            'rows' => Lists::page($query, 24)->through(fn (Gallery $g) => ['id' => $g->id, 'title' => $g->title, 'image' => $g->image]),
        ]);
    }
}
