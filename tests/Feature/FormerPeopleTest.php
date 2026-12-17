<?php

namespace Tests\Feature;

use App\Models\ExGoverningMember;
use App\Models\ExPrincipal;
use App\Models\GoverningMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ex Governing Body, Our Ex Principals and Administrators: the same screens as the founder list, each on its own table. */
class FormerPeopleTest extends TestCase
{
    use RefreshDatabase;

    private const LISTS = [
        ['ex-governing-body', ExGoverningMember::class, 'Chairman', 'Ex Governing Body'],
        ['ex-principals', ExPrincipal::class, 'Principal', 'Our Ex Principals'],
        ['administrators', \App\Models\WebsiteAdministrator::class, 'Administrator', 'Administrators'],
    ];

    public function test_the_office_adds_edits_and_deletes_a_person(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (self::LISTS as [$list, $model, $category]) {
            $url = "/website-management/{$list}";
            $this->actingAs($admin)->post($url, ['name' => 'Abdul Karim', 'category' => $category, 'since' => '2010 – 2018', 'published' => true])
                ->assertSessionHasNoErrors()->assertSessionHas('success');
            $person = $model::firstOrFail();

            $this->actingAs($admin)->post("{$url}/{$person->id}", ['name' => 'Rahim Uddin', 'category' => 'Other', 'published' => true])->assertSessionHasNoErrors();
            $this->assertSame('Rahim Uddin', $person->fresh()->name);

            $this->actingAs($admin)->delete("{$url}/{$person->id}")->assertSessionHas('success');
            $this->assertSame(0, $model::count());
        }

        $this->assertSame(0, GoverningMember::count());
    }

    public function test_both_lists_are_filtered_and_paged_by_the_server(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (self::LISTS as [$list, $model, $category, $title]) {
            foreach (range(1, 14) as $i) {
                $model::create(['name' => "Person {$i}", 'category' => $category, 'position' => $i]);
            }
            $model::create(['name' => 'Secret', 'category' => 'Other', 'published' => false]);

            $this->get("/{$list}")->assertOk()->assertInertia(fn ($p) => $p->component('PublicFounders')->where('list.title', $title)
                ->has('rows.data', 12)->where('rows.total', 14)->missing('categories.Other'));
            $this->get("/{$list}?search=Secret")->assertInertia(fn ($p) => $p->has('rows.data', 0));
            $this->actingAs($admin)->get("/website-management/{$list}?status=draft")->assertOk()->assertInertia(fn ($p) => $p->has('rows.data', 1));
            auth()->logout();
        }
    }

    public function test_only_those_who_manage_the_website_can_change_them(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        foreach (self::LISTS as [$list]) {
            $this->actingAs($teacher)->post("/website-management/{$list}", ['name' => 'x'])->assertForbidden();
            $this->actingAs($teacher)->get("/website-management/{$list}")->assertForbidden();
        }
    }
}
