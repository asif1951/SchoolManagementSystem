<?php

namespace Tests\Feature;

use App\Models\FounderDonor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FounderDonorTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_adds_edits_and_deletes_a_person(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $url = '/website-management/founders-and-donors';

        $this->actingAs($admin)->post($url, [
            'name' => 'Abdul Karim', 'category' => 'Founder', 'contribution' => 'School building', 'published' => true,
            'photo' => UploadedFile::fake()->image('a.jpg', 1200, 1200),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $person = FounderDonor::firstOrFail();
        $photo = $person->photo;
        Storage::disk('public')->assertExists($photo);

        $this->actingAs($admin)->post("{$url}/{$person->id}", ['name' => 'Abdul Karim', 'category' => 'Land Donor', 'published' => true])->assertSessionHasNoErrors();
        $this->assertSame($photo, $person->fresh()->photo);
        $this->assertSame('Land Donor', $person->fresh()->category);

        $this->actingAs($admin)->delete("{$url}/{$person->id}")->assertSessionHas('success');
        Storage::disk('public')->assertMissing($photo);
        $this->assertSame(0, FounderDonor::count());
    }

    public function test_both_lists_are_filtered_and_paged_by_the_server(): void
    {
        foreach (range(1, 14) as $i) {
            FounderDonor::create(['name' => "Donor {$i}", 'category' => 'Donor', 'position' => $i]);
        }
        FounderDonor::create(['name' => 'First Founder', 'category' => 'Founder']);
        FounderDonor::create(['name' => 'Secret', 'category' => 'Other', 'published' => false]);

        $this->get('/founders-and-donors')->assertOk()->assertInertia(fn ($p) => $p->component('PublicFounders')
            ->has('rows.data', 12)->where('rows.total', 15)->where('categories.Donor', 14)->missing('categories.Other'));
        $this->get('/founders-and-donors?category=Founder')->assertInertia(fn ($p) => $p->has('rows.data', 1));
        $this->get('/founders-and-donors?search=Secret')->assertInertia(fn ($p) => $p->has('rows.data', 0));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/website-management/founders-and-donors')->assertOk()
            ->assertInertia(fn ($p) => $p->component('WebsiteManagement/FounderDonors')->has('rows.data', 12)->where('rows.total', 16));
        $this->actingAs($admin)->get('/website-management/founders-and-donors?status=draft')->assertInertia(fn ($p) => $p->has('rows.data', 1));
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/founders-and-donors', ['name' => 'x'])->assertForbidden();
        $this->actingAs($teacher)->get('/website-management/founders-and-donors')->assertForbidden();
    }
}
