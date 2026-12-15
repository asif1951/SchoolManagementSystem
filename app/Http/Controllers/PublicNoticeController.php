<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use App\Services\Translator;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The notice pages of the public website: every published notice, searchable, and one notice in full. */
class PublicNoticeController extends Controller
{
    public function index(Request $request)
    {
        $search = trim(mb_substr((string) $request->input('search', ''), 0, 100));
        $section = in_array($request->input('section'), Notice::SECTIONS, true) ? $request->input('section') : '';
        $like = '%'.addcslashes($search, '%_\\').'%';
        $also = Translator::sourcesLike($search);

        $query = Notice::query()->published()
            ->when($section !== '', fn ($q) => $q->where('section', $section))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('description', 'like', $like)->orWhereIn('title', $also)))
            ->orderByDesc('featured')->orderByDesc('notice_date')->orderByDesc('id');

        return Inertia::render('PublicNotices', [
            'filters' => ['search' => $search, 'section' => $section],
            'rows' => Lists::page($query, 15)->through(fn (Notice $n) => [
                'id' => $n->id, 'title' => $n->title, 'date' => $n->notice_date?->toDateString(), 'featured' => $n->featured,
                'section' => $n->section, 'excerpt' => $n->excerpt(), 'has_file' => (bool) $n->attachment,
            ]),
        ]);
    }

    public function show(int $notice)
    {
        $n = Notice::query()->published()->findOrFail($notice);

        return Inertia::render('PublicNotice', [
            'notice' => [
                'id' => $n->id, 'title' => $n->title, 'date' => $n->notice_date?->toDateString(), 'description' => $n->description,
                'attachment' => $n->attachment, 'image' => (bool) preg_match('/\.(jpe?g|png|webp)$/i', (string) $n->attachment),
            ],
            'latest' => Notice::query()->published()->whereKeyNot($n->id)->orderByDesc('notice_date')->orderByDesc('id')->limit(6)->get(['id', 'title', 'notice_date'])
                ->map(fn ($x) => ['id' => $x->id, 'title' => $x->title, 'date' => $x->notice_date?->toDateString()])->all(),
        ]);
    }
}
