<?php

namespace App\Http\Controllers;

use App\Models\WebsiteEvent;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class WebsiteEventController extends Controller
{
    /**
     * List all events with filters.
     */
    public function index(Request $request)
    {
        $type = in_array($request->input('type'), ['news', 'event'], true) ? $request->input('type') : 'all';

        $query = WebsiteEvent::query()->newsAndEvents()
            ->when($type === 'news', fn ($q) => $q->where('kind', 'news'))
            ->when($type === 'event', fn ($q) => $q->where('kind', '!=', 'news'))
            ->orderByDesc('event_date')->orderByDesc('id');

        return $this->listing($request, $query, 'posts', $type);
    }

    public function upcoming(Request $request)
    {
        return $this->listing($request, WebsiteEvent::query()->coming()->orderBy('event_date')->orderBy('id'), 'upcoming');
    }

    private function listing(Request $request, $query, string $mode, string $type = 'all')
    {

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");
            });
        }

        $events = Lists::page($query, 10);

        return Inertia::render('WebsiteManagement/Events', [
            'events'  => $events,
            'mode'    => $mode,
            'filters' => [
                'search' => $request->search,
                'type'   => $type,
            ],
            'flash' => [
                'success' => session('success'),
                'error'   => session('error'),
            ],
        ]);
    }

    /**
     * Create a new event.
     */
    public function store(Request $request)
    {
        $validated = $this->validateEvent($request);

        if ($request->hasFile('event_image')) {
            $validated['event_image'] = \App\Support\Picture::store($request->file('event_image'), 'website/events');
        }

        WebsiteEvent::create($validated);

        return $this->done($validated['kind'], 'created');
    }

    /**
     * Update an existing event.
     */
    public function update(Request $request, WebsiteEvent $event)
    {
        $validated = $this->validateEvent($request, $event);

        if ($request->hasFile('event_image')) {
            // Delete old image
            if ($event->event_image && Storage::disk('public')->exists($event->event_image)) {
                Storage::disk('public')->delete($event->event_image);
            }
            $validated['event_image'] = \App\Support\Picture::store($request->file('event_image'), 'website/events');
        } else {
            unset($validated['event_image']);
        }

        $event->update($validated);

        return $this->done($validated['kind'], 'updated');
    }

    /**
     * Delete an event.
     */
    public function destroy(WebsiteEvent $event)
    {
        if ($event->event_image && Storage::disk('public')->exists($event->event_image)) {
            Storage::disk('public')->delete($event->event_image);
        }

        $event->delete();

        return back()->with('success', ($event->kind === 'news' ? 'News' : 'Event').' deleted successfully! ✅');
    }

    private function done(string $kind, string $verb)
    {
        [$label, $route] = match ($kind) {
            'news'     => ['News', 'website-management.events'],
            'upcoming' => ['Upcoming event', 'website-management.upcoming-events'],
            default    => ['Event', 'website-management.events'],
        };

        // back to the list it was saved from, with its search and page, when that is where it belongs
        $previous = url()->previous();
        $to = parse_url($previous, PHP_URL_PATH) === route($route, [], false) ? $previous : route($route);

        return redirect()->to($to)->with('success', "{$label} {$verb} successfully! ✅");
    }

    /**
     * Common validation rules.
     */
    private function validateEvent(Request $request, ?WebsiteEvent $event = null): array
    {
        $upcoming = $request->input('kind') === 'upcoming';
        $today = now()->toDateString();

        $validated = $request->validate([
            'kind'        => 'required|in:news,event,upcoming',
            'title'       => 'required|string|max:255',
            'event_date'  => ['required', 'date', $upcoming ? "after_or_equal:{$today}" : "before_or_equal:{$today}"],
            'event_time'  => 'nullable|date_format:H:i',
            'location'    => 'nullable|string|max:255',
            'description' => 'nullable|string|max:5000',
            'event_image' => 'nullable|file|image|max:20480',
        ], [
            'event_date.after_or_equal'  => 'An upcoming event needs today or a later date.',
            'event_date.before_or_equal' => 'This date has not come yet. Add it from Upcoming Events.',
        ]);

        // nobody picks a status any more: the kind says it
        $validated['status'] = $upcoming ? 'upcoming' : 'completed';

        if ($validated['kind'] === 'news') {
            $validated['event_time'] = null;
            $validated['location'] = null;
        }

        return $validated;
    }
}