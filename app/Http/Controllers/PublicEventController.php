<?php

namespace App\Http\Controllers;

use App\Models\WebsiteEvent;
use App\Services\Translator;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The events page of the public website: what is coming first (soonest on top), then what was held (latest on top). */
class PublicEventController extends Controller
{
    public function index(Request $request)
    {
        $search = trim(mb_substr((string) $request->input('search', ''), 0, 100));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $also = Translator::sourcesLike($search);
        $when = in_array($request->input('when'), ['upcoming', 'past'], true) ? $request->input('when') : '';
        $today = now()->toDateString();

        $query = WebsiteEvent::query()
            ->select(['id', 'title', 'event_date', 'event_time', 'location', 'description', 'event_image'])
            ->where('status', '!=', 'cancelled')
            ->when($when === 'upcoming', fn ($q) => $q->where('event_date', '>=', $today))
            ->when($when === 'past', fn ($q) => $q->where('event_date', '<', $today))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('location', 'like', $like)->orWhere('description', 'like', $like)->orWhereIn('title', $also)))
            ->orderByRaw('event_date < ?', [$today])
            ->orderByRaw('case when event_date >= ? then event_date end', [$today])
            ->orderByDesc('event_date')->orderBy('id');

        return Inertia::render('PublicEvents', [
            'filters' => ['search' => $search, 'when' => $when],
            'rows' => Lists::page($query, 12)->through(fn (WebsiteEvent $e) => [
                'id' => $e->id, 'title' => $e->title, 'event_date' => $e->event_date?->toDateString(), 'event_time' => $e->event_time,
                'location' => $e->location, 'description' => $e->description, 'event_image' => $e->event_image,
            ]),
        ]);
    }
}
