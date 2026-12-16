<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebsiteEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicEventTest extends TestCase
{
    use RefreshDatabase;

    private function add(string $title, string $kind, int $days, string $status = 'completed'): WebsiteEvent
    {
        return WebsiteEvent::create(['title' => $title, 'kind' => $kind, 'event_date' => now()->addDays($days)->toDateString(), 'status' => $status]);
    }

    public function test_news_and_events_has_news_held_events_and_finished_upcoming_events(): void
    {
        $this->add('Held long ago', 'event', -30);
        $this->add('New lab opened', 'news', 0);
        $this->add('Finished fair', 'upcoming', -1, 'upcoming');
        $this->add('Soon', 'upcoming', 2, 'upcoming');
        $this->add('Called off', 'event', -5, 'cancelled');

        $this->get(route('events'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicEvents')->where('upcoming', false)->where('rows.total', 3)
            ->where('rows.data.0.title', 'New lab opened')->where('rows.data.1.title', 'Finished fair')->where('rows.data.2.title', 'Held long ago'));
        $this->get(route('events', ['type' => 'news']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));
        $this->get(route('events', ['type' => 'event']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 2));
        $this->get(route('events', ['search' => 'fair']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));

        foreach (range(1, 12) as $n) {
            $this->add("More {$n}", 'news', -40 - $n);
        }
        $this->get(route('events'))->assertInertia(fn (Assert $p) => $p->has('rows.data', 12)->where('rows.total', 15));
        $this->get(route('events', ['page' => 2]))->assertInertia(fn (Assert $p) => $p->has('rows.data', 3));
    }

    public function test_the_upcoming_page_has_only_what_is_still_to_come_soonest_first(): void
    {
        $this->add('Later', 'upcoming', 20, 'upcoming');
        $this->add('Soon', 'upcoming', 2, 'upcoming');
        $this->add('Finished', 'upcoming', -1, 'upcoming');
        $this->add('News', 'news', 0);

        $this->get(route('upcoming-events'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('upcoming', true)->where('rows.total', 2)
            ->where('rows.data.0.title', 'Soon')->where('rows.data.1.title', 'Later'));
    }

    public function test_the_admin_creates_news_events_and_upcoming_events_without_a_status(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $store = fn (array $data) => $this->actingAs($admin)->post(route('website-management.events.store'), $data);
        $today = now()->toDateString();

        $store(['kind' => 'news', 'title' => 'Admission open', 'event_date' => $today])->assertSessionHasNoErrors()->assertRedirect(route('website-management.events'));
        $store(['kind' => 'event', 'title' => 'Sports day', 'event_date' => now()->subDay()->toDateString()])->assertSessionHasNoErrors();
        $store(['kind' => 'upcoming', 'title' => 'Picnic', 'event_date' => now()->addWeek()->toDateString()])->assertSessionHasNoErrors()->assertRedirect(route('website-management.upcoming-events'));

        $store(['kind' => 'event', 'title' => 'Not yet', 'event_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('event_date');
        $store(['kind' => 'upcoming', 'title' => 'Too late', 'event_date' => now()->subDay()->toDateString()])->assertSessionHasErrors('event_date');

        $this->get(route('website-management.events'))->assertInertia(fn (Assert $p) => $p->where('mode', 'posts')->where('events.total', 2));
        $this->get(route('website-management.events', ['type' => 'news']))->assertInertia(fn (Assert $p) => $p->where('events.total', 1)->where('events.data.0.title', 'Admission open'));
        $this->get(route('website-management.upcoming-events'))->assertInertia(fn (Assert $p) => $p->where('mode', 'upcoming')->where('events.total', 1)->where('events.data.0.title', 'Picnic'));

        $news = WebsiteEvent::firstWhere('kind', 'news');
        $this->post(route('website-management.events.update', $news), ['kind' => 'news', 'title' => 'Admission is open', 'event_date' => $today])->assertSessionHasNoErrors();
        $this->assertSame('Admission is open', $news->fresh()->title);

        $this->delete(route('website-management.events.destroy', $news))->assertRedirect();
        $this->assertNull($news->fresh());
    }
}
