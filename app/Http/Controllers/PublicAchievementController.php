<?php

namespace App\Http\Controllers;

use App\Models\Achievement;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The achievements pages of the public website. Only published ones are ever shown. */
class PublicAchievementController extends Controller
{
    public function index(Request $request)
    {
        $search = trim(mb_substr((string) $request->input('search', ''), 0, 100));
        $year = preg_match('/^\d{4}$/', (string) $request->input('year')) ? (string) $request->input('year') : '';
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $query = Achievement::query()->where('published', true)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like)))
            ->when($year !== '', fn ($q) => $q->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"]))
            ->orderByDesc('date')->orderByDesc('id');

        return Inertia::render('PublicAchievements', [
            'filters' => ['search' => $search, 'year' => $year],
            'rows' => Lists::page($query, 12)->through(fn (Achievement $a) => $a->card()),
            'years' => Achievement::query()->where('published', true)->selectRaw('DISTINCT YEAR(date) y')->orderByDesc('y')->pluck('y'),
        ]);
    }

    public function show(int $achievement)
    {
        $a = Achievement::query()->where('published', true)->findOrFail($achievement);

        return Inertia::render('PublicAchievement', [
            'achievement' => ['id' => $a->id, 'title' => $a->title, 'date' => $a->date->toDateString(), 'body' => $a->body, 'photos' => $a->photos ?? []],
            'others' => Achievement::query()->where('published', true)->where('id', '!=', $a->id)->orderByDesc('date')->orderByDesc('id')->limit(5)->get()->map->card(),
        ]);
    }
}
