<?php

namespace App\Http\Controllers;

use App\Models\WebsiteEvent;
use App\Services\Translator;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The public website's News & Events page (latest on top) and its Upcoming Events page (soonest on top). */
class PublicEventController extends Controller
{
    public function index(Request $request)
    {
        $type = in_array($request->input('type'), ['news', 'event'], true) ? $request->input('type') : '';

        $query = WebsiteEvent::query()->newsAndEvents()
            // an upcoming event whose day is over is an event
            ->when($type === 'news', fn ($q) => $q->where('kind', 'news'))
            ->when($type === 'event', fn ($q) => $q->where('kind', '!=', 'news'))
            ->orderByDesc('event_date')->orderByDesc('id');

        return $this->render($request, $query, false, ['type' => $type]);
    }

    public function upcoming(Request $request)
    {
        return $this->render($request, WebsiteEvent::query()->coming()->orderBy('event_date')->orderBy('id'), true);
    }

    private function render(Request $request, $query, bool $upcoming, array $filters = [])
    {
        $search = trim(mb_substr((string) $request->input('search', ''), 0, 100));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $also = Translator::sourcesLike($search);

        $query->select(['id', 'kind', 'title', 'event_date', 'event_time', 'location', 'description', 'event_image'])
            ->where('status', '!=', 'cancelled')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('location', 'like', $like)->orWhere('description', 'like', $like)->orWhereIn('title', $also)));

        return Inertia::render('PublicEvents', [
            'upcoming' => $upcoming,
            'filters' => ['search' => $search] + $filters,
            'rows' => Lists::page($query, 12)->through(fn (WebsiteEvent $e) => [
                'id' => $e->id, 'kind' => $e->kind, 'title' => $e->title, 'event_date' => $e->event_date?->toDateString(), 'event_time' => $e->event_time,
                'location' => $e->location, 'description' => $e->description, 'event_image' => $e->event_image,
            ]),
        ]);
    }
}
