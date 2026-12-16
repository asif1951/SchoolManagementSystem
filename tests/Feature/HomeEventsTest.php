<?php

namespace Tests\Feature;

use App\Models\WebsiteEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeEventsTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $title, string $date, string $status = 'upcoming', string $kind = 'upcoming'): WebsiteEvent
    {
        return WebsiteEvent::create(['title' => $title, 'event_date' => $date, 'status' => $status, 'kind' => $kind]);
    }

    public function test_events_whose_day_has_passed_are_news_and_the_others_are_upcoming(): void
    {
        $this->event('Sports day', now()->subDays(3)->toDateString(), 'completed', 'event');
        $this->event('Science fair', now()->subDays(40)->toDateString());      // an upcoming event whose day is gone
        $this->event('Annual picnic', now()->toDateString());                  // today is still to come
        $this->event('Result day', now()->addDays(9)->toDateString());
        $this->event('Called off', now()->addDays(2)->toDateString(), 'cancelled');

        $this->get('/')->assertInertia(fn ($p) => $p
            ->has('newsEvents', 2)->where('newsEvents.0.title', 'Sports day')->where('newsEvents.1.title', 'Science fair')
            ->has('upcomingEvents', 2)->where('upcomingEvents.0.title', 'Annual picnic')->where('upcomingEvents.1.title', 'Result day'));
    }

    public function test_the_news_row_holds_four_and_a_saved_event_shows_at_once(): void
    {
        foreach (range(1, 6) as $n) {
            $this->event("Held {$n}", now()->subDays($n)->toDateString(), 'completed', $n === 1 ? 'news' : 'event');
        }
        $this->get('/')->assertInertia(fn ($p) => $p->has('newsEvents', 4)->where('newsEvents.0.title', 'Held 1')->has('upcomingEvents', 0));

        $this->event('New one', now()->addDay()->toDateString());
        $this->get('/')->assertInertia(fn ($p) => $p->has('upcomingEvents', 1)->where('upcomingEvents.0.title', 'New one'));
    }
}
