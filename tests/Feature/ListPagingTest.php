<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ListPagingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
    }

    public function test_every_changed_list_opens_with_a_page_from_the_server(): void
    {
        foreach ([
            'website-management.notices' => 'notices', 'website-management.events' => 'events', 'website-management.messages' => 'messages',
            'subjects.index' => 'subjects', 'study-groups.index' => 'groups', 'subject-teachers.index' => 'classes', 'idcards.designs.index' => 'designs',
        ] as $route => $prop) {
            $this->actingAs($this->admin)->get(route($route))->assertOk()
                ->assertInertia(fn (Assert $p) => $p->has("{$prop}.data")->has("{$prop}.links")->where("{$prop}.current_page", 1));
        }
    }

    public function test_subjects_are_filtered_and_paged_by_the_server(): void
    {
        Subject::query()->delete();
        foreach (range(1, 20) as $i) {
            Subject::create(['name' => sprintf('Paper %02d', $i), 'sort_order' => $i, 'is_active' => $i !== 20]);
        }

        $this->actingAs($this->admin)->get(route('subjects.index'))
            ->assertInertia(fn (Assert $p) => $p->has('subjects.data', 15)->where('subjects.total', 20)->where('counts.active', 19));
        $this->get(route('subjects.index', ['page' => 2]))->assertInertia(fn (Assert $p) => $p->has('subjects.data', 5));
        $this->get(route('subjects.index', ['status' => 'inactive']))->assertInertia(fn (Assert $p) => $p->has('subjects.data', 1)->where('subjects.data.0.name', 'Paper 20'));
        $this->get(route('subjects.index', ['search' => 'Paper 07']))->assertInertia(fn (Assert $p) => $p->has('subjects.data', 1));
        // past the end (the last row of a page was just deleted): the last page, not an empty one
        $this->get(route('subjects.index', ['page' => 9]))->assertInertia(fn (Assert $p) => $p->where('subjects.current_page', 2)->has('subjects.data', 5));
    }

    public function test_notices_are_paged_and_keep_their_filter_in_the_links(): void
    {
        foreach (range(1, 13) as $i) {
            Notice::create(['title' => "Holiday {$i}", 'notice_date' => '2026-01-01', 'status' => 'published', 'featured' => false]);
        }

        $this->actingAs($this->admin)->get(route('website-management.notices', ['search' => 'Holiday']))
            ->assertInertia(fn (Assert $p) => $p->has('notices.data', 10)->where('notices.last_page', 2)
                ->where('notices.next_page_url', fn (string $url) => str_contains($url, 'search=Holiday')));
    }
}
