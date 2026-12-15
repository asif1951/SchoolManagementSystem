<?php

namespace Tests\Feature;

use App\Models\StudyReason;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudyReasonTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_writes_the_points_and_the_home_page_shows_them_in_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // the three points the page always had are there from the start
        $this->get('/')->assertInertia(fn ($page) => $page->has('reasons', 3)->where('reasons.0', 'Experienced and dedicated teachers'));

        $this->actingAs($admin)->get('/website-management/why-study-here')->assertOk()
            ->assertInertia(fn ($page) => $page->component('WebsiteManagement/StudyReasons')->has('items', 3));

        $this->actingAs($admin)->post('/website-management/why-study-here', ['items' => ['  Small classes ', 'Science lab']])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(['Small classes', 'Science lab'], StudyReason::forHome());
        $this->get('/')->assertInertia(fn ($page) => $page->has('reasons', 2)->where('reasons.0', 'Small classes')->where('reasons.1', 'Science lab'));

        $this->actingAs($admin)->post('/website-management/why-study-here', ['items' => []])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn ($page) => $page->has('reasons', 0));
    }

    public function test_an_empty_point_or_too_many_are_refused(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/website-management/why-study-here', ['items' => ['ok', '']])->assertSessionHasErrors('items.1');
        $this->actingAs($admin)->post('/website-management/why-study-here', ['items' => array_fill(0, StudyReason::MAX + 1, 'x')])->assertSessionHasErrors('items');
        $this->assertSame(3, StudyReason::count());
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/why-study-here', ['items' => ['x']])->assertForbidden();
    }
}
