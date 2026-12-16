<?php

namespace Tests\Feature;

use App\Models\WebsiteEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_upcoming_first_then_past_filtered_and_paged_on_the_server(): void
    {
        $add = fn (string $title, int $days, string $status = 'upcoming') => WebsiteEvent::create(['title' => $title, 'event_date' => now()->addDays($days)->toDateString(), 'status' => $status]);
        $add('Held long ago', -30, 'completed');
        $add('Held yesterday', -1, 'completed');
        $add('Later', 20);
        $add('Soon', 2);
        $add('Called off', 5, 'cancelled');

        $this->get(route('events'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicEvents')->where('rows.total', 4)
            ->where('rows.data.0.title', 'Soon')->where('rows.data.1.title', 'Later')
            ->where('rows.data.2.title', 'Held yesterday')->where('rows.data.3.title', 'Held long ago'));
        $this->get(route('events', ['when' => 'upcoming']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 2));
        $this->get(route('events', ['when' => 'past']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 2));
        $this->get(route('events', ['search' => 'yesterday']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));

        foreach (range(1, 12) as $n) {
            $add("More {$n}", 30 + $n);
        }
        $this->get(route('events'))->assertInertia(fn (Assert $p) => $p->has('rows.data', 12)->where('rows.total', 16));
        $this->get(route('events', ['page' => 2]))->assertInertia(fn (Assert $p) => $p->has('rows.data', 4));
    }
}
